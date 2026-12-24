<?php
/**
 * Repositorio CRUD para la base de conocimiento documental (`{prefix}ciap_knowledge`).
 *
 * @package ChatIAPro\Database
 */

declare(strict_types=1);

namespace ChatIAPro\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Class KnowledgeRepo
 */
final class KnowledgeRepo {

	/**
	 * Devuelve el nombre completo de la tabla con el prefijo de WordPress.
	 *
	 * @return string
	 */
	public function get_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'ciap_knowledge';
	}

	/**
	 * Obtiene un registro por su ID.
	 *
	 * @param int $id ID del registro.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array {
		global $wpdb;

		if ( $id <= 0 ) {
			return null;
		}

		$table = $this->get_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d LIMIT 1", $id ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Obtiene un registro sincronizado a partir de su `post_id` de WordPress.
	 *
	 * @param int $post_id ID de la entrada o página de WordPress.
	 * @return array<string, mixed>|null
	 */
	public function find_by_post_id( int $post_id ): ?array {
		global $wpdb;

		if ( $post_id <= 0 ) {
			return null;
		}

		$table = $this->get_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM `{$table}` WHERE post_id = %d LIMIT 1", $post_id ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Obtiene todos los registros activos para el motor de búsqueda RAG local.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_all_active(): array {
		global $wpdb;

		$table = $this->get_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			"SELECT id, title, category, content, citation, author_entity, doc_year, doc_status, reference_url, keywords, source, post_id
			 FROM `{$table}`
			 WHERE is_active = 1
			 ORDER BY id DESC",
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * Consulta paginada con filtros para el panel de administración.
	 *
	 * @param array<string, mixed> $args Argumentos de búsqueda y paginación.
	 * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
	 */
	public function query( array $args = [] ): array {
		global $wpdb;

		$table    = $this->get_table();
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$offset   = ( $page - 1 ) * $per_page;

		$where  = [ '1 = 1' ];
		$params = [];

		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( sanitize_text_field( (string) $args['search'] ) ) . '%';
			$where[]  = '(title LIKE %s OR content LIKE %s OR citation LIKE %s OR keywords LIKE %s OR author_entity LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		if ( ! empty( $args['category'] ) ) {
			$where[]  = 'category = %s';
			$params[] = sanitize_text_field( (string) $args['category'] );
		}

		if ( ! empty( $args['doc_status'] ) ) {
			$where[]  = 'doc_status = %s';
			$params[] = sanitize_text_field( (string) $args['doc_status'] );
		}

		if ( ! empty( $args['source'] ) && in_array( $args['source'], [ 'manual', 'wp_auto' ], true ) ) {
			$where[]  = 'source = %s';
			$params[] = (string) $args['source'];
		}

		if ( isset( $args['is_active'] ) && '' !== $args['is_active'] ) {
			$where[]  = 'is_active = %d';
			$params[] = (int) $args['is_active'] ? 1 : 0;
		}

		$allowed_orderby = [ 'id', 'title', 'category', 'doc_year', 'doc_status', 'source', 'updated_at' ];
		$orderby         = isset( $args['orderby'] ) && in_array( $args['orderby'], $allowed_orderby, true )
			? (string) $args['orderby']
			: 'updated_at';
		$order           = isset( $args['order'] ) && 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';

		$where_sql = implode( ' AND ', $where );

		// Conteo total.
		$count_sql = "SELECT COUNT(*) FROM `{$table}` WHERE {$where_sql}";
		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
			$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, ...$params ) );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
			$total = (int) $wpdb->get_var( $count_sql );
		}

		// Filas paginadas.
		$query_sql    = "SELECT * FROM `{$table}` WHERE {$where_sql} ORDER BY {$orderby} {$order}, id DESC LIMIT %d OFFSET %d";
		$query_params = array_merge( $params, [ $per_page, $offset ] );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$items = $wpdb->get_results( $wpdb->prepare( $query_sql, ...$query_params ), ARRAY_A );

		return [
			'items'       => is_array( $items ) ? $items : [],
			'total'       => $total,
			'page'        => $page,
			'per_page'    => $per_page,
			'total_pages' => max( 1, (int) ceil( $total / $per_page ) ),
		];
	}

	/**
	 * Crea un nuevo registro en la base de conocimiento.
	 *
	 * @param array<string, mixed> $data Datos del documento.
	 * @return int|false ID insertado o false si falló.
	 */
	public function create( array $data ): int|false {
		global $wpdb;

		$prepared = $this->sanitize_payload( $data );
		if ( '' === $prepared['title'] || '' === $prepared['content'] ) {
			return false;
		}

		$now                    = current_time( 'mysql' );
		$prepared['created_at'] = $now;
		$prepared['updated_at'] = $now;

		$formats = $this->build_formats( $prepared );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$result = $wpdb->insert( $this->get_table(), $prepared, $formats );

		return false !== $result ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Actualiza un registro existente por su ID.
	 *
	 * @param int                  $id   ID del registro.
	 * @param array<string, mixed> $data Campos a actualizar.
	 * @return bool
	 */
	public function update( int $id, array $data ): bool {
		global $wpdb;

		if ( $id <= 0 ) {
			return false;
		}

		$prepared = $this->sanitize_payload( $data );
		if ( '' === $prepared['title'] || '' === $prepared['content'] ) {
			return false;
		}

		$prepared['updated_at'] = current_time( 'mysql' );
		$formats                = $this->build_formats( $prepared );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$result = $wpdb->update(
			$this->get_table(),
			$prepared,
			[ 'id' => $id ],
			$formats,
			[ '%d' ]
		);

		return false !== $result;
	}

	/**
	 * Inserta o actualiza un registro vinculado a un `post_id` de WordPress (`wp_auto`).
	 *
	 * @param int                  $post_id ID del post de WordPress.
	 * @param array<string, mixed> $data    Datos extraídos del post.
	 * @return int|false
	 */
	public function upsert_by_post_id( int $post_id, array $data ): int|false {
		if ( $post_id <= 0 ) {
			return false;
		}

		$data['source']  = 'wp_auto';
		$data['post_id'] = $post_id;

		$existing = $this->find_by_post_id( $post_id );
		if ( null !== $existing ) {
			$updated = $this->update( (int) $existing['id'], $data );
			return $updated ? (int) $existing['id'] : false;
		}

		return $this->create( $data );
	}

	/**
	 * Elimina un registro por su ID.
	 *
	 * @param int $id ID del registro.
	 * @return bool
	 */
	public function delete( int $id ): bool {
		global $wpdb;

		if ( $id <= 0 ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$result = $wpdb->delete( $this->get_table(), [ 'id' => $id ], [ '%d' ] );

		return false !== $result && $result > 0;
	}

	/**
	 * Elimina un registro sincronizado a partir de su `post_id`.
	 *
	 * @param int $post_id ID del post de WordPress.
	 * @return bool
	 */
	public function delete_by_post_id( int $post_id ): bool {
		global $wpdb;

		if ( $post_id <= 0 ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$result = $wpdb->delete( $this->get_table(), [ 'post_id' => $post_id ], [ '%d' ] );

		return false !== $result;
	}

	/**
	 * Elimina todos los registros sincronizados automáticamente (`wp_auto`).
	 *
	 * @return int Cantidad de filas eliminadas.
	 */
	public function purge_wp_auto(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$deleted = $wpdb->delete( $this->get_table(), [ 'source' => 'wp_auto' ], [ '%s' ] );

		return false !== $deleted ? (int) $deleted : 0;
	}

	/**
	 * Devuelve conteos resumidos por origen (`manual` vs `wp_auto`).
	 *
	 * @return array{total: int, manual: int, wp_auto: int, active: int}
	 */
	public function get_counts(): array {
		global $wpdb;

		$table = $this->get_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row(
			"SELECT
				COUNT(*) AS total,
				SUM(CASE WHEN source = 'manual' THEN 1 ELSE 0 END) AS manual_count,
				SUM(CASE WHEN source = 'wp_auto' THEN 1 ELSE 0 END) AS auto_count,
				SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active_count
			 FROM `{$table}`",
			ARRAY_A
		);

		return [
			'total'   => (int) ( $row['total'] ?? 0 ),
			'manual'  => (int) ( $row['manual_count'] ?? 0 ),
			'wp_auto' => (int) ( $row['auto_count'] ?? 0 ),
			'active'  => (int) ( $row['active_count'] ?? 0 ),
		];
	}

	/**
	 * Exporta registros para respaldo JSON o CSV.
	 *
	 * @param string|null $source Opcional: 'manual' o 'wp_auto'.
	 * @return array<int, array<string, mixed>>
	 */
	public function export_all( ?string $source = null ): array {
		global $wpdb;

		$table = $this->get_table();

		if ( null !== $source && in_array( $source, [ 'manual', 'wp_auto' ], true ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT title, category, content, citation, author_entity, doc_year, doc_status, reference_url, keywords, source, is_active
					 FROM `{$table}`
					 WHERE source = %s
					 ORDER BY id ASC",
					$source
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$rows = $wpdb->get_results(
				"SELECT title, category, content, citation, author_entity, doc_year, doc_status, reference_url, keywords, source, is_active
				 FROM `{$table}`
				 ORDER BY id ASC",
				ARRAY_A
			);
		}

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * Importa un lote de registros desde JSON o CSV.
	 *
	 * @param array<int, array<string, mixed>> $rows Lista de registros a importar.
	 * @return array{inserted: int, skipped: int}
	 */
	public function import_batch( array $rows ): array {
		$inserted = 0;
		$skipped  = 0;

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || empty( $row['title'] ) || empty( $row['content'] ) ) {
				++$skipped;
				continue;
			}

			// Los registros importados por archivo se guardan siempre como origen manual.
			$row['source']  = 'manual';
			$row['post_id'] = null;

			$id = $this->create( $row );
			if ( false !== $id ) {
				++$inserted;
			} else {
				++$skipped;
			}
		}

		return [
			'inserted' => $inserted,
			'skipped'  => $skipped,
		];
	}

	/**
	 * Sanitiza los campos de un registro documental antes de persistirlos.
	 *
	 * @param array<string, mixed> $data Datos sin procesar.
	 * @return array<string, mixed>
	 */
	private function sanitize_payload( array $data ): array {
		$source = isset( $data['source'] ) && in_array( $data['source'], [ 'manual', 'wp_auto' ], true )
			? (string) $data['source']
			: 'manual';

		$payload = [
			'title'         => mb_substr( sanitize_text_field( (string) ( $data['title'] ?? '' ) ), 0, 255 ),
			'category'      => mb_substr( sanitize_text_field( (string) ( $data['category'] ?? 'Institucional INFANT' ) ), 0, 100 ),
			'content'       => wp_kses_post( (string) ( $data['content'] ?? '' ) ),
			'citation'      => mb_substr( sanitize_text_field( (string) ( $data['citation'] ?? '' ) ), 0, 255 ),
			'author_entity' => mb_substr( sanitize_text_field( (string) ( $data['author_entity'] ?? '' ) ), 0, 200 ),
			'doc_year'      => mb_substr( sanitize_text_field( (string) ( $data['doc_year'] ?? '' ) ), 0, 20 ),
			'doc_status'    => mb_substr( sanitize_text_field( (string) ( $data['doc_status'] ?? '' ) ), 0, 50 ),
			'reference_url' => mb_substr( esc_url_raw( (string) ( $data['reference_url'] ?? '' ) ), 0, 500 ),
			'keywords'      => sanitize_textarea_field( (string) ( $data['keywords'] ?? '' ) ),
			'source'        => $source,
			'is_active'     => isset( $data['is_active'] ) ? ( (int) $data['is_active'] ? 1 : 0 ) : 1,
		];

		if ( isset( $data['post_id'] ) && is_numeric( $data['post_id'] ) && (int) $data['post_id'] > 0 ) {
			$payload['post_id'] = (int) $data['post_id'];
		}

		return $payload;
	}

	/**
	 * Genera el arreglo de formatos `$wpdb` correspondiente al payload.
	 *
	 * @param array<string, mixed> $payload Datos sanitizados.
	 * @return array<int, string>
	 */
	private function build_formats( array $payload ): array {
		$int_fields = [ 'post_id', 'is_active' ];
		$formats    = [];

		foreach ( array_keys( $payload ) as $column ) {
			$formats[] = in_array( $column, $int_fields, true ) ? '%d' : '%s';
		}

		return $formats;
	}
}
