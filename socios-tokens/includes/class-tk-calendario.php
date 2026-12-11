<?php
defined( 'ABSPATH' ) || exit;

/**
 * Calendario de eventos: se gestiona en Tokens → Calendario y los socios lo ven
 * en la pestaña «Calendario» de su área.
 */
class TK_Calendario {

	const MESES = array( 1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre' );

	public static function init() {
		add_action( 'admin_menu', function () {
			add_submenu_page( 'tk', 'Calendario', 'Calendario', 'tk_gestionar', 'tk-calendario', array( __CLASS__, 'page' ) );
		}, 15 );
		add_action( 'admin_post_tk_evento', array( __CLASS__, 'guardar' ) );
		add_action( 'admin_post_tk_evento_borrar', array( __CLASS__, 'borrar' ) );
		add_action( 'rest_api_init', function () {
			register_rest_route( TK_Rest::NS, '/socio/eventos', array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest' ),
				'permission_callback' => 'is_user_logged_in',
			) );
		} );
	}

	/** Eventos que tocan el mes (también los de varios días que empiezan antes). */
	public static function del_mes( $y, $m ) {
		global $wpdb;
		$ini = sprintf( '%04d-%02d-01', $y, $m );
		$fin = gmdate( 'Y-m-t', strtotime( $ini ) );
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT id, titulo, fecha, fecha_fin, hora, lugar, descripcion FROM ' . TK_DB::t( 'eventos' ) . ' WHERE fecha <= %s AND COALESCE(fecha_fin, fecha) >= %s ORDER BY fecha, hora, id',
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
		list( $y, $m ) = self::mes_param( $req->get_param( 'mes' ) );
		return array( 'mes' => sprintf( '%04d-%02d', $y, $m ), 'eventos' => self::del_mes( $y, $m ) );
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
		);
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
		$msgs = array( 'ok' => array( 'success', 'Evento guardado.' ), 'borrado' => array( 'success', 'Evento borrado.' ), 'falta' => array( 'error', 'El título y la fecha son obligatorios.' ) );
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
.tkc .ev:hover{color:#fff;opacity:.85}.tkc-form{background:#fff;border:1px solid #dfe2ea;padding:1em 1.5em;margin:1em 0;max-width:720px}
</style>';

		// Formulario (nuevo o edición).
		$e = $ev_edit ?: array( 'id' => 0, 'titulo' => '', 'fecha' => $dia_nuevo ?: '', 'fecha_fin' => '', 'hora' => '', 'lugar' => '', 'descripcion' => '' );
		echo '<div class="tkc-form" id="tkc-form"><h2>' . ( $e['id'] ? 'Editar evento' : 'Añadir evento' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tk_evento"><input type="hidden" name="id" value="' . (int) $e['id'] . '">';
		wp_nonce_field( 'tk_evento' );
		echo '<table class="form-table">';
		echo '<tr><th>Título</th><td><input name="titulo" class="regular-text" required value="' . esc_attr( $e['titulo'] ) . '"></td></tr>';
		echo '<tr><th>Fecha</th><td><input type="date" name="fecha" required value="' . esc_attr( $e['fecha'] ) . '"> hasta <input type="date" name="fecha_fin" value="' . esc_attr( (string) $e['fecha_fin'] ) . '"> <span class="description">«Hasta» solo si dura varios días.</span></td></tr>';
		echo '<tr><th>Hora</th><td><input name="hora" size="12" placeholder="14:00" value="' . esc_attr( (string) $e['hora'] ) . '"></td></tr>';
		echo '<tr><th>Lugar</th><td><input name="lugar" class="regular-text" value="' . esc_attr( (string) $e['lugar'] ) . '"></td></tr>';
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
					echo '<a class="ev" href="' . esc_url( add_query_arg( array( 'mes' => $mes_txt, 'editar' => $ev['id'] ), $base ) . '#tkc-form' ) . '" title="' . esc_attr( $ev['titulo'] ) . '">' . esc_html( ( $ev['hora'] ? $ev['hora'] . ' ' : '' ) . $ev['titulo'] ) . '</a>';
				}
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table><p class="description">Pulsa «+» en un día para añadir un evento, o en un evento para editarlo o borrarlo.</p></div>';
	}
}
