<?php
defined( 'ABSPATH' ) || exit;

/**
 * Primer acceso con el teléfono como contraseña y cambio obligatorio después.
 *
 * - Usuario: su email. Contraseña inicial: su teléfono, solo cifras y sin prefijo +34.
 * - Mientras tenga la marca tk_cambiar_pass, cualquier página le muestra el formulario
 *   para poner una contraseña nueva; no puede usar nada más hasta hacerlo.
 */
class TK_Acceso {

	const META = 'tk_cambiar_pass';

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'obligar' ), 0 );
		add_action( 'admin_init', array( __CLASS__, 'obligar_admin' ), 0 );
		add_action( 'admin_post_tk_nueva_pass', array( __CLASS__, 'guardar' ) );
		add_filter( 'rest_authentication_errors', array( __CLASS__, 'rest' ), 99 );
		// Si la cambia por otra vía (perfil o «¿Has olvidado tu contraseña?»), ya tiene contraseña propia.
		add_action( 'after_password_reset', array( __CLASS__, 'propia' ) );
		add_action( 'profile_update', function ( $id, $old ) {
			$u = get_userdata( $id );
			if ( $u && $old && $u->user_pass !== $old->user_pass ) {
				self::propia( $u );
			}
		}, 10, 2 );
		add_action( 'admin_post_tk_pass_inicial', array( __CLASS__, 'masivo' ) );
	}

	/** «+34 656 47 12 21» → «656471221». */
	public static function telefono_pass( $tel ) {
		$d = preg_replace( '/\D/', '', (string) $tel );
		if ( 11 === strlen( $d ) && 0 === strpos( $d, '34' ) ) {
			$d = substr( $d, 2 );
		} elseif ( 13 === strlen( $d ) && 0 === strpos( $d, '0034' ) ) {
			$d = substr( $d, 4 );
		}
		return strlen( $d ) >= 6 ? $d : '';
	}

	/** Pone el teléfono como contraseña y obliga a cambiarla. Devuelve false si no hay teléfono válido. */
	public static function poner_inicial( $user_id ) {
		$p = self::telefono_pass( get_user_meta( $user_id, 'tk_telefono', true ) );
		if ( '' === $p ) {
			return false;
		}
		wp_set_password( $p, $user_id );
		update_user_meta( $user_id, self::META, 1 );
		delete_user_meta( $user_id, 'tk_pass_propia' );
		return true;
	}

	public static function propia( $user ) {
		$id = is_object( $user ) ? $user->ID : (int) $user;
		delete_user_meta( $id, self::META );
		update_user_meta( $id, 'tk_pass_propia', 1 );
	}

	private static function pendiente() {
		return is_user_logged_in() && get_user_meta( get_current_user_id(), self::META, true );
	}

	public static function rest( $err ) {
		if ( ! $err && self::pendiente() && false !== strpos( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), '/tk/v1/' ) ) {
			return new WP_Error( 'tk_cambiar_pass', 'Antes tienes que poner una contraseña nueva.', array( 'status' => 403 ) );
		}
		return $err;
	}

	public static function obligar_admin() {
		if ( wp_doing_ajax() || ! self::pendiente() ) {
			return;
		}
		global $pagenow;
		if ( 'admin-post.php' === $pagenow ) {
			return;
		}
		wp_safe_redirect( home_url( '/' ) );
		exit;
	}

	public static function obligar() {
		if ( ! self::pendiente() ) {
			return;
		}
		$u     = wp_get_current_user();
		$error = isset( $_GET['tk_err'] ) ? sanitize_text_field( wp_unslash( $_GET['tk_err'] ) ) : '';
		nocache_headers();
		status_header( 200 );
		?><!DOCTYPE html>
<html <?php language_attributes(); ?>><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Nueva contraseña</title>
<style>
body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f3f4f7;color:#1F284B;display:flex;min-height:100vh;align-items:center;justify-content:center}
.c{background:#fff;max-width:380px;width:calc(100% - 32px);padding:28px;border-radius:12px;box-shadow:0 4px 20px rgba(0,0,0,.08)}
h1{font-size:1.4em;margin:0 0 .4em}p{line-height:1.5;margin:0 0 1em}
label{display:block;font-weight:600;margin:.8em 0 .3em}input[type=password]{width:100%;box-sizing:border-box;padding:.7em;border:1px solid #c3c6d1;border-radius:8px;font-size:1em}
button{margin-top:1.2em;width:100%;padding:.8em;border:0;border-radius:8px;background:#1F284B;color:#fff;font-size:1em;font-weight:600;cursor:pointer}
.e{background:#fcf0f1;color:#8a1f1f;padding:.7em;border-radius:8px}.s{display:block;margin-top:1em;text-align:center;color:#555}
</style></head><body><div class="c">
<h1>Hola, <?php echo esc_html( $u->first_name ?: $u->display_name ); ?></h1>
<p>Has entrado con tu teléfono como contraseña. Por seguridad, ahora tienes que elegir una contraseña nueva.</p>
<?php if ( $error ) : ?><p class="e"><?php echo esc_html( $error ); ?></p><?php endif; ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
<input type="hidden" name="action" value="tk_nueva_pass">
<input type="hidden" name="volver" value="<?php echo esc_attr( remove_query_arg( 'tk_err', ( is_ssl() ? 'https://' : 'http://' ) . ( $_SERVER['HTTP_HOST'] ?? '' ) . ( $_SERVER['REQUEST_URI'] ?? '/' ) ) ); ?>">
<?php wp_nonce_field( 'tk_nueva_pass' ); ?>
<label for="p1">Contraseña nueva</label><input id="p1" type="password" name="p1" minlength="8" required autocomplete="new-password">
<label for="p2">Repite la contraseña</label><input id="p2" type="password" name="p2" minlength="8" required autocomplete="new-password">
<p style="margin-top:.6em;font-size:.9em;color:#555">Mínimo 8 caracteres. No puede ser tu teléfono.</p>
<button type="submit">Guardar contraseña</button>
</form>
<a class="s" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">Salir</a>
</div></body></html><?php
		exit;
	}

	public static function guardar() {
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url() );
			exit;
		}
		check_admin_referer( 'tk_nueva_pass' );
		$id     = get_current_user_id();
		$volver = wp_validate_redirect( wp_unslash( $_POST['volver'] ?? '' ), home_url( '/' ) );
		$p1     = (string) wp_unslash( $_POST['p1'] ?? '' );
		$p2     = (string) wp_unslash( $_POST['p2'] ?? '' );
		$tel    = self::telefono_pass( get_user_meta( $id, 'tk_telefono', true ) );
		$err    = '';
		if ( mb_strlen( $p1 ) < 8 ) {
			$err = 'La contraseña debe tener al menos 8 caracteres.';
		} elseif ( $p1 !== $p2 ) {
			$err = 'Las dos contraseñas no coinciden.';
		} elseif ( $tel && false !== strpos( preg_replace( '/\D/', '', $p1 ), $tel ) ) {
			$err = 'La contraseña no puede ser tu teléfono.';
		}
		if ( $err ) {
			wp_safe_redirect( add_query_arg( 'tk_err', rawurlencode( $err ), $volver ) );
			exit;
		}
		wp_set_password( $p1, $id ); // cierra la sesión: se vuelve a abrir abajo
		self::propia( $id );
		wp_set_auth_cookie( $id, false, is_ssl() );
		wp_safe_redirect( $volver );
		exit;
	}

	/** Usuarios Socio / Sin asignar que aún no tienen contraseña propia. */
	public static function candidatos() {
		return get_users( array(
			'role__in'   => array( 'tk_socio', 'tk_sin_asignar' ),
			'meta_query' => array( array( 'key' => 'tk_pass_propia', 'compare' => 'NOT EXISTS' ) ),
			'fields'     => 'ID',
			'number'     => -1,
		) );
	}

	public static function masivo() {
		if ( ! current_user_can( 'tk_gestionar' ) ) {
			wp_die( 'No autorizado' );
		}
		check_admin_referer( 'tk_pass_inicial' );
		@set_time_limit( 300 );
		$ok = 0;
		$sin = 0;
		foreach ( self::candidatos() as $id ) {
			if ( user_can( $id, 'tk_cobrar' ) ) {
				continue; // nunca a cobradores ni administradores
			}
			self::poner_inicial( $id ) ? $ok++ : $sin++;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=tk-importar&tk_pi=' . $ok . '-' . $sin ) );
		exit;
	}

	/** Bloque para la página de importación. */
	public static function bloque_admin() {
		if ( isset( $_GET['tk_pi'] ) ) {
			list( $ok, $sin ) = array_map( 'intval', explode( '-', $_GET['tk_pi'] . '-0' ) );
			echo '<div class="notice notice-success"><p><strong>' . $ok . '</strong> usuarios ya pueden entrar con su email y su teléfono como contraseña. ' . ( $sin ? '<strong>' . $sin . '</strong> no tienen teléfono válido y siguen sin poder entrar con él.' : '' ) . '</p></div>';
		}
		$n = count( self::candidatos() );
		echo '<hr><h2>Contraseña inicial: el teléfono</h2>';
		echo '<p>Pone a cada usuario <em>Socio</em> o <em>Sin asignar</em> su teléfono como contraseña (solo cifras, sin +34). Entran con su <strong>email</strong> y su <strong>teléfono</strong>, y al entrar tienen que poner una contraseña nueva antes de ver nada más.</p>';
		echo '<p>Se aplica a <strong>' . (int) $n . '</strong> usuarios que aún no han puesto su propia contraseña. A los que ya la cambiaron no se les toca. Los usuarios nuevos que se importen a partir de ahora ya la tienen puesta.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'¿Poner el teléfono como contraseña a ' . (int) $n . ' usuarios?\')">';
		echo '<input type="hidden" name="action" value="tk_pass_inicial">';
		wp_nonce_field( 'tk_pass_inicial' );
		submit_button( 'Poner el teléfono como contraseña', 'secondary', 'submit', false );
		echo '</form>';
	}
}
