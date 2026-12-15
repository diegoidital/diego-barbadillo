<?php
/**
 * Plugin Name: Socios Tokens
 * Description: Monedero de tokens para socios (1 token = 1 €): saldo, recargas (simuladas en la fase 1), cobros desde terminal y panel de administración.
 * Version: 0.9.10
 * Requires PHP: 7.4
 * Requires at least: 6.0
 * Author: Idital
 * Text Domain: socios-tokens
 */

defined( 'ABSPATH' ) || exit;

define( 'TK_VERSION', '0.9.10' );
define( 'TK_FILE', __FILE__ );
define( 'TK_DIR', plugin_dir_path( __FILE__ ) );
define( 'TK_URL', plugin_dir_url( __FILE__ ) );

require_once TK_DIR . 'includes/class-tk-db.php';
require_once TK_DIR . 'includes/class-tk-ledger.php';
require_once TK_DIR . 'includes/class-tk-members.php';
require_once TK_DIR . 'includes/class-tk-rest.php';
require_once TK_DIR . 'includes/class-tk-admin.php';
require_once TK_DIR . 'includes/class-tk-informes.php';
require_once TK_DIR . 'includes/class-tk-comidas.php';
require_once TK_DIR . 'includes/class-tk-import.php';
require_once TK_DIR . 'includes/class-tk-acceso.php';
require_once TK_DIR . 'includes/class-tk-login.php';
require_once TK_DIR . 'includes/class-tk-calendario.php';
require_once TK_DIR . 'includes/class-tk-frontend.php';

register_activation_hook( __FILE__, array( 'TK_DB', 'install' ) );

add_action( 'plugins_loaded', function () {
	if ( get_option( 'tk_db_version' ) !== TK_DB::VERSION ) {
		TK_DB::install();
	}
	TK_Rest::init();
	TK_Admin::init();
	TK_Informes::init();
	TK_Comidas::init();
	TK_Acceso::init();
	TK_Login::init();
	TK_Calendario::init();
	TK_Frontend::init();
} );

/**
 * Ajustes con valores por defecto. Importes en céntimos de token.
 */
function tk_setting( $key ) {
	$defaults = array(
		'modo_recarga'    => 'simulado', // simulado | real (fase 2)
		'recarga_min'     => 1000,
		'recarga_max'     => 20000,
		'recarga_rapidas' => '10,20,50',
		'aviso_saldo'     => 400,
		'categorias'      => 'Comida,Bebida,Eventos',
		'url_socios'      => '/area-de-socios/',
		'url_camareros'   => '/camareros/',
		'cat_publico'     => array( 'Alcoholes' => 'adulto' ), // «Para» por defecto de cada categoría
		'cat_venta'       => array(), // dónde se vende cada categoría: barra | app | ambos
		'pestanas'        => array(), // pestañas del área de socio activas en cada perfil
		'cat_ticket'      => null, // categorías cuyos productos dan un QR por unidad (null: las que se llaman «Comida…»)
	);
	$opts = get_option( 'tk_settings', array() );
	return isset( $opts[ $key ] ) ? $opts[ $key ] : $defaults[ $key ];
}

/**
 * Modo de recarga: 'simulado' (sin pasarela) o el que fije un plugin de pago
 * (por ejemplo «Socios Tokens · TPV»). Los plugins de pago lo cambian con el filtro tk_modo_recarga.
 */
function tk_modo_recarga() {
	return (string) apply_filters( 'tk_modo_recarga', 'simulado' );
}

/** ¿Los movimientos de ahora son de prueba? (recargas simuladas o TPV en entorno de pruebas). */
function tk_es_prueba() {
	return (bool) apply_filters( 'tk_es_prueba', 'simulado' === tk_modo_recarga() );
}

/** Formatea céntimos como tokens: 1250 -> "12,50". */
function tk_fmt( $cents ) {
	return number_format_i18n( $cents / 100, 2 );
}

/** Categorías de productos para el desplegable. */
/** Roles que cuentan como socio (con saldo y área de socio). */
function tk_roles_socio() {
	return array( 'tk_socio', 'tk_socio_infantil', 'tk_sin_asignar' );
}

/** Perfil del socio para la carta: 'infantil' o 'adulto'. */
function tk_perfil( $user_id ) {
	$u = get_userdata( $user_id );
	return ( $u && in_array( 'tk_socio_infantil', (array) $u->roles, true ) ) ? 'infantil' : 'adulto';
}

/** ¿Puede ese perfil comprar un producto con este público (adulto, infantil, ambos)? */
function tk_producto_permitido( $publico, $perfil ) {
	return 'ambos' === $publico || '' === (string) $publico || $publico === $perfil;
}

/** «Para» por defecto de una categoría: adulto, infantil o ambos. */
function tk_cat_publico( $cat ) {
	$m = (array) tk_setting( 'cat_publico' );
	return $m[ $cat ] ?? 'ambos';
}

/** ¿Los productos de esta categoría dan un ticket QR por unidad? */
function tk_cat_ticket( $cat ) {
	$m = tk_setting( 'cat_ticket' );
	return is_array( $m ) ? ! empty( $m[ $cat ] ) : (bool) preg_match( '/^comida/i', (string) $cat );
}

/** Dónde se vende una categoría: 'barra', 'app' o 'ambos'. Las de QR (comidas), por defecto solo en la app. */
function tk_cat_venta( $cat ) {
	$m = (array) tk_setting( 'cat_venta' );
	return $m[ $cat ] ?? ( tk_cat_ticket( $cat ) ? 'app' : 'barra' );
}

/** Pestañas del área de socio. */
function tk_pestanas() {
	return array( 'recargar' => 'Recargar', 'pagar' => 'Pagar', 'misqr' => 'Mis QR', 'historial' => 'Historial', 'calendario' => 'Calendario (eventos)', 'comidas' => 'Comidas (dentro de Calendario)' );
}

/** Pestañas activas para un perfil (adulto | infantil). Por defecto, todas; el infantil, sin calendario de eventos. */
function tk_pestanas_perfil( $perfil ) {
	$m = (array) tk_setting( 'pestanas' );
	if ( isset( $m[ $perfil ] ) ) {
		return array_values( array_intersect( array_keys( tk_pestanas() ), (array) $m[ $perfil ] ) );
	}
	$todas = array_keys( tk_pestanas() );
	return 'infantil' === $perfil ? array_values( array_diff( $todas, array( 'calendario' ) ) ) : $todas;
}

/** ¿Tiene el usuario activa esa pestaña? Los administradores, siempre. */
function tk_pestana_ok( $user_id, $tab ) {
	return user_can( $user_id, 'tk_gestionar' ) || in_array( $tab, tk_pestanas_perfil( tk_perfil( $user_id ) ), true );
}

function tk_categorias() {
	return array_values( array_filter( array_map( 'trim', explode( ',', (string) tk_setting( 'categorias' ) ) ) ) );
}
