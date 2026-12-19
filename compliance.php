<?php
defined('ABSPATH') || exit;
final class SPCM_Compliance {
    static function assess($state,$window,$prior,$live){
        if (!$live) return 'Monitoring only';
        if ($state['effective']===null) return 'Not publicly available';
        if ($prior!==null) return 'Reviewed reference available';
        if ($window['gap']>0 || $window['lowest']===null) return 'History incomplete or unavailable';
        if ($state['effective'] >= $window['lowest']) return 'No reduction against observed low';
        return 'Merchant review required';
    }
    static function screen($id){
        if (!current_user_can('manage_woocommerce')) return;
        echo '<section><h2>'.esc_html__('Compliance Centre','suyogtech-smart-pricing-compliance-manager').'</h2><p>'.esc_html__('Inspect one simple product or variation at a time. No automatic scans, catalogue-wide history queries or legal certification.','suyogtech-smart-pricing-compliance-manager').'</p>';
        echo '<form method="get"><input type="hidden" name="page" value="'.esc_attr(SPCM_Dashboard::PAGE).'"><input type="hidden" name="tab" value="compliance"><label>'.esc_html__('Product ID','suyogtech-smart-pricing-compliance-manager').' <input type="number" min="1" name="pid" required value="'.esc_attr($id?:'').'"></label><button class="button">'.esc_html__('Review product','suyogtech-smart-pricing-compliance-manager').'</button></form>';
        SPCM_Intelligence::picker('compliance',$id);
        if (!$id){echo '</section>';return;}
        $p=wc_get_product($id);
        if (!$p || !$p->is_type(['simple','variation']) || !current_user_can('edit_post',$id)){echo '<p>'.esc_html__('No editable simple product or variation found.','suyogtech-smart-pricing-compliance-manager').'</p></section>';return;}
        $state=SPCM_Log::state($p);$w=SPCM_Log::window($id,time(),true);$prior=SPCM_Log::prior($p);$live=defined('SPCM_ACTIVE');
        $coverage=max(0,min(100,100*(1-$w['gap']/(30*DAY_IN_SECONDS))));
        echo '<h2>'.esc_html($p->get_name()).'</h2><div class="metrics">';
        foreach (['Configured public price'=>SPCM_Dashboard::money($state['effective']),'Observed 30-day low'=>SPCM_Dashboard::money($w['lowest']),'Published reference'=>SPCM_Dashboard::money($prior),'Documented coverage'=>esc_html(number_format_i18n($coverage,1).'%')] as $label=>$value) echo '<section>'.esc_html($label).'<strong>'.wp_kses_post($value).'</strong></section>';
        /* translators: %s: Number of minutes without documented price coverage. */
        echo '</div><p><strong>'.esc_html(self::assess($state,$w,$prior,$live)).'</strong></p><progress max="100" value="'.esc_attr($coverage).'" aria-label="'.esc_attr__('Documented coverage','suyogtech-smart-pricing-compliance-manager').'"></progress><p>'.esc_html(sprintf(__('Uncovered minutes: %s','suyogtech-smart-pricing-compliance-manager'),number_format_i18n(ceil($w['gap']/60)))).'</p>';
        SPCM_Intelligence::timeline($w);
        echo '<p>'.esc_html__('A published reference is not proof of legal compliance. Review public coupons, external discounts, tax basis, cached pages and promotional claims independently. The current rolling window may differ from the fixed announcement window.','suyogtech-smart-pricing-compliance-manager').'</p>';
        if (!SPCM_Offers::strict_display()) echo '<p class="notice notice-warning">'.esc_html__('Classic mode compares configured prices, not verified historical prices. Use Reviewed mode to require an approved historical reference.','suyogtech-smart-pricing-compliance-manager').'</p>';
        echo '<div class="actions"><a class="button button-primary" href="'.esc_url(SPCM_Dashboard::link('history',$id)).'">'.esc_html__('Manage evidence and disclosure','suyogtech-smart-pricing-compliance-manager').'</a><a class="button" href="'.esc_url(SPCM_Dashboard::link('display')).'">'.esc_html__('Review display settings','suyogtech-smart-pricing-compliance-manager').'</a></div></section>';
    }
}
