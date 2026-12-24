<?php
/**
 * Pestaña 3: Base de Conocimiento Documental (CRUD, filtros por tipo/estado/origen e Import/Export JSON/CSV).
 *
 * @package ChatIAPro\Admin
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

use ChatIAPro\Activator;
use ChatIAPro\Admin\AdminMenu;

$categories = Activator::get_categories();
$statuses   = Activator::get_statuses();
$counts     = $knowledge_repo->get_counts();

// phpcs:disable WordPress.Security.NonceVerification.Recommended
$edit_id       = isset( $_GET['edit_doc'] ) ? (int) $_GET['edit_doc'] : 0;
$editing_doc   = $edit_id > 0 ? $knowledge_repo->find( $edit_id ) : null;
$filter_search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : '';
$filter_cat    = isset( $_GET['category'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['category'] ) ) : '';
$filter_status = isset( $_GET['doc_status'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['doc_status'] ) ) : '';
$filter_source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( (string) $_GET['source'] ) ) : '';
$paged         = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
// phpcs:enable

$results = $knowledge_repo->query(
	[
		'search'     => $filter_search,
		'category'   => $filter_cat,
		'doc_status' => $filter_status,
		'source'     => $filter_source,
		'page'       => $paged,
		'per_page'   => 15,
	]
);

$base_tab_url = add_query_arg(
	[
		'page' => AdminMenu::PAGE_SLUG,
		'tab'  => 'knowledge',
	],
	admin_url( 'admin.php' )
);
?>
<div class="ciap-stats-grid">
	<div class="ciap-stat-card">
		<span class="ciap-stat-value"><?php echo esc_html( (string) $counts['total'] ); ?></span>
		<span class="ciap-stat-label"><?php esc_html_e( 'Documentos totales', 'chatiapro' ); ?></span>
	</div>
	<div class="ciap-stat-card">
		<span class="ciap-stat-value"><?php echo esc_html( (string) $counts['manual'] ); ?></span>
		<span class="ciap-stat-label"><?php esc_html_e( 'Fichas manuales (Repositorio)', 'chatiapro' ); ?></span>
	</div>
	<div class="ciap-stat-card">
		<span class="ciap-stat-value"><?php echo esc_html( (string) $counts['wp_auto'] ); ?></span>
		<span class="ciap-stat-label"><?php esc_html_e( 'Sincronizados WordPress (wp_auto)', 'chatiapro' ); ?></span>
	</div>
	<div class="ciap-stat-card">
		<span class="ciap-stat-value"><?php echo esc_html( (string) $counts['active'] ); ?></span>
		<span class="ciap-stat-label"><?php esc_html_e( 'Activos en motor RAG', 'chatiapro' ); ?></span>
	</div>
</div>

<!-- Formulario Crear / Editar Documento -->
<div class="ciap-card">
	<h2>
		<?php
		echo is_array( $editing_doc )
			? esc_html__( 'Editar documento de la base de conocimiento', 'chatiapro' )
			: esc_html__( 'Agregar nuevo documento o ficha jurídica', 'chatiapro' );
		?>
	</h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="ciap_save_doc" />
		<input type="hidden" name="doc_id" value="<?php echo esc_attr( (string) ( $editing_doc['id'] ?? 0 ) ); ?>" />
		<?php wp_nonce_field( 'ciap_save_doc_action', 'ciap_save_doc_nonce' ); ?>

		<div class="ciap-form-grid">
			<p class="ciap-col-2">
				<label for="ciap_doc_title"><strong><?php esc_html_e( 'Título / Pregunta clave *', 'chatiapro' ); ?></strong></label>
				<input
					type="text"
					id="ciap_doc_title"
					name="title"
					class="widefat"
					required
					maxlength="255"
					value="<?php echo esc_attr( (string) ( $editing_doc['title'] ?? '' ) ); ?>"
					placeholder="Ej.: Ley N° 30403 — Prohibición del castigo físico y humillante"
				/>
			</p>

			<p>
				<label for="ciap_doc_category"><strong><?php esc_html_e( 'Tipo de documento / Categoría', 'chatiapro' ); ?></strong></label>
				<select id="ciap_doc_category" name="category" class="widefat">
					<?php
					$sel_cat = (string) ( $editing_doc['category'] ?? 'Institucional INFANT' );
					foreach ( $categories as $cat ) :
						?>
						<option value="<?php echo esc_attr( $cat ); ?>" <?php selected( $sel_cat, $cat ); ?>>
							<?php echo esc_html( $cat ); ?>
						</option>
					<?php endforeach; ?>
					<?php if ( '' !== $sel_cat && ! in_array( $sel_cat, $categories, true ) ) : ?>
						<option value="<?php echo esc_attr( $sel_cat ); ?>" selected><?php echo esc_html( $sel_cat ); ?></option>
					<?php endif; ?>
				</select>
			</p>

			<p>
				<label for="ciap_doc_status"><strong><?php esc_html_e( 'Estado normativo / documental', 'chatiapro' ); ?></strong></label>
				<select id="ciap_doc_status" name="doc_status" class="widefat">
					<option value=""><?php esc_html_e( '— Opcional —', 'chatiapro' ); ?></option>
					<?php
					$sel_st = (string) ( $editing_doc['doc_status'] ?? '' );
					foreach ( $statuses as $st ) :
						?>
						<option value="<?php echo esc_attr( $st ); ?>" <?php selected( $sel_st, $st ); ?>>
							<?php echo esc_html( $st ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</p>

			<p>
				<label for="ciap_doc_year"><strong><?php esc_html_e( 'Año / Fecha del documento', 'chatiapro' ); ?></strong></label>
				<input
					type="text"
					id="ciap_doc_year"
					name="doc_year"
					class="widefat"
					maxlength="20"
					value="<?php echo esc_attr( (string) ( $editing_doc['doc_year'] ?? '' ) ); ?>"
					placeholder="Ej.: 2026 o 1989"
				/>
			</p>

			<p>
				<label for="ciap_doc_author"><strong><?php esc_html_e( 'Autor o entidad emisora', 'chatiapro' ); ?></strong></label>
				<input
					type="text"
					id="ciap_doc_author"
					name="author_entity"
					class="widefat"
					maxlength="200"
					value="<?php echo esc_attr( (string) ( $editing_doc['author_entity'] ?? '' ) ); ?>"
					placeholder="Ej.: Congreso de la República, ONU, INFANT Perú, Universidad..."
				/>
			</p>

			<p class="ciap-col-2">
				<label for="ciap_doc_citation"><strong><?php esc_html_e( 'Cita / Referencia bibliográfica o jurídica', 'chatiapro' ); ?></strong></label>
				<input
					type="text"
					id="ciap_doc_citation"
					name="citation"
					class="widefat"
					maxlength="255"
					value="<?php echo esc_attr( (string) ( $editing_doc['citation'] ?? '' ) ); ?>"
					placeholder="Ej.: Ley N° 27337, Art. 14 | CDN, Observación General N° 12 | Proyecto de Ley N° 01234/2026-CR"
				/>
			</p>

			<p class="ciap-col-2">
				<label for="ciap_doc_url"><strong><?php esc_html_e( 'URL de referencia opcional (PDF, repositorio o noticia)', 'chatiapro' ); ?></strong></label>
				<input
					type="url"
					id="ciap_doc_url"
					name="reference_url"
					class="widefat"
					maxlength="500"
					value="<?php echo esc_attr( (string) ( $editing_doc['reference_url'] ?? '' ) ); ?>"
					placeholder="https://www.infant.org.pe/..."
				/>
			</p>

			<p class="ciap-col-2">
				<label for="ciap_doc_content"><strong><?php esc_html_e( 'Contenido / Resumen o texto exacto *', 'chatiapro' ); ?></strong></label>
				<textarea id="ciap_doc_content" name="content" rows="5" class="widefat" required><?php echo esc_textarea( (string) ( $editing_doc['content'] ?? '' ) ); ?></textarea>
			</p>

			<p class="ciap-col-2">
				<label for="ciap_doc_keywords"><strong><?php esc_html_e( 'Palabras clave / Sinónimos (separados por comas)', 'chatiapro' ); ?></strong></label>
				<input
					type="text"
					id="ciap_doc_keywords"
					name="keywords"
					class="widefat"
					value="<?php echo esc_attr( (string) ( $editing_doc['keywords'] ?? '' ) ); ?>"
					placeholder="ley 30403, castigo fisico, crianza respetuosa, buen trato"
				/>
			</p>

			<p class="ciap-col-2">
				<label>
					<input type="checkbox" name="is_active" value="1" <?php checked( ! is_array( $editing_doc ) || ! empty( $editing_doc['is_active'] ) ); ?> />
					<?php esc_html_e( 'Documento activo (incluido en las búsquedas del asistente)', 'chatiapro' ); ?>
				</label>
			</p>
		</div>

		<p class="ciap-actions-row">
			<button type="submit" class="button button-primary">
				<?php echo is_array( $editing_doc ) ? esc_html__( 'Actualizar documento', 'chatiapro' ) : esc_html__( 'Guardar documento', 'chatiapro' ); ?>
			</button>
			<?php if ( is_array( $editing_doc ) ) : ?>
				<a href="<?php echo esc_url( $base_tab_url ); ?>" class="button button-secondary">
					<?php esc_html_e( 'Cancelar edición', 'chatiapro' ); ?>
				</a>
			<?php endif; ?>
		</p>
	</form>
</div>

<!-- Importador y Exportador JSON / CSV -->
<div class="ciap-card ciap-split-card">
	<div>
		<h3><?php esc_html_e( 'Importar documentos (JSON o CSV)', 'chatiapro' ); ?></h3>
		<p class="description">
			<?php esc_html_e( 'Columnas aceptadas: title, category, content, citation, author_entity, doc_year, doc_status, reference_url, keywords.', 'chatiapro' ); ?>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="ciap-inline-fields">
			<input type="hidden" name="action" value="ciap_import_docs" />
			<?php wp_nonce_field( 'ciap_import_docs_action', 'ciap_import_docs_nonce' ); ?>
			<input type="file" name="import_file" accept=".json,.csv" required />
			<button type="submit" class="button button-secondary"><?php esc_html_e( 'Subir e importar', 'chatiapro' ); ?></button>
		</form>
	</div>

	<div>
		<h3><?php esc_html_e( 'Exportar respaldo', 'chatiapro' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Descarga toda tu base de conocimiento o solo las fichas manuales.', 'chatiapro' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ciap-inline-fields">
			<input type="hidden" name="action" value="ciap_export_docs" />
			<?php wp_nonce_field( 'ciap_export_docs_action', 'ciap_export_docs_nonce' ); ?>
			<select name="source">
				<option value=""><?php esc_html_e( 'Todos los orígenes', 'chatiapro' ); ?></option>
				<option value="manual"><?php esc_html_e( 'Solo manuales', 'chatiapro' ); ?></option>
				<option value="wp_auto"><?php esc_html_e( 'Solo wp_auto', 'chatiapro' ); ?></option>
			</select>
			<button type="submit" name="format" value="json" class="button button-secondary"><?php esc_html_e( 'Exportar JSON', 'chatiapro' ); ?></button>
			<button type="submit" name="format" value="csv" class="button button-secondary"><?php esc_html_e( 'Exportar CSV', 'chatiapro' ); ?></button>
		</form>
	</div>
</div>

<!-- Filtros y Tabla paginada -->
<div class="ciap-card">
	<h2><?php esc_html_e( 'Repositorio Documental Indexado', 'chatiapro' ); ?></h2>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="ciap-filter-bar">
		<input type="hidden" name="page" value="<?php echo esc_attr( AdminMenu::PAGE_SLUG ); ?>" />
		<input type="hidden" name="tab" value="knowledge" />

		<input type="search" name="s" value="<?php echo esc_attr( $filter_search ); ?>" placeholder="<?php esc_attr_e( 'Buscar por título, cita o contenido...', 'chatiapro' ); ?>" />

		<select name="category">
			<option value=""><?php esc_html_e( 'Todas las categorías', 'chatiapro' ); ?></option>
			<?php foreach ( $categories as $cat ) : ?>
				<option value="<?php echo esc_attr( $cat ); ?>" <?php selected( $filter_cat, $cat ); ?>>
					<?php echo esc_html( $cat ); ?>
				</option>
			<?php endforeach; ?>
		</select>

		<select name="doc_status">
			<option value=""><?php esc_html_e( 'Todos los estados', 'chatiapro' ); ?></option>
			<?php foreach ( $statuses as $st ) : ?>
				<option value="<?php echo esc_attr( $st ); ?>" <?php selected( $filter_status, $st ); ?>>
					<?php echo esc_html( $st ); ?>
				</option>
			<?php endforeach; ?>
		</select>

		<select name="source">
			<option value=""><?php esc_html_e( 'Todos los orígenes', 'chatiapro' ); ?></option>
			<option value="manual" <?php selected( $filter_source, 'manual' ); ?>><?php esc_html_e( 'Manual', 'chatiapro' ); ?></option>
			<option value="wp_auto" <?php selected( $filter_source, 'wp_auto' ); ?>><?php esc_html_e( 'WordPress Auto (wp_auto)', 'chatiapro' ); ?></option>
		</select>

		<button type="submit" class="button"><?php esc_html_e( 'Filtrar', 'chatiapro' ); ?></button>
		<a href="<?php echo esc_url( $base_tab_url ); ?>" class="button button-link"><?php esc_html_e( 'Limpiar', 'chatiapro' ); ?></a>
	</form>

	<table class="wp-list-table widefat fixed striped ciap-table">
		<thead>
			<tr>
				<th style="width:28%;"><?php esc_html_e( 'Título / Cita', 'chatiapro' ); ?></th>
				<th style="width:18%;"><?php esc_html_e( 'Categoría', 'chatiapro' ); ?></th>
				<th style="width:12%;"><?php esc_html_e( 'Año / Estado', 'chatiapro' ); ?></th>
				<th style="width:12%;"><?php esc_html_e( 'Origen', 'chatiapro' ); ?></th>
				<th style="width:14%;"><?php esc_html_e( 'Actualizado', 'chatiapro' ); ?></th>
				<th style="width:16%;"><?php esc_html_e( 'Acciones', 'chatiapro' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $results['items'] ) ) : ?>
				<tr>
					<td colspan="6"><?php esc_html_e( 'No se encontraron documentos con los filtros seleccionados.', 'chatiapro' ); ?></td>
				</tr>
			<?php else : ?>
				<?php foreach ( $results['items'] as $doc ) : ?>
					<tr>
						<td>
							<strong><?php echo esc_html( (string) $doc['title'] ); ?></strong>
							<?php if ( ! empty( $doc['citation'] ) ) : ?>
								<div class="ciap-muted-sub"><?php echo esc_html( (string) $doc['citation'] ); ?></div>
							<?php endif; ?>
							<?php if ( empty( $doc['is_active'] ) ) : ?>
								<span class="ciap-pill ciap-pill-muted"><?php esc_html_e( 'Inactivo', 'chatiapro' ); ?></span>
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( (string) $doc['category'] ); ?></td>
						<td>
							<?php if ( ! empty( $doc['doc_year'] ) ) : ?>
								<div><?php echo esc_html( (string) $doc['doc_year'] ); ?></div>
							<?php endif; ?>
							<?php if ( ! empty( $doc['doc_status'] ) ) : ?>
								<span class="ciap-pill"><?php echo esc_html( (string) $doc['doc_status'] ); ?></span>
							<?php endif; ?>
						</td>
						<td>
							<span class="ciap-pill <?php echo 'wp_auto' === $doc['source'] ? 'ciap-pill-auto' : 'ciap-pill-manual'; ?>">
								<?php echo 'wp_auto' === $doc['source'] ? 'wp_auto' : 'manual'; ?>
							</span>
						</td>
						<td><?php echo esc_html( (string) $doc['updated_at'] ); ?></td>
						<td>
							<div class="ciap-row-actions">
								<a
									href="<?php echo esc_url( add_query_arg( 'edit_doc', (int) $doc['id'], $base_tab_url ) ); ?>"
									class="button button-small"
								>
									<?php esc_html_e( 'Editar', 'chatiapro' ); ?>
								</a>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ciap-inline-form" data-ciap-confirm="delete">
									<input type="hidden" name="action" value="ciap_delete_doc" />
									<input type="hidden" name="doc_id" value="<?php echo esc_attr( (string) $doc['id'] ); ?>" />
									<?php wp_nonce_field( 'ciap_delete_doc_action', 'ciap_delete_doc_nonce' ); ?>
									<button type="submit" class="button button-small button-link-delete">
										<?php esc_html_e( 'Eliminar', 'chatiapro' ); ?>
									</button>
								</form>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>

	<?php if ( $results['total_pages'] > 1 ) : ?>
		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<?php
				echo wp_kses_post(
					paginate_links(
						[
							'base'      => add_query_arg( 'paged', '%#%' ),
							'format'    => '',
							'current'   => $results['page'],
							'total'     => $results['total_pages'],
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
