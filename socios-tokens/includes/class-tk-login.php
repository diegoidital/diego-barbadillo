<?php
defined( 'ABSPATH' ) || exit;

/**
 * Acceso propio de la web: formulario corporativo [tk_login] y redirección por perfil.
 * - Socios y «Sin asignar» → página del área de socios. Camareros → página de camareros.
 * - Solo los administradores entran en el escritorio de WordPress (wp-admin).
 * - La pantalla de acceso de WordPress (wp-login.php) se sustituye por la home, salvo
 *   para recuperar la contraseña, que se muestra con los colores de la falla.
 */
class TK_Login {

	public static function init() {
		add_shortcode( 'tk_login', array( __CLASS__, 'form' ) );
		add_action( 'admin_post_nopriv_tk_login', array( __CLASS__, 'entrar' ) );
		add_action( 'admin_post_tk_login', array( __CLASS__, 'entrar' ) );
		add_action( 'template_redirect', array( __CLASS__, 'ya_dentro' ), 5 );
		add_action( 'login_init', array( __CLASS__, 'login_init' ) );
		add_action( 'admin_init', array( __CLASS__, 'bloquear_admin' ), 1 );
		add_filter( 'show_admin_bar', function ( $show ) { return current_user_can( 'manage_options' ) ? $show : false; } );
		add_filter( 'login_url', array( __CLASS__, 'login_url' ), 10, 2 );
		add_filter( 'login_redirect', function ( $to, $req, $user ) { return $user instanceof WP_User ? self::destino( $user ) : $to; }, 10, 3 );
		add_filter( 'logout_redirect', function () { return home_url( '/' ); } );
		add_action( 'login_enqueue_scripts', array( __CLASS__, 'estilo_wp_login' ) );
		add_filter( 'login_headerurl', function () { return home_url( '/' ); } );
	}

	public static function es_admin( $user = null ) {
		$user = $user ?: wp_get_current_user();
		return $user && $user->exists() && user_can( $user, 'manage_options' );
	}

	/** A dónde va cada perfil al entrar. */
	public static function destino( $user ) {
		if ( self::es_admin( $user ) ) {
			return admin_url();
		}
		if ( user_can( $user, 'tk_cobrar' ) ) {
			return home_url( tk_setting( 'url_camareros' ) );
		}
		return home_url( tk_setting( 'url_socios' ) );
	}

	/** wp_login_url() lleva a la home (formulario propio). */
	public static function login_url( $url, $redirect ) {
		return home_url( '/' );
	}

	public static function login_init() {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( $_REQUEST['action'] ) : 'login';
		// Recuperar contraseña, cerrar sesión, etc. siguen en wp-login.php (con estilo corporativo).
		if ( ! in_array( $action, array( 'login', '' ), true ) ) {
			return;
		}
		// Acceso de emergencia para administradores: wp-login.php?wp=1
		if ( isset( $_GET['wp'] ) || 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			return;
		}
		if ( isset( $_GET['checkemail'] ) || isset( $_GET['password-reset'] ) || isset( $_GET['loggedout'] ) ) {
			$msg = isset( $_GET['checkemail'] ) ? 'revisa' : 'nueva';
			wp_safe_redirect( add_query_arg( 'tk_msg', $msg, home_url( '/' ) ) );
			exit;
		}
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}

	public static function bloquear_admin() {
		if ( wp_doing_ajax() || ! is_user_logged_in() || self::es_admin() ) {
			return;
		}
		global $pagenow;
		if ( 'admin-post.php' === $pagenow ) {
			return;
		}
		wp_safe_redirect( self::destino( wp_get_current_user() ) );
		exit;
	}

	/** Si ya tiene sesión y abre la página del formulario, se le lleva a su área. */
	public static function ya_dentro() {
		if ( ! is_user_logged_in() || ! is_singular() ) {
			return;
		}
		$p = get_post();
		if ( $p && has_shortcode( $p->post_content, 'tk_login' ) && ! self::es_admin() ) {
			wp_safe_redirect( self::destino( wp_get_current_user() ) );
			exit;
		}
	}

	public static function entrar() {
		$volver = wp_validate_redirect( wp_unslash( $_POST['volver'] ?? '' ), home_url( '/' ) );
		if ( is_user_logged_in() ) {
			wp_safe_redirect( self::destino( wp_get_current_user() ) );
			exit;
		}
		$user = wp_signon( array(
			'user_login'    => sanitize_text_field( wp_unslash( $_POST['log'] ?? '' ) ),
			'user_password' => (string) wp_unslash( $_POST['pwd'] ?? '' ),
			'remember'      => ! empty( $_POST['rememberme'] ),
		), is_ssl() );
		if ( is_wp_error( $user ) ) {
			wp_safe_redirect( add_query_arg( 'tk_msg', 'error', $volver ) . '#tk-login' );
			exit;
		}
		wp_safe_redirect( self::destino( $user ) );
		exit;
	}

	/** Formulario de acceso corporativo. $texto: mensaje opcional encima. */
	public static function form( $atts = array(), $texto = '' ) {
		wp_enqueue_style( 'tk', TK_URL . 'assets/tk.css', array(), TK_VERSION );
		if ( is_user_logged_in() ) {
			$u = wp_get_current_user();
			return '<div class="tk tk-login" id="tk-login"><p class="tk-login-m">Hola, ' . esc_html( $u->first_name ?: $u->display_name ) . '</p>'
				. '<div class="tk-login-b"><a class="tk-login-btn" href="' . esc_url( self::destino( $u ) ) . '">Ir a mi área</a>'
				. '<a class="tk-login-sec" href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">Salir</a></div>'
				. ( self::es_admin( $u ) ? '<div class="tk-login-b tk-login-admin"><a class="tk-login-btn" href="' . esc_url( home_url( tk_setting( 'url_socios' ) ) ) . '">Acceso socios</a>'
					. '<a class="tk-login-btn" href="' . esc_url( home_url( tk_setting( 'url_camareros' ) ) ) . '">Acceso camareros</a></div>' : '' )
				. '</div>';
		}
		$msgs = array(
			'error'  => array( 'err', 'Email o contraseña incorrectos.' ),
			'revisa' => array( 'ok', 'Te hemos enviado un email con un enlace para crear tu contraseña.' ),
			'nueva'  => array( 'ok', 'Listo. Ya puedes entrar.' ),
		);
		$k   = isset( $_GET['tk_msg'] ) ? sanitize_key( $_GET['tk_msg'] ) : '';
		$req = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		$h   = '<div class="tk tk-login" id="tk-login">';
		if ( $texto ) {
			$h .= '<p class="tk-login-m">' . esc_html( $texto ) . '</p>';
		}
		$h .= '<form class="tk-login-f" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$h .= '<h2>Acceso</h2>';
		if ( isset( $msgs[ $k ] ) ) {
			$h .= '<div class="tk-msg ' . $msgs[ $k ][0] . '">' . esc_html( $msgs[ $k ][1] ) . '</div>';
		}
		$h .= '<input type="hidden" name="action" value="tk_login">';
		$h .= '<input type="hidden" name="volver" value="' . esc_attr( remove_query_arg( 'tk_msg', home_url( $req ) ) ) . '">';
		$h .= '<label for="tk-log">Email</label><input id="tk-log" name="log" type="text" autocomplete="username" required>';
		$h .= '<label for="tk-pwd">Contraseña</label><input id="tk-pwd" name="pwd" type="password" autocomplete="current-password" required>';
		$h .= '<label class="tk-login-r"><input type="checkbox" name="rememberme" value="1"> Recordarme</label>';
		$h .= '<button type="submit" class="tk-login-btn">Entrar</button>';
		$h .= '<a class="tk-login-olv" href="' . esc_url( wp_lostpassword_url() ) . '">¿Has olvidado tu contraseña?</a>';
		$h .= '<p class="tk-login-ayuda">La primera vez, tu contraseña es tu teléfono.</p>';
		return $h . '</form></div>';
	}

	/** Recuperar contraseña (wp-login.php) con los colores de la falla. */
	public static function estilo_wp_login() {
		$logo = '';
		$id   = get_theme_mod( 'custom_logo' );
		if ( $id ) {
			$logo = wp_get_attachment_image_url( $id, 'medium' );
		}
		echo '<style>
body.login{background:#f3f4f7}
.login h1 a{' . ( $logo ? 'background-image:url(' . esc_url( $logo ) . ');background-size:contain;width:120px;height:120px;' : '' ) . '}
.login form{border:0;border-radius:12px;box-shadow:0 4px 20px rgba(0,0,0,.08)}
.wp-core-ui .button-primary{background:#1F284B;border-color:#1F284B;border-radius:8px}
.wp-core-ui .button-primary:hover,.wp-core-ui .button-primary:focus{background:#2c3866;border-color:#2c3866}
.login #nav a,.login #backtoblog a{color:#1F284B}
.login .language-switcher{display:none}
</style>';
	}
}
