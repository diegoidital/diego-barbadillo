<?php
defined( 'ABSPATH' ) || exit;

/**
 * Importación del listado de socios y pulseras (CSV).
 *
 * Columnas (el orden da igual, se reconocen por el nombre de la cabecera):
 *   Código pulsera / UUID · Tipo/estado (associated = socio, vacío = sin asignar)
 *   Saldo (1 € = 1 token) · Email · Nombre · Apellidos · Teléfono
 *
 * Primero se sube el archivo y se muestra una vista previa; nada se guarda
 * hasta pulsar «Importar». Volver a importar el mismo listado no duplica saldos.
 */
class TK_Import {

	const CAMPOS = array(
		'uid'       => array( 'codigo', 'codigo pulsera', 'pulsera', 'uuid', 'uid', 'codigo de pulsera', 'codigo pulsera/uuid', 'codigo de pulsera/uuid' ),
		'tipo'      => array( 'tipo', 'estado', 'tipo/estado', 'status', 'type' ),
		'saldo'     => array( 'saldo', 'saldo (€)', 'saldo €', 'tokens', 'balance' ),
		'email'     => array( 'email', 'e-mail', 'correo', 'mail' ),
		'nombre'    => array( 'nombre', 'name', 'first name' ),
		'apellidos' => array( 'apellidos', 'apellido', 'last name', 'surname' ),
		'telefono'  => array( 'telefono', 'teléfono', 'movil', 'móvil', 'phone' ),
	);

	private static function norm( $t ) {
		$t = strtolower( trim( remove_accents( (string) $t ) ) );
		return preg_replace( '/\s+/', ' ', $t );
	}

	/** Lee el CSV (separado por ; o ,) y devuelve filas con las claves de CAMPOS. */
	public static function parse( $path ) {
		$raw = file_get_contents( $path );
		if ( false === $raw || '' === trim( $raw ) ) {
			return new WP_Error( 'tk', 'El archivo está vacío.' );
		}
		$raw = preg_replace( '/^\xEF\xBB\xBF/', '', $raw ); // BOM de Excel
		if ( ! mb_check_encoding( $raw, 'UTF-8' ) ) {
			$raw = mb_convert_encoding( $raw, 'UTF-8', 'Windows-1252' );
		}
		$lineas = preg_split( '/\r\n|\r|\n/', $raw );
		$sep    = substr_count( $lineas[0], ';' ) >= substr_count( $lineas[0], ',' ) ? ';' : ',';
		$cab    = array_map( array( __CLASS__, 'norm' ), str_getcsv( $lineas[0], $sep ) );

		$mapa = array();
		foreach ( self::CAMPOS as $campo => $alias ) {
			foreach ( $cab as $i => $h ) {
				$alias_n = array_map( array( __CLASS__, 'norm' ), $alias );
				if ( in_array( $h, $alias_n, true ) || ( 'uid' === $campo && ( false !== strpos( $h, 'uuid' ) || false !== strpos( $h, 'pulsera' ) ) ) ) {
					$mapa[ $campo ] = $i;
					break;
				}
			}
		}
		if ( ! isset( $mapa['uid'] ) ) {
			return new WP_Error( 'tk', 'No encuentro la columna del código de pulsera/UUID. Cabeceras leídas: ' . implode( ' | ', $cab ) );
		}

		$filas = array();
		for ( $n = 1; $n < count( $lineas ); $n++ ) {
			if ( '' === trim( $lineas[ $n ] ) ) {
				continue;
			}
			$c   = str_getcsv( $lineas[ $n ], $sep );
			$row = array( 'linea' => $n + 1 );
			foreach ( self::CAMPOS as $campo => $x ) {
				$row[ $campo ] = isset( $mapa[ $campo ], $c[ $mapa[ $campo ] ] ) ? trim( $c[ $mapa[ $campo ] ] ) : '';
			}
			$filas[] = self::revisar( $row );
		}
		return $filas;
	}

	/** Normaliza una fila y decide qué se hará con ella. */
	/** «MARÍA JOSÉ» o «maría josé» → «María José»: cada palabra con la primera letra en mayúscula y el resto en minúscula. */
	private static function nombre_propio( $t ) {
		$t = trim( preg_replace( '/\s+/u', ' ', (string) $t ) );
		if ( '' === $t ) {
			return '';
		}
		$t = mb_convert_case( mb_strtolower( $t, 'UTF-8' ), MB_CASE_TITLE, 'UTF-8' );
		// Partículas en minúscula salvo al principio: «Núñez de la Rosa».
		$p = explode( ' ', $t );
		foreach ( $p as $i => $w ) {
			if ( $i > 0 && in_array( mb_strtolower( $w, 'UTF-8' ), array( 'de', 'del', 'la', 'las', 'los', 'el', 'y', 'i', 'e' ), true ) ) {
				$p[ $i ] = mb_strtolower( $w, 'UTF-8' );
			}
		}
		return implode( ' ', $p );
	}

	private static function revisar( $r ) {
		$r['nombre']    = self::nombre_propio( $r['nombre'] );
		$r['apellidos'] = self::nombre_propio( $r['apellidos'] );
		$r['uid_norm'] = preg_replace( '/[^A-Za-z0-9]/', '', $r['uid'] );
		$r['socio']    = 'associated' === strtolower( $r['tipo'] );
		$s             = str_replace( array( '€', ' ' ), '', $r['saldo'] );
		if ( preg_match( '/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $s ) ) {
			$s = str_replace( '.', '', $s ); // 1.234,50
		}
		$r['saldo_c'] = '' === $s ? 0 : (int) round( (float) str_replace( ',', '.', $s ) * 100 );
		$r['email']   = sanitize_email( $r['email'] );
		$r['errores'] = array();

		if ( strlen( $r['uid_norm'] ) < 4 || strlen( $r['uid_norm'] ) > 64 ) {
			$r['errores'][] = 'Código de pulsera no válido';
		}
		if ( '' !== $r['tipo'] && ! $r['socio'] ) {
			$r['errores'][] = 'Tipo desconocido: «' . $r['tipo'] . '»';
		}
		if ( $r['socio'] && ! is_email( $r['email'] ) ) {
			$r['errores'][] = 'Socio sin email válido';
		}
		if ( $r['saldo_c'] < 0 ) {
			$r['errores'][] = 'Saldo negativo';
		}

		if ( $r['errores'] ) {
			$r['accion'] = 'Se omite';
		} elseif ( $r['socio'] ) {
			$u           = get_user_by( 'email', $r['email'] );
			$r['accion'] = ( $u ? 'Actualizar socio existente' : 'Crear socio' ) . ' y vincular pulsera';
		} elseif ( is_email( $r['email'] ) ) {
			$u           = get_user_by( 'email', $r['email'] );
			$r['accion'] = ( $u ? 'Actualizar usuario existente' : 'Crear usuario «Sin asignar»' ) . ' y vincular pulsera';
		} else {
			$r['accion'] = $r['saldo_c'] > 0 ? 'Pulsera sin asignar con saldo (cuenta «Pulsera»)' : 'Pulsera sin asignar (en reserva)';
		}
		return $r;
	}

	/** Aplica una fila. Devuelve texto con el resultado. */
	private static function aplicar( $r, $admin_id ) {
		global $wpdb;
		$tabla = TK_DB::t( 'tarjetas' );
		$uid   = $r['uid_norm'];

		if ( $r['socio'] || is_email( $r['email'] ) ) {
			$rol = $r['socio'] ? 'tk_socio' : 'tk_sin_asignar';
			$u   = get_user_by( 'email', $r['email'] );
			if ( ! $u ) {
				$login = sanitize_user( current( explode( '@', $r['email'] ) ), true );
				$base  = $login ?: 'socio';
				for ( $i = 2; username_exists( $login ); $i++ ) {
					$login = $base . $i;
				}
				$id = wp_insert_user( array(
					'user_login' => $login,
					'user_email' => $r['email'],
					'user_pass'  => wp_generate_password( 20 ),
					'first_name' => $r['nombre'],
					'last_name'  => $r['apellidos'],
					'display_name' => trim( $r['nombre'] . ' ' . $r['apellidos'] ) ?: $login,
					'role'       => $rol,
				) );
				if ( is_wp_error( $id ) ) {
					return 'Error al crear el usuario: ' . $id->get_error_message();
				}
				$u = get_userdata( $id );
				if ( $r['telefono'] ) {
					update_user_meta( $id, 'tk_telefono', sanitize_text_field( $r['telefono'] ) );
					TK_Acceso::poner_inicial( $id );
				}
			} else {
				$cambios = array( 'ID' => $u->ID );
				if ( $r['nombre'] ) {
					$cambios['first_name'] = $r['nombre'];
				}
				if ( $r['apellidos'] ) {
					$cambios['last_name'] = $r['apellidos'];
				}
				wp_update_user( $cambios );
				$roles = (array) $u->roles;
				if ( $r['socio'] && in_array( 'tk_sin_asignar', $roles, true ) ) {
					$u->remove_role( 'tk_sin_asignar' ); // pasa a socio
					$roles = array_diff( $roles, array( 'tk_sin_asignar' ) );
				}
				if ( ! array_intersect( array( 'administrator', 'tk_operador', 'tk_socio', 'tk_socio_infantil', 'tk_sin_asignar' ), $roles ) ) {
					$u->add_role( $rol );
				}
			}
			$user_id = $u->ID;
			if ( $r['telefono'] ) {
				update_user_meta( $user_id, 'tk_telefono', sanitize_text_field( $r['telefono'] ) );
			}
		} else {
			// Pulsera sin asignar y sin email. Si trae saldo, se guarda en una cuenta propia de esa pulsera
			// para que se pueda usar ya; al asignarla a un socio se traspasa.
			if ( $r['saldo_c'] <= 0 ) {
				$existe = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $tabla WHERE uid = %s", $uid ) );
				if ( ! $existe ) {
					$wpdb->insert( $tabla, array( 'user_id' => 0, 'uid' => $uid, 'formato' => 'pulsera', 'estado' => 'sin_asignar', 'creado' => current_time( 'mysql', true ) ) );
				}
				return 'Pulsera en reserva';
			}
			$login   = 'pulsera-' . strtolower( substr( $uid, -8 ) );
			$u       = get_user_by( 'login', $login );
			$user_id = $u ? $u->ID : wp_insert_user( array(
				'user_login'   => $login,
				'user_email'   => '',
				'user_pass'    => wp_generate_password( 24 ),
				'display_name' => 'Pulsera ' . substr( $uid, -6 ),
				'role'         => 'tk_socio',
			) );
			if ( is_wp_error( $user_id ) ) {
				return 'Error al crear la cuenta de la pulsera: ' . $user_id->get_error_message();
			}
		}

		// Vincular la pulsera (o moverla a este usuario si ya existía).
		$card = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $tabla WHERE uid = %s", $uid ), ARRAY_A );
		if ( $card ) {
			$wpdb->update( $tabla, array( 'user_id' => $user_id, 'estado' => 'activa', 'formato' => 'pulsera' ), array( 'id' => $card['id'] ) );
		} else {
			$wpdb->insert( $tabla, array( 'user_id' => $user_id, 'uid' => $uid, 'formato' => 'pulsera', 'estado' => 'activa', 'creado' => current_time( 'mysql', true ) ) );
		}

		// Saldo inicial: una sola vez por pulsera, aunque se repita la importación.
		$txt = 'Pulsera vinculada';
		if ( $r['saldo_c'] > 0 ) {
			$mov = TK_Ledger::apply( array(
				'user_id'     => $user_id,
				'tipo'        => 'ajuste',
				'importe'     => $r['saldo_c'],
				'simulado'    => 0,
				'referencia'  => 'Saldo inicial importado (pulsera ' . $uid . ')',
				'clave_unica' => 'import-saldo-' . $uid,
				'operador_id' => $admin_id,
			) );
			if ( is_wp_error( $mov ) ) {
				$txt .= '; error en el saldo: ' . $mov->get_error_message();
			} elseif ( ! empty( $mov['repetido'] ) ) {
				$txt .= '; saldo ya importado antes, no se suma';
			} else {
				$txt .= '; saldo ' . tk_fmt( $r['saldo_c'] );
			}
		}
		return $txt;
	}

	public static function page() {
		if ( ! current_user_can( 'tk_gestionar' ) ) {
			wp_die( 'No autorizado' );
		}
		$me    = get_current_user_id();
		$clave = 'tk_import_' . $me;
		echo '<div class="wrap"><h1>Importar socios y pulseras</h1>';

		// Paso 3: importar lo revisado.
		if ( isset( $_POST['tk_import_ok'] ) && check_admin_referer( 'tk_import_ok' ) ) {
			$filas = get_transient( $clave );
			delete_transient( $clave );
			if ( ! $filas ) {
				echo '<div class="notice notice-error"><p>La vista previa ha caducado. Vuelve a subir el archivo.</p></div>';
			} else {
				@set_time_limit( 300 );
				$ok = 0;
				echo '<h2>Resultado</h2><table class="widefat striped"><thead><tr><th>Línea</th><th>Pulsera</th><th>Email</th><th>Resultado</th></tr></thead><tbody>';
				foreach ( $filas as $r ) {
					$res = $r['errores'] ? 'Omitida: ' . implode( ', ', $r['errores'] ) : self::aplicar( $r, $me );
					$ok += $r['errores'] ? 0 : 1;
					echo '<tr><td>' . (int) $r['linea'] . '</td><td><code>' . esc_html( $r['uid'] ) . '</code></td><td>' . esc_html( $r['email'] ) . '</td><td>' . esc_html( $res ) . '</td></tr>';
				}
				echo '</tbody></table><p><strong>' . (int) $ok . '</strong> filas importadas. Los usuarios nuevos entran con su email y su teléfono como contraseña, y al entrar tienen que cambiarla.</p></div>';
				return;
			}
		}

		// Paso 2: vista previa.
		if ( ! empty( $_FILES['tk_csv']['tmp_name'] ) && check_admin_referer( 'tk_import_subir' ) ) {
			$filas = self::parse( $_FILES['tk_csv']['tmp_name'] );
			if ( is_wp_error( $filas ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html( $filas->get_error_message() ) . '</p></div>';
			} else {
				set_transient( $clave, $filas, HOUR_IN_SECONDS );
				$n_soc = count( array_filter( $filas, function ( $r ) { return $r['socio'] && ! $r['errores']; } ) );
				$n_sin = count( array_filter( $filas, function ( $r ) { return ! $r['socio'] && ! $r['errores']; } ) );
				$n_err = count( array_filter( $filas, function ( $r ) { return (bool) $r['errores']; } ) );
				$total = array_sum( array_map( function ( $r ) { return $r['errores'] ? 0 : $r['saldo_c']; }, $filas ) );
				echo '<h2>Vista previa</h2><p>Todavía no se ha guardado nada.</p>';
				echo '<p><strong>' . $n_soc . '</strong> socios · <strong>' . $n_sin . '</strong> pulseras sin asignar · <strong>' . $n_err . '</strong> filas con errores (se omitirán) · Saldo total: <strong>' . esc_html( tk_fmt( $total ) ) . ' €</strong></p>';
				echo '<form method="post">';
				wp_nonce_field( 'tk_import_ok' );
				submit_button( 'Importar ' . ( $n_soc + $n_sin ) . ' filas', 'primary', 'tk_import_ok', false );
				echo ' <a class="button" href="' . esc_url( admin_url( 'admin.php?page=tk-importar' ) ) . '">Cancelar</a></form><br>';
				echo '<table class="widefat striped"><thead><tr><th>Línea</th><th>Pulsera/UUID</th><th>Tipo</th><th>Saldo</th><th>Email</th><th>Nombre</th><th>Apellidos</th><th>Teléfono</th><th>Qué se hará</th></tr></thead><tbody>';
				foreach ( $filas as $r ) {
					$st = $r['errores'] ? ' style="background:#fcf0f1"' : '';
					echo '<tr' . $st . '><td>' . (int) $r['linea'] . '</td><td><code>' . esc_html( $r['uid'] ) . '</code></td><td>' . ( $r['socio'] ? 'Socio' : ( '' === $r['tipo'] ? 'Sin asignar' : esc_html( $r['tipo'] ) ) ) . '</td>';
					echo '<td>' . esc_html( tk_fmt( $r['saldo_c'] ) ) . '</td><td>' . esc_html( $r['email'] ) . '</td><td>' . esc_html( $r['nombre'] ) . '</td><td>' . esc_html( $r['apellidos'] ) . '</td><td>' . esc_html( $r['telefono'] ) . '</td>';
					echo '<td>' . esc_html( $r['errores'] ? 'Se omite: ' . implode( ', ', $r['errores'] ) : $r['accion'] ) . '</td></tr>';
				}
				echo '</tbody></table></div>';
				return;
			}
		}

		// Paso 1: subir el archivo.
		TK_Acceso::bloque_admin();
		echo '<hr><h2>Importar listado</h2>';
		echo '<p>Sube el listado en <strong>CSV</strong> (en Excel: Archivo → Guardar como → «CSV UTF-8»). La primera fila debe tener los títulos de las columnas:</p>';
		echo '<p><code>Código pulsera/UUID · Tipo/estado · Saldo · Email · Nombre · Apellidos · Teléfono</code></p>';
		echo '<ul style="list-style:disc;margin-left:2em"><li><strong>Tipo/estado = associated</strong>: se crea (o actualiza) el usuario con rol <em>Socio</em> por su email, se le vincula la pulsera y se carga su saldo.</li>';
		echo '<li><strong>Tipo/estado vacío</strong>: pulsera sin asignar. Si tiene saldo, se crea una cuenta «Pulsera …» con ese saldo para que se pueda usar.</li>';
		echo '<li>Saldo en euros. Se carga una sola vez por pulsera: repetir la importación no lo duplica.</li>';
		echo '<li>Antes de guardar verás una vista previa con lo que se hará en cada fila.</li></ul>';
		echo '<form method="post" enctype="multipart/form-data">';
		wp_nonce_field( 'tk_import_subir' );
		echo '<p><input type="file" name="tk_csv" accept=".csv,text/csv" required> ';
		submit_button( 'Ver vista previa', 'primary', 'submit', false );
		echo '</p></form></div>';
	}
}
