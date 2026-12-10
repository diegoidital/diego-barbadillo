<?php
defined( 'ABSPATH' ) || exit;

/** Panel de administración: Tokens → Resumen, Productos, Tarjetas, Movimientos, Terminales, Ajustes. */
class TK_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_tk_accion', array( __CLASS__, 'handle' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'user_fields' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'user_fields' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save_user_fields' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_user_fields' ) );
	}

	public static function menu() {
		add_menu_page( 'Tokens', 'Tokens', 'tk_gestionar', 'tk', array( __CLASS__, 'page_resumen' ), 'dashicons-tickets-alt', 56 );
		add_submenu_page( 'tk', 'Resumen', 'Resumen', 'tk_gestionar', 'tk', array( __CLASS__, 'page_resumen' ) );
		add_submenu_page( 'tk', 'Productos', 'Productos', 'tk_gestionar', 'tk-productos', array( __CLASS__, 'page_productos' ) );
		add_submenu_page( 'tk', 'Tarjetas', 'Tarjetas', 'tk_gestionar', 'tk-tarjetas', array( __CLASS__, 'page_tarjetas' ) );
		add_submenu_page( 'tk', 'Movimientos', 'Movimientos', 'tk_gestionar', 'tk-movimientos', array( __CLASS__, 'page_movimientos' ) );
		add_submenu_page( 'tk', 'Terminales', 'Terminales', 'tk_gestionar', 'tk-terminales', array( __CLASS__, 'page_terminales' ) );
		add_submenu_page( 'tk', 'Ajustes', 'Ajustes', 'tk_gestionar', 'tk-ajustes', array( __CLASS__, 'page_ajustes' ) );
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
				$cats = tk_categorias();
				$data = array(
					'nombre'    => sanitize_text_field( $p['nombre'] ),
					'precio'    => self::cents( $p['precio'] ),
					'categoria' => in_array( $p['categoria'], $cats, true ) ? $p['categoria'] : '',
				);
				if ( '' === $data['nombre'] || $data['precio'] <= 0 || '' === $data['categoria'] ) {
					self::back( 'tk-productos', 'Nombre, tokens y categoría son obligatorios.' );
				}
				if ( ! preg_match( '/^\d+([.,]\d)?$/', trim( (string) $p['precio'] ) ) ) {
					self::back( 'tk-productos', 'Los tokens admiten como máximo 1 decimal (por ejemplo 1,5).' );
				}
				if ( ! empty( $p['id'] ) ) {
					$wpdb->update( TK_DB::t( 'productos' ), $data, array( 'id' => (int) $p['id'] ) );
				} else {
					$wpdb->insert( TK_DB::t( 'productos' ), $data + array( 'activo' => 1, 'orden' => 0 ) );
				}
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
					'simulado'    => 'simulado' === tk_setting( 'modo_recarga' ) ? 1 : 0,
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
				update_option( 'tk_settings', array(
					'modo_recarga'    => 'simulado', // 'real' llega en la fase 2 con la pasarela.
					'recarga_min'     => max( 100, self::cents( $p['recarga_min'] ) ),
					'recarga_max'     => max( 100, self::cents( $p['recarga_max'] ) ),
					'recarga_rapidas' => preg_replace( '/[^0-9,]/', '', $p['recarga_rapidas'] ),
					'aviso_saldo'     => self::cents( $p['aviso_saldo'] ),
					'categorias'      => implode( ',', array_filter( array_map( 'trim', explode( ',', sanitize_text_field( $p['categorias'] ) ) ) ) ),
				) );
				self::back( 'tk-ajustes', 'Ajustes guardados.' );
				break;

			case 'reset':
				if ( 'PONER A CERO' !== trim( $p['confirmar'] ) ) {
					self::back( 'tk-ajustes', 'Escribe PONER A CERO para confirmar.' );
				}
				$n = TK_Ledger::reset_all( $me );
				self::back( 'tk-ajustes', sprintf( 'Saldos puestos a cero: %d socios.', $n ) );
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
		echo '<div class="wrap"><h1>Tokens · Resumen</h1>';
		self::notice();
		if ( 'simulado' === tk_setting( 'modo_recarga' ) ) {
			echo '<div class="notice notice-warning"><p><strong>Fase de pruebas:</strong> las recargas son simuladas y no mueven dinero real.</p></div>';
		}
		echo '<table class="widefat striped" style="max-width:600px"><tbody>';
		echo '<tr><th>Saldo pendiente de todos los socios</th><td><strong>' . esc_html( tk_fmt( TK_Ledger::total_pending() ) ) . ' tokens</strong></td></tr>';
		echo '<tr><th>Cobrado hoy</th><td>' . esc_html( tk_fmt( $cobrado ) ) . ' tokens en ' . (int) $ops . ' operaciones</td></tr>';
		echo '<tr><th>Recargado hoy</th><td>' . esc_html( tk_fmt( $recarg ) ) . ' tokens</td></tr>';
		echo '</tbody></table>';
		echo '<h2>Para empezar</h2><ol>';
		echo '<li>Crea una página con <code>[tk_area_socio]</code> (área de socio) y otra privada con <code>[tk_terminal]</code> (terminal de cobro web).</li>';
		echo '<li>Da de alta productos en <em>Productos</em>.</li>';
		echo '<li>Asigna el rol <em>Operador de cobro</em> a quien vaya a cobrar y fija su PIN en su perfil.</li>';
		echo '</ol></div>';
	}

	public static function page_productos() {
		global $wpdb;
		$edit = ! empty( $_GET['editar'] ) ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . TK_DB::t( 'productos' ) . ' WHERE id = %d', (int) $_GET['editar'] ), ARRAY_A ) : null;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . TK_DB::t( 'productos' ) . ' ORDER BY activo DESC, categoria, nombre', ARRAY_A );
		$cats = tk_categorias();
		echo '<div class="wrap"><h1>Productos</h1>';
		self::notice();
		echo '<h2>' . ( $edit ? 'Editar producto' : 'Nuevo producto' ) . '</h2>';
		self::form_open( 'producto' );
		echo '<input type="hidden" name="id" value="' . esc_attr( $edit['id'] ?? '' ) . '">';
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th><label for="tk-nombre">Nombre</label></th><td><input id="tk-nombre" name="nombre" class="regular-text" placeholder="Ej.: Comida domingo" required value="' . esc_attr( $edit['nombre'] ?? '' ) . '"></td></tr>';
		echo '<tr><th><label for="tk-precio">Tokens</label></th><td><input id="tk-precio" name="precio" inputmode="decimal" size="8" placeholder="Ej.: 12 o 1,5" pattern="\d+([.,]\d)?" title="Máximo 1 decimal, por ejemplo 1,5" required value="' . esc_attr( $edit ? rtrim( rtrim( number_format( $edit['precio'] / 100, 2, ',', '' ), '0' ), ',' ) : '' ) . '"> <span class="description">Lo que cuesta, con 1 decimal como máximo. 1 token = 1 €.</span></td></tr>';
		echo '<tr><th><label for="tk-cat">Categoría</label></th><td><select id="tk-cat" name="categoria" required><option value="">— Elige —</option>';
		foreach ( $cats as $c ) {
			echo '<option value="' . esc_attr( $c ) . '"' . selected( $edit['categoria'] ?? '', $c, false ) . '>' . esc_html( $c ) . '</option>';
		}
		echo '</select> <span class="description">Las categorías se cambian en Tokens → Ajustes.</span></td></tr>';
		echo '</table>';
		submit_button( 'Guardar', 'primary', 'submit', false );
		if ( $edit ) {
			echo ' <a class="button" href="' . esc_url( admin_url( 'admin.php?page=tk-productos' ) ) . '">Cancelar</a>';
		}
		echo '</form>';
		echo '<h2>Carta</h2><table class="widefat striped"><thead><tr><th>Producto</th><th>Categoría</th><th>Tokens</th><th>Estado</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( $r['nombre'] ) . '</td><td>' . esc_html( $r['categoria'] ) . '</td><td>' . esc_html( tk_fmt( $r['precio'] ) ) . '</td><td>' . ( $r['activo'] ? 'En la carta' : 'Retirado' ) . '</td><td>';
			echo '<a class="button button-small" href="' . esc_url( add_query_arg( array( 'page' => 'tk-productos', 'editar' => $r['id'] ), admin_url( 'admin.php' ) ) ) . '">Editar</a> ';
			self::form_open( 'producto_estado' );
			echo '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><input type="hidden" name="activo" value="' . ( $r['activo'] ? '' : '1' ) . '">';
			submit_button( $r['activo'] ? 'Retirar' : 'Volver a la carta', 'small', 'submit', false );
			echo '</form></td></tr>';
		}
		echo '</tbody></table><style>.widefat form{display:inline}</style></div>';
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
		echo '<p><input name="socio" placeholder="Usuario o email del socio" required> <input name="importe" placeholder="Tokens (+ o -)" size="10" required> <input name="motivo" placeholder="Motivo (obligatorio)" required size="40"> ';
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
		echo '<tr><th>Modo de recarga</th><td><strong>Simulado</strong> (fase 1). El cobro real se activa en la fase 2 con la pasarela.</td></tr>';
		echo '<tr><th>Recarga mínima (tokens)</th><td><input name="recarga_min" value="' . esc_attr( tk_fmt( tk_setting( 'recarga_min' ) ) ) . '"></td></tr>';
		echo '<tr><th>Recarga máxima (tokens)</th><td><input name="recarga_max" value="' . esc_attr( tk_fmt( tk_setting( 'recarga_max' ) ) ) . '"></td></tr>';
		echo '<tr><th>Botones rápidos</th><td><input name="recarga_rapidas" value="' . esc_attr( tk_setting( 'recarga_rapidas' ) ) . '"> <span class="description">Separados por comas</span></td></tr>';
		echo '<tr><th>Aviso de poco saldo (igual o menor que, en tokens)</th><td><input name="aviso_saldo" value="' . esc_attr( tk_fmt( tk_setting( 'aviso_saldo' ) ) ) . '"></td></tr>';
		echo '<tr><th>Categorías de productos</th><td><input name="categorias" class="regular-text" value="' . esc_attr( tk_setting( 'categorias' ) ) . '"> <span class="description">Separadas por comas. Aparecen en el desplegable de Productos.</span></td></tr>';
		echo '</table>';
		submit_button( 'Guardar' );
		echo '</form>';
		echo '<hr><h2>Fin de la fase de pruebas</h2><p>Pone a cero el saldo de todos los socios con un ajuste. Los movimientos se conservan.</p>';
		self::form_open( 'reset' );
		echo '<p><input name="confirmar" placeholder="Escribe PONER A CERO"> ';
		submit_button( 'Poner saldos a cero', 'delete', 'submit', false );
		echo '</p></form></div>';
	}

	/** Perfil de usuario: número de socio, saldo y PIN de operador. */
	public static function user_fields( $user ) {
		if ( ! current_user_can( 'tk_gestionar' ) ) {
			return;
		}
		echo '<h2>Tokens</h2><table class="form-table">';
		echo '<tr><th>Saldo</th><td>' . esc_html( tk_fmt( TK_Ledger::balance( $user->ID ) ) ) . ' tokens</td></tr>';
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
		if ( isset( $_POST['tk_numero_socio'] ) ) {
			update_user_meta( $user_id, 'tk_numero_socio', sanitize_text_field( wp_unslash( $_POST['tk_numero_socio'] ) ) );
		}
		if ( ! empty( $_POST['tk_pin'] ) && preg_match( '/^[0-9]{4,8}$/', $_POST['tk_pin'] ) ) {
			TK_Members::set_pin( $user_id, $_POST['tk_pin'] );
		}
	}
}
