<?php
defined( 'ABSPATH' ) || exit;

/** Panel de administración: Monedero → Resumen, Productos, Tarjetas, Movimientos, Terminales, Ajustes. */
class TK_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_tk_accion', array( __CLASS__, 'handle' ) );
		add_action( 'wp_ajax_tk_producto_guardar', array( __CLASS__, 'ajax_guardar' ) );
		add_action( 'wp_ajax_tk_producto_activo', array( __CLASS__, 'ajax_activo' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'user_fields' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'user_fields' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_user_fields' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_user_fields' ) );
	}

	public static function menu() {
		add_menu_page( 'Monedero', 'Monedero', 'tk_gestionar', 'tk', array( __CLASS__, 'page_resumen' ), 'dashicons-tickets-alt', 56 );
		add_submenu_page( 'tk', 'Resumen', 'Resumen', 'tk_gestionar', 'tk', array( __CLASS__, 'page_resumen' ) );
		add_submenu_page( 'tk', 'Tarjetas', 'Tarjetas', 'tk_gestionar', 'tk-tarjetas', array( __CLASS__, 'page_tarjetas' ) );
		add_submenu_page( 'tk', 'Movimientos', 'Movimientos', 'tk_gestionar', 'tk-movimientos', array( __CLASS__, 'page_movimientos' ) );
		add_submenu_page( 'tk', 'Terminales', 'Terminales', 'tk_gestionar', 'tk-terminales', array( __CLASS__, 'page_terminales' ) );
		add_submenu_page( 'tk', 'Ajustes', 'Ajustes', 'tk_gestionar', 'tk-ajustes', array( __CLASS__, 'page_ajustes' ) );

		// Bloques propios en el menú: Productos y Socios.
		add_menu_page( 'Productos', 'Productos', 'tk_gestionar', 'tk-productos', array( __CLASS__, 'page_productos' ), 'dashicons-food', 57 );
		add_submenu_page( 'tk-productos', 'Carta', 'Carta', 'tk_gestionar', 'tk-productos', array( __CLASS__, 'page_productos' ) );
		add_submenu_page( 'tk-productos', 'Categorías', 'Categorías', 'tk_gestionar', 'tk-categorias', array( __CLASS__, 'page_categorias' ) );
		add_submenu_page( 'tk-productos', 'Lo más vendido', 'Lo más vendido', 'tk_gestionar', 'tk-vendidos', array( 'TK_Informes', 'page_vendidos' ) );
		add_menu_page( 'Socios', 'Socios', 'tk_gestionar', 'tk-socios', array( 'TK_Informes', 'page_socios' ), 'dashicons-groups', 58 );
		add_submenu_page( 'tk-socios', 'Socios', 'Listado', 'tk_gestionar', 'tk-socios', array( 'TK_Informes', 'page_socios' ) );
		add_submenu_page( 'tk-socios', 'Importar socios', 'Importar socios', 'tk_gestionar', 'tk-importar', array( 'TK_Import', 'page' ) );
	}

	private static function form_open( $accion ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="tk_accion"><input type="hidden" name="tk" value="' . esc_attr( $accion ) . '">';
		wp_nonce_field( 'tk_' . $accion );
	}

	private static function notice() {
		if ( ! empty( $_GET['tk_msg'] ) ) {
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( wp_unslash( $_GET['tk_msg'] ) ) . '</p></div>';
		}
	}

	private static function back( $page, $msg ) {
		wp_safe_redirect( add_query_arg( array( 'page' => $page, 'tk_msg' => rawurlencode( $msg ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/** Convierte "12,50" o "12.5" en céntimos. */
	private static function cents( $v ) {
		return (int) round( (float) str_replace( ',', '.', (string) $v ) * 100 );
	}

	public static function handle() {
		global $wpdb;
		if ( ! current_user_can( 'tk_gestionar' ) ) {
			wp_die( 'No autorizado' );
		}
		$a = isset( $_POST['tk'] ) ? sanitize_key( $_POST['tk'] ) : '';
		check_admin_referer( 'tk_' . $a );
		$p  = wp_unslash( $_POST );
		$me = get_current_user_id();

		switch ( $a ) {
			case 'producto':
				$data = self::producto_data( $p );
				if ( is_wp_error( $data ) ) {
					self::back( 'tk-productos', $data->get_error_message() );
				}
				$wpdb->insert( TK_DB::t( 'productos' ), $data + array( 'activo' => 1, 'orden' => 0 ) );
				self::back( 'tk-productos', 'Producto guardado.' );
				break;

			case 'producto_estado':
				$wpdb->update( TK_DB::t( 'productos' ), array( 'activo' => empty( $p['activo'] ) ? 0 : 1 ), array( 'id' => (int) $p['id'] ) );
				self::back( 'tk-productos', empty( $p['activo'] ) ? 'Producto retirado de la carta.' : 'Producto vuelto a la carta.' );
				break;

			case 'tarjeta':
				$user = get_user_by( 'login', sanitize_user( $p['socio'] ) ) ?: get_user_by( 'email', sanitize_email( $p['socio'] ) );
				$res  = $user ? TK_Members::add_card( $user->ID, $p['uid'], sanitize_key( $p['formato'] ) ) : new WP_Error( 'x', 'Socio no encontrado.' );
				self::back( 'tk-tarjetas', is_wp_error( $res ) ? $res->get_error_message() : 'Tarjeta vinculada.' );
				break;

			case 'tarjeta_estado':
				TK_Members::set_card_state( (int) $p['id'], 'activa' === $p['estado'] ? 'activa' : 'bloqueada' );
				self::back( 'tk-tarjetas', 'Estado actualizado.' );
				break;

			case 'devolucion':
				$res = TK_Ledger::refund( (int) $p['id'], $me );
				if ( ! is_wp_error( $res ) ) { // los QR sin usar de ese cobro dejan de valer
					$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . TK_DB::t( 'inscripciones' ) . ' WHERE movimiento_id = %d AND validado IS NULL', (int) $p['id'] ) );
				}
				self::back( 'tk-movimientos', is_wp_error( $res ) ? $res->get_error_message() : ( ! empty( $res['repetido'] ) ? 'Ese cobro ya estaba devuelto.' : 'Devolución registrada.' ) );
				break;

			case 'ajuste':
				$user = get_user_by( 'login', sanitize_user( $p['socio'] ) ) ?: get_user_by( 'email', sanitize_email( $p['socio'] ) );
				$imp  = self::cents( $p['importe'] );
				$motivo = sanitize_text_field( $p['motivo'] );
				if ( ! $user || ! $imp || '' === $motivo ) {
					self::back( 'tk-movimientos', 'Socio, importe y motivo son obligatorios.' );
				}
				$res = TK_Ledger::apply( array(
					'user_id'     => $user->ID,
					'tipo'        => 'ajuste',
					'importe'     => $imp,
					'simulado'    => tk_es_prueba() ? 1 : 0,
					'referencia'  => $motivo,
					'clave_unica' => 'ajuste-' . wp_generate_uuid4(),
					'operador_id' => $me,
				) );
				self::back( 'tk-movimientos', is_wp_error( $res ) ? $res->get_error_message() : 'Ajuste registrado.' );
				break;

			case 'terminal':
				$t = TK_Members::create_terminal( $p['nombre'] );
				set_transient( 'tk_token_' . $me, $t['token'], 300 );
				self::back( 'tk-terminales', 'Terminal creado. Copia el token ahora: no se volverá a mostrar.' );
				break;

			case 'terminal_baja':
				$wpdb->update( TK_DB::t( 'terminales' ), array( 'activo' => 0 ), array( 'id' => (int) $p['id'] ) );
				self::back( 'tk-terminales', 'Terminal desactivado.' );
				break;

			case 'ajustes':
				update_option( 'tk_settings', array_merge( (array) get_option( 'tk_settings', array() ), array(
					'recarga_min'     => max( 100, self::cents( $p['recarga_min'] ) ),
					'recarga_max'     => max( 100, self::cents( $p['recarga_max'] ) ),
					'recarga_rapidas' => preg_replace( '/[^0-9,]/', '', $p['recarga_rapidas'] ),
					'aviso_saldo'     => self::cents( $p['aviso_saldo'] ),
					'url_socios'      => '/' . trim( sanitize_text_field( $p['url_socios'] ?? '' ), '/' ) . '/',
					'url_camareros'   => '/' . trim( sanitize_text_field( $p['url_camareros'] ?? '' ), '/' ) . '/',
				) ) );
				self::back( 'tk-ajustes', 'Ajustes guardados.' );
				break;

			case 'categorias':
				global $wpdb;
				$tp      = TK_DB::t( 'productos' );
				$nombres = array_map( 'sanitize_text_field', (array) ( $p['cat_nombre'] ?? array() ) );
				$orig    = array_map( 'sanitize_text_field', (array) ( $p['cat_orig'] ?? array() ) );
				$pub     = (array) ( $p['cat_pub'] ?? array() );
				$aplicar = (array) ( $p['cat_aplicar'] ?? array() );
				$conqr   = (array) ( $p['cat_ticket'] ?? array() );
				$venta   = (array) ( $p['cat_venta'] ?? array() );
				$vmap    = array();
				$tick    = array();
				$lista   = array();
				$mapa    = array();
				foreach ( $nombres as $i => $n ) {
					$n = trim( str_replace( ',', ' ', $n ) );
					if ( '' === $n || in_array( $n, $lista, true ) ) {
						continue;
					}
					$lista[]    = $n;
					$v          = in_array( $pub[ $i ] ?? '', array( 'adulto', 'infantil', 'ambos' ), true ) ? $pub[ $i ] : 'ambos';
					$mapa[ $n ] = $v;
					$tick[ $n ] = ! empty( $conqr[ $i ] );
					$vmap[ $n ] = in_array( $venta[ $i ] ?? '', array( 'barra', 'app', 'ambos' ), true ) ? $venta[ $i ] : 'barra';
					if ( 'barra' !== $vmap[ $n ] ) {
						$tick[ $n ] = true; // lo comprado en la app se recoge con su QR
					}
					$o          = $orig[ $i ] ?? '';
					if ( '' !== $o && $o !== $n ) { // renombrada: sus productos la siguen
						$wpdb->update( $tp, array( 'categoria' => $n ), array( 'categoria' => $o ) );
					}
					if ( ! empty( $aplicar[ $i ] ) ) {
						$wpdb->update( $tp, array( 'publico' => $v ), array( 'categoria' => $n ) );
					}
				}
				if ( ! $lista ) {
					self::back( 'tk-categorias', 'Tiene que haber al menos una categoría.' );
				}
				update_option( 'tk_settings', array_merge( (array) get_option( 'tk_settings', array() ), array( 'categorias' => implode( ',', $lista ), 'cat_publico' => $mapa, 'cat_ticket' => $tick, 'cat_venta' => $vmap ) ) );
				self::back( 'tk-categorias', 'Categorías guardadas.' );
				break;

			case 'reset':
				if ( 'DESHACER PRUEBAS' !== trim( $p['confirmar'] ) ) {
					self::back( 'tk-ajustes', 'Escribe DESHACER PRUEBAS para confirmar.' );
				}
				$n = TK_Ledger::reset_all( $me );
				self::back( 'tk-ajustes', sprintf( 'Movimientos de prueba deshechos: %d socios.', $n ) );
				break;
		}
		self::back( 'tk', 'Acción desconocida.' );
	}

	public static function page_resumen() {
		global $wpdb;
		$m   = TK_DB::t( 'movimientos' );
		$hoy = gmdate( 'Y-m-d 00:00:00' );
		$cobrado = -(int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(importe),0) FROM $m WHERE tipo='cobro' AND creado >= %s", $hoy ) );
		$recarg  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(importe),0) FROM $m WHERE tipo='recarga' AND creado >= %s", $hoy ) );
		$ops     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $m WHERE tipo='cobro' AND creado >= %s", $hoy ) );
		echo '<div class="wrap"><h1>Monedero · Resumen</h1>';
		self::notice();
		if ( tk_es_prueba() ) {
			echo '<div class="notice notice-warning"><p><strong>Fase de pruebas:</strong> ' . ( 'simulado' === tk_modo_recarga() ? 'las recargas son simuladas' : 'las recargas van por el entorno de pruebas del TPV' ) . ' y no mueven dinero real.</p></div>';
		}
		echo '<table class="widefat striped" style="max-width:600px"><tbody>';
		echo '<tr><th>Saldo pendiente de todos los socios</th><td><strong>' . esc_html( tk_fmt( TK_Ledger::total_pending() ) ) . ' €</strong></td></tr>';
		echo '<tr><th>Cobrado hoy</th><td>' . esc_html( tk_fmt( $cobrado ) ) . ' € en ' . (int) $ops . ' operaciones</td></tr>';
		echo '<tr><th>Recargado hoy</th><td>' . esc_html( tk_fmt( $recarg ) ) . ' €</td></tr>';
		echo '</tbody></table>';
		echo '<h2>Para empezar</h2><ol>';
		echo '<li>Crea una página con <code>[tk_area_socio]</code> (área de socio) y otra privada con <code>[tk_terminal]</code> (terminal de cobro web).</li>';
		echo '<li>Da de alta productos en <em>Productos</em>.</li>';
		echo '<li>Asigna el rol <em>Operador de cobro</em> a quien vaya a cobrar y fija su PIN en su perfil.</li>';
		echo '</ol></div>';
	}


	/** Valida nombre, tokens (máx. 1 decimal) y categoría. */
	private static function producto_data( $p ) {
		$precio = trim( (string) ( $p['precio'] ?? '' ) );
		$data   = array(
			'nombre'    => sanitize_text_field( $p['nombre'] ?? '' ),
			'precio'    => self::cents( $precio ),
			'categoria' => in_array( $p['categoria'] ?? '', tk_categorias(), true ) ? $p['categoria'] : '',
			'publico'   => in_array( $p['publico'] ?? '', array( 'adulto', 'infantil', 'ambos' ), true ) ? $p['publico'] : 'ambos',
			'evento_id' => isset( self::eventos_ticket()[ (int) ( $p['evento_id'] ?? 0 ) ] ) ? (int) $p['evento_id'] : null,
			'max_socio' => (int) ( $p['max_socio'] ?? 0 ) > 0 ? min( 999, (int) $p['max_socio'] ) : null,
		);
		if ( '' === $data['nombre'] || $data['precio'] <= 0 || '' === $data['categoria'] ) {
			return new WP_Error( 'tk', 'Nombre, precio y categoría son obligatorios.' );
		}
		if ( ! preg_match( '/^\d+([.,]\d)?$/', $precio ) ) {
			return new WP_Error( 'tk', 'El precio admite como máximo 1 decimal (por ejemplo 1,5).' );
		}
		return $data;
	}

	/** Comidas y eventos con inscripción a los que se puede vincular un producto (id => texto). */
	public static function eventos_ticket() {
		static $c = null;
		if ( null === $c ) {
			global $wpdb;
			$c = array();
			foreach ( $wpdb->get_results( 'SELECT id, titulo, fecha FROM ' . TK_DB::t( 'eventos' ) . " WHERE tipo <> 'informativo' ORDER BY fecha, hora", ARRAY_A ) as $e ) {
				$c[ (int) $e['id'] ] = date_i18n( 'j M', strtotime( $e['fecha'] ) ) . ' · ' . $e['titulo'];
			}
		}
		return $c;
	}

	private static function ticket_opts( $sel ) {
		$h = '<option value="">Sin ticket</option>';
		foreach ( self::eventos_ticket() as $id => $t ) {
			$h .= '<option value="' . $id . '"' . selected( (int) $sel, $id, false ) . '>' . esc_html( $t ) . '</option>';
		}
		return $h;
	}

	private static function venta_opts( $sel ) {
		$h = '';
		foreach ( array( 'barra' => 'Barra', 'app' => 'App del socio', 'ambos' => 'Barra y app' ) as $k => $t ) {
			$h .= '<option value="' . $k . '"' . selected( $sel, $k, false ) . '>' . $t . '</option>';
		}
		return $h;
	}

	private static function publico_opts( $sel ) {
		$h = '';
		foreach ( array( 'ambos' => 'Ambos', 'adulto' => 'Adultos', 'infantil' => 'Infantil' ) as $k => $t ) {
			$h .= '<option value="' . $k . '"' . selected( $sel, $k, false ) . '>' . $t . '</option>';
		}
		return $h;
	}

	public static function publico_txt( $v ) {
		return array( 'adulto' => 'Adultos', 'infantil' => 'Infantil' )[ $v ] ?? 'Ambos';
	}

	/** Precio en céntimos → texto con como mucho 1 decimal ("1,5", "12"). */
	private static function precio_txt( $cents ) {
		return rtrim( rtrim( number_format( $cents / 100, 2, ',', '' ), '0' ), ',' );
	}

	/** Edición en línea desde la lista de productos. */
	public static function ajax_guardar() {
		global $wpdb;
		check_ajax_referer( 'tk_productos' );
		if ( ! current_user_can( 'tk_gestionar' ) ) {
			wp_send_json_error( 'No autorizado.' );
		}
		$p    = wp_unslash( $_POST );
		$data = self::producto_data( $p );
		if ( is_wp_error( $data ) ) {
			wp_send_json_error( $data->get_error_message() );
		}
		$wpdb->update( TK_DB::t( 'productos' ), $data, array( 'id' => (int) $p['id'] ) );
		wp_send_json_success( array( 'nombre' => $data['nombre'], 'precio' => self::precio_txt( $data['precio'] ), 'categoria' => $data['categoria'], 'publico' => $data['publico'], 'evento_id' => (int) $data['evento_id'], 'max_socio' => (string) $data['max_socio'] ) );
	}

	/** Casilla «En la carta». */
	public static function ajax_activo() {
		global $wpdb;
		check_ajax_referer( 'tk_productos' );
		if ( ! current_user_can( 'tk_gestionar' ) ) {
			wp_send_json_error( 'No autorizado.' );
		}
		$wpdb->update( TK_DB::t( 'productos' ), array( 'activo' => empty( $_POST['activo'] ) ? 0 : 1 ), array( 'id' => (int) $_POST['id'] ) );
		wp_send_json_success();
	}

	public static function page_productos() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . TK_DB::t( 'productos' ) . ' ORDER BY categoria, nombre', ARRAY_A );
		$cats = tk_categorias();
		$opts = '';
		foreach ( $cats as $c ) {
			$opts .= '<option value="' . esc_attr( $c ) . '">' . esc_html( $c ) . '</option>';
		}
		echo '<div class="wrap"><h1>Productos</h1>';
		self::notice();
		echo '<h2>Nuevo producto</h2>';
		self::form_open( 'producto' );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th><label for="tk-nombre">Nombre</label></th><td><input id="tk-nombre" name="nombre" class="regular-text" placeholder="Ej.: Comida domingo" required></td></tr>';
		echo '<tr><th><label for="tk-precio">Precio (€)</label></th><td><input id="tk-precio" name="precio" inputmode="decimal" size="8" placeholder="Ej.: 12 o 1,5" pattern="\d+([.,]\d)?" title="Máximo 1 decimal, por ejemplo 1,5" required> <span class="description">Con 1 decimal como máximo. 1 token = 1 €.</span></td></tr>';
		echo '<tr><th><label for="tk-cat">Categoría</label></th><td><select id="tk-cat" name="categoria" required onchange="var m=' . esc_attr( wp_json_encode( (object) tk_setting( 'cat_publico' ) ) ) . ';document.getElementById(\'tk-pub\').value=m[this.value]||\'ambos\';var t=' . esc_attr( wp_json_encode( array_values( array_filter( tk_categorias(), 'tk_cat_ticket' ) ) ) ) . ';document.getElementById(\'tk-max\').value=t.indexOf(this.value)>-1?10:\'\'"><option value="">— Elige —</option>' . $opts . '</select> <span class="description">Las categorías, su orden y a quién van por defecto se cambian en Productos → Categorías.</span></td></tr>';
		echo '<tr><th><label for="tk-pub">Para</label></th><td><select id="tk-pub" name="publico">' . self::publico_opts( 'ambos' ) . '</select> <span class="description">Quién puede comprarlo. En el cobro solo salen los productos del perfil del socio.</span></td></tr>';
		echo '<tr><th><label for="tk-ev">Ticket QR</label></th><td><select id="tk-ev" name="evento_id">' . self::ticket_opts( 0 ) . '</select> <span class="description">Opcional. Los productos de categorías con «Ticket QR» (por ejemplo Comidas) ya dan un QR por unidad sin elegir nada. Vincúlalo a un evento del calendario solo si el QR debe valer únicamente ese día.</span></td></tr>';
		echo '<tr><th><label for="tk-max">Máximo por socio</label></th><td><input id="tk-max" name="max_socio" type="number" min="1" max="999" style="width:6em"> <span class="description">Para productos con QR (comidas): cuántas unidades puede comprar cada socio en total. Vacío, sin límite. Las comidas se ponen solas en 10.</span></td></tr>';
		echo '</table>';
		submit_button( 'Guardar', 'primary', 'submit', false );
		echo '</form>';

		echo '<h2>Carta</h2><p class="description">Desmarca «En la carta» para que un producto deje de salir en el cobro. «Editar» lo cambia en su misma línea.</p>';
		echo '<table class="widefat striped tk-prod"><thead><tr><th style="width:7em">En la carta</th><th>Producto</th><th>Categoría</th><th style="width:9em">Para</th><th>Ticket QR</th><th style="width:6em">Máx. socio</th><th style="width:7em">Precio (€)</th><th style="width:12em"></th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr data-id="' . (int) $r['id'] . '" data-nombre="' . esc_attr( $r['nombre'] ) . '" data-precio="' . esc_attr( self::precio_txt( $r['precio'] ) ) . '" data-categoria="' . esc_attr( $r['categoria'] ) . '" data-publico="' . esc_attr( $r['publico'] ?: 'ambos' ) . '" data-evento="' . (int) $r['evento_id'] . '" data-max="' . esc_attr( (string) $r['max_socio'] ) . '"' . ( $r['activo'] ? '' : ' class="tk-off"' ) . '>';
			echo '<td><input type="checkbox" class="tk-activo" aria-label="En la carta"' . checked( (int) $r['activo'], 1, false ) . '></td>';
			echo '<td class="c-nombre">' . esc_html( $r['nombre'] ) . '</td><td class="c-cat">' . esc_html( $r['categoria'] ) . '</td><td class="c-pub">' . esc_html( self::publico_txt( $r['publico'] ) ) . '</td><td class="c-ev">' . esc_html( self::eventos_ticket()[ (int) $r['evento_id'] ] ?? '—' ) . '</td><td class="c-max">' . esc_html( $r['max_socio'] ?: '—' ) . '</td><td class="c-precio">' . esc_html( self::precio_txt( $r['precio'] ) ) . '</td>';
			echo '<td class="c-acc"><button type="button" class="button button-small tk-editar">Editar</button></td></tr>';
		}
		echo '</tbody></table>';
		?>
<style>
.tk-prod tr.tk-off td:not(:first-child){opacity:.45}
.tk-prod input.tk-in{width:100%}
.tk-prod .c-precio input{width:5em}
.tk-prod .tk-err{color:#b32d2e;display:block;margin-top:.3em}
</style>
<script>
(function () {
	var ajax = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>,
		nonce = <?php echo wp_json_encode( wp_create_nonce( 'tk_productos' ) ); ?>,
		opts = <?php echo wp_json_encode( $opts ); ?>,
		pubOpts = <?php echo wp_json_encode( self::publico_opts( '' ) ); ?>,
		evOpts = <?php echo wp_json_encode( self::ticket_opts( 0 ) ); ?>,
		evTxt = <?php echo wp_json_encode( (object) self::eventos_ticket() ); ?>,
		pubTxt = { adulto: 'Adultos', infantil: 'Infantil', ambos: 'Ambos' };
	function post(data) {
		data._ajax_nonce = nonce;
		return fetch(ajax, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams(data) }).then(function (r) { return r.json(); });
	}
	function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
	function ver(tr) {
		tr.querySelector('.c-nombre').textContent = tr.dataset.nombre;
		tr.querySelector('.c-cat').textContent = tr.dataset.categoria;
		tr.querySelector('.c-precio').textContent = tr.dataset.precio;
		tr.querySelector('.c-pub').textContent = pubTxt[tr.dataset.publico] || 'Ambos';
		tr.querySelector('.c-ev').textContent = evTxt[tr.dataset.evento] || '—';
		tr.querySelector('.c-max').textContent = tr.dataset.max || '—';
		tr.querySelector('.c-acc').innerHTML = '<button type="button" class="button button-small tk-editar">Editar</button>';
	}
	function editar(tr) {
		tr.querySelector('.c-nombre').innerHTML = '<input class="tk-in" name="nombre" value="' + esc(tr.dataset.nombre) + '">';
		tr.querySelector('.c-cat').innerHTML = '<select name="categoria">' + opts + '</select>';
		tr.querySelector('.c-cat select').value = tr.dataset.categoria;
		tr.querySelector('.c-pub').innerHTML = '<select name="publico">' + pubOpts + '</select>';
		tr.querySelector('.c-pub select').value = tr.dataset.publico || 'ambos';
		tr.querySelector('.c-ev').innerHTML = '<select name="evento_id">' + evOpts + '</select>';
		tr.querySelector('.c-ev select').value = tr.dataset.evento > 0 ? tr.dataset.evento : '';
		tr.querySelector('.c-max').innerHTML = '<input name="max_socio" type="number" min="1" max="999" style="width:5em" value="' + esc(tr.dataset.max) + '">';
		tr.querySelector('.c-precio').innerHTML = '<input name="precio" inputmode="decimal" value="' + esc(tr.dataset.precio) + '">';
		tr.querySelector('.c-acc').innerHTML = '<button type="button" class="button button-primary button-small tk-guardar">Guardar</button> <button type="button" class="button button-small tk-cancelar">Cancelar</button>';
		tr.querySelector('.c-nombre input').focus();
	}
	function guardar(tr) {
		var b = tr.querySelector('.tk-guardar'); b.disabled = true;
		post({ action: 'tk_producto_guardar', id: tr.dataset.id,
			nombre: tr.querySelector('[name=nombre]').value,
			precio: tr.querySelector('[name=precio]').value,
			categoria: tr.querySelector('[name=categoria]').value,
			publico: tr.querySelector('[name=publico]').value,
			evento_id: tr.querySelector('[name=evento_id]').value,
			max_socio: tr.querySelector('[name=max_socio]').value
		}).then(function (r) {
			if (!r.success) {
				b.disabled = false;
				var e = tr.querySelector('.tk-err') || tr.querySelector('.c-acc').appendChild(document.createElement('span'));
				e.className = 'tk-err'; e.textContent = r.data || 'No se pudo guardar.';
				return;
			}
			tr.dataset.nombre = r.data.nombre; tr.dataset.precio = r.data.precio; tr.dataset.categoria = r.data.categoria; tr.dataset.publico = r.data.publico; tr.dataset.evento = r.data.evento_id; tr.dataset.max = r.data.max_socio;
			ver(tr);
		});
	}
	var tabla = document.querySelector('.tk-prod');
	tabla.addEventListener('click', function (e) {
		var tr = e.target.closest('tr');
		if (e.target.classList.contains('tk-editar')) editar(tr);
		else if (e.target.classList.contains('tk-cancelar')) ver(tr);
		else if (e.target.classList.contains('tk-guardar')) guardar(tr);
	});
	tabla.addEventListener('keydown', function (e) {
		var tr = e.target.closest('tr');
		if (e.key === 'Enter' && tr.querySelector('.tk-guardar')) { e.preventDefault(); guardar(tr); }
		if (e.key === 'Escape' && tr.querySelector('.tk-cancelar')) ver(tr);
	});
	tabla.addEventListener('change', function (e) {
		if (!e.target.classList.contains('tk-activo')) return;
		var tr = e.target.closest('tr'), on = e.target.checked;
		tr.classList.toggle('tk-off', !on);
		post({ action: 'tk_producto_activo', id: tr.dataset.id, activo: on ? 1 : '' }).then(function (r) {
			if (!r.success) { e.target.checked = !on; tr.classList.toggle('tk-off', on); alert('No se pudo cambiar.'); }
		});
	});
})();
</script>
<?php
		echo '</div>';
	}

	/** Productos → Categorías: nombre, orden en la carta y «Para» por defecto. */
	public static function page_categorias() {
		global $wpdb;
		$cuenta = array();
		foreach ( $wpdb->get_results( 'SELECT categoria, COUNT(*) n FROM ' . TK_DB::t( 'productos' ) . ' GROUP BY categoria', ARRAY_A ) as $r ) {
			$cuenta[ (string) $r['categoria'] ] = (int) $r['n'];
		}
		echo '<div class="wrap"><h1>Categorías de productos</h1>';
		self::notice();
		echo '<p class="description">El orden de esta lista es el de la carta en el cobro. «Para» es el valor que se pone solo al crear un producto de esa categoría. «Se vende en»: <strong>Barra</strong>, solo en /camareros/; <strong>App del socio</strong>, solo en la pestaña Calendario → Comidas (con su QR); <strong>Barra y app</strong>, en los dos.</p>';
		self::form_open( 'categorias' );
		echo '<table class="widefat striped tk-cats"><thead><tr><th style="width:5em">Orden</th><th>Nombre</th><th style="width:10em">Para (por defecto)</th><th style="width:8em">Ticket QR</th><th style="width:9em">Se vende en</th><th>Productos</th><th></th></tr></thead><tbody>';
		$fila = function ( $c, $i ) use ( $cuenta ) {
			$n = $cuenta[ $c ] ?? 0;
			return '<tr><td><button type="button" class="button button-small tk-up" aria-label="Subir">↑</button> <button type="button" class="button button-small tk-down" aria-label="Bajar">↓</button></td>'
				. '<td><input type="hidden" name="cat_orig[]" value="' . esc_attr( $c ) . '"><input name="cat_nombre[]" class="regular-text" value="' . esc_attr( $c ) . '" placeholder="Nombre de la categoría"></td>'
				. '<td><select name="cat_pub[]">' . self::publico_opts( '' === $c ? 'ambos' : tk_cat_publico( $c ) ) . '</select></td>'
				. '<td><label><input type="checkbox" name="cat_ticket[' . $i . ']" value="1"' . checked( '' !== $c && tk_cat_ticket( $c ), true, false ) . '> Un QR por unidad</label></td>'
				. '<td><select name="cat_venta[]">' . self::venta_opts( '' === $c ? 'barra' : tk_cat_venta( $c ) ) . '</select></td>'
				. '<td>' . ( $n ? $n . ' · <label><input type="checkbox" name="cat_aplicar[' . $i . ']" value="1"> Aplicar «Para» a sus ' . $n . ' productos</label>' : '—' ) . '</td>'
				. '<td>' . ( $n ? '<span class="description">Con productos: no se puede quitar</span>' : '<button type="button" class="button-link-delete tk-del">Quitar</button>' ) . '</td></tr>';
		};
		foreach ( tk_categorias() as $i => $c ) {
			echo $fila( $c, $i );
		}
		echo '</tbody></table><p><button type="button" class="button" id="tk-cat-add">Añadir categoría</button></p>';
		submit_button( 'Guardar categorías' );
		echo '</form>';
		echo '<p class="description">Si cambias el nombre de una categoría, sus productos pasan a la nueva sin perder nada.</p>';
		?>
<script>
(function () {
	var tb = document.querySelector('.tk-cats tbody'), nueva = <?php echo wp_json_encode( $fila( '', 0 ) ); ?>;
	function reindex() { // las casillas «Aplicar» van con su fila
		tb.querySelectorAll('tr').forEach(function (tr, i) { var c = tr.querySelector('[name^="cat_aplicar"]'); if (c) c.name = 'cat_aplicar[' + i + ']'; tr.querySelector('[name^="cat_ticket"]').name = 'cat_ticket[' + i + ']'; });
	}
	document.getElementById('tk-cat-add').onclick = function () { tb.insertAdjacentHTML('beforeend', nueva); reindex(); tb.lastElementChild.querySelector('[name="cat_nombre[]"]').focus(); };
	tb.addEventListener('click', function (e) {
		var tr = e.target.closest('tr'); if (!tr) return;
		if (e.target.classList.contains('tk-up') && tr.previousElementSibling) tb.insertBefore(tr, tr.previousElementSibling);
		if (e.target.classList.contains('tk-down') && tr.nextElementSibling) tb.insertBefore(tr.nextElementSibling, tr);
		if (e.target.classList.contains('tk-del')) tr.remove();
		reindex();
	});
})();
</script>
<?php
		echo '</div>';
	}

	public static function page_tarjetas() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT t.*, u.display_name, u.user_login FROM ' . TK_DB::t( 'tarjetas' ) . " t LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id ORDER BY t.id DESC LIMIT 500", ARRAY_A );
		echo '<div class="wrap"><h1>Tarjetas</h1>';
		self::notice();
		self::form_open( 'tarjeta' );
		echo '<p><input name="socio" placeholder="Usuario o email del socio" required> <input name="uid" placeholder="UID de la tarjeta (hex)" required> ';
		echo '<select name="formato"><option value="tarjeta">Tarjeta</option><option value="llavero">Llavero</option><option value="pulsera">Pulsera</option><option value="pegatina">Pegatina</option></select> ';
		submit_button( 'Vincular', 'primary', 'submit', false );
		echo '</p></form>';
		echo '<table class="widefat striped"><thead><tr><th>UID</th><th>Formato</th><th>Socio</th><th>Estado</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><td><code>' . esc_html( $r['uid'] ) . '</code></td><td>' . esc_html( $r['formato'] ) . '</td><td>' . esc_html( $r['display_name'] . ' (' . $r['user_login'] . ')' ) . '</td><td>' . esc_html( $r['estado'] ) . '</td><td>';
			self::form_open( 'tarjeta_estado' );
			$nuevo = 'activa' === $r['estado'] ? 'bloqueada' : 'activa';
			echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><input type="hidden" name="estado" value="' . esc_attr( $nuevo ) . '">';
			submit_button( 'activa' === $r['estado'] ? 'Bloquear' : 'Reactivar', 'small', 'submit', false );
			echo '</form></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function page_movimientos() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT m.*, u.display_name FROM ' . TK_DB::t( 'movimientos' ) . " m LEFT JOIN {$wpdb->users} u ON u.ID = m.user_id ORDER BY m.id DESC LIMIT 300", ARRAY_A );
		echo '<div class="wrap"><h1>Movimientos</h1>';
		self::notice();
		echo '<h2>Ajuste manual</h2>';
		self::form_open( 'ajuste' );
		echo '<p><input name="socio" placeholder="Usuario o email del socio" required> <input name="importe" placeholder="Euros (+ o -)" size="10" required> <input name="motivo" placeholder="Motivo (obligatorio)" required size="40"> ';
		submit_button( 'Registrar ajuste', 'secondary', 'submit', false );
		echo '</p></form>';
		echo '<table class="widefat striped"><thead><tr><th>#</th><th>Fecha (UTC)</th><th>Socio</th><th>Tipo</th><th>Importe</th><th>Saldo tras</th><th>Detalle</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$det = '';
			foreach ( (array) json_decode( (string) $r['detalle'], true ) as $l ) {
				if ( isset( $l['nombre'] ) ) {
					$det .= (int) $l['cantidad'] . '× ' . $l['nombre'] . ' ';
				}
			}
			echo '<tr><td>' . (int) $r['id'] . '</td><td>' . esc_html( $r['creado'] ) . '</td><td>' . esc_html( $r['display_name'] ) . '</td>';
			echo '<td>' . esc_html( $r['tipo'] ) . ( $r['simulado'] ? ' <em>(simulado)</em>' : '' ) . '</td>';
			echo '<td>' . esc_html( tk_fmt( $r['importe'] ) ) . '</td><td>' . esc_html( tk_fmt( $r['saldo_despues'] ) ) . '</td>';
			echo '<td>' . esc_html( trim( $det . ' ' . $r['referencia'] ) ) . '</td><td>';
			if ( 'cobro' === $r['tipo'] ) {
				self::form_open( 'devolucion' );
				echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '">';
				submit_button( 'Devolver', 'small', 'submit', false, array( 'onclick' => "return confirm('¿Devolver este cobro al socio?')" ) );
				echo '</form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function page_terminales() {
		global $wpdb;
		$me    = get_current_user_id();
		$token = get_transient( 'tk_token_' . $me );
		delete_transient( 'tk_token_' . $me );
		$rows = $wpdb->get_results( 'SELECT * FROM ' . TK_DB::t( 'terminales' ) . ' ORDER BY id DESC', ARRAY_A );
		echo '<div class="wrap"><h1>Terminales</h1>';
		self::notice();
		if ( $token ) {
			echo '<div class="notice notice-success"><p>Token del terminal: <code style="user-select:all">' . esc_html( $token ) . '</code></p></div>';
		}
		echo '<p>Cada tablet o PDA con la app Android necesita su propio token. El terminal web (<code>[tk_terminal]</code>) usa la sesión del operador y no necesita token.</p>';
		self::form_open( 'terminal' );
		echo '<p><input name="nombre" placeholder="Nombre (p. ej. Tablet barra)" required> ';
		submit_button( 'Crear terminal', 'primary', 'submit', false );
		echo '</p></form>';
		echo '<table class="widefat striped"><thead><tr><th>Nombre</th><th>Estado</th><th>Último uso</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( $r['nombre'] ) . '</td><td>' . ( $r['activo'] ? 'Activo' : 'Desactivado' ) . '</td><td>' . esc_html( $r['ultimo_uso'] ) . '</td><td>';
			if ( $r['activo'] ) {
				self::form_open( 'terminal_baja' );
				echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '">';
				submit_button( 'Desactivar', 'small', 'submit', false );
				echo '</form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function page_ajustes() {
		echo '<div class="wrap"><h1>Ajustes</h1>';
		self::notice();
		self::form_open( 'ajustes' );
		echo '<table class="form-table">';
		echo '<tr><th>Modo de recarga</th><td><strong>' . ( 'simulado' === tk_modo_recarga() ? 'Simulado' : 'TPV' . ( tk_es_prueba() ? ' (entorno de pruebas)' : ' (real)' ) ) . '</strong>. Se cambia con el plugin «Socios Tokens · TPV», en Monedero → TPV.</td></tr>';
		echo '<tr><th>Recarga mínima (€)</th><td><input name="recarga_min" value="' . esc_attr( tk_fmt( tk_setting( 'recarga_min' ) ) ) . '"></td></tr>';
		echo '<tr><th>Recarga máxima (€)</th><td><input name="recarga_max" value="' . esc_attr( tk_fmt( tk_setting( 'recarga_max' ) ) ) . '"></td></tr>';
		echo '<tr><th>Botones rápidos</th><td><input name="recarga_rapidas" value="' . esc_attr( tk_setting( 'recarga_rapidas' ) ) . '"> <span class="description">Separados por comas</span></td></tr>';
		echo '<tr><th>Aviso de poco saldo (igual o menor que, en €)</th><td><input name="aviso_saldo" value="' . esc_attr( tk_fmt( tk_setting( 'aviso_saldo' ) ) ) . '"></td></tr>';
		echo '<tr><th>Página del área de socios</th><td>' . esc_html( home_url() ) . '<input name="url_socios" value="' . esc_attr( tk_setting( 'url_socios' ) ) . '"></td></tr>';
		echo '<tr><th>Página de camareros</th><td>' . esc_html( home_url() ) . '<input name="url_camareros" value="' . esc_attr( tk_setting( 'url_camareros' ) ) . '"> <span class="description">Al entrar, cada uno va a su página. Los administradores van al escritorio.</span></td></tr>';
		echo '</table>';
		submit_button( 'Guardar' );
		echo '</form>';
		echo '<hr><h2>Fin de la fase de pruebas</h2><p>Deshace todo lo hecho en modo de pruebas (recargas simuladas y cobros de prueba). Cada socio vuelve a su saldo real, por ejemplo el importado del listado. Los movimientos se conservan.</p>';
		self::form_open( 'reset' );
		echo '<p><input name="confirmar" placeholder="Escribe DESHACER PRUEBAS"> ';
		submit_button( 'Deshacer movimientos de prueba', 'delete', 'submit', false );
		echo '</p></form></div>';
	}

	/** Perfil de usuario: número de socio, saldo y PIN de operador. */
	public static function user_fields( $user ) {
		if ( ! current_user_can( 'tk_gestionar' ) ) {
			return;
		}
		echo '<h2>Monedero</h2><table class="form-table">';
		echo '<tr><th>Saldo</th><td>' . esc_html( tk_fmt( TK_Ledger::balance( $user->ID ) ) ) . ' €</td></tr>';
		echo '<tr><th><label for="tk_saldo_fijar">Poner el saldo en</label></th><td><input id="tk_saldo_fijar" name="tk_saldo_fijar" size="8" pattern="\\d+([.,]\\d)?" placeholder="€"> <span class="description">Déjalo vacío para no tocarlo. Se registra un ajuste por la diferencia y queda en Movimientos.</span></td></tr>';
		if ( ! user_can( $user, 'tk_cobrar' ) ) {
			echo '<tr><th>Acceso</th><td><label><input type="checkbox" name="tk_reset_acceso" value="1"> Restablecer: el teléfono vuelve a ser su contraseña y tendrá que cambiarla al entrar</label></td></tr>';
		}
		echo '<tr><th><label for="tk_telefono">Teléfono</label></th><td><input id="tk_telefono" name="tk_telefono" value="' . esc_attr( get_user_meta( $user->ID, 'tk_telefono', true ) ) . '"></td></tr>';
		echo '<tr><th><label for="tk_numero_socio">Número de socio</label></th><td><input id="tk_numero_socio" name="tk_numero_socio" value="' . esc_attr( get_user_meta( $user->ID, 'tk_numero_socio', true ) ) . '"></td></tr>';
		if ( user_can( $user, 'tk_cobrar' ) ) {
			echo '<tr><th><label for="tk_pin">PIN de operador</label></th><td><input id="tk_pin" name="tk_pin" type="password" inputmode="numeric" pattern="[0-9]{4,8}" autocomplete="new-password"> <span class="description">4–8 cifras. Déjalo vacío para no cambiarlo.</span></td></tr>';
		}
		echo '</table>';
		wp_nonce_field( 'tk_user', 'tk_user_nonce' );
	}

	public static function save_user_fields( $user_id ) {
		if ( ! current_user_can( 'tk_gestionar' ) || empty( $_POST['tk_user_nonce'] ) || ! wp_verify_nonce( $_POST['tk_user_nonce'], 'tk_user' ) ) {
			return;
		}
		if ( isset( $_POST['tk_telefono'] ) ) {
			update_user_meta( $user_id, 'tk_telefono', sanitize_text_field( wp_unslash( $_POST['tk_telefono'] ) ) );
		}
		if ( isset( $_POST['tk_numero_socio'] ) ) {
			update_user_meta( $user_id, 'tk_numero_socio', sanitize_text_field( wp_unslash( $_POST['tk_numero_socio'] ) ) );
		}
		$fijar = isset( $_POST['tk_saldo_fijar'] ) ? trim( wp_unslash( $_POST['tk_saldo_fijar'] ) ) : '';
		if ( '' !== $fijar && preg_match( '/^\d+([.,]\d)?$/', $fijar ) ) {
			$dif = self::cents( $fijar ) - TK_Ledger::balance( $user_id );
			if ( $dif ) {
				TK_Ledger::apply( array(
					'user_id'           => $user_id,
					'tipo'              => 'ajuste',
					'importe'           => $dif,
					'simulado'          => 0,
					'referencia'        => 'Saldo fijado en ' . $fijar . ' desde el perfil',
					'clave_unica'       => 'ajuste-' . wp_generate_uuid4(),
					'operador_id'       => get_current_user_id(),
					'permitir_negativo' => true,
				) );
			}
		}
		if ( ! empty( $_POST['tk_reset_acceso'] ) && ! user_can( $user_id, 'tk_cobrar' ) ) {
			if ( ! TK_Acceso::poner_inicial( $user_id ) ) {
				add_action( 'user_profile_update_errors', function ( $errors ) {
					$errors->add( 'tk_tel', 'No se ha restablecido el acceso: el usuario no tiene un teléfono válido.' );
				} );
			}
		}
		if ( ! empty( $_POST['tk_pin'] ) && preg_match( '/^[0-9]{4,8}$/', $_POST['tk_pin'] ) ) {
			TK_Members::set_pin( $user_id, $_POST['tk_pin'] );
		}
	}
}
