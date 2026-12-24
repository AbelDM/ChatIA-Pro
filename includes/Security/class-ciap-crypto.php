<?php
/**
 * Cifrado simétrico autenticado para proteger API Keys en la base de datos.
 *
 * Usa `sodium_crypto_secretbox` (XSalsa20-Poly1305) de forma prioritaria y
 * proporciona respaldo seguro con OpenSSL (AES-256-GCM o AES-256-CBC + HMAC-SHA256)
 * derivado de las llaves criptográficas de WordPress (`AUTH_KEY` / `SECURE_AUTH_SALT`).
 *
 * @package ChatIAPro\Security
 */

declare(strict_types=1);

namespace ChatIAPro\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Class Crypto
 */
final class Crypto {

	/**
	 * Prefijos de formato de cifrado almacenado.
	 */
	private const PREFIX_SODIUM = 'sod:';
	private const PREFIX_GCM    = 'gcm:';
	private const PREFIX_CBC    = 'cbc:';

	/**
	 * Cifra un texto plano (por ejemplo, una API Key) para almacenamiento seguro.
	 *
	 * @param string $plaintext Texto en claro.
	 * @return string Cadena cifrada codificada en base64 con prefijo de esquema.
	 */
	public static function encrypt( string $plaintext ): string {
		$plaintext = trim( $plaintext );
		if ( '' === $plaintext ) {
			return '';
		}

		$key = self::derive_key();

		// 1. Opción preferida: libsodium (incluido en PHP 8.1+).
		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			try {
				$nonce      = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
				$ciphertext = sodium_crypto_secretbox( $plaintext, $nonce, $key );
				return self::PREFIX_SODIUM . base64_encode( $nonce . $ciphertext );
			} catch ( \Throwable ) {
				// Continuar al respaldo OpenSSL si falla por configuración del servidor.
			}
		}

		// 2. Respaldo autenticado: OpenSSL AES-256-GCM.
		if ( function_exists( 'openssl_encrypt' ) && in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
			$iv         = random_bytes( 12 );
			$tag        = '';
			$ciphertext = openssl_encrypt( $plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16 );

			if ( false !== $ciphertext && '' !== $tag ) {
				return self::PREFIX_GCM . base64_encode( $iv . $tag . $ciphertext );
			}
		}

		// 3. Respaldo compatible: OpenSSL AES-256-CBC + HMAC-SHA256 (Encrypt-then-MAC).
		if ( function_exists( 'openssl_encrypt' ) ) {
			$iv         = random_bytes( 16 );
			$ciphertext = openssl_encrypt( $plaintext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );

			if ( false !== $ciphertext ) {
				$mac = hash_hmac( 'sha256', $iv . $ciphertext, $key, true );
				return self::PREFIX_CBC . base64_encode( $iv . $mac . $ciphertext );
			}
		}

		return '';
	}

	/**
	 * Descifra una cadena previamente cifrada por `Crypto::encrypt()`.
	 *
	 * @param string $stored Valor almacenado en la opción de WordPress.
	 * @return string Texto plano o cadena vacía si falla la autenticación/descifrado.
	 */
	public static function decrypt( string $stored ): string {
		$stored = trim( $stored );
		if ( '' === $stored ) {
			return '';
		}

		$key = self::derive_key();

		// Esquema libsodium.
		if ( str_starts_with( $stored, self::PREFIX_SODIUM ) && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$raw = base64_decode( substr( $stored, strlen( self::PREFIX_SODIUM ) ), true );
			if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
				return '';
			}

			$nonce      = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$ciphertext = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

			try {
				$plain = sodium_crypto_secretbox_open( $ciphertext, $nonce, $key );
				return is_string( $plain ) ? $plain : '';
			} catch ( \Throwable ) {
				return '';
			}
		}

		// Esquema AES-256-GCM.
		if ( str_starts_with( $stored, self::PREFIX_GCM ) && function_exists( 'openssl_decrypt' ) ) {
			$raw = base64_decode( substr( $stored, strlen( self::PREFIX_GCM ) ), true );
			if ( false === $raw || strlen( $raw ) <= 28 ) {
				return '';
			}

			$iv         = substr( $raw, 0, 12 );
			$tag        = substr( $raw, 12, 16 );
			$ciphertext = substr( $raw, 28 );
			$plain      = openssl_decrypt( $ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );

			return is_string( $plain ) ? $plain : '';
		}

		// Esquema AES-256-CBC + HMAC-SHA256.
		if ( str_starts_with( $stored, self::PREFIX_CBC ) && function_exists( 'openssl_decrypt' ) ) {
			$raw = base64_decode( substr( $stored, strlen( self::PREFIX_CBC ) ), true );
			if ( false === $raw || strlen( $raw ) <= 48 ) {
				return '';
			}

			$iv         = substr( $raw, 0, 16 );
			$mac        = substr( $raw, 16, 32 );
			$ciphertext = substr( $raw, 48 );
			$expected   = hash_hmac( 'sha256', $iv . $ciphertext, $key, true );

			if ( ! hash_equals( $expected, $mac ) ) {
				return '';
			}

			$plain = openssl_decrypt( $ciphertext, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
			return is_string( $plain ) ? $plain : '';
		}

		return '';
	}

	/**
	 * Devuelve una representación enmascarada segura de la API Key para mostrar en UI.
	 *
	 * @param string $plaintext Clave descifrada.
	 * @return string
	 */
	public static function mask( string $plaintext ): string {
		$plaintext = trim( $plaintext );
		$len       = strlen( $plaintext );

		if ( 0 === $len ) {
			return '';
		}

		if ( $len <= 8 ) {
			return str_repeat( '•', $len );
		}

		return substr( $plaintext, 0, 4 ) . str_repeat( '•', min( 16, $len - 8 ) ) . substr( $plaintext, -4 );
	}

	/**
	 * Deriva una clave binaria de 32 bytes a partir de las constantes seguras de WordPress.
	 *
	 * @return string Clave binaria de 32 bytes.
	 */
	private static function derive_key(): string {
		$material = '';

		if ( defined( 'AUTH_KEY' ) && '' !== (string) AUTH_KEY ) {
			$material .= (string) AUTH_KEY;
		}
		if ( defined( 'SECURE_AUTH_SALT' ) && '' !== (string) SECURE_AUTH_SALT ) {
			$material .= '|' . (string) SECURE_AUTH_SALT;
		}

		if ( '' === $material ) {
			$material = wp_salt( 'auth' );
		}

		return hash( 'sha256', 'ciap_v1_secret:' . $material, true );
	}
}
