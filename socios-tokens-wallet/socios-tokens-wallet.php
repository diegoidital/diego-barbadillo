<?php
/**
 * Plugin Name: Socios Tokens · Wallet
 * Description: Guarda el QR de pago y los QR de entradas y comidas en Apple Wallet y Google Wallet. Complemento de «Socios Tokens».
 * Version: 0.1.0
 * Requires Plugins: socios-tokens
 * Requires PHP: 7.4
 * Author: Idital
 * Text Domain: socios-tokens-wallet
 */

defined( 'ABSPATH' ) || exit;

define( 'TKW_VERSION', '0.1.0' );
define( 'TKW_DIR', __DIR__ );
define( 'TKW_URL', plugin_dir_url( __FILE__ ) );
require_once __DIR__ . '/includes/class-tkw-apple.php';
require_once __DIR__ . '/includes/class-tkw-google.php';
require_once __DIR__ . '/includes/class-tkw.php';

add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'TK_Ledger' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p><strong>Socios Tokens · Wallet</strong> necesita el plugin «Socios Tokens» activo.</p></div>';
		} );
		return;
	}
	TKW::init();
}, 20 );
