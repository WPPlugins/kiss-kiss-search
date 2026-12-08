<?php
/**
 * Removes the plugin's own settings. The site's connection to the Kiss Kiss service is shared by every Kiss Kiss plugin
 * on the site and stays.
 *
 * @package Vscm\KissKissSearch
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Whether this site's index ever sent content to the service, read before the options go.
$vscm_kks_state = get_option( 'vscm_kks_index_state' );
$vscm_kks_used  = is_array( $vscm_kks_state ) && ( ! empty( $vscm_kks_state['sent'] ) || ! empty( $vscm_kks_state['items'] ) );

delete_option( 'vscm_kks_settings' );
delete_option( 'vscm_kks_index_state' );
delete_option( 'vscm_kks_index_queue' );
delete_option( 'vscm_kks_index_boilerplate' );
wp_clear_scheduled_hook( 'vscm_kks_index_run' );

// The index on the service holds this site's content: delete it too (best effort), and only when the index was used.
// A site that never sent its content makes no request at all.
$vscm_kks_site   = get_option( 'vscm_related_service_site' );
$vscm_kks_config = apply_filters( 'vscm_related_service', array( 'url' => 'https://api.vasenin.com' ) );
if ( $vscm_kks_used && is_array( $vscm_kks_site ) && ! empty( $vscm_kks_site['key'] ) && is_array( $vscm_kks_config ) && ! empty( $vscm_kks_config['url'] ) ) {
	wp_remote_request(
		rtrim( (string) $vscm_kks_config['url'], '/' ) . '/v1/index',
		array(
			'method'  => 'DELETE',
			'timeout' => 10,
			'headers' => array(
				'Authorization' => 'Bearer ' . $vscm_kks_site['key'],
				'X-Aiai-Home'   => home_url(),
			),
		)
	);
}
