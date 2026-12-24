<?php
/**
 * Repositorio de analítica local anonimizada (`{prefix}ciap_logs`).
 *
 * No almacena direcciones IP en texto plano ni utiliza rastreadores externos.
 *
 * @package ChatIAPro\Database
 */

declare(strict_types=1);

namespace ChatIAPro\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Class LogsRepo
 */
final class LogsRepo {

	/**
	 * Devuelve el nombre completo de la tabla de logs.
	 *
	 * @return string
	 */
	public function get_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'ciap_logs';
	}

	/**
	 * Registra una consulta anonimizada en la tabla de analítica local.
	 *
	 * @param array<string, mixed> $data Datos de la consulta.
	 * @return int|false
	 */
	public function log( array $data ): int|false {
		global $wpdb;

		$question = trim( sanitize_textarea_field( (string) ( $data['question'] ?? '' ) ) );
		if ( '' === $question ) {
			return false;
		}

		$mode = isset( $data['mode_used'] ) && in_array( $data['mode_used'], [ 'local', 'ai_rag', 'fallback' ], true )
			? (string) $data['mode_used']
			: 'local';

		$payload = [
			'question'          => mb_substr( $question, 0, 1000 ),
			'mode_used'         => $mode,
			'provider'          => mb_substr( sanitize_key( (string) ( $data['provider'] ?? '' ) ), 0, 30 ),
			'detected_category' => mb_substr( sanitize_text_field( (string) ( $data['detected_category'] ?? '' ) ), 0, 100 ),
			'matched_docs'      => max( 0, min( 65535, (int) ( $data['matched_docs'] ?? 0 ) ) ),
			'response_time_ms'  => max( 0, (int) ( $data['response_time_ms'] ?? 0 ) ),
			'user_hash'         => mb_substr( preg_replace( '/[^a-f0-9]/', '', strtolower( (string) ( $data['user_hash'] ?? '' ) ) ) ?? '', 0, 64 ),
			'created_at'        => current_time( 'mysql' ),
		];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$result = $wpdb->insert(
			$this->get_table(),
			$payload,
			[ '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' ]
		);

		return false !== $result ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Consulta paginada de logs para la pestaña de Analítica Local.
	 *
	 * @param array<string, mixed> $args Filtros y paginación.
	 * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
	 */
	public function query( array $args = [] ): array {
		global $wpdb;

		$table    = $this->get_table();
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 25 ) ) );
		$offset   = ( $page - 1 ) * $per_page;

		$where  = [ '1 = 1' ];
		$params = [];

		if ( ! empty( $args['search'] ) ) {
			$where[]  = 'question LIKE %s';
			$params[] = '%' . $wpdb->esc_like( sanitize_text_field( (string) $args['search'] ) ) . '%';
		}

		if ( ! empty( $args['mode_used'] ) && in_array( $args['mode_used'], [ 'local', 'ai_rag', 'fallback' ], true ) ) {
			$where[]  = 'mode_used = %s';
			$params[] = (string) $args['mode_used'];
		}

		if ( ! empty( $args['detected_category'] ) ) {
			$where[]  = 'detected_category = %s';
			$params[] = sanitize_text_field( (string) $args['detected_category'] );
		}

		$where_sql = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM `{$table}` WHERE {$where_sql}";

		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
			$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, ...$params ) );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
			$total = (int) $wpdb->get_var( $count_sql );
		}

		$query_sql    = "SELECT * FROM `{$table}` WHERE {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";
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
	 * Calcula métricas agregadas para el tablero de analítica local.
	 *
	 * @param int $days Ventana de días hacia atrás.
	 * @return array<string, mixed>
	 */
	public function get_stats( int $days = 30 ): array {
		global $wpdb;

		$table = $this->get_table();
		$days  = max( 1, min( 365, $days ) );
		$since = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$summary = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT(*) AS total_queries,
					SUM(CASE WHEN mode_used = 'local' THEN 1 ELSE 0 END) AS local_count,
					SUM(CASE WHEN mode_used = 'ai_rag' THEN 1 ELSE 0 END) AS ai_rag_count,
					SUM(CASE WHEN mode_used = 'fallback' THEN 1 ELSE 0 END) AS fallback_count,
					SUM(CASE WHEN matched_docs = 0 THEN 1 ELSE 0 END) AS zero_match_count,
					AVG(response_time_ms) AS avg_response_ms
				 FROM `{$table}`
				 WHERE created_at >= %s",
				$since
			),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$top_categories = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT detected_category AS category, COUNT(*) AS total
				 FROM `{$table}`
				 WHERE created_at >= %s AND detected_category <> ''
				 GROUP BY detected_category
				 ORDER BY total DESC
				 LIMIT 8",
				$since
			),
			ARRAY_A
		);

		return [
			'days'             => $days,
			'total_queries'    => (int) ( $summary['total_queries'] ?? 0 ),
			'local_count'      => (int) ( $summary['local_count'] ?? 0 ),
			'ai_rag_count'     => (int) ( $summary['ai_rag_count'] ?? 0 ),
			'fallback_count'   => (int) ( $summary['fallback_count'] ?? 0 ),
			'zero_match_count' => (int) ( $summary['zero_match_count'] ?? 0 ),
			'avg_response_ms'  => (int) round( (float) ( $summary['avg_response_ms'] ?? 0 ) ),
			'top_categories'   => is_array( $top_categories ) ? $top_categories : [],
		];
	}

	/**
	 * Exporta los registros de historial para descarga CSV.
	 *
	 * @param int $limit Límite máximo de filas.
	 * @return array<int, array<string, mixed>>
	 */
	public function export_all( int $limit = 5000 ): array {
		global $wpdb;

		$table = $this->get_table();
		$limit = max( 1, min( 20000, $limit ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, created_at, question, mode_used, provider, detected_category, matched_docs, response_time_ms
				 FROM `{$table}`
				 ORDER BY created_at DESC
				 LIMIT %d",
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : [];
	}

	/**
	 * Elimina registros con una antigüedad mayor a los días configurados (WP-Cron diario).
	 *
	 * @param int $days Días de retención.
	 * @return int Filas eliminadas.
	 */
	public function purge_older_than( int $days ): int {
		global $wpdb;

		$days   = max( 1, $days );
		$table  = $this->get_table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$deleted = $wpdb->query(
			$wpdb->prepare( "DELETE FROM `{$table}` WHERE created_at < %s", $cutoff )
		);

		return false !== $deleted ? (int) $deleted : 0;
	}

	/**
	 * Vacía por completo la tabla de logs locales.
	 *
	 * @return int Filas eliminadas.
	 */
	public function purge_all(): int {
		global $wpdb;

		$table = $this->get_table();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$deleted = $wpdb->query( "DELETE FROM `{$table}`" );

		return false !== $deleted ? (int) $deleted : 0;
	}
}
