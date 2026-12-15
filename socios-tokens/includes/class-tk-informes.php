<?php
defined( 'ABSPATH' ) || exit;

/** Paneles «Socios» (listado con perfil y saldo) y «Productos → Lo más vendido». */
class TK_Informes {

	public static function init() {
		add_action( 'admin_post_tk_socios_perfil', array( __CLASS__, 'cambiar_perfil' ) );
	}

	/* ---------- Socios ---------- */

	public static function page_socios() {
		global $wpdb;
		$filtro = isset( $_GET['perfil'] ) ? sanitize_key( $_GET['perfil'] ) : '';
		$buscar = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$roles  = array( 'adulto' => array( 'tk_socio', 'tk_sin_asignar' ), 'infantil' => array( 'tk_socio_infantil' ) );

		$args = array(
			'role__in' => $roles[ $filtro ] ?? tk_roles_socio(),
			'orderby'  => 'display_name',
			'order'    => 'ASC',
			'number'   => -1,
		);
		if ( '' !== $buscar ) {
			$args['search']         = '*' . $buscar . '*';
			$args['search_columns'] = array( 'display_name', 'user_email', 'user_login' );
		}
		$users = get_users( $args );

		$saldos = array();
		foreach ( $wpdb->get_results( 'SELECT user_id, saldo FROM ' . TK_DB::t( 'saldos' ), ARRAY_A ) as $r ) {
			$saldos[ (int) $r['user_id'] ] = (int) $r['saldo'];
		}
		$pulseras = array();
		foreach ( $wpdb->get_results( 'SELECT user_id, uid FROM ' . TK_DB::t( 'tarjetas' ) . " WHERE estado = 'activa'", ARRAY_A ) as $r ) {
			$pulseras[ (int) $r['user_id'] ][] = $r['uid'];
		}

		// Recuentos para las pestañas.
		$n = array( '' => 0, 'adulto' => 0, 'infantil' => 0 );
		foreach ( get_users( array( 'role__in' => tk_roles_socio(), 'fields' => 'ID', 'number' => -1 ) ) as $id ) {
			$n['']++;
			$n[ tk_perfil( $id ) ]++;
		}

		$total = 0;
		foreach ( $users as $u ) {
			$total += $saldos[ $u->ID ] ?? 0;
		}

		$base = admin_url( 'admin.php?page=tk-socios' );
		echo '<div class="wrap"><h1 class="wp-heading-inline">Socios</h1> <a class="page-title-action" href="' . esc_url( admin_url( 'admin.php?page=tk-importar' ) ) . '">Importar socios</a><hr class="wp-header-end">';
		if ( ! empty( $_GET['tk_msg'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( wp_unslash( $_GET['tk_msg'] ) ) . '</p></div>';
		}

		echo '<ul class="subsubsub">';
		$tabs = array( '' => 'Todos', 'adulto' => 'Adultos', 'infantil' => 'Infantiles' );
		$i    = 0;
		foreach ( $tabs as $k => $t ) {
			echo '<li><a href="' . esc_url( $k ? add_query_arg( 'perfil', $k, $base ) : $base ) . '"' . ( $k === $filtro ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $t ) . ' <span class="count">(' . (int) $n[ $k ] . ')</span></a>' . ( ++$i < count( $tabs ) ? ' |' : '' ) . '</li>';
		}
		echo '</ul>';

		echo '<form method="get" class="search-box" style="margin:.5em 0"><input type="hidden" name="page" value="tk-socios">';
		if ( $filtro ) {
			echo '<input type="hidden" name="perfil" value="' . esc_attr( $filtro ) . '">';
		}
		echo '<input type="search" name="s" value="' . esc_attr( $buscar ) . '" placeholder="Nombre o email"> <button class="button">Buscar</button></form>';
		echo '<br class="clear">';

		echo '<p><strong>' . count( $users ) . '</strong> socios · saldo total: <strong>' . esc_html( tk_fmt( $total ) ) . ' €</strong></p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="tk_socios_perfil">';
		wp_nonce_field( 'tk_socios_perfil' );
		echo '<div class="tablenav top"><div class="alignleft actions"><select name="perfil_nuevo"><option value="">Cambiar perfil a…</option><option value="adulto">Socio adulto</option><option value="infantil">Socio infantil</option></select> <button class="button">Aplicar a los marcados</button></div></div>';
		echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" id="tk-todos" aria-label="Marcar todos"></td><th>Socio</th><th>Email</th><th>Teléfono</th><th>Perfil</th><th>Pulsera</th><th style="text-align:right">Saldo (€)</th></tr></thead><tbody>';
		if ( ! $users ) {
			echo '<tr><td colspan="7">No hay socios con este filtro.</td></tr>';
		}
		foreach ( $users as $u ) {
			$perfil = tk_perfil( $u->ID );
			$saldo  = $saldos[ $u->ID ] ?? 0;
			$sin    = in_array( 'tk_sin_asignar', (array) $u->roles, true );
			echo '<tr><th class="check-column"><input type="checkbox" name="ids[]" value="' . (int) $u->ID . '"></th>';
			echo '<td><a href="' . esc_url( get_edit_user_link( $u->ID ) ) . '"><strong>' . esc_html( $u->display_name ) . '</strong></a></td>';
			echo '<td>' . esc_html( $u->user_email ) . '</td>';
			echo '<td>' . esc_html( get_user_meta( $u->ID, 'tk_telefono', true ) ) . '</td>';
			echo '<td>' . ( 'infantil' === $perfil ? 'Infantil' : 'Adulto' ) . ( $sin ? ' <span class="description">(sin asignar)</span>' : '' ) . '</td>';
			echo '<td><code>' . esc_html( implode( ', ', $pulseras[ $u->ID ] ?? array() ) ) . '</code></td>';
			echo '<td style="text-align:right' . ( $saldo <= 0 ? ';color:#b32d2e' : '' ) . '"><strong>' . esc_html( tk_fmt( $saldo ) ) . '</strong></td></tr>';
		}
		echo '</tbody></table></form>';
		echo '<script>document.getElementById("tk-todos").onchange=function(){var c=this.checked;document.querySelectorAll("input[name=\'ids[]\']").forEach(function(i){i.checked=c;});};</script>';
		echo '</div>';
	}

	public static function cambiar_perfil() {
		if ( ! current_user_can( 'tk_gestionar' ) ) {
			wp_die( 'No autorizado' );
		}
		check_admin_referer( 'tk_socios_perfil' );
		$nuevo = isset( $_POST['perfil_nuevo'] ) ? sanitize_key( $_POST['perfil_nuevo'] ) : '';
		$ids   = array_map( 'intval', (array) ( $_POST['ids'] ?? array() ) );
		$n     = 0;
		if ( in_array( $nuevo, array( 'adulto', 'infantil' ), true ) ) {
			foreach ( $ids as $id ) {
				$u = get_userdata( $id );
				if ( ! $u || ! array_intersect( tk_roles_socio(), (array) $u->roles ) ) {
					continue; // nunca toca administradores ni camareros
				}
				$u->remove_role( 'tk_socio' );
				$u->remove_role( 'tk_socio_infantil' );
				$u->remove_role( 'tk_sin_asignar' );
				$u->add_role( 'infantil' === $nuevo ? 'tk_socio_infantil' : 'tk_socio' );
				$n++;
			}
		}
		$msg = $n ? $n . ' socios pasan a ' . ( 'infantil' === $nuevo ? 'socio infantil' : 'socio adulto' ) . '.' : 'Elige un perfil y marca al menos un socio.';
		wp_safe_redirect( add_query_arg( array( 'page' => 'tk-socios', 'tk_msg' => rawurlencode( $msg ) ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ---------- Lo más vendido ---------- */

	public static function page_vendidos() {
		global $wpdb;
		$periodos = array( '1' => 'Hoy', '7' => 'Últimos 7 días', '30' => 'Últimos 30 días', '365' => 'Último año', 'todo' => 'Todo' );
		$per      = isset( $_GET['periodo'] ) && ( isset( $periodos[ $_GET['periodo'] ] ) || 'fechas' === $_GET['periodo'] ) ? (string) $_GET['periodo'] : '30';
		$where    = "tipo = 'cobro'";
		$orden    = isset( $_GET['orden'] ) && 'importe' === $_GET['orden'] ? 'importe' : 'uds';
		$f_desde  = isset( $_GET['desde'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $_GET['desde'] ) ? $_GET['desde'] : '';
		$f_hasta  = isset( $_GET['hasta'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $_GET['hasta'] ) ? $_GET['hasta'] : '';
		if ( 'fechas' === $per ) {
			// Fechas personalizadas, en hora local, ambos días incluidos.
			if ( $f_desde ) {
				$where .= $wpdb->prepare( ' AND creado >= %s', get_gmt_from_date( $f_desde . ' 00:00:00' ) );
			}
			if ( $f_hasta ) {
				$where .= $wpdb->prepare( ' AND creado <= %s', get_gmt_from_date( $f_hasta . ' 23:59:59' ) );
			}
		} elseif ( 'todo' !== $per ) {
			$desde  = '1' === $per ? get_gmt_from_date( current_time( 'Y-m-d' ) . ' 00:00:00' ) : gmdate( 'Y-m-d H:i:s', time() - (int) $per * DAY_IN_SECONDS );
			$where .= $wpdb->prepare( ' AND creado >= %s', $desde );
		}
		$t    = TK_DB::t( 'movimientos' );
		$rows = $wpdb->get_results( "SELECT id, user_id, detalle FROM $t WHERE $where", ARRAY_A );
		// Los cobros devueltos no cuentan.
		$devueltos = array_flip( array_map( function ( $c ) { return (int) substr( $c, 11 ); }, (array) $wpdb->get_col( "SELECT clave_unica FROM $t WHERE tipo = 'devolucion' AND clave_unica LIKE 'devolucion-%'" ) ) );

		$prod  = array();
		$total = 0;
		$uds   = 0;
		$ops   = 0;
		foreach ( $rows as $r ) {
			if ( isset( $devueltos[ (int) $r['id'] ] ) ) {
				continue;
			}
			$ops++;
			$perfil = tk_perfil( (int) $r['user_id'] );
			foreach ( (array) json_decode( (string) $r['detalle'], true ) as $l ) {
				if ( empty( $l['nombre'] ) ) {
					continue;
				}
				$k = isset( $l['id'] ) ? 'id' . (int) $l['id'] : $l['nombre'];
				if ( ! isset( $prod[ $k ] ) ) {
					$prod[ $k ] = array( 'nombre' => $l['nombre'], 'uds' => 0, 'importe' => 0, 'adulto' => 0, 'infantil' => 0 );
				}
				$q = (int) $l['cantidad'];
				$prod[ $k ]['uds']     += $q;
				$prod[ $k ]['importe'] += $q * (int) $l['precio'];
				$prod[ $k ][ $perfil ] += $q;
				$total += $q * (int) $l['precio'];
				$uds   += $q;
			}
		}
		uasort( $prod, function ( $a, $b ) use ( $orden ) { return $b[ $orden ] <=> $a[ $orden ]; } );
		$max = $prod ? max( array_column( $prod, $orden ) ) : 0;

		$base = admin_url( 'admin.php?page=tk-vendidos' );
		echo '<div class="wrap"><h1>Lo más vendido</h1><ul class="subsubsub">';
		$i = 0;
		foreach ( $periodos as $k => $txt ) {
			echo '<li><a href="' . esc_url( add_query_arg( array( 'periodo' => $k, 'orden' => $orden ), $base ) ) . '"' . ( (string) $k === $per ? ' class="current"' : '' ) . '>' . esc_html( $txt ) . '</a>' . ( ++$i < count( $periodos ) ? ' |' : '' ) . '</li>';
		}
		echo '</ul><br class="clear">';
		echo '<form method="get" class="tk-fechas"><input type="hidden" name="page" value="tk-vendidos"><input type="hidden" name="periodo" value="fechas"><input type="hidden" name="orden" value="' . esc_attr( $orden ) . '">';
		echo '<label>Desde <input type="date" name="desde" value="' . esc_attr( $f_desde ) . '"></label> <label>Hasta <input type="date" name="hasta" value="' . esc_attr( $f_hasta ) . '"></label> <button class="button' . ( 'fechas' === $per ? ' button-primary' : '' ) . '">Ver estas fechas</button></form>';

		echo '<div class="tk-kpis"><div><span>Ventas</span><strong>' . esc_html( tk_fmt( $total ) ) . ' €</strong></div><div><span>Unidades</span><strong>' . (int) $uds . '</strong></div><div><span>Cobros</span><strong>' . (int) $ops . '</strong></div></div>';

		$link = function ( $o, $txt ) use ( $base, $per, $orden, $f_desde, $f_hasta ) {
			return '<a href="' . esc_url( add_query_arg( array( 'periodo' => $per, 'orden' => $o, 'desde' => $f_desde, 'hasta' => $f_hasta ), $base ) ) . '">' . $txt . ( $o === $orden ? ' ▼' : '' ) . '</a>';
		};
		echo '<table class="widefat striped tk-vend"><thead><tr><th style="width:3em">#</th><th>Producto</th><th>' . $link( 'uds', 'Unidades' ) . '</th><th>Adultos</th><th>Infantil</th><th>' . $link( 'importe', 'Importe (€)' ) . '</th><th style="width:30%"></th></tr></thead><tbody>';
		if ( ! $prod ) {
			echo '<tr><td colspan="7">Todavía no hay ventas en este periodo.</td></tr>';
		}
		$pos = 0;
		foreach ( $prod as $p ) {
			$w = $max ? round( $p[ $orden ] / $max * 100 ) : 0;
			echo '<tr><td>' . ( ++$pos ) . '</td><td><strong>' . esc_html( $p['nombre'] ) . '</strong></td><td>' . (int) $p['uds'] . '</td><td>' . (int) $p['adulto'] . '</td><td>' . (int) $p['infantil'] . '</td><td>' . esc_html( tk_fmt( $p['importe'] ) ) . '</td>';
			echo '<td><div class="tk-bar"><i style="width:' . (int) $w . '%"></i></div></td></tr>';
		}
		echo '</tbody></table><p class="description">No cuenta los cobros devueltos. Incluye los cobros de prueba mientras la web esté en modo de pruebas.</p>';
		echo '<style>.tk-fechas{margin:.8em 0}.tk-fechas label{margin-right:.6em}.tk-kpis{display:flex;flex-wrap:wrap;gap:1em;margin:1em 0}.tk-kpis div{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:.8em 1.2em;min-width:9em}.tk-kpis span{display:block;color:#646970}.tk-kpis strong{font-size:1.6em;color:#1F284B}.tk-bar{background:#f0f0f1;border-radius:4px;height:14px}.tk-bar i{display:block;height:100%;background:#1F284B;border-radius:4px}</style>';
		echo '</div>';
	}
}
