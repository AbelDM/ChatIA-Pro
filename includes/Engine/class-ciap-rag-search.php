<?php
/**
 * Motor de búsqueda local y recuperación RAG en español (BM25 / TF-IDF ponderado).
 *
 * Implementado en PHP puro sin dependencias externas para máximo rendimiento
 * en hosting compartido cPanel. Incluye normalización de tildes, eliminación de
 * stopwords en español, lematización ligera y refuerzo para referencias jurídicas.
 *
 * @package ChatIAPro\Engine
 */

declare(strict_types=1);

namespace ChatIAPro\Engine;

use ChatIAPro\Database\KnowledgeRepo;

defined( 'ABSPATH' ) || exit;

/**
 * Class RagSearch
 */
final class RagSearch {

	/**
	 * Parámetros BM25 estándar.
	 */
	private const BM25_K1 = 1.5;
	private const BM25_B  = 0.75;

	/**
	 * Lista de stopwords comunes en español.
	 *
	 * @var array<string, true>
	 */
	private const STOPWORDS = [
		'a' => true, 'acerca' => true, 'ahi' => true, 'al' => true, 'algo' => true,
		'algunas' => true, 'algunos' => true, 'ante' => true, 'antes' => true, 'aqui' => true,
		'asi' => true, 'aun' => true, 'aunque' => true, 'bajo' => true, 'bien' => true,
		'cada' => true, 'casi' => true, 'como' => true, 'con' => true, 'contra' => true,
		'cual' => true, 'cuales' => true, 'cuando' => true, 'cuanto' => true, 'de' => true,
		'del' => true, 'desde' => true, 'donde' => true, 'durante' => true, 'e' => true,
		'el' => true, 'ella' => true, 'ellas' => true, 'ello' => true, 'ellos' => true,
		'en' => true, 'entre' => true, 'era' => true, 'eran' => true, 'es' => true,
		'esa' => true, 'esas' => true, 'ese' => true, 'eso' => true, 'esos' => true,
		'esta' => true, 'estaba' => true, 'estado' => true, 'estan' => true, 'estar' => true,
		'estas' => true, 'este' => true, 'esto' => true, 'estos' => true, 'fue' => true,
		'fueron' => true, 'ha' => true, 'haber' => true, 'habia' => true, 'hace' => true,
		'hacia' => true, 'han' => true, 'hasta' => true, 'hay' => true, 'he' => true,
		'hola' => true, 'la' => true, 'las' => true, 'le' => true, 'les' => true,
		'lo' => true, 'los' => true, 'mas' => true, 'me' => true, 'mi' => true,
		'mis' => true, 'mucho' => true, 'muy' => true, 'nada' => true, 'ni' => true,
		'no' => true, 'nos' => true, 'nosotros' => true, 'nuestra' => true, 'nuestro' => true,
		'o' => true, 'otra' => true, 'otras' => true, 'otro' => true, 'otros' => true,
		'para' => true, 'pero' => true, 'poco' => true, 'podria' => true, 'por' => true,
		'porque' => true, 'puede' => true, 'pueden' => true, 'puedo' => true, 'que' => true,
		'quien' => true, 'quienes' => true, 'quiero' => true, 'saber' => true, 'se' => true,
		'sea' => true, 'segun' => true, 'ser' => true, 'si' => true, 'sido' => true,
		'sin' => true, 'sino' => true, 'sobre' => true, 'solo' => true, 'somos' => true,
		'son' => true, 'soy' => true, 'su' => true, 'sus' => true, 'tambien' => true,
		'tan' => true, 'tanto' => true, 'te' => true, 'tengo' => true, 'tiene' => true,
		'tienen' => true, 'toda' => true, 'todas' => true, 'todo' => true, 'todos' => true,
		'tu' => true, 'tus' => true, 'u' => true, 'un' => true, 'una' => true,
		'unas' => true, 'uno' => true, 'unos' => true, 'usted' => true, 'ustedes' => true,
		'va' => true, 'vamos' => true, 'van' => true, 'vez' => true, 'y' => true,
		'ya' => true, 'yo' => true, 'favor' => true, 'gracias' => true, 'dime' => true,
		'cuenta' => true, 'cuales' => true, 'necesito' => true, 'busco' => true,
	];

	/**
	 * Pesos por campo del documento para puntuación BM25 multicampo.
	 *
	 * @var array<string, float>
	 */
	private const FIELD_WEIGHTS = [
		'title'         => 3.5,
		'keywords'      => 3.0,
		'citation'      => 2.8,
		'category'      => 1.6,
		'author_entity' => 1.5,
		'doc_year'      => 1.4,
		'doc_status'    => 1.2,
		'content'       => 1.0,
	];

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
	 * Busca los documentos más relevantes para la consulta dada usando BM25 ponderado.
	 *
	 * @param string $query     Pregunta del usuario.
	 * @param int    $top_k     Máximo de documentos a devolver (3 a 5 recomendado).
	 * @param float  $min_score Umbral mínimo de relevancia.
	 * @return array<int, array<string, mixed>>
	 */
	public function search( string $query, int $top_k = 4, float $min_score = 0.75 ): array {
		$top_k            = max( 1, min( 10, $top_k ) );
		$normalized_query = $this->normalize_text( $query );
		$query_tokens     = $this->tokenize( $query );

		if ( empty( $query_tokens ) ) {
			return [];
		}

		$docs = $this->repo->get_all_active();
		if ( empty( $docs ) ) {
			return [];
		}

		$total_docs     = count( $docs );
		$doc_term_freqs = [];
		$doc_lengths    = [];
		$doc_freq       = [];
		$total_length   = 0.0;

		// Precomputar frecuencias ponderadas por documento y DF global.
		foreach ( $docs as $idx => $doc ) {
			$weighted_tf = [];
			$doc_len     = 0.0;

			foreach ( self::FIELD_WEIGHTS as $field => $weight ) {
				$raw_val = (string) ( $doc[ $field ] ?? '' );
				if ( '' === $raw_val ) {
					continue;
				}

				$tokens = $this->tokenize( $raw_val );
				if ( empty( $tokens ) ) {
					continue;
				}

				$doc_len += count( $tokens );
				foreach ( $tokens as $token ) {
					$weighted_tf[ $token ] = ( $weighted_tf[ $token ] ?? 0.0 ) + $weight;
				}
			}

			$doc_term_freqs[ $idx ] = $weighted_tf;
			$doc_lengths[ $idx ]    = max( 1.0, $doc_len );
			$total_length          += $doc_lengths[ $idx ];

			foreach ( array_keys( $weighted_tf ) as $unique_term ) {
				$doc_freq[ $unique_term ] = ( $doc_freq[ $unique_term ] ?? 0 ) + 1;
			}
		}

		$avg_doc_len   = max( 1.0, $total_length / $total_docs );
		$unique_qterms = array_values( array_unique( $query_tokens ) );

		// Detectar números normativos explícitos en la consulta (ej. 30403, 27337, 100, 1810, 12, 14).
		preg_match_all( '/\b\d{2,5}\b/', $normalized_query, $num_matches );
		$legal_numbers = array_unique( $num_matches[0] ?? [] );

		$scored = [];

		foreach ( $docs as $idx => $doc ) {
			$score        = 0.0;
			$matched_cnt  = 0;
			$tf_map       = $doc_term_freqs[ $idx ];
			$doc_len      = $doc_lengths[ $idx ];
			$norm_factor  = 1.0 - self::BM25_B + self::BM25_B * ( $doc_len / $avg_doc_len );

			foreach ( $unique_qterms as $term ) {
				if ( ! isset( $tf_map[ $term ] ) ) {
					continue;
				}

				++$matched_cnt;
				$tf  = $tf_map[ $term ];
				$df  = $doc_freq[ $term ] ?? 1;
				$idf = log( 1.0 + ( ( $total_docs - $df + 0.5 ) / ( $df + 0.5 ) ) );

				$bm25   = $idf * ( ( $tf * ( self::BM25_K1 + 1.0 ) ) / ( $tf + self::BM25_K1 * $norm_factor ) );
				$score += $bm25;
			}

			if ( $score <= 0.0 ) {
				continue;
			}

			// Refuerzo por cobertura de términos de la consulta.
			$coverage = $matched_cnt / count( $unique_qterms );
			$score   *= ( 0.75 + 0.5 * $coverage );

			// Refuerzo por coincidencia exacta de frase normalizada en título, cita o palabras clave.
			$title_norm    = $this->normalize_text( (string) ( $doc['title'] ?? '' ) );
			$citation_norm = $this->normalize_text( (string) ( $doc['citation'] ?? '' ) );
			$keywords_norm = $this->normalize_text( (string) ( $doc['keywords'] ?? '' ) );

			if ( strlen( $normalized_query ) >= 6 ) {
				if ( str_contains( $title_norm, $normalized_query ) || str_contains( $citation_norm, $normalized_query ) ) {
					$score += 4.0;
				} elseif ( str_contains( $keywords_norm, $normalized_query ) ) {
					$score += 2.5;
				}
			}

			// Refuerzo de alta precisión para números de ley, artículos o líneas de atención.
			if ( ! empty( $legal_numbers ) ) {
				$haystack = $title_norm . ' ' . $citation_norm . ' ' . $keywords_norm;
				foreach ( $legal_numbers as $num ) {
					if ( preg_match( '/\b' . preg_quote( $num, '/' ) . '\b/', $haystack ) ) {
						$score += 5.0;
					}
				}
			}

			if ( $score >= $min_score ) {
				$doc['score']   = round( $score, 4 );
				$doc['excerpt'] = $this->make_excerpt( (string) ( $doc['content'] ?? '' ), 420 );
				$scored[]       = $doc;
			}
		}

		if ( empty( $scored ) ) {
			return [];
		}

		usort(
			$scored,
			static fn( array $a, array $b ): int => $b['score'] <=> $a['score']
		);

		return array_slice( $scored, 0, $top_k );
	}

	/**
	 * Construye una respuesta fundamentada en modo Local (sin APIs externas) o como respaldo.
	 *
	 * @param string                           $query         Pregunta original del usuario.
	 * @param array<int, array<string, mixed>> $matches       Documentos recuperados por `search()`.
	 * @param string                           $contact_email Correo oficial de derivación.
	 * @return string
	 */
	public function build_local_answer( string $query, array $matches, string $contact_email = 'comunicacion@infant.org.pe' ): string {
		$contact_email = sanitize_email( $contact_email ) ?: 'comunicacion@infant.org.pe';

		if ( empty( $matches ) ) {
			return sprintf(
				"No encontré un documento o registro específico en nuestra base de conocimiento que responda con precisión a \"%s\".\n\nPara recibir orientación institucional directa o solicitar información sobre un documento específico, puedes escribir a %s.",
				sanitize_text_field( $query ),
				$contact_email
			);
		}

		$primary = $matches[0];
		$parts   = [];

		$header = (string) ( $primary['title'] ?? '' );
		$meta   = [];
		if ( ! empty( $primary['category'] ) ) {
			$meta[] = (string) $primary['category'];
		}
		if ( ! empty( $primary['doc_status'] ) ) {
			$meta[] = 'Estado: ' . (string) $primary['doc_status'];
		}
		if ( ! empty( $primary['doc_year'] ) ) {
			$meta[] = 'Año: ' . (string) $primary['doc_year'];
		}

		if ( '' !== $header ) {
			$parts[] = '**' . $header . '**' . ( ! empty( $meta ) ? ' (' . implode( ' · ', $meta ) . ')' : '' );
		}

		$clean_body = trim( wp_strip_all_tags( (string) ( $primary['content'] ?? '' ) ) );
		$parts[]    = $this->make_excerpt( $clean_body, 950 );

		if ( ! empty( $primary['citation'] ) || ! empty( $primary['author_entity'] ) ) {
			$ref_bits = array_filter(
				[
					(string) ( $primary['citation'] ?? '' ),
					(string) ( $primary['author_entity'] ?? '' ),
				]
			);
			$parts[] = 'Fuente: ' . implode( ' — ', $ref_bits ) . '.';
		}

		// Si existen otros documentos muy relacionados, ofrecer resumen breve complementario.
		if ( count( $matches ) > 1 ) {
			$related_lines = [];
			$top_score     = (float) ( $primary['score'] ?? 1.0 );

			for ( $i = 1; $i < min( 3, count( $matches ) ); $i++ ) {
				$rel = $matches[ $i ];
				if ( (float) ( $rel['score'] ?? 0.0 ) < ( $top_score * 0.45 ) ) {
					continue;
				}

				$rel_meta = array_filter(
					[
						(string) ( $rel['doc_status'] ?? '' ),
						(string) ( $rel['doc_year'] ?? '' ),
					]
				);
				$suffix   = ! empty( $rel_meta ) ? ' (' . implode( ', ', $rel_meta ) . ')' : '';
				$related_lines[] = '• ' . (string) $rel['title'] . $suffix;
			}

			if ( ! empty( $related_lines ) ) {
				$parts[] = "También puede interesarte:\n" . implode( "\n", $related_lines );
			}
		}

		return implode( "\n\n", $parts );
	}

	/**
	 * Normaliza texto en español: minúsculas, sin tildes, sin HTML ni símbolos extraños.
	 *
	 * @param string $text Texto de entrada.
	 * @return string
	 */
	public function normalize_text( string $text ): string {
		$text = wp_strip_all_tags( $text );
		$text = mb_strtolower( $text, 'UTF-8' );

		$replacements = [
			'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a',
			'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
			'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
			'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
			'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
			'ñ' => 'n', '°' => ' ', 'º' => ' ', 'ª' => ' ',
		];

		$text = strtr( $text, $replacements );
		$text = (string) preg_replace( '/[^a-z0-9\s]/', ' ', $text );
		$text = (string) preg_replace( '/\s+/', ' ', $text );

		return trim( $text );
	}

	/**
	 * Tokeniza texto en español eliminando stopwords y aplicando lematización ligera.
	 *
	 * @param string $text Texto a tokenizar.
	 * @return array<int, string>
	 */
	public function tokenize( string $text ): array {
		$normalized = $this->normalize_text( $text );
		if ( '' === $normalized ) {
			return [];
		}

		$raw_tokens = explode( ' ', $normalized );
		$tokens     = [];

		foreach ( $raw_tokens as $token ) {
			$len = strlen( $token );
			if ( $len < 2 ) {
				continue;
			}

			if ( isset( self::STOPWORDS[ $token ] ) ) {
				continue;
			}

			// Conservar números y siglas cortas intactas (ej. cdn, onu, cem, 100, 30403).
			if ( ctype_digit( $token ) || $len <= 3 ) {
				$tokens[] = $token;
				continue;
			}

			$tokens[] = $this->stem_spanish( $token );
		}

		return $tokens;
	}

	/**
	 * Lematización ligera para plurales y sufijos frecuentes en español jurídico/institucional.
	 *
	 * @param string $word Palabra normalizada en minúsculas.
	 * @return string
	 */
	private function stem_spanish( string $word ): string {
		$len = strlen( $word );
		if ( $len <= 4 ) {
			return $word;
		}

		// Plurales terminados en -ces (ej. jueces -> juez, directrices -> directriz).
		if ( str_ends_with( $word, 'ces' ) && $len > 5 ) {
			return substr( $word, 0, -3 ) . 'z';
		}

		// Plurales terminados en -iones (ej. observaciones -> observacion, investigaciones -> investigacion).
		if ( str_ends_with( $word, 'iones' ) && $len > 7 ) {
			return substr( $word, 0, -2 );
		}

		// Plurales terminados en -es después de consonante (ej. leyes -> ley, derechos -> derecho).
		if ( str_ends_with( $word, 'es' ) && $len > 5 ) {
			$base = substr( $word, 0, -2 );
			if ( ! preg_match( '/[aeiou]$/', $base ) ) {
				return $base;
			}
		}

		// Plural simple terminado en -s (ej. ninos -> nino, adolescentes -> adolescente, normas -> norma).
		if ( str_ends_with( $word, 's' ) && $len > 4 && ! str_ends_with( $word, 'is' ) ) {
			return substr( $word, 0, -1 );
		}

		return $word;
	}

	/**
	 * Genera un extracto limpio respetando límites de palabras.
	 *
	 * @param string $text       Texto origen.
	 * @param int    $max_length Longitud máxima aproximada.
	 * @return string
	 */
	private function make_excerpt( string $text, int $max_length = 420 ): string {
		$clean = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) );
		if ( mb_strlen( $clean, 'UTF-8' ) <= $max_length ) {
			return $clean;
		}

		$slice      = mb_substr( $clean, 0, $max_length, 'UTF-8' );
		$last_space = mb_strrpos( $slice, ' ', 0, 'UTF-8' );

		if ( false !== $last_space && $last_space > (int) ( $max_length * 0.6 ) ) {
			$slice = mb_substr( $slice, 0, $last_space, 'UTF-8' );
		}

		return rtrim( $slice, ".,;: " ) . '…';
	}
}
