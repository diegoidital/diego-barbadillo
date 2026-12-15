<?php
defined( 'ABSPATH' ) || exit;

/**
 * Tablas propias. Los importes son enteros en céntimos de token (1 token = 100).
 * tk_movimientos es un registro que nunca se modifica ni se borra: el saldo
 * de tk_saldos es siempre la suma de los movimientos del socio.
 */
class TK_DB {
	const VERSION = '12';

	public static function t( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'tk_' . $name;
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		dbDelta( "CREATE TABLE " . self::t( 'saldos' ) . " (
			user_id BIGINT UNSIGNED NOT NULL,
			saldo BIGINT NOT NULL DEFAULT 0,
			actualizado DATETIME NOT NULL,
			PRIMARY KEY  (user_id)
		) ENGINE=InnoDB $c;" );

		dbDelta( "CREATE TABLE " . self::t( 'movimientos' ) . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NOT NULL,
			tipo VARCHAR(20) NOT NULL,
			importe BIGINT NOT NULL,
			saldo_despues BIGINT NOT NULL,
			simulado TINYINT(1) NOT NULL DEFAULT 0,
			referencia VARCHAR(100) NULL,
			clave_unica VARCHAR(100) NULL,
			operador_id BIGINT UNSIGNED NULL,
			terminal_id BIGINT UNSIGNED NULL,
			soporte VARCHAR(20) NULL,
			detalle LONGTEXT NULL,
			creado DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY clave_unica (clave_unica),
			KEY user_id (user_id),
			KEY creado (creado)
		) ENGINE=InnoDB $c;" );

		dbDelta( "CREATE TABLE " . self::t( 'tarjetas' ) . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NOT NULL,
			uid VARCHAR(64) NOT NULL,
			formato VARCHAR(20) NOT NULL DEFAULT 'tarjeta',
			estado VARCHAR(20) NOT NULL DEFAULT 'activa',
			creado DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uid (uid),
			KEY user_id (user_id)
		) ENGINE=InnoDB $c;" );

		dbDelta( "CREATE TABLE " . self::t( 'productos' ) . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			nombre VARCHAR(120) NOT NULL,
			precio BIGINT NOT NULL,
			categoria VARCHAR(60) NULL,
			publico VARCHAR(10) NOT NULL DEFAULT 'ambos',
			evento_id BIGINT UNSIGNED NULL,
			max_socio INT NULL,
			activo TINYINT(1) NOT NULL DEFAULT 1,
			orden INT NOT NULL DEFAULT 0,
			PRIMARY KEY  (id)
		) ENGINE=InnoDB $c;" );

		dbDelta( "CREATE TABLE " . self::t( 'terminales' ) . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			nombre VARCHAR(80) NOT NULL,
			token_hash CHAR(64) NOT NULL,
			activo TINYINT(1) NOT NULL DEFAULT 1,
			ultimo_uso DATETIME NULL,
			creado DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token_hash (token_hash)
		) ENGINE=InnoDB $c;" );

		dbDelta( "CREATE TABLE " . self::t( 'eventos' ) . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			titulo VARCHAR(150) NOT NULL,
			fecha DATE NOT NULL,
			fecha_fin DATE NULL,
			hora VARCHAR(20) NULL,
			lugar VARCHAR(150) NULL,
			descripcion TEXT NULL,
			tipo VARCHAR(20) NOT NULL DEFAULT 'informativo',
			precio BIGINT NOT NULL DEFAULT 0,
			max_socio INT NULL,
			creado DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY fecha (fecha)
		) ENGINE=InnoDB $c;" );

		dbDelta( "CREATE TABLE " . self::t( 'inscripciones' ) . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			evento_id BIGINT UNSIGNED NOT NULL,
			user_id BIGINT UNSIGNED NOT NULL,
			movimiento_id BIGINT UNSIGNED NULL,
			codigo VARCHAR(40) NULL,
			producto_id BIGINT UNSIGNED NULL,
			titulo VARCHAR(120) NULL,
			validado DATETIME NULL,
			validado_por BIGINT UNSIGNED NULL,
			creado DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY evento_user (evento_id,user_id),
			UNIQUE KEY codigo (codigo),
			KEY user_id (user_id)
		) ENGINE=InnoDB $c;" );

		// Rol de operador: puede cobrar, no administrar.
		// Roles: «Socio» (ve su saldo) y «Camarero» (usa el terminal). Se recrean para actualizar el nombre.
		remove_role( 'tk_operador' );
		add_role( 'tk_operador', 'Camarero', array( 'read' => true, 'tk_cobrar' => true ) );
		remove_role( 'tk_socio' ); // se recrea para renombrarlo; los usuarios conservan el rol
		add_role( 'tk_socio', 'Socio adulto', array( 'read' => true ) );
		if ( ! get_role( 'tk_socio_infantil' ) ) {
			add_role( 'tk_socio_infantil', 'Socio infantil', array( 'read' => true ) );
		}
		if ( ! get_role( 'tk_sin_asignar' ) ) {
			add_role( 'tk_sin_asignar', 'Sin asignar', array( 'read' => true ) );
		}
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( 'tk_cobrar' );
			$admin->add_cap( 'tk_gestionar' );
		}

		global $wpdb;
		// Las comidas admiten varias compras por socio: el índice deja de ser único.
		$ix = $wpdb->get_row( 'SHOW INDEX FROM ' . self::t( 'inscripciones' ) . " WHERE Key_name = 'evento_user'", ARRAY_A );
		if ( $ix && '0' === (string) $ix['Non_unique'] ) {
			$wpdb->query( 'ALTER TABLE ' . self::t( 'inscripciones' ) . ' DROP INDEX evento_user, ADD INDEX evento_user (evento_id,user_id)' );
		}
		// Tickets para las inscripciones anteriores a los QR.
		foreach ( (array) $wpdb->get_col( 'SELECT id FROM ' . self::t( 'inscripciones' ) . ' WHERE codigo IS NULL' ) as $iid ) {
			$wpdb->update( self::t( 'inscripciones' ), array( 'codigo' => TK_Calendario::nuevo_codigo() ), array( 'id' => (int) $iid ) );
		}
		// Una vez: los Alcoholes, solo para adultos; el resto, para todos.
		if ( (int) get_option( 'tk_db_version' ) < 8 ) {
			$wpdb->query( 'UPDATE ' . self::t( 'productos' ) . " SET publico = IF(categoria = 'Alcoholes', 'adulto', 'ambos')" );
		}

		// Una vez: QR para las comidas ya cobradas en la barra antes de que existieran (sin devolver).
		if ( (int) get_option( 'tk_db_version' ) < 11 ) {
			$prods = array();
			foreach ( $wpdb->get_results( 'SELECT id, nombre, categoria FROM ' . self::t( 'productos' ), ARRAY_A ) as $pr ) {
				if ( tk_cat_ticket( $pr['categoria'] ) ) {
					$prods[ (int) $pr['id'] ] = $pr['nombre'];
				}
			}
			$tm = self::t( 'movimientos' );
			$ti = self::t( 'inscripciones' );
			if ( $prods ) {
				foreach ( $wpdb->get_results( "SELECT id, user_id, detalle, creado FROM $tm WHERE tipo = 'cobro' AND clave_unica LIKE 'cobro-%'", ARRAY_A ) as $m ) {
					if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $tm WHERE clave_unica = %s", 'devolucion-' . $m['id'] ) )
						|| $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $ti WHERE movimiento_id = %d", $m['id'] ) ) ) {
						continue;
					}
					foreach ( (array) json_decode( (string) $m['detalle'], true ) as $l ) {
						$pid = (int) ( $l['id'] ?? 0 );
						for ( $n = 0; isset( $prods[ $pid ] ) && $n < (int) $l['cantidad']; $n++ ) {
							$wpdb->insert( $ti, array( 'evento_id' => 0, 'producto_id' => $pid, 'titulo' => $prods[ $pid ], 'user_id' => (int) $m['user_id'], 'movimiento_id' => (int) $m['id'], 'codigo' => TK_Calendario::nuevo_codigo(), 'creado' => $m['creado'] ) );
						}
					}
				}
			}
		}

		// Una vez: máximo de 10 por socio en comidas (productos con QR y comidas del calendario).
		if ( (int) get_option( 'tk_db_version' ) < 12 ) {
			foreach ( $wpdb->get_results( 'SELECT id, categoria FROM ' . self::t( 'productos' ) . ' WHERE max_socio IS NULL', ARRAY_A ) as $pr ) {
				if ( tk_cat_ticket( $pr['categoria'] ) ) {
					$wpdb->update( self::t( 'productos' ), array( 'max_socio' => 10 ), array( 'id' => (int) $pr['id'] ) );
				}
			}
			$wpdb->query( 'UPDATE ' . self::t( 'eventos' ) . " SET max_socio = 10 WHERE tipo = 'comida' AND max_socio IS NULL" );
		}

		update_option( 'tk_db_version', self::VERSION );
	}
}
