<?php
defined('ABSPATH') || exit;
final class SPCM_Setup {
    static function screen($live,$legacy){
        echo '<section><h2>'.esc_html__('Welcome to SuyogTech Smart Pricing & Compliance Manager','suyogtech-smart-pricing-compliance-manager').'</h2><p>'.esc_html__('Create an offer in Products, test your cart and checkout, and review historical prices before advertising discounts. New installations turn on Smart Pricing automatically unless a known conflict is detected.','suyogtech-smart-pricing-compliance-manager').'</p><p><a class="button button-primary" href="'.esc_url(admin_url('edit.php?post_type=product')).'">'.esc_html__('Open products','suyogtech-smart-pricing-compliance-manager').'</a> <a class="button" href="'.esc_url(SPCM_Dashboard::link('overview')).'">'.esc_html__('Open overview','suyogtech-smart-pricing-compliance-manager').'</a></p><div class="spcm-settings-grid">';
        $steps=[
            [__('1. Review merchant context','suyogtech-smart-pricing-compliance-manager'),__('Confirm currency, timezone and tax basis.','suyogtech-smart-pricing-compliance-manager'),'merchant'],
            [__('2. Choose pricing display','suyogtech-smart-pricing-compliance-manager'),__('Classic uses configured comparisons; Reviewed requires documented historical references.','suyogtech-smart-pricing-compliance-manager'),'display'],
            [__('3. Review offer defaults','suyogtech-smart-pricing-compliance-manager'),__('Check coupon permissions and checkout presentation. Existing product settings take precedence.','suyogtech-smart-pricing-compliance-manager'),'settings'],
            [__('4. Check Smart Pricing status','suyogtech-smart-pricing-compliance-manager'),$live?__('Pricing is enabled.','suyogtech-smart-pricing-compliance-manager'):($legacy?__('Legacy pricing code detected. Follow the migration instructions.','suyogtech-smart-pricing-compliance-manager'):__('Offer pricing is paused. Turn it on using the Smart Pricing panel.','suyogtech-smart-pricing-compliance-manager')),'settings'],
            [__('5. Document historical prices','suyogtech-smart-pricing-compliance-manager'),__('Record only supported evidence; observations alone do not establish continuous coverage.','suyogtech-smart-pricing-compliance-manager'),'evidence'],
            [__('6. Verify checkout and diagnostics','suyogtech-smart-pricing-compliance-manager'),__('Test simple products, two different variations, coupons and mixed carts in your cart and checkout layout. Clear caches before opening the store.','suyogtech-smart-pricing-compliance-manager'),'diagnostics']
        ];
        foreach($steps as [$title,$description,$tab]) echo '<section><h3>'.esc_html($title).'</h3><p>'.esc_html($description).'</p><a class="button" href="'.esc_url(SPCM_Dashboard::link($tab)).'">'.esc_html__('Open settings','suyogtech-smart-pricing-compliance-manager').'</a></section>';
        echo '</div><p>'.esc_html__('This guide does not certify checkout compatibility or legal compliance.','suyogtech-smart-pricing-compliance-manager').'</p></section>';
        SPCM_Dashboard::engine_control($live,$legacy);
    }
}
