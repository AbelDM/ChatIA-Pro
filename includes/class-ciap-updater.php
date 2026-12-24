<?php
/**
 * Sistema de auto-actualización nativa desde GitHub para ChatIA Pro.
 *
 * Consulta el manifiesto público `info.json` mediante `wp_remote_get()` con caché
 * en transient y se integra con los filtros nativos `pre_set_site_transient_update_plugins`
 * y `plugins_api` de WordPress.
 *
 * @package ChatIAPro
 */

declare(strict_types=1);

namespace ChatIAPro;

defined( 'ABSPATH' ) || exit;

/**
 * Class Updater
 */
final class Updater {

	/**
	 * URL por defecto del manifiesto JSON público en GitHub.
	 */
	private const DEFAULT_INFO_URL = 'https://raw.githubusercontent.com/AbelDM/wp-plugins-updates/main/chatiapro/info.json';

	/**
	 * Clave de transient para almacenar la respuesta remota.
	 */
	private const CACHE_KEY = 'ciap_github_update_info';

	/**
	 * Tiempo de caché para respuestas válidas (12 horas).
	 */
	private const CACHE_TTL = 43200;

	/**
	 * Tiempo de espera tras un error de red para no degradar wp-admin (30 minutos).
	 */
	private const ERROR_BACKOFF_TTL = 1800;

	/**
	 * Ruta al archivo principal del plugin.
	 *
	 * @var string
	 */
	private string $plugin_file;

	/**
	 * Basename del plugin (ej. chatiapro/chatiapro.php).
	 *
	 * @var string
	 */
	private string $plugin_basename;

	/**
	 * Slug del plugin (chatiapro).
	 *
	 * @var string
	 */
	private string $plugin_slug;

	/**
	 * Versión actualmente instalada.
	 *
	 * @var string
	 */
	private string $current_version;

	/**
	 * Constructor.
	 *
	 * @param string $plugin_file     Ruta absoluta a chatiapro.php.
	 * @param string $current_version Versión actual del plugin.
	 */
	public function __construct( string $plugin_file, string $current_version ) {
		$this->plugin_file     = $plugin_file;
		$this->plugin_basename = plugin_basename( $plugin_file );
		$this->plugin_slug     = dirname( $this->plugin_basename );
		$this->current_version = $current_version;
	}

	/**
	 * Registra los hooks de actualización en WordPress.
	 *
	 * @return void
	 */
	public function init(): void {
		add_filter( 'pre_set_site_transient_update_plugins', [ $this, 'check_for_update' ] );
		add_filter( 'plugins_api', [ $this, 'plugin_info' ], 20, 3 );
		add_action( 'upgrader_process_complete', [ $this, 'purge_cache_after_upgrade' ], 10, 2 );
		add_filter( 'plugin_row_meta', [ $this, 'add_check_update_link' ], 10, 2 );
		add_action( 'admin_init', [ $this, 'handle_manual_update_check' ] );
	}

	/**
	 * Devuelve la URL del archivo info.json (personalizable mediante filtro).
	 *
	 * @return string
	 */
	private function get_info_url(): string {
		$url = (string) apply_filters( 'ciap_updater_info_url', self::DEFAULT_INFO_URL );
		return esc_url_raw( $url );
	}

	/**
	 * Obtiene y valida el manifiesto remoto desde GitHub (con caché en transient).
	 *
	 * Formato esperado de `info.json`:
	 * {
	 *   "name": "ChatIA Pro",
	 *   "slug": "chatiapro",
	 *   "version": "1.1.0",
	 *   "download_url": "https://github.com/wp-plugins-updates/chatiapro/releases/download/v1.1.0/chatiapro.zip",
	 *   "homepage": "https://github.com/wp-plugins-updates/chatiapro",
	 *   "requires": "6.4",
	 *   "tested": "6.7",
	 *   "requires_php": "8.1",
	 *   "last_updated": "2026-12-24 12:00:00",
	 *   "author": "Abel Daza",
	 *   "sections": { "description": "...", "changelog": "..." }
	 * }
	 *
	 * @param bool $force_refresh Si es true, omite la caché local.
	 * @return array<string, mixed>|null
	 */
	public function get_remote_info( bool $force_refresh = false ): ?array {
		if ( ! $force_refresh ) {
			$cached = get_site_transient( self::CACHE_KEY );
			if ( 'error' === $cached ) {
				return null;
			}
			if ( is_array( $cached ) && ! empty( $cached['version'] ) ) {
				return $cached;
			}
		}

		$info_url = $this->get_info_url();
		if ( '' === $info_url || ! str_starts_with( $info_url, 'https://' ) ) {
			return null;
		}

		$response = wp_remote_get(
			$info_url,
			[
				'timeout'   => 10,
				'sslverify' => true,
				'headers'   => [
					'Accept'     => 'application/json',
					'User-Agent' => 'ChatIAPro/' . $this->current_version . '; ' . home_url( '/' ),
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			set_site_transient( self::CACHE_KEY, 'error', self::ERROR_BACKOFF_TTL );
			return null;
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$body        = (string) wp_remote_retrieve_body( $response );

		if ( 200 !== $status_code || '' === trim( $body ) ) {
			set_site_transient( self::CACHE_KEY, 'error', self::ERROR_BACKOFF_TTL );
			return null;
		}

		$data = json_decode( $body, true );
		if ( ! is_array( $data ) || empty( $data['version'] ) || empty( $data['download_url'] ) ) {
			set_site_transient( self::CACHE_KEY, 'error', self::ERROR_BACKOFF_TTL );
			return null;
		}

		$download_url = esc_url_raw( (string) $data['download_url'] );
		if ( ! str_starts_with( $download_url, 'https://' ) ) {
			set_site_transient( self::CACHE_KEY, 'error', self::ERROR_BACKOFF_TTL );
			return null;
		}

		$sanitized = [
			'name'         => sanitize_text_field( (string) ( $data['name'] ?? 'ChatIA Pro' ) ),
			'slug'         => sanitize_key( (string) ( $data['slug'] ?? $this->plugin_slug ) ),
			'version'      => sanitize_text_field( (string) $data['version'] ),
			'download_url' => $download_url,
			'homepage'     => esc_url_raw( (string) ( $data['homepage'] ?? 'https://github.com/AbelDM/ChatIA-Pro' ) ),
			'requires'     => sanitize_text_field( (string) ( $data['requires'] ?? CIAP_MIN_WP ) ),
			'tested'       => sanitize_text_field( (string) ( $data['tested'] ?? '' ) ),
			'requires_php' => sanitize_text_field( (string) ( $data['requires_php'] ?? CIAP_MIN_PHP ) ),
			'last_updated' => sanitize_text_field( (string) ( $data['last_updated'] ?? '' ) ),
			'author'       => wp_kses_post( (string) ( $data['author'] ?? 'Abel Daza' ) ),
			'sections'     => [],
			'banners'      => [],
			'icons'        => [],
		];

		if ( ! empty( $data['sections'] ) && is_array( $data['sections'] ) ) {
			foreach ( $data['sections'] as $section_key => $section_html ) {
				$sanitized['sections'][ sanitize_key( (string) $section_key ) ] = wp_kses_post( (string) $section_html );
			}
		}

		if ( ! empty( $data['banners'] ) && is_array( $data['banners'] ) ) {
			foreach ( [ 'low', 'high' ] as $banner_size ) {
				if ( ! empty( $data['banners'][ $banner_size ] ) ) {
					$sanitized['banners'][ $banner_size ] = esc_url_raw( (string) $data['banners'][ $banner_size ] );
				}
			}
		}

		if ( ! empty( $data['icons'] ) && is_array( $data['icons'] ) ) {
			foreach ( [ '1x', '2x', 'svg' ] as $icon_size ) {
				if ( ! empty( $data['icons'][ $icon_size ] ) ) {
					$sanitized['icons'][ $icon_size ] = esc_url_raw( (string) $data['icons'][ $icon_size ] );
				}
			}
		}

		set_site_transient( self::CACHE_KEY, $sanitized, self::CACHE_TTL );

		return $sanitized;
	}

	/**
	 * Inyecta información de actualización en el transient nativo de WordPress.
	 *
	 * @param mixed $transient Objeto transient de actualizaciones de plugins.
	 * @return mixed
	 */
	public function check_for_update( mixed $transient ): mixed {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}

		$remote = $this->get_remote_info();
		if ( null === $remote ) {
			return $transient;
		}

		global $wp_version;

		$has_newer_version = version_compare( $this->current_version, (string) $remote['version'], '<' );
		$wp_compatible     = empty( $remote['requires'] ) || version_compare( (string) $wp_version, (string) $remote['requires'], '>=' );
		$php_compatible    = empty( $remote['requires_php'] ) || version_compare( PHP_VERSION, (string) $remote['requires_php'], '>=' );

		$update_obj               = new \stdClass();
		$update_obj->id           = $this->plugin_basename;
		$update_obj->slug         = $this->plugin_slug;
		$update_obj->plugin       = $this->plugin_basename;
		$update_obj->new_version  = $remote['version'];
		$update_obj->url          = $remote['homepage'];
		$update_obj->package      = $remote['download_url'];
		$update_obj->tested       = $remote['tested'];
		$update_obj->requires     = $remote['requires'];
		$update_obj->requires_php = $remote['requires_php'];

		if ( ! empty( $remote['icons'] ) ) {
			$update_obj->icons = $remote['icons'];
		}

		if ( $has_newer_version && $wp_compatible && $php_compatible ) {
			$transient->response[ $this->plugin_basename ] = $update_obj;
			unset( $transient->no_update[ $this->plugin_basename ] );
		} else {
			$transient->no_update[ $this->plugin_basename ] = $update_obj;
			unset( $transient->response[ $this->plugin_basename ] );
		}

		return $transient;
	}

	/**
	 * Proporciona los detalles del plugin para el modal "Ver detalles de la versión".
	 *
	 * @param false|object|array<string, mixed> $result Resultado actual del filtro.
	 * @param string                            $action Acción solicitada.
	 * @param object                            $args   Argumentos de la consulta.
	 * @return false|object|array<string, mixed>
	 */
	public function plugin_info( mixed $result, string $action, object $args ): mixed {
		if ( 'plugin_information' !== $action ) {
			return $result;
		}

		if ( empty( $args->slug ) || $args->slug !== $this->plugin_slug ) {
			return $result;
		}

		$remote = $this->get_remote_info();
		if ( null === $remote ) {
			return $result;
		}

		$info                = new \stdClass();
		$info->name          = $remote['name'];
		$info->slug          = $this->plugin_slug;
		$info->version       = $remote['version'];
		$info->author        = $remote['author'];
		$info->homepage      = $remote['homepage'];
		$info->requires      = $remote['requires'];
		$info->tested        = $remote['tested'];
		$info->requires_php  = $remote['requires_php'];
		$info->last_updated  = $remote['last_updated'];
		$info->download_link = $remote['download_url'];
		$info->sections      = ! empty( $remote['sections'] )
			? $remote['sections']
			: [
				'description' => esc_html__( 'ChatIA Pro: asistente híbrido RAG + IA para WordPress.', 'chatiapro' ),
			];

		if ( ! empty( $remote['banners'] ) ) {
			$info->banners = $remote['banners'];
		}

		return $info;
	}

	/**
	 * Limpia la caché de actualización cuando WordPress finaliza la actualización del plugin.
	 *
	 * @param \WP_Upgrader        $upgrader Instancia del actualizador.
	 * @param array<string,mixed> $options  Detalles de la actualización.
	 * @return void
	 */
	public function purge_cache_after_upgrade( \WP_Upgrader $upgrader, array $options ): void {
		if (
			isset( $options['action'], $options['type'] )
			&& 'update' === $options['action']
			&& 'plugin' === $options['type']
		) {
			delete_site_transient( self::CACHE_KEY );
		}
	}

	/**
	 * Añade un enlace "Buscar actualizaciones" en la fila del plugin dentro de wp-admin/plugins.php.
	 *
	 * @param array<int, string> $links Metadatos actuales de la fila.
	 * @param string             $file  Basename del plugin en la fila.
	 * @return array<int, string>
	 */
	public function add_check_update_link( array $links, string $file ): array {
		if ( $file !== $this->plugin_basename || ! current_user_can( 'update_plugins' ) ) {
			return $links;
		}

		$check_url = wp_nonce_url(
			admin_url( 'plugins.php?ciap_check_updates=1' ),
			'ciap_manual_update_check'
		);

		$links[] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $check_url ),
			esc_html__( 'Buscar actualizaciones', 'chatiapro' )
		);

		return $links;
	}

	/**
	 * Procesa la comprobación manual de actualizaciones con validación de nonce y permisos.
	 *
	 * @return void
	 */
	public function handle_manual_update_check(): void {
		if ( empty( $_GET['ciap_check_updates'] ) ) {
			return;
		}

		if ( ! current_user_can( 'update_plugins' ) ) {
			return;
		}

		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'ciap_manual_update_check' ) ) {
			return;
		}

		delete_site_transient( self::CACHE_KEY );
		delete_site_transient( 'update_plugins' );
		$this->get_remote_info( true );
		wp_update_plugins();

		wp_safe_redirect( admin_url( 'plugins.php?ciap_update_checked=1' ) );
		exit;
	}
}
