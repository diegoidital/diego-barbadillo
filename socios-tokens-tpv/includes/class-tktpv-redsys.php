<?php
defined( 'ABSPATH' ) || exit;

/** Firma HMAC-SHA256 de Redsys (redirección). Sin dependencias externas. */
class TKTPV_Redsys {

	const URL_PRUEBAS = 'https://sis-t.redsys.es:25443/sis/realizarPago';
	const URL_REAL    = 'https://sis.redsys.es/sis/realizarPago';

	/** Clave del pedido: 3DES-CBC del número de pedido con la clave del comercio. */
	private static function clave_pedido( $pedido, $clave_b64 ) {
		$key  = base64_decode( $clave_b64 );
		$len  = (int) ceil( strlen( $pedido ) / 8 ) * 8;
		$data = str_pad( $pedido, $len, "\0" );
		return openssl_encrypt( $data, 'des-ede3-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_NO_PADDING, "\0\0\0\0\0\0\0\0" );
	}

	public static function firmar( $params_b64, $pedido, $clave_b64 ) {
		return base64_encode( hash_hmac( 'sha256', $params_b64, self::clave_pedido( $pedido, $clave_b64 ), true ) );
	}

	/** Parámetros listos para el formulario que se envía a Redsys. */
	public static function formulario( array $datos, $clave_b64 ) {
		$b64 = base64_encode( wp_json_encode( $datos ) );
		return array(
			'Ds_SignatureVersion'   => 'HMAC_SHA256_V1',
			'Ds_MerchantParameters' => $b64,
			'Ds_Signature'          => self::firmar( $b64, $datos['DS_MERCHANT_ORDER'], $clave_b64 ),
		);
	}

	/** Comprueba la notificación de Redsys. Devuelve los datos o WP_Error. */
	public static function verificar( $params_b64, $firma, $clave_b64 ) {
		$datos = json_decode( base64_decode( strtr( (string) $params_b64, '-_', '+/' ) ), true );
		if ( ! is_array( $datos ) || empty( $datos['Ds_Order'] ) ) {
			return new WP_Error( 'tktpv_datos', 'Notificación sin datos' );
		}
		$calc = self::firmar( $params_b64, $datos['Ds_Order'], $clave_b64 );
		if ( ! hash_equals( strtr( $calc, '+/', '-_' ), strtr( (string) $firma, '+/', '-_' ) ) ) {
			return new WP_Error( 'tktpv_firma', 'Firma no válida' );
		}
		return $datos;
	}
}
