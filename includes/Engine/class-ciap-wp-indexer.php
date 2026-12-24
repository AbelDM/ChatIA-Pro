<?php
/**
 * Indexador automático del contenido público de WordPress (Auto-Sync).
 *
 * Sincroniza entradas, páginas y Custom Post Types seleccionados hacia
 * `{prefix}ciap_knowledge` con origen `wp_auto`, excluyendo contenido privado,
 * borradores, entradas con contraseña o marcadas en el metabox de exclusión.
 *
 * @package ChatIAPro\Engine
 */

declare(strict_types=1);

namespace ChatIAPro\Engine;

use ChatIAPro\Database\KnowledgeRepo;

defined( 'ABSPATH' ) || exit;

/**
 * Class WpIndexer
 */
final class WpIndexer {

	/**
	 * Clave de post meta para excluir manualmente una entrada/página del índice.
	 */
	public const EXCLUDE_META_KEY = '_ciap_exclude';

	/**
	 * Límite máximo de caracteres almacenados por entrada indexada (optimizado para cPanel).
	 */
	private const MAX_CONTENT_CHARS = 8000;

	/**
	 * Repositorio de la base de conocimiento.
	 *
	 * @var KnowledgeRepo
	 */
	private KnowledgeRepo $repo;

	/**
	 * Constructor.
	 *
	 * @param KnowledgeRepo|null $repo Instancia opcional del repositorio.
	 */
	public function __construct( ?KnowledgeRepo $repo = null ) {
		$this->repo = $repo ?? new KnowledgeRepo();
	}

	/**
	 * Registra los hooks de sincronización en tiempo real y el metabox de exclusión.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'save_post', [ $this, 'handle_save_post' ], 20, 3 );
		add_action( 'before_delete_post', [ $this, 'handle_delete_post' ], 10, 1 );
		add_action( 'wp_trash_post', [ $this, 'handle_delete_post' ], 10, 1 );
		add_action( 'untrash_post', [ $this, 'handle_untrash_post' ], 20, 1 );

		// Metabox opcional en el editor para excluir entradas/páginas de ChatIA Pro.
		add_action( 'add_meta_boxes', [ $this, 'register_exclude_metabox' ] );
		add_action( 'save_post', [ $this, 'save_exclude_metabox' ], 10, 2 );
	}

	/**
	 * Devuelve los tipos de contenido público elegibles para indexación (excluyendo adjuntos).
	 *
	 * @return array<string, \WP_Post_Type>
	 */
	public static function get_indexable_post_types(): array {
		$types = get_post_types( [ 'public' => true ], 'objects' );
		unset( $types['attachment'] );

		return is_array( $types ) ? $types : [];
	}

	/**
	 * Registra el metabox "Excluir de ChatIA Pro" en todos los post types públicos.
	 *
	 * @return void
	 */
	public function register_exclude_metabox(): void {
		$post_types = array_keys( self::get_indexable_post_types() );

		foreach ( $post_types as $post_type ) {
			add_meta_box(
				'ciap_exclude_metabox',
				esc_html__( 'ChatIA Pro — Indexación', 'chatiapro' ),
				[ $this, 'render_exclude_metabox' ],
				$post_type,
				'side',
				'low'
			);
		}
	}

	/**
	 * Renderiza el checkbox del metabox de exclusión.
	 *
	 * @param \WP_Post $post Entrada actual en edición.
	 * @return void
	 */
	public function render_exclude_metabox( \WP_Post $post ): void {
		wp_nonce_field( 'ciap_exclude_metabox_action', 'ciap_exclude_metabox_nonce' );
		$excluded = '1' === (string) get_post_meta( $post->ID, self::EXCLUDE_META_KEY, true );
		?>
		<label for="ciap_exclude_checkbox" style="display:flex;align-items:flex-start;gap:8px;cursor:pointer;">
			<input
				type="checkbox"
				id="ciap_exclude_checkbox"
				name="ciap_exclude_from_index"
				value="1"
				<?php checked( $excluded ); ?>
			/>
			<span><?php esc_html_e( 'Excluir de ChatIA Pro (no indexar este contenido para el asistente).', 'chatiapro' ); ?></span>
		</label>
		<?php
	}

	/**
	 * Guarda la preferencia del metabox de exclusión con validación de nonce y permisos.
	 *
	 * @param int      $post_id ID del post.
	 * @param \WP_Post $post    Objeto post.
	 * @return void
	 */
	public function save_exclude_metabox( int $post_id, \WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['ciap_exclude_metabox_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( (string) $_POST['ciap_exclude_metabox_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'ciap_exclude_metabox_action' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( ! empty( $_POST['ciap_exclude_from_index'] ) ) {
			update_post_meta( $post_id, self::EXCLUDE_META_KEY, '1' );
			$this->repo->delete_by_post_id( $post_id );
		} else {
			delete_post_meta( $post_id, self::EXCLUDE_META_KEY );
		}
	}

	/**
	 * Hook `save_post`: sincroniza o elimina automáticamente el post según su estado.
	 *
	 * @param int      $post_id ID del post.
	 * @param \WP_Post $post    Objeto post.
	 * @param bool     $update  Si es una actualización.
	 * @return void
	 */
	public function handle_save_post( int $post_id, \WP_Post $post, bool $update ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		$settings = $this->get_settings();
		if ( empty( $settings['auto_sync_enabled'] ) ) {
			return;
		}

		$allowed_types = $this->get_selected_post_types( $settings );
		if ( ! in_array( $post->post_type, $allowed_types, true ) ) {
			return;
		}

		if ( ! $this->is_post_eligible( $post ) ) {
			$this->repo->delete_by_post_id( $post_id );
			return;
		}

		$this->index_post( $post_id );
	}

	/**
	 * Hook `before_delete_post` / `wp_trash_post`: elimina el registro indexado.
	 *
	 * @param int $post_id ID del post eliminado o enviado a la papelera.
	 * @return void
	 */
	public function handle_delete_post( int $post_id ): void {
		if ( $post_id > 0 ) {
			$this->repo->delete_by_post_id( $post_id );
		}
	}

	/**
	 * Hook `untrash_post`: vuelve a indexar si el post restaurado es elegible.
	 *
	 * @param int $post_id ID del post restaurado.
	 * @return void
	 */
	public function handle_untrash_post( int $post_id ): void {
		$settings = $this->get_settings();
		if ( empty( $settings['auto_sync_enabled'] ) ) {
			return;
		}

		$post = get_post( $post_id );
		if ( $post instanceof \WP_Post && $this->is_post_eligible( $post ) ) {
			$allowed_types = $this->get_selected_post_types( $settings );
			if ( in_array( $post->post_type, $allowed_types, true ) ) {
				$this->index_post( $post_id );
			}
		}
	}

	/**
	 * Indexa una entrada, página o CPT individual en `{prefix}ciap_knowledge`.
	 *
	 * @param int $post_id ID del post de WordPress.
	 * @return bool
	 */
	public function index_post( int $post_id ): bool {
		$post = get_post( $post_id );
		if ( ! ( $post instanceof \WP_Post ) || ! $this->is_post_eligible( $post ) ) {
			$this->repo->delete_by_post_id( $post_id );
			return false;
		}

		$title = trim( wp_strip_all_tags( get_the_title( $post ) ) );
		if ( '' === $title ) {
			return false;
		}

		$clean_content = $this->extract_clean_content( $post );
		if ( '' === $clean_content ) {
			return false;
		}

		$taxonomy_data = $this->extract_taxonomies( $post );
		$category      = $this->resolve_category( $post, $taxonomy_data['primary_term'] );
		$permalink     = get_permalink( $post );
		$doc_year      = get_the_date( 'Y', $post ) ?: '';
		$site_name     = get_bloginfo( 'name' );
		$post_type_obj = get_post_type_object( $post->post_type );
		$type_label    = $post_type_obj && ! empty( $post_type_obj->labels->singular_name )
			? (string) $post_type_obj->labels->singular_name
			: ucfirst( $post->post_type );

		$citation = sprintf(
			'%s — %s (%s)',
			$type_label,
			$site_name ?: 'Sitio Web',
			get_the_date( 'd/m/Y', $post ) ?: $doc_year
		);

		$record_id = $this->repo->upsert_by_post_id(
			$post_id,
			[
				'title'         => $title,
				'category'      => $category,
				'content'       => $clean_content,
				'citation'      => $citation,
				'author_entity' => $site_name ?: 'Sitio Web',
				'doc_year'      => (string) $doc_year,
				'doc_status'    => 'Publicado',
				'reference_url' => is_string( $permalink ) ? $permalink : '',
				'keywords'      => implode( ', ', $taxonomy_data['keywords'] ),
				'source'        => 'wp_auto',
				'post_id'       => $post_id,
				'is_active'     => 1,
			]
		);

		return false !== $record_id;
	}

	/**
	 * Reindexa el sitio por lotes (invocado vía AJAX con barra de progreso en cPanel).
	 *
	 * @param int  $offset     Desplazamiento actual.
	 * @param int  $batch_size Cantidad de entradas por lote.
	 * @param bool $purge      Si es true en offset 0, limpia entradas `wp_auto` previas.
	 * @return array{processed: int, indexed: int, skipped: int, total: int, next_offset: int, done: bool, percent: int}
	 */
	public function reindex_batch( int $offset = 0, int $batch_size = 25, bool $purge = false ): array {
		$offset     = max( 0, $offset );
		$batch_size = max( 5, min( 100, $batch_size ) );
		$settings   = $this->get_settings();
		$post_types = $this->get_selected_post_types( $settings );

		if ( empty( $post_types ) ) {
			return [
				'processed'   => 0,
				'indexed'     => 0,
				'skipped'     => 0,
				'total'       => 0,
				'next_offset' => 0,
				'done'        => true,
				'percent'     => 100,
			];
		}

		if ( 0 === $offset && $purge ) {
			$this->repo->purge_wp_auto();
		}

		$query = new \WP_Query(
			[
				'post_type'              => $post_types,
				'post_status'            => 'publish',
				'posts_per_page'         => $batch_size,
				'offset'                 => $offset,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'has_password'           => false,
				'no_found_rows'          => false,
				'update_post_term_cache' => true,
				'update_post_meta_cache' => true,
				'fields'                 => 'ids',
			]
		);

		$total     = (int) $query->found_posts;
		$post_ids  = is_array( $query->posts ) ? $query->posts : [];
		$indexed   = 0;
		$skipped   = 0;
		$processed = count( $post_ids );

		foreach ( $post_ids as $pid ) {
			if ( $this->index_post( (int) $pid ) ) {
				++$indexed;
			} else {
				++$skipped;
			}
		}

		$next_offset = $offset + $processed;
		$done        = 0 === $processed || $next_offset >= $total;
		$percent     = $total > 0 ? min( 100, (int) round( ( $next_offset / $total ) * 100 ) ) : 100;

		if ( $done ) {
			$counts = $this->repo->get_counts();
			update_option( 'ciap_last_reindex', current_time( 'mysql' ), false );
			update_option( 'ciap_indexed_count', $counts['wp_auto'], false );
		}

		return [
			'processed'   => $processed,
			'indexed'     => $indexed,
			'skipped'     => $skipped,
			'total'       => $total,
			'next_offset' => $next_offset,
			'done'        => $done,
			'percent'     => $percent,
		];
	}

	/**
	 * Determina si un post cumple todas las reglas de privacidad y elegibilidad.
	 *
	 * @param \WP_Post $post Objeto post.
	 * @return bool
	 */
	private function is_post_eligible( \WP_Post $post ): bool {
		if ( 'publish' !== $post->post_status ) {
			return false;
		}

		if ( ! empty( $post->post_password ) ) {
			return false;
		}

		if ( '1' === (string) get_post_meta( $post->ID, self::EXCLUDE_META_KEY, true ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Limpia el contenido de un post (sin HTML, sin shortcodes, sin bloques ni scripts).
	 *
	 * @param \WP_Post $post Objeto post.
	 * @return string
	 */
	private function extract_clean_content( \WP_Post $post ): string {
		$raw = (string) $post->post_content;

		// Eliminar comentarios de bloques Gutenberg.
		$raw = (string) preg_replace( '/<!--\s*\/?wp:[^>]*-->/', ' ', $raw );

		// Eliminar shortcodes registrados y no registrados.
		$raw = strip_shortcodes( $raw );
		$raw = (string) preg_replace( '/\[[^\]]+\]/', ' ', $raw );

		// Eliminar bloques <script> y <style> completos antes de quitar etiquetas HTML.
		$raw = (string) preg_replace( '#<(script|style)[^>]*>.*?</\1>#is', ' ', $raw );

		$text = html_entity_decode( wp_strip_all_tags( $raw ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = trim( (string) preg_replace( '/\s+/', ' ', $text ) );

		// Usar el extracto manual si el cuerpo quedó vacío (ej. páginas construidas con embeds).
		if ( '' === $text && ! empty( $post->post_excerpt ) ) {
			$text = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $post->post_excerpt ) ) );
		}

		if ( mb_strlen( $text, 'UTF-8' ) > self::MAX_CONTENT_CHARS ) {
			$text = mb_substr( $text, 0, self::MAX_CONTENT_CHARS, 'UTF-8' );
		}

		return $text;
	}

	/**
	 * Extrae términos de taxonomías públicas asociadas al post como palabras clave.
	 *
	 * @param \WP_Post $post Objeto post.
	 * @return array{primary_term: string, keywords: array<int, string>}
	 */
	private function extract_taxonomies( \WP_Post $post ): array {
		$taxonomies   = get_object_taxonomies( $post->post_type, 'objects' );
		$keywords     = [];
		$primary_term = '';

		foreach ( $taxonomies as $tax_slug => $tax_obj ) {
			if ( empty( $tax_obj->public ) ) {
				continue;
			}

			$terms = get_the_terms( $post->ID, $tax_slug );
			if ( ! is_array( $terms ) ) {
				continue;
			}

			foreach ( $terms as $term ) {
				if ( '' === $primary_term && ( 'category' === $tax_slug || ! empty( $tax_obj->hierarchical ) ) ) {
					$primary_term = $term->name;
				}
				$keywords[] = $term->name;
			}
		}

		return [
			'primary_term' => $primary_term,
			'keywords'     => array_values( array_unique( array_filter( $keywords ) ) ),
		];
	}

	/**
	 * Asigna una categoría semántica coherente al contenido indexado de WordPress.
	 *
	 * @param \WP_Post $post         Objeto post.
	 * @param string   $primary_term Término principal de taxonomía si existe.
	 * @return string
	 */
	private function resolve_category( \WP_Post $post, string $primary_term ): string {
		if ( 'post' === $post->post_type ) {
			return 'Noticia / Actualidad';
		}

		if ( '' !== $primary_term ) {
			return mb_substr( $primary_term, 0, 100 );
		}

		return 'Contenido Web';
	}

	/**
	 * Obtiene la configuración actual del plugin.
	 *
	 * @return array<string, mixed>
	 */
	private function get_settings(): array {
		$settings = get_option( 'ciap_settings', [] );
		return is_array( $settings ) ? $settings : [];
	}

	/**
	 * Devuelve los post types habilitados por el administrador y válidos en WordPress.
	 *
	 * @param array<string, mixed> $settings Opciones actuales.
	 * @return array<int, string>
	 */
	private function get_selected_post_types( array $settings ): array {
		$selected  = isset( $settings['indexed_post_types'] ) && is_array( $settings['indexed_post_types'] )
			? $settings['indexed_post_types']
			: [ 'post', 'page' ];
		$available = array_keys( self::get_indexable_post_types() );

		return array_values( array_intersect( array_map( 'sanitize_key', $selected ), $available ) );
	}
}
