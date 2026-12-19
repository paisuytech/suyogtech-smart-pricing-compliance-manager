<?php
defined('ABSPATH') || exit;
final class SPCM_Dashboard {
    const PAGE='suyogtech-smart-pricing-compliance-manager';
    static function menu(){
        $hook=add_menu_page(__('SuyogTech Smart Pricing & Compliance Manager','suyogtech-smart-pricing-compliance-manager'),__('Smart Pricing','suyogtech-smart-pricing-compliance-manager'),'manage_woocommerce',self::PAGE,[__CLASS__,'screen'],'dashicons-chart-line',56);
        add_action('admin_enqueue_scripts',static function($current)use($hook){
            if($current===$hook)wp_enqueue_style('spcm-dashboard',plugins_url('admin.css',__FILE__),[],'1.0.0');
        });
    }
    static function link($tab='overview',$id=0){
        return add_query_arg(['page'=>self::PAGE,'tab'=>$tab,'pid'=>$id],admin_url('admin.php'));
    }
    private static $verified=false;
    private static function request_field($name){
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Routing fields are sanitized before the operation-specific nonce is checked; no side effects here.
        return isset($_POST[$name]) && is_string($_POST[$name])?sanitize_text_field(wp_unslash($_POST[$name])):'';
    }
    static function field($name){
        if (!self::$verified) return '';
        return self::request_field($name);
    }
    static function form($op,$id=0){
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="spcm_manage"><input type="hidden" name="op" value="'.esc_attr($op).'"><input type="hidden" name="pid" value="'.absint($id).'">';
        wp_nonce_field('spcm_'.$op.'_'.$id);
    }
    static function button($text){
        echo '<button class="button button-primary">'.esc_html($text).'</button></form>';
    }
    static function handle(){
        if(!current_user_can('manage_woocommerce'))wp_die(esc_html__('Permission denied.','suyogtech-smart-pricing-compliance-manager'));
        if ((isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : '') !== 'POST') wp_die(esc_html__('POST required.','suyogtech-smart-pricing-compliance-manager'));
        $op=self::request_field('op');$id=absint(self::request_field('pid'));
        if(!in_array($op,['appearance','global_settings','global_reset','template','report','report_print','import_evidence','backup','scan','unlock','display','start','stop','sample','evidence','announce','withdraw','export'],true)) wp_die(esc_html__('Unknown operation.','suyogtech-smart-pricing-compliance-manager'));
        check_admin_referer('spcm_'.$op.'_'.$id);
        self::$verified=true;
        if($op==='appearance'){ SPCM_Appearance::save(self::field('theme')); wp_safe_redirect(self::link('appearance')); exit; }
        if(in_array($op,['global_settings','global_reset'],true) && !$id) SPCM_Global_Settings::handle($op);
        $p=$id?wc_get_product($id):false;
        if($id && (!$p || !$p->is_type(['simple','variation']) || !current_user_can('edit_post',$id)))wp_die(esc_html__('Choose an editable simple product or variation.','suyogtech-smart-pricing-compliance-manager'));
        if($p && in_array($op,['template','report','report_print','import_evidence'],true)) SPCM_Evidence::run($op,$p);
        if($op==='backup'){
            if(!current_user_can('activate_plugins')) wp_die(esc_html__('Administrator access required.','suyogtech-smart-pricing-compliance-manager'));
            $ids=get_posts(['post_type'=>['product','product_variation'],'post_status'=>'any','fields'=>'ids','posts_per_page'=>5001,'orderby'=>'ID','order'=>'ASC','no_found_rows'=>true,'suppress_filters'=>false,'update_post_meta_cache'=>false,'update_post_term_cache'=>false]);
            if(!is_array($ids) || count($ids)>5000) wp_die(esc_html__('Offer backup unavailable or catalogue exceeds 5,000 products and variations. Use a database backup instead.','suyogtech-smart-pricing-compliance-manager'));
            $out=[];
            foreach($ids as $key){
                if(!current_user_can('edit_post',$key) || !metadata_exists('post',$key,'_alm_offer_price')) continue;
                $obj=wc_get_product($key);
                if($obj) $out[$key]=SPCM_Log::settings($obj);
            }
            nocache_headers();header('Content-Type: application/json');header('Content-Disposition: attachment; filename="offer-settings.json"');
            echo wp_json_encode(['version'=>'1.0.0','utc'=>gmdate('c'),'offers'=>$out],JSON_PRETTY_PRINT);exit;
        }
        if($op==='scan'){
            if (!current_user_can('activate_plugins')) wp_die(esc_html__('Administrator access required.','suyogtech-smart-pricing-compliance-manager'));
            if (!add_option('spcm_manual_lock',time(),'',false)) wp_die(esc_html__('A manual scan is locked. An administrator can release a stale lock in Diagnostics.','suyogtech-smart-pricing-compliance-manager'));
            try { SPCM_Log::batch(); } finally { delete_option('spcm_manual_lock'); }
        } elseif ($op==='unlock'){
            if (!current_user_can('activate_plugins')) wp_die(esc_html__('Administrator access required.','suyogtech-smart-pricing-compliance-manager'));
            $lock=(int)get_option('spcm_manual_lock');
            if ($lock && time()-$lock<600) wp_die(esc_html__('Wait ten minutes before releasing a scan lock.','suyogtech-smart-pricing-compliance-manager'));
            delete_option('spcm_manual_lock');
        }
        elseif($op==='display'){
            $mode=self::field('mode');
            if(!in_array($mode,['classic','reviewed'],true))wp_die(esc_html__('Unknown display mode.','suyogtech-smart-pricing-compliance-manager'));
            update_option('spcm_display_mode',$mode,false);
            wp_safe_redirect(self::link('display'));exit;
        }
        elseif($op==='start' || $op==='stop'){
            if(!current_user_can('activate_plugins'))wp_die(esc_html__('Administrator access required.','suyogtech-smart-pricing-compliance-manager'));
            if($op==='start' && (spcm_conflict() || !self::field('confirm')))wp_die(esc_html__('Deactivate the old pricing snippet and confirm the handover.','suyogtech-smart-pricing-compliance-manager'));
            update_option('spcm_live',$op==='start'?1:0,false);
            wp_safe_redirect(self::link('settings'));exit;
        } elseif($p && $op==='sample')SPCM_Log::observe($p,true);
        elseif($p && $op==='evidence'){
            $a=SPCM_Offers::date(self::field('start'));$b=SPCM_Offers::date(self::field('end'));$v=self::field('value');$note=self::field('note');
            if(!$a || !$b || $a>=$b || $b>time() || !preg_match('/^\d{1,12}(?:\.\d{1,8})?$/D',$v) || !$note || strlen($note)>250)wp_die(esc_html__('Check the past dates, price and supporting source.','suyogtech-smart-pricing-compliance-manager'));
            if(!SPCM_Log::write($id,'evidence',$v,'',['source'=>$note,'user'=>get_current_user_id(),'entered'=>time()],$a,$b))wp_die(esc_html__('Evidence could not be saved.','suyogtech-smart-pricing-compliance-manager'));
        } elseif($p && $op==='announce'){
            $now=time();$w=SPCM_Log::window($id,$now);$state=SPCM_Log::state($p);
            if(!defined('SPCM_ACTIVE') || !self::field('confirm') || $w['gap'] || $w['lowest']===null || $state['effective']===null || $state['effective']>=$w['lowest'] || $state['effective']>=$state['regular'] || self::field('fingerprint')!==hash('sha256',wp_json_encode([$state,$w['lowest']])))wp_die(esc_html__('Review prices again. The window must be complete and the current price must be below the reference price.','suyogtech-smart-pricing-compliance-manager'));
            if(!SPCM_Log::write($id,'campaign',$w['lowest'],hash('sha256',wp_json_encode($state)),['state'=>$state,'window'=>$w,'user'=>get_current_user_id()],$now))wp_die(esc_html__('Campaign could not be saved.','suyogtech-smart-pricing-compliance-manager'));
            wc_delete_product_transients($id);clean_post_cache($id);
        } elseif($p && $op==='withdraw'){
            if(!SPCM_Log::write($id,'campaign',null,'',['withdrawn_by'=>get_current_user_id()]))wp_die(esc_html__('Could not withdraw.','suyogtech-smart-pricing-compliance-manager'));
            wc_delete_product_transients($id);clean_post_cache($id);
        } elseif($p && $op==='export'){
            global $wpdb;$t=SPCM_Log::table();
            // Validate the entire bounded result before sending download headers.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh bounded export from the plugin-owned event table; cached evidence could omit recent records.
            $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE product_id=%d ORDER BY id LIMIT 1001",$t,$id));
            if(!is_array($rows) || $wpdb->last_error || count($rows)>1000) wp_die(esc_html__('Event export unavailable or exceeds 1,000 records. Use a database backup for the complete history.','suyogtech-smart-pricing-compliance-manager'));
            nocache_headers();header('Content-Type: text/csv; charset=UTF-8');header('X-Content-Type-Options: nosniff');header('Content-Disposition: attachment; filename="price-events-'.$id.'.csv"');
            $fp=fopen('php://output','w');fputcsv($fp,['ID','Product','Start UTC','End UTC','ISO currency','Type','Price','Details'],',','"','');
            foreach($rows as $row) fputcsv($fp,[$row->id,$id,gmdate('c',$row->stamp),$row->until_stamp?gmdate('c',$row->until_stamp):'',$row->currency,$row->kind,$row->amount,$row->details],',','"','');
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the HTTP output stream, not a filesystem file.
            fclose($fp);exit;
        }else wp_die(esc_html__('Unknown operation.','suyogtech-smart-pricing-compliance-manager'));
        wp_safe_redirect(self::link($id?'history':'overview',$id));exit;
    }
    static function when($v){return $v?wp_date('d M Y, H:i:s',(int)$v):'Pending';}
    static function money($v){return $v===null || $v===''?'—':wp_kses_post(wc_price($v,['currency'=>get_option('woocommerce_currency')]));}
    static function engine_control($live,$legacy){
        echo '<section><h2>'.esc_html__('Smart Pricing','suyogtech-smart-pricing-compliance-manager').'</h2><p><strong>'.esc_html($live?__('Ready to use','suyogtech-smart-pricing-compliance-manager'):($legacy?__('Paused: another pricing tool detected','suyogtech-smart-pricing-compliance-manager'):__('Offer pricing is paused','suyogtech-smart-pricing-compliance-manager'))).'</strong></p>';
        if ($live) echo '<p>'.esc_html__('Open a WooCommerce product and set an Offer Price and Offer Name. Products without an enabled offer keep their usual prices.','suyogtech-smart-pricing-compliance-manager').'</p><p><a class="button button-primary" href="'.esc_url(admin_url('edit.php?post_type=product')).'">'.esc_html__('Open products','suyogtech-smart-pricing-compliance-manager').'</a></p>';
        elseif ($legacy) echo '<p>'.esc_html__('An older pricing snippet may change the same prices. Turn it off before using Smart Pricing.','suyogtech-smart-pricing-compliance-manager').'</p><p><a class="button" href="'.esc_url(self::link('migration')).'">'.esc_html__('View migration instructions','suyogtech-smart-pricing-compliance-manager').'</a></p>';
        else echo '<p>'.esc_html__('Your store uses its usual WooCommerce pricing and other active pricing tools. Turning on Smart Pricing applies any existing enabled offers. Price history is still recorded when products change.','suyogtech-smart-pricing-compliance-manager').'</p>';
        if (current_user_can('activate_plugins')) {
            if (get_option('spcm_live')) { self::form('stop'); self::button(__('Pause Smart Pricing','suyogtech-smart-pricing-compliance-manager')); }
            elseif (!$legacy) { self::form('start'); echo '<input type="hidden" name="confirm" value="1">'; self::button(__('Turn on Smart Pricing','suyogtech-smart-pricing-compliance-manager')); }
        } else echo '<p>'.esc_html__('Ask a site administrator to change this setting.','suyogtech-smart-pricing-compliance-manager').'</p>';
        echo '<p>'.esc_html__('After turning pricing on or off, refresh your store cache if you use a caching plugin. Your saved offers and price history are kept.','suyogtech-smart-pricing-compliance-manager').'</p></section>';
    }
    static function settings($live,$legacy){
        self::engine_control($live,$legacy);
        echo '<section><h2>'.esc_html__('Store setup','suyogtech-smart-pricing-compliance-manager').'</h2><p>'.esc_html__('Review these settings before enabling pricing on a live store. Existing preferences are retained.','suyogtech-smart-pricing-compliance-manager').'</p><div class="spcm-settings-grid">';
        $cards=[
            ['Smart Pricing',$live?'Enabled':'Offer pricing is paused','settings','Manage pricing activation.'],
            ['Price display',SPCM_Offers::strict_display()?'Reviewed comparisons':'Classic three-layer','display','Choose how prices and discount comparisons appear.'],
            ['Appearance',SPCM_Appearance::current(),'appearance','Choose your personal workspace theme.'],
            ['Merchant context',get_woocommerce_currency().' / '.wp_timezone_string(),'merchant','Currency, tax and timezone are inherited from WooCommerce and WordPress.'],
            ['Historical evidence','30-day review','evidence','Import documented prices and download reports.'],
            ['Monitoring','Product changes and manual records','diagnostics','No recurring catalogue scans. Historical coverage requires documented evidence.']
        ];
        foreach($cards as [$label,$value,$tab,$description]){
            echo '<article class="spcm-setting-card"><h3>'.esc_html($label).'</h3><strong>'.esc_html($value).'</strong><p>'.esc_html($description).'</p><a class="button" href="'.esc_url(self::link($tab)).'">'.esc_html__('Manage','suyogtech-smart-pricing-compliance-manager').'</a></article>';
        }
        echo '</div></section><section><h2>'.esc_html__('Setup checklist','suyogtech-smart-pricing-compliance-manager').'</h2><ul class="spcm-checklist">';
        foreach([
            [$live?'Smart Pricing is on':'Smart Pricing is paused', $live],
            [$legacy?'Legacy pricing code detected':'No known legacy pricing class detected',!$legacy],
            ['Verify protected and permitted coupons in a staging checkout',null],
            ['Review historical evidence before publishing reductions',null],
            ['Clear page caches after changing storefront prices',null]
        ] as [$label,$status]) echo '<li><span class="dashicons dashicons-'.($status===true?'yes-alt':($status===false?'warning':'marker')).'" aria-hidden="true"></span>'.esc_html($label).'</li>';
        echo '</ul><p>'.esc_html__('Coupon and third-party discount permissions are configured per simple product or variation. The checklist does not certify checkout accuracy or legal compliance.','suyogtech-smart-pricing-compliance-manager').'</p></section>';
    }
    static function screen(){
        if(!current_user_can('manage_woocommerce'))return;
        global $wpdb;$t=SPCM_Log::table();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation or search; sanitized below and protected by admin capabilities.
        $tab=isset($_GET['tab']) && is_string($_GET['tab'])?sanitize_key(wp_unslash($_GET['tab'])):'setup';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation or search; sanitized below and protected by admin capabilities.
        $id=isset($_GET['pid']) && is_scalar($_GET['pid'])?absint(wp_unslash($_GET['pid'])):0;
        if($id && !current_user_can('edit_post',$id)) $id=0;
        $live=defined('SPCM_ACTIVE');$legacy=spcm_conflict();
        $groups=[
            __('Workspace','suyogtech-smart-pricing-compliance-manager')=>['setup'=>[__('Getting started','suyogtech-smart-pricing-compliance-manager'),'welcome-learn-more'],'overview'=>[__('Overview','suyogtech-smart-pricing-compliance-manager'),'dashboard'],'display'=>[__('Price display','suyogtech-smart-pricing-compliance-manager'),'tag'],'history'=>[__('Price history','suyogtech-smart-pricing-compliance-manager'),'backup']],
            __('Compliance','suyogtech-smart-pricing-compliance-manager')=>['compliance'=>[__('Compliance Centre','suyogtech-smart-pricing-compliance-manager'),'shield'],'evidence'=>[__('Evidence & reports','suyogtech-smart-pricing-compliance-manager'),'media-document']],
            __('Configuration','suyogtech-smart-pricing-compliance-manager')=>['settings'=>[__('Settings','suyogtech-smart-pricing-compliance-manager'),'admin-generic'],'merchant'=>[__('Merchant context','suyogtech-smart-pricing-compliance-manager'),'store'],'appearance'=>[__('Appearance','suyogtech-smart-pricing-compliance-manager'),'art'],'migration'=>[__('Migration','suyogtech-smart-pricing-compliance-manager'),'migrate'],'diagnostics'=>[__('Diagnostics','suyogtech-smart-pricing-compliance-manager'),'admin-tools']]
        ];
        $pages=array_merge(...array_values($groups));
        if(!isset($pages[$tab])) $tab='setup';
        echo '<div class="wrap spcm spcm-'.esc_attr(SPCM_Appearance::current()).'"><aside class="spcm-sidebar"><div class="spcm-brand"><span class="dashicons dashicons-chart-line" aria-hidden="true"></span><div><strong>'.esc_html__('Smart Pricing','suyogtech-smart-pricing-compliance-manager').'</strong><small>'.esc_html__('Compliance Manager · SuyogTech','suyogtech-smart-pricing-compliance-manager').' <span class="spcm-version">v1.0.0</span></small></div></div><nav aria-label="'.esc_attr__('Pricing workspace navigation','suyogtech-smart-pricing-compliance-manager').'">';
        foreach($groups as $group=>$items){
            echo '<div class="spcm-nav-group"><p>'.esc_html($group).'</p>';
            foreach($items as $k=>$item) echo '<a class="'.($k===$tab?'selected':'').'" '.($k===$tab?'aria-current="page"':'').' href="'.esc_url(self::link($k,$id)).'"><span class="dashicons dashicons-'.esc_attr($item[1]).'" aria-hidden="true"></span>'.esc_html($item[0]).'</a>';
            echo '</div>';
        }
        echo '</nav></aside><div class="spcm-main"><header><div><small>'.esc_html__('PRICING WORKSPACE','suyogtech-smart-pricing-compliance-manager').'</small><h1>'.esc_html($pages[$tab][0]).'</h1></div><b>'.esc_html($live?__('Pricing enabled','suyogtech-smart-pricing-compliance-manager'):__('Offer pricing is paused','suyogtech-smart-pricing-compliance-manager')).'</b></header>';
        if(get_option('spcm_failed'))echo '<p class="notice notice-warning">A log write failed. Review coverage from '.esc_html(self::when(get_option('spcm_failed'))).'.</p>';
        if($tab==='setup'){
            SPCM_Setup::screen($live,$legacy);
        }elseif($tab==='settings'){
            SPCM_Global_Settings::screen();
            self::settings($live,$legacy);
        }elseif($tab==='appearance'){
            SPCM_Appearance::screen();
        }elseif($tab==='merchant'){
            SPCM_Appearance::merchant();
        }elseif($tab==='compliance'){
            SPCM_Compliance::screen($id);
        }elseif($tab==='evidence'){
            SPCM_Evidence::screen($id);
        }elseif($tab==='display'){
            $strict=SPCM_Offers::strict_display();
            echo '<section><h2>'.esc_html__('Storefront prices','suyogtech-smart-pricing-compliance-manager').'</h2>';
            if(!$live)echo '<p><strong>'.esc_html__('Offer pricing is paused.','suyogtech-smart-pricing-compliance-manager').'</strong> '.esc_html__('Enable pricing under Settings to apply these layouts.','suyogtech-smart-pricing-compliance-manager').'</p>';
            self::form('display');
            echo '<div><p><label><input type="radio" name="mode" value="classic" '.checked(!$strict,true,false).'> <strong>Classic three-layer pricing</strong></label></p><p>Product grids show regular and active sale prices. The main product shows the offer price and name as well. Checkout uses the effective offer. Badges compare the displayed price with the regular price. Comparisons can appear without reviewed history.</p>';
            echo '<p><label><input type="radio" name="mode" value="reviewed" '.checked($strict,true,false).'> <strong>Reviewed comparisons only</strong></label></p><p>Show the current amount alone until a reference is approved. Approved grids show the effective price and compare it with the prior price for badges.</p></div>';
            self::button(__('Save display settings','suyogtech-smart-pricing-compliance-manager'));
            echo '<p>'.esc_html__('Review every advertised reduction before publishing. The classic grid cannot use an offer reference for a different sale price. Clear page caches after changes.','suyogtech-smart-pricing-compliance-manager').'</p></section>';
        }elseif($tab==='migration'){
            echo '<section><h2>'.esc_html__('Move your existing offers','suyogtech-smart-pricing-compliance-manager').'</h2><p>'.esc_html__('1. Download your offer settings and back up your database. The plugin reads existing offer fields in place.','suyogtech-smart-pricing-compliance-manager').'</p>';
            self::form('backup');self::button(__('Download settings JSON','suyogtech-smart-pricing-compliance-manager'));
            echo '<p>'.esc_html__('2. On staging, deactivate previous Three Layer Pricing snippets, then reload this screen.','suyogtech-smart-pricing-compliance-manager').'</p><strong>'.($legacy?'Earlier pricing code detected':'No known earlier class detected').'</strong><p>'.esc_html__('3. Enable pricing and compare a test order with the original checkout. Clear page caches.','suyogtech-smart-pricing-compliance-manager').'</p>';
            if(current_user_can('activate_plugins')){
                if(get_option('spcm_live')){self::form('stop');self::button(__('Return to monitoring','suyogtech-smart-pricing-compliance-manager'));}
                elseif(!$legacy){self::form('start');echo '<label><input type="checkbox" name="confirm" value="1" required> '.esc_html__('I backed up my settings and disabled the old snippet.','suyogtech-smart-pricing-compliance-manager').'</label>';self::button(__('Enable pricing','suyogtech-smart-pricing-compliance-manager'));}
            }
            echo '<p>'.esc_html__('Rollback by returning to monitoring before reactivating the previous snippet. Keep orders and price records in place.','suyogtech-smart-pricing-compliance-manager').'</p></section>';
        }elseif($tab==='history'){
            echo '<section><form method="get"><input type="hidden" name="page" value="'.esc_attr(self::PAGE).'"><input type="hidden" name="tab" value="history"><label>'.esc_html__('Simple product or variation ID','suyogtech-smart-pricing-compliance-manager').' <input type="number" min="1" name="pid" required value="'.esc_attr($id?:'').'"></label><button class="button">Inspect</button></form>';
        SPCM_Intelligence::picker('history',$id);
            $p=$id?wc_get_product($id):false;
            if($p && $p->is_type(['simple','variation']) && current_user_can('edit_post',$id)){
                $w=SPCM_Log::window($id,time(),true);$state=SPCM_Log::state($p);
                echo '<h2>'.esc_html($p->get_name()).'</h2><p>Configured price '.wp_kses_post(self::money($state['effective'])).' &nbsp; • &nbsp; 30-day low observed '.wp_kses_post(self::money($w['lowest'])).' &nbsp; • &nbsp; Published prior price '.wp_kses_post(self::money(SPCM_Log::prior($p))).'</p><p>Uncovered time in the preceding 30 days: '.esc_html(ceil($w['gap']/60)).' minutes. Times use '.esc_html(wp_timezone_string()).'.</p>';
                SPCM_Intelligence::timeline($w);
                echo '<div class="actions">'; self::form('sample',$id);self::button(__('Record now','suyogtech-smart-pricing-compliance-manager'));self::form('export',$id);self::button(__('Export events CSV (up to 1,000 records)','suyogtech-smart-pricing-compliance-manager'));echo '</div>';
                echo '<details><summary>'.esc_html__('Add documented historical price','suyogtech-smart-pricing-compliance-manager').'</summary><p>'.esc_html__('Use the lowest available price for a continuous verified period. Store prices on the same tax basis as WooCommerce. Evidence is append-only and invalidates a published reference.','suyogtech-smart-pricing-compliance-manager').'</p>';
                self::form('evidence',$id);
                echo '<label>'.esc_html__('From','suyogtech-smart-pricing-compliance-manager').' <input type="datetime-local" name="start" required></label><label>'.esc_html__('Until','suyogtech-smart-pricing-compliance-manager').' <input type="datetime-local" name="end" required></label><label>'.esc_html__('Lowest price','suyogtech-smart-pricing-compliance-manager').' <input type="number" step="any" min="0" name="value" required></label><label>'.esc_html__('Evidence reference','suyogtech-smart-pricing-compliance-manager').' <input name="note" required maxlength="250"></label>';
                self::button(__('Record evidence','suyogtech-smart-pricing-compliance-manager'));echo '</details>';
                echo '<h3>'.esc_html__('Announce a reduction now','suyogtech-smart-pricing-compliance-manager').'</h3><p>'.esc_html__('Check any public discounts, coupon rules, tax changes and gaps first. The preceding 30 days end at publication. Existing offers may already be part of the low. Do not backdate campaigns.','suyogtech-smart-pricing-compliance-manager').'</p>';
                if($live && !$w['gap'] && $w['lowest']!==null && $state['effective']!==null && $state['effective']<$w['lowest'] && $state['effective']<$state['regular']){
                    self::form('announce',$id);echo '<input type="hidden" name="fingerprint" value="'.esc_attr(hash('sha256',wp_json_encode([$state,$w['lowest']]))).'"><label><input type="checkbox" name="confirm" required> I verified the history and all applicable public offers.</label>';self::button(__('Publish prior price','suyogtech-smart-pricing-compliance-manager'));
                }else echo '<p>'.esc_html__('Publication requires active pricing, full coverage and a lower current price. You can also launch a new reduction when saving a product.','suyogtech-smart-pricing-compliance-manager').'</p>';
                if(SPCM_Log::prior($p)!==null){self::form('withdraw',$id);self::button(__('Withdraw disclosure','suyogtech-smart-pricing-compliance-manager'));}
                echo '<h3>'.esc_html__('Latest 50 records','suyogtech-smart-pricing-compliance-manager').'</h3><div class="scroll"><table><tr><th>'.esc_html__('Start','suyogtech-smart-pricing-compliance-manager').'</th><th>'.esc_html__('Type','suyogtech-smart-pricing-compliance-manager').'</th><th>'.esc_html__('Price','suyogtech-smart-pricing-compliance-manager').'</th><th>'.esc_html__('Source or end','suyogtech-smart-pricing-compliance-manager').'</th></tr>';
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh bounded admin history from the plugin-owned table.
                $recent=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE product_id=%d ORDER BY id DESC LIMIT 50",$t,$id));
                foreach((array)$recent as $row){
                    $info=json_decode($row->details,true);
                    echo '<tr><td>'.esc_html(self::when($row->stamp)).'</td><td>'.esc_html($row->kind).'</td><td>'.esc_html($row->currency.' '.($row->amount??'—')).'</td><td>'.esc_html($row->until_stamp?self::when($row->until_stamp).' · '.($info['source']??''):($info['name']??'')).'</td></tr>';
                }
                echo '</table></div>';
            }elseif($id)echo '<p>'.esc_html__('No editable simple product or variation found.','suyogtech-smart-pricing-compliance-manager').'</p>';
            echo '</section>';
        }elseif($tab==='diagnostics'){
            $report=['Version'=>'1.0.0','WordPress'=>get_bloginfo('version'),'PHP'=>PHP_VERSION,'WooCommerce'=>WC_VERSION,'FlyCart'=>defined('WDR_VERSION')?WDR_VERSION:(class_exists('Wdr\App\Controllers\ManageDiscount')?'Detected':'Not detected'),'Currency'=>get_option('woocommerce_currency'),'Timezone'=>wp_timezone_string(),'Legacy snippet'=>$legacy?'Detected':'Not detected','Display'=>SPCM_Offers::strict_display()?'Reviewed':'Classic','Percentage badges'=>SPCM_Global_Settings::get()['badges'],'Badge decimals'=>SPCM_Global_Settings::get()['precision'],'Offer label style'=>SPCM_Global_Settings::get()['label_style'],'Prior price style'=>SPCM_Global_Settings::get()['prior_style'],'Supported pricing types'=>'Simple products and individual variations','Checkout presentation'=>'Classic totals and Store API item data; staging test required','Pricing'=>$live?'Live':'Monitoring','Monitoring'=>'Changes and manual only','Last batch'=>self::when(get_option('spcm_scan')),'Manual scan lock'=>self::when(get_option('spcm_manual_lock')),'Legacy cron event'=>self::when(wp_next_scheduled('spcm_poll')),'Last write error'=>get_option('spcm_failed')?self::when(get_option('spcm_failed')):'None recorded','Cron disabled'=>defined('DISABLE_WP_CRON')&&DISABLE_WP_CRON?'Use external scheduler':'No'];
            echo '<section><h2>'.esc_html__('System report','suyogtech-smart-pricing-compliance-manager').'</h2><textarea rows="16" readonly aria-label="'.esc_attr__('System report','suyogtech-smart-pricing-compliance-manager').'">'.esc_textarea(wp_json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)).'</textarea><p>'.esc_html__('Copy this report for support. External checkout rules and page caches require storefront testing.','suyogtech-smart-pricing-compliance-manager').'</p></section>';
            if(current_user_can('activate_plugins') && get_option('spcm_manual_lock')) { self::form('unlock'); self::button(__('Release stale scan lock','suyogtech-smart-pricing-compliance-manager')); }
        }else{
            self::engine_control($live,$legacy);
            echo '<div class="metrics">';
            foreach(['Pricing'=>$live?'Enabled':'Offer pricing is paused','Display'=>SPCM_Offers::strict_display()?'Reviewed':'Classic'] as $label=>$v)echo '<section>'.esc_html($label).'<strong>'.esc_html((string)$v).'</strong></section>';
            echo '</div><section><h2>'.esc_html__('Published simple products','suyogtech-smart-pricing-compliance-manager').'</h2><p>'.esc_html__('Configured amounts exclude external discounts. For variable products, edit the individual variation and follow its Price History link. Review individual products or record a manual batch.','suyogtech-smart-pricing-compliance-manager').'</p>';
            echo '<p><a class="button" href="'.esc_url(admin_url('edit.php?post_type=product&product_type=variable')).'">'.esc_html__('Manage variable products','suyogtech-smart-pricing-compliance-manager').'</a> <a class="button" href="'.esc_url(self::link('history')).'">'.esc_html__('Inspect a product or variation','suyogtech-smart-pricing-compliance-manager').'</a></p>';
            self::form('scan');self::button(__('Record next 5 products (manual)','suyogtech-smart-pricing-compliance-manager'));
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation or search; sanitized below and protected by admin capabilities.
            $page=max(1,absint(isset($_GET['pg']) && is_scalar($_GET['pg']) ? wp_unslash($_GET['pg']) : 1));
            $products=wc_get_products(['type'=>'simple','status'=>'publish','limit'=>21,'offset'=>($page-1)*20,'paginate'=>false,'orderby'=>'ID','order'=>'ASC']);
            echo '<div class="scroll"><table><tr><th>'.esc_html__('Product','suyogtech-smart-pricing-compliance-manager').'</th><th>'.esc_html__('Base','suyogtech-smart-pricing-compliance-manager').'</th><th>'.esc_html__('Offer setting','suyogtech-smart-pricing-compliance-manager').'</th><th>'.esc_html__('History','suyogtech-smart-pricing-compliance-manager').'</th></tr>';
            foreach(array_slice($products,0,20) as $obj){
                $key=$obj->get_id();
                echo '<tr><td><a href="'.esc_url(self::link('history',$key)).'">'.esc_html($obj->get_name()).'</a></td><td>'.wp_kses_post(self::money(SPCM_Offers::base($obj))).'</td><td>'.wp_kses_post(self::money(SPCM_Offers::meta($obj,'price'))).'</td><td>'.'<a href="'.esc_url(self::link('history',$key)).'">Inspect</a> · <a href="'.esc_url(self::link('compliance',$key)).'">Review</a></td></tr>';
            }
            echo '</table></div>';
            if($page>1)echo '<a href="'.esc_url(add_query_arg('pg',$page-1,self::link())).'">Previous</a> ';
            if(count($products)>20)echo '<a href="'.esc_url(add_query_arg('pg',$page+1,self::link())).'">Next</a>';
            echo '</section>';
        }
        echo '</div></div>';
    }
}
