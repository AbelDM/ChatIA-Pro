<?php
/**
 * Pestaña 5: Historial y Analítica Local (Anonimizada, exportación CSV y retención automática).
 *
 * @package ChatIAPro\Admin
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

use ChatIAPro\Admin\AdminMenu;

$stats = $logs_repo->get_stats( 30 );

// phpcs:disable WordPress.Security.NonceVerification.Recommended
$log_search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : '';
$log_mode   = isset( $_GET['mode_used'] ) ? sanitize_key( wp_unslash( (string) $_GET['mode_used'] ) ) : '';
$log_paged  = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
// phpcs:enable

$logs_result = $logs_repo->query(
	[
		'search'    => $log_search,
		'mode_used' => $log_mode,
		'page'      => $log_paged,
		'per_page'  => 25,
	]
);
?>
<div class="ciap-stats-grid">
	<div class="ciap-stat-card">
		<span class="ciap-stat-value"><?php echo esc_html( (string) $stats['total_queries'] ); ?></span>
		<span class="ciap-stat-label"><?php esc_html_e( 'Consultas (últimos 30 días)', 'chatiapro' ); ?></span>
	</div>
	<div class="ciap-stat-card">
		<span class="ciap-stat-value"><?php echo esc_html( (string) $stats['ai_rag_count'] ); ?></span>
		<span class="ciap-stat-label"><?php esc_html_e( 'Respondidas con IA + RAG', 'chatiapro' ); ?></span>
	</div>
	<div class="ciap-stat-card">
		<span class="ciap-stat-value"><?php echo esc_html( (string) $stats['local_count'] ); ?></span>
		<span class="ciap-stat-label"><?php esc_html_e( 'Respondidas en Modo Local', 'chatiapro' ); ?></span>
	</div>
	<div class="ciap-stat-card">
		<span class="ciap-stat-value"><?php echo esc_html( (string) $stats['zero_match_count'] ); ?></span>
		<span class="ciap-stat-label"><?php esc_html_e( 'Sin coincidencia (brechas)', 'chatiapro' ); ?></span>
	</div>
	<div class="ciap-stat-card">
		<span class="ciap-stat-value"><?php echo esc_html( (string) $stats['avg_response_ms'] ); ?> ms</span>
		<span class="ciap-stat-label"><?php esc_html_e( 'Tiempo promedio', 'chatiapro' ); ?></span>
	</div>
</div>

<?php if ( ! empty( $stats['top_categories'] ) ) : ?>
	<div class="ciap-card">
		<h3><?php esc_html_e( 'Temas / Categorías más consultadas (30 días)', 'chatiapro' ); ?></h3>
		<div class="ciap-tag-cloud">
			<?php foreach ( $stats['top_categories'] as $cat_row ) : ?>
				<span class="ciap-pill">
					<?php echo esc_html( (string) $cat_row['category'] ); ?>
					<strong>(<?php echo esc_html( (string) $cat_row['total'] ); ?>)</strong>
				</span>
			<?php endforeach; ?>
		</div>
	</div>
<?php endif; ?>

<div class="ciap-card ciap-split-card">
	<div>
		<h3><?php esc_html_e( 'Limpieza automática por antigüedad', 'chatiapro' ); ?></h3>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ciap-inline-fields">
			<input type="hidden" name="action" value="ciap_save_logs_settings" />
			<?php wp_nonce_field( 'ciap_logs_settings_action', 'ciap_logs_settings_nonce' ); ?>
			<label for="ciap_retention_days"><?php esc_html_e( 'Conservar historial durante:', 'chatiapro' ); ?></label>
			<select id="ciap_retention_days" name="log_retention_days">
				<?php foreach ( [ 30, 60, 90, 180, 365 ] as $days_opt ) : ?>
					<option value="<?php echo esc_attr( (string) $days_opt ); ?>" <?php selected( (int) $settings['log_retention_days'], $days_opt ); ?>>
						<?php
						printf(
							/* translators: %d: Days count. */
							esc_html__( '%d días', 'chatiapro' ),
							$days_opt
						);
						?>
					</option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="button button-secondary"><?php esc_html_e( 'Guardar retención', 'chatiapro' ); ?></button>
		</form>
	</div>

	<div>
		<h3><?php esc_html_e( 'Exportación y mantenimiento', 'chatiapro' ); ?></h3>
		<div class="ciap-inline-fields">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ciap_export_logs" />
				<?php wp_nonce_field( 'ciap_export_logs_action', 'ciap_export_logs_nonce' ); ?>
				<button type="submit" class="button button-secondary"><?php esc_html_e( 'Exportar historial CSV', 'chatiapro' ); ?></button>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-ciap-confirm="purge">
				<input type="hidden" name="action" value="ciap_purge_logs" />
				<?php wp_nonce_field( 'ciap_purge_logs_action', 'ciap_purge_logs_nonce' ); ?>
				<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Vaciar todo el historial', 'chatiapro' ); ?></button>
			</form>
		</div>
	</div>
</div>

<div class="ciap-card">
	<h2><?php esc_html_e( 'Registro Anonimizado de Consultas', 'chatiapro' ); ?></h2>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="ciap-filter-bar">
		<input type="hidden" name="page" value="<?php echo esc_attr( AdminMenu::PAGE_SLUG ); ?>" />
		<input type="hidden" name="tab" value="logs" />

		<input type="search" name="s" value="<?php echo esc_attr( $log_search ); ?>" placeholder="<?php esc_attr_e( 'Buscar en preguntas...', 'chatiapro' ); ?>" />
		<select name="mode_used">
			<option value=""><?php esc_html_e( 'Todos los modos', 'chatiapro' ); ?></option>
			<option value="local" <?php selected( $log_mode, 'local' ); ?>>Local RAG</option>
			<option value="ai_rag" <?php selected( $log_mode, 'ai_rag' ); ?>>Híbrido IA + RAG</option>
			<option value="fallback" <?php selected( $log_mode, 'fallback' ); ?>>Fallback Local</option>
		</select>
		<button type="submit" class="button"><?php esc_html_e( 'Filtrar', 'chatiapro' ); ?></button>
	</form>

	<table class="wp-list-table widefat fixed striped ciap-table">
		<thead>
			<tr>
				<th style="width:15%;"><?php esc_html_e( 'Fecha', 'chatiapro' ); ?></th>
				<th style="width:41%;"><?php esc_html_e( 'Pregunta del usuario', 'chatiapro' ); ?></th>
				<th style="width:16%;"><?php esc_html_e( 'Categoría detectada', 'chatiapro' ); ?></th>
				<th style="width:12%;"><?php esc_html_e( 'Modo', 'chatiapro' ); ?></th>
				<th style="width:8%;"><?php esc_html_e( 'Docs', 'chatiapro' ); ?></th>
				<th style="width:8%;"><?php esc_html_e( 'ms', 'chatiapro' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $logs_result['items'] ) ) : ?>
				<tr>
					<td colspan="6"><?php esc_html_e( 'Aún no hay consultas registradas.', 'chatiapro' ); ?></td>
				</tr>
			<?php else : ?>
				<?php foreach ( $logs_result['items'] as $row ) : ?>
					<tr>
						<td><?php echo esc_html( (string) $row['created_at'] ); ?></td>
						<td><?php echo esc_html( (string) $row['question'] ); ?></td>
						<td><?php echo '' !== (string) $row['detected_category'] ? esc_html( (string) $row['detected_category'] ) : '—'; ?></td>
						<td><span class="ciap-pill"><?php echo esc_html( (string) $row['mode_used'] ); ?></span></td>
						<td><?php echo esc_html( (string) $row['matched_docs'] ); ?></td>
						<td><?php echo esc_html( (string) $row['response_time_ms'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>

	<?php if ( $logs_result['total_pages'] > 1 ) : ?>
		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<?php
				echo wp_kses_post(
					paginate_links(
						[
							'base'      => add_query_arg( 'paged', '%#%' ),
							'format'    => '',
							'current'   => $logs_result['page'],
							'total'     => $logs_result['total_pages'],
							'prev_text' => '&laquo;',
							'next_text' => '&raquo;',
						]
					) ?? ''
				);
				?>
			</div>
		</div>
	<?php endif; ?>
</div>
