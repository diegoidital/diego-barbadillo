<?php
defined( 'ABSPATH' ) || exit;

/**
 * Identificación de socios (tarjeta NFC o QR del pase) y de operadores (PIN).
 * La tarjeta y el QR solo dicen quién es el socio; el saldo está en el servidor.
 */
class TK_Members {

	/** Identificador del QR: largo, aleatorio y distinto del número de socio. */
	public static function qr_token( $user_id, $regenerar = false ) {
		$token = get_user_meta( $user_id, 'tk_qr', true );
		if ( ! $token || $regenerar ) {
			$token = 'TK' . strtoupper( bin2hex( random_bytes( 16 ) ) );
			update_user_meta( $user_id, 'tk_qr', $token );
		}
		return $token;
	}

	/**
	 * Busca al socio a partir de lo que lee el terminal.
	 * Fase 1: UID de la tarjeta o token QR. La validación criptográfica del
	 * NTAG 424 DNA (SUN/SDM) se añadirá aquí cuando lleguen las tarjetas.
	 *
	 * @return array|WP_Error ['user_id', 'soporte', 'tarjeta_id']
	 */
	public static function identify( $codigo ) {
		global $wpdb;
		// Códigos alfanuméricos tal cual (p. ej. «TNLGSz64»); la búsqueda no distingue mayúsculas.
		$codigo = preg_replace( '/[^A-Za-z0-9]/', '', (string) $codigo );
		if ( '' === $codigo ) {
			return new WP_Error( 'tk_no_identificado', 'Falta la tarjeta o el QR.', array( 'status' => 400 ) );
		}

		if ( 0 === strpos( strtoupper( $codigo ), 'TK' ) && strlen( $codigo ) === 34 && ctype_xdigit( substr( $codigo, 2 ) ) ) {
			$codigo = strtoupper( $codigo );
			$users = get_users( array( 'meta_key' => 'tk_qr', 'meta_value' => $codigo, 'number' => 1, 'fields' => 'ID' ) );
			if ( $users ) {
				return array( 'user_id' => (int) $users[0], 'soporte' => 'qr', 'tarjeta_id' => null );
			}
			return new WP_Error( 'tk_no_identificado', 'QR no reconocido o caducado.', array( 'status' => 404 ) );
		}

		$t = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . TK_DB::t( 'tarjetas' ) . ' WHERE uid = %s', $codigo ), ARRAY_A );
		if ( ! $t ) {
			return new WP_Error( 'tk_no_identificado', 'Tarjeta no registrada.', array( 'status' => 404 ) );
		}
		if ( 'sin_asignar' === $t['estado'] ) {
			return new WP_Error( 'tk_sin_asignar', 'Pulsera sin asignar a ningún socio.', array( 'status' => 403 ) );
		}
		if ( 'activa' !== $t['estado'] ) {
			return new WP_Error( 'tk_bloqueada', 'Tarjeta bloqueada.', array( 'status' => 403 ) );
		}
		return array( 'user_id' => (int) $t['user_id'], 'soporte' => $t['formato'], 'tarjeta_id' => (int) $t['id'] );
	}

	public static function cards( $user_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . TK_DB::t( 'tarjetas' ) . ' WHERE user_id = %d ORDER BY id DESC', $user_id ), ARRAY_A );
	}

	public static function add_card( $user_id, $uid, $formato = 'tarjeta' ) {
		global $wpdb;
		$uid = preg_replace( '/[^A-Za-z0-9]/', '', (string) $uid );
		if ( strlen( $uid ) < 4 || strlen( $uid ) > 64 || ! get_userdata( $user_id ) ) {
			return new WP_Error( 'tk_invalido', 'UID o socio no válido.' );
		}
		$ok = $wpdb->insert( TK_DB::t( 'tarjetas' ), array(
			'user_id' => (int) $user_id,
			'uid'     => $uid,
			'formato' => in_array( $formato, array( 'tarjeta', 'llavero', 'pulsera', 'pegatina' ), true ) ? $formato : 'tarjeta',
			'estado'  => 'activa',
			'creado'  => current_time( 'mysql', true ),
		) );
		return $ok ? (int) $wpdb->insert_id : new WP_Error( 'tk_duplicada', 'Esa tarjeta ya está registrada.' );
	}

	/** Bloquea o reactiva. Si $user_id se indica, solo si la tarjeta es suya. */
	public static function set_card_state( $card_id, $estado, $user_id = null ) {
		global $wpdb;
		$where = array( 'id' => (int) $card_id );
		if ( $user_id ) {
			$where['user_id'] = (int) $user_id;
		}
		return (bool) $wpdb->update( TK_DB::t( 'tarjetas' ), array( 'estado' => $estado ), $where );
	}

	public static function set_pin( $user_id, $pin ) {
		update_user_meta( $user_id, 'tk_pin', wp_hash_password( $pin ) );
	}

	/** Comprueba usuario + PIN de un operador para los terminales con token. */
	public static function check_operator( $user_id, $pin ) {
		$user = get_userdata( (int) $user_id );
		$hash = $user ? get_user_meta( $user->ID, 'tk_pin', true ) : '';
		if ( ! $user || ! $hash || ! user_can( $user, 'tk_cobrar' ) || ! wp_check_password( (string) $pin, $hash ) ) {
			return false;
		}
		return $user->ID;
	}

	/** Terminales: el token se muestra una vez al crearlo; se guarda su hash. */
	public static function create_terminal( $nombre ) {
		global $wpdb;
		$token = bin2hex( random_bytes( 24 ) );
		$wpdb->insert( TK_DB::t( 'terminales' ), array(
			'nombre'     => sanitize_text_field( $nombre ),
			'token_hash' => hash( 'sha256', $token ),
			'activo'     => 1,
			'creado'     => current_time( 'mysql', true ),
		) );
		return array( 'id' => (int) $wpdb->insert_id, 'token' => $token );
	}

	public static function terminal_from_token( $token ) {
		global $wpdb;
		if ( ! $token ) {
			return null;
		}
		$t = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . TK_DB::t( 'terminales' ) . ' WHERE token_hash = %s AND activo = 1', hash( 'sha256', $token ) ), ARRAY_A );
		if ( $t ) {
			$wpdb->update( TK_DB::t( 'terminales' ), array( 'ultimo_uso' => current_time( 'mysql', true ) ), array( 'id' => $t['id'] ) );
		}
		return $t;
	}
}
