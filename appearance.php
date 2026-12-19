<?php
defined('ABSPATH') || exit;
final class SPCM_Appearance {
    static function valid($value) { return in_array($value,['minimal','bento','glass'],true); }
    static function current() {
        $value=get_user_meta(get_current_user_id(),'spcm_admin_theme',true);
        return self::valid($value)?$value:'minimal';
    }
    static function save($value) {
        if (!current_user_can('manage_woocommerce') || !self::valid($value)) wp_die(esc_html__('Invalid appearance setting.','suyogtech-smart-pricing-compliance-manager'));
        update_user_meta(get_current_user_id(),'spcm_admin_theme',$value);
    }
    static function screen() {
        $themes=[
            'minimal'=>[__('Minimalism — Light Lavender','suyogtech-smart-pricing-compliance-manager'),__('Quiet lavender surfaces, clear typography and generous spacing.','suyogtech-smart-pricing-compliance-manager')],
            'bento'=>[__('Bento Grids','suyogtech-smart-pricing-compliance-manager'),__('Modular pastel cards and responsive metric grids.','suyogtech-smart-pricing-compliance-manager')],
            'glass'=>[__('Glassmorphism','suyogtech-smart-pricing-compliance-manager'),__('Soft gradients and translucent panels with solid fallbacks.','suyogtech-smart-pricing-compliance-manager')]
        ];
        echo '<section><h2>'.esc_html__('Workspace appearance','suyogtech-smart-pricing-compliance-manager').'</h2><p>'.esc_html__('Choose your personal administration theme. Storefront pricing is unaffected.','suyogtech-smart-pricing-compliance-manager').'</p>';
        SPCM_Dashboard::form('appearance');
        echo '<fieldset class="spcm-theme-grid"><legend>'.esc_html__('Select a theme','suyogtech-smart-pricing-compliance-manager').'</legend>';
        foreach($themes as $key=>$theme) {
            echo '<label class="spcm-theme-choice"><span class="spcm-swatch spcm-swatch-'.esc_attr($key).'" aria-hidden="true"><i></i><i></i><i></i></span><span><input type="radio" name="theme" value="'.esc_attr($key).'" '.checked(self::current(),$key,false).'> <strong>'.esc_html($theme[0]).'</strong></span><span>'.esc_html($theme[1]).'</span></label>';
        }
        echo '</fieldset>'; SPCM_Dashboard::button(__('Save appearance','suyogtech-smart-pricing-compliance-manager'));echo '</section>';
    }
    static function merchant() {
        echo '<section><h2>'.esc_html__('Merchant context','suyogtech-smart-pricing-compliance-manager').'</h2><div class="metrics">';
        foreach ([__('Store country / region','suyogtech-smart-pricing-compliance-manager')=>get_option('woocommerce_default_country'),__('Store currency','suyogtech-smart-pricing-compliance-manager')=>get_woocommerce_currency(),__('Site timezone','suyogtech-smart-pricing-compliance-manager')=>wp_timezone_string(),__('Prices entered with tax','suyogtech-smart-pricing-compliance-manager')=>wc_prices_include_tax()?__('Yes','suyogtech-smart-pricing-compliance-manager'):__('No','suyogtech-smart-pricing-compliance-manager')] as $label=>$value) echo '<section>'.esc_html($label).'<strong>'.esc_html($value).'</strong></section>';
        echo '</div><p>'.esc_html__('The 30-day review is a documentation tool, not a jurisdiction-specific legal determination. Check local requirements, currency and tax consistency before publishing comparisons. Dynamic currency conversion is not supported.','suyogtech-smart-pricing-compliance-manager').'</p></section>';
    }
}
