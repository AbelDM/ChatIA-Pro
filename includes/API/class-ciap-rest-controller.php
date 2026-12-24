<?php
/**
 * Controlador REST API público para las consultas del asistente ChatIA Pro.
 *
 * Expone `POST /wp-json/ciap/v1/chat` con validación de nonce, campo honeypot
 * anti-spam, control de tasa por IP hasheada (RateLimiter) y orquestación RAG/IA.
 *
 * @package ChatIAPro\API
 */

declare(strict_types=1);

namespace ChatIAPro\API;

use ChatIAPro\Activator;
use ChatIAPro\Engine\Orchestrator;
use ChatIAPro\Security\RateLimiter;

defined( 'ABSPATH' ) || exit;

/**
 * Class RestController
 */
final class RestController {

	/**
	 * Namespace de la REST API.
	 */
	public const REST_NAMESPACE = 'ciap/v1';

	/**
	 * Ruta principal del chat.
	 */
	public const CHAT_ROUTE = '/chat';

	/**
	 * Registra el hook `rest_api_init`.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Registra los endpoints REST de ChatIA Pro.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			self::CHAT_ROUTE,
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'handle_chat' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => [
					'question' => [
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => static fn( mixed $val ): string => trim( sanitize_textarea_field( (string) $val ) ),
						'validate_callback' => static function ( mixed $val ): bool|\WP_Error {
							$text = trim( (string) $val );
							$len  = mb_strlen( $text, 'UTF-8' );
							if ( $len < 2 ) {
								return new \WP_Error(
									'ciap_question_too_short',
									__( 'Por favor escribe una consulta más específica.', 'chatiapro' ),
									[ 'status' => 400 ]
								);
							}
							if ( $len > 500 ) {
								return new \WP_Error(
									'ciap_question_too_long',
									__( 'La consulta supera el límite máximo de 500 caracteres.', 'chatiapro' ),
									[ 'status' => 400 ]
								);
							}
							return true;
						},
					],
					'website'  => [
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => static fn( mixed $val ): string => trim( sanitize_text_field( (string) $val ) ),
					],
				],
			]
		);
	}

	/**
	 * Verifica que las peticiones públicas con cabecera Origin/Referer provengan del mismo dominio.
	 *
	 * Compatible con caché de página y visitantes no logueados (no depende de wp_nonce).
	 * La protección contra spam y abuso se refuerza con el campo honeypot y el RateLimiter por IP hasheada.
	 *
	 * @param \WP_REST_Request $request Petición REST.
	 * @return bool|\WP_Error
	 */
	public function check_permission( \WP_REST_Request $request ): bool|\WP_Error {
		$origin  = trim( (string) $request->get_header( 'origin' ) );
		$referer = trim( (string) $request->get_header( 'referer' ) );

		// Si el navegador/proxy omite Origin y Referer (p. ej. Referrer-Policy: no-referrer), permitir y delegar a honeypot + RateLimiter.
		if ( '' === $origin && '' === $referer ) {
			return true;
		}

		$allowed_hosts = $this->get_allowed_hosts();
		$candidate_url = '' !== $origin ? $origin : $referer;
		$candidate_host = $this->normalize_host( (string) wp_parse_url( $candidate_url, PHP_URL_HOST ) );

		if ( '' !== $candidate_host && in_array( $candidate_host, $allowed_hosts, true ) ) {
			return true;
		}

		return new \WP_Error(
			'ciap_forbidden_origin',
			__( 'Solicitud no autorizada desde un origen externo.', 'chatiapro' ),
			[ 'status' => 403 ]
		);
	}

	/**
	 * Devuelve los hosts permitidos derivados de home_url() y site_url().
	 *
	 * @return array<int, string>
	 */
	private function get_allowed_hosts(): array {
		$hosts = array_filter(
			[
				$this->normalize_host( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
				$this->normalize_host( (string) wp_parse_url( site_url(), PHP_URL_HOST ) ),
			]
		);

		$extra = apply_filters( 'ciap_allowed_origins', [] );
		if ( is_array( $extra ) ) {
			foreach ( $extra as $item ) {
				$raw  = (string) $item;
				$host = str_contains( $raw, '://' )
					? (string) wp_parse_url( $raw, PHP_URL_HOST )
					: $raw;
				$norm = $this->normalize_host( $host );
				if ( '' !== $norm ) {
					$hosts[] = $norm;
				}
			}
		}

		return array_values( array_unique( $hosts ) );
	}

	/**
	 * Normaliza un nombre de host en minúsculas sin prefijo www.
	 *
	 * @param string $host Nombre de host.
	 * @return string
	 */
	private function normalize_host( string $host ): string {
		$host = strtolower( trim( $host ) );
		if ( str_starts_with( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}

		return $host;
	}

	/**
	 * Procesa una consulta del chatbot: valida honeypot, aplica rate limiting y ejecuta el orquestador.
	 *
	 * @param \WP_REST_Request $request Petición REST validada.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle_chat( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		// 1. Protección anti-spam (campo honeypot oculto).
		$honeypot = (string) $request->get_param( 'website' );
		if ( '' !== $honeypot ) {
			return new \WP_Error(
				'ciap_spam_detected',
				__( 'Solicitud rechazada por validación de seguridad.', 'chatiapro' ),
				[ 'status' => 400 ]
			);
		}

		// 2. Control de tasa por IP hasheada (anti-abuso de cuota gratuita).
		$settings       = $this->get_settings();
		$limit_per_min  = (int) ( $settings['rate_limit_per_min'] ?? 15 );
		$limit_per_hour = (int) ( $settings['rate_limit_per_hour'] ?? 60 );
		$rate_limiter   = new RateLimiter( $limit_per_min, $limit_per_hour );
		$rate           = $rate_limiter->check_and_increment();

		if ( ! $rate['allowed'] ) {
			$retry_after = max( 1, (int) $rate['retry_after'] );
			$response    = new \WP_REST_Response(
				[
					'code'    => 'ciap_rate_limited',
					'message' => sprintf(
						/* translators: %d: Seconds to wait. */
						__( 'Has realizado demasiadas consultas seguidas. Por favor espera %d segundos e inténtalo de nuevo.', 'chatiapro' ),
						$retry_after
					),
					'data'    => [
						'status'      => 429,
						'retry_after' => $retry_after,
					],
				],
				429
			);
			$response->header( 'Retry-After', (string) $retry_after );
			return $response;
		}

		// 3. Ejecutar el orquestador híbrido (Local RAG o IA + RAG).
		$question     = (string) $request->get_param( 'question' );
		$orchestrator = new Orchestrator();
		$result       = $orchestrator->handle_question( $question, $rate['user_hash'] );

		$response = new \WP_REST_Response(
			[
				'answer'            => $result['answer'],
				'citations'         => $result['citations'],
				'mode_used'         => $result['mode_used'],
				'detected_category' => $result['detected_category'],
				'response_time_ms'  => $result['response_time_ms'],
			],
			200
		);

		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		$response->header( 'X-CIAP-Remaining-Min', (string) $rate['remaining_min'] );

		return $response;
	}

	/**
	 * Devuelve la configuración del plugin combinada con sus valores por defecto.
	 *
	 * @return array<string, mixed>
	 */
	private function get_settings(): array {
		$defaults = Activator::get_default_options();
		$stored   = get_option( 'ciap_settings', [] );

		return is_array( $stored ) ? array_merge( $defaults, $stored ) : $defaults;
	}
}
