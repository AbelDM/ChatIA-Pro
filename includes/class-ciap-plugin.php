<?php
/**
 * Contenedor principal (Singleton) de ChatIA Pro.
 *
 * Orquesta el arranque de todos los módulos del plugin: REST API, Indexador Web,
 * Frontend Widget/Shortcode, Panel de Administración y limpieza programada de logs.
 *
 * @package ChatIAPro
 */

declare(strict_types=1);

namespace ChatIAPro;

use ChatIAPro\Admin\AdminMenu;
use ChatIAPro\API\RestController;
use ChatIAPro\Database\LogsRepo;
use ChatIAPro\Engine\WpIndexer;
use ChatIAPro\Frontend\Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Class Plugin
 */
final class Plugin {

	/**
	 * Instancia única del contenedor.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Evita doble inicialización.
	 *
	 * @var bool
	 */
	private bool $initialized = false;

	/**
	 * Devuelve la instancia única de Plugin.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor privado (Singleton).
	 */
	private function __construct() {}

	/**
	 * Inicializa todos los subsistemas de ChatIA Pro.
	 *
	 * @return void
	 */
	public function init(): void {
		if ( $this->initialized ) {
			return;
		}

		// 1. REST API pública (/wp-json/ciap/v1/chat).
		$rest = new RestController();
		$rest->init();

		// 2. Indexador automático de contenido WordPress + metabox de exclusión.
		$indexer = new WpIndexer();
		$indexer->init();

		// 3. Frontend (widget flotante + burbuja + shortcode [chatiapro]).
		$widget = new Widget();
		$widget->init();

		// 4. Panel de administración y endpoints AJAX internos.
		if ( is_admin() ) {
			$admin = new AdminMenu();
			$admin->init();

			add_filter( 'plugin_action_links_' . CIAP_PLUGIN_BASENAME, [ $this, 'add_settings_action_link' ] );
		}

		// 5. Tarea diaria WP-Cron de limpieza de logs por antigüedad.
		add_action( 'ciap_daily_log_cleanup', [ $this, 'run_daily_log_cleanup' ] );

		$this->initialized = true;
	}

	/**
	 * Añade enlace directo "Ajustes" en la lista de plugins instalados.
	 *
	 * @param array<int, string> $links Enlaces existentes.
	 * @return array<int, string>
	 */
	public function add_settings_action_link( array $links ): array {
		$settings_url = admin_url( 'admin.php?page=chatiapro' );
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( $settings_url ),
				esc_html__( 'Ajustes', 'chatiapro' )
			)
		);

		return $links;
	}

	/**
	 * Ejecuta la purga automática de logs antiguos según la retención configurada.
	 *
	 * @return void
	 */
	public function run_daily_log_cleanup(): void {
		$settings       = get_option( 'ciap_settings', [] );
		$retention_days = is_array( $settings ) && isset( $settings['log_retention_days'] )
			? max( 7, (int) $settings['log_retention_days'] )
			: 90;

		$logs_repo = new LogsRepo();
		$logs_repo->purge_older_than( $retention_days );
	}
}
