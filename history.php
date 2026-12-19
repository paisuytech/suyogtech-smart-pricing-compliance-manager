<?php
defined('ABSPATH') || exit;
final class SPCM_Log {
    static $pending=[];
    static $observed=[];
    static $prior_cache=[];
    static function prepare($p){
        self::$pending[$p->get_id()]=self::window($p->get_id(),time());
    }
    static function publish_saved($p){
        $id=$p->get_id();
        if(!isset(self::$pending[$id]))return;
        $w=self::$pending[$id];unset(self::$pending[$id]);
        $s=self::state($p);
        if($w['gap'] || $w['lowest']===null || $s['effective']===null || $s['effective']>=$w['lowest'] || $s['effective']>=$s['regular'] ||
            !self::write($id,'campaign',$w['lowest'],hash('sha256',wp_json_encode($s)),['state'=>$s,'window'=>$w,'user'=>get_current_user_id()],$w['at'])){
            WC_Admin_Meta_Boxes::add_error(__('Product saved without a new announcement. Check the historical coverage and price in Smart Pricing.','suyogtech-smart-pricing-compliance-manager'));
        }
    }
    static function table(){global $wpdb;return $wpdb->prefix.'spcm_events';}
    static function settings($p){
        $s=[];
        foreach(['price','name','enabled','coupons','flycart','show_savings','from','to','color'] as $k) $s[$k]=SPCM_Offers::meta($p,$k);
        return $s;
    }
    static function state($p){
        $r=$p->get_regular_price('edit');
        $base=SPCM_Offers::base($p);
        $offer=(defined('SPCM_ACTIVE') || spcm_legacy()) ? SPCM_Offers::offer($p) : null;
        $public=$p->get_status()==='publish' && $p->is_in_stock() && $base!=='' && !get_post_field('post_password',$p->get_id());
        if ($p->is_type('variation')) { $parent=wc_get_product($p->get_parent_id()); $public=$public && $parent && $parent->get_status()==='publish' && !get_post_field('post_password',$p->get_parent_id()); }
        return ['regular'=>(string)$r,'base'=>(string)$base,'offer'=>$offer,'effective'=>$public?(float)($offer??$base):null,
            'name'=>SPCM_Offers::meta($p,'name'),'currency'=>get_option('woocommerce_currency'),
            'tax'=>[$p->get_tax_status(),$p->get_tax_class(),get_option('woocommerce_prices_include_tax')],
            'policy'=>[SPCM_Offers::meta($p,'flycart'),SPCM_Offers::meta($p,'coupons')]];
    }
    static function last($id,$kind='sample'){
        global $wpdb;$t=self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Latest append-only event must be fresh for deduplication and campaign validation.
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE product_id=%d AND kind=%s ORDER BY id DESC LIMIT 1",$t,$id,$kind));
    }
    static function write($id,$kind,$price,$sig,$details,$start=0,$end=0){
        self::$prior_cache=[];
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Append to the plugin-owned event table; no core CRUD API exists.
        $ok=$wpdb->insert(self::table(),['product_id'=>$id,'stamp'=>$start?:time(),'until_stamp'=>$end,'currency'=>get_option('woocommerce_currency'),'kind'=>$kind,'amount'=>$price,'signature'=>$sig,'details'=>wp_json_encode($details)]);
        if(!$ok) update_option('spcm_failed',time(),false);
        return $ok ? (int)$wpdb->insert_id : 0;
    }
    static function observe($p,$manual=false){
        if(!$p instanceof WC_Product || !$p->is_type(['simple','variation']) || !$p->get_id()) return;
        self::$prior_cache=[];
        self::publish_saved($p);
        $s=self::state($p);$sig=hash('sha256',wp_json_encode($s));
        $id=$p->get_id();
        if (!$manual && isset(self::$observed[$id]) && self::$observed[$id]===$sig) return;
        $row=self::last($id);
        if($row && $row->signature===$sig && $row->stamp>=get_option('spcm_epoch') && (!$manual || time()-$row->stamp<3600)) { self::$observed[$id]=$sig; return; }
        if (self::write($id,'sample',$s['effective'],$sig,$s)) self::$observed[$id]=$sig;
    }
    static function batch(){
        global $wpdb;
        $after=(int)get_option('spcm_cursor',0);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Manual keyset batch of five IDs; avoids expensive offset pagination and stale cursors.
        $ids=$wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('product','product_variation') AND post_status='publish' AND ID>%d ORDER BY ID LIMIT 5",$after));
        if(!is_array($ids) || $wpdb->last_error){update_option('spcm_failed',time(),false);return;}
        foreach ($ids as $id) self::observe(wc_get_product($id),true);
        update_option('spcm_cursor',count($ids)===5?(int)end($ids):0,false);
        update_option('spcm_scan',time(),false);
    }
    // Only documented evidence intervals count toward coverage in recovery mode.
    static function window($id,$at,$timeline=false){
        global $wpdb;$t=self::table();$start=$at-30*DAY_IN_SECONDS;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh bounded historical window; stale evidence can publish an incorrect comparison.
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE product_id=%d AND currency=%s AND stamp<%d AND ((kind='sample' AND stamp>=%d) OR (kind='evidence' AND until_stamp>%d)) ORDER BY stamp,id LIMIT 5001",$t,$id,get_option('woocommerce_currency'),$at,$start-7200,$start));
        if (!is_array($rows) || count($rows)>5000 || $wpdb->last_error) return ['lowest'=>null,'gap'=>30*DAY_IN_SECONDS,'from'=>$start,'at'=>$at];
        $intervals=[];$samples=[];$min=null;
        foreach ($rows as $row){
            $ts=(int)$row->stamp;
            if($row->kind==='evidence') {
                $intervals[]=[$ts,(int)$row->until_stamp];
                $min=$min===null?(float)$row->amount:min($min,(float)$row->amount);
                continue;
            }
            if($ts>=$start) $samples[]=$ts;
            if($ts>=$start && $row->amount!==null) $min=$min===null?(float)$row->amount:min($min,(float)$row->amount);

        }
        
        sort($intervals);$pos=$start;$gap=0;
        foreach ($intervals as [$a,$b]) {$a=max($start,$a);$b=min($at,$b);if($b<=$a)continue;if($a>$pos)$gap+=$a-$pos;$pos=max($pos,$b);}
        $gap+=max(0,$at-$pos);
        return ['lowest'=>$min,'gap'=>$gap,'from'=>$start,'at'=>$at]+($timeline?['intervals'=>$intervals,'samples'=>$samples]:[]);
    }
    static function prior($p){
        if (!$p instanceof WC_Product || !$p->is_type(['simple','variation'])) return null;
        $key=$p->get_id().':'.hash('sha256',wp_json_encode(self::state($p)));
        if (!array_key_exists($key,self::$prior_cache)) self::$prior_cache[$key]=self::prior_uncached($p);
        return self::$prior_cache[$key];
    }
    static function prior_uncached($p){
        if(!$p instanceof WC_Product || !$p->is_type(['simple','variation']) || get_woocommerce_currency()!==get_option('woocommerce_currency'))return null;
        $id=$p->get_id();$row=self::last($id,'campaign');
        if(!$row || $row->amount===null || $row->stamp<max((int)get_option('spcm_epoch'),(int)get_option('spcm_failed')))return null;
        $sig=hash('sha256',wp_json_encode(self::state($p)));
        if($row->signature!==$sig)return null;
        global $wpdb;$t=self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Check for new invalidating events before returning a reviewed price.
        if($wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE product_id=%d AND id>%d AND ((kind='sample' AND signature<>%s) OR kind='evidence') LIMIT 1",$t,$id,$row->id,$sig)) || $wpdb->last_error)return null;
        return (float)$row->amount;
    }
}
