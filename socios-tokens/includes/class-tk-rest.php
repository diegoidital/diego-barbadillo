<?php
defined( 'ABSPATH' ) || exit;

/**
 * API REST /wp-json/tk/v1/...
 *
 * Terminal (tablet, PDA o terminal web):
 *   - Con sesión de WordPress de un usuario con capacidad tk_cobrar (terminal web), o
 *   - Con cabecera X-TK-Terminal (token del terminal) + X-TK-Operador (id) + X-TK-Pin (app Android).
 * Socio: sesión de WordPress (cookie + nonce).
 */
class TK_Rest {

	const NS = 'tk/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route( self::NS, '/terminal/catalogo', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'catalog' ),
			'permission_callback' => array( __CLASS__, 'can_charge' ),
		) );
		register_rest_route( self::NS, '/terminal/consultar', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'lookup' ),
			'permission_callback' => array( __CLASS__, 'can_charge' ),
		) );
		register_rest_route( self::NS, '/terminal/cobrar', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'charge' ),
			'permission_callback' => array( __CLASS__, 'can_charge' ),
		) );
		register_rest_route( self::NS, '/terminal/turno', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'shift' ),
			'permission_callback' => array( __CLASS__, 'can_charge' ),
		) );
		register_rest_route( self::NS, '/socio/saldo', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'member_balance' ),
			'permission_callback' => 'is_user_logged_in',
		) );
		register_rest_route( self::NS, '/socio/recargar', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'member_recharge' ),
			'permission_callback' => 'is_user_logged_in',
		) );
		register_rest_route( self::NS, '/socio/tarjeta/(?P<id>\d+)/bloquear', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'member_block_card' ),
			'permission_callback' => 'is_user_logged_in',
		) );
		register_rest_route( self::NS, '/socio/qr/regenerar', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'member_regen_qr' ),
			'permission_callback' => 'is_user_logged_in',
		) );
	}

	/** Contexto del terminal resuelto en el permiso y reutilizado en el callback. */
	private static $ctx = null;

	public static function can_charge( WP_REST_Request $req ) {
		$token = $req->get_header( 'x_tk_terminal' );
		if ( $token ) {
			$term = TK_Members::terminal_from_token( $token );
			if ( ! $term ) {
				return new WP_Error( 'tk_terminal', 'Terminal no autorizado.', array( 'status' => 401 ) );
			}
			$op = TK_Members::check_operator( $req->get_header( 'x_tk_operador' ), $req->get_header( 'x_tk_pin' ) );
			if ( ! $op ) {
				return new WP_Error( 'tk_operador', 'Operador o PIN incorrecto.', array( 'status' => 401 ) );
			}
			self::$ctx = array( 'operador_id' => $op, 'terminal_id' => (int) $term['id'] );
			return true;
		}
		if ( current_user_can( 'tk_cobrar' ) ) {
			self::$ctx = array( 'operador_id' => get_current_user_id(), 'terminal_id' => null );
			return true;
		}
		return new WP_Error( 'tk_permiso', 'No autorizado para cobrar.', array( 'status' => 401 ) );
	}

	public static function catalog() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT id, nombre, precio, categoria, publico FROM ' . TK_DB::t( 'productos' ) . ' WHERE activo = 1 ORDER BY categoria, orden, nombre', ARRAY_A );
		$rows = array_values( array_filter( $rows, function ( $r ) { return 'app' !== tk_cat_venta( (string) $r['categoria'] ); } ) );
		foreach ( $rows as &$r ) {
			$r['id']     = (int) $r['id'];
			$r['precio'] = (int) $r['precio'];
		}
		return array( 'productos' => $rows, 'operador' => get_userdata( self::$ctx['operador_id'] )->display_name );
	}

	private static function member_summary( $user_id ) {
		$u = get_userdata( $user_id );
		return array(
			'socio'  => $u ? ( trim( $u->first_name . ' ' . $u->last_name ) ?: $u->display_name ) : '',
			'numero' => (string) get_user_meta( $user_id, 'tk_numero_socio', true ),
			'saldo'  => TK_Ledger::balance( $user_id ),
			'perfil' => tk_perfil( $user_id ),
		);
	}

	/** Muestra el titular antes de cobrar, para que el operador lo compruebe. */
	public static function lookup( WP_REST_Request $req ) {
		$id = TK_Members::identify( $req->get_param( 'codigo' ) );
		return is_wp_error( $id ) ? $id : self::member_summary( $id['user_id'] ) + array( 'restantes' => (object) self::restantes( $id['user_id'] ) );
	}

	/** Unidades que aún puede comprar el socio de cada producto con máximo (id => restantes). */
	public static function restantes( $user_id ) {
		global $wpdb;
		$out = array();
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT p.id, p.max_socio, (SELECT COUNT(*) FROM ' . TK_DB::t( 'inscripciones' ) . ' i WHERE i.producto_id = p.id AND i.user_id = %d) AS ya FROM ' . TK_DB::t( 'productos' ) . ' p WHERE p.max_socio > 0',
			$user_id
		), ARRAY_A );
		foreach ( $rows as $r ) {
			$out[ (int) $r['id'] ] = max( 0, (int) $r['max_socio'] - (int) $r['ya'] );
		}
		return $out;
	}

	public static function charge( WP_REST_Request $req ) {
		global $wpdb;
		$id = TK_Members::identify( $req->get_param( 'codigo' ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		// El precio lo pone siempre el servidor, nunca el terminal.
		$items  = (array) $req->get_param( 'productos' );
		$perfil = tk_perfil( $id['user_id'] );
		$total  = 0;
		$lineas = array();
		$tickets = array(); // productos vinculados a una comida o evento: un QR por unidad
		$quedan  = self::restantes( $id['user_id'] );
		foreach ( $items as $it ) {
			$pid = isset( $it['id'] ) ? (int) $it['id'] : 0;
			$qty = isset( $it['cantidad'] ) ? (int) $it['cantidad'] : 0;
			if ( $pid <= 0 || $qty <= 0 || $qty > 100 ) {
				continue;
			}
			$p = $wpdb->get_row( $wpdb->prepare( 'SELECT id, nombre, precio, publico, evento_id, categoria FROM ' . TK_DB::t( 'productos' ) . ' WHERE id = %d AND activo = 1', $pid ), ARRAY_A );
			if ( ! $p ) {
				return new WP_Error( 'tk_producto', 'Producto no disponible.', array( 'status' => 400 ) );
			}
			if ( 'app' === tk_cat_venta( (string) $p['categoria'] ) ) {
				return new WP_Error( 'tk_producto', '«' . $p['nombre'] . '» solo se compra desde la app del socio.', array( 'status' => 400 ) );
			}
			if ( ! tk_producto_permitido( $p['publico'], $perfil ) ) {
				return new WP_Error( 'tk_producto', '«' . $p['nombre'] . '» no está disponible para socios ' . ( 'infantil' === $perfil ? 'infantiles' : 'adultos' ) . '.', array( 'status' => 400 ) );
			}
			$total   += (int) $p['precio'] * $qty;
			if ( isset( $quedan[ (int) $p['id'] ] ) && $qty > $quedan[ (int) $p['id'] ] ) {
				return new WP_Error( 'tk_maximo', '«' . $p['nombre'] . '»: este socio solo puede comprar ' . $quedan[ (int) $p['id'] ] . ' más.', array( 'status' => 400 ) );
			}
			$lineas[] = array( 'id' => (int) $p['id'], 'nombre' => $p['nombre'], 'precio' => (int) $p['precio'], 'cantidad' => $qty );
			if ( $p['evento_id'] ) {
				$tickets[] = array( (int) $p['evento_id'], $qty, null, null );
			} elseif ( tk_cat_ticket( $p['categoria'] ) ) { // p. ej. categoría Comidas: QR directo
				$tickets[] = array( 0, $qty, (int) $p['id'], $p['nombre'] );
			}
		}
		if ( $total <= 0 ) {
			return new WP_Error( 'tk_vacio', 'No hay productos que cobrar.', array( 'status' => 400 ) );
		}

		$clave = sanitize_text_field( (string) $req->get_param( 'clave' ) );
		if ( strlen( $clave ) < 8 ) {
			return new WP_Error( 'tk_clave', 'Falta la clave de la operación.', array( 'status' => 400 ) );
		}

		$mov = TK_Ledger::apply( array(
			'user_id'     => $id['user_id'],
			'tipo'        => 'cobro',
			'importe'     => -$total,
			'clave_unica' => 'cobro-' . $clave,
			'operador_id' => self::$ctx['operador_id'],
			'terminal_id' => self::$ctx['terminal_id'],
			'soporte'     => $id['soporte'],
			'detalle'     => $lineas,
			'simulado'    => tk_es_prueba() ? 1 : 0,
		) );
		if ( is_wp_error( $mov ) ) {
			return $mov;
		}
		if ( empty( $mov['repetido'] ) ) {
			foreach ( $tickets as $tk ) {
				for ( $n = 0; $n < $tk[1]; $n++ ) {
					$wpdb->insert( TK_DB::t( 'inscripciones' ), array( 'evento_id' => $tk[0], 'producto_id' => $tk[2], 'titulo' => $tk[3], 'user_id' => $id['user_id'], 'movimiento_id' => (int) $mov['id'], 'codigo' => TK_Calendario::nuevo_codigo(), 'creado' => current_time( 'mysql', true ) ) );
				}
			}
		}

		return array_merge( self::member_summary( $id['user_id'] ), array(
			'pagado'     => true,
			'repetido'   => ! empty( $mov['repetido'] ),
			'movimiento' => (int) $mov['id'],
			'total'      => -(int) $mov['importe'],
			'lineas'     => $lineas,
		) );
	}

	/** Resumen de turno del operador: desde la hora indicada (o hoy). */
	public static function shift( WP_REST_Request $req ) {
		global $wpdb;
		$desde = $req->get_param( 'desde' );
		$desde = $desde ? gmdate( 'Y-m-d H:i:s', strtotime( $desde ) ) : gmdate( 'Y-m-d 00:00:00' );
		$rows  = $wpdb->get_results( $wpdb->prepare(
			'SELECT importe, detalle FROM ' . TK_DB::t( 'movimientos' ) . " WHERE tipo = 'cobro' AND operador_id = %d AND creado >= %s",
			self::$ctx['operador_id'], $desde
		), ARRAY_A );
		$total = 0;
		$por_producto = array();
		foreach ( $rows as $r ) {
			$total -= (int) $r['importe'];
			foreach ( (array) json_decode( $r['detalle'], true ) as $l ) {
				$k = $l['nombre'];
				if ( ! isset( $por_producto[ $k ] ) ) {
					$por_producto[ $k ] = array( 'nombre' => $k, 'cantidad' => 0, 'importe' => 0 );
				}
				$por_producto[ $k ]['cantidad'] += (int) $l['cantidad'];
				$por_producto[ $k ]['importe']  += (int) $l['cantidad'] * (int) $l['precio'];
			}
		}
		return array( 'desde' => $desde, 'operaciones' => count( $rows ), 'total' => $total, 'productos' => array_values( $por_producto ) );
	}

	public static function member_balance() {
		$uid = get_current_user_id();
		$out = self::member_summary( $uid );
		$out['movimientos'] = array_map( function ( $m ) {
			$m['importe']       = (int) $m['importe'];
			$m['saldo_despues'] = (int) $m['saldo_despues'];
			$m['detalle']       = $m['detalle'] ? json_decode( $m['detalle'], true ) : null;
			return $m;
		}, TK_Ledger::history( $uid, 30 ) );
		return $out;
	}

	/**
	 * Fase 1: recarga simulada. Con modo 'real' (fase 2) este endpoint dejará de
	 * abonar: el abono lo hará solo la notificación firmada de la pasarela.
	 */
	public static function member_recharge( WP_REST_Request $req ) {
		if ( ! tk_pestana_ok( get_current_user_id(), 'recargar' ) ) {
			return new WP_Error( 'tk_pestana', 'La recarga no está disponible para tu perfil.', array( 'status' => 403 ) );
		}
		$importe = (int) round( (float) $req->get_param( 'tokens' ) * 100 );
		$min = (int) tk_setting( 'recarga_min' );
		$max = (int) tk_setting( 'recarga_max' );
		if ( $importe < $min || $importe > $max ) {
			return new WP_Error( 'tk_importe', sprintf( 'La recarga debe estar entre %s y %s €.', tk_fmt( $min ), tk_fmt( $max ) ), array( 'status' => 400 ) );
		}
		if ( 'simulado' !== tk_modo_recarga() ) {
			// Un plugin de pago (TPV) prepara el pago y devuelve a dónde enviar al socio.
			$r = apply_filters( 'tk_recarga_iniciar', null, get_current_user_id(), $importe );
			return $r ?: new WP_Error( 'tk_modo', 'La recarga no está disponible ahora mismo.', array( 'status' => 503 ) );
		}
		$clave = sanitize_text_field( (string) $req->get_param( 'clave' ) );
		if ( strlen( $clave ) < 8 ) {
			return new WP_Error( 'tk_clave', 'Falta la clave de la operación.', array( 'status' => 400 ) );
		}
		$uid = get_current_user_id();
		$mov = TK_Ledger::apply( array(
			'user_id'     => $uid,
			'tipo'        => 'recarga',
			'importe'     => $importe,
			'simulado'    => 1,
			'referencia'  => 'SIMULADA-' . strtoupper( wp_generate_password( 10, false ) ),
			'clave_unica' => 'recarga-' . $uid . '-' . $clave,
			'operador_id' => $uid,
		) );
		if ( is_wp_error( $mov ) ) {
			return $mov;
		}
		return array( 'ok' => true, 'saldo' => TK_Ledger::balance( $uid ), 'referencia' => $mov['referencia'] );
	}

	public static function member_block_card( WP_REST_Request $req ) {
		$ok = TK_Members::set_card_state( (int) $req['id'], 'bloqueada', get_current_user_id() );
		return $ok ? array( 'ok' => true ) : new WP_Error( 'tk_tarjeta', 'Tarjeta no encontrada.', array( 'status' => 404 ) );
	}

	public static function member_regen_qr() {
		return array( 'qr' => TK_Members::qr_token( get_current_user_id(), true ) );
	}
}
