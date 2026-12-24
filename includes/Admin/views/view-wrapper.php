<?php
/**
 * Contenedor principal del panel de administración de ChatIA Pro.
 *
 * Variables disponibles desde AdminMenu::render_page():
 * - string        $active_tab
 * - array         $settings
 * - KnowledgeRepo $knowledge_repo
 * - LogsRepo      $logs_repo
 *
 * @package ChatIAPro\Admin
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

$tabs = [
	'general'   => __( 'General y Apariencia', 'chatiapro' ),
	'ai'        => __( 'Motor IA y APIs', 'chatiapro' ),
	'knowledge' => __( 'Base de Conocimiento', 'chatiapro' ),
	'indexer'   => __( 'Indexador Web (Auto-Sync)', 'chatiapro' ),
	'logs'      => __( 'Historial y Analítica', 'chatiapro' ),
];

$notice_key = 'ciap_admin_notice_' . get_current_user_id();
$notice     = get_transient( $notice_key );
if ( is_array( $notice ) ) {
	delete_transient( $notice_key );
}
?>
<div class="wrap ciap-admin-wrap">
	<div class="ciap-admin-header">
		<div>
			<h1>
				<span class="dashicons dashicons-format-chat" aria-hidden="true"></span>
				<?php esc_html_e( 'ChatIA Pro', 'chatiapro' ); ?>
				<span class="ciap-version-pill">v<?php echo esc_html( CIAP_VERSION ); ?></span>
			</h1>
			<p class="ciap-admin-tagline">
				<?php esc_html_e( 'Asistente documental híbrido (RAG local + IA gratuita) para INFANT Perú y repositorios de infancia y adolescencia.', 'chatiapro' ); ?>
			</p>
		</div>
		<div class="ciap-mode-pill <?php echo 'ai_rag' === (string) $settings['engine_mode'] ? 'is-hybrid' : 'is-local'; ?>">
			<?php
			echo 'ai_rag' === (string) $settings['engine_mode']
				? esc_html__( 'Modo activo: Híbrido IA + RAG', 'chatiapro' )
				: esc_html__( 'Modo activo: Solo Local RAG (Offline-First)', 'chatiapro' );
			?>
		</div>
	</div>

	<?php if ( is_array( $notice ) && ! empty( $notice['message'] ) ) : ?>
		<div class="notice notice-<?php echo 'error' === $notice['type'] ? 'error' : 'success'; ?> is-dismissible">
			<p><?php echo esc_html( (string) $notice['message'] ); ?></p>
		</div>
	<?php endif; ?>

	<nav class="nav-tab-wrapper ciap-nav-tabs" aria-label="<?php esc_attr_e( 'Pestañas de ChatIA Pro', 'chatiapro' ); ?>">
		<?php foreach ( $tabs as $tab_slug => $tab_label ) : ?>
			<?php
			$tab_url = add_query_arg(
				[
					'page' => \ChatIAPro\Admin\AdminMenu::PAGE_SLUG,
					'tab'  => $tab_slug,
				],
				admin_url( 'admin.php' )
			);
			?>
			<a
				href="<?php echo esc_url( $tab_url ); ?>"
				class="nav-tab <?php echo $active_tab === $tab_slug ? 'nav-tab-active' : ''; ?>"
			>
				<?php echo esc_html( $tab_label ); ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<div class="ciap-admin-content">
		<?php
		$tab_file = CIAP_PLUGIN_DIR . 'includes/Admin/views/tab-' . $active_tab . '.php';
		if ( is_readable( $tab_file ) ) {
			require $tab_file;
		}
		?>
	</div>

	<footer class="ciap-admin-footer">
		<span>ChatIA Pro v<?php echo esc_html( CIAP_VERSION ); ?> · <?php esc_html_e( 'Desarrollado por Abel Daza', 'chatiapro' ); ?> (WhatsApp: +51 994447715)</span>
		<span><?php esc_html_e( 'Shortcode embebible:', 'chatiapro' ); ?> <code>[chatiapro]</code></span>
	</footer>
</div>
