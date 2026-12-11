<?php
defined( 'ABSPATH' ) || exit;

/**
 * Núcleo del monedero. Toda alteración de saldo pasa por apply(), que:
 *  - bloquea la fila de saldo del socio (SELECT ... FOR UPDATE) para que dos
 *    cobros simultáneos no dejen un saldo incorrecto;
 *  - impide saldos negativos en los cargos;
 *  - registra el movimiento con una clave única, de modo que repetir la misma
 *    petición (doble toque, reintento de red) no cobra ni abona dos veces.
 */
class TK_Ledger {

	const CREDITOS = array( 'recarga', 'devolucion', 'ajuste' );
	const CARGOS   = array( 'cobro', 'ajuste' );

	/**
	 * @param array $args user_id, tipo, importe (céntimos, con signo), clave_unica,
	 *                    simulado, referencia, operador_id, terminal_id, soporte, detalle
	 * @return array|WP_Error Movimiento registrado (o el ya existente si la clave se repite).
	 */
	public static function apply( array $args ) {
		global $wpdb;

		$user_id = (int) $args['user_id'];
		$importe = (int) $args['importe'];
		$tipo    = (string) $args['tipo'];
		$clave   = isset( $args['clave_unica'] ) ? substr( (string) $args['clave_unica'], 0, 100 ) : null;

		if ( $user_id <= 0 || 0 === $importe ) {
			return new WP_Error( 'tk_invalido', 'Movimiento no válido.', array( 'status' => 400 ) );
		}
		if ( $importe > 0 && ! in_array( $tipo, self::CREDITOS, true ) ) {
			return new WP_Error( 'tk_invalido', 'Tipo de abono no válido.', array( 'status' => 400 ) );
		}
		if ( $importe < 0 && ! in_array( $tipo, self::CARGOS, true ) ) {
			return new WP_Error( 'tk_invalido', 'Tipo de cargo no válido.', array( 'status' => 400 ) );
		}

		$mov_t   = TK_DB::t( 'movimientos' );
		$saldo_t = TK_DB::t( 'saldos' );

		if ( $clave ) {
			$existente = self::by_key( $clave );
			if ( $existente ) {
				$existente['repetido'] = true;
				return $existente;
			}
		}

		$now = current_time( 'mysql', true );
		$wpdb->query( 'START TRANSACTION' );

		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $saldo_t (user_id, saldo, actualizado) VALUES (%d, 0, %s)", $user_id, $now ) );
		$saldo = $wpdb->get_var( $wpdb->prepare( "SELECT saldo FROM $saldo_t WHERE user_id = %d FOR UPDATE", $user_id ) );
		if ( null === $saldo ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'tk_db', 'No se pudo leer el saldo.', array( 'status' => 500 ) );
		}
		$saldo = (int) $saldo;
		$nuevo = $saldo + $importe;

		if ( $importe < 0 && $nuevo < 0 && empty( $args['permitir_negativo'] ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'tk_saldo_insuficiente', 'Saldo insuficiente.', array( 'status' => 402, 'saldo' => $saldo ) );
		}

		$ok = $wpdb->insert( $mov_t, array(
			'user_id'       => $user_id,
			'tipo'          => $tipo,
			'importe'       => $importe,
			'saldo_despues' => $nuevo,
			'simulado'      => empty( $args['simulado'] ) ? 0 : 1,
			'referencia'    => isset( $args['referencia'] ) ? substr( (string) $args['referencia'], 0, 100 ) : null,
			'clave_unica'   => $clave,
			'operador_id'   => isset( $args['operador_id'] ) ? (int) $args['operador_id'] : null,
			'terminal_id'   => isset( $args['terminal_id'] ) ? (int) $args['terminal_id'] : null,
			'soporte'       => isset( $args['soporte'] ) ? (string) $args['soporte'] : null,
			'detalle'       => isset( $args['detalle'] ) ? wp_json_encode( $args['detalle'] ) : null,
			'creado'        => $now,
		) );

		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' );
			// Otra petición con la misma clave ha ganado la carrera: devolver esa.
			if ( $clave && ( $existente = self::by_key( $clave ) ) ) {
				$existente['repetido'] = true;
				return $existente;
			}
			return new WP_Error( 'tk_db', 'No se pudo registrar el movimiento.', array( 'status' => 500 ) );
		}
		$id = (int) $wpdb->insert_id;

		$wpdb->update( $saldo_t, array( 'saldo' => $nuevo, 'actualizado' => $now ), array( 'user_id' => $user_id ) );
		$wpdb->query( 'COMMIT' );

		$mov = self::get( $id );
		do_action( 'tk_movimiento', $mov );
		return $mov;
	}

	public static function balance( $user_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT saldo FROM ' . TK_DB::t( 'saldos' ) . ' WHERE user_id = %d', $user_id ) );
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . TK_DB::t( 'movimientos' ) . ' WHERE id = %d', $id ), ARRAY_A );
	}

	public static function by_key( $clave ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . TK_DB::t( 'movimientos' ) . ' WHERE clave_unica = %s', $clave ), ARRAY_A );
	}

	public static function history( $user_id, $limit = 50 ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT id, tipo, importe, saldo_despues, simulado, referencia, detalle, creado FROM ' . TK_DB::t( 'movimientos' ) . ' WHERE user_id = %d ORDER BY id DESC LIMIT %d',
			$user_id, $limit
		), ARRAY_A );
	}

	/** Devuelve un cobro al saldo del socio. Solo una vez por cobro. */
	public static function refund( $mov_id, $operador_id ) {
		$mov = self::get( $mov_id );
		if ( ! $mov || 'cobro' !== $mov['tipo'] ) {
			return new WP_Error( 'tk_invalido', 'Solo se pueden devolver cobros.', array( 'status' => 400 ) );
		}
		return self::apply( array(
			'user_id'     => (int) $mov['user_id'],
			'tipo'        => 'devolucion',
			'importe'     => -(int) $mov['importe'],
			'simulado'    => (int) $mov['simulado'],
			'referencia'  => 'Devolución del movimiento #' . $mov['id'],
			'clave_unica' => 'devolucion-' . $mov['id'],
			'operador_id' => $operador_id,
		) );
	}

	/** Total de saldo pendiente de los socios (deuda de la asociación). */
	public static function total_pending() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COALESCE(SUM(saldo),0) FROM ' . TK_DB::t( 'saldos' ) );
	}

	/**
	 * Fin de la fase de pruebas: deshace con un ajuste por socio todo lo simulado,
	 * dejando el saldo real (por ejemplo, el importado).
	 * Los movimientos anteriores se conservan para auditoría.
	 */
	public static function reset_all( $operador_id ) {
		global $wpdb;
		// Cada saldo vuelve a lo que suman sus movimientos reales (p. ej. el saldo importado):
		// se deshace todo lo hecho en modo de pruebas (recargas simuladas y cobros de prueba).
		$m    = TK_DB::t( 'movimientos' );
		$rows = $wpdb->get_results(
			'SELECT s.user_id, s.saldo - COALESCE((SELECT SUM(importe) FROM ' . $m . ' WHERE user_id = s.user_id AND simulado = 0), 0) AS saldo FROM ' . TK_DB::t( 'saldos' ) . ' s',
			ARRAY_A
		);
		$rows = array_filter( $rows, function ( $r ) { return 0 !== (int) $r['saldo']; } );
		$lote = gmdate( 'YmdHis' );
		$n    = 0;
		foreach ( $rows as $r ) {
			$res = self::apply( array(
				'user_id'           => (int) $r['user_id'],
				'tipo'              => 'ajuste',
				'importe'           => -(int) $r['saldo'],
				'simulado'          => 1,
				'referencia'        => 'Fin de pruebas: se deshacen los movimientos de prueba',
				'clave_unica'       => 'reset-' . $lote . '-' . $r['user_id'],
				'operador_id'       => $operador_id,
				'permitir_negativo' => true,
			) );
			if ( ! is_wp_error( $res ) ) {
				$n++;
			}
		}
		return $n;
	}
}
