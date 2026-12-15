<?php
defined( 'ABSPATH' ) || exit;

/**
 * Google Wallet: enlace «Guardar en Google Wallet» con un JWT firmado con la
 * cuenta de servicio de Google Cloud vinculada al emisor (Issuer ID) de la falla.
 * El pase es de tipo genérico y va dentro del propio JWT (no hace falta llamar a la API).
 */
class TKW_Google {

	/**
	 * @param array $c    Ajustes: issuer, cuenta (JSON de la cuenta de servicio), org.
	 * @param array $pase Datos del pase.
	 * @return string|WP_Error URL para guardar el pase.
	 */
	public static function enlace( $c, $pase ) {
		$sa = json_decode( $c['cuenta'], true );
		if ( empty( $sa['client_email'] ) || empty( $sa['private_key'] ) ) {
			return new WP_Error( 'tkw_g', 'Falta la clave de la cuenta de servicio de Google.' );
		}
		$clase  = $c['issuer'] . '.socios_tokens';
		$textos = array();
		foreach ( $pase['datos'] as $i => $d ) {
			$textos[] = array( 'id' => 'd' . $i, 'header' => $d[0], 'body' => $d[1] );
		}
		$objeto = array(
			'id'                 => $c['issuer'] . '.' . preg_replace( '/[^A-Za-z0-9._-]/', '', $pase['codigo'] ),
			'classId'            => $clase,
			'state'              => 'ACTIVE',
			'cardTitle'          => self::txt( $c['org'] ),
			'subheader'          => self::txt( $pase['etiqueta'] ),
			'header'             => self::txt( $pase['titulo'] ),
			'textModulesData'    => $textos,
			'barcode'            => array( 'type' => 'QR_CODE', 'value' => $pase['codigo'] ),
			'hexBackgroundColor' => '#1F284B',
			'logo'               => array( 'sourceUri' => array( 'uri' => get_site_icon_url( 660 ) ?: TKW_URL . 'assets/logo-google.png' ) ),
		);
		$claims = array(
			'iss'     => $sa['client_email'],
			'aud'     => 'google',
			'typ'     => 'savetowallet',
			'iat'     => time(),
			'origins' => array( home_url() ),
			'payload' => array(
				'genericClasses' => array( array( 'id' => $clase ) ),
				'genericObjects' => array( $objeto ),
			),
		);
		$jwt = self::jwt( $claims, $sa['private_key'] );
		return is_wp_error( $jwt ) ? $jwt : 'https://pay.google.com/gp/v/save/' . $jwt;
	}

	private static function txt( $v ) {
		return array( 'defaultValue' => array( 'language' => 'es', 'value' => (string) $v ) );
	}

	public static function jwt( $claims, $pem ) {
		$b64 = function ( $s ) { return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' ); };
		$data = $b64( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) ) . '.' . $b64( wp_json_encode( $claims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		$key  = openssl_pkey_get_private( $pem );
		if ( ! $key || ! openssl_sign( $data, $sig, $key, OPENSSL_ALGO_SHA256 ) ) {
			return new WP_Error( 'tkw_g', 'No se pudo firmar con la clave de Google.' );
		}
		return $data . '.' . $b64( $sig );
	}
}
