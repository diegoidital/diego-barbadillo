<?php
defined( 'ABSPATH' ) || exit;

/**
 * Une Socios Tokens con Apple Wallet y Google Wallet:
 * - Ajustes en Monedero → Wallet (credenciales de la falla como emisora de los pases).
 * - Botones «Añadir a Apple Wallet / Google Wallet» bajo cada QR del área de socio.
 * - Solo el propio socio puede descargar el pase de sus QR.
 */
class TKW {

	const OPT = 'tkw_ajustes';
	const NS  = 'tk-wallet/v1';

	public static function init() {
		add_filter( 'tk_wallet', array( __CLASS__, 'front' ) );
		add_action( 'rest_api_init', function () {
			foreach ( array( 'apple', 'google' ) as $tipo ) {
				register_rest_route( self::NS, '/' . $tipo . '/(?P<codigo>[A-Za-z0-9]{4,64})', array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, $tipo ),
					'permission_callback' => 'is_user_logged_in',
				) );
			}
		} );
		add_action( 'admin_menu', function () {
			add_submenu_page( 'tk', 'Wallet', 'Wallet', 'tk_gestionar', 'tk-wallet', array( __CLASS__, 'page' ) );
		}, 21 );
		add_action( 'admin_post_tkw_guardar', array( __CLASS__, 'guardar' ) );
	}

	public static function ajustes() {
		return wp_parse_args( get_option( self::OPT, array() ), array(
			'apple_on' => 0, 'pass_type' => '', 'team' => '', 'p12' => '', 'p12_pass' => '', 'wwdr' => '',
			'google_on' => 0, 'issuer' => '', 'cuenta' => '',
			'org' => get_bloginfo( 'name' ),
		) );
	}

	public static function apple_listo( $c = null ) {
		$c = $c ?: self::ajustes();
		return $c['apple_on'] && $c['pass_type'] && $c['team'] && $c['p12'] && $c['wwdr'];
	}

	public static function google_listo( $c = null ) {
		$c = $c ?: self::ajustes();
		return $c['google_on'] && $c['issuer'] && $c['cuenta'];
	}

	/** Lo que necesita el área de socio para pintar los botones. */
	public static function front() {
		$c = self::ajustes();
		if ( ! self::apple_listo( $c ) && ! self::google_listo( $c ) ) {
			return null;
		}
		return array(
			'apple'  => self::apple_listo( $c ),
			'google' => self::google_listo( $c ),
			'url'    => esc_url_raw( rest_url( self::NS ) ),
		);
	}

	/**
	 * Datos del pase a partir del código, solo si es del usuario.
	 * @return array|WP_Error
	 */
	public static function datos( $codigo, $uid ) {
		global $wpdb;
		$codigo = preg_replace( '/[^A-Za-z0-9]/', '', $codigo );
		$u      = get_userdata( $uid );
		$nombre = trim( $u->first_name . ' ' . $u->last_name ) ?: $u->display_name;

		if ( $codigo && get_user_meta( $uid, 'tk_qr', true ) === $codigo ) {
			$num = get_user_meta( $uid, 'tk_numero_socio', true );
			return array(
				'clase' => 'socio', 'codigo' => $codigo, 'etiqueta' => 'Socio', 'titulo' => $nombre,
				'datos' => array_values( array_filter( array( $num ? array( 'Nº de socio', (string) $num ) : null, array( 'Uso', 'Pago en la barra' ) ) ) ),
				'ayuda' => 'Enseña este QR en la barra para pagar con tu saldo. Si generas un código nuevo en la web, este pase deja de valer: añade el nuevo.',
			);
		}

		$t = $wpdb->get_row( $wpdb->prepare(
			'SELECT i.codigo, i.validado, i.creado, COALESCE(e.titulo, i.titulo) AS titulo, e.fecha, e.hora, e.lugar, COALESCE(e.tipo, \'comida\') AS tipo FROM ' . TK_DB::t( 'inscripciones' ) . ' i LEFT JOIN ' . TK_DB::t( 'eventos' ) . ' e ON e.id = i.evento_id WHERE i.codigo = %s AND i.user_id = %d',
			$codigo, $uid
		), ARRAY_A );
		if ( ! $t ) {
			return new WP_Error( 'tkw_404', 'Ese QR no es tuyo o ya no existe.', array( 'status' => 404 ) );
		}
		if ( $t['validado'] ) {
			return new WP_Error( 'tkw_usado', 'Este QR ya se ha usado.', array( 'status' => 410 ) );
		}
		$comida = 'comida' === $t['tipo'];
		$datos  = array();
		if ( $t['fecha'] ) {
			$datos[] = array( 'Fecha', wp_date( 'j \d\e F', strtotime( $t['fecha'] . ' 12:00' ) ) );
		}
		if ( $t['hora'] ) {
			$datos[] = array( 'Hora', $t['hora'] );
		}
		if ( $t['lugar'] ) {
			$datos[] = array( 'Lugar', $t['lugar'] );
		}
		$datos[] = array( 'Titular', $nombre );
		$hora    = $t['hora'] && preg_match( '/^(\d{1,2}):(\d{2})/', $t['hora'], $m ) ? sprintf( '%02d:%s', $m[1], $m[2] ) : '12:00';
		return array(
			'clase'     => 'ticket',
			'codigo'    => $codigo,
			'etiqueta'  => $comida ? 'Comida' : 'Entrada',
			'titulo'    => $t['titulo'],
			'datos'     => $datos,
			'fecha_iso' => $t['fecha'] ? wp_date( 'c', strtotime( $t['fecha'] . ' ' . $hora ) ) : '',
			'ayuda'     => $comida ? 'Enseña este QR para recoger la comida. Vale una sola vez.' : 'Enseña este QR en la entrada. Vale una sola vez.',
		);
	}

	public static function apple( WP_REST_Request $r ) {
		$c = self::ajustes();
		if ( ! self::apple_listo( $c ) ) {
			return new WP_Error( 'tkw_off', 'Apple Wallet no está activado.', array( 'status' => 503 ) );
		}
		$pase = self::datos( $r['codigo'], get_current_user_id() );
		if ( is_wp_error( $pase ) ) {
			return $pase;
		}
		$c['p12'] = base64_decode( $c['p12'] );
		$bin      = TKW_Apple::crear( $c, $pase );
		if ( is_wp_error( $bin ) ) {
			return $bin;
		}
		nocache_headers();
		header( 'Content-Type: application/vnd.apple.pkpass' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $pase['titulo'] ?: 'pase' ) . '.pkpass"' );
		header( 'Content-Length: ' . strlen( $bin ) );
		echo $bin; // phpcs:ignore
		exit;
	}

	public static function google( WP_REST_Request $r ) {
		$c = self::ajustes();
		if ( ! self::google_listo( $c ) ) {
			return new WP_Error( 'tkw_off', 'Google Wallet no está activado.', array( 'status' => 503 ) );
		}
		$pase = self::datos( $r['codigo'], get_current_user_id() );
		if ( is_wp_error( $pase ) ) {
			return $pase;
		}
		$url = TKW_Google::enlace( $c, $pase );
		if ( is_wp_error( $url ) ) {
			return $url;
		}
		wp_redirect( $url ); // phpcs:ignore -- dominio fijo de Google
		exit;
	}

	/* ---------- Ajustes ---------- */

	public static function page() {
		$c = self::ajustes();
		$msg = isset( $_GET['tkw'] ) ? sanitize_text_field( wp_unslash( $_GET['tkw'] ) ) : '';
		echo '<div class="wrap"><h1>Wallet</h1>';
		if ( $msg ) {
			echo '<div class="notice notice-' . ( 0 === strpos( $msg, 'Error' ) ? 'error' : 'success' ) . '"><p>' . esc_html( $msg ) . '</p></div>';
		}
		echo '<p>Con esto, cada socio puede guardar su QR de pago y los QR de sus entradas y comidas en la app Cartera del iPhone o en Google Wallet. Hacen falta las cuentas de la falla como emisora de los pases. Mientras no estén, los botones no aparecen y el resto funciona igual.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data">';
		wp_nonce_field( 'tkw' );
		echo '<input type="hidden" name="action" value="tkw_guardar">';
		echo '<table class="form-table"><tr><th>Nombre en los pases</th><td><input name="org" class="regular-text" value="' . esc_attr( $c['org'] ) . '"></td></tr></table>';

		echo '<h2>Apple Wallet ' . ( self::apple_listo( $c ) ? '<span style="color:#2e7d32">· activo</span>' : '' ) . '</h2>';
		echo '<p class="description">Necesita una cuenta de Apple Developer (99 $ al año). En ella: Certificates, Identifiers &amp; Profiles → Identifiers → «Pass Type IDs» → crear uno (p. ej. pass.es.fallatelefonica.socios), generar su certificado y exportarlo desde el Llavero del Mac como .p12 con contraseña. El certificado intermedio «Apple WWDR G4» se descarga de apple.com/certificateauthority.</p>';
		echo '<table class="form-table">';
		echo '<tr><th>Activar</th><td><label><input type="checkbox" name="apple_on" value="1"' . checked( $c['apple_on'], 1, false ) . '> Mostrar «Añadir a Apple Wallet»</label></td></tr>';
		echo '<tr><th>Pass Type ID</th><td><input name="pass_type" class="regular-text" placeholder="pass.es.fallatelefonica.socios" value="' . esc_attr( $c['pass_type'] ) . '"></td></tr>';
		echo '<tr><th>Team ID</th><td><input name="team" class="regular-text" placeholder="10 caracteres" value="' . esc_attr( $c['team'] ) . '"></td></tr>';
		echo '<tr><th>Certificado .p12</th><td><input type="file" name="p12" accept=".p12,.pfx"> ' . ( $c['p12'] ? '✓ cargado' : 'sin cargar' ) . '<br><input type="password" name="p12_pass" autocomplete="new-password" placeholder="' . ( $c['p12_pass'] ? 'Contraseña guardada (déjalo vacío para mantenerla)' : 'Contraseña del .p12' ) . '" class="regular-text"></td></tr>';
		echo '<tr><th>Certificado WWDR</th><td><input type="file" name="wwdr" accept=".cer,.pem,.crt"> ' . ( $c['wwdr'] ? '✓ cargado' : 'sin cargar' ) . '</td></tr>';
		echo '</table>';

		echo '<h2>Google Wallet ' . ( self::google_listo( $c ) ? '<span style="color:#2e7d32">· activo</span>' : '' ) . '</h2>';
		echo '<p class="description">Necesita una cuenta de emisor en la consola de Google Pay y Wallet (gratis, Google la revisa) y una cuenta de servicio de Google Cloud con la API de Google Wallet activada, añadida como usuario en la consola del emisor. Descarga su clave en JSON.</p>';
		echo '<table class="form-table">';
		echo '<tr><th>Activar</th><td><label><input type="checkbox" name="google_on" value="1"' . checked( $c['google_on'], 1, false ) . '> Mostrar «Añadir a Google Wallet»</label></td></tr>';
		echo '<tr><th>Issuer ID</th><td><input name="issuer" class="regular-text" placeholder="3388000000012345678" value="' . esc_attr( $c['issuer'] ) . '"></td></tr>';
		echo '<tr><th>Clave de la cuenta de servicio (JSON)</th><td><input type="file" name="cuenta" accept=".json"> ' . ( $c['cuenta'] ? '✓ cargada (' . esc_html( json_decode( $c['cuenta'], true )['client_email'] ?? '' ) . ')' : 'sin cargar' ) . '</td></tr>';
		echo '</table>';

		echo '<p><button class="button button-primary">Guardar</button> <button class="button" name="probar" value="1">Guardar y probar</button></p>';
		echo '<p class="description">«Probar» crea un pase con tu propio QR de pago para comprobar que los certificados y la clave funcionan.</p>';
		echo '</form></div>';
	}

	public static function guardar() {
		if ( ! current_user_can( 'tk_gestionar' ) ) {
			wp_die( 'Sin permiso' );
		}
		check_admin_referer( 'tkw' );
		$c = self::ajustes();
		$p = wp_unslash( $_POST );
		$c['org']       = sanitize_text_field( $p['org'] ?? '' ) ?: get_bloginfo( 'name' );
		$c['apple_on']  = empty( $p['apple_on'] ) ? 0 : 1;
		$c['pass_type'] = sanitize_text_field( $p['pass_type'] ?? '' );
		$c['team']      = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $p['team'] ?? '' ) );
		if ( ! empty( $p['p12_pass'] ) ) {
			$c['p12_pass'] = (string) $p['p12_pass'];
		}
		$c['google_on'] = empty( $p['google_on'] ) ? 0 : 1;
		$c['issuer']    = preg_replace( '/\D/', '', $p['issuer'] ?? '' );

		$err = array();
		$f   = function ( $k ) { return ! empty( $_FILES[ $k ]['tmp_name'] ) && is_uploaded_file( $_FILES[ $k ]['tmp_name'] ) ? file_get_contents( $_FILES[ $k ]['tmp_name'] ) : null; };
		if ( null !== ( $b = $f( 'p12' ) ) ) {
			$c['p12'] = base64_encode( $b );
		}
		if ( null !== ( $b = $f( 'wwdr' ) ) ) {
			// Apple lo da en DER (.cer); se guarda en PEM.
			$c['wwdr'] = false !== strpos( $b, '-----BEGIN' ) ? $b : "-----BEGIN CERTIFICATE-----\n" . chunk_split( base64_encode( $b ), 64, "\n" ) . "-----END CERTIFICATE-----\n";
		}
		if ( null !== ( $b = $f( 'cuenta' ) ) ) {
			$j = json_decode( $b, true );
			if ( empty( $j['client_email'] ) || empty( $j['private_key'] ) ) {
				$err[] = 'el JSON no es una clave de cuenta de servicio';
			} else {
				$c['cuenta'] = $b;
			}
		}
		update_option( self::OPT, $c, false );

		if ( ! empty( $p['probar'] ) ) {
			$cc   = $c;
			$cc['p12'] = base64_decode( $c['p12'] );
			$pase = self::datos( TK_Members::qr_token( get_current_user_id() ), get_current_user_id() );
			if ( $c['apple_on'] ) {
				$r = self::apple_listo( $c ) ? TKW_Apple::crear( $cc, $pase ) : new WP_Error( 'x', 'faltan datos' );
				$err[] = is_wp_error( $r ) ? 'Apple: ' . $r->get_error_message() : null;
			}
			if ( $c['google_on'] ) {
				$r = self::google_listo( $c ) ? TKW_Google::enlace( $c, $pase ) : new WP_Error( 'x', 'faltan datos' );
				$err[] = is_wp_error( $r ) ? 'Google: ' . $r->get_error_message() : null;
			}
		}
		$err = array_filter( $err );
		wp_safe_redirect( add_query_arg( 'tkw', rawurlencode( $err ? 'Error: ' . implode( '; ', $err ) : ( empty( $p['probar'] ) ? 'Guardado.' : 'Guardado. La prueba ha funcionado: los pases se firman bien.' ) ), admin_url( 'admin.php?page=tk-wallet' ) ) );
		exit;
	}
}
