<?php
/**
 * Pestaña 4: Indexador Web Automático (Auto-Sync de posts, pages y Custom Post Types + reindexación AJAX).
 *
 * @package ChatIAPro\Admin
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

use ChatIAPro\Engine\WpIndexer;

$available_types = WpIndexer::get_indexable_post_types();
$selected_types  = is_array( $settings['indexed_post_types'] ?? null ) ? $settings['indexed_post_types'] : [ 'post', 'page' ];
$counts          = $knowledge_repo->get_counts();
$last_reindex    = (string) get_option( 'ciap_last_reindex', '' );
?>
<div class="ciap-stats-grid">
	<div class="ciap-stat-card">
		<span class="ciap-stat-value" id="ciap-indexed-count"><?php echo esc_html( (string) $counts['wp_auto'] ); ?></span>
		<span class="ciap-stat-label"><?php esc_html_e( 'Contenidos WordPress indexados', 'chatiapro' ); ?></span>
	</div>
	<div class="ciap-stat-card">
		<span class="ciap-stat-value">
			<?php echo ! empty( $settings['auto_sync_enabled'] ) ? esc_html__( 'Activo', 'chatiapro' ) : esc_html__( 'Pausado', 'chatiapro' ); ?>
		</span>
		<span class="ciap-stat-label"><?php esc_html_e( 'Sincronización en tiempo real', 'chatiapro' ); ?></span>
	</div>
	<div class="ciap-stat-card">
		<span class="ciap-stat-value ciap-stat-small">
			<?php echo '' !== $last_reindex ? esc_html( $last_reindex ) : esc_html__( 'Nunca', 'chatiapro' ); ?>
		</span>
		<span class="ciap-stat-label"><?php esc_html_e( 'Última reindexación completa', 'chatiapro' ); ?></span>
	</div>
</div>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ciap-card">
	<input type="hidden" name="action" value="ciap_save_indexer" />
	<?php wp_nonce_field( 'ciap_save_indexer_action', 'ciap_save_indexer_nonce' ); ?>

	<h2><?php esc_html_e( 'Configuración del Indexador Automático (Auto-Sync)', 'chatiapro' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Sincronización automática', 'chatiapro' ); ?></th>
			<td>
				<label>
					<input type="checkbox" name="auto_sync_enabled" value="1" <?php checked( ! empty( $settings['auto_sync_enabled'] ) ); ?> />
					<?php esc_html_e( 'Indexar o actualizar automáticamente al publicar, editar o eliminar contenidos en WordPress.', 'chatiapro' ); ?>
				</label>
				<p class="description">
					<?php esc_html_e( 'Privacidad garantizada: se excluyen automáticamente borradores, contenido privado, entradas protegidas con contraseña y páginas marcadas con el metabox "Excluir de ChatIA Pro".', 'chatiapro' ); ?>
				</p>
			</td>
		</tr>

		<tr>
			<th scope="row"><?php esc_html_e( 'Tipos de contenido público a indexar', 'chatiapro' ); ?></th>
			<td>
				<fieldset class="ciap-checkbox-list">
					<?php foreach ( $available_types as $type_slug => $type_obj ) : ?>
						<label>
							<input
								type="checkbox"
								name="indexed_post_types[]"
								value="<?php echo esc_attr( $type_slug ); ?>"
								<?php checked( in_array( $type_slug, $selected_types, true ) ); ?>
							/>
							<strong><?php echo esc_html( (string) $type_obj->labels->name ); ?></strong>
							<code>(<?php echo esc_html( $type_slug ); ?>)</code>
						</label>
					<?php endforeach; ?>
				</fieldset>
			</td>
		</tr>

		<tr>
			<th scope="row"><label for="ciap_batch_size"><?php esc_html_e( 'Tamaño de lote (cPanel compartido)', 'chatiapro' ); ?></label></th>
			<td>
				<input
					type="number"
					id="ciap_batch_size"
					name="index_batch_size"
					min="5"
					max="100"
					class="small-text"
					value="<?php echo esc_attr( (string) $settings['index_batch_size'] ); ?>"
				/>
				<span class="description"><?php esc_html_e( 'Entradas procesadas por cada petición AJAX durante la reindexación manual (25 recomendado).', 'chatiapro' ); ?></span>
			</td>
		</tr>
	</table>

	<?php submit_button( __( 'Guardar preferencias del indexador', 'chatiapro' ) ); ?>
</form>

<div class="ciap-card">
	<h2><?php esc_html_e( 'Reindexación Manual por Lotes', 'chatiapro' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'Indexa todo el contenido público publicado de los tipos seleccionados sin saturar tu servidor cPanel. Tus fichas manuales no se verán afectadas.', 'chatiapro' ); ?>
	</p>

	<p>
		<label>
			<input type="checkbox" id="ciap-reindex-purge" value="1" checked />
			<?php esc_html_e( 'Limpiar registros wp_auto obsoletos antes de iniciar la reindexación.', 'chatiapro' ); ?>
		</label>
	</p>

	<p>
		<button type="button" id="ciap-reindex-btn" class="button button-primary">
			<?php esc_html_e( 'Reindexar todo el sitio', 'chatiapro' ); ?>
		</button>
	</p>

	<div id="ciap-progress-wrap" class="ciap-progress-wrap" hidden>
		<div class="ciap-progress-track">
			<div id="ciap-progress-bar" class="ciap-progress-bar" style="width:0%;">0%</div>
		</div>
		<p id="ciap-progress-status" class="ciap-progress-status"></p>
	</div>
</div>
