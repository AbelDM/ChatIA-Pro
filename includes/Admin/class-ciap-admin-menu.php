<?php
/**
 * Controlador del panel de administración de ChatIA Pro (5 pestañas, CRUD, Import/Export y AJAX).
 *
 * Todas las acciones validan `current_user_can( 'manage_options' )` y nonces de WordPress.
 *
 * @package ChatIAPro\Admin
 */

declare(strict_types=1);

namespace ChatIAPro\Admin;

use ChatIAPro\Activator;
use ChatIAPro\Database\KnowledgeRepo;
use ChatIAPro\Database\LogsRepo;
use ChatIAPro\Engine\AiClient;
use ChatIAPro\Engine\WpIndexer;
use ChatIAPro\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Class AdminMenu
 */
final class AdminMenu {

	/**
	 * Slug de la página principal en wp-admin.
	 */
	public const PAGE_SLUG = 'chatiapro';

	/**
	 * Hook suffix asignado por WordPress al registrar el menú.
	 *
	 * @var string
	 */
	private string $hook_suffix = '';

	/**
	 * Registra menú, assets, handlers `admin_post_*` y acciones AJAX.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'admin_menu', [ $this, 'register_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );

		// Acciones POST de formularios del panel.
		add_action( 'admin_post_ciap_save_general', [ $this, 'handle_save_general' ] );
		add_action( 'admin_post_ciap_save_ai', [ $this, 'handle_save_ai' ] );
		add_action( 'admin_post_ciap_save_indexer', [ $this, 'handle_save_indexer' ] );
		add_action( 'admin_post_ciap_save_doc', [ $this, 'handle_save_doc' ] );
		add_action( 'admin_post_ciap_delete_doc', [ $this, 'handle_delete_doc' ] );
		add_action( 'admin_post_ciap_import_docs', [ $this, 'handle_import_docs' ] );
		add_action( 'admin_post_ciap_export_docs', [ $this, 'handle_export_docs' ] );
		add_action( 'admin_post_ciap_save_logs_settings', [ $this, 'handle_save_logs_settings' ] );
		add_action( 'admin_post_ciap_purge_logs', [ $this, 'handle_purge_logs' ] );
		add_action( 'admin_post_ciap_export_logs', [ $this, 'handle_export_logs' ] );

		// Acciones AJAX del panel.
		add_action( 'wp_ajax_ciap_test_ai_connection', [ $this, 'ajax_test_ai_connection' ] );
		add_action( 'wp_ajax_ciap_reindex_batch', [ $this, 'ajax_reindex_batch' ] );
	}

	/**
	 * Registra el elemento de menú en el escritorio de WordPress.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		$this->hook_suffix = (string) add_menu_page(
			__( 'ChatIA Pro', 'chatiapro' ),
			__( 'ChatIA Pro', 'chatiapro' ),
			'manage_options',
			self::PAGE_SLUG,
			[ $this, 'render_page' ],
			'dashicons-format-chat',
			58
		);
	}

	/**
	 * Encola los estilos y scripts de administración únicamente en la página de ChatIA Pro.
	 *
	 * @param string $hook Hook actual de wp-admin.
	 * @return void
	 */
	public function enqueue_assets( string $hook ): void {
		if ( '' === $this->hook_suffix || $hook !== $this->hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'ciap-admin',
			CIAP_PLUGIN_URL . 'assets/css/chatiapro-admin.css',
			[],
			CIAP_VERSION
		);

		wp_enqueue_script(
			'ciap-admin',
			CIAP_PLUGIN_URL . 'assets/js/chatiapro-admin.js',
			[],
			CIAP_VERSION,
			true
		);

		wp_localize_script(
			'ciap-admin',
			'ciapAdmin',
			[
				'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
				'nonce'             => wp_create_nonce( 'ciap_admin_nonce' ),
				'recommendedModels' => AiClient::get_recommended_models(),
				'i18n'              => [
					'testing'         => __( 'Probando conexión con el proveedor de IA...', 'chatiapro' ),
					'testFailed'      => __( 'Error al ejecutar la prueba de conexión.', 'chatiapro' ),
					'reindexing'      => __( 'Reindexando contenido del sitio...', 'chatiapro' ),
					'reindexDone'     => __( 'Reindexación completada correctamente.', 'chatiapro' ),
					'reindexError'    => __( 'Ocurrió un error durante la reindexación por lotes.', 'chatiapro' ),
					'confirmDelete'   => __( '¿Seguro que deseas eliminar este documento de la base de conocimiento?', 'chatiapro' ),
					'confirmPurgeLog' => __( '¿Seguro que deseas vaciar todo el historial local de consultas?', 'chatiapro' ),
				],
			]
		);
	}

	/**
	 * Renderiza la página principal con sus 5 pestañas.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos suficientes para acceder a esta página.', 'chatiapro' ) );
		}

		$allowed_tabs = [ 'general', 'ai', 'knowledge', 'indexer', 'logs' ];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( (string) wp_unslash( $_GET['tab'] ) ) : 'general';
		if ( ! in_array( $active_tab, $allowed_tabs, true ) ) {
			$active_tab = 'general';
		}

		$settings       = $this->get_settings();
		$knowledge_repo = new KnowledgeRepo();
		$logs_repo      = new LogsRepo();

		require CIAP_PLUGIN_DIR . 'includes/Admin/views/view-wrapper.php';
	}

	/**
	 * Guarda la pestaña 1: General y Apariencia (incluyendo configuración de la burbuja).
	 *
	 * @return void
	 */
	public function handle_save_general(): void {
		$this->assert_admin_post( 'ciap_save_general_nonce', 'ciap_save_general_action' );

		$settings = $this->get_settings();
		$fonts    = array_keys( Activator::get_font_families() );
		$icons    = array_keys( Activator::get_icon_presets() );
		$shadows  = array_keys( Activator::get_shadow_presets() );
		$weights  = [ '400', '500', '600', '700' ];

		// phpcs:disable WordPress.Security.NonceVerification.Missing
		// Widget y burbuja.
		$settings['widget_enabled']     = ! empty( $_POST['widget_enabled'] );
		$settings['bubble_enabled']     = ! empty( $_POST['bubble_enabled'] );
		$settings['bubble_text']        = mb_substr( sanitize_text_field( wp_unslash( (string) ( $_POST['bubble_text'] ?? '¿Tienes alguna duda?' ) ) ), 0, 80 );
		$settings['bubble_hide_mobile'] = ! empty( $_POST['bubble_hide_mobile'] );
		$position                       = sanitize_key( wp_unslash( (string) ( $_POST['position'] ?? 'bottom-right' ) ) );
		$settings['position']           = in_array( $position, [ 'bottom-right', 'bottom-left' ], true ) ? $position : 'bottom-right';

		// Textos configurables.
		$settings['assistant_name']     = mb_substr( sanitize_text_field( wp_unslash( (string) ( $_POST['assistant_name'] ?? 'Asistente INFANT' ) ) ), 0, 80 );
		$settings['assistant_subtitle'] = mb_substr( sanitize_text_field( wp_unslash( (string) ( $_POST['assistant_subtitle'] ?? '' ) ) ), 0, 120 );
		$settings['welcome_message']    = sanitize_textarea_field( wp_unslash( (string) ( $_POST['welcome_message'] ?? '' ) ) );
		$settings['input_placeholder']  = mb_substr( sanitize_text_field( wp_unslash( (string) ( $_POST['input_placeholder'] ?? 'Escríbeme tu consulta aquí...' ) ) ), 0, 120 );
		$settings['thinking_text']      = mb_substr( sanitize_text_field( wp_unslash( (string) ( $_POST['thinking_text'] ?? 'Un momento, estoy buscando esa info para ti...' ) ) ), 0, 120 );
		$settings['sources_label']      = mb_substr( sanitize_text_field( wp_unslash( (string) ( $_POST['sources_label'] ?? 'Fuentes y lecturas relacionadas' ) ) ), 0, 80 );
		$settings['view_source_text']   = mb_substr( sanitize_text_field( wp_unslash( (string) ( $_POST['view_source_text'] ?? 'Ver fuente' ) ) ), 0, 50 );
		$settings['disclaimer_text']    = sanitize_textarea_field( wp_unslash( (string) ( $_POST['disclaimer_text'] ?? '' ) ) );
		$settings['contact_email']      = sanitize_email( wp_unslash( (string) ( $_POST['contact_email'] ?? 'comunicacion@infant.org.pe' ) ) ) ?: 'comunicacion@infant.org.pe';

		// Íconos configurables.
		$launcher_icon                 = sanitize_key( wp_unslash( (string) ( $_POST['launcher_icon'] ?? 'chat' ) ) );
		$avatar_icon                   = sanitize_key( wp_unslash( (string) ( $_POST['avatar_icon'] ?? 'smile' ) ) );
		$settings['launcher_icon']     = in_array( $launcher_icon, $icons, true ) ? $launcher_icon : 'chat';
		$settings['launcher_icon_url'] = esc_url_raw( wp_unslash( (string) ( $_POST['launcher_icon_url'] ?? '' ) ) );
		$settings['avatar_icon']       = in_array( $avatar_icon, $icons, true ) ? $avatar_icon : 'smile';
		$settings['avatar_icon_url']   = esc_url_raw( wp_unslash( (string) ( $_POST['avatar_icon_url'] ?? '' ) ) );

		// Tipografía (fuente, tamaño, grosor, color).
		$font_family                  = sanitize_key( wp_unslash( (string) ( $_POST['font_family'] ?? 'system' ) ) );
		$font_weight                  = sanitize_text_field( wp_unslash( (string) ( $_POST['font_weight'] ?? '400' ) ) );
		$settings['font_family']      = in_array( $font_family, $fonts, true ) ? $font_family : 'system';
		$settings['font_size']        = max( 12, min( 20, (int) ( $_POST['font_size'] ?? 14 ) ) );
		$settings['font_weight']      = in_array( $font_weight, $weights, true ) ? $font_weight : '400';
		$settings['text_color']       = sanitize_hex_color( wp_unslash( (string) ( $_POST['text_color'] ?? '#1B2A27' ) ) ) ?: '#1B2A27';
		$settings['muted_text_color'] = sanitize_hex_color( wp_unslash( (string) ( $_POST['muted_text_color'] ?? '#5A6E69' ) ) ) ?: '#5A6E69';

		// Colores y dimensiones de cajas.
		$settings['primary_color']     = sanitize_hex_color( wp_unslash( (string) ( $_POST['primary_color'] ?? '#0F5C4D' ) ) ) ?: '#0F5C4D';
		$settings['secondary_color']   = sanitize_hex_color( wp_unslash( (string) ( $_POST['secondary_color'] ?? '#1B7A68' ) ) ) ?: '#1B7A68';
		$settings['panel_bg_color']    = sanitize_hex_color( wp_unslash( (string) ( $_POST['panel_bg_color'] ?? '#FFFFFF' ) ) ) ?: '#FFFFFF';
		$settings['messages_bg_color'] = sanitize_hex_color( wp_unslash( (string) ( $_POST['messages_bg_color'] ?? '#F4F7F6' ) ) ) ?: '#F4F7F6';
		$settings['user_bubble_bg']    = sanitize_hex_color( wp_unslash( (string) ( $_POST['user_bubble_bg'] ?? '#0F5C4D' ) ) ) ?: '#0F5C4D';
		$settings['user_bubble_text']  = sanitize_hex_color( wp_unslash( (string) ( $_POST['user_bubble_text'] ?? '#FFFFFF' ) ) ) ?: '#FFFFFF';
		$settings['bot_bubble_bg']     = sanitize_hex_color( wp_unslash( (string) ( $_POST['bot_bubble_bg'] ?? '#FFFFFF' ) ) ) ?: '#FFFFFF';
		$settings['bot_bubble_text']   = sanitize_hex_color( wp_unslash( (string) ( $_POST['bot_bubble_text'] ?? '#1B2A27' ) ) ) ?: '#1B2A27';
		$settings['border_color']      = sanitize_hex_color( wp_unslash( (string) ( $_POST['border_color'] ?? '#DCE5E2' ) ) ) ?: '#DCE5E2';
		$settings['panel_radius']      = max( 0, min( 28, (int) ( $_POST['panel_radius'] ?? 16 ) ) );
		$settings['bubble_radius']     = max( 4, min( 24, (int) ( $_POST['bubble_radius'] ?? 14 ) ) );
		$settings['panel_width']       = max( 320, min( 480, (int) ( $_POST['panel_width'] ?? 380 ) ) );
		$settings['launcher_size']     = max( 48, min( 72, (int) ( $_POST['launcher_size'] ?? 56 ) ) );
		$shadow_style                  = sanitize_key( wp_unslash( (string) ( $_POST['box_shadow_style'] ?? 'medium' ) ) );
		$settings['box_shadow_style']  = in_array( $shadow_style, $shadows, true ) ? $shadow_style : 'medium';

		$settings['keep_data_on_uninstall'] = ! empty( $_POST['keep_data_on_uninstall'] );

		$raw_replies = sanitize_textarea_field( wp_unslash( (string) ( $_POST['quick_replies'] ?? '' ) ) );
		$lines       = preg_split( '/\r\n|\r|\n/', $raw_replies ) ?: [];
		$chips       = [];
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' !== $line ) {
				$chips[] = mb_substr( $line, 0, 100 );
			}
		}
		$settings['quick_replies'] = array_slice( $chips, 0, 6 );
		// phpcs:enable

		update_option( 'ciap_settings', $settings, false );
		$this->redirect_with_notice( 'general', 'saved', __( 'Configuración general, textos, íconos, tipografía y cajas guardados correctamente.', 'chatiapro' ) );
	}

	/**
	 * Guarda la pestaña 2: Motor IA, API Key cifrada, System Prompt y Rate Limiting.
	 *
	 * @return void
	 */
	public function handle_save_ai(): void {
		$this->assert_admin_post( 'ciap_save_ai_nonce', 'ciap_save_ai_action' );

		$settings = $this->get_settings();

		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$mode     = sanitize_key( wp_unslash( (string) ( $_POST['engine_mode'] ?? 'local' ) ) );
		$provider = sanitize_key( wp_unslash( (string) ( $_POST['ai_provider'] ?? 'gemini' ) ) );

		$settings['engine_mode']     = in_array( $mode, [ 'local', 'ai_rag' ], true ) ? $mode : 'local';
		$settings['ai_provider']     = in_array( $provider, [ 'gemini', 'groq', 'custom' ], true ) ? $provider : 'gemini';
		$settings['ai_model']        = mb_substr( sanitize_text_field( wp_unslash( (string) ( $_POST['ai_model'] ?? 'gemini-3.5-flash-lite' ) ) ), 0, 120 );
		$settings['custom_endpoint'] = esc_url_raw( wp_unslash( (string) ( $_POST['custom_endpoint'] ?? '' ) ) );
		$settings['temperature']     = max( 0.0, min( 1.0, (float) ( $_POST['temperature'] ?? 0.2 ) ) );
		$settings['max_tokens']      = max( 100, min( 4096, (int) ( $_POST['max_tokens'] ?? 750 ) ) );
		$settings['rag_top_k']       = max( 1, min( 6, (int) ( $_POST['rag_top_k'] ?? 4 ) ) );
		$settings['system_prompt']   = sanitize_textarea_field( wp_unslash( (string) ( $_POST['system_prompt'] ?? '' ) ) );

		$settings['rate_limit_per_min']  = max( 1, min( 120, (int) ( $_POST['rate_limit_per_min'] ?? 15 ) ) );
		$settings['rate_limit_per_hour'] = max( $settings['rate_limit_per_min'], min( 1000, (int) ( $_POST['rate_limit_per_hour'] ?? 60 ) ) );

		$new_api_key = trim( (string) wp_unslash( $_POST['api_key'] ?? '' ) );
		if ( ! empty( $_POST['clear_api_key'] ) ) {
			$settings['api_key_encrypted'] = '';
		} elseif ( '' !== $new_api_key ) {
			$settings['api_key_encrypted'] = Crypto::encrypt( $new_api_key );
		}
		// phpcs:enable

		update_option( 'ciap_settings', $settings, false );
		$this->redirect_with_notice( 'ai', 'saved', __( 'Configuración del motor IA y seguridad guardada correctamente.', 'chatiapro' ) );
	}

	/**
	 * Guarda la pestaña 4: Configuración del Indexador Web (Auto-Sync).
	 *
	 * @return void
	 */
	public function handle_save_indexer(): void {
		$this->assert_admin_post( 'ciap_save_indexer_nonce', 'ciap_save_indexer_action' );

		$settings  = $this->get_settings();
		$available = array_keys( WpIndexer::get_indexable_post_types() );

		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$settings['auto_sync_enabled'] = ! empty( $_POST['auto_sync_enabled'] );
		$raw_types                     = isset( $_POST['indexed_post_types'] ) && is_array( $_POST['indexed_post_types'] )
			? array_map( 'sanitize_key', wp_unslash( $_POST['indexed_post_types'] ) )
			: [];
		$settings['indexed_post_types'] = array_values( array_intersect( $raw_types, $available ) );
		$settings['index_batch_size']   = max( 5, min( 100, (int) ( $_POST['index_batch_size'] ?? 25 ) ) );
		// phpcs:enable

		update_option( 'ciap_settings', $settings, false );
		$this->redirect_with_notice( 'indexer', 'saved', __( 'Preferencias del indexador web guardadas correctamente.', 'chatiapro' ) );
	}

	/**
	 * Crea o actualiza un registro documental en la Base de Conocimiento.
	 *
	 * @return void
	 */
	public function handle_save_doc(): void {
		$this->assert_admin_post( 'ciap_save_doc_nonce', 'ciap_save_doc_action' );

		$repo = new KnowledgeRepo();

		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$doc_id = isset( $_POST['doc_id'] ) ? (int) $_POST['doc_id'] : 0;
		$data   = [
			'title'         => wp_unslash( (string) ( $_POST['title'] ?? '' ) ),
			'category'      => wp_unslash( (string) ( $_POST['category'] ?? 'Institucional INFANT' ) ),
			'content'       => wp_unslash( (string) ( $_POST['content'] ?? '' ) ),
			'citation'      => wp_unslash( (string) ( $_POST['citation'] ?? '' ) ),
			'author_entity' => wp_unslash( (string) ( $_POST['author_entity'] ?? '' ) ),
			'doc_year'      => wp_unslash( (string) ( $_POST['doc_year'] ?? '' ) ),
			'doc_status'    => wp_unslash( (string) ( $_POST['doc_status'] ?? '' ) ),
			'reference_url' => wp_unslash( (string) ( $_POST['reference_url'] ?? '' ) ),
			'keywords'      => wp_unslash( (string) ( $_POST['keywords'] ?? '' ) ),
			'is_active'     => ! empty( $_POST['is_active'] ) ? 1 : 0,
			'source'        => 'manual',
		];
		// phpcs:enable

		if ( $doc_id > 0 ) {
			$existing = $repo->find( $doc_id );
			if ( is_array( $existing ) ) {
				$data['source']  = (string) ( $existing['source'] ?? 'manual' );
				$data['post_id'] = $existing['post_id'] ?? null;
			}
			$ok = $repo->update( $doc_id, $data );
			if ( $ok ) {
				$this->redirect_with_notice( 'knowledge', 'saved', __( 'Documento actualizado correctamente.', 'chatiapro' ) );
			}
		} else {
			$created_id = $repo->create( $data );
			if ( false !== $created_id ) {
				$this->redirect_with_notice( 'knowledge', 'saved', __( 'Documento agregado a la base de conocimiento.', 'chatiapro' ) );
			}
		}

		$this->redirect_with_notice( 'knowledge', 'error', __( 'No se pudo guardar el documento. Verifica que el título y el contenido no estén vacíos.', 'chatiapro' ) );
	}

	/**
	 * Elimina un documento de la base de conocimiento.
	 *
	 * @return void
	 */
	public function handle_delete_doc(): void {
		$this->assert_admin_post( 'ciap_delete_doc_nonce', 'ciap_delete_doc_action' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$doc_id = isset( $_POST['doc_id'] ) ? (int) $_POST['doc_id'] : 0;
		$repo   = new KnowledgeRepo();

		if ( $doc_id > 0 && $repo->delete( $doc_id ) ) {
			$this->redirect_with_notice( 'knowledge', 'saved', __( 'Documento eliminado correctamente.', 'chatiapro' ) );
		}

		$this->redirect_with_notice( 'knowledge', 'error', __( 'No se pudo eliminar el documento seleccionado.', 'chatiapro' ) );
	}

	/**
	 * Importa documentos en lote desde archivo JSON o CSV.
	 *
	 * @return void
	 */
	public function handle_import_docs(): void {
		$this->assert_admin_post( 'ciap_import_docs_nonce', 'ciap_import_docs_action' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( empty( $_FILES['import_file']['tmp_name'] ) || ! is_uploaded_file( (string) $_FILES['import_file']['tmp_name'] ) ) {
			$this->redirect_with_notice( 'knowledge', 'error', __( 'Selecciona un archivo JSON o CSV válido.', 'chatiapro' ) );
		}

		$tmp_path  = (string) $_FILES['import_file']['tmp_name'];
		$file_name = sanitize_file_name( (string) ( $_FILES['import_file']['name'] ?? '' ) );
		$file_size = (int) ( $_FILES['import_file']['size'] ?? 0 );
		$ext       = strtolower( pathinfo( $file_name, PATHINFO_EXTENSION ) );

		if ( $file_size <= 0 || $file_size > 5 * MB_IN_BYTES ) {
			$this->redirect_with_notice( 'knowledge', 'error', __( 'El archivo debe pesar menos de 5 MB.', 'chatiapro' ) );
		}

		if ( ! in_array( $ext, [ 'json', 'csv' ], true ) ) {
			$this->redirect_with_notice( 'knowledge', 'error', __( 'Formato no soportado. Solo se permiten archivos .json o .csv.', 'chatiapro' ) );
		}

		$rows = 'json' === $ext
			? $this->parse_json_import( $tmp_path )
			: $this->parse_csv_import( $tmp_path );

		if ( empty( $rows ) ) {
			$this->redirect_with_notice( 'knowledge', 'error', __( 'No se encontraron registros válidos en el archivo subido.', 'chatiapro' ) );
		}

		$repo   = new KnowledgeRepo();
		$result = $repo->import_batch( $rows );

		$message = sprintf(
			/* translators: 1: Inserted rows, 2: Skipped rows. */
			__( 'Importación completada: %1$d documentos agregados (%2$d omitidos).', 'chatiapro' ),
			$result['inserted'],
			$result['skipped']
		);

		$this->redirect_with_notice( 'knowledge', 'saved', $message );
	}

	/**
	 * Exporta la base de conocimiento en formato JSON o CSV.
	 *
	 * @return void
	 */
	public function handle_export_docs(): void {
		$this->assert_admin_post( 'ciap_export_docs_nonce', 'ciap_export_docs_action' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$format = isset( $_POST['format'] ) ? sanitize_key( wp_unslash( (string) $_POST['format'] ) ) : 'json';
		$source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( (string) $_POST['source'] ) ) : '';
		// phpcs:enable

		$repo = new KnowledgeRepo();
		$rows = $repo->export_all( in_array( $source, [ 'manual', 'wp_auto' ], true ) ? $source : null );
		$date = gmdate( 'Ymd-His' );

		if ( 'csv' === $format ) {
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="chatiapro-knowledge-' . $date . '.csv"' );

			$out = fopen( 'php://output', 'w' );
			if ( false !== $out ) {
				// BOM UTF-8 para compatibilidad directa con Microsoft Excel.
				fwrite( $out, "\xEF\xBB\xBF" );
				fputcsv( $out, [ 'title', 'category', 'content', 'citation', 'author_entity', 'doc_year', 'doc_status', 'reference_url', 'keywords', 'source', 'is_active' ] );
				foreach ( $rows as $row ) {
					fputcsv(
						$out,
						[
							$row['title'] ?? '',
							$row['category'] ?? '',
							$row['content'] ?? '',
							$row['citation'] ?? '',
							$row['author_entity'] ?? '',
							$row['doc_year'] ?? '',
							$row['doc_status'] ?? '',
							$row['reference_url'] ?? '',
							$row['keywords'] ?? '',
							$row['source'] ?? 'manual',
							$row['is_active'] ?? 1,
						]
					);
				}
				fclose( $out );
			}
			exit;
		}

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="chatiapro-knowledge-' . $date . '.json"' );
		echo wp_json_encode( $rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Guarda los días de retención automática de logs.
	 *
	 * @return void
	 */
	public function handle_save_logs_settings(): void {
		$this->assert_admin_post( 'ciap_logs_settings_nonce', 'ciap_logs_settings_action' );

		$settings = $this->get_settings();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$settings['log_retention_days'] = max( 7, min( 365, (int) ( $_POST['log_retention_days'] ?? 90 ) ) );

		update_option( 'ciap_settings', $settings, false );
		$this->redirect_with_notice( 'logs', 'saved', __( 'Política de retención de historial actualizada.', 'chatiapro' ) );
	}

	/**
	 * Vacía la tabla de logs locales.
	 *
	 * @return void
	 */
	public function handle_purge_logs(): void {
		$this->assert_admin_post( 'ciap_purge_logs_nonce', 'ciap_purge_logs_action' );

		$logs_repo = new LogsRepo();
		$deleted   = $logs_repo->purge_all();

		$this->redirect_with_notice(
			'logs',
			'saved',
			sprintf(
				/* translators: %d: Deleted rows count. */
				__( 'Historial limpiado (%d registros eliminados).', 'chatiapro' ),
				$deleted
			)
		);
	}

	/**
	 * Exporta el historial anonimizado de consultas en CSV.
	 *
	 * @return void
	 */
	public function handle_export_logs(): void {
		$this->assert_admin_post( 'ciap_export_logs_nonce', 'ciap_export_logs_action' );

		$logs_repo = new LogsRepo();
		$rows      = $logs_repo->export_all( 10000 );
		$date      = gmdate( 'Ymd-His' );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="chatiapro-logs-' . $date . '.csv"' );

		$out = fopen( 'php://output', 'w' );
		if ( false !== $out ) {
			fwrite( $out, "\xEF\xBB\xBF" );
			fputcsv( $out, [ 'id', 'created_at', 'question', 'mode_used', 'provider', 'detected_category', 'matched_docs', 'response_time_ms' ] );
			foreach ( $rows as $row ) {
				fputcsv(
					$out,
					[
						$row['id'] ?? '',
						$row['created_at'] ?? '',
						$row['question'] ?? '',
						$row['mode_used'] ?? '',
						$row['provider'] ?? '',
						$row['detected_category'] ?? '',
						$row['matched_docs'] ?? 0,
						$row['response_time_ms'] ?? 0,
					]
				);
			}
			fclose( $out );
		}
		exit;
	}

	/**
	 * AJAX: Prueba la conexión con el proveedor de IA seleccionado.
	 *
	 * @return void
	 */
	public function ajax_test_ai_connection(): void {
		check_ajax_referer( 'ciap_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permisos insuficientes.', 'chatiapro' ) ], 403 );
		}

		$settings = $this->get_settings();
		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( (string) $_POST['provider'] ) ) : (string) $settings['ai_provider'];
		$model    = isset( $_POST['model'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['model'] ) ) : (string) $settings['ai_model'];
		$endpoint = isset( $_POST['custom_endpoint'] ) ? esc_url_raw( wp_unslash( (string) $_POST['custom_endpoint'] ) ) : (string) $settings['custom_endpoint'];
		$raw_key  = isset( $_POST['api_key'] ) ? trim( (string) wp_unslash( $_POST['api_key'] ) ) : '';

		$api_key = '' !== $raw_key ? $raw_key : Crypto::decrypt( (string) ( $settings['api_key_encrypted'] ?? '' ) );

		$client = new AiClient();
		$result = $client->test_connection(
			[
				'provider'        => $provider,
				'api_key'         => $api_key,
				'model'           => $model,
				'custom_endpoint' => $endpoint,
			]
		);

		if ( $result['success'] ) {
			wp_send_json_success( $result );
		}

		wp_send_json_error( $result, 200 );
	}

	/**
	 * AJAX: Ejecuta un lote de reindexación del contenido público de WordPress.
	 *
	 * @return void
	 */
	public function ajax_reindex_batch(): void {
		check_ajax_referer( 'ciap_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permisos insuficientes.', 'chatiapro' ) ], 403 );
		}

		$settings   = $this->get_settings();
		$offset     = isset( $_POST['offset'] ) ? max( 0, (int) $_POST['offset'] ) : 0;
		$purge      = ! empty( $_POST['purge'] ) && 0 === $offset;
		$batch_size = max( 5, min( 100, (int) ( $settings['index_batch_size'] ?? 25 ) ) );

		$indexer = new WpIndexer();
		$result  = $indexer->reindex_batch( $offset, $batch_size, $purge );

		wp_send_json_success( $result );
	}

	/**
	 * Parsea un archivo JSON subido para importación en lote.
	 *
	 * @param string $path Ruta temporal del archivo.
	 * @return array<int, array<string, mixed>>
	 */
	private function parse_json_import( string $path ): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$content = file_get_contents( $path );
		if ( false === $content || '' === trim( $content ) ) {
			return [];
		}

		$decoded = json_decode( $content, true );
		if ( ! is_array( $decoded ) ) {
			return [];
		}

		// Soportar objeto raíz con clave `items` o arreglo directo.
		if ( isset( $decoded['items'] ) && is_array( $decoded['items'] ) ) {
			return $decoded['items'];
		}

		return array_values( $decoded );
	}

	/**
	 * Parsea un archivo CSV UTF-8 (con o sin BOM) para importación en lote.
	 *
	 * @param string $path Ruta temporal del archivo.
	 * @return array<int, array<string, mixed>>
	 */
	private function parse_csv_import( string $path ): array {
		$handle = fopen( $path, 'r' );
		if ( false === $handle ) {
			return [];
		}

		$headers = fgetcsv( $handle );
		if ( ! is_array( $headers ) || empty( $headers ) ) {
			fclose( $handle );
			return [];
		}

		// Limpiar BOM UTF-8 en la primera columna y normalizar nombres de encabezado.
		$headers[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $headers[0] ) ?? (string) $headers[0];
		$headers    = array_map( static fn( mixed $h ): string => strtolower( trim( (string) $h ) ), $headers );

		$rows = [];
		while ( ( $line = fgetcsv( $handle ) ) !== false ) {
			if ( empty( array_filter( $line, static fn( mixed $v ): bool => '' !== trim( (string) $v ) ) ) ) {
				continue;
			}

			$assoc = [];
			foreach ( $headers as $idx => $col ) {
				if ( '' !== $col ) {
					$assoc[ $col ] = isset( $line[ $idx ] ) ? (string) $line[ $idx ] : '';
				}
			}

			if ( ! empty( $assoc['title'] ) && ! empty( $assoc['content'] ) ) {
				$rows[] = $assoc;
			}
		}

		fclose( $handle );
		return $rows;
	}

	/**
	 * Valida permisos de administrador y nonce en peticiones `admin_post_*`.
	 *
	 * @param string $nonce_field  Nombre del campo nonce.
	 * @param string $nonce_action Acción del nonce.
	 * @return void
	 */
	private function assert_admin_post( string $nonce_field, string $nonce_action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos suficientes para realizar esta acción.', 'chatiapro' ) );
		}

		check_admin_referer( $nonce_action, $nonce_field );
	}

	/**
	 * Redirige a la pestaña indicada con un aviso temporal en transient por usuario.
	 *
	 * @param string $tab     Pestaña destino.
	 * @param string $type    'saved' | 'error'.
	 * @param string $message Mensaje legible para el administrador.
	 * @return void
	 */
	private function redirect_with_notice( string $tab, string $type, string $message ): void {
		set_transient(
			'ciap_admin_notice_' . get_current_user_id(),
			[
				'type'    => 'error' === $type ? 'error' : 'success',
				'message' => $message,
			],
			30
		);

		wp_safe_redirect(
			add_query_arg(
				[
					'page' => self::PAGE_SLUG,
					'tab'  => $tab,
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Devuelve la configuración combinada con los valores por defecto.
	 *
	 * @return array<string, mixed>
	 */
	private function get_settings(): array {
		$defaults = Activator::get_default_options();
		$stored   = get_option( 'ciap_settings', [] );

		return is_array( $stored ) ? array_merge( $defaults, $stored ) : $defaults;
	}
}
