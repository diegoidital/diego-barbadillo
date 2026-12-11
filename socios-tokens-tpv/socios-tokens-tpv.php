<?php
/**
 * Plugin Name: Socios Tokens · TPV
 * Description: Recargas de tokens con tarjeta y Bizum a través del TPV virtual Redsys. Complemento de «Socios Tokens».
 * Version: 0.1.0
 * Requires Plugins: socios-tokens
 * Requires PHP: 7.4
 * Author: Idital
 * Text Domain: socios-tokens-tpv
 */

defined( 'ABSPATH' ) || exit;

define( 'TKTPV_VERSION', '0.1.0' );
define( 'TKTPV_DB', '1' );
require_once __DIR__ . '/includes/class-tktpv-redsys.php';
require_once __DIR__ . '/includes/class-tktpv.php';

register_activation_hook( __FILE__, array( 'TKTPV', 'install' ) );

add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'TK_Ledger' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p><strong>Socios Tokens · TPV</strong> necesita el plugin «Socios Tokens» activo.</p></div>';
		} );
		return;
	}
	if ( get_option( 'tktpv_db' ) !== TKTPV_DB ) {
		TKTPV::install();
	}
	TKTPV::init();
}, 20 );
