<?php
/**
 * Limpieza completa al desinstalar ChatIA Pro desde el panel de WordPress.
 *
 * Se ejecuta únicamente cuando el usuario elimina el plugin desde Plugins > Borrar.
 * Respeta instalaciones simples y Multisite.
 *
 * @package ChatIAPro
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Elimina tablas, opciones, metadatos, cron y transients de un sitio individual.
 *
 * @return void
 */
function ciap_uninstall_single_site(): void {
	global $wpdb;

	$settings = get_option( 'ciap_settings', [] );

	// Permitir al administrador conservar datos si activó explícitamente la preservación.
	if ( is_array( $settings ) && ! empty( $settings['keep_data_on_uninstall'] ) ) {
		wp_clear_scheduled_hook( 'ciap_daily_log_cleanup' );
		return;
	}

	// Eliminar tablas personalizadas.
	$knowledge_table = $wpdb->prefix . 'ciap_knowledge';
	$logs_table      = $wpdb->prefix . 'ciap_logs';

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DROP TABLE IF EXISTS `{$knowledge_table}`" );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DROP TABLE IF EXISTS `{$logs_table}`" );

	// Eliminar opciones registradas por el plugin.
	$options = [
		'ciap_settings',
		'ciap_db_version',
		'ciap_last_reindex',
		'ciap_indexed_count',
		'ciap_seed_loaded',
	];

	foreach ( $options as $option_name ) {
		delete_option( $option_name );
	}

	// Eliminar metadatos de exclusión en entradas/páginas.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->delete(
		$wpdb->postmeta,
		[ 'meta_key' => '_ciap_exclude' ],
		[ '%s' ]
	);

	// Eliminar transients propios (rate limiting, caché de actualizaciones, etc.).
	$like_transient = $wpdb->esc_like( '_transient_ciap_' ) . '%';
	$like_timeout   = $wpdb->esc_like( '_transient_timeout_ciap_' ) . '%';

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$like_transient,
			$like_timeout
		)
	);

	// Limpiar tareas programadas (WP-Cron).
	wp_clear_scheduled_hook( 'ciap_daily_log_cleanup' );
}

if ( is_multisite() ) {
	$ciap_site_ids = get_sites(
		[
			'fields' => 'ids',
			'number' => 0,
		]
	);

	foreach ( $ciap_site_ids as $ciap_site_id ) {
		switch_to_blog( (int) $ciap_site_id );
		ciap_uninstall_single_site();
		restore_current_blog();
	}

	delete_site_transient( 'ciap_github_update_info' );
} else {
	ciap_uninstall_single_site();
	delete_site_transient( 'ciap_github_update_info' );
}
