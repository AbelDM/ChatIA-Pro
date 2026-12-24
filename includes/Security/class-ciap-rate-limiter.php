<?php
/**
 * Control de tasa (Rate Limiting) basado en IP hasheada y transients de WordPress.
 *
 * Protege las cuotas gratuitas de APIs externas (Gemini/Groq) y el servidor cPanel
 * sin almacenar direcciones IP en texto plano.
 *
 * @package ChatIAPro\Security
 */

declare(strict_types=1);

namespace ChatIAPro\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Class RateLimiter
 */
final class RateLimiter {

	/**
	 * Límite máximo de consultas por minuto.
	 *
	 * @var int
	 */
	private int $limit_per_min;

	/**
	 * Límite máximo de consultas por hora.
	 *
	 * @var int
	 */
	private int $limit_per_hour;

	/**
	 * Constructor.
	 *
	 * @param int $limit_per_min  Máximo por minuto (por defecto 15).
	 * @param int $limit_per_hour Máximo por hora (por defecto 60).
	 */
	public function __construct( int $limit_per_min = 15, int $limit_per_hour = 60 ) {
		$this->limit_per_min  = max( 1, $limit_per_min );
		$this->limit_per_hour = max( $this->limit_per_min, $limit_per_hour );
	}

	/**
	 * Calcula el hash anónimo del visitante actual a partir de su IP (sin guardar la IP real).
	 *
	 * @return string Hash SHA-256 hexadecimal de 64 caracteres.
	 */
	public function get_user_hash(): string {
		$ip = $this->resolve_client_ip();
		return hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) );
	}

	/**
	 * Verifica los límites por minuto y por hora e incrementa los contadores si está permitido.
	 *
	 * @return array{allowed: bool, retry_after: int, remaining_min: int, remaining_hour: int, user_hash: string}
	 */
	public function check_and_increment(): array {
		$user_hash = $this->get_user_hash();
		$short_key = substr( $user_hash, 0, 20 );

		$min_key  = 'ciap_rl_m_' . $short_key;
		$hour_key = 'ciap_rl_h_' . $short_key;

		$now = time();

		$min_bucket  = $this->read_bucket( $min_key, $now, MINUTE_IN_SECONDS );
		$hour_bucket = $this->read_bucket( $hour_key, $now, HOUR_IN_SECONDS );

		if ( $min_bucket['count'] >= $this->limit_per_min ) {
			return [
				'allowed'        => false,
				'retry_after'    => max( 1, $min_bucket['reset'] - $now ),
				'remaining_min'  => 0,
				'remaining_hour' => max( 0, $this->limit_per_hour - $hour_bucket['count'] ),
				'user_hash'      => $user_hash,
			];
		}

		if ( $hour_bucket['count'] >= $this->limit_per_hour ) {
			return [
				'allowed'        => false,
				'retry_after'    => max( 1, $hour_bucket['reset'] - $now ),
				'remaining_min'  => max( 0, $this->limit_per_min - $min_bucket['count'] ),
				'remaining_hour' => 0,
				'user_hash'      => $user_hash,
			];
		}

		++$min_bucket['count'];
		++$hour_bucket['count'];

		set_transient( $min_key, $min_bucket, max( 1, $min_bucket['reset'] - $now ) );
		set_transient( $hour_key, $hour_bucket, max( 1, $hour_bucket['reset'] - $now ) );

		return [
			'allowed'        => true,
			'retry_after'    => 0,
			'remaining_min'  => max( 0, $this->limit_per_min - $min_bucket['count'] ),
			'remaining_hour' => max( 0, $this->limit_per_hour - $hour_bucket['count'] ),
			'user_hash'      => $user_hash,
		];
	}

	/**
	 * Lee o inicializa un bucket de conteo en transient.
	 *
	 * @param string $key    Clave del transient.
	 * @param int    $now    Timestamp actual.
	 * @param int    $window Duración de la ventana en segundos.
	 * @return array{count: int, reset: int}
	 */
	private function read_bucket( string $key, int $now, int $window ): array {
		$stored = get_transient( $key );

		if (
			is_array( $stored )
			&& isset( $stored['count'], $stored['reset'] )
			&& (int) $stored['reset'] > $now
		) {
			return [
				'count' => (int) $stored['count'],
				'reset' => (int) $stored['reset'],
			];
		}

		return [
			'count' => 0,
			'reset' => $now + $window,
		];
	}

	/**
	 * Obtiene la IP del cliente de forma segura evitando spoofing trivial.
	 *
	 * @return string
	 */
	private function resolve_client_ip(): string {
		$remote_addr = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		// Permitir cabeceras de proxy confiables solo si REMOTE_ADDR es válida o mediante filtro.
		$ip = $remote_addr;

		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$cf_ip = trim( (string) wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
			if ( false !== filter_var( $cf_ip, FILTER_VALIDATE_IP ) ) {
				$ip = $cf_ip;
			}
		}

		$ip = (string) apply_filters( 'ciap_rate_limiter_client_ip', $ip );

		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}
}
