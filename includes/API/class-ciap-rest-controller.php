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
	 * Verifica el nonce de seguridad enviado por el frontend.
	 *
	 * Permite consultas de visitantes no autenticados siempre que incluyan un nonce válido
	 * generado por WordPress (`ciap_chat_nonce` o `wp_rest`).
	 *
	 * @param \WP_REST_Request $request Petición REST.
	 * @return bool|\WP_Error
	 */
	public function check_permission( \WP_REST_Request $request ): bool|\WP_Error {
		$ciap_nonce = (string) $request->get_header( 'x_ciap_nonce' );
		if ( '' !== $ciap_nonce && false !== wp_verify_nonce( $ciap_nonce, 'ciap_chat_nonce' ) ) {
			return true;
		}

		$wp_nonce = (string) $request->get_header( 'x_wp_nonce' );
		if ( '' !== $wp_nonce && false !== wp_verify_nonce( $wp_nonce, 'wp_rest' ) ) {
			return true;
		}

		return new \WP_Error(
			'ciap_invalid_nonce',
			__( 'Tu sesión de consulta expiró. Por favor recarga la página e inténtalo nuevamente.', 'chatiapro' ),
			[ 'status' => 403 ]
		);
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
