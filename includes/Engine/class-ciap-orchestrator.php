<?php
/**
 * Orquestador híbrido de respuestas (Modo Local RAG vs Modo IA Híbrido con RAG).
 *
 * Coordina la recuperación documental en `{prefix}ciap_knowledge`, la inyección de
 * contexto estricto hacia la IA externa (con respaldo automático a Modo Local si falla
 * la API), la construcción de tarjetas de cita y el registro anonimizado en `{prefix}ciap_logs`.
 *
 * @package ChatIAPro\Engine
 */

declare(strict_types=1);

namespace ChatIAPro\Engine;

use ChatIAPro\Activator;
use ChatIAPro\Database\LogsRepo;
use ChatIAPro\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Class Orchestrator
 */
final class Orchestrator {

	/**
	 * Motor de búsqueda local RAG.
	 *
	 * @var RagSearch
	 */
	private RagSearch $rag_search;

	/**
	 * Cliente HTTP de IA externa.
	 *
	 * @var AiClient
	 */
	private AiClient $ai_client;

	/**
	 * Repositorio de analítica local.
	 *
	 * @var LogsRepo
	 */
	private LogsRepo $logs_repo;

	/**
	 * Constructor.
	 *
	 * @param RagSearch|null $rag_search Motor RAG local.
	 * @param AiClient|null  $ai_client  Cliente IA.
	 * @param LogsRepo|null  $logs_repo  Repositorio de logs.
	 */
	public function __construct(
		?RagSearch $rag_search = null,
		?AiClient $ai_client = null,
		?LogsRepo $logs_repo = null
	) {
		$this->rag_search = $rag_search ?? new RagSearch();
		$this->ai_client  = $ai_client ?? new AiClient();
		$this->logs_repo  = $logs_repo ?? new LogsRepo();
	}

	/**
	 * Procesa una pregunta del usuario y devuelve respuesta, citas y metadatos.
	 *
	 * @param string $question  Pregunta recibida desde el frontend.
	 * @param string $user_hash Hash anónimo del visitante (proveniente de RateLimiter).
	 * @return array{
	 *   answer: string,
	 *   citations: array<int, array<string, mixed>>,
	 *   mode_used: string,
	 *   provider: string,
	 *   detected_category: string,
	 *   matched_docs: int,
	 *   response_time_ms: int
	 * }
	 */
	public function handle_question( string $question, string $user_hash = '' ): array {
		$started_at = microtime( true );
		$question   = trim( sanitize_textarea_field( $question ) );
		$settings   = $this->get_merged_settings();

		$top_k         = max( 1, min( 6, (int) ( $settings['rag_top_k'] ?? 4 ) ) );
		$contact_email = sanitize_email( (string) ( $settings['contact_email'] ?? 'comunicacion@infant.org.pe' ) )
			?: 'comunicacion@infant.org.pe';

		// Paso 1: Recuperación documental local (RAG).
		$matches           = $this->rag_search->search( $question, $top_k );
		$citations         = $this->format_citations( $matches );
		$detected_category = ! empty( $matches[0]['category'] ) ? (string) $matches[0]['category'] : '';

		// Paso 2: Decidir flujo (Local vs Híbrido IA + RAG).
		$engine_mode = (string) ( $settings['engine_mode'] ?? 'local' );
		$provider    = sanitize_key( (string) ( $settings['ai_provider'] ?? 'gemini' ) );
		$api_key     = Crypto::decrypt( (string) ( $settings['api_key_encrypted'] ?? '' ) );

		$can_use_ai = ( 'ai_rag' === $engine_mode ) && ( '' !== $api_key || 'custom' === $provider );
		$mode_used  = 'local';
		$answer     = '';
		$used_prov  = '';

		if ( $can_use_ai ) {
			$system_prompt = trim( (string) ( $settings['system_prompt'] ?? '' ) );
			if ( '' === $system_prompt ) {
				$defaults      = Activator::get_default_options();
				$system_prompt = (string) $defaults['system_prompt'];
			}

			$rag_prompt = $this->build_rag_user_prompt( $question, $matches, $contact_email );

			$ai_result = $this->ai_client->generate(
				$system_prompt,
				$rag_prompt,
				[
					'provider'        => $provider,
					'api_key'         => $api_key,
					'model'           => (string) ( $settings['ai_model'] ?? 'gemini-3.5-flash-lite' ),
					'custom_endpoint' => (string) ( $settings['custom_endpoint'] ?? '' ),
					'temperature'     => (float) ( $settings['temperature'] ?? 0.2 ),
					'max_tokens'      => (int) ( $settings['max_tokens'] ?? 750 ),
				]
			);

			if ( $ai_result['success'] && '' !== $ai_result['text'] ) {
				$answer    = $ai_result['text'];
				$mode_used = 'ai_rag';
				$used_prov = $ai_result['provider'];
			} else {
				// Respaldo automático al motor local si falla la cuota o la conexión externa.
				$answer    = $this->rag_search->build_local_answer( $question, $matches, $contact_email );
				$mode_used = 'fallback';
				$used_prov = $provider;
			}
		} else {
			$answer    = $this->rag_search->build_local_answer( $question, $matches, $contact_email );
			$mode_used = 'local';
		}

		$response_time_ms = (int) round( ( microtime( true ) - $started_at ) * 1000 );

		// Paso 3: Registrar consulta anonimizada en analítica local.
		$this->logs_repo->log(
			[
				'question'          => $question,
				'mode_used'         => $mode_used,
				'provider'          => $used_prov,
				'detected_category' => $detected_category,
				'matched_docs'      => count( $matches ),
				'response_time_ms'  => $response_time_ms,
				'user_hash'         => $user_hash,
			]
		);

		return [
			'answer'            => $answer,
			'citations'         => $citations,
			'mode_used'         => $mode_used,
			'provider'          => $used_prov,
			'detected_category' => $detected_category,
			'matched_docs'      => count( $matches ),
			'response_time_ms'  => $response_time_ms,
		];
	}

	/**
	 * Construye el prompt de usuario con los fragmentos documentales recuperados (RAG estricto).
	 *
	 * @param string                           $question      Pregunta del usuario.
	 * @param array<int, array<string, mixed>> $matches       Documentos recuperados.
	 * @param string                           $contact_email Correo oficial de derivación.
	 * @return string
	 */
	private function build_rag_user_prompt( string $question, array $matches, string $contact_email ): string {
		if ( empty( $matches ) ) {
			return sprintf(
				"MENSAJE DE LA PERSONA:\n%s\n\nINFORMACIÓN ENCONTRADA:\nNo aparecieron registros específicos en la base actual.\n\nCÓMO RESPONDER:\nResponde de forma cercana y natural, como en una charla entre dos personas. Cuéntale con honestidad que por ahora no tienes ese dato puntual sobre infancias y adolescencias, no inventes nada, y sugiérele escribir a %s si necesita ayuda directa del equipo.",
				$question,
				$contact_email
			);
		}

		$blocks = [];
		foreach ( $matches as $index => $doc ) {
			$num     = $index + 1;
			$content = trim( wp_strip_all_tags( (string) ( $doc['content'] ?? '' ) ) );
			if ( mb_strlen( $content, 'UTF-8' ) > 1800 ) {
				$content = mb_substr( $content, 0, 1800, 'UTF-8' ) . '…';
			}

			$lines = [
				"[REFERENCIA #{$num}]",
				'Título: ' . (string) ( $doc['title'] ?? '' ),
				'Tema: ' . (string) ( $doc['category'] ?? '' ),
			];

			if ( ! empty( $doc['doc_status'] ) ) {
				$lines[] = 'Estado: ' . (string) $doc['doc_status'];
			}
			if ( ! empty( $doc['doc_year'] ) ) {
				$lines[] = 'Año: ' . (string) $doc['doc_year'];
			}
			if ( ! empty( $doc['author_entity'] ) ) {
				$lines[] = 'Autor / Entidad: ' . (string) $doc['author_entity'];
			}
			if ( ! empty( $doc['citation'] ) ) {
				$lines[] = 'Referencia: ' . (string) $doc['citation'];
			}
			if ( ! empty( $doc['reference_url'] ) ) {
				$lines[] = 'URL: ' . (string) $doc['reference_url'];
			}

			$lines[]  = 'Contenido: ' . $content;
			$blocks[] = implode( "\n", $lines );
		}

		return sprintf(
			"MENSAJE DE LA PERSONA:\n%s\n\nINFORMACIÓN DISPONIBLE (APÓYATE SOLO EN ESTOS DATOS):\n\n%s\n\nCÓMO RESPONDER:\nResponde en español como si conversaras con otra persona: cálido, claro, directo y sin rigidez formal. Recuerda que estás centrado en infancias y adolescencias del Perú y América Latina y no eres un especialista en leyes (si mencionas alguna norma del contexto, explícala en palabras sencillas). No inventes datos que no estén arriba; si falta algún detalle, dilo con naturalidad e invita a escribir a %s.",
			$question,
			implode( "\n\n---\n\n", $blocks ),
			$contact_email
		);
	}

	/**
	 * Transforma los documentos recuperados en tarjetas de cita estructuradas para el frontend.
	 *
	 * @param array<int, array<string, mixed>> $matches Documentos recuperados.
	 * @return array<int, array<string, mixed>>
	 */
	private function format_citations( array $matches ): array {
		$cards = [];

		foreach ( $matches as $doc ) {
			$cards[] = [
				'id'            => (int) ( $doc['id'] ?? 0 ),
				'title'         => (string) ( $doc['title'] ?? '' ),
				'category'      => (string) ( $doc['category'] ?? '' ),
				'badge_type'    => $this->short_badge_label( (string) ( $doc['category'] ?? '' ) ),
				'citation'      => (string) ( $doc['citation'] ?? '' ),
				'author_entity' => (string) ( $doc['author_entity'] ?? '' ),
				'doc_year'      => (string) ( $doc['doc_year'] ?? '' ),
				'doc_status'    => (string) ( $doc['doc_status'] ?? '' ),
				'reference_url' => esc_url_raw( (string) ( $doc['reference_url'] ?? '' ) ),
				'source'        => (string) ( $doc['source'] ?? 'manual' ),
			];
		}

		return $cards;
	}

	/**
	 * Devuelve una etiqueta compacta para el badge visual de la tarjeta de cita.
	 *
	 * @param string $category Categoría documental completa.
	 * @return string
	 */
	private function short_badge_label( string $category ): string {
		$map = [
			'Instrumento Jurídico Internacional' => 'Tratado / ONU',
			'Instrumento Jurídico Nacional'      => 'Ley / Norma',
			'Proyecto de Ley'                    => 'Proyecto de Ley',
			'Dictamen Legislativo'               => 'Dictamen',
			'Investigación / Informe'            => 'Informe',
			'Tesis'                              => 'Tesis',
			'Noticia / Actualidad'               => 'Noticia',
			'Institucional INFANT'               => 'INFANT',
			'Proyectos y Campañas'               => 'Campaña',
			'Contacto y Denuncias'               => 'Orientación',
			'Contenido Web'                      => 'Web',
		];

		return $map[ $category ] ?? ( '' !== $category ? $category : 'Documento' );
	}

	/**
	 * Obtiene la configuración combinada con los valores por defecto.
	 *
	 * @return array<string, mixed>
	 */
	private function get_merged_settings(): array {
		$defaults = Activator::get_default_options();
		$stored   = get_option( 'ciap_settings', [] );

		return is_array( $stored ) ? array_merge( $defaults, $stored ) : $defaults;
	}
}
