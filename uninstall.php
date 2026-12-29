<?php
/**
 * Desinstalação.
 *
 * Sempre remove o cache, a base de países e o agendamento. Painéis e
 * estatísticas de acesso só são apagados se a opção "apagar também os
 * painéis e a contagem de acessos" estiver ligada em Configurações.
 *
 * @package RepoLens
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- limpeza das tabelas e transients do próprio plugin.
$aftn_like = $wpdb->esc_like( '_transient_aftn' ) . '%';
$aftn_tout = $wpdb->esc_like( '_transient_timeout_aftn' ) . '%';
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $aftn_like, $aftn_tout ) );
delete_option( 'aftn_cache_versions' );

// Base de IP por país: dado derivado, sempre removido (pode ser importado de novo).
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i, %i, %i', $wpdb->prefix . 'aftn_geo', $wpdb->prefix . 'aftn_geo_new', $wpdb->prefix . 'aftn_geo_old' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- tabelas próprias do plugin.
delete_option( 'aftn_geo_info' );
delete_option( 'aftn_geo_settings' );
delete_option( 'aftn_item_stats' );
wp_clear_scheduled_hook( 'aftn_geo_update' );

if ( (int) get_option( 'aftn_remove_data', 0 ) ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i, %i', $wpdb->prefix . 'aftn_views', $wpdb->prefix . 'aftn_events' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- tabelas próprias do plugin.
	foreach ( array( 'aftn_panels', 'aftn_enabled', 'aftn_schema', 'aftn_remove_data', 'aftn_term_deletions', 'aftn_migrated', 'aftn_legacy_shortcode' ) as $aftn_option ) {
		delete_option( $aftn_option );
	}
}
// phpcs:enable
