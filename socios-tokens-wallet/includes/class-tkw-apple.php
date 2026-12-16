<?php
defined( 'ABSPATH' ) || exit;

/**
 * Pases de Apple Wallet (.pkpass): un zip con pass.json, imágenes, manifest.json
 * (SHA-1 de cada archivo) y la firma PKCS#7 del manifest con el certificado
 * «Pass Type ID» de la cuenta de Apple Developer y el certificado intermedio WWDR de Apple.
 */
class TKW_Apple {

	/**
	 * @param array  $c    Ajustes: pass_type, team, org, p12 (binario), p12_pass, wwdr (PEM).
	 * @param array  $pase Datos del pase (ver TKW::datos()).
	 * @return string|WP_Error Contenido binario del .pkpass.
	 */
	public static function crear( $c, $pase ) {
		if ( ! class_exists( 'ZipArchive' ) || ! function_exists( 'openssl_pkcs7_sign' ) ) {
			return new WP_Error( 'tkw_php', 'El servidor necesita las extensiones PHP zip y openssl.' );
		}
		$certs = array();
		if ( ! empty( $c['cert_pem'] ) ) { // claves de prueba generadas aquí (no son de Apple)
			$certs = array( 'cert' => $c['cert_pem'], 'pkey' => $c['pkey_pem'] );
		} elseif ( ! openssl_pkcs12_read( $c['p12'], $certs, $c['p12_pass'] ) ) {
			return new WP_Error( 'tkw_p12', 'No se puede abrir el certificado .p12 de Apple: revisa el archivo y la contraseña.' );
		}

		$campos = array( 'primaryFields' => array( array( 'key' => 'titulo', 'label' => $pase['etiqueta'], 'value' => $pase['titulo'] ) ) );
		foreach ( $pase['datos'] as $i => $d ) {
			$campos[ $i < 2 ? 'secondaryFields' : 'auxiliaryFields' ][] = array( 'key' => 'd' . $i, 'label' => $d[0], 'value' => $d[1] );
		}
		$campos['backFields'] = array( array( 'key' => 'ayuda', 'label' => 'Cómo se usa', 'value' => $pase['ayuda'] ) );

		$json = array(
			'formatVersion'      => 1,
			'passTypeIdentifier' => $c['pass_type'],
			'teamIdentifier'     => $c['team'],
			'serialNumber'       => $pase['codigo'],
			'organizationName'   => $c['org'],
			'description'        => $pase['titulo'],
			'logoText'           => $c['org'],
			'foregroundColor'    => 'rgb(255,255,255)',
			'labelColor'         => 'rgb(215,138,30)',
			'backgroundColor'    => 'rgb(31,40,75)',
			'barcodes'           => array( array( 'format' => 'PKBarcodeFormatQR', 'message' => $pase['codigo'], 'messageEncoding' => 'iso-8859-1' ) ),
			'barcode'            => array( 'format' => 'PKBarcodeFormatQR', 'message' => $pase['codigo'], 'messageEncoding' => 'iso-8859-1' ),
			( 'socio' === $pase['clase'] ? 'generic' : 'eventTicket' ) => $campos,
		);
		if ( ! empty( $pase['fecha_iso'] ) ) {
			$json['relevantDate'] = $pase['fecha_iso'];
		}

		$archivos = array( 'pass.json' => wp_json_encode( $json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		foreach ( array( 'icon.png', 'icon@2x.png', 'logo.png', 'logo@2x.png' ) as $img ) {
			$archivos[ $img ] = file_get_contents( TKW_DIR . '/assets/' . $img );
		}
		$manifest = array();
		foreach ( $archivos as $n => $b ) {
			$manifest[ $n ] = sha1( $b );
		}
		$archivos['manifest.json'] = wp_json_encode( $manifest, JSON_UNESCAPED_SLASHES );

		$firma = self::firmar( $archivos['manifest.json'], $certs['cert'], $certs['pkey'], $c['wwdr'] );
		if ( is_wp_error( $firma ) ) {
			return $firma;
		}
		$archivos['signature'] = $firma;

		$tmp = wp_tempnam( 'tkw' );
		$zip = new ZipArchive();
		$zip->open( $tmp, ZipArchive::OVERWRITE );
		foreach ( $archivos as $n => $b ) {
			$zip->addFromString( $n, $b );
		}
		$zip->close();
		$out = file_get_contents( $tmp );
		@unlink( $tmp );
		return $out;
	}

	/** Firma PKCS#7 separada (DER) del manifest. */
	public static function firmar( $manifest, $cert, $pkey, $wwdr_pem ) {
		$in    = wp_tempnam( 'tkwm' );
		$out   = wp_tempnam( 'tkws' );
		$extra = wp_tempnam( 'tkwc' );
		file_put_contents( $in, $manifest );
		file_put_contents( $extra, $wwdr_pem );
		$ok  = openssl_pkcs7_sign( $in, $out, $cert, $pkey, array(), PKCS7_BINARY | PKCS7_DETACHED, $extra );
		$smime = $ok ? file_get_contents( $out ) : '';
		@unlink( $in );
		@unlink( $out );
		@unlink( $extra );
		if ( ! $ok ) {
			return new WP_Error( 'tkw_firma', 'No se pudo firmar el pase: ' . openssl_error_string() );
		}
		// La salida es S/MIME: la firma va en base64 en la parte «smime.p7s».
		$p = strpos( $smime, 'filename="smime.p7s"' );
		if ( false === $p ) {
			return new WP_Error( 'tkw_firma', 'Firma con formato inesperado.' );
		}
		$b64 = substr( $smime, $p + strlen( 'filename="smime.p7s"' ) );
		$b64 = substr( $b64, 0, strpos( $b64, "\n------" ) ?: strlen( $b64 ) );
		return base64_decode( preg_replace( '/\s+/', '', $b64 ) );
	}
}
