<?php
defined('ABSPATH') || exit;

/** Store-wide defaults and presentation settings. No product writes or scans. */
final class SPCM_Global_Settings {
    const OPTION = 'spcm_global_settings';

    static function defaults() {
        return [
            'name'=>'', 'color'=>'#a83b00', 'coupons'=>'no', 'flycart'=>'no',
            'show_savings'=>'yes', 'checkout_name'=>'yes', 'checkout_compare'=>'yes', 'checkout_savings'=>'yes', 'badges'=>'yes', 'precision'=>'2',
            'label_style'=>'classic', 'prior_style'=>'inline',
        ];
    }

    static function normalize($raw) {
        $out=self::defaults();
        if (!is_array($raw)) return $out;
        foreach (['coupons','flycart','show_savings','checkout_name','checkout_compare','checkout_savings','badges'] as $k) {
            if (isset($raw[$k]) && in_array($raw[$k],['yes','no'],true)) $out[$k]=$raw[$k];
        }
        foreach (['precision'=>['0','1','2'],'label_style'=>['classic','outline','plain'],'prior_style'=>['inline','panel']] as $k=>$allowed) {
            if (isset($raw[$k]) && in_array($raw[$k],$allowed,true)) $out[$k]=$raw[$k];
        }
        if (isset($raw['name']) && is_string($raw['name'])) $out['name']=wp_html_excerpt(sanitize_text_field($raw['name']),80,'');
        if (isset($raw['color']) && is_string($raw['color'])) $out['color']=sanitize_hex_color($raw['color'])?:$out['color'];
        return $out;
    }

    static function get() {
        static $values=null;
        if ($values===null) $values=self::normalize(get_option(self::OPTION,[]));
        return $values;
    }

    static function can_manage() {
        return current_user_can('manage_woocommerce') && current_user_can('activate_plugins');
    }

    /** Applies to unconfigured fields in the editor only. Existing offer policy
     * and effective pricing always use saved product metadata. */
    static function field($p,$key) {
        $current=SPCM_Offers::meta($p,$key);
        if (SPCM_Offers::meta($p,'price')!=='' || $p->meta_exists(SPCM_Offers::P.$key)) return $current;
        $defaults=self::get();
        return $defaults[$key]??$current;
    }

    static function handle($op) {
        if (!self::can_manage()) wp_die(esc_html__('Administrator access required.','suyogtech-smart-pricing-compliance-manager'));
        if ($op==='global_reset') {
            if (SPCM_Dashboard::field('confirm')!=='1') wp_die(esc_html__('Confirm the settings reset first.','suyogtech-smart-pricing-compliance-manager'));
            delete_option(self::OPTION);
            if (get_option(self::OPTION,null)!==null) wp_die(esc_html__('Settings could not be reset. Please try again.','suyogtech-smart-pricing-compliance-manager'));
        } elseif ($op==='global_settings') {
            $raw=[];
            foreach (self::defaults() as $k=>$unused) $raw[$k]=SPCM_Dashboard::field('spcm_setting_'.$k);
            $values=self::normalize($raw);
            // Reject malformed or incomplete submissions instead of silently applying defaults.
            foreach ($values as $k=>$value) {
                if ($k!=='name' && $value!==$raw[$k]) wp_die(esc_html__('Invalid settings. Please reload the settings page.','suyogtech-smart-pricing-compliance-manager'));
            }
            update_option(self::OPTION,$values,true);
            if (self::normalize(get_option(self::OPTION,[]))!==$values) wp_die(esc_html__('Settings could not be saved. Please try again.','suyogtech-smart-pricing-compliance-manager'));
        }
        wp_safe_redirect(add_query_arg('settings_saved',$op==='global_reset'?'reset':'yes',SPCM_Dashboard::link('settings')));
        exit;
    }

    static function select($key,$label,$options,$value,$description='') {
        echo '<div class="spcm-global-field"><label for="spcm_setting_'.esc_attr($key).'">'.esc_html($label).'</label><select id="spcm_setting_'.esc_attr($key).'" name="spcm_setting_'.esc_attr($key).'">';
        foreach ($options as $option=>$text) echo '<option value="'.esc_attr($option).'" '.selected((string)$option,$value,false).'>'.esc_html($text).'</option>';
        echo '</select>';
        if ($description!=='') echo '<p>'.esc_html($description).'</p>';
        echo '</div>';
    }

    static function screen() {
        $s=self::get();
        echo '<section class="spcm-global-settings"><h2>'.esc_html__('Pricing defaults & storefront controls','suyogtech-smart-pricing-compliance-manager').'</h2><p>'.esc_html__('Set default preferences for new offers and customise the supported storefront displays. Saving defaults does not update any existing product.','suyogtech-smart-pricing-compliance-manager').'</p>';
        if (!self::can_manage()) {
            echo '<p>'.esc_html__('Only an administrator who can manage WooCommerce and plugins can change store-wide settings.','suyogtech-smart-pricing-compliance-manager').'</p></section>';
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation or search; sanitized below and protected by admin capabilities.
        $status=isset($_GET['settings_saved']) && is_string($_GET['settings_saved'])?sanitize_key(wp_unslash($_GET['settings_saved'])):'';
        if (in_array($status,['yes','reset'],true)) echo '<p class="spcm-global-success" role="status">'.esc_html($status==='reset'?__('Defaults restored. Product data and price history are unchanged.','suyogtech-smart-pricing-compliance-manager'):__('Settings saved. Clear your storefront and CDN caches to see presentation changes.','suyogtech-smart-pricing-compliance-manager')).'</p>';

        SPCM_Dashboard::form('global_settings');
        echo '<fieldset><legend>'.esc_html__('New offer defaults','suyogtech-smart-pricing-compliance-manager').'</legend><p class="spcm-global-note">'.esc_html__('These values prefill unset fields on products without an offer price. Saved product settings always take precedence.','suyogtech-smart-pricing-compliance-manager').'</p><div class="spcm-global-grid">';
        echo '<div class="spcm-global-field"><label for="spcm_setting_name">'.esc_html__('Default offer name','suyogtech-smart-pricing-compliance-manager').'</label><input id="spcm_setting_name" name="spcm_setting_name" type="text" maxlength="80" value="'.esc_attr($s['name']).'" placeholder="'.esc_attr__('Special Offer','suyogtech-smart-pricing-compliance-manager').'"><p>'.esc_html__('Leave blank to use the ordinary offer-name fallback.','suyogtech-smart-pricing-compliance-manager').'</p></div>';
        echo '<div class="spcm-global-field"><label for="spcm_setting_color">'.esc_html__('Default offer label colour','suyogtech-smart-pricing-compliance-manager').'</label><input id="spcm_setting_color" name="spcm_setting_color" type="color" value="'.esc_attr($s['color']).'"><p>'.esc_html__('The colour can still be customised on each product.','suyogtech-smart-pricing-compliance-manager').'</p></div>';
        $policy=['no'=>__('Block (recommended)','suyogtech-smart-pricing-compliance-manager'),'yes'=>__('Allow','suyogtech-smart-pricing-compliance-manager')];
        self::select('coupons',__('Native WooCommerce coupons','suyogtech-smart-pricing-compliance-manager'),$policy,$s['coupons'],__('Allowing coupons can reduce the final charged amount below the offer price.','suyogtech-smart-pricing-compliance-manager'));
        self::select('flycart',__('FlyCart discount rules','suyogtech-smart-pricing-compliance-manager'),$policy,$s['flycart'],__('Blocking uses supported filters; test your specific discount rules.','suyogtech-smart-pricing-compliance-manager'));
        $visibility=['yes'=>__('Show','suyogtech-smart-pricing-compliance-manager'),'no'=>__('Hide','suyogtech-smart-pricing-compliance-manager')];
        self::select('show_savings',__('Cart savings row','suyogtech-smart-pricing-compliance-manager'),$visibility,$s['show_savings'],__('Master switch for informational savings in cart and checkout. Product and variation opt-outs still apply.','suyogtech-smart-pricing-compliance-manager'));
        self::select('checkout_name',__('Offer name in cart and checkout','suyogtech-smart-pricing-compliance-manager'),$visibility,$s['checkout_name']);
        self::select('checkout_compare',__('Price comparison in cart and checkout','suyogtech-smart-pricing-compliance-manager'),$visibility,$s['checkout_compare'],__('Classic uses the configured base price; Reviewed uses the approved prior price only.','suyogtech-smart-pricing-compliance-manager'));
        self::select('checkout_savings',__('Checkout savings','suyogtech-smart-pricing-compliance-manager'),$visibility,$s['checkout_savings'],__('Blocks use shared item data; both savings settings must be enabled for those rows. Classic checkout shows cart-wide savings.','suyogtech-smart-pricing-compliance-manager'));
        echo '</div></fieldset><fieldset><legend>'.esc_html__('Storefront presentation','suyogtech-smart-pricing-compliance-manager').'</legend><p class="spcm-global-note">'.esc_html__('Applies to all supported simple-product and individual variation price displays when the pricing engine is enabled. It does not change charged amounts.','suyogtech-smart-pricing-compliance-manager').'</p><div class="spcm-global-grid">';
        self::select('badges',__('Discount percentage badges','suyogtech-smart-pricing-compliance-manager'),$visibility,$s['badges'],__('Controls badges rendered by supported WooCommerce hooks. Independent theme badges may differ.','suyogtech-smart-pricing-compliance-manager'));
        self::select('precision',__('Percentage decimal places','suyogtech-smart-pricing-compliance-manager'),['0'=>'90%','1'=>'90.0%','2'=>'90.00%'],$s['precision'],__('Only affects the displayed percentage; the comparison basis does not change.','suyogtech-smart-pricing-compliance-manager'));
        self::select('label_style',__('Offer name style','suyogtech-smart-pricing-compliance-manager'),['classic'=>__('Classic filled','suyogtech-smart-pricing-compliance-manager'),'outline'=>__('Outlined','suyogtech-smart-pricing-compliance-manager'),'plain'=>__('Plain text','suyogtech-smart-pricing-compliance-manager')],$s['label_style']);
        self::select('prior_style',__('Prior price presentation','suyogtech-smart-pricing-compliance-manager'),['inline'=>__('Standard line','suyogtech-smart-pricing-compliance-manager'),'panel'=>__('Highlighted panel','suyogtech-smart-pricing-compliance-manager')],$s['prior_style'],__('Changes presentation only. This setting cannot hide an approved prior-price disclosure.','suyogtech-smart-pricing-compliance-manager'));
        echo '</div><p class="spcm-global-note">'.esc_html__('Price display mode and publication eligibility are managed separately. These appearance settings do not verify a discount claim.','suyogtech-smart-pricing-compliance-manager').'</p></fieldset>';
        SPCM_Dashboard::button(__('Save pricing settings','suyogtech-smart-pricing-compliance-manager'));
        echo '</section><section class="spcm-global-settings"><h2>'.esc_html__('Restore defaults','suyogtech-smart-pricing-compliance-manager').'</h2><p>'.esc_html__('Reset only the controls above. Prices, individual offer settings, price history, display mode and workspace appearance are retained.','suyogtech-smart-pricing-compliance-manager').'</p>';
        SPCM_Dashboard::form('global_reset');
        echo '<label><input type="checkbox" name="confirm" value="1" required> '.esc_html__('I want to restore the default pricing preferences.','suyogtech-smart-pricing-compliance-manager').'</label>';
        echo '<button type="submit" class="button">'.esc_html__('Restore defaults','suyogtech-smart-pricing-compliance-manager').'</button></form></section>';
    }
}
