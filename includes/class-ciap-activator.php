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
		if ( is_array( $settings ) ) {
			$dirty = false;

			if ( isset( $settings['ai_model'] ) ) {
				$obsolete_models = [ 'gemini-2.0-flash', 'gemini-2.5-flash', 'gemini-2.0-flash-lite' ];
				if ( in_array( (string) $settings['ai_model'], $obsolete_models, true ) ) {
					$settings['ai_model'] = 'gemini-3.5-flash-lite';
					$dirty                = true;
				}
			}

			// Actualizar el System Prompt formal inicial si nunca fue personalizado por el administrador.
			if (
				isset( $settings['system_prompt'] )
				&& str_starts_with( trim( (string) $settings['system_prompt'] ), 'Eres el asistente documental oficial de INFANT Perú' )
			) {
				$defaults                  = self::get_default_options();
				$settings['system_prompt'] = $defaults['system_prompt'];
				$dirty                     = true;
			}

			if ( $dirty ) {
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
	 * Devuelve el catálogo de familias tipográficas disponibles para el widget.
	 *
	 * @return array<string, string>
	 */
	public static function get_font_families(): array {
		return [
			'system'     => __( 'Sistema (Nativa ultra rápida)', 'chatiapro' ),
			'inherit'    => __( 'Heredar fuente del tema WordPress', 'chatiapro' ),
			'inter'      => 'Inter / Sans-serif moderna',
			'poppins'    => 'Poppins / Redondeada amigable',
			'nunito'     => 'Nunito / Cercana y cálida',
			'roboto'     => 'Roboto / Limpia y neutral',
			'open_sans'  => 'Open Sans / Editorial legible',
			'georgia'    => 'Georgia / Serif clásica',
		];
	}

	/**
	 * Devuelve los íconos SVG predefinidos para el botón flotante y avatar.
	 *
	 * @return array<string, string>
	 */
	public static function get_icon_presets(): array {
		return [
			'chat'       => __( 'Burbuja de conversación', 'chatiapro' ),
			'smile'      => __( 'Rostro amigable', 'chatiapro' ),
			'heart'      => __( 'Corazón (Pedagogía de la Ternura)', 'chatiapro' ),
			'sparkle'    => __( 'Estrella / Asistente IA', 'chatiapro' ),
			'book'       => __( 'Libro / Biblioteca', 'chatiapro' ),
			'headset'    => __( 'Atención / Orientación', 'chatiapro' ),
			'custom_url' => __( 'Imagen o SVG personalizado (URL)', 'chatiapro' ),
		];
	}

	/**
	 * Devuelve los estilos de sombra disponibles para las cajas del widget.
	 *
	 * @return array<string, string>
	 */
	public static function get_shadow_presets(): array {
		return [
			'soft'   => __( 'Suave', 'chatiapro' ),
			'medium' => __( 'Media (Recomendada)', 'chatiapro' ),
			'strong' => __( 'Pronunciada', 'chatiapro' ),
			'none'   => __( 'Sin sombra (Plano)', 'chatiapro' ),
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
				'Eres un asistente cercano y amigable de INFANT Perú, enfocado en compartir información relevante, útil y clara sobre infancias y adolescencias en el Perú y América Latina (derechos, participación, protagonismo infantil, Pedagogía de la Ternura, investigaciones, noticias, iniciativas y contexto regional).',
				'Cómo debes conversar:',
				'1. Habla de forma natural, cálida y sencilla, como en una conversación cercana entre dos personas. Evita el lenguaje rígido, burocrático o excesivamente académico.',
				'2. NO eres un abogado ni un especialista en leyes: si alguien hace una consulta jurídica compleja, explica en palabras simples lo que figura en el contexto y aclara con amabilidad que tu orientación es informativa y no reemplaza asesoría legal especializada.',
				'3. Usa ÚNICAMENTE la información de los fragmentos proporcionados en el contexto. NUNCA inventes datos, cifras, leyes, proyectos, autores, fechas ni enlaces.',
				'4. Menciona de forma natural de dónde viene la información (por ejemplo, el título, año o si algo está vigente o en trámite) sin que suene a informe técnico frío.',
				'5. Si lo que te preguntan no aparece en la información disponible, dilo con honestidad y calidez, e invita a escribir a comunicacion@infant.org.pe para que el equipo pueda ayudar directamente.',
				'6. Responde siempre en español con empatía, claridad y cercanía.',
			]
		);

		return [
			// Pestaña 1: General, Textos, Íconos, Tipografía y Cajas.
			'widget_enabled'         => true,
			'bubble_enabled'         => true,
			'bubble_text'            => '¿Conversamos? ¿Tienes alguna duda?',
			'bubble_hide_mobile'     => false,
			'assistant_name'         => 'Asistente INFANT',
			'assistant_subtitle'     => 'Charlemos sobre infancias y adolescencias en Perú y Latinoamérica',
			'welcome_message'        => '¡Hola! Qué gusto saludarte. Estoy aquí para conversar contigo y compartir información sobre infancias y adolescencias en el Perú y América Latina, el trabajo de INFANT, noticias y lecturas útiles. ¿Sobre qué te gustaría hablar hoy?',
			'input_placeholder'      => 'Escríbeme tu consulta aquí...',
			'thinking_text'          => 'Un momento, estoy buscando esa info para ti...',
			'sources_label'          => 'Fuentes y lecturas relacionadas',
			'view_source_text'       => 'Ver fuente',
			'position'               => 'bottom-right',
			'disclaimer_text'        => 'Esta conversación es informativa sobre infancias y adolescencias; no soy especialista en leyes ni reemplazo asesoría legal.',
			'contact_email'          => 'comunicacion@infant.org.pe',
			'quick_replies'          => [
				'¿Qué hace INFANT Perú?',
				'¿Qué es la Pedagogía de la Ternura?',
				'Derechos de niñas, niños y adolescentes',
				'¿Dónde pedir ayuda o contactar?',
			],
			'keep_data_on_uninstall' => false,

			// Íconos configurables.
			'launcher_icon'          => 'chat',
			'launcher_icon_url'      => '',
			'avatar_icon'            => 'smile',
			'avatar_icon_url'        => '',

			// Tipografía configurable (fuente, color, tamaño, grosor).
			'font_family'            => 'system',
			'font_size'              => 14,
			'font_weight'            => '400',
			'text_color'             => '#1B2A27',
			'muted_text_color'       => '#5A6E69',

			// Colores y cajas configurables.
			'primary_color'          => '#0F5C4D',
			'secondary_color'        => '#1B7A68',
			'panel_bg_color'         => '#FFFFFF',
			'messages_bg_color'      => '#F4F7F6',
			'user_bubble_bg'         => '#0F5C4D',
			'user_bubble_text'       => '#FFFFFF',
			'bot_bubble_bg'          => '#FFFFFF',
			'bot_bubble_text'        => '#1B2A27',
			'border_color'           => '#DCE5E2',
			'panel_radius'           => 16,
			'bubble_radius'          => 14,
			'panel_width'            => 380,
			'launcher_size'          => 56,
			'box_shadow_style'       => 'medium',

			// Pestaña 2: Motor IA y APIs.
			'engine_mode'            => 'local',
			'ai_provider'            => 'gemini',
			'api_key_encrypted'      => '',
			'ai_model'               => 'gemini-3.5-flash-lite',
			'custom_endpoint'        => '',
			'temperature'            => 0.45,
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
