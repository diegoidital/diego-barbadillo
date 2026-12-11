<?php
defined( 'ABSPATH' ) || exit;

/**
 * Recargas por TPV. El saldo SOLO se abona cuando Redsys confirma el pago con una
 * notificación firmada a este servidor, nunca por lo que diga el navegador del socio.
 */
class TKTPV {

	/** Datos públicos del entorno de pruebas de Redsys (no mueven dinero). */
	const PRUEBAS = array( 'fuc' => '999008881', 'terminal' => '1', 'clave' => 'sq7HjrUOBfKmC576ILgskD5srU870gJ7' );

	public static function t() {
		global $wpdb;
		return $wpdb->prefix . 'tk_tpv_pedidos';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( 'CREATE TABLE ' . self::t() . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			pedido VARCHAR(12) NOT NULL,
			user_id BIGINT UNSIGNED NOT NULL,
			importe BIGINT NOT NULL,
			pruebas TINYINT(1) NOT NULL DEFAULT 1,
			estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
			respuesta VARCHAR(10) NULL,
			autorizacion VARCHAR(20) NULL,
			movimiento_id BIGINT UNSIGNED NULL,
			creado DATETIME NOT NULL,
			actualizado DATETIME NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY pedido (pedido),
			KEY user_id (user_id)
		) ENGINE=InnoDB " . $wpdb->get_charset_collate() . ';' );
		update_option( 'tktpv_db', TKTPV_DB );
	}

	public static function opt( $k ) {
		$o = wp_parse_args( get_option( 'tktpv', array() ), array( 'modo' => 'no', 'fuc' => '', 'terminal' => '1', 'clave' => '', 'nombre' => get_bloginfo( 'name' ) ) );
		return $o[ $k ];
	}

	/** Credenciales según el modo: en pruebas, las públicas de Redsys. */
	private static function cred() {
		return 'pruebas' === self::opt( 'modo' )
			? self::PRUEBAS
			: array( 'fuc' => self::opt( 'fuc' ), 'terminal' => self::opt( 'terminal' ), 'clave' => self::opt( 'clave' ) );
	}

	public static function init() {
		add_filter( 'tk_modo_recarga', function ( $m ) { return 'no' === self::opt( 'modo' ) ? $m : 'tpv'; } );
		add_filter( 'tk_es_prueba', function ( $p ) { return 'no' === self::opt( 'modo' ) ? $p : 'pruebas' === self::opt( 'modo' ); } );
		add_filter( 'tk_recarga_iniciar', array( __CLASS__, 'iniciar' ), 10, 3 );
		add_action( 'rest_api_init', function () {
			register_rest_route( 'tk-tpv/v1', '/notificacion', array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'notificacion' ),
				'permission_callback' => '__return_true', // la seguridad es la firma de Redsys
			) );
		} );
		add_action( 'admin_menu', function () {
			add_submenu_page( 'tk', 'TPV', 'TPV', 'tk_gestionar', 'tk-tpv', array( __CLASS__, 'page' ) );
		}, 20 );
		add_action( 'admin_post_tktpv_guardar', array( __CLASS__, 'guardar' ) );
	}

	/** Crea el pedido y devuelve el formulario para enviar al socio a Redsys. */
	public static function iniciar( $res, $user_id, $importe ) {
		global $wpdb;
		$c = self::cred();
		if ( ! $c['fuc'] || ! $c['clave'] ) {
			return new WP_Error( 'tktpv_conf', 'El TPV no está configurado.', array( 'status' => 503 ) );
		}
		// Número de pedido: 12 caracteres, los 4 primeros cifras (requisito de Redsys).
		do {
			$pedido = sprintf( '%04d', wp_rand( 0, 9999 ) ) . strtoupper( wp_generate_password( 8, false ) );
		} while ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t() . ' WHERE pedido = %s', $pedido ) ) );
		$wpdb->insert( self::t(), array(
			'pedido'  => $pedido,
			'user_id' => (int) $user_id,
			'importe' => (int) $importe,
			'pruebas' => 'pruebas' === self::opt( 'modo' ) ? 1 : 0,
			'creado'  => current_time( 'mysql', true ),
		) );
		$vuelta = home_url( tk_setting( 'url_socios' ) );
		$datos  = array(
			'DS_MERCHANT_AMOUNT'             => (string) (int) $importe, // céntimos de euro: 1 token = 1 €
			'DS_MERCHANT_ORDER'              => $pedido,
			'DS_MERCHANT_MERCHANTCODE'       => $c['fuc'],
			'DS_MERCHANT_CURRENCY'           => '978',
			'DS_MERCHANT_TRANSACTIONTYPE'    => '0',
			'DS_MERCHANT_TERMINAL'           => $c['terminal'],
			'DS_MERCHANT_MERCHANTURL'        => rest_url( 'tk-tpv/v1/notificacion' ),
			'DS_MERCHANT_URLOK'              => add_query_arg( 'tk_pago', 'ok', $vuelta ),
			'DS_MERCHANT_URLKO'              => add_query_arg( 'tk_pago', 'ko', $vuelta ),
			'DS_MERCHANT_CONSUMERLANGUAGE'   => '001',
			'DS_MERCHANT_PRODUCTDESCRIPTION' => 'Recarga de saldo: ' . tk_fmt( $importe ) . ' €',
			'DS_MERCHANT_MERCHANTNAME'       => self::opt( 'nombre' ),
		);
		return array(
			'redirect' => array(
				'url'    => 'pruebas' === self::opt( 'modo' ) ? TKTPV_Redsys::URL_PRUEBAS : TKTPV_Redsys::URL_REAL,
				'params' => TKTPV_Redsys::formulario( $datos, $c['clave'] ),
			),
		);
	}

	/** Notificación de Redsys (servidor a servidor). Abona los tokens una sola vez. */
	public static function notificacion( WP_REST_Request $req ) {
		global $wpdb;
		$c     = self::cred();
		$datos = TKTPV_Redsys::verificar( $req->get_param( 'Ds_MerchantParameters' ), $req->get_param( 'Ds_Signature' ), $c['clave'] );
		if ( is_wp_error( $datos ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 400 );
		}
		$p = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE pedido = %s', $datos['Ds_Order'] ), ARRAY_A );
		if ( ! $p ) {
			return new WP_REST_Response( array( 'ok' => false ), 404 );
		}
		$resp  = (int) ( $datos['Ds_Response'] ?? 9999 );
		$ok    = $resp >= 0 && $resp <= 99
			&& (int) ( $datos['Ds_Amount'] ?? -1 ) === (int) $p['importe']
			&& (string) ( $datos['Ds_MerchantCode'] ?? '' ) === (string) $c['fuc'];
		$cambios = array(
			'respuesta'    => substr( (string) ( $datos['Ds_Response'] ?? '' ), 0, 10 ),
			'autorizacion' => substr( sanitize_text_field( (string) ( $datos['Ds_AuthorisationCode'] ?? '' ) ), 0, 20 ),
			'actualizado'  => current_time( 'mysql', true ),
		);
		if ( $ok ) {
			$mov = TK_Ledger::apply( array(
				'user_id'     => (int) $p['user_id'],
				'tipo'        => 'recarga',
				'importe'     => (int) $p['importe'],
				'simulado'    => (int) $p['pruebas'],
				'referencia'  => 'TPV ' . $p['pedido'] . ( $cambios['autorizacion'] ? ' · aut. ' . $cambios['autorizacion'] : '' ),
				'clave_unica' => 'tpv-' . $p['pedido'], // una sola vez aunque Redsys repita el aviso
				'operador_id' => (int) $p['user_id'],
			) );
			if ( is_wp_error( $mov ) ) {
				return new WP_REST_Response( array( 'ok' => false ), 500 );
			}
			$cambios['estado']        = 'pagado';
			$cambios['movimiento_id'] = (int) $mov['id'];
		} elseif ( 'pagado' !== $p['estado'] ) {
			$cambios['estado'] = 'fallido';
		}
		$wpdb->update( self::t(), $cambios, array( 'id' => $p['id'] ) );
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	public static function guardar() {
		if ( ! current_user_can( 'tk_gestionar' ) ) {
			wp_die( 'No autorizado' );
		}
		check_admin_referer( 'tktpv' );
		$p    = wp_unslash( $_POST );
		$modo = in_array( $p['modo'] ?? '', array( 'no', 'pruebas', 'real' ), true ) ? $p['modo'] : 'no';
		$o    = array(
			'modo'     => $modo,
			'fuc'      => preg_replace( '/\D/', '', $p['fuc'] ?? '' ),
			'terminal' => preg_replace( '/\D/', '', $p['terminal'] ?? '1' ) ?: '1',
			'clave'    => '' !== trim( $p['clave'] ?? '' ) ? trim( $p['clave'] ) : self::opt( 'clave' ),
			'nombre'   => sanitize_text_field( $p['nombre'] ?? '' ),
		);
		if ( 'real' === $modo && ( ! $o['fuc'] || ! $o['clave'] ) ) {
			$o['modo'] = self::opt( 'modo' );
			update_option( 'tktpv', $o );
			wp_safe_redirect( admin_url( 'admin.php?page=tk-tpv&tktpv=falta' ) );
			exit;
		}
		update_option( 'tktpv', $o );
		wp_safe_redirect( admin_url( 'admin.php?page=tk-tpv&tktpv=ok' ) );
		exit;
	}

	public static function page() {
		global $wpdb;
		echo '<div class="wrap"><h1>TPV (Redsys)</h1>';
		if ( isset( $_GET['tktpv'] ) ) {
			echo 'ok' === $_GET['tktpv']
				? '<div class="notice notice-success"><p>Guardado.</p></div>'
				: '<div class="notice notice-error"><p>Para el modo real hacen falta el número de comercio (FUC) y la clave de firma que da el banco.</p></div>';
		}
		$m = self::opt( 'modo' );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tktpv_guardar">';
		wp_nonce_field( 'tktpv' );
		echo '<table class="form-table">';
		echo '<tr><th>Recargas</th><td>';
		foreach ( array(
			'no'      => 'Simuladas (sin TPV)',
			'pruebas' => 'TPV en entorno de pruebas de Redsys: tarjetas de prueba, no se cobra dinero real',
			'real'    => 'TPV real: se cobra de verdad',
		) as $k => $txt ) {
			echo '<label style="display:block;margin:.3em 0"><input type="radio" name="modo" value="' . esc_attr( $k ) . '"' . checked( $m, $k, false ) . '> ' . esc_html( $txt ) . '</label>';
		}
		echo '</td></tr>';
		echo '<tr><th>Nombre del comercio</th><td><input name="nombre" class="regular-text" value="' . esc_attr( self::opt( 'nombre' ) ) . '"></td></tr>';
		echo '<tr><th>Número de comercio (FUC)</th><td><input name="fuc" value="' . esc_attr( self::opt( 'fuc' ) ) . '"> <span class="description">Lo da el banco. Solo para el modo real.</span></td></tr>';
		echo '<tr><th>Terminal</th><td><input name="terminal" size="4" value="' . esc_attr( self::opt( 'terminal' ) ) . '"></td></tr>';
		echo '<tr><th>Clave de firma (SHA-256)</th><td><input name="clave" type="password" class="regular-text" autocomplete="new-password" placeholder="' . ( self::opt( 'clave' ) ? 'Guardada. Escribe otra para cambiarla' : '' ) . '"></td></tr>';
		echo '</table>';
		submit_button( 'Guardar' );
		echo '</form>';
		echo '<p><strong>Entorno de pruebas:</strong> usa los datos públicos de pruebas de Redsys, no hace falta rellenar nada. Tarjeta de prueba: <code>4548 8100 0000 0003</code>, caducidad <code>12/49</code>, CVV <code>123</code>. Las recargas quedan marcadas como «(prueba)» y se deshacen con «Deshacer movimientos de prueba» en Ajustes.</p>';
		echo '<p>Dirección de notificación (por si el banco la pide): <code>' . esc_html( rest_url( 'tk-tpv/v1/notificacion' ) ) . '</code></p>';

		$rows = $wpdb->get_results( 'SELECT p.*, u.display_name FROM ' . self::t() . " p LEFT JOIN {$wpdb->users} u ON u.ID = p.user_id ORDER BY p.id DESC LIMIT 200", ARRAY_A );
		echo '<h2>Últimos pedidos</h2><table class="widefat striped"><thead><tr><th>Fecha (UTC)</th><th>Pedido</th><th>Socio</th><th>Importe</th><th>Entorno</th><th>Estado</th><th>Respuesta</th><th>Autorización</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="8">Todavía no hay pedidos.</td></tr>';
		}
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( $r['creado'] ) . '</td><td><code>' . esc_html( $r['pedido'] ) . '</code></td><td>' . esc_html( $r['display_name'] ) . '</td><td>' . esc_html( tk_fmt( $r['importe'] ) ) . ' €</td><td>' . ( $r['pruebas'] ? 'Pruebas' : 'Real' ) . '</td><td>' . esc_html( $r['estado'] ) . '</td><td>' . esc_html( $r['respuesta'] ) . '</td><td>' . esc_html( $r['autorizacion'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
