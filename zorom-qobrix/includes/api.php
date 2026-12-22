<?php
/**
 * Cliente de la API de Qobrix y sincronización de proyectos → entradas «Promoción».
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function zq_api_get( $path, $params = array() ) {
	$o = zq_options();
	if ( empty( $o['api_url'] ) || empty( $o['api_user'] ) || empty( $o['api_key'] ) ) {
		return new WP_Error( 'zq_config', 'Faltan la URL, el usuario o la clave de la API en Qobrix → Ajustes.' );
	}

	$url = add_query_arg( array_map( 'rawurlencode', $params ), rtrim( $o['api_url'], '/' ) . '/api/v2/' . ltrim( $path, '/' ) );
	$res = wp_remote_get( $url, array( 'headers' => zq_auth_headers() + array( 'Accept' => 'application/json' ), 'timeout' => 30 ) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}

	$code = wp_remote_retrieve_response_code( $res );
	$body = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( 200 !== $code ) {
		$msg = isset( $body['errors'] ) ? implode( ' ', (array) $body['errors'] ) : wp_remote_retrieve_response_message( $res );
		return new WP_Error( 'zq_http', sprintf( 'Qobrix respondió %d: %s', $code, $msg ) );
	}

	return is_array( $body ) ? $body : new WP_Error( 'zq_json', 'Respuesta de Qobrix no válida.' );
}

function zq_auth_headers() {
	$o       = zq_options();
	$headers = array(
		'X-Api-User' => $o['api_user'],
		'X-Api-Key'  => $o['api_key'],
	);
	if ( ! empty( $o['locale'] ) ) {
		$headers['X-Locale']        = $o['locale'];
		$headers['Accept-Language'] = $o['locale'];
	}
	return $headers;
}

/** Todos los registros de un recurso, recorriendo la paginación. */
function zq_fetch_all( $resource, $params = array() ) {
	$all  = array();
	$page = 1;
	do {
		$res = zq_api_get( $resource, array_merge( $params, array( 'limit' => 100, 'page' => $page ) ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$all  = array_merge( $all, isset( $res['data'] ) ? (array) $res['data'] : array() );
		$more = ! empty( $res['pagination']['has_next_page'] );
		$page++;
	} while ( $more && $page <= 50 );

	return $all;
}

function zq_fetch_all_projects() {
	return zq_fetch_all( 'projects' );
}

/** Entrada «Promoción» vinculada a un ID de Qobrix (cualquier estado). */
function zq_find_post_by_qobrix_id( $qobrix_id ) {
	$ids = get_posts( array(
		'post_type'        => ZQ_CPT,
		'post_status'      => 'any',
		'meta_key'         => '_qobrix_id',
		'meta_value'       => $qobrix_id,
		'fields'           => 'ids',
		'posts_per_page'   => 1,
		'suppress_filters' => true,
	) );
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Sincroniza todos los proyectos. Solo reescribe una promoción si ha cambiado en Qobrix
 * (campo «modified»), salvo que $force sea true.
 *
 * Qobrix es la fuente de: título, descripción, extracto, imagen destacada y campos qobrix_*.
 * WordPress conserva: slug (URL), orden, estado manual y el diseño de Elementor.
 */
function zq_sync( $force = false, $completa = false ) {
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	$o   = zq_options();
	$raw = zq_fetch_all_projects();

	if ( is_wp_error( $raw ) ) {
		update_option( ZQ_STATUS, array( 'time' => time(), 'error' => $raw->get_error_message() ), false );
		return $raw;
	}

	$seen         = array();
	$updated      = 0;
	$fields  = array();

	foreach ( $raw as $row ) {
		if ( empty( $row['id'] ) ) {
			continue;
		}
		$qid      = (string) $row['id'];
		$name     = isset( $row['name'] ) ? (string) $row['name'] : $qid;
		$modified = isset( $row['modified'] ) ? (string) $row['modified'] : '';
		$post_id  = zq_find_post_by_qobrix_id( $qid );

		foreach ( $row as $k => $v ) {
			$txt = ( is_scalar( $v ) || null === $v ) ? wp_strip_all_tags( (string) $v ) : wp_json_encode( $v, JSON_UNESCAPED_UNICODE );
			$fields[ $k ] = isset( $fields[ $k ] ) && '' !== $fields[ $k ] && '[]' !== $fields[ $k ] ? $fields[ $k ] : mb_substr( $txt, 0, 160 );
		}

		if ( $post_id && get_post_meta( $post_id, '_zq_hidden', true ) ) {
			wp_update_post( array( 'ID' => $post_id, 'post_status' => 'publish' ) );
			delete_post_meta( $post_id, '_zq_hidden' );
		}

		$changed = $force || ! $post_id || get_post_meta( $post_id, '_qobrix_modified', true ) !== $modified;
		if ( ! $changed ) {
			$seen[] = $post_id;
			continue;
		}

		$postarr = array(
			'post_type'    => ZQ_CPT,
			'post_title'   => $name,
			'post_content' => wp_kses_post( (string) zq_pick( $row, $o['field_desc'] ) ),
			'post_excerpt' => wp_kses_post( isset( $row['short_description'] ) ? (string) $row['short_description'] : '' ),
		);
		if ( $post_id ) {
			$postarr['ID'] = $post_id;
			$post_id       = wp_update_post( $postarr, true );
		} else {
			$postarr['post_status'] = 'publish';
			$postarr['post_name']   = sanitize_title( $name );
			$post_id                = wp_insert_post( $postarr, true );
		}
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			continue;
		}

		foreach ( $row as $k => $v ) {
			$key = ZQ_META_PREFIX . sanitize_key( $k );
			if ( is_scalar( $v ) || null === $v ) {
				update_post_meta( $post_id, $key, is_bool( $v ) ? (int) $v : (string) $v );
			} else {
				// Listas y objetos (traducciones, ubicaciones…) se guardan como JSON.
				update_post_meta( $post_id, $key, wp_slash( wp_json_encode( $v ) ) );
			}
		}
		update_post_meta( $post_id, '_qobrix_id', $qid );
		update_post_meta( $post_id, '_qobrix_modified', $modified );

		// Las fotos se descargan después, por tandas (ver zq_sync_media).
		update_post_meta( $post_id, '_zq_media_pending', $force ? 'force' : 1 );

		$seen[] = $post_id;
		$updated++;
	}

	// Los proyectos que ya no están en Qobrix pasan a borrador (no se borran).
	$orphans = get_posts( array(
		'post_type'      => ZQ_CPT,
		'post_status'    => 'publish',
		'meta_key'       => '_qobrix_id',
		'fields'         => 'ids',
		'posts_per_page' => -1,
		'post__not_in'   => $seen ? $seen : array( 0 ),
	) );
	foreach ( $orphans as $id ) {
		wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
		update_post_meta( $id, '_zq_hidden', 1 );
	}

	$units = zq_sync_units( $seen );
	zq_programar_revision_medios( $force || $completa );
	$media = zq_sync_media( 20 );

	ksort( $fields );
	update_option( ZQ_STATUS, array(
		'time'    => time(),
		'error'   => '',
		'total'   => count( $raw ),
		'updated' => $updated,
		'hidden'  => count( $orphans ),
		'fields'  => $fields,
		'units'   => $units,
		'gallery' => $media['note'],
		'pending' => $media['pending'],
	), false );

	do_action( 'zq_tras_sincronizar' ); // p. ej. traducir las descripciones nuevas.
	return true;
}

/**
 * Marca promociones e inmuebles para volver a comprobar sus fotos y planos en Qobrix, aunque el
 * registro no haya cambiado (cambiar un plano no siempre actualiza la fecha de modificación).
 * Sincronización automática: una tanda por vez, empezando por los comprobados hace más tiempo.
 * Botón «Sincronizar ahora»: todos.
 */
function zq_programar_revision_medios( $todos = false ) {
	// Primero, los que se quedaron con planos sin descargar.
	foreach ( get_posts( array( 'post_type' => array( ZQ_CPT, ZQ_CPT_VIVIENDA ), 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => -1, 'meta_key' => '_zq_planos_faltan' ) ) as $id ) {
		if ( ! get_post_meta( $id, '_zq_media_pending', true ) ) {
			update_post_meta( $id, '_zq_media_pending', 'revision' );
		}
	}
	$ids = get_posts( array(
		'post_type'      => array( ZQ_CPT, ZQ_CPT_VIVIENDA ),
		'post_status'    => 'publish',
		'fields'         => 'ids',
		'posts_per_page' => -1,
		'meta_query'     => array( array( 'key' => '_zq_media_pending', 'compare' => 'NOT EXISTS' ) ),
	) );
	$ultima = array();
	foreach ( $ids as $id ) {
		$ultima[ $id ] = (int) get_post_meta( $id, '_zq_media_revisado', true );
	}
	asort( $ultima );
	$ids = array_keys( $ultima );
	foreach ( $todos ? $ids : array_slice( $ids, 0, 15 ) as $id ) {
		update_post_meta( $id, '_zq_media_pending', 'revision' );
	}
}

/**
 * Descarga las fotos pendientes (destacada + galería) durante como mucho $seconds segundos.
 * Lo que no da tiempo queda pendiente y se programa una continuación en segundo plano,
 * para no superar el tiempo máximo de una petición del servidor.
 */
function zq_sync_media( $seconds = 20 ) {
	$GLOBALS['zq_deadline'] = time() + $seconds;
	$note    = '';
	$pending = 0;

	$ids = get_posts( array(
		'post_type'      => array( ZQ_CPT, ZQ_CPT_VIVIENDA ),
		'post_status'    => 'any',
		'meta_key'       => '_zq_media_pending',
		'fields'         => 'ids',
		'posts_per_page' => -1,
	) );
	foreach ( $ids as $post_id ) {
		if ( zq_out_of_time() ) {
			$pending++;
			continue;
		}
		$qid  = get_post_meta( $post_id, '_qobrix_id', true );
		$name = get_the_title( $post_id );
		$flag = get_post_meta( $post_id, '_zq_media_pending', true );
		$GLOBALS['zq_refrescar_medios'] = ( 'gallery' !== $flag ); // Comprobar si Qobrix ha cambiado fotos y planos.

		$es_vivienda = ZQ_CPT_VIVIENDA === get_post_type( $post_id );
		if ( 'gallery' !== $flag && ! $es_vivienda ) { // La destacada solo una vez por cambio.
			zq_sync_image( $post_id, $qid, $name );
			update_post_meta( $post_id, '_zq_media_pending', 'gallery' );
		}
		$r = zq_sync_gallery( $post_id, $qid, $name, $es_vivienda ? 'Properties' : 'Projects' );
		if ( $es_vivienda && 'partial' !== $r ) {
			// Inmueble: su imagen destacada es la primera foto de su galería.
			$gal = array_values( (array) get_post_meta( $post_id, '_zq_galeria', true ) );
			if ( $gal ) {
				set_post_thumbnail( $post_id, (int) $gal[0] );
			}
		}
		if ( 'partial' === $r ) {
			// Lo ya comprobado no se vuelve a comprobar en la siguiente tanda: se sigue donde se quedó.
			update_post_meta( $post_id, '_zq_media_pending', 'gallery' );
			$pending++;
			continue;
		}
		// Promoción sin destacada (Qobrix no la dio o falló la descarga): la primera foto de la galería.
		if ( ! $es_vivienda && ! has_post_thumbnail( $post_id ) ) {
			$gal = array_values( array_filter( (array) get_post_meta( $post_id, '_zq_galeria', true ) ) );
			if ( $gal ) {
				set_post_thumbnail( $post_id, (int) $gal[0] );
			}
		}
		$note = $r ? $r : $note;
		delete_post_meta( $post_id, '_zq_media_pending' );
		update_post_meta( $post_id, '_zq_media_revisado', time() );
	}
	$GLOBALS['zq_refrescar_medios'] = false;

	if ( $pending && ! wp_next_scheduled( 'zq_media_event' ) ) {
		wp_schedule_single_event( time() + 60, 'zq_media_event' );
	}
	return array( 'note' => $note, 'pending' => $pending );
}

add_action( 'zq_media_event', function () {
	$r      = zq_sync_media( 25 );
	$status = (array) get_option( ZQ_STATUS, array() );
	$status['pending'] = $r['pending'];
	if ( $r['note'] ) {
		$status['gallery'] = $r['note'];
	}
	update_option( ZQ_STATUS, $status, false );
} );

function zq_out_of_time() {
	return isset( $GLOBALS['zq_deadline'] ) && time() >= $GLOBALS['zq_deadline'];
}

/** Primer campo no vacío de una lista separada por comas. */
function zq_pick( array $row, $fields ) {
	foreach ( array_map( 'trim', explode( ',', $fields ) ) as $f ) {
		if ( '' !== $f && isset( $row[ $f ] ) && '' !== $row[ $f ] && null !== $row[ $f ] ) {
			return $row[ $f ];
		}
	}
	return '';
}

function zq_remote_image_url( $qobrix_id ) {
	$o = zq_options();
	return rtrim( $o['api_url'], '/' ) . '/api/v2/media/icon/projects/' . rawurlencode( $qobrix_id ) . '/featured_photo/' . rawurlencode( $o['image_variant'] );
}

/**
 * Descarga la foto destacada a la Biblioteca de medios y la asigna como imagen destacada,
 * para que WordPress genere los tamaños recortados. Si falla, conserva la anterior.
 */
function zq_sync_image( $post_id, $qobrix_id, $name ) {
	$cur = (int) get_post_thumbnail_id( $post_id );
	if ( $cur && ! empty( $GLOBALS['zq_refrescar_medios'] ) && get_post_meta( $cur, '_zq_project_id', true ) ) {
		$h = zq_sideload( zq_remote_image_url( $qobrix_id ), $post_id, $name, false, false, true );
		if ( is_string( $h ) && '' !== $h && get_post_meta( $cur, '_zq_src_md5', true ) === $h ) {
			return $cur; // Sin cambios en Qobrix.
		}
	}
	// Primero el tamaño elegido en Ajustes; si falla (foto muy pesada, tiempo agotado…), los más ligeros,
	// y por último con las credenciales de la API.
	$base     = preg_replace( '#/[^/]+$#', '/', zq_remote_image_url( $qobrix_id ) );
	$variants = array_unique( array( zq_options()['image_variant'], 'xlarge', 'large', 'medium' ) );
	$att      = 0;
	$errores  = array();
	foreach ( array( false, true ) as $auth ) {
		foreach ( $variants as $v ) {
			$att = zq_sideload( $base . rawurlencode( $v ), $post_id, $name, $auth );
			if ( $att ) {
				break 2;
			}
			$errores[] = $v . ( $auth ? ' (con clave)' : '' ) . ': ' . ( isset( $GLOBALS['zq_last_dl'] ) ? $GLOBALS['zq_last_dl'] : 'error' );
			if ( zq_out_of_time() ) {
				break 2;
			}
		}
	}
	if ( ! $att ) {
		update_post_meta( $post_id, '_zq_destacada_error', implode( ' · ', $errores ) ); // Para Qobrix → Ajustes.
		return 0;
	}
	delete_post_meta( $post_id, '_zq_destacada_error' );
	update_post_meta( $att, '_zq_project_id', $qobrix_id );

	// Sustituir la imagen anterior solo si la puso este plugin.
	$old = (int) get_post_thumbnail_id( $post_id );
	set_post_thumbnail( $post_id, $att );
	if ( $old && $old !== $att && get_post_meta( $old, '_zq_project_id', true ) ) {
		wp_delete_attachment( $old, true );
	}
	return $att;
}

/* -------------------------------------------------------------------------
 * Inmuebles de cada proyecto («Lista de propiedades»)
 * ---------------------------------------------------------------------- */

/**
 * Descarga todos los inmuebles asociados a algún proyecto y los guarda, agrupados,
 * en el meta «_zq_unidades» de cada promoción. Se hace en cada sincronización porque
 * el estado de una vivienda (vendida/disponible) cambia sin que cambie el proyecto.
 * Devuelve un resumen para el panel o el mensaje de error.
 */
function zq_sync_units( array $post_ids ) {
	$rows = zq_fetch_all( 'properties', array( 'search' => 'project != null' ) );
	if ( is_wp_error( $rows ) ) {
		return array( 'error' => $rows->get_error_message() );
	}

	$by_project = array();
	$sample     = array();
	foreach ( $rows as $row ) {
		$project = isset( $row['project'] ) ? $row['project'] : '';
		if ( is_array( $project ) ) { // Por si llega expandido.
			$project = isset( $project['id'] ) ? $project['id'] : '';
		}
		if ( ! $project ) {
			continue;
		}
		$unit = array();
		foreach ( $row as $k => $v ) {
			if ( is_scalar( $v ) || null === $v ) {
				$unit[ $k ] = is_bool( $v ) ? (int) $v : $v;
			}
		}
		$by_project[ $project ][] = $unit;
		if ( ! $sample ) {
			$sample = array_map( function ( $v ) {
				return mb_substr( wp_strip_all_tags( (string) $v ), 0, 60 );
			}, $unit );
		}
	}

	// Una página por inmueble (includes/viviendas.php).
	$promos = array();
	foreach ( $post_ids as $post_id ) {
		$promos[ (string) get_post_meta( $post_id, '_qobrix_id', true ) ] = $post_id;
	}
	$paginas = function_exists( 'zq_sync_viviendas' ) ? zq_sync_viviendas( $rows, $promos ) : array();

	foreach ( $post_ids as $post_id ) {
		$qid   = get_post_meta( $post_id, '_qobrix_id', true );
		$units = isset( $by_project[ $qid ] ) ? $by_project[ $qid ] : array();
		foreach ( $units as &$u ) {
			$u['_post'] = isset( $u['id'], $paginas[ (string) $u['id'] ] ) ? (int) $paginas[ (string) $u['id'] ] : 0;
		}
		unset( $u );
		usort( $units, function ( $a, $b ) {
			return strnatcmp( (string) ( isset( $a['ref'] ) ? $a['ref'] : '' ), (string) ( isset( $b['ref'] ) ? $b['ref'] : '' ) );
		} );
		update_post_meta( $post_id, '_zq_unidades', wp_slash( wp_json_encode( $units ) ) );
	}

	ksort( $sample );
	return array( 'total' => count( $rows ), 'fields' => $sample );
}

function zq_get_units( $post_id ) {
	$units = json_decode( (string) get_post_meta( $post_id, '_zq_unidades', true ), true );
	return is_array( $units ) ? $units : array();
}

/* -------------------------------------------------------------------------
 * Galería de fotos del proyecto
 * ---------------------------------------------------------------------- */

/**
 * Descarga a la Biblioteca de medios las fotos del proyecto (hasta el máximo de Ajustes)
 * y guarda sus IDs, en orden, en «_zq_galeria». Solo se ejecuta cuando el proyecto cambia.
 */
function zq_sync_gallery( $post_id, $qobrix_id, $name, $model = 'Projects' ) {
	$o     = zq_options();
	$max   = max( 0, (int) $o['gallery_max'] );
	$known = (array) get_post_meta( $post_id, '_zq_galeria_map', true ); // id media Qobrix => id adjunto.
	if ( ! $max ) {
		return '';
	}

	$res = zq_api_get( 'media', array( 'related_model' => $model, 'related_id' => $qobrix_id, 'limit' => 100 ) );
	if ( is_wp_error( $res ) ) {
		return $res->get_error_message();
	}
	$items = isset( $res['data'] ) ? (array) $res['data'] : array();
	if ( zq_sync_planos_folleto( $post_id, $items, $name, $model ) && zq_out_of_time() ) {
		return 'partial'; // Quedan planos por descargar: se sigue en la próxima tanda.
	}

	// Solo fotos: fuera documentos, folletos, planos y vídeos.
	$items = array_values( array_filter( $items, function ( $m ) {
		$cat  = isset( $m['category'] ) ? $m['category'] : '';
		$cat  = is_array( $cat ) ? ( isset( $cat['name'] ) ? $cat['name'] : '' ) : (string) $cat;
		$mime = isset( $m['file']['mime_type'] ) ? (string) $m['file']['mime_type'] : '';
		if ( empty( $m['id'] ) || ( $mime && 0 !== strpos( $mime, 'image/' ) ) ) {
			return false;
		}
		$type = isset( $m['media_type'] ) && is_string( $m['media_type'] ) ? $m['media_type'] : '';
		return ! preg_match( '/document|brochure|pdf|floor|plan|video/', strtolower( $type . ' ' . $cat ) ) && 'foto' === zq_media_tipo( $m, 'Properties' ) && 'foto' === zq_media_tipo( $m, 'Projects' );
	} ) );
	usort( $items, function ( $a, $b ) {
		return (int) ( isset( $a['display_order'] ) ? $a['display_order'] : 0 ) - (int) ( isset( $b['display_order'] ) ? $b['display_order'] : 0 );
	} );
	$items = array_slice( $items, 0, $max );

	$map  = array();
	$ids  = array();
	$tried = array();
	foreach ( $items as $i => $m ) {
		$mid   = (string) $m['id'];
		$att   = isset( $known[ $mid ] ) && get_post( $known[ $mid ] ) ? (int) $known[ $mid ] : 0;
		$viejo = 0;
		$mod   = isset( $m['modified'] ) ? (string) $m['modified'] : '';
		if ( $att && $mod && ! empty( $GLOBALS['zq_refrescar_medios'] ) ) {
			$prev = (string) get_post_meta( $att, '_zq_media_mod', true );
			if ( '' !== $prev && $prev !== $mod ) { // La foto se ha cambiado en Qobrix: descargarla de nuevo.
				$viejo = $att;
				$att   = 0;
			} elseif ( '' === $prev ) {
				update_post_meta( $att, '_zq_media_mod', $mod );
			}
		}
		if ( ! $att && zq_out_of_time() ) {
			// Sin tiempo: guardar lo hecho y seguir en la próxima tanda.
			update_post_meta( $post_id, '_zq_galeria_map', $map + $known );
			return 'partial';
		}
		foreach ( $att ? array() : zq_media_candidates( $m ) as $url ) {
			$att = zq_sideload( $url, $post_id, sprintf( '%s %d', $name, $i + 1 ), zq_is_api_url( $url ) );
			if ( ! $att && 0 === $i ) {
				$tried[] = preg_replace( '#^https?://[^/]+#', '', $url ) . ' → ' . ( isset( $GLOBALS['zq_last_dl'] ) ? $GLOBALS['zq_last_dl'] : '?' );
			}
			if ( $att ) {
				break;
			}
		}
		if ( ! $att && $viejo ) {
			$att   = $viejo; // No se pudo descargar la nueva: se conserva la anterior.
			$viejo = 0;
		}
		if ( $att ) {
			update_post_meta( $att, '_zq_project_id', $qobrix_id );
			if ( $mod ) {
				update_post_meta( $att, '_zq_media_mod', $mod );
			}
			$map[ $mid ] = $att;
			$ids[]       = $att;
			if ( $viejo && $viejo !== $att ) {
				wp_delete_attachment( $viejo, true );
			}
		}
	}

	// Borrar las fotos que ya no están en Qobrix.
	foreach ( $known as $mid => $att ) {
		if ( ! isset( $map[ $mid ] ) && get_post_meta( $att, '_zq_project_id', true ) ) {
			wp_delete_attachment( $att, true );
		}
	}

	update_post_meta( $post_id, '_zq_galeria_map', $map );
	update_post_meta( $post_id, '_zq_galeria', $ids );

	if ( count( $items ) && ! $ids ) {
		// Diagnóstico para el panel: qué devuelve Qobrix para la primera foto y qué se intentó.
		$sample = array();
		foreach ( $items[0] as $k => $v ) {
			$sample[] = $k . '=' . ( is_scalar( $v ) ? mb_substr( (string) $v, 0, 90 ) : wp_json_encode( $v ) );
		}
		return 'No se pudo descargar ninguna foto de la galería. Primera foto de Qobrix: ' . implode( ' · ', $sample ) . ' | Intentos: ' . implode( ' ; ', $tried );
	}
	return '';
}

/** URLs posibles de una foto, en orden: las que vengan en la respuesta y las rutas conocidas de la API. */
function zq_media_candidates( array $m ) {
	$base = rtrim( zq_options()['api_url'], '/' );
	$out  = array();

	// Formato de Qobrix: file.thumbnails.{xlarge,large,huge…} y file.href (original, puede pesar varios MB).
	$file = isset( $m['file'] ) && is_array( $m['file'] ) ? $m['file'] : array();
	$thumbs = isset( $file['thumbnails'] ) && is_array( $file['thumbnails'] ) ? $file['thumbnails'] : array();
	foreach ( array( 'xlarge', 'large', 'huge', 'medium' ) as $size ) {
		if ( ! empty( $thumbs[ $size ] ) && is_string( $thumbs[ $size ] ) ) {
			$out[] = preg_match( '#^https?://#', $thumbs[ $size ] ) ? $thumbs[ $size ] : $base . '/' . ltrim( $thumbs[ $size ], '/' );
		}
	}
	if ( ! empty( $file['href'] ) && is_string( $file['href'] ) ) {
		$out[] = preg_match( '#^https?://#', $file['href'] ) ? $file['href'] : $base . '/' . ltrim( $file['href'], '/' );
	}

	foreach ( $m as $k => $v ) {
		if ( ! is_string( $v ) ) {
			continue;
		}
		if ( preg_match( '#^https?://#', $v ) ) {
			$out[] = $v;
		} elseif ( preg_match( '#^/[^\s]+\.(jpe?g|png|webp|gif)#i', $v ) || 0 === strpos( $v, '/api/' ) ) {
			$out[] = $base . $v;
		}
	}
	$id = rawurlencode( (string) $m['id'] );
	foreach ( array( 'large', 'huge', 'medium', '' ) as $size ) {
		$out[] = $base . '/api/v2/media/' . $id . ( $size ? '/' . $size : '' );
	}
	return array_values( array_unique( $out ) );
}

function zq_is_api_url( $url ) {
	return wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( zq_options()['api_url'], PHP_URL_HOST );
}

/**
 * Descarga una imagen y la añade a la Biblioteca de medios. Con $auth, la petición a Qobrix
 * lleva las credenciales, pero la redirección al almacenamiento de ficheros no (para no
 * enviar la clave a otro servidor).
 */
function zq_sideload( $url, $post_id, $title, $auth = false, $pdf = false, $solo_md5 = false ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	if ( $auth ) {
		$head = wp_remote_get( $url, array( 'headers' => zq_auth_headers(), 'redirection' => 0, 'timeout' => 30 ) );
		if ( is_wp_error( $head ) ) {
			$GLOBALS['zq_last_dl'] = $head->get_error_message();
			return 0;
		}
		$location = wp_remote_retrieve_header( $head, 'location' );
		$GLOBALS['zq_last_dl'] = 'HTTP ' . wp_remote_retrieve_response_code( $head ) . ' ' . wp_remote_retrieve_header( $head, 'content-type' );
		if ( $location ) {
			$url = $location;
		} elseif ( 200 !== wp_remote_retrieve_response_code( $head ) ) {
			return 0;
		}
		// Si respondió 200 sin redirigir, la imagen viene en la propia respuesta.
		if ( ! $location ) {
			$tmp = wp_tempnam( $url );
			file_put_contents( $tmp, wp_remote_retrieve_body( $head ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}
	if ( empty( $tmp ) ) {
		$tmp = download_url( $url, 60 );
		if ( is_wp_error( $tmp ) ) {
			$GLOBALS['zq_last_dl'] = $tmp->get_error_message();
			return 0;
		}
	}

	$mime = wp_get_image_mime( $tmp );
	$ext  = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif' );
	if ( $pdf && ! isset( $ext[ $mime ] ) && '%PDF' === (string) file_get_contents( $tmp, false, null, 0, 4 ) ) { // phpcs:ignore
		$mime = 'application/pdf';
		$ext[ $mime ] = 'pdf';
	}
	if ( ! isset( $ext[ $mime ] ) ) {
		$GLOBALS['zq_last_dl'] = ( isset( $GLOBALS['zq_last_dl'] ) ? $GLOBALS['zq_last_dl'] : '' ) . ' (no es imagen)';
		wp_delete_file( $tmp );
		return 0;
	}

	$md5 = (string) md5_file( $tmp );
	if ( $solo_md5 ) { // Solo comprobar si el archivo de Qobrix ha cambiado: se devuelve su huella.
		wp_delete_file( $tmp );
		return $md5;
	}
	$att = media_handle_sideload( array( 'name' => sanitize_title( $title ) . '.' . $ext[ $mime ], 'tmp_name' => $tmp ), $post_id, $title );
	if ( is_wp_error( $att ) ) {
		wp_delete_file( $tmp );
		return 0;
	}
	update_post_meta( $att, '_wp_attachment_image_alt', $title );
	update_post_meta( $att, '_zq_src_md5', $md5 ); // Huella del archivo tal como llegó de Qobrix.
	return (int) $att;
}

/** Categoría (texto) de un medio de Qobrix. */
function zq_media_kind( array $m ) {
	// Todo el texto del medio (tipo, categoría en cualquier formato, título, nombre del archivo, MIME),
	// sin las URLs: así se reconoce «Siteplans» o «planta baja 12b.pdf» venga como venga.
	$txt  = array();
	$walk = function ( $v, $k, $depth ) use ( &$walk, &$txt ) {
		if ( preg_match( '/href|url|thumbnail|link|path|^id$|_id$|token/i', (string) $k ) ) {
			return;
		}
		if ( is_array( $v ) ) {
			if ( $depth < 3 ) {
				foreach ( $v as $kk => $vv ) {
					$walk( $vv, $kk, $depth + 1 );
				}
			}
		} elseif ( is_scalar( $v ) && ! is_bool( $v ) && ! is_numeric( $v ) ) {
			$txt[] = (string) $v;
		}
	};
	foreach ( $m as $k => $v ) {
		$walk( $v, $k, 0 );
	}
	return strtolower( remove_accents( implode( ' ', $txt ) ) );
}

/** Nombre del archivo en Qobrix («planta baja 12b.pdf»), venga en el campo que venga. */
function zq_media_nombre( array $m ) {
	$sitios = array( isset( $m['file'] ) && is_array( $m['file'] ) ? $m['file'] : array(), $m );
	foreach ( $sitios as $f ) {
		foreach ( array( 'original_name', 'original_filename', 'client_name', 'filename', 'file_name', 'name', 'title', 'basename' ) as $k ) {
			if ( isset( $f[ $k ] ) && is_string( $f[ $k ] ) && '' !== trim( $f[ $k ] ) ) {
				return trim( $f[ $k ] );
			}
		}
	}
	// Cualquier texto del medio que sea un nombre de archivo («… 13b.pdf»), esté donde esté.
	$hallado = '';
	$walk    = function ( $v, $depth ) use ( &$walk, &$hallado ) {
		if ( $hallado || $depth > 4 ) {
			return;
		}
		if ( is_array( $v ) ) {
			foreach ( $v as $vv ) {
				$walk( $vv, $depth + 1 );
			}
			return;
		}
		if ( ! is_string( $v ) ) {
			return;
		}
		$b = rawurldecode( basename( (string) ( preg_match( '#^https?://|^/#', $v ) ? wp_parse_url( $v, PHP_URL_PATH ) : $v ) ) );
		if ( preg_match( '/\.(pdf|jpe?g|png|webp|gif|dwg)$/i', $b ) && preg_match( '/[a-z]{3}/i', preg_replace( '/\.[a-z]+$/i', '', $b ) ) && ! preg_match( '/^[a-f0-9\-]{20,}\./i', $b ) ) {
			$hallado = $b;
		}
	};
	$walk( $m, 0 );
	return $hallado;
}

/** Categoría del medio en Qobrix, normalizada: «siteplans», «floorplans», «brochure», «flyers», «photos»… */
function zq_media_categoria( array $m ) {
	$txt = array();
	foreach ( $m as $k => $v ) {
		if ( false === stripos( (string) $k, 'categor' ) ) {
			continue;
		}
		if ( is_array( $v ) ) {
			foreach ( array( 'name', 'key', 'slug', 'label', 'title', 'value' ) as $kk ) {
				if ( isset( $v[ $kk ] ) && is_string( $v[ $kk ] ) ) {
					$txt[] = $v[ $kk ];
					break;
				}
			}
		} elseif ( is_string( $v ) ) {
			$txt[] = $v;
		}
	}
	return preg_replace( '/[^a-z]/', '', strtolower( implode( '', $txt ) ) );
}

/**
 * Qué es cada medio según su categoría en Qobrix, sin mezclar:
 *   Promoción → planos «Siteplans», folleto «Brochure».
 *   Inmueble  → planos «Floor Plans», folleto «Flyers».
 */
function zq_media_tipo( array $m, $model ) {
	$cat = zq_media_categoria( $m );
	if ( 'Properties' === $model ) {
		if ( false !== strpos( $cat, 'floorplan' ) ) {
			return 'plano';
		}
		if ( false !== strpos( $cat, 'flyer' ) ) {
			return 'folleto';
		}
	} else {
		if ( false !== strpos( $cat, 'siteplan' ) ) {
			return 'plano';
		}
		if ( false !== strpos( $cat, 'brochure' ) ) {
			return 'folleto';
		}
	}
	return '' === $cat || false !== strpos( $cat, 'photo' ) ? 'foto' : 'otro';
}

/** ¿Es un plano? (categoría Siteplans / Floor plans, o el archivo se llama «plano…», «planta…»). */
function zq_media_es_plano( $kind ) {
	return (bool) preg_match( '/site ?plans?|floor ?plans?|\\bplan(o|os|s)?\\b|\\bplanta|\\bsotano|\\bblueprint/', $kind );
}

/**
 * Planos (imágenes de categoría plano) y folleto (PDF) del proyecto o inmueble.
 * Planos: se descargan (máx. 6) a «_zq_planos». Folleto: se guarda su URL en «_zq_folleto».
 */
function zq_sync_planos_folleto( $post_id, array $items, $name, $model = 'Projects' ) {
	$base   = rtrim( zq_options()['api_url'], '/' );
	$known  = (array) get_post_meta( $post_id, '_zq_planos_map', true );
	$map    = array();
	$planos = array();
	$folleto = '';
	$diag   = array();
	$faltan = 0;
	foreach ( $items as $m ) {
		if ( empty( $m['id'] ) ) {
			continue;
		}
		$mid_txt = '#' . $m['id'];
		$kind   = zq_media_kind( $m );
		$href   = isset( $m['file']['href'] ) && is_string( $m['file']['href'] ) ? $m['file']['href'] : '';
		$fname  = zq_media_nombre( $m );
		$es_pdf = false !== strpos( $kind, 'pdf' ) || preg_match( '/\.pdf$/i', $fname . ' ' . $href );
		// Planos: categoría Siteplans / Floor plans (imagen o PDF).
		$tipo = zq_media_tipo( $m, $model );
		// La «Memoria» de calidades no es un plano aunque esté entre los planos.
		if ( 'plano' === $tipo && preg_match( '/memoria/', $kind ) ) {
			$tipo = 'otro';
		}
		$crudo  = $m;
		unset( $crudo['file']['thumbnails'] );
		$diag[] = ( $fname ? $fname : $mid_txt ) . ' → ' . $tipo . ' [categoría: ' . zq_media_categoria( $m ) . ']' . ( 'foto' !== $tipo ? '  ' . mb_substr( wp_json_encode( $crudo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 0, 700 ) : '' );
		if ( count( $planos ) < 30 && 'plano' === $tipo ) {
			$mid   = (string) $m['id'];
			$att   = isset( $known[ $mid ] ) && get_post( $known[ $mid ] ) ? (int) $known[ $mid ] : 0;
			$titul = $fname ? preg_replace( '/\.[a-z0-9]+$/i', '', $fname ) : $name . ' plano';
			$urls  = $es_pdf ? array( preg_match( '#^https?://#', $href ) ? $href : $base . '/' . ltrim( $href, '/' ) ) : zq_media_candidates( $m );
			$viejo = 0;
			if ( $att && ! empty( $GLOBALS['zq_refrescar_medios'] ) && ! zq_out_of_time() ) {
				// ¿Ha cambiado el archivo en Qobrix (mismo medio o uno nuevo)? Se compara su huella con la guardada.
				$nuevo_md5 = '';
				foreach ( $urls as $url ) {
					$h = zq_sideload( $url, $post_id, $titul, zq_is_api_url( $url ), $es_pdf, true );
					if ( is_string( $h ) && '' !== $h ) {
						$nuevo_md5 = $h;
						break;
					}
				}
				if ( '' !== $nuevo_md5 && get_post_meta( $att, '_zq_src_md5', true ) !== $nuevo_md5 ) {
					$viejo = $att;
					$att   = 0;
				}
			}
			if ( ! $att && ! zq_out_of_time() ) {
				foreach ( $urls as $url ) {
					$att = zq_sideload( $url, $post_id, $titul, zq_is_api_url( $url ), $es_pdf );
					if ( $att ) {
						break;
					}
				}
			}
			if ( ! $att && $viejo ) {
				$att   = $viejo; // No se pudo descargar el nuevo: se conserva el anterior.
				$viejo = 0;
			}
			if ( $viejo && $att && $viejo !== $att && (int) get_post_field( 'post_parent', $viejo ) === (int) $post_id ) {
				wp_delete_attachment( $viejo, true ); // El plano antiguo ya no se usa.
			}
			if ( ! $att ) {
				// No se ha podido descargar (falta de tiempo o error): se anota y se reintenta.
				$faltan++;
				$diag[] = '   ⚠ ' . ( $fname ? $fname : $mid_txt ) . ': no descargado' . ( zq_out_of_time() ? ' (sin tiempo en esta tanda, se reintenta)' : ' – ' . ( isset( $GLOBALS['zq_last_dl'] ) ? $GLOBALS['zq_last_dl'] : 'error desconocido' ) );
				if ( isset( $known[ $mid ] ) ) {
					$map[ $mid ] = (int) $known[ $mid ]; // Que el plano anterior no se borre por esto.
				}
			}
			if ( $att ) {
				$map[ $mid ] = $att;
				$planos[]    = $att;
				// Nombre original del archivo («planta baja 12b.pdf»), también en planos ya descargados.
				if ( $fname ) {
					update_post_meta( $att, '_zq_nombre_original', $fname );
				}
			}
			continue;
		}
		if ( ! $folleto && 'folleto' === $tipo ) {
			$folleto = preg_match( '#^https?://#', $href ) ? $href : $base . '/' . ltrim( $href, '/' );
		}
	}
	// Planos que ya no están en Qobrix: fuera también de la Biblioteca de medios.
	foreach ( $known as $mid => $old_att ) {
		if ( ! isset( $map[ $mid ] ) && ! zq_out_of_time() && $old_att && (int) get_post_field( 'post_parent', $old_att ) === (int) $post_id && get_post_meta( $old_att, '_zq_src_md5', true ) ) {
			wp_delete_attachment( $old_att, true );
			unset( $known[ $mid ] );
		}
	}
	update_post_meta( $post_id, '_zq_planos_map', $map + $known );
	update_post_meta( $post_id, '_zq_planos', $planos );
	update_post_meta( $post_id, '_zq_medios_diag', array_slice( $diag, 0, 80 ) ); // Para Qobrix → Ajustes.
	update_post_meta( $post_id, '_zq_folleto', $folleto );
	if ( $faltan ) {
		// Que la próxima sincronización vuelva a intentarlo aunque las fotos estén completas.
		update_post_meta( $post_id, '_zq_planos_faltan', $faltan );
	} else {
		delete_post_meta( $post_id, '_zq_planos_faltan' );
	}
	return $faltan;
}
