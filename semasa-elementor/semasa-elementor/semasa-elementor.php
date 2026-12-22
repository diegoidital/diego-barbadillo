<?php
/**
 * Plugin Name: La Obra Semasa – Diseño Elementor
 * Description: Instala el diseño de Figma (Inicio, Productos y Madera, con cabecera, pie, menú y estilos globales) como plantillas nativas de Elementor. Tras instalarlo se puede desactivar y borrar.
 * Version: 1.1.2
 * Requires Plugins: elementor
 * Requires PHP: 7.4
 * Author: Idital
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class Semasa_Elementor {
	const META = '_semasa_diseno';
	private $img = [], $pag = [], $log = [], $rehacer = false;

	public static function init() {
		$yo = new self();
		add_action( 'admin_menu', function () use ( $yo ) {
			add_management_page( 'Diseño Semasa', 'Diseño Semasa', 'manage_options', 'semasa-diseno', [ $yo, 'pantalla' ] );
		} );
	}

	public function pantalla() {
		echo '<div class="wrap"><h1>Diseño La Obra Semasa</h1>';
		if ( isset( $_POST['semasa_instalar'] ) && check_admin_referer( 'semasa_instalar' ) ) {
			try {
				foreach ( $this->instalar( sanitize_key( $_POST['rehacer'] ?? '' ) ) as $l ) { echo '<p>' . wp_kses_post( $l ) . '</p>'; }
				echo '<div class="notice notice-success"><p><strong>Instalación terminada.</strong></p></div>';
			} catch ( \Throwable $e ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $e->getMessage() ) . '</p></div>';
			}
		}
		echo '<p>Crea las páginas Inicio, Productos y Madera, la cabecera, el pie, el menú, las imágenes y los colores y tipografías globales. Inicio pasa a ser la portada si el sitio aún no tiene una página de portada.</p>';
		echo '<form method="post">'; wp_nonce_field( 'semasa_instalar' );
		$op = [
			''         => 'Instalar solo lo que falte (no toca nada ya creado)',
			'css'      => 'Actualizar solo el CSS global de Semasa (no toca páginas, cabecera, pie ni menús)',
			'cabecera' => 'Actualizar cabecera, menús y CSS global (<strong>se pierden los cambios</strong> hechos en la cabecera y en los menús de Semasa; las páginas y el pie no se tocan)',
			'todo'     => 'Rehacer todo (<strong>se pierden los cambios</strong> en páginas, cabecera, pie, menús y estilos globales)',
		];
		foreach ( $op as $v => $t ) { echo '<p><label><input type="radio" name="rehacer" value="' . esc_attr( $v ) . '"' . checked( $v, '', false ) . '> ' . wp_kses_post( $t ) . '</label></p>'; }
		submit_button( 'Instalar diseño', 'primary', 'semasa_instalar' ); echo '</form></div>';
	}

	/** @param string $modo '' = solo lo que falte, 'css' = solo el CSS global, 'cabecera' = cabecera, menús y CSS, 'todo' = todo. */
	public function instalar( $modo = '' ) {
		if ( ! did_action( 'elementor/loaded' ) ) { throw new \Exception( 'Elementor no está activo.' ); }
		if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( 300 ); }
		$rehacer = 'todo' === $modo; $this->rehacer = $rehacer; $cab = '' !== $modo; $this->log = [];
		$d = json_decode( file_get_contents( __DIR__ . '/diseno.json' ), true );
		if ( ! $d ) { throw new \Exception( 'No se puede leer diseno.json.' ); }
		$pro = class_exists( '\ElementorPro\Plugin' );

		if ( 'css' === $modo ) {
			$this->estilos( $d['kit'], $d['css'], true );
			\Elementor\Plugin::$instance->files_manager->clear_cache();
			return $this->log;
		}

		foreach ( glob( __DIR__ . '/assets/*' ) as $f ) { $this->imagen( $f ); }
		$this->log[] = count( $this->img ) . ' imágenes en la biblioteca de medios.';
		$this->estilos( $d['kit'], $d['css'], $cab );

		$nuevas = [];
		foreach ( $d['paginas'] as $slug => $p ) {
			$id = $this->buscar( 'page', $slug );
			if ( ! $id ) {
				$id = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $p['titulo'], 'post_name' => $slug, 'post_parent' => isset( $p['padre'] ) ? $this->pag[ $p['padre'] ] : 0, 'meta_input' => [ self::META => $slug ] ], true );
				if ( is_wp_error( $id ) ) { throw new \Exception( $id->get_error_message() ); }
				$nuevas[ $slug ] = 1;
			}
			$this->pag[ $slug ] = $id;
		}
		if ( 'page' !== get_option( 'show_on_front' ) || ! get_option( 'page_on_front' ) ) {
			update_option( 'page_on_front', $this->pag['inicio'] ); update_option( 'show_on_front', 'page' );
		}
		foreach ( $d['paginas'] as $slug => $p ) {
			$url = get_permalink( $this->pag[ $slug ] );
			if ( isset( $nuevas[ $slug ] ) || $rehacer ) {
				update_post_meta( $this->pag[ $slug ], '_elementor_edit_mode', 'builder' );
				update_post_meta( $this->pag[ $slug ], '_elementor_template_type', 'wp-page' );
				$this->guardar( $this->pag[ $slug ], $p['el'], [ 'template' => 'elementor_header_footer', 'hide_title' => 'yes' ] );
				$this->log[] = 'Página <a href="' . esc_url( $url ) . '">' . esc_html( $p['titulo'] ) . '</a> creada.';
			} else { $this->log[] = 'Página ' . esc_html( $p['titulo'] ) . ': ya existía, no se toca.'; }
		}
		foreach ( $d['menus'] as $slug => $m ) { $this->menu( $slug, $m['nombre'], $m['items'], $cab ); }
		foreach ( [ 'header' => 'Semasa – Cabecera', 'footer' => 'Semasa – Pie' ] as $tipo => $titulo ) { $this->plantilla( $tipo, $titulo, $d[ $tipo ], $pro, 'header' === $tipo ? $cab : $rehacer ); }
		\Elementor\Plugin::$instance->files_manager->clear_cache();
		if ( ! $pro ) { $this->log[] = '<strong>Aviso:</strong> Elementor Pro no está activo; la cabecera y el pie quedan guardados como plantillas sin asignar.'; }
		return $this->log;
	}

	private function buscar( $tipo, $clave ) {
		$r = get_posts( [ 'post_type' => $tipo, 'post_status' => 'attachment' === $tipo ? 'inherit' : [ 'publish', 'draft', 'private', 'pending' ], 'meta_key' => self::META, 'meta_value' => $clave, 'fields' => 'ids', 'numberposts' => 1, 'suppress_filters' => true ] );
		return $r ? (int) $r[0] : 0;
	}

	private function imagen( $f ) {
		$n = basename( $f ); $id = $this->buscar( 'attachment', $n );
		if ( ! $id || ! file_exists( get_attached_file( $id ) ) ) {
			$up = wp_upload_dir(); if ( $up['error'] ) { throw new \Exception( $up['error'] ); }
			$dest = $up['path'] . '/' . wp_unique_filename( $up['path'], 'semasa-' . $n );
			if ( ! copy( $f, $dest ) ) { throw new \Exception( "No se puede copiar $n a la carpeta de subidas." ); }
			$mimes = [ 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg' ];
			$id = wp_insert_attachment( [ 'post_mime_type' => $mimes[ pathinfo( $n, PATHINFO_EXTENSION ) ], 'post_title' => ucfirst( str_replace( '-', ' ', pathinfo( $n, PATHINFO_FILENAME ) ) ), 'post_status' => 'inherit' ], $dest );
			update_post_meta( $id, self::META, $n );
			if ( 'logo.png' === $n || 'logo-pie-provisional.png' === $n ) { update_post_meta( $id, '_wp_attachment_image_alt', 'La Obra Semasa' ); }
			if ( 'svg' !== pathinfo( $n, PATHINFO_EXTENSION ) ) {
				require_once ABSPATH . 'wp-admin/includes/image.php';
				wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $dest ) );
			}
		}
		$this->img[ $n ] = [ $id, wp_get_attachment_url( $id ) ];
	}

	/** Sustituye los marcadores del JSON por los ID y URL reales de este sitio. */
	private function resolver( $v ) {
		if ( is_array( $v ) ) { return array_map( [ $this, 'resolver' ], $v ); }
		if ( ! is_string( $v ) || false === strpos( $v, '@' ) ) { return $v; }
		if ( 0 === strpos( $v, '@id:' ) ) { return $this->img[ substr( $v, 4 ) ][0]; }
		if ( 0 === strpos( $v, '@url:' ) ) { return $this->img[ substr( $v, 5 ) ][1]; }
		$v = preg_replace_callback( '/^@page:([\w-]+)/', function ( $m ) { return get_permalink( $this->pag[ $m[1] ] ); }, $v );
		return str_replace( '@home', esc_url( home_url( '/' ) ), $v );
	}

	private function guardar( $id, $el, $ajustes = [] ) {
		$doc = \Elementor\Plugin::$instance->documents->get( $id, false );
		if ( ! $doc || ! $doc->save( [ 'elements' => $this->resolver( $el ), 'settings' => $ajustes ] ) ) { throw new \Exception( "Elementor no ha podido guardar el documento $id." ); }
	}

	private function estilos( $kit, $css, $solo_css ) {
		$k = \Elementor\Plugin::$instance->kits_manager->get_active_kit();
		if ( ! $k || ! $k->get_id() ) {
			\Elementor\Core\Kits\Manager::create_default_kit();
			$k = \Elementor\Plugin::$instance->kits_manager->get_active_kit();
			if ( ! $k || ! $k->get_id() ) { throw new \Exception( 'Elementor no tiene un kit de estilos activo.' ); }
		}
		$hecho = get_post_meta( $k->get_id(), self::META, true );
		if ( $hecho && ! $this->rehacer && ! $solo_css ) { $this->log[] = 'Estilos globales: ya instalados, no se tocan.'; return; }
		$act = $k->get_settings();
		if ( $hecho && ! $this->rehacer ) { $kit = [ 'custom_colors' => [], 'custom_typography' => [] ]; }
		if ( ! $hecho ) { update_post_meta( $k->get_id(), self::META . '_copia', wp_slash( wp_json_encode( get_post_meta( $k->get_id(), '_elementor_page_settings', true ) ) ) ); }
		foreach ( [ 'custom_colors', 'custom_typography' ] as $c ) { // conserva los que ya hubiera
			$ids = array_column( $kit[ $c ], '_id' );
			$kit[ $c ] = array_merge( array_values( array_filter( (array) ( $act[ $c ] ?? [] ), function ( $x ) use ( $ids ) { return ! empty( $x['_id'] ) && ! in_array( $x['_id'], $ids, true ); } ) ), $kit[ $c ] );
		}
		$propio = preg_replace( '#/\* semasa:inicio \*/.*?/\* semasa:fin \*/#s', '', (string) ( $act['custom_css'] ?? '' ) );
		$kit['custom_css'] = trim( $propio . "\n/* semasa:inicio */\n" . $css . "\n/* semasa:fin */" );
		if ( $hecho && ! $this->rehacer ) { $kit = [ 'custom_css' => $kit['custom_css'] ]; }
		$k->update_settings( $kit );
		update_post_meta( $k->get_id(), self::META, '1' );
		$this->log[] = count( $kit ) > 1 ? 'Colores, tipografías y CSS globales aplicados en Ajustes del sitio.' : 'CSS global actualizado.';
	}

	private function menu( $slug, $nombre, $items, $rehacer ) {
		$m = wp_get_nav_menu_object( $slug );
		if ( $m && ! $rehacer ) { $this->log[] = "Menú «{$nombre}»: ya existía, no se toca."; return; }
		if ( $m ) { foreach ( (array) wp_get_nav_menu_items( $m->term_id, [ 'post_status' => 'any' ] ) as $i ) { wp_delete_post( $i->ID, true ); } $mid = $m->term_id; }
		else { $mid = wp_create_nav_menu( $nombre ); if ( is_wp_error( $mid ) ) { throw new \Exception( $mid->get_error_message() ); } }
		$pos = 0;
		$alta = function ( $i, $padre ) use ( &$pos, $mid ) {
			return wp_update_nav_menu_item( $mid, 0, wp_slash( [ 'menu-item-title' => $i['t'], 'menu-item-url' => $this->resolver( $i['u'] ?? '#' ), 'menu-item-classes' => $i['c'] ?? '', 'menu-item-parent-id' => $padre, 'menu-item-type' => 'custom', 'menu-item-status' => 'publish', 'menu-item-position' => ++$pos ] ) );
		};
		foreach ( $items as $i ) { $p = $alta( $i, 0 ); foreach ( $i['h'] ?? [] as $h ) { $alta( $h, $p ); } }
		$this->log[] = "Menú «{$nombre}» creado ($pos enlaces).";
	}

	private function plantilla( $tipo, $titulo, $el, $pro, $rehacer ) {
		$id = $this->buscar( 'elementor_library', $tipo );
		if ( $id && ! $rehacer ) { $this->log[] = esc_html( $titulo ) . ': ya existía, no se toca.'; return; }
		if ( ! $id ) {
			$doc = \Elementor\Plugin::$instance->documents->create( $pro ? $tipo : 'section', [ 'post_title' => $titulo, 'post_status' => 'publish' ] );
			if ( is_wp_error( $doc ) ) { throw new \Exception( $doc->get_error_message() ); }
			$id = $doc->get_main_id(); update_post_meta( $id, self::META, $tipo );
		}
		$this->guardar( $id, $el );
		if ( $pro ) { \ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager()->save_conditions( $id, [ [ 'include', 'general' ] ] ); }
		$this->log[] = esc_html( $titulo ) . ( $pro ? ': creada y asignada a todo el sitio.' : ': guardada como plantilla.' );
	}
}
Semasa_Elementor::init();
