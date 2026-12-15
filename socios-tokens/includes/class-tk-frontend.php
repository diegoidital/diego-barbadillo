<?php
defined( 'ABSPATH' ) || exit;

/** Shortcodes: [tk_area_socio] y [tk_terminal]. */
class TK_Frontend {

	public static function init() {
		add_shortcode( 'tk_area_socio', array( __CLASS__, 'area_socio' ) );
		add_shortcode( 'tk_terminal', array( __CLASS__, 'terminal' ) );
		add_shortcode( 'tk_socios', array( __CLASS__, 'router' ) );
	}

	/**
	 * Una sola página para todos: el personal que cobra ve el terminal de cobro
	 * y el socio ve su saldo, la recarga y el historial.
	 */
	public static function router() {
		if ( is_user_logged_in() && current_user_can( 'tk_gestionar' ) ) {
			// Administrador: las dos partes, separadas y explicadas.
			return '<div class="tk-bloque"><h2 class="tk-bloque-t">Área camareros</h2>'
				. '<p class="tk-bloque-d">Lo que ve el personal que cobra en la barra: elige productos, identifica al socio con su tarjeta o código y cobra.</p>'
				. self::terminal() . '</div>'
				. '<div class="tk-bloque"><h2 class="tk-bloque-t">Área de socio</h2>'
				. '<p class="tk-bloque-d">Lo que ve cada socio al entrar: su saldo, la recarga y el historial de gastos. Aquí se muestran los datos de tu propia cuenta.</p>'
				. self::area_socio() . '</div>';
		}
		if ( is_user_logged_in() && current_user_can( 'tk_cobrar' ) ) {
			return self::terminal();
		}
		if ( ! is_user_logged_in() ) {
			return self::aviso_login( 'Inicia sesión para entrar en tu área.' );
		}
		return self::area_socio();
	}

	/** Mensaje centrado y formulario de acceso. Sin formulario si ya tiene sesión. */
	private static function aviso_login( $texto, $form = true ) {
		if ( $form && ! is_user_logged_in() ) {
			return TK_Login::form( array(), $texto );
		}
		wp_enqueue_style( 'tk', TK_URL . 'assets/tk.css', array(), TK_VERSION );
		return '<div class="tk tk-login"><p class="tk-login-m">' . esc_html( $texto ) . '</p></div>';
	}

	private static function assets( $script, $data ) {
		wp_enqueue_style( 'tk', TK_URL . 'assets/tk.css', array(), TK_VERSION );
		wp_register_script( 'tk-qrcode', TK_URL . 'assets/qrcode.js', array(), '1.4.4', true );
		wp_enqueue_script( 'tk-' . $script, TK_URL . 'assets/' . $script . '.js', 'socio' === $script ? array( 'tk-qrcode' ) : array(), TK_VERSION, true );
		wp_localize_script( 'tk-' . $script, 'socio' === $script ? 'TKS' : 'TKT', array_merge( array(
			'api'   => esc_url_raw( rest_url( TK_Rest::NS ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
		), $data ) );
	}

	public static function area_socio() {
		if ( ! is_user_logged_in() ) {
			return self::aviso_login( 'Para ver tu saldo, inicia sesión.' );
		}
		$uid   = get_current_user_id();
		$cards = array_map( function ( $c ) {
			return array( 'id' => (int) $c['id'], 'uid' => substr( $c['uid'], -4 ), 'formato' => $c['formato'], 'estado' => $c['estado'] );
		}, TK_Members::cards( $uid ) );
		self::assets( 'socio', array(
			'rapidas'   => array_map( 'intval', array_filter( explode( ',', tk_setting( 'recarga_rapidas' ) ) ) ),
			'min'       => (int) tk_setting( 'recarga_min' ),
			'max'       => (int) tk_setting( 'recarga_max' ),
			'aviso'     => (int) tk_setting( 'aviso_saldo' ),
			'simulado'  => 'simulado' === tk_modo_recarga(),
			'qr'        => TK_Members::qr_token( $uid ),
			'tarjetas'  => $cards,
			// Lo rellena el plugin «Socios Tokens · Wallet» si está activo y configurado.
			'wallet'    => apply_filters( 'tk_wallet', null ),
			'tabs'      => user_can( $uid, 'tk_gestionar' ) ? array_keys( tk_pestanas() ) : tk_pestanas_perfil( tk_perfil( $uid ) ),
		) );
		return '<div id="tk-socio" class="tk">Cargando…</div>';
	}

	public static function terminal() {
		if ( ! current_user_can( 'tk_cobrar' ) ) {
			return is_user_logged_in()
				? self::aviso_login( 'Esta parte es solo para camareros.', false )
				: self::aviso_login( 'Esta parte es solo para camareros. Inicia sesión.' );
		}
		self::assets( 'terminal', array( 'categorias' => tk_categorias() ) );
		return '<div id="tk-terminal" class="tk">Cargando…</div>';
	}
}
