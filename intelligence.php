<?php
defined('ABSPATH') || exit;
final class SPCM_Intelligence {
    static function picker($tab,$id){
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation or search; sanitized below and protected by admin capabilities.
        $q=isset($_GET['product_search']) && is_string($_GET['product_search']) ? substr(sanitize_text_field(wp_unslash($_GET['product_search'])),0,100):'';
        echo '<form method="get"><input type="hidden" name="page" value="'.esc_attr(SPCM_Dashboard::PAGE).'"><input type="hidden" name="tab" value="'.esc_attr($tab).'"><label>Search product name <input name="product_search" value="'.esc_attr($q).'" maxlength="100"></label> <button class="button">Search</button></form>';
        if($q==='')return;
        $query=new WP_Query(['post_type'=>['product','product_variation'],'post_status'=>['publish','private','draft'],'s'=>$q,'posts_per_page'=>20,'fields'=>'ids','no_found_rows'=>true,'update_post_meta_cache'=>false,'update_post_term_cache'=>false]);
        echo '<ul>';$found=false;
        foreach($query->posts as $key){if(!current_user_can('edit_post',$key))continue;$p=wc_get_product($key);if(!$p || !$p->is_type(['simple','variation']))continue;$found=true;echo '<li><a href="'.esc_url(SPCM_Dashboard::link($tab,$key)).'">'.esc_html($p->get_name()).' (#'.absint($key).')</a></li>';}
        echo '</ul><p>'.($found?'Up to 20 matching candidates; refine your search if needed.':'No editable simple product or variations in these results.').'</p>';
    }
    static function buckets($from,$at,$intervals,$samples){
        $out=[];sort($intervals);
        for($i=0;$i<30;$i++){
            $a=$from+($at-$from)*$i/30;$b=$from+($at-$from)*($i+1)/30;$pos=$a;$covered=0;
            foreach($intervals as [$s,$e]){$s=max($a,$s,$pos);$e=min($b,$e);if($e>$s){$covered+=$e-$s;$pos=$e;}}
            $count=0;foreach($samples as $ts)if($ts>=$a && $ts<$b)$count++;
            $out[]=['start'=>(int)$a,'coverage'=>min(1,$covered/($b-$a)),'samples'=>$count];
        }return $out;
    }
    static function timeline($w){
        if(!isset($w['intervals'],$w['samples'])){echo '<p>'.esc_html__('Timeline unavailable: history query failed or exceeded its record limit.','suyogtech-smart-pricing-compliance-manager').'</p>';return;}
        echo '<h3>'.esc_html__('30-day historical timeline','suyogtech-smart-pricing-compliance-manager').'</h3><div class="spcm-timeline">';
        foreach(self::buckets($w['from'],$w['at'],$w['intervals'],$w['samples']) as $b){$pct=(int)floor($b['coverage']*100);/* translators: 1: interval start, 2: coverage percentage, 3: observation count. */
            $label=sprintf(__('%1$s — %2$s%% documented; %3$s observations','suyogtech-smart-pricing-compliance-manager'),wp_date('d M H:i',$b['start']),number_format_i18n($pct),number_format_i18n($b['samples']));echo '<span tabindex="0" role="img" class="spcm-day '.($pct===100?'full':($pct>0?'partial':'gap')).'" title="'.esc_attr($label).'" aria-label="'.esc_attr($label).'">'.($b['samples']?'•':'&nbsp;').'</span>';}
        echo '</div><p>'.esc_html__('Green: documented interval · Amber: partial · Grey: unverified · Dot: recorded observation. Each segment is 24 hours, not a calendar day.','suyogtech-smart-pricing-compliance-manager').'</p>';
    }
}
