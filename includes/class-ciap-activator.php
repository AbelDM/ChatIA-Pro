<?php
/**
 * Activador, desactivador, migrador de esquema y cargador de datos semilla de ChatIA Pro.
 *
 * @package ChatIAPro
 */

declare(strict_types=1);

namespace ChatIAPro;

defined( 'ABSPATH' ) || exit;

/**
 * Class Activator
 */
final class Activator {

	/**
	 * Ejecuta la activación del plugin (sitio único o red Multisite).
	 *
	 * @param bool $network_wide Verdadero si se activa para toda la red Multisite.
	 * @return void
	 */
	public static function activate( bool $network_wide = false ): void {
		global $wp_version;

		if ( version_compare( PHP_VERSION, CIAP_MIN_PHP, '<' ) || version_compare( (string) $wp_version, CIAP_MIN_WP, '<' ) ) {
			deactivate_plugins( CIAP_PLUGIN_BASENAME );
			wp_die(
				sprintf(
					/* translators: 1: Minimum PHP version, 2: Minimum WordPress version. */
					esc_html__( 'ChatIA Pro requiere PHP %1$s+ y WordPress %2$s+ para activarse.', 'chatiapro' ),
					esc_html( CIAP_MIN_PHP ),
					esc_html( CIAP_MIN_WP )
				),
				esc_html__( 'Requisitos no cumplidos', 'chatiapro' ),
				[ 'back_link' => true ]
			);
		}

		if ( is_multisite() && $network_wide ) {
			$site_ids = get_sites(
				[
					'fields' => 'ids',
					'number' => 0,
				]
			);

			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::activate_single_site();
				restore_current_blog();
			}
		} else {
			self::activate_single_site();
		}
	}

	/**
	 * Ejecuta la limpieza temporal al desactivar el plugin (sin borrar datos).
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'ciap_daily_log_cleanup' );
		delete_site_transient( 'ciap_github_update_info' );
	}

	/**
	 * Verifica si la versión de la base de datos cambió y actualiza tablas automáticamente.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		$installed_version = (string) get_option( 'ciap_db_version', '' );

		if ( $installed_version !== CIAP_DB_VERSION ) {
			self::create_tables();
			self::init_default_options();
			update_option( 'ciap_db_version', CIAP_DB_VERSION, false );
		}

		// Migrar modelos Gemini obsoletos (que devuelven 404 en Google AI Studio) a gemini-3.5-flash-lite.
		$settings = get_option( 'ciap_settings', null );
		if ( is_array( $settings ) && isset( $settings['ai_model'] ) ) {
			$obsolete_models = [ 'gemini-2.0-flash', 'gemini-2.5-flash', 'gemini-2.0-flash-lite' ];
			if ( in_array( (string) $settings['ai_model'], $obsolete_models, true ) ) {
				$settings['ai_model'] = 'gemini-3.5-flash-lite';
				update_option( 'ciap_settings', $settings, false );
			}
		}
	}

	/**
	 * Inicializa tablas, opciones por defecto, datos semilla y cron para un sitio.
	 *
	 * @return void
	 */
	private static function activate_single_site(): void {
		self::create_tables();
		self::init_default_options();
		self::seed_knowledge();
		self::schedule_events();

		update_option( 'ciap_db_version', CIAP_DB_VERSION, false );
	}

	/**
	 * Crea o actualiza las tablas SQL personalizadas mediante dbDelta().
	 *
	 * Tablas creadas:
	 * - `{prefix}ciap_knowledge`: Base documental manual y contenido indexado de WordPress.
	 * - `{prefix}ciap_logs`: Analítica local anonimizada de consultas.
	 *
	 * @return void
	 */
	public static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$knowledge_table = $wpdb->prefix . 'ciap_knowledge';
		$logs_table      = $wpdb->prefix . 'ciap_logs';

		$sql_knowledge = "CREATE TABLE {$knowledge_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			title VARCHAR(255) NOT NULL,
			category VARCHAR(100) NOT NULL DEFAULT 'Institucional INFANT',
			content LONGTEXT NOT NULL,
			citation VARCHAR(255) NOT NULL DEFAULT '',
			author_entity VARCHAR(200) NOT NULL DEFAULT '',
			doc_year VARCHAR(20) NOT NULL DEFAULT '',
			doc_status VARCHAR(50) NOT NULL DEFAULT '',
			reference_url VARCHAR(500) NOT NULL DEFAULT '',
			keywords TEXT NOT NULL,
			source VARCHAR(20) NOT NULL DEFAULT 'manual',
			post_id BIGINT(20) UNSIGNED NULL DEFAULT NULL,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_category (category),
			KEY idx_source (source),
			KEY idx_doc_status (doc_status),
			KEY idx_doc_year (doc_year),
			KEY idx_is_active (is_active),
			UNIQUE KEY uniq_post_id (post_id)
		) {$charset_collate};";

		$sql_logs = "CREATE TABLE {$logs_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			question TEXT NOT NULL,
			mode_used VARCHAR(20) NOT NULL DEFAULT 'local',
			provider VARCHAR(30) NOT NULL DEFAULT '',
			detected_category VARCHAR(100) NOT NULL DEFAULT '',
			matched_docs SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
			response_time_ms INT(10) UNSIGNED NOT NULL DEFAULT 0,
			user_hash CHAR(64) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_created_at (created_at),
			KEY idx_mode_used (mode_used),
			KEY idx_category (detected_category)
		) {$charset_collate};";

		dbDelta( $sql_knowledge );
		dbDelta( $sql_logs );
	}

	/**
	 * Devuelve el catálogo estándar de tipos de documento / categorías.
	 *
	 * @return array<int, string>
	 */
	public static function get_categories(): array {
		return [
			'Institucional INFANT',
			'Instrumento Jurídico Internacional',
			'Instrumento Jurídico Nacional',
			'Proyecto de Ley',
			'Dictamen Legislativo',
			'Investigación / Informe',
			'Tesis',
			'Noticia / Actualidad',
			'Proyectos y Campañas',
			'Contacto y Denuncias',
			'Contenido Web',
		];
	}

	/**
	 * Devuelve el catálogo estándar de estados documentales / normativos.
	 *
	 * @return array<int, string>
	 */
	public static function get_statuses(): array {
		return [
			'Vigente',
			'En trámite',
			'Aprobado',
			'Archivado',
			'Publicado',
			'Derogado',
		];
	}

	/**
	 * Devuelve la configuración inicial por defecto de ChatIA Pro.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_options(): array {
		$default_system_prompt = implode(
			"\n",
			[
				'Eres el asistente documental oficial de INFANT Perú (Instituto de Formación para Adolescentes y Niños Trabajadores) especializado en infancia, adolescencia, derechos de niñas, niños y adolescentes, instrumentos jurídicos nacionales e internacionales, proyectos de ley, dictámenes, investigaciones, tesis y contenido público del sitio web.',
				'Reglas estrictas de precisión:',
				'1. Responde EXCLUSIVAMENTE con base en los fragmentos documentales proporcionados en el contexto.',
				'2. NUNCA inventes números de ley, artículos, proyectos de ley, dictámenes, autores, cifras, fechas ni URLs.',
				'3. Diferencia claramente entre normas vigentes (leyes, tratados, decretos) e iniciativas en trámite (proyectos de ley o dictámenes) indicando su estado y año cuando figuren en el contexto.',
				'4. Cita siempre la referencia o fuente exacta al final de cada punto relevante.',
				'5. Si la información solicitada no se encuentra en el contexto proporcionado, indícalo con total transparencia y sugiere escribir a comunicacion@infant.org.pe para orientación directa.',
				'6. Mantén un tono claro, respetuoso, empático y en español.',
			]
		);

		return [
			// Pestaña 1: General y Apariencia.
			'widget_enabled'         => true,
			'bubble_enabled'         => true,
			'bubble_text'            => '¿Tienes alguna duda?',
			'bubble_hide_mobile'     => false,
			'assistant_name'         => 'Asistente INFANT',
			'assistant_subtitle'     => 'Orientación documental sobre infancia y adolescencia',
			'welcome_message'        => '¡Hola! Soy el asistente de INFANT Perú. Puedo ayudarte con información institucional, instrumentos jurídicos sobre infancia y adolescencia, proyectos de ley, investigaciones, tesis y noticias del sitio. ¿En qué te ayudo hoy?',
			'primary_color'          => '#0F5C4D',
			'secondary_color'        => '#1B7A68',
			'position'               => 'bottom-right',
			'disclaimer_text'        => 'Orientación informativa basada en el repositorio documental. No sustituye asesoría legal personalizada.',
			'contact_email'          => 'comunicacion@infant.org.pe',
			'quick_replies'          => [
				'¿Qué es INFANT Perú?',
				'Instrumentos jurídicos sobre infancia',
				'Ley N° 30403 contra el castigo físico',
				'¿Cómo contactar o denunciar?',
			],
			'keep_data_on_uninstall' => false,

			// Pestaña 2: Motor IA y APIs.
			'engine_mode'            => 'local',
			'ai_provider'            => 'gemini',
			'api_key_encrypted'      => '',
			'ai_model'               => 'gemini-3.5-flash-lite',
			'custom_endpoint'        => '',
			'temperature'            => 0.2,
			'max_tokens'             => 750,
			'rag_top_k'              => 4,
			'system_prompt'          => $default_system_prompt,

			// Pestaña 4: Indexador Web (Auto-Sync).
			'auto_sync_enabled'      => true,
			'indexed_post_types'     => [ 'post', 'page' ],
			'index_batch_size'       => 25,

			// Seguridad y Analítica Local.
			'rate_limit_per_min'     => 15,
			'rate_limit_per_hour'    => 60,
			'log_retention_days'     => 90,
		];
	}

	/**
	 * Crea o fusiona las opciones por defecto sin sobrescribir configuraciones existentes.
	 *
	 * @return void
	 */
	private static function init_default_options(): void {
		$defaults = self::get_default_options();
		$current  = get_option( 'ciap_settings', null );

		if ( ! is_array( $current ) ) {
			add_option( 'ciap_settings', $defaults, '', 'no' );
			return;
		}

		$merged = array_merge( $defaults, $current );
		update_option( 'ciap_settings', $merged, false );
	}

	/**
	 * Inserta los registros semilla desde `data/seed-knowledge.json` si la tabla está vacía.
	 *
	 * @return int Cantidad de registros insertados.
	 */
	public static function seed_knowledge(): int {
		global $wpdb;

		$table = $wpdb->prefix . 'ciap_knowledge';

		// Verificar si ya existen registros para evitar duplicados al reactivar.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$existing_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" );
		if ( $existing_count > 0 ) {
			return 0;
		}

		$seed_file = CIAP_PLUGIN_DIR . 'data/seed-knowledge.json';
		if ( ! is_readable( $seed_file ) ) {
			return 0;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$raw_json = file_get_contents( $seed_file );
		if ( false === $raw_json || '' === trim( $raw_json ) ) {
			return 0;
		}

		$items = json_decode( $raw_json, true );
		if ( ! is_array( $items ) ) {
			return 0;
		}

		$inserted = 0;
		$now      = current_time( 'mysql' );

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['title'] ) || empty( $item['content'] ) ) {
				continue;
			}

			$source = isset( $item['source'] ) && in_array( $item['source'], [ 'manual', 'wp_auto' ], true )
				? $item['source']
				: 'manual';

			$data = [
				'title'         => sanitize_text_field( (string) $item['title'] ),
				'category'      => sanitize_text_field( (string) ( $item['category'] ?? 'Institucional INFANT' ) ),
				'content'       => wp_kses_post( (string) $item['content'] ),
				'citation'      => sanitize_text_field( (string) ( $item['citation'] ?? '' ) ),
				'author_entity' => sanitize_text_field( (string) ( $item['author_entity'] ?? '' ) ),
				'doc_year'      => sanitize_text_field( (string) ( $item['doc_year'] ?? '' ) ),
				'doc_status'    => sanitize_text_field( (string) ( $item['doc_status'] ?? '' ) ),
				'reference_url' => esc_url_raw( (string) ( $item['reference_url'] ?? '' ) ),
				'keywords'      => sanitize_textarea_field( (string) ( $item['keywords'] ?? '' ) ),
				'source'        => $source,
				'post_id'       => null,
				'is_active'     => 1,
				'created_at'    => $now,
				'updated_at'    => $now,
			];

			$formats = [
				'%s', // title.
				'%s', // category.
				'%s', // content.
				'%s', // citation.
				'%s', // author_entity.
				'%s', // doc_year.
				'%s', // doc_status.
				'%s', // reference_url.
				'%s', // keywords.
				'%s', // source.
				null, // post_id (NULL).
				'%d', // is_active.
				'%s', // created_at.
				'%s', // updated_at.
			];

			// Remover post_id cuando es null para que MySQL asigne NULL limpio con $wpdb->insert.
			unset( $data['post_id'] );
			array_splice( $formats, 10, 1 );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$result = $wpdb->insert( $table, $data, $formats );
			if ( false !== $result ) {
				++$inserted;
			}
		}

		if ( $inserted > 0 ) {
			update_option( 'ciap_seed_loaded', $inserted, false );
		}

		return $inserted;
	}

	/**
	 * Programa la tarea diaria de limpieza automática de logs antiguos.
	 *
	 * @return void
	 */
	private static function schedule_events(): void {
		if ( ! wp_next_scheduled( 'ciap_daily_log_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ciap_daily_log_cleanup' );
		}
	}
}
