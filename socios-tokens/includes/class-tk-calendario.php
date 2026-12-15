<?php
defined( 'ABSPATH' ) || exit;

/**
 * Calendario de eventos: se gestiona en Monedero → Calendario y los socios lo ven
 * en la pestaña «Calendario» de su área.
 */
class TK_Calendario {

	const TIPOS = array(
		'pago'        => 'De pago (se paga con el saldo al apuntarse)',
		'comida'      => 'Comida (se compra con el saldo y da un ticket con QR para recogerla)',
		'inscripcion' => 'Gratis, hay que apuntarse',
		'informativo' => 'Gratis, solo informativo',
	);

	const MESES = array( 1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre' );

	public static function init() {
		add_action( 'admin_menu', function () {
			add_submenu_page( 'tk', 'Calendario', 'Calendario', 'tk_gestionar', 'tk-calendario', array( __CLASS__, 'page' ) );
		}, 15 );
		add_action( 'admin_post_tk_evento', array( __CLASS__, 'guardar' ) );
		add_action( 'admin_post_tk_evento_borrar', array( __CLASS__, 'borrar' ) );
		add_action( 'admin_post_tk_eventos_importar', array( __CLASS__, 'importar' ) );
		add_action( 'rest_api_init', function () {
			register_rest_route( TK_Rest::NS, '/socio/eventos', array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest' ),
				'permission_callback' => 'is_user_logged_in',
			) );
			register_rest_route( TK_Rest::NS, '/socio/eventos/(?P<id>\d+)/apuntarse', array(
				array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'apuntarse' ), 'permission_callback' => 'is_user_logged_in' ),
				array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'desapuntarse' ), 'permission_callback' => 'is_user_logged_in' ),
			) );
			register_rest_route( TK_Rest::NS, '/socio/entradas', array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'entradas' ),
				'permission_callback' => 'is_user_logged_in',
			) );
			register_rest_route( TK_Rest::NS, '/terminal/entrada', array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'validar' ),
				'permission_callback' => array( 'TK_Rest', 'can_charge' ),
			) );
		} );
	}

	/** Eventos que tocan el mes (también los de varios días que empiezan antes). */
	public static function del_mes( $y, $m ) {
		global $wpdb;
		$ini = sprintf( '%04d-%02d-01', $y, $m );
		$fin = gmdate( 'Y-m-t', strtotime( $ini ) );
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT id, titulo, fecha, fecha_fin, hora, lugar, descripcion, tipo, precio, max_socio FROM ' . TK_DB::t( 'eventos' ) . ' WHERE fecha <= %s AND COALESCE(fecha_fin, fecha) >= %s ORDER BY fecha, hora, id',
			$fin, $ini
		), ARRAY_A );
	}

	private static function mes_param( $v ) {
		if ( preg_match( '/^(\d{4})-(\d{2})$/', (string) $v, $mm ) && $mm[2] >= 1 && $mm[2] <= 12 ) {
			return array( (int) $mm[1], (int) $mm[2] );
		}
		return array( (int) current_time( 'Y' ), (int) current_time( 'n' ) );
	}

	public static function rest( WP_REST_Request $req ) {
		if ( ! tk_pestana_ok( get_current_user_id(), 'calendario' ) ) {
			return array( 'mes' => '', 'eventos' => array() );
		}
		list( $y, $m ) = self::mes_param( $req->get_param( 'mes' ) );
		global $wpdb;
		$ev  = self::del_mes( $y, $m );
		$uid = get_current_user_id();
		$mis = array();
		if ( $ev ) {
			foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT evento_id, codigo, validado FROM ' . TK_DB::t( 'inscripciones' ) . ' WHERE user_id = %d ORDER BY id', $uid ), ARRAY_A ) as $i ) {
				$mis[ (int) $i['evento_id'] ][] = array( 'codigo' => $i['codigo'], 'validado' => $i['validado'] ? get_date_from_gmt( $i['validado'], 'd/m H:i' ) : null );
			}
		}
		$hoy = current_time( 'Y-m-d' );
		foreach ( $ev as &$e ) {
			$e['precio']   = (int) $e['precio'];
			$e['tickets']  = $mis[ (int) $e['id'] ] ?? array();
			$e['max']      = (int) $e['max_socio'] ? max( 0, (int) $e['max_socio'] - count( $e['tickets'] ) ) : 20; // cuántas más puede comprar
			$e['inscrito'] = (bool) $e['tickets'];
			$e['pasado']   = ( $e['fecha_fin'] ?: $e['fecha'] ) < $hoy;
		}
		return array( 'mes' => sprintf( '%04d-%02d', $y, $m ), 'eventos' => $ev );
	}

	private static function evento( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . TK_DB::t( 'eventos' ) . ' WHERE id = %d', (int) $id ), ARRAY_A );
	}

	/** Apuntarse. En los de pago se cobra el precio en tokens del saldo, una sola vez. */
	public static function apuntarse( WP_REST_Request $req ) {
		global $wpdb;
		if ( ! tk_pestana_ok( get_current_user_id(), 'calendario' ) ) {
			return new WP_Error( 'tk_pestana', 'El calendario no está disponible para tu perfil.', array( 'status' => 403 ) );
		}
		$e   = self::evento( $req['id'] );
		$uid = get_current_user_id();
		if ( ! $e || ! in_array( $e['tipo'], array( 'pago', 'comida', 'inscripcion' ), true ) ) {
			return new WP_Error( 'tk_evento', 'En este evento no hace falta apuntarse.', array( 'status' => 400 ) );
		}
		if ( $e['fecha'] < current_time( 'Y-m-d' ) ) {
			return new WP_Error( 'tk_evento', 'Este evento ya ha empezado.', array( 'status' => 400 ) );
		}
		$t        = TK_DB::t( 'inscripciones' );
		$comida   = 'comida' === $e['tipo'];
		$cantidad = $comida ? max( 1, min( 20, (int) $req->get_param( 'cantidad' ) ) ) : 1;
		if ( $comida && (int) $e['max_socio'] > 0 ) {
			$ya = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE evento_id = %d AND user_id = %d", $e['id'], $uid ) );
			if ( $ya + $cantidad > (int) $e['max_socio'] ) {
				$q = max( 0, (int) $e['max_socio'] - $ya );
				return new WP_Error( 'tk_maximo', $q ? 'Solo puedes comprar ' . $q . ' más de esta comida.' : 'Ya tienes el máximo de ' . (int) $e['max_socio'] . ' de esta comida.', array( 'status' => 400 ) );
			}
		}
		$clave    = preg_replace( '/[^a-z0-9-]/i', '', (string) $req->get_param( 'clave' ) );
		if ( $comida && strlen( $clave ) < 8 ) {
			return new WP_Error( 'tk_clave', 'Falta la clave de la compra.', array( 'status' => 400 ) );
		}
		if ( ! $comida && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE evento_id = %d AND user_id = %d", $e['id'], $uid ) ) ) {
			return array( 'ok' => true, 'ya' => true );
		}
		$mov_id = null;
		if ( in_array( $e['tipo'], array( 'pago', 'comida' ), true ) && (int) $e['precio'] > 0 ) {
			$mov = TK_Ledger::apply( array(
				'user_id'     => $uid,
				'tipo'        => 'cobro',
				'importe'     => -(int) $e['precio'] * $cantidad,
				'simulado'    => tk_es_prueba() ? 1 : 0,
				'referencia'  => ( 'comida' === $e['tipo'] ? 'Comida: ' : 'Evento: ' ) . $e['titulo'],
				'clave_unica' => $comida ? 'comida-' . $e['id'] . '-' . substr( $clave, 0, 60 ) : 'evento-' . $e['id'] . '-' . $uid,
				'operador_id' => $uid,
				'soporte'     => 'web',
				'detalle'     => array( array( 'nombre' => $e['titulo'], 'cantidad' => $cantidad, 'precio' => (int) $e['precio'] ) ),
			) );
			if ( is_wp_error( $mov ) ) {
				return $mov; // p. ej. saldo insuficiente
			}
			if ( ! empty( $mov['repetido'] ) ) { // reintento de una compra ya hecha: no se duplican tickets
				return array( 'ok' => true, 'ya' => true, 'saldo' => TK_Ledger::balance( $uid ) );
			}
			$mov_id = (int) $mov['id'];
		}
		// Un ticket con su QR por cada comida comprada (o uno por inscripción).
		$codigos = array();
		for ( $n = 0; $n < $cantidad; $n++ ) {
			$codigos[] = self::nuevo_codigo();
			$wpdb->insert( $t, array( 'evento_id' => $e['id'], 'user_id' => $uid, 'movimiento_id' => $mov_id, 'codigo' => end( $codigos ), 'creado' => current_time( 'mysql', true ) ) );
		}
		return array( 'ok' => true, 'tickets' => $codigos, 'saldo' => TK_Ledger::balance( $uid ) );
	}

	/** Código del ticket (entrada o recogida de comida): TKE + 24 hex, imposible de adivinar. */
	public static function nuevo_codigo() {
		return 'TKE' . strtoupper( bin2hex( random_bytes( 12 ) ) );
	}

	/** Entradas y comidas del socio que aún no han pasado. */
	public static function entradas() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			// Tickets de eventos (hasta que pasa el evento) y de productos de la carta (sin usar o usados hace menos de 2 días).
			'SELECT i.evento_id AS id, COALESCE(e.titulo, i.titulo) AS titulo, e.fecha, e.fecha_fin, e.hora, e.lugar, COALESCE(e.tipo, \'comida\') AS tipo, i.producto_id, i.codigo, i.validado, i.creado FROM ' . TK_DB::t( 'inscripciones' ) . ' i LEFT JOIN ' . TK_DB::t( 'eventos' ) . ' e ON e.id = i.evento_id WHERE i.user_id = %d AND ( ( e.id IS NOT NULL AND COALESCE(e.fecha_fin, e.fecha) >= %s ) OR ( e.id IS NULL AND ( i.validado IS NULL OR i.validado >= %s ) ) ) ORDER BY e.fecha IS NULL, e.fecha, e.hora, i.id',
			get_current_user_id(), current_time( 'Y-m-d' ), gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS )
		), ARRAY_A );
		foreach ( $rows as &$r ) {
			$r['validado'] = $r['validado'] ? get_date_from_gmt( $r['validado'], 'd/m H:i' ) : null;
			$r['comprado'] = get_date_from_gmt( $r['creado'], 'd/m H:i' );
			unset( $r['creado'] );
		}
		return array( 'entradas' => $rows );
	}

	/** Terminal: valida el QR de una entrada o de una comida. Cada ticket sirve una sola vez. */
	public static function validar( WP_REST_Request $req ) {
		global $wpdb;
		$codigo = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $req->get_param( 'codigo' ) ) );
		$t      = TK_DB::t( 'inscripciones' );
		$i      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE codigo = %s", $codigo ), ARRAY_A );
		if ( ! $i ) {
			return new WP_Error( 'tk_ticket', 'Este QR no corresponde a ninguna entrada.', array( 'status' => 404 ) );
		}
		$e    = $i['evento_id'] ? self::evento( $i['evento_id'] ) : null;
		$u    = get_userdata( $i['user_id'] );
		$base = array(
			'evento' => $e ? $e['titulo'] : (string) $i['titulo'],
			'tipo'   => $e ? $e['tipo'] : 'comida',
			'fecha'  => $e ? $e['fecha'] : '',
			'socio'  => $u ? $u->display_name : '',
			'perfil' => tk_perfil( (int) $i['user_id'] ),
		);
		$hoy = current_time( 'Y-m-d' );
		if ( $e && ( $hoy < $e['fecha'] || $hoy > ( $e['fecha_fin'] ?: $e['fecha'] ) ) ) {
			return $base + array( 'valido' => false, 'motivo' => 'Este ticket es para el ' . date_i18n( 'j \d\e F', strtotime( $e['fecha'] ) ) . '.' );
		}
		// Se marca de forma atómica: si dos camareros lo escanean a la vez, solo uno lo valida.
		$ok = $wpdb->query( $wpdb->prepare( "UPDATE $t SET validado = %s, validado_por = %d WHERE id = %d AND validado IS NULL", current_time( 'mysql', true ), get_current_user_id(), $i['id'] ) );
		if ( ! $ok ) {
			$v = $wpdb->get_var( $wpdb->prepare( "SELECT validado FROM $t WHERE id = %d", $i['id'] ) );
			return $base + array( 'valido' => false, 'motivo' => 'Ya se usó el ' . get_date_from_gmt( $v, 'd/m \a \l\a\s H:i' ) . '.' );
		}
		return $base + array( 'valido' => true );
	}

	/** Desapuntarse: solo en los gratuitos. Los de pago se anulan desde la administración (devolución). */
	public static function desapuntarse( WP_REST_Request $req ) {
		global $wpdb;
		$e = self::evento( $req['id'] );
		if ( ! $e || 'inscripcion' !== $e['tipo'] ) {
			return new WP_Error( 'tk_evento', 'Para anular un evento de pago, habla con la falla.', array( 'status' => 400 ) );
		}
		$wpdb->delete( TK_DB::t( 'inscripciones' ), array( 'evento_id' => $e['id'], 'user_id' => get_current_user_id() ) );
		return array( 'ok' => true );
	}

	/** CSV: titulo;fecha;fecha_fin;hora;lugar;tipo;precio;descripcion (fechas AAAA-MM-DD). */
	public static function importar() {
		global $wpdb;
		if ( ! current_user_can( 'tk_gestionar' ) ) {
			wp_die( 'No autorizado' );
		}
		check_admin_referer( 'tk_eventos_importar' );
		$n = 0;
		$f = $_FILES['csv']['tmp_name'] ?? '';
		if ( $f && is_uploaded_file( $f ) ) {
			$txt = file_get_contents( $f );
			$txt = preg_replace( '/^\xEF\xBB\xBF/', '', $txt );
			if ( ! mb_check_encoding( $txt, 'UTF-8' ) ) {
				$txt = mb_convert_encoding( $txt, 'UTF-8', 'Windows-1252' );
			}
			$lineas = preg_split( '/\r\n|\r|\n/', $txt );
			$sep    = substr_count( $lineas[0], ';' ) >= substr_count( $lineas[0], ',' ) ? ';' : ',';
			foreach ( array_slice( $lineas, 1 ) as $l ) {
				if ( '' === trim( $l ) ) {
					continue;
				}
				$c     = array_pad( str_getcsv( $l, $sep ), 8, '' );
				$fecha = self::fecha_ok( trim( $c[1] ) );
				if ( ! $fecha || '' === trim( $c[0] ) ) {
					continue;
				}
				$tipo = isset( self::TIPOS[ trim( $c[5] ) ] ) ? trim( $c[5] ) : 'informativo';
				$dup  = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . TK_DB::t( 'eventos' ) . ' WHERE titulo = %s AND fecha = %s', trim( $c[0] ), $fecha ) );
				if ( $dup ) {
					continue; // ya importado
				}
				$fin = self::fecha_ok( trim( $c[2] ) );
				$wpdb->insert( TK_DB::t( 'eventos' ), array(
					'titulo'      => sanitize_text_field( $c[0] ),
					'fecha'       => $fecha,
					'fecha_fin'   => $fin && $fin > $fecha ? $fin : null,
					'hora'        => sanitize_text_field( $c[3] ),
					'lugar'       => sanitize_text_field( $c[4] ),
					'tipo'        => $tipo,
					'precio'      => in_array( $tipo, array( 'pago', 'comida' ), true ) ? (int) round( (float) str_replace( ',', '.', $c[6] ) * 100 ) : 0,
					'descripcion' => sanitize_textarea_field( $c[7] ),
					'creado'      => current_time( 'mysql', true ),
				) );
				$n++;
			}
		}
		wp_safe_redirect( admin_url( 'admin.php?page=tk-calendario&tk_m=imp&n=' . $n ) );
		exit;
	}

	private static function fecha_ok( $f ) {
		$d = DateTime::createFromFormat( 'Y-m-d', (string) $f );
		return $d && $d->format( 'Y-m-d' ) === $f ? $f : '';
	}

	public static function guardar() {
		global $wpdb;
		if ( ! current_user_can( 'tk_gestionar' ) ) {
			wp_die( 'No autorizado' );
		}
		check_admin_referer( 'tk_evento' );
		$p     = wp_unslash( $_POST );
		$fecha = self::fecha_ok( $p['fecha'] ?? '' );
		$fin   = self::fecha_ok( $p['fecha_fin'] ?? '' );
		$tit   = sanitize_text_field( $p['titulo'] ?? '' );
		$mes   = substr( $fecha ?: current_time( 'Y-m-d' ), 0, 7 );
		if ( ! $fecha || '' === $tit ) {
			wp_safe_redirect( admin_url( 'admin.php?page=tk-calendario&mes=' . $mes . '&tk_m=falta' ) );
			exit;
		}
		$datos = array(
			'titulo'      => $tit,
			'fecha'       => $fecha,
			'fecha_fin'   => $fin && $fin > $fecha ? $fin : null,
			'hora'        => sanitize_text_field( $p['hora'] ?? '' ),
			'lugar'       => sanitize_text_field( $p['lugar'] ?? '' ),
			'descripcion' => sanitize_textarea_field( $p['descripcion'] ?? '' ),
			'tipo'        => isset( self::TIPOS[ $p['tipo'] ?? '' ] ) ? $p['tipo'] : 'informativo',
			'precio'      => 0,
			'max_socio'   => (int) ( $p['max_socio'] ?? 0 ) > 0 ? (int) $p['max_socio'] : null,
		);
		if ( in_array( $datos['tipo'], array( 'pago', 'comida' ), true ) ) {
			if ( ! preg_match( '/^\d+([.,]\d)?$/', trim( $p['precio'] ?? '' ) ) || (float) str_replace( ',', '.', $p['precio'] ) <= 0 ) {
				wp_safe_redirect( admin_url( 'admin.php?page=tk-calendario&mes=' . $mes . '&tk_m=precio' ) );
				exit;
			}
			$datos['precio'] = (int) round( (float) str_replace( ',', '.', $p['precio'] ) * 100 );
		}
		$id = (int) ( $p['id'] ?? 0 );
		if ( $id ) {
			$wpdb->update( TK_DB::t( 'eventos' ), $datos, array( 'id' => $id ) );
		} else {
			$datos['creado'] = current_time( 'mysql', true );
			$wpdb->insert( TK_DB::t( 'eventos' ), $datos );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=tk-calendario&mes=' . $mes . '&tk_m=ok' ) );
		exit;
	}

	public static function borrar() {
		global $wpdb;
		if ( ! current_user_can( 'tk_gestionar' ) ) {
			wp_die( 'No autorizado' );
		}
		check_admin_referer( 'tk_evento_borrar' );
		$wpdb->delete( TK_DB::t( 'eventos' ), array( 'id' => (int) ( $_POST['id'] ?? 0 ) ) );
		wp_safe_redirect( admin_url( 'admin.php?page=tk-calendario&mes=' . sanitize_text_field( wp_unslash( $_POST['mes'] ?? '' ) ) . '&tk_m=borrado' ) );
		exit;
	}

	public static function page() {
		global $wpdb;
		list( $y, $m ) = self::mes_param( $_GET['mes'] ?? '' );
		$ev_edit = null;
		if ( ! empty( $_GET['editar'] ) ) {
			$ev_edit = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . TK_DB::t( 'eventos' ) . ' WHERE id = %d', (int) $_GET['editar'] ), ARRAY_A );
		}
		$dia_nuevo = self::fecha_ok( $_GET['dia'] ?? '' );
		$base      = admin_url( 'admin.php?page=tk-calendario' );
		$prev      = gmdate( 'Y-m', strtotime( sprintf( '%04d-%02d-01 -1 month', $y, $m ) ) );
		$next      = gmdate( 'Y-m', strtotime( sprintf( '%04d-%02d-01 +1 month', $y, $m ) ) );
		$mes_txt   = sprintf( '%04d-%02d', $y, $m );

		echo '<div class="wrap"><h1>Calendario</h1>';
		$msgs = array( 'ok' => array( 'success', 'Evento guardado.' ), 'borrado' => array( 'success', 'Evento borrado.' ), 'falta' => array( 'error', 'El título y la fecha son obligatorios.' ), 'precio' => array( 'error', 'Un evento de pago necesita un precio en euros (máximo 1 decimal).' ), 'imp' => array( 'success', 'Eventos importados: ' . (int) ( $_GET['n'] ?? 0 ) . '. Los que ya existían (mismo título y fecha) no se duplican.' ) );
		$k    = sanitize_key( $_GET['tk_m'] ?? '' );
		if ( isset( $msgs[ $k ] ) ) {
			echo '<div class="notice notice-' . $msgs[ $k ][0] . '"><p>' . esc_html( $msgs[ $k ][1] ) . '</p></div>';
		}
		echo '<style>
.tkc-nav{display:flex;align-items:center;gap:1em;margin:1em 0}.tkc-nav h2{margin:0;min-width:10em;text-align:center}
.tkc{width:100%;border-collapse:collapse;table-layout:fixed;background:#fff}
.tkc th{background:#1F284B;color:#fff;padding:.5em}
.tkc td{border:1px solid #dfe2ea;vertical-align:top;height:110px;padding:.3em}
.tkc td.fuera{background:#f6f7f9}.tkc td.hoy{outline:2px solid #1F284B;outline-offset:-2px}
.tkc .n{display:flex;justify-content:space-between;font-weight:600}.tkc .n a{text-decoration:none;font-weight:400}
.tkc .ev{display:block;background:#1F284B;color:#fff;border-radius:4px;padding:2px 5px;margin-top:3px;font-size:12px;text-decoration:none;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.tkc .ev:hover{color:#fff;opacity:.85}.tkc .ev-pago{background:#771613}.tkc .ev-inscripcion{background:#D78A1E}.tkc .ev-comida{background:#2e7d32}.tkc-form{background:#fff;border:1px solid #dfe2ea;padding:1em 1.5em;margin:1em 0;max-width:720px}
</style>';

		// Formulario (nuevo o edición).
		$e = $ev_edit ?: array( 'id' => 0, 'titulo' => '', 'fecha' => $dia_nuevo ?: '', 'fecha_fin' => '', 'hora' => '', 'lugar' => '', 'descripcion' => '', 'tipo' => 'informativo', 'precio' => 0 );
		echo '<div class="tkc-form" id="tkc-form"><h2>' . ( $e['id'] ? 'Editar evento' : 'Añadir evento' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tk_evento"><input type="hidden" name="id" value="' . (int) $e['id'] . '">';
		wp_nonce_field( 'tk_evento' );
		echo '<table class="form-table">';
		echo '<tr><th>Título</th><td><input name="titulo" class="regular-text" required value="' . esc_attr( $e['titulo'] ) . '"></td></tr>';
		echo '<tr><th>Fecha</th><td><input type="date" name="fecha" required value="' . esc_attr( $e['fecha'] ) . '"> hasta <input type="date" name="fecha_fin" value="' . esc_attr( (string) $e['fecha_fin'] ) . '"> <span class="description">«Hasta» solo si dura varios días.</span></td></tr>';
		echo '<tr><th>Hora</th><td><input name="hora" size="12" placeholder="14:00" value="' . esc_attr( (string) $e['hora'] ) . '"></td></tr>';
		echo '<tr><th>Lugar</th><td><input name="lugar" class="regular-text" value="' . esc_attr( (string) $e['lugar'] ) . '"></td></tr>';
		echo '<tr><th>Tipo</th><td>';
		foreach ( self::TIPOS as $k => $txt ) {
			echo '<label style="display:block;margin:.2em 0"><input type="radio" name="tipo" value="' . esc_attr( $k ) . '"' . checked( $e['tipo'], $k, false ) . ' onchange="document.getElementById(\'tkc-precio\').hidden=this.value!==\'pago\'&&this.value!==\'comida\'"> ' . esc_html( $txt ) . '</label>';
		}
		echo '</td></tr>';
		echo '<tr id="tkc-precio"' . ( in_array( $e['tipo'], array( 'pago', 'comida' ), true ) ? '' : ' hidden' ) . '><th>Precio (€)</th><td><input name="precio" size="8" pattern="\\d+([.,]\\d)?" value="' . esc_attr( $e['precio'] ? tk_fmt( $e['precio'] ) : '' ) . '"></td></tr>';
		echo '<tr><th>Máximo por socio</th><td><input name="max_socio" type="number" min="1" max="99" size="4" value="' . esc_attr( $e['max_socio'] ?? ( 'comida' === $e['tipo'] || ! $e['id'] ? 10 : '' ) ) . '"> <span class="description">Solo en comidas: cuántas puede comprar cada socio. Vacío, sin límite.</span></td></tr>';
		echo '<tr><th>Descripción</th><td><textarea name="descripcion" rows="3" class="large-text">' . esc_textarea( (string) $e['descripcion'] ) . '</textarea></td></tr>';
		echo '</table>';
		submit_button( 'Guardar', 'primary', 'submit', false );
		if ( $e['id'] ) {
			echo ' <a class="button" href="' . esc_url( add_query_arg( 'mes', $mes_txt, $base ) ) . '">Cancelar</a>';
		}
		echo '</form>';
		if ( $e['id'] ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:.8em" onsubmit="return confirm(\'¿Borrar este evento?\')"><input type="hidden" name="action" value="tk_evento_borrar"><input type="hidden" name="id" value="' . (int) $e['id'] . '"><input type="hidden" name="mes" value="' . esc_attr( $mes_txt ) . '">';
			wp_nonce_field( 'tk_evento_borrar' );
			submit_button( 'Borrar evento', 'delete small', 'submit', false );
			echo '</form>';
			if ( 'informativo' !== $e['tipo'] ) {
				$ins = $wpdb->get_results( $wpdb->prepare( 'SELECT i.creado, i.movimiento_id, i.validado, u.display_name, u.user_email FROM ' . TK_DB::t( 'inscripciones' ) . " i LEFT JOIN {$wpdb->users} u ON u.ID = i.user_id WHERE i.evento_id = %d ORDER BY u.display_name", $e['id'] ), ARRAY_A );
				echo '<h3>Apuntados: ' . count( $ins ) . ( in_array( $e['tipo'], array( 'pago', 'comida' ), true ) ? ' · ' . esc_html( tk_fmt( count( $ins ) * (int) $e['precio'] ) ) . ' €' : '' ) . '</h3>';
				if ( $ins ) {
					echo '<table class="widefat striped"><thead><tr><th>Socio</th><th>Email</th><th>Fecha (UTC)</th>' . ( in_array( $e['tipo'], array( 'pago', 'comida' ), true ) ? '<th>Movimiento</th>' : '' ) . '<th>' . ( 'comida' === $e['tipo'] ? 'Recogida' : 'Entrada' ) . '</th></tr></thead><tbody>';
					foreach ( $ins as $r ) {
						echo '<tr><td>' . esc_html( $r['display_name'] ) . '</td><td>' . esc_html( $r['user_email'] ) . '</td><td>' . esc_html( $r['creado'] ) . '</td>' . ( in_array( $e['tipo'], array( 'pago', 'comida' ), true ) ? '<td>#' . (int) $r['movimiento_id'] . '</td>' : '' ) . '<td>' . ( $r['validado'] ? '✓ ' . esc_html( get_date_from_gmt( $r['validado'], 'd/m H:i' ) ) : '—' ) . '</td></tr>';
					}
					echo '</tbody></table><p class="description">Para anular la inscripción de pago de un socio, haz la devolución de su movimiento en Monedero → Movimientos.</p>';
				}
			}
		}
		echo '</div>';

		// Mes.
		echo '<div class="tkc-nav"><a class="button" href="' . esc_url( add_query_arg( 'mes', $prev, $base ) ) . '">‹ Anterior</a><h2>' . esc_html( self::MESES[ $m ] . ' ' . $y ) . '</h2><a class="button" href="' . esc_url( add_query_arg( 'mes', $next, $base ) ) . '">Siguiente ›</a> <a class="button-link" href="' . esc_url( $base ) . '">Hoy</a></div>';
		$por_dia = array();
		foreach ( self::del_mes( $y, $m ) as $ev ) {
			$d   = strtotime( $ev['fecha'] );
			$hf  = strtotime( $ev['fecha_fin'] ?: $ev['fecha'] );
			for ( ; $d <= $hf; $d += DAY_IN_SECONDS ) {
				$por_dia[ gmdate( 'Y-m-d', $d ) ][] = $ev;
			}
		}
		$primero = strtotime( sprintf( '%04d-%02d-01', $y, $m ) );
		$inicio  = $primero - ( ( (int) gmdate( 'N', $primero ) - 1 ) * DAY_IN_SECONDS ); // lunes
		$hoy     = current_time( 'Y-m-d' );
		echo '<table class="tkc"><thead><tr>';
		foreach ( array( 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom' ) as $dn ) {
			echo '<th>' . $dn . '</th>';
		}
		echo '</tr></thead><tbody>';
		for ( $sem = 0, $d = $inicio; $sem < 6; $sem++ ) {
			if ( $sem > 0 && (int) gmdate( 'n', $d ) !== $m ) {
				break;
			}
			echo '<tr>';
			for ( $i = 0; $i < 7; $i++, $d += DAY_IN_SECONDS ) {
				$f   = gmdate( 'Y-m-d', $d );
				$cls = ( (int) gmdate( 'n', $d ) !== $m ? 'fuera' : '' ) . ( $f === $hoy ? ' hoy' : '' );
				echo '<td class="' . $cls . '"><div class="n"><span>' . (int) gmdate( 'j', $d ) . '</span><a href="' . esc_url( add_query_arg( array( 'mes' => $mes_txt, 'dia' => $f ), $base ) . '#tkc-form' ) . '" title="Añadir evento este día">+</a></div>';
				foreach ( $por_dia[ $f ] ?? array() as $ev ) {
					echo '<a class="ev ev-' . esc_attr( $ev['tipo'] ) . '" href="' . esc_url( add_query_arg( array( 'mes' => $mes_txt, 'editar' => $ev['id'] ), $base ) . '#tkc-form' ) . '" title="' . esc_attr( $ev['titulo'] ) . '">' . esc_html( ( $ev['hora'] ? $ev['hora'] . ' ' : '' ) . $ev['titulo'] ) . '</a>';
				}
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table><p class="description"><span style="display:inline-block;width:10px;height:10px;background:#771613;border-radius:2px"></span> De pago · <span style="display:inline-block;width:10px;height:10px;background:#D78A1E;border-radius:2px"></span> Hay que apuntarse · <span style="display:inline-block;width:10px;height:10px;background:#1F284B;border-radius:2px"></span> Informativo.</p>';
		echo '<hr><h2>Importar eventos</h2><form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tk_eventos_importar">';
		wp_nonce_field( 'tk_eventos_importar' );
		echo '<p>CSV con columnas <code>titulo;fecha;fecha_fin;hora;lugar;tipo;precio;descripcion</code>. Fechas AAAA-MM-DD. Tipo: <code>pago</code>, <code>comida</code>, <code>inscripcion</code> o <code>informativo</code>.</p><input type="file" name="csv" accept=".csv,text/csv" required> ';
		submit_button( 'Importar', 'secondary', 'submit', false );
		echo '</form><p class="description">Pulsa «+» en un día para añadir un evento, o en un evento para editarlo o borrarlo.</p></div>';
	}
}
