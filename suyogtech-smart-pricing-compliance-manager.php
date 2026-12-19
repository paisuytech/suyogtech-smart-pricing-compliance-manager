<?php
/**
 * Plugin Name: SuyogTech Smart Pricing & Compliance Manager
 * Description: Three-layer pricing, scheduled offers, discount protection and price history for simple WooCommerce products and variations.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 * Author: Suyog Patil
 * Author URI: https://profiles.wordpress.org/suyogtech/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: suyogtech-smart-pricing-compliance-manager
 */
defined('ABSPATH') || exit;

// The pre-release installation shares classes and data with this public release.
// Do not load both copies. Deactivate the pre-release copy before activating this one.
$spcm_previous_plugin = 'smart-pricing-compliance-manager/smart-pricing-compliance-manager.php';
if (in_array($spcm_previous_plugin, (array) get_option('active_plugins', []), true)
    || (is_multisite() && isset(get_site_option('active_sitewide_plugins', [])[$spcm_previous_plugin]))
    || class_exists('SPCM_Log', false)) {
    register_activation_hook(__FILE__, static function () {
        wp_die(esc_html__('Deactivate the previous Smart Pricing plugin before activating this release.', 'suyogtech-smart-pricing-compliance-manager'));
    });
    add_action('admin_notices', static function () {
        if (current_user_can('activate_plugins')) {
            echo '<div class="notice notice-warning"><p>'.esc_html__('Deactivate the previous Smart Pricing plugin before using the SuyogTech release.', 'suyogtech-smart-pricing-compliance-manager').'</p></div>';
        }
    });
    return;
}
unset($spcm_previous_plugin);

require_once __DIR__.'/settings.php';
require_once __DIR__.'/offers.php';
require_once __DIR__.'/history.php';
require_once __DIR__.'/intelligence.php';
require_once __DIR__.'/dashboard.php';
require_once __DIR__.'/compliance.php';
require_once __DIR__.'/evidence.php';
require_once __DIR__.'/appearance.php';
require_once __DIR__.'/setup.php';

function spcm_legacy() {
    foreach (['120','121','122','123'] as $n) if (class_exists('ALM_TLP_'.$n,false)) return true;
    return function_exists('alm_tlp_active_offer') || function_exists('alm_tlp_v11_price_html');
}
function spcm_conflict() {
    return spcm_legacy() || (shortcode_exists('alm_offer_price') && !defined('SPCM_ACTIVE'));
}
function spcm_install($network_wide=false) {
    global $wpdb;
    if (is_multisite() && $network_wide) wp_die(esc_html__('Activate Smart Pricing individually on each site.','suyogtech-smart-pricing-compliance-manager'));
    $t=SPCM_Log::table();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Activation must verify the actual plugin table, not a cached result.
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($t))) === $t) {
        wp_clear_scheduled_hook('spcm_poll');
        add_option('spcm_live',1,'',false);
        return;
    }
    require_once ABSPATH.'wp-admin/includes/upgrade.php';
    $t=SPCM_Log::table();
    dbDelta("CREATE TABLE $t (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        product_id bigint unsigned NOT NULL,
        stamp bigint unsigned NOT NULL,
        until_stamp bigint unsigned NOT NULL DEFAULT 0,
        currency varchar(12) NOT NULL,
        kind varchar(16) NOT NULL,
        amount decimal(24,8) DEFAULT NULL,
        signature varchar(64) NOT NULL,
        details longtext NOT NULL,
        PRIMARY KEY  (id),
        KEY product_time (product_id,stamp),
        KEY event_type (kind,stamp)
    ) ".$wpdb->get_charset_collate().";");
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Verify table existence immediately after dbDelta; SHOW TABLES is read-only.
    if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$wpdb->esc_like($t))) !== $t) wp_die(esc_html__('Could not create the price log. Check database permissions.','suyogtech-smart-pricing-compliance-manager'));
    update_option('spcm_epoch',time(),false);
    add_option('spcm_live',1,'',false);

}

register_activation_hook(__FILE__,'spcm_install');
add_filter('plugin_action_links_'.plugin_basename(__FILE__),static function($links){
    if(current_user_can('manage_woocommerce') && class_exists('WooCommerce')) {
        array_unshift($links,'<a href="'.esc_url(SPCM_Dashboard::link('setup')).'">'.esc_html__('Getting Started','suyogtech-smart-pricing-compliance-manager').'</a>');
    }
    return $links;
});
register_deactivation_hook(__FILE__,static function(){wp_clear_scheduled_hook('spcm_poll');});
add_action('init',static function(){
    if (!class_exists('WooCommerce')) return;
    if (get_option('spcm_live') && !spcm_conflict()) {
        SPCM_Offers::boot();
        define('SPCM_ACTIVE',true);
    }
    // Old cron events are inert, even before the administrator clears them.
    if (is_admin() && !wp_doing_ajax() && current_user_can('manage_woocommerce') && !get_option('spcm_safe_021')) {
        $result=wp_clear_scheduled_hook('spcm_poll',[],true);
        if (!is_wp_error($result) && $result!==false) update_option('spcm_safe_021',1,false);
    }
    add_action('woocommerce_after_product_object_save',static function($p){SPCM_Log::observe($p);});
    add_action('woocommerce_variation_set_stock_status',static function($id){SPCM_Log::observe(wc_get_product($id));});
    add_action('woocommerce_product_set_stock_status',static function($id){SPCM_Log::observe(wc_get_product($id));});
    add_action('admin_menu',['SPCM_Dashboard','menu']);
    add_action('admin_post_spcm_manage',['SPCM_Dashboard','handle']);
    if (get_option('spcm_live') && !defined('SPCM_ACTIVE')) add_action('admin_notices',static function(){
        if(current_user_can('manage_woocommerce')) echo '<div class="notice notice-error"><p>'.esc_html__('Smart Pricing is paused because another pricing snippet or shortcode was detected. Open Smart Pricing > Migration for instructions.','suyogtech-smart-pricing-compliance-manager').'</p></div>';
    });
    /** Fires after the core initializes with WooCommerce. Extensions must enforce their own permissions. */
    do_action('spcm_core_ready','1.0.0',defined('SPCM_ACTIVE'));
},20);
