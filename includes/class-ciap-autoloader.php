<?php
/**
 * Autoloader PSR-4 adaptado a la convención de nombres de WordPress para ChatIA Pro.
 *
 * Mapea el namespace raíz `ChatIAPro\` hacia `includes/`, convirtiendo nombres de clase
 * como `ChatIAPro\Engine\RagSearch` en `includes/Engine/class-ciap-rag-search.php`.
 *
 * @package ChatIAPro
 */

declare(strict_types=1);

namespace ChatIAPro;

defined( 'ABSPATH' ) || exit;

/**
 * Class Autoloader
 */
final class Autoloader {

	/**
	 * Namespace raíz del plugin.
	 */
	private const PREFIX = 'ChatIAPro\\';

	/**
	 * Indica si el autoloader ya fue registrado.
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * Registra el autoloader en SPL.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( self::$registered ) {
			return;
		}

		spl_autoload_register( [ self::class, 'autoload' ] );
		self::$registered = true;
	}

	/**
	 * Resuelve y carga el archivo PHP correspondiente a una clase del namespace ChatIAPro\.
	 *
	 * @param string $class Nombre completo de la clase con namespace.
	 * @return void
	 */
	public static function autoload( string $class ): void {
		$prefix_length = strlen( self::PREFIX );

		if ( strncmp( self::PREFIX, $class, $prefix_length ) !== 0 ) {
			return;
		}

		$relative_class = substr( $class, $prefix_length );
		if ( '' === $relative_class ) {
			return;
		}

		$segments   = explode( '\\', $relative_class );
		$class_name = array_pop( $segments );

		// Validar que no existan intentos de directory traversal en el namespace.
		foreach ( $segments as $segment ) {
			if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $segment ) ) {
				return;
			}
		}

		if ( null === $class_name || ! preg_match( '/^[A-Za-z0-9_]+$/', $class_name ) ) {
			return;
		}

		$kebab_name = self::to_kebab_case( $class_name );
		$sub_dir    = ! empty( $segments ) ? implode( DIRECTORY_SEPARATOR, $segments ) . DIRECTORY_SEPARATOR : '';
		$base_dir   = CIAP_PLUGIN_DIR . 'includes' . DIRECTORY_SEPARATOR;

		// Convención principal: class-ciap-{nombre}.php
		$file_path = $base_dir . $sub_dir . 'class-ciap-' . $kebab_name . '.php';

		if ( is_readable( $file_path ) ) {
			require_once $file_path;
			return;
		}

		// Soporte secundario para interfaces o traits si se añaden en el futuro.
		$alt_prefixes = [ 'interface-ciap-', 'trait-ciap-' ];
		foreach ( $alt_prefixes as $alt_prefix ) {
			$alt_path = $base_dir . $sub_dir . $alt_prefix . $kebab_name . '.php';
			if ( is_readable( $alt_path ) ) {
				require_once $alt_path;
				return;
			}
		}
	}

	/**
	 * Convierte nombres PascalCase o Snake_Case a kebab-case.
	 *
	 * Ejemplos:
	 * - `RagSearch`      => `rag-search`
	 * - `WpIndexer`      => `wp-indexer`
	 * - `RestController` => `rest-controller`
	 * - `Admin_Menu`     => `admin-menu`
	 *
	 * @param string $value Nombre de la clase sin namespace.
	 * @return string
	 */
	private static function to_kebab_case( string $value ): string {
		$value = str_replace( '_', '-', $value );
		$value = (string) preg_replace( '/([a-z0-9])([A-Z])/', '$1-$2', $value );
		$value = (string) preg_replace( '/([A-Z]+)([A-Z][a-z])/', '$1-$2', $value );

		return strtolower( $value );
	}
}
