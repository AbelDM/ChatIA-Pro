<?php
/**
 * Cliente HTTP nativo para proveedores de IA con capa gratuita (Gemini, Groq y OpenAI-compatible).
 *
 * Utiliza exclusivamente `wp_remote_post()` sin SDKs externos ni Composer.
 *
 * @package ChatIAPro\Engine
 */

declare(strict_types=1);

namespace ChatIAPro\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Class AiClient
 */
final class AiClient {

	/**
	 * Endpoint base de Google Gemini API (v1beta).
	 */
	private const GEMINI_BASE_URL = 'https://generativelanguage.googleapis.com/v1beta/models/';

	/**
	 * Endpoint de Groq Chat Completions (OpenAI-compatible).
	 */
	private const GROQ_ENDPOINT = 'https://api.groq.com/openai/v1/chat/completions';

	/**
	 * Tiempo máximo de espera HTTP (segundos).
	 */
	private const TIMEOUT_SECONDS = 25;

	/**
	 * Devuelve los modelos recomendados por proveedor (capa gratuita / open source).
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get_recommended_models(): array {
		return [
			'gemini' => [
				'gemini-3.5-flash-lite' => 'gemini-3.5-flash-lite (Recomendado - Capa gratuita)',
				'gemini-3.8-flash'      => 'gemini-3.8-flash',
			],
			'groq'   => [
				'llama-3.1-8b-instant'    => 'Llama 3.1 8B Instant (Ultra rápido)',
				'llama-3.3-70b-versatile' => 'Llama 3.3 70B Versatile (Alta precisión)',
				'qwen/qwen3-32b'          => 'Qwen 3 32B (Multilingüe)',
			],
			'custom' => [
				'gpt-4o-mini' => 'Modelo OpenAI-compatible personalizado',
			],
		];
	}

	/**
	 * Genera una respuesta de texto llamando al proveedor configurado.
	 *
	 * @param string               $system_prompt Instrucciones del sistema (reglas anti-alucinación).
	 * @param string               $user_prompt   Consulta del usuario enriquecida con contexto RAG.
	 * @param array<string, mixed> $config        Configuración: provider, api_key, model, custom_endpoint, temperature, max_tokens.
	 * @return array{success: bool, text: string, error: string, provider: string, model: string, http_code: int}
	 */
	public function generate( string $system_prompt, string $user_prompt, array $config ): array {
		$provider    = sanitize_key( (string) ( $config['provider'] ?? 'gemini' ) );
		$api_key     = trim( (string) ( $config['api_key'] ?? '' ) );
		$model       = trim( sanitize_text_field( (string) ( $config['model'] ?? '' ) ) );
		$temperature = max( 0.0, min( 1.0, (float) ( $config['temperature'] ?? 0.2 ) ) );
		$max_tokens  = max( 64, min( 4096, (int) ( $config['max_tokens'] ?? 750 ) ) );

		if ( '' === $api_key && 'custom' !== $provider ) {
			return [
				'success'   => false,
				'text'      => '',
				'error'     => 'API Key no configurada.',
				'provider'  => $provider,
				'model'     => $model,
				'http_code' => 0,
			];
		}

		if ( 'gemini' === $provider ) {
			$model = '' !== $model ? $model : 'gemini-3.5-flash-lite';
			return $this->call_gemini( $system_prompt, $user_prompt, $api_key, $model, $temperature, $max_tokens );
		}

		if ( 'groq' === $provider ) {
			$model = '' !== $model ? $model : 'llama-3.1-8b-instant';
			return $this->call_openai_compatible(
				self::GROQ_ENDPOINT,
				$system_prompt,
				$user_prompt,
				$api_key,
				$model,
				$temperature,
				$max_tokens,
				'groq'
			);
		}

		if ( 'custom' === $provider ) {
			$endpoint = esc_url_raw( (string) ( $config['custom_endpoint'] ?? '' ) );
			if ( '' === $endpoint || ! preg_match( '#^https?://#i', $endpoint ) ) {
				return [
					'success'   => false,
					'text'      => '',
					'error'     => 'El endpoint personalizado debe ser una URL válida (http:// o https://).',
					'provider'  => 'custom',
					'model'     => $model,
					'http_code' => 0,
				];
			}

			$model = '' !== $model ? $model : 'gpt-4o-mini';
			return $this->call_openai_compatible(
				$endpoint,
				$system_prompt,
				$user_prompt,
				$api_key,
				$model,
				$temperature,
				$max_tokens,
				'custom'
			);
		}

		return [
			'success'   => false,
			'text'      => '',
			'error'     => 'Proveedor de IA no soportado.',
			'provider'  => $provider,
			'model'     => $model,
			'http_code' => 0,
		];
	}

	/**
	 * Ejecuta una prueba ligera de conectividad y credenciales para el botón "Probar conexión".
	 *
	 * @param array<string, mixed> $config Configuración de proveedor/API Key/modelo.
	 * @return array{success: bool, message: string, latency_ms: int, http_code: int, model: string}
	 */
	public function test_connection( array $config ): array {
		$started_at         = microtime( true );
		$config['max_tokens'] = 32;
		$config['temperature'] = 0.0;

		$result     = $this->generate(
			'Eres una prueba de conectividad. Responde exactamente con la palabra OK.',
			'Responde únicamente: OK',
			$config
		);
		$latency_ms = (int) round( ( microtime( true ) - $started_at ) * 1000 );

		if ( $result['success'] ) {
			return [
				'success'    => true,
				'message'    => sprintf(
					/* translators: 1: Provider name, 2: Model name, 3: Latency in ms. */
					__( 'Conexión exitosa con %1$s (%2$s) en %3$d ms.', 'chatiapro' ),
					strtoupper( $result['provider'] ),
					$result['model'],
					$latency_ms
				),
				'latency_ms' => $latency_ms,
				'http_code'  => $result['http_code'],
				'model'      => $result['model'],
			];
		}

		return [
			'success'    => false,
			'message'    => $result['error'] ?: __( 'No se pudo conectar con el proveedor de IA.', 'chatiapro' ),
			'latency_ms' => $latency_ms,
			'http_code'  => $result['http_code'],
			'model'      => $result['model'],
		];
	}

	/**
	 * Invoca la API nativa de Google Gemini (`generateContent`).
	 *
	 * @param string $system_prompt Prompt de sistema.
	 * @param string $user_prompt   Prompt de usuario con contexto RAG.
	 * @param string $api_key       Clave de API de Google AI Studio.
	 * @param string $model         Nombre del modelo Gemini.
	 * @param float  $temperature   Temperatura (0.0 a 1.0).
	 * @param int    $max_tokens    Máximo de tokens de salida.
	 * @return array{success: bool, text: string, error: string, provider: string, model: string, http_code: int}
	 */
	private function call_gemini(
		string $system_prompt,
		string $user_prompt,
		string $api_key,
		string $model,
		float $temperature,
		int $max_tokens
	): array {
		$clean_model = (string) preg_replace( '#^models/#i', '', trim( $model ) );
		$safe_model  = preg_replace( '/[^a-zA-Z0-9._-]/', '', $clean_model ) ?: 'gemini-3.5-flash-lite';
		$url         = self::GEMINI_BASE_URL . rawurlencode( $safe_model ) . ':generateContent';

		$body = [
			'systemInstruction' => [
				'parts' => [
					[ 'text' => $system_prompt ],
				],
			],
			'contents'          => [
				[
					'role'  => 'user',
					'parts' => [
						[ 'text' => $user_prompt ],
					],
				],
			],
			'generationConfig'  => [
				'temperature'     => $temperature,
				'maxOutputTokens' => $max_tokens,
			],
		];

		$response = wp_remote_post(
			$url,
			[
				'timeout'   => self::TIMEOUT_SECONDS,
				'sslverify' => true,
				'headers'   => [
					'Content-Type'   => 'application/json; charset=utf-8',
					'x-goog-api-key' => $api_key,
				],
				'body'      => wp_json_encode( $body ),
			]
		);

		if ( is_wp_error( $response ) ) {
			return [
				'success'   => false,
				'text'      => '',
				'error'     => 'Error de red con Gemini: ' . $response->get_error_message(),
				'provider'  => 'gemini',
				'model'     => $safe_model,
				'http_code' => 0,
			];
		}

		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body  = (string) wp_remote_retrieve_body( $response );
		$decoded   = json_decode( $raw_body, true );

		if ( $http_code < 200 || $http_code >= 300 || ! is_array( $decoded ) ) {
			$api_err = is_array( $decoded ) && ! empty( $decoded['error']['message'] )
				? sanitize_text_field( (string) $decoded['error']['message'] )
				: 'HTTP ' . $http_code;

			return [
				'success'   => false,
				'text'      => '',
				'error'     => 'Error de Gemini (' . $http_code . '): ' . $api_err,
				'provider'  => 'gemini',
				'model'     => $safe_model,
				'http_code' => $http_code,
			];
		}

		$parts = $decoded['candidates'][0]['content']['parts'] ?? [];
		$texts = [];
		if ( is_array( $parts ) ) {
			foreach ( $parts as $part ) {
				if ( is_array( $part ) && isset( $part['text'] ) && is_string( $part['text'] ) ) {
					$texts[] = $part['text'];
				}
			}
		}

		$answer = trim( implode( "\n", $texts ) );
		if ( '' === $answer ) {
			return [
				'success'   => false,
				'text'      => '',
				'error'     => 'Gemini devolvió una respuesta vacía.',
				'provider'  => 'gemini',
				'model'     => $safe_model,
				'http_code' => $http_code,
			];
		}

		return [
			'success'   => true,
			'text'      => $answer,
			'error'     => '',
			'provider'  => 'gemini',
			'model'     => $safe_model,
			'http_code' => $http_code,
		];
	}

	/**
	 * Invoca un endpoint compatible con OpenAI Chat Completions (Groq o Custom).
	 *
	 * @param string $endpoint      URL completa del endpoint.
	 * @param string $system_prompt Prompt de sistema.
	 * @param string $user_prompt   Prompt de usuario con contexto RAG.
	 * @param string $api_key       Token Bearer (puede ser vacío en servidores locales custom).
	 * @param string $model         Identificador del modelo.
	 * @param float  $temperature   Temperatura.
	 * @param int    $max_tokens    Máximo de tokens de salida.
	 * @param string $provider_name Nombre del proveedor ('groq' | 'custom').
	 * @return array{success: bool, text: string, error: string, provider: string, model: string, http_code: int}
	 */
	private function call_openai_compatible(
		string $endpoint,
		string $system_prompt,
		string $user_prompt,
		string $api_key,
		string $model,
		float $temperature,
		int $max_tokens,
		string $provider_name
	): array {
		$headers = [
			'Content-Type' => 'application/json; charset=utf-8',
		];

		if ( '' !== $api_key ) {
			$headers['Authorization'] = 'Bearer ' . $api_key;
		}

		$body = [
			'model'       => $model,
			'temperature' => $temperature,
			'max_tokens'  => $max_tokens,
			'messages'    => [
				[
					'role'    => 'system',
					'content' => $system_prompt,
				],
				[
					'role'    => 'user',
					'content' => $user_prompt,
				],
			],
		];

		$response = wp_remote_post(
			$endpoint,
			[
				'timeout'   => self::TIMEOUT_SECONDS,
				'sslverify' => true,
				'headers'   => $headers,
				'body'      => wp_json_encode( $body ),
			]
		);

		if ( is_wp_error( $response ) ) {
			return [
				'success'   => false,
				'text'      => '',
				'error'     => 'Error de red (' . strtoupper( $provider_name ) . '): ' . $response->get_error_message(),
				'provider'  => $provider_name,
				'model'     => $model,
				'http_code' => 0,
			];
		}

		$http_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body  = (string) wp_remote_retrieve_body( $response );
		$decoded   = json_decode( $raw_body, true );

		if ( $http_code < 200 || $http_code >= 300 || ! is_array( $decoded ) ) {
			$api_err = is_array( $decoded ) && ! empty( $decoded['error']['message'] )
				? sanitize_text_field( (string) $decoded['error']['message'] )
				: 'HTTP ' . $http_code;

			return [
				'success'   => false,
				'text'      => '',
				'error'     => 'Error de ' . strtoupper( $provider_name ) . ' (' . $http_code . '): ' . $api_err,
				'provider'  => $provider_name,
				'model'     => $model,
				'http_code' => $http_code,
			];
		}

		$answer = trim( (string) ( $decoded['choices'][0]['message']['content'] ?? '' ) );
		if ( '' === $answer ) {
			return [
				'success'   => false,
				'text'      => '',
				'error'     => 'El proveedor devolvió una respuesta vacía.',
				'provider'  => $provider_name,
				'model'     => $model,
				'http_code' => $http_code,
			];
		}

		return [
			'success'   => true,
			'text'      => $answer,
			'error'     => '',
			'provider'  => $provider_name,
			'model'     => $model,
			'http_code' => $http_code,
		];
	}
}
