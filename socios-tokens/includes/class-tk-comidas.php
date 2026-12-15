<?php
defined( 'ABSPATH' ) || exit;

/**
 * Comidas que se compran desde la app del socio (pestaña Calendario → Comidas), sin ser
 * eventos del calendario: son productos de categorías que se venden en la app. Cada
 * unidad da un QR para recogerla. También: Socios → Pestañas (qué ve cada perfil).
 */
class TK_Comidas {

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_menu', function () {
			add_submenu_page( 'tk-socios', 'Pestañas del área de socio', 'Pestañas', 'tk_gestionar', 'tk-pestanas', array( __CLASS__, 'page_pestanas' ) );
		}, 20 );
		add_action( 'admin_post_tk_pestanas', array( __CLASS__, 'guardar_pestanas' ) );
	}

	public static function routes() {
		register_rest_route( TK_Rest::NS, '/socio/comidas', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'lista' ),
			'permission_callback' => 'is_user_logged_in',
		) );
		register_rest_route( TK_Rest::NS, '/socio/comidas/(?P<id>\d+)/comprar', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'comprar' ),
			'permission_callback' => 'is_user_logged_in',
		) );
	}

	/** Productos a la venta en la app para el perfil del socio. */
	private static function productos( $uid ) {
		global $wpdb;
		$perfil = tk_perfil( $uid );
		$rows   = $wpdb->get_results( 'SELECT id, nombre, precio, categoria, publico FROM ' . TK_DB::t( 'productos' ) . ' WHERE activo = 1 ORDER BY nombre', ARRAY_A );
		$orden  = array_flip( tk_categorias() );
		$rows   = array_values( array_filter( $rows, function ( $p ) use ( $perfil ) {
			return 'barra' !== tk_cat_venta( (string) $p['categoria'] ) && tk_producto_permitido( $p['publico'], $perfil );
		} ) );
		usort( $rows, function ( $a, $b ) use ( $orden ) {
			return ( $orden[ $a['categoria'] ] ?? 99 ) <=> ( $orden[ $b['categoria'] ] ?? 99 ) ?: strnatcasecmp( $a['nombre'], $b['nombre'] );
		} );
		return $rows;
	}

	public static function lista() {
		global $wpdb;
		$uid = get_current_user_id();
		if ( ! tk_pestana_ok( $uid, 'comidas' ) ) {
			return array( 'comidas' => array() );
		}
		$quedan = TK_Rest::restantes( $uid );
		$out    = array();
		foreach ( self::productos( $uid ) as $p ) {
			$id    = (int) $p['id'];
			$out[] = array(
				'id'        => $id,
				'nombre'    => $p['nombre'],
				'categoria' => $p['categoria'],
				'precio'    => (int) $p['precio'],
				'max'       => $quedan[ $id ] ?? 20, // cuántas más puede comprar
				'tengo'     => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . TK_DB::t( 'inscripciones' ) . ' WHERE producto_id = %d AND user_id = %d AND validado IS NULL', $id, $uid ) ),
			);
		}
		return array( 'comidas' => $out );
	}

	/** Compra con el saldo: un cargo y un QR por unidad. */
	public static function comprar( WP_REST_Request $req ) {
		global $wpdb;
		$uid = get_current_user_id();
		if ( ! tk_pestana_ok( $uid, 'comidas' ) ) {
			return new WP_Error( 'tk_pestana', 'Las comidas no están disponibles para tu perfil.', array( 'status' => 403 ) );
		}
		$p = null;
		foreach ( self::productos( $uid ) as $r ) {
			if ( (int) $r['id'] === (int) $req['id'] ) {
				$p = $r;
			}
		}
		if ( ! $p ) {
			return new WP_Error( 'tk_producto', 'Este producto no está a la venta en la app.', array( 'status' => 404 ) );
		}
		$cant  = max( 1, min( 20, (int) $req->get_param( 'cantidad' ) ) );
		$clave = preg_replace( '/[^a-z0-9-]/i', '', (string) $req->get_param( 'clave' ) );
		if ( strlen( $clave ) < 8 ) {
			return new WP_Error( 'tk_clave', 'Falta la clave de la compra.', array( 'status' => 400 ) );
		}
		$quedan = TK_Rest::restantes( $uid );
		if ( isset( $quedan[ (int) $p['id'] ] ) && $cant > $quedan[ (int) $p['id'] ] ) {
			$q = $quedan[ (int) $p['id'] ];
			return new WP_Error( 'tk_maximo', $q ? 'Solo puedes comprar ' . $q . ' más.' : 'Ya tienes el máximo de esta comida.', array( 'status' => 400 ) );
		}
		$mov = TK_Ledger::apply( array(
			'user_id'     => $uid,
			'tipo'        => 'cobro',
			'importe'     => -(int) $p['precio'] * $cant,
			'simulado'    => tk_es_prueba() ? 1 : 0,
			'referencia'  => 'App: ' . $p['nombre'],
			'clave_unica' => 'app-' . (int) $p['id'] . '-' . substr( $clave, 0, 60 ),
			'operador_id' => $uid,
			'soporte'     => 'web',
			'detalle'     => array( array( 'id' => (int) $p['id'], 'nombre' => $p['nombre'], 'cantidad' => $cant, 'precio' => (int) $p['precio'] ) ),
		) );
		if ( is_wp_error( $mov ) ) {
			return $mov; // p. ej. saldo insuficiente
		}
		$codigos = array();
		if ( empty( $mov['repetido'] ) ) {
			for ( $n = 0; $n < $cant; $n++ ) {
				$codigos[] = TK_Calendario::nuevo_codigo();
				$wpdb->insert( TK_DB::t( 'inscripciones' ), array( 'evento_id' => 0, 'producto_id' => (int) $p['id'], 'titulo' => $p['nombre'], 'user_id' => $uid, 'movimiento_id' => (int) $mov['id'], 'codigo' => end( $codigos ), 'creado' => current_time( 'mysql', true ) ) );
			}
		}
		return array( 'ok' => true, 'tickets' => $codigos, 'saldo' => TK_Ledger::balance( $uid ) );
	}

	/* ---------- Socios → Pestañas ---------- */

	public static function page_pestanas() {
		$perfiles = array( 'adulto' => 'Socio adulto', 'infantil' => 'Socio infantil' );
		echo '<div class="wrap"><h1>Pestañas del área de socio</h1>';
		if ( ! empty( $_GET['tk_msg'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( wp_unslash( $_GET['tk_msg'] ) ) . '</p></div>';
		}
		echo '<p class="description">Marca qué ve cada perfil al entrar. Lo desmarcado desaparece de su menú y tampoco se puede usar. Los «Sin asignar» ven lo mismo que los adultos; los administradores lo ven todo.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tk_pestanas">';
		wp_nonce_field( 'tk_pestanas' );
		echo '<table class="widefat striped" style="max-width:640px"><thead><tr><th>Pestaña</th>';
		foreach ( $perfiles as $t ) {
			echo '<th style="text-align:center">' . esc_html( $t ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( tk_pestanas() as $k => $t ) {
			echo '<tr><td>' . esc_html( $t ) . '</td>';
			foreach ( $perfiles as $pf => $x ) {
				echo '<td style="text-align:center"><input type="checkbox" name="tabs[' . $pf . '][]" value="' . esc_attr( $k ) . '" aria-label="' . esc_attr( $t . ' · ' . $x ) . '"' . checked( in_array( $k, tk_pestanas_perfil( $pf ), true ), true, false ) . '></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">Comidas va dentro de la pestaña Calendario. Si un perfil tiene Comidas pero no Calendario, la pestaña se llama «Comidas» y solo muestra las comidas.</p>';
		submit_button( 'Guardar' );
		echo '</form></div>';
	}

	public static function guardar_pestanas() {
		if ( ! current_user_can( 'tk_gestionar' ) ) {
			wp_die( 'No autorizado' );
		}
		check_admin_referer( 'tk_pestanas' );
		$in  = (array) ( $_POST['tabs'] ?? array() );
		$out = array();
		foreach ( array( 'adulto', 'infantil' ) as $pf ) {
			$out[ $pf ] = array_values( array_intersect( array_keys( tk_pestanas() ), array_map( 'sanitize_key', (array) ( $in[ $pf ] ?? array() ) ) ) );
		}
		update_option( 'tk_settings', array_merge( (array) get_option( 'tk_settings', array() ), array( 'pestanas' => $out ) ) );
		wp_safe_redirect( add_query_arg( array( 'page' => 'tk-pestanas', 'tk_msg' => rawurlencode( 'Pestañas guardadas.' ) ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
