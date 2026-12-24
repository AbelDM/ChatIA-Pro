<?php
/**
 * Plugin Name:       ChatIA Pro
 * Plugin URI:        https://github.com/AbelDM/ChatIA-Pro
 * Description:       Asistente inteligente híbrido (RAG local + IA gratuita) para resolver consultas sobre INFANT Perú, normativa nacional e internacional de infancia y adolescencia, proyectos de ley, dictámenes, investigaciones, tesis y contenido público de WordPress.
 * Version:           1.0.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Abel Daza
 * Author URI:        https://wa.me/51994447715
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       chatiapro
 * Domain Path:       /languages
 *
 * @package ChatIAPro
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

/**
 * Constantes globales del plugin.
 */
define( 'CIAP_VERSION', '1.0.1' );
define( 'CIAP_DB_VERSION', '1.0.0' );
define( 'CIAP_MIN_PHP', '8.1' );
define( 'CIAP_MIN_WP', '6.4' );
define( 'CIAP_PLUGIN_FILE', __FILE__ );
define( 'CIAP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CIAP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'CIAP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Cargar y registrar el autoloader PSR-4 nativo (sin Composer).
 */
require_once CIAP_PLUGIN_DIR . 'includes/class-ciap-autoloader.php';
\ChatIAPro\Autoloader::register();

/**
 * Hooks de activación y desactivación.
 */
register_activation_hook( CIAP_PLUGIN_FILE, [ \ChatIAPro\Activator::class, 'activate' ] );
register_deactivation_hook( CIAP_PLUGIN_FILE, [ \ChatIAPro\Activator::class, 'deactivate' ] );

/**
 * Verificar requisitos mínimos antes de inicializar.
 *
 * @return bool
 */
function ciap_requirements_met(): bool {
	global $wp_version;

	$php_ok = version_compare( PHP_VERSION, CIAP_MIN_PHP, '>=' );
	$wp_ok  = isset( $wp_version ) && version_compare( (string) $wp_version, CIAP_MIN_WP, '>=' );

	return $php_ok && $wp_ok;
}

/**
 * Mostrar aviso en el administrador si el entorno no cumple los requisitos mínimos.
 *
 * @return void
 */
function ciap_admin_requirements_notice(): void {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	$message = sprintf(
		/* translators: 1: Minimum PHP version, 2: Minimum WordPress version, 3: Current PHP version. */
		esc_html__( 'ChatIA Pro requiere PHP %1$s+ y WordPress %2$s+. Tu servidor ejecuta actualmente PHP %3$s.', 'chatiapro' ),
		CIAP_MIN_PHP,
		CIAP_MIN_WP,
		PHP_VERSION
	);

	echo '<div class="notice notice-error"><p><strong>ChatIA Pro:</strong> ' . $message . '</p></div>';
}

/**
 * Inicializar el plugin cuando WordPress haya cargado todos los plugins.
 *
 * @return void
 */
function ciap_bootstrap(): void {
	if ( ! ciap_requirements_met() ) {
		add_action( 'admin_notices', 'ciap_admin_requirements_notice' );
		return;
	}

	load_plugin_textdomain(
		'chatiapro',
		false,
		dirname( CIAP_PLUGIN_BASENAME ) . '/languages'
	);

	// Verificar si es necesario actualizar el esquema de tablas tras una actualización.
	\ChatIAPro\Activator::maybe_upgrade();

	// Inicializar el sistema de auto-actualización desde GitHub.
	if ( class_exists( \ChatIAPro\Updater::class ) ) {
		$updater = new \ChatIAPro\Updater( CIAP_PLUGIN_FILE, CIAP_VERSION );
		$updater->init();
	}

	// Inicializar el contenedor principal del plugin (Admin, REST, Indexer, Frontend).
	if ( class_exists( \ChatIAPro\Plugin::class ) ) {
		\ChatIAPro\Plugin::instance()->init();
	}
}
add_action( 'plugins_loaded', 'ciap_bootstrap' );
