<?php
/**
 * Uninstall handler for Kashiwazaki SEO TubeList Shortcode.
 *
 * 削除時にプラグインが追加したオプションと transient を全消去する。
 *
 * @package Kashiwazaki_SEO_TubeList_Shortcode
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

if ( ! defined( 'KSTLS_OPTION_KEY' ) ) {
    define( 'KSTLS_OPTION_KEY', 'kashiwazaki_seo_tubelist_shortcode_settings' );
}
if ( ! defined( 'KSTLS_TRANSIENT_PREFIX' ) ) {
    define( 'KSTLS_TRANSIENT_PREFIX', 'kstls_cache_' );
}
if ( ! defined( 'KSTLS_GENERATION_KEY' ) ) {
    define( 'KSTLS_GENERATION_KEY', 'kashiwazaki_seo_tubelist_shortcode_cache_generation' );
}

delete_option( KSTLS_OPTION_KEY );
delete_option( KSTLS_GENERATION_KEY );
wp_unschedule_hook( 'kstls_read_playlist' );

global $wpdb;
$like_data    = $wpdb->esc_like( '_transient_' . KSTLS_TRANSIENT_PREFIX ) . '%';
$like_timeout = $wpdb->esc_like( '_transient_timeout_' . KSTLS_TRANSIENT_PREFIX ) . '%';
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like_data ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like_timeout ) );

// マルチサイト対応
if ( is_multisite() ) {
    $sites = get_sites( array( 'fields' => 'ids' ) );
    foreach ( $sites as $site_id ) {
        switch_to_blog( $site_id );
        delete_option( KSTLS_OPTION_KEY );
        delete_option( KSTLS_GENERATION_KEY );
        wp_unschedule_hook( 'kstls_read_playlist' );
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like_data ) );
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like_timeout ) );
        restore_current_blog();
    }
}
