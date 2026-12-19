<?php
defined( 'ABSPATH' ) || exit;
final class SPCM_Offers {
    const P = '_alm_offer_';
    static function boot() {
        add_action('woocommerce_product_options_pricing', [__CLASS__, 'fields']);
        add_action('woocommerce_admin_process_product_object', [__CLASS__, 'save']);
        add_filter('woocommerce_get_price_html', [__CLASS__, 'html'], PHP_INT_MAX, 2);
        add_action('woocommerce_variation_options_pricing',[__CLASS__,'variation_fields'],20,3);
        add_action('woocommerce_admin_process_variation_object',[__CLASS__,'variation_save'],20,2);
        add_filter('woocommerce_product_variation_get_price',[__CLASS__,'price'],PHP_INT_MAX,2);
        add_filter('woocommerce_available_variation',[__CLASS__,'variation_data'],99,3);
        add_filter('woocommerce_product_get_price', [__CLASS__, 'price'], PHP_INT_MAX, 2);
        add_action('woocommerce_before_calculate_totals', [__CLASS__, 'cart'], PHP_INT_MAX);
        add_filter('woocommerce_coupon_get_items_to_apply', [__CLASS__, 'coupon_items'], PHP_INT_MAX);
        add_filter('woocommerce_coupon_is_valid_for_product', [__CLASS__, 'coupon'], PHP_INT_MAX, 2);
        add_filter('woocommerce_coupon_is_valid_for_cart', [__CLASS__, 'cart_coupon'], PHP_INT_MAX, 2);
        add_filter('woocommerce_sale_flash', [__CLASS__, 'flash'], PHP_INT_MAX, 3);
        add_filter('woocommerce_sale_badge_text', [__CLASS__, 'badge'], PHP_INT_MAX, 2);
        add_action('wp_enqueue_scripts', [__CLASS__, 'css'], 99);
        add_filter('advanced_woo_discount_rules_filter_passed', [__CLASS__, 'fly_filter'], PHP_INT_MAX, 3);
        add_filter('advanced_woo_discount_rules_process_discount_for_product_which_do_not_matched_filters', [__CLASS__, 'fly_unmatched'], PHP_INT_MAX, 2);
        add_filter('advanced_woo_discount_rules_calculate_discount_for_cart_item', [__CLASS__, 'fly_cart'], PHP_INT_MAX, 2);
        add_filter('advanced_woo_discount_rules_modify_price_html', [__CLASS__, 'fly_html'], PHP_INT_MAX, 3);
        add_action('woocommerce_before_calculate_totals', [__CLASS__, 'prepare_cart'], 1);
        add_filter('woocommerce_get_item_data', [__CLASS__, 'item_data'], 99, 2);
        add_filter('woocommerce_cart_item_price', [__CLASS__, 'cart_display'], 99, 3);
        add_filter('woocommerce_cart_item_subtotal', [__CLASS__, 'cart_subtotal'], 99, 3);
        add_filter('woocommerce_coupon_is_valid', [__CLASS__, 'coupon_valid'], PHP_INT_MAX, 2);
        add_action('woocommerce_cart_totals_before_order_total', [__CLASS__, 'saving_row']);
        add_action('woocommerce_review_order_before_order_total', [__CLASS__, 'saving_row']);
        add_shortcode('alm_offer_price', [__CLASS__, 'shortcode']);
        add_shortcode('spcm_price', [__CLASS__, 'shortcode']);
        add_action('woocommerce_store_api_cart_errors', [__CLASS__, 'block_check'], 99, 2);
        add_action('woocommerce_after_checkout_validation', [__CLASS__, 'classic_check'], 99, 2);
    }
    static function meta($p,$k) { return $p->get_meta(self::P.$k,true); }
    static function base($p) {
        $r=$p->get_regular_price('edit'); $s=$p->get_sale_price('edit');
        $a=$p->get_date_on_sale_from('edit'); $b=$p->get_date_on_sale_to('edit'); $n=time();
        return $s!=='' && is_numeric($s) && $s>=0 && $r!=='' && $s<$r && (!$a || $a->getTimestamp()<=$n) && (!$b || $b->getTimestamp()>=$n) ? $s : $r;
    }
    static function offer($p) {
        if (!($p instanceof WC_Product) || !$p->is_type(['simple','variation']) || self::meta($p,'enabled')==='no') return null;
        $o=self::meta($p,'price'); $b=self::base($p); $n=time();
        $from=(int)self::meta($p,'from'); $to=(int)self::meta($p,'to');
        if ($o==='' || !is_numeric($o) || $o<0 || $b==='' || !is_numeric($b) || $o>=$b || ($from && $n<$from) || ($to && $n>=$to)) return null;
        return (float)$o;
    }
    static function local($p,$k) { $v=(int)self::meta($p,$k); return $v ? wp_date('Y-m-d\\TH:i',$v,wp_timezone()) : ''; }
    static function fields() {
        global $product_object, $post; $p=$product_object;
        if (!$p instanceof WC_Product && !empty($post->ID)) $p=wc_get_product($post->ID);
        if (!$p instanceof WC_Product) return;
        echo '<div class="show_if_simple">';
        wp_nonce_field('spcm_offer','spcm_token');
        woocommerce_wp_text_input(['id'=>self::P.'price','label'=>'Offer price ('.get_woocommerce_currency_symbol().')','data_type'=>'price','value'=>self::meta($p,'price')]);
        woocommerce_wp_text_input(['id'=>self::P.'name','label'=>'Offer name','value'=>SPCM_Global_Settings::field($p,'name')]);
        woocommerce_wp_checkbox(['id'=>self::P.'enabled','label'=>'Enable offer','value'=>self::meta($p,'enabled')==='no'?'no':'yes']);
        woocommerce_wp_checkbox(['id'=>self::P.'coupons','label'=>'Allow coupons on offer','value'=>SPCM_Global_Settings::field($p,'coupons')==='yes'?'yes':'no','description'=>'Unchecked: blocks native WooCommerce coupons on this offer.']);
        woocommerce_wp_checkbox(['id'=>self::P.'flycart','label'=>'Allow FlyCart discounts','value'=>SPCM_Global_Settings::field($p,'flycart')==='yes'?'yes':'no','description'=>'Unchecked: exclude active offers from supported FlyCart rule filters. Advanced rules require testing.']);
        woocommerce_wp_checkbox(['id'=>self::P.'show_savings','label'=>'Show offer savings','value'=>SPCM_Global_Settings::field($p,'show_savings')==='no'?'no':'yes']);
        foreach (['from'=>'Offer starts','to'=>'Offer expires'] as $k=>$label) woocommerce_wp_text_input(['id'=>self::P.$k,'label'=>$label.' ('.wp_timezone_string().')','type'=>'datetime-local','value'=>self::local($p,$k)]);
        woocommerce_wp_text_input(['id'=>self::P.'color','label'=>'Offer label colour','type'=>'color','value'=>sanitize_hex_color(SPCM_Global_Settings::field($p,'color'))?:'#a83b00']);
        if ($p->get_id()) {
            $w=SPCM_Log::window($p->get_id(),time());
            echo '<p class="form-field">30-day observed low: '.wp_kses_post(SPCM_Dashboard::money($w['lowest'])).' · Uncovered minutes: '.esc_html(ceil($w['gap']/60)).'</p>';
            woocommerce_wp_checkbox(['id'=>'spcm_launch','label'=>'Announce on save','value'=>'no','description'=>'I checked all public offers and the history. Publish only if the new price is below the verified 30-day low.']);
        }
        echo '</div>';
    }
    static function variation_fields($loop,$data,$post) {
        $p=wc_get_product($post->ID);
        if (!$p || !$p->is_type('variation')) return;
        $id=$p->get_id();
        echo '<div class="form-row form-row-full"><strong>'.esc_html__('Smart Pricing — variation offer','suyogtech-smart-pricing-compliance-manager').'</strong><p>'.esc_html__('Set this option’s own offer. Leave price blank to use its WooCommerce price. Dates use the store timezone.','suyogtech-smart-pricing-compliance-manager').'</p></div>';
        wp_nonce_field('spcm_variation_'.$id,'spcm_variation_token_'.$id,false);
        foreach (['price'=>__('Offer price','suyogtech-smart-pricing-compliance-manager'),'name'=>__('Offer name','suyogtech-smart-pricing-compliance-manager'),'from'=>__('Offer starts','suyogtech-smart-pricing-compliance-manager'),'to'=>__('Offer expires','suyogtech-smart-pricing-compliance-manager'),'color'=>__('Offer label colour','suyogtech-smart-pricing-compliance-manager')] as $k=>$label) {
            $value=in_array($k,['from','to'],true)?self::local($p,$k):SPCM_Global_Settings::field($p,$k);
            if ($k==='color') $value=sanitize_hex_color($value)?:'#a83b00';
            woocommerce_wp_text_input(['id'=>'spcm_v_'.$id.'_'.$k,'label'=>$label,'value'=>$value,'type'=>in_array($k,['from','to'],true)?'datetime-local':($k==='color'?'color':'text'),'wrapper_class'=>'form-row form-row-full']);
        }
        foreach (['enabled'=>__('Enable offer','suyogtech-smart-pricing-compliance-manager'),'coupons'=>__('Allow coupons','suyogtech-smart-pricing-compliance-manager'),'flycart'=>__('Allow FlyCart discounts','suyogtech-smart-pricing-compliance-manager'),'show_savings'=>__('Show savings','suyogtech-smart-pricing-compliance-manager')] as $k=>$label) {
            $value=$k==='enabled'?self::meta($p,$k):SPCM_Global_Settings::field($p,$k);
            $checked=in_array($k,['enabled','show_savings'],true)?$value!=='no':$value==='yes';
            woocommerce_wp_checkbox(['id'=>'spcm_v_'.$id.'_'.$k,'label'=>$label,'value'=>$checked?'yes':'no','cbvalue'=>'yes','wrapper_class'=>'form-row form-row-full']);
        }
        echo '<p><a href="'.esc_url(SPCM_Dashboard::link('history',$id)).'">'.esc_html__('Review variation price history','suyogtech-smart-pricing-compliance-manager').'</a></p>';
    }
    // Require the complete scalar text-field set after nonce and capability checks.
    // Checkboxes may be absent when unchecked; array values are never accepted.
    private static function complete_fields($prefix) {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Both callers have verified their operation-specific nonce before calling this method.
        foreach (['price','name','from','to','color'] as $k) if (!isset($_POST[$prefix.$k]) || !is_string($_POST[$prefix.$k])) return false;
        foreach (['enabled','coupons','flycart','show_savings'] as $k) if (isset($_POST[$prefix.$k]) && !is_string($_POST[$prefix.$k])) return false;
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        return true;
    }
    static function variation_save($p,$index) {
        $id=$p->get_id();
        if (!$p->is_type('variation') || !current_user_can('edit_post',$p->get_parent_id()) || !current_user_can('edit_post',$id)) return;
        $token='spcm_variation_token_'.$id;
        if (!isset($_POST[$token]) || !is_string($_POST[$token]) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[$token])),'spcm_variation_'.$id)) return;
        if (!self::complete_fields('spcm_v_'.$id.'_')) {
            WC_Admin_Meta_Boxes::add_error(__('Incomplete variation offer fields. Previous offer settings were retained.','suyogtech-smart-pricing-compliance-manager'));
            return;
        }
        $values=[];
        foreach (['price','name','from','to','color','enabled','coupons','flycart','show_savings'] as $k) {
            $key='spcm_v_'.$id.'_'.$k;
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Variation-specific nonce and edit permissions verified above.
            $values[$k]=isset($_POST[$key]) && is_string($_POST[$key])?sanitize_text_field(wp_unslash($_POST[$key])):'';
        }
        $read=static function($k)use($values){return $values[$k]??'';};
        self::save_values($p,$read);
    }
    static function variation_data($data,$parent,$p) {
        if (!$p instanceof WC_Product || !$p->is_type('variation') || empty($data['variation_is_visible'])) return $data;
        $offer=self::offer($p);
        $effective=$offer??self::base($p);
        if ($effective==='' || !is_numeric($effective)) return $data;
        if ($offer!==null || self::strict_display()) {
            $data['display_price']=(float)self::display($p,$effective);
            if (self::strict_display()) {
                $prior=SPCM_Log::prior($p);
                $data['display_regular_price']=(float)self::display($p,$prior!==null && $prior>$effective?$prior:$effective);
            }
            $data['price_html']='<span class="price">'.self::public_price($p,true).'</span>';
        } elseif (empty($data['price_html'])) {
            // Parent ranges are not the price of a selected variation.
            // Preserve WooCommerce/third-party HTML for non-offer choices.
            $data['price_html']='<span class="price">'.$p->get_price_html().'</span>';
        }
        return $data;
    }
    static function post($k) {
        if (!isset($_POST['spcm_token']) || !is_string($_POST['spcm_token']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['spcm_token'])),'spcm_offer')) return '';
        return isset($_POST[self::P.$k]) && is_string($_POST[self::P.$k]) ? sanitize_text_field(wp_unslash($_POST[self::P.$k])) : ''; }
    static function date($s) {
        if ($s==='') return 0;
        $d=DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i',$s,wp_timezone());
        return $d && $d->format('Y-m-d\\TH:i')===$s ? $d->getTimestamp() : false;
    }
    static function save($p) {
        if (!$p->is_type('simple') || !current_user_can('edit_post',$p->get_id())) return;
        if (!isset($_POST['spcm_token']) || !is_string($_POST['spcm_token']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['spcm_token'])),'spcm_offer')) return;
        if (!self::complete_fields(self::P)) {
            WC_Admin_Meta_Boxes::add_error(__('Incomplete offer fields. Previous offer settings were retained.','suyogtech-smart-pricing-compliance-manager'));
            return;
        }
        if (isset($_POST['spcm_launch']) && $_POST['spcm_launch']==='yes') SPCM_Log::prepare($p);
        self::save_values($p,[__CLASS__,'post']);
    }
    private static function save_values($p,$read) {
        $raw=$read('price'); $o=wc_format_decimal(str_replace(',','.',$raw),wc_get_price_decimals()); $r=$p->get_regular_price('edit'); $s=$p->get_sale_price('edit');
        $a=self::date($read('from')); $b=self::date($read('to'));
        $sale_start=$p->get_date_on_sale_from('edit'); $sale_end=$p->get_date_on_sale_to('edit');
        $start=max(time(),(int)$a);
        $overlap=(!$sale_end || $sale_end->getTimestamp()>=$start) && (!$b || !$sale_start || $sale_start->getTimestamp()<$b);
        $limit=$overlap && $s!=='' && is_numeric($s) && $s<$r ? $s : $r;
        if (($raw!=='' && (!preg_match('/^[0-9]+(?:[.,][0-9]+)?$/D',$raw) || $o==='' || !is_numeric($o) || $o<0 || $r==='' || $o>=$limit)) || $a===false || $b===false || ($a && $b && $a>=$b)) {
            unset(SPCM_Log::$pending[$p->get_id()]);
            WC_Admin_Meta_Boxes::add_error(__('Invalid offer price or dates. Offer disabled; previous settings retained.','suyogtech-smart-pricing-compliance-manager'));
            $p->update_meta_data(self::P.'enabled','no'); return;
        }
        foreach (['price'=>$raw===''?'':$o,'name'=>$read('name'),'enabled'=>$read('enabled')==='yes'?'yes':'no','coupons'=>$read('coupons')==='yes'?'yes':'no','flycart'=>$read('flycart')==='yes'?'yes':'no','show_savings'=>$read('show_savings')==='yes'?'yes':'no','from'=>$a,'to'=>$b,'color'=>sanitize_hex_color($read('color'))?:'#a83b00'] as $k=>$v) $p->update_meta_data(self::P.$k,$v);
    }
    static function single($p) { return is_product() && (int)get_queried_object_id()===(int)($p->is_type('variation')?$p->get_parent_id():$p->get_id()); }
    static function customer() { return !is_admin() || wp_doing_ajax(); }
    // Keep cart objects separate from catalog price presentation.
    static $cart_objects;
    static function fly_locked($p) { return self::offer($p)!==null && self::meta($p,'flycart')!=='yes'; }
    static function fly_filter($valid,$rule=null,$p=null) { return self::fly_locked($p)?false:$valid; }
    static function fly_unmatched($valid,$p) { return self::fly_locked($p)?false:$valid; }
    static function fly_cart($valid,$item) { return is_array($item) && isset($item['data']) && self::fly_locked($item['data'])?false:$valid; }
    static function fly_html($valid,$html=null,$p=null) { return self::fly_locked($p)?false:$valid; }
    static function price($v,$p) {
        if (!self::customer()) return $v;
        $o=self::offer($p);
        if ($o===null) return $v;
        if (self::$cart_objects && isset(self::$cart_objects[$p]) && !self::fly_locked($p)) return $v;
        return $o;
    }
    static function prepare_cart($cart) {
        if (!self::customer() || !$cart instanceof WC_Cart) return;
        if (!self::$cart_objects) self::$cart_objects=new SplObjectStorage();
        foreach ($cart->get_cart() as $key=>$item) {
            $p=$item['data']; $o=self::offer($p);
            if ($o!==null) {
                self::$cart_objects[$p]=true; $p->set_price($o);
                $cart->cart_contents[$key]['alm_tlp_managed']=true;
            } elseif (!empty($item['alm_tlp_managed'])) {
                $p->set_price(self::base($p)); unset($cart->cart_contents[$key]['alm_tlp_managed']);
            }
        }
    }
    static function cart($cart) {
        if (!self::customer() || !$cart instanceof WC_Cart) return;
        foreach ($cart->get_cart() as $item) {
            $p=$item['data']; if (self::fly_locked($p)) $p->set_price(self::offer($p));
        }
    }
    static function locked($p) { return self::offer($p)!==null && self::meta($p,'coupons')!=='yes'; }
    static function coupon($valid,$p) { return self::locked($p)?false:$valid; }
    static function coupon_items($items) { return array_filter($items, function($item) { return !isset($item->product) || !self::locked($item->product); }); }
    // Fixed-cart coupons cannot reliably be isolated per item by the product filter.
    // Reject such coupons for the entire mixed cart when a protected offer is present.
    static function cart_coupon($valid,$coupon) {
        if (!$valid || !WC()->cart || !self::customer() || !$coupon->is_type('fixed_cart')) return $valid;
        foreach (WC()->cart->get_cart() as $item) if (self::locked($item['data'])) return false;
        return $valid;
    }
    // Coupon rejection for carts consisting entirely of protected offer items.
    static function coupon_valid($valid,$coupon) {
        if (!$valid || !WC()->cart instanceof WC_Cart || !self::customer()) return $valid;
        $items=WC()->cart->get_cart();
        if ($coupon->is_type('fixed_cart')) foreach ($items as $line) if (self::locked($line['data'])) return false;
        if (!$items) return $valid;
        foreach ($items as $item) if (!self::locked($item['data'])) return $valid;
        return false;
    }
    static function cart_amount($p,$price,$qty=1) {
        $args=['price'=>$price,'qty'=>$qty];
        return WC()->cart && WC()->cart->display_prices_including_tax() ? wc_get_price_including_tax($p,$args) : wc_get_price_excluding_tax($p,$args);
    }
    static function plain_money($v) { return html_entity_decode(wp_strip_all_tags(wc_price($v)), ENT_QUOTES, 'UTF-8'); }
    static function comparison($p) {
        if (!self::strict_display()) {
            $base=self::base($p);
            return is_numeric($base)?(float)$base:null;
        }
        return SPCM_Log::prior($p);
    }
    // The Store API shares its cart item metadata hook with classic templates.
    // Read context only; no REST writes or checkout JS are needed for these informational rows.
    static function store_api_cart() {
        return WC()->cart instanceof WC_Cart && isset(WC()->cart->cart_context) && WC()->cart->cart_context==='store-api';
    }
    static function savings_labels() {
        return [
            self::strict_display()?__('Savings vs reviewed prior price (before coupons)','suyogtech-smart-pricing-compliance-manager'):__('Offer-item savings (before coupons)','suyogtech-smart-pricing-compliance-manager'),
            self::strict_display()?__('Item savings vs prior price (including coupons)','suyogtech-smart-pricing-compliance-manager'):__('Total offer-item savings (including coupons)','suyogtech-smart-pricing-compliance-manager')
        ];
    }
    // Use WooCommerce's calculated subtotal/total; never subtract these again.
    // Values include item tax only when the cart uses tax-inclusive display.
    static function line_savings($item) {
        $p=$item['data']??null;
        if (self::offer($p)===null || self::meta($p,'show_savings')==='no' || !WC()->cart instanceof WC_Cart) return null;
        $ref=self::comparison($p);
        if ($ref===null || $ref<=self::offer($p) || !isset($item['quantity'],$item['line_subtotal'],$item['line_total']) || !is_numeric($item['line_subtotal']) || !is_numeric($item['line_total']) || !is_numeric($item['quantity']) || $item['quantity']<=0) return null;
        $before=(float)$item['line_subtotal'];
        $after=(float)$item['line_total'];
        if (WC()->cart->display_prices_including_tax()) {
            if (!isset($item['line_subtotal_tax'],$item['line_tax']) || !is_numeric($item['line_subtotal_tax']) || !is_numeric($item['line_tax'])) return null;
            $before+=(float)$item['line_subtotal_tax'];
            $after+=(float)$item['line_tax'];
        }
        $reference=self::cart_amount($p,$ref,(float)$item['quantity']);
        return [max(0,$reference-$before),max(0,$reference-$after)];
    }
    static function item_data($data,$item) {
        $p=$item['data']??null;
        if (!$p instanceof WC_Product || !$p->is_type(['simple','variation'])) return $data;
        $settings=SPCM_Global_Settings::get();
        $prior=SPCM_Log::prior($p);
        if ($prior!==null) $data[]=['key'=>__('Prior price (30 days before announcement)','suyogtech-smart-pricing-compliance-manager'),'value'=>self::plain_money(self::cart_amount($p,$prior))];
        $offer=self::offer($p);
        if ($offer===null) return $data;
        if ($settings['checkout_name']==='yes' && (!self::strict_display() || $prior!==null)) $data[]=['key'=>__('Offer','suyogtech-smart-pricing-compliance-manager'),'value'=>wp_strip_all_tags(self::meta($p,'name')?:__('Special Offer','suyogtech-smart-pricing-compliance-manager'))];
        if (!self::store_api_cart()) return $data;
        // Blocks may not use the classic subtotal/row hooks, so expose plain-text information.
        // The shared Store API cart is used by both screens; apply their savings flags together.
        $ref=self::comparison($p);
        if (!self::strict_display() && $settings['checkout_compare']==='yes' && $ref!==null && $ref>$offer && ($prior===null || $ref!==(float)$prior)) {
            $data[]=['key'=>__('Standard unit price','suyogtech-smart-pricing-compliance-manager'),'value'=>self::plain_money(self::cart_amount($p,$ref))];
        }
        if ($settings['show_savings']==='yes' && $settings['checkout_savings']==='yes') {
            $saving=self::line_savings($item);
            $labels=self::savings_labels();
            if ($saving!==null) {
                if (round($saving[0],wc_get_price_decimals())>0) $data[]=['key'=>$labels[0],'value'=>self::plain_money($saving[0])];
                if (round($saving[1],wc_get_price_decimals())>round($saving[0],wc_get_price_decimals())) $data[]=['key'=>$labels[1],'value'=>self::plain_money($saving[1])];
            }
        }
        return $data;
    }
    static function cart_comparison_html($html,$item,$qty) {
        $p=$item['data']??null;
        if (self::offer($p)===null || SPCM_Global_Settings::get()['checkout_compare']!=='yes' || strpos($html,'alm123-cart-old')!==false) return $html;
        $ref=self::comparison($p);
        $current=$p->get_price();
        if ($ref===null || !is_numeric($current) || $ref<=$current || !is_numeric($qty) || $qty<=0) return $html;
        // Preserve native tax labels, suffix and any other WooCommerce line formatting.
        return '<del class="alm123-cart-old">'.wc_price(self::cart_amount($p,$ref,$qty)).'</del> '.$html;
    }
    static function cart_display($html,$item,$key) {
        return self::cart_comparison_html($html,$item,1);
    }
    static function cart_subtotal($html,$item,$key) {
        // WooCommerce checkout and checkout AJAX use this line subtotal. Leave
        // the cart subtotal column unchanged to avoid repeating its unit comparison.
        if (!is_checkout()) {
            // WC AJAX renders the review table after its update action has completed.
            if (!defined('WOOCOMMERCE_CHECKOUT') || !WOOCOMMERCE_CHECKOUT) return $html;
        }
        return self::cart_comparison_html($html,$item,$item['quantity']??0);
    }
    static function saving_row() {
        if (!WC()->cart instanceof WC_Cart) return;
        $settings=SPCM_Global_Settings::get();
        $checkout=is_checkout() || doing_action('woocommerce_review_order_before_order_total') || (defined('WOOCOMMERCE_CHECKOUT') && WOOCOMMERCE_CHECKOUT);
        if ($settings['show_savings']!=='yes' || ($checkout && $settings['checkout_savings']!=='yes')) return;
        $before=0; $after=0;
        foreach (WC()->cart->get_cart() as $item) {
            $saving=self::line_savings($item);
            if ($saving===null) continue;
            $before+=$saving[0]; $after+=$saving[1];
        }
        $labels=self::savings_labels();
        foreach ([$before,$after] as $i=>$sum) {
            if (round($sum,wc_get_price_decimals())<=0 || ($i===1 && round($after,wc_get_price_decimals())<=round($before,wc_get_price_decimals()))) continue;
            echo '<tr class="alm123-savings"><th>'.esc_html($labels[$i]).'</th><td data-title="'.esc_attr($labels[$i]).'" class="spcm-saving-value">'.wp_kses_post(wc_price($sum)).'</td></tr>';
        }
    }
    static function display($p,$v) { return wc_get_price_to_display($p,['price'=>$v]); }
    static function render($p,$full) {
        $o=self::offer($p); $r=self::base($p); $regular=$p->get_regular_price('edit');
        if ($r==='') return '';
        if (!$full || $o===null) return ($r<$regular ? wc_format_sale_price(self::display($p,$regular),self::display($p,$r)) : wc_price(self::display($p,$r))).$p->get_price_suffix($r);
        $name=self::meta($p,'name')?:__('Special Offer','suyogtech-smart-pricing-compliance-manager'); $color=sanitize_hex_color(self::meta($p,'color'))?:'#a83b00';
        $h='<span class="alm120-price"><span class="alm120-row"><span class="alm120-old">'.wc_price(self::display($p,$regular)).'</span>';
        if ($r<$regular) $h.='<span class="alm120-old">'.wc_price(self::display($p,$r)).'</span>';
        $style=SPCM_Global_Settings::get()['label_style'];
        $label_class=$style==='classic'?'alm120-label':'alm120-label spcm-label-'.$style;
        $h.='<strong class="alm120-final">'.wc_price(self::display($p,$o)).'</strong></span><span class="'.esc_attr($label_class).'" style="color:'.esc_attr($color).'">'.esc_html($name).'</span>';
        return $h.$p->get_price_suffix($o).'</span>';
    }
    static function strict_display() {
        return get_option('spcm_display_mode','classic')==='reviewed';
    }
    static function public_price($p,$full=true) {
        $offer=self::offer($p);
        $v=$offer??self::base($p);
        if ($v==='') return '';
        // A campaign snapshot refers to the effective price. Classic grids advertise the base.
        if (!$full && $offer!==null && !self::strict_display()) return self::render($p,false);
        $prior=SPCM_Log::prior($p);
        if (self::strict_display()) {
            $headline=wc_price(self::display($p,$v)).$p->get_price_suffix($v);
            if ($full && $offer!==null && $prior!==null) {
                $name=self::meta($p,'name');
                $style=SPCM_Global_Settings::get()['label_style'];
                $label_class=$style==='classic'?'alm120-label':'alm120-label spcm-label-'.$style;
                $color=sanitize_hex_color(self::meta($p,'color'))?:'#a83b00';
                if ($name!=='') $headline='<span class="alm120-price"><strong class="alm120-final">'.$headline.'</strong><span class="'.esc_attr($label_class).'" style="color:'.esc_attr($color).'">'.esc_html($name).'</span></span>';
            }
        } else {
            $headline=self::render($p,$full);
        }
        if ($prior===null) return $headline;
        $prior_class=SPCM_Global_Settings::get()['prior_style']==='panel'?'spcm-prior spcm-prior-panel':'spcm-prior';
        return $headline.'<span class="'.esc_attr($prior_class).'" style="display:block;font-size:0.91em;line-height:1.5">'.esc_html__('Lowest price in the 30 days before this offer','suyogtech-smart-pricing-compliance-manager').' '.wc_price(self::display($p,$prior)).'</span>';
    }
    static function html($h,$p) {
        if (!self::customer() || !$p instanceof WC_Product) return $h;
        if ($p->is_type('variable')) {
            if ($h==='') return $h;
            // Do not calculate or cache time-sensitive offer ranges across all children.
            // Each selected variation presents its own effective price and evidence.
            $notice='<span class="spcm-variable-note">'.esc_html__('Select an option for its current price','suyogtech-smart-pricing-compliance-manager').'</span>';
            return self::strict_display()?$notice:$h.$notice;
        }
        if (!$p->is_type(['simple','variation'])) return $h;
        $offer=self::offer($p);
        if ($offer===null && self::base($p)===$p->get_regular_price('edit')) return $h;
        if ($offer===null && !self::strict_display() && SPCM_Log::prior($p)===null) return $h;
        if (is_cart() || is_checkout()) return wc_price(self::display($p,$p->get_price())).$p->get_price_suffix($p->get_price());
        return self::public_price($p,self::single($p));
    }
    static function badge($text,$p=null) {
        if (!$p instanceof WC_Product) return $text;
        if ($p->is_type('variable')) return self::strict_display() || SPCM_Global_Settings::get()['badges']==='no'?'':$text;
        if (!$p->is_type(['simple','variation'])) return $text;
        $settings=SPCM_Global_Settings::get();
        if ($settings['badges']==='no') return '';
        $precision=(int)$settings['precision'];
        $base=self::base($p);
        $offer=self::offer($p);
        if (self::strict_display()) {
            $reference=SPCM_Log::prior($p);
            $shown=$offer??$base;
        } else {
            $reference=$p->get_regular_price('edit');
            $shown=self::single($p) ? ($offer??$base) : $base;
        }
        if (!is_numeric($reference) || !is_numeric($shown) || $reference<=0 || $shown<0 || $shown>=$reference) return '';
        $percent=round(100*((float)$reference-(float)$shown)/(float)$reference,$precision);
        // Avoid advertising a paid product as 100% off due to display rounding.
        if ($shown>0 && $percent>=100) $percent=100-pow(10,-$precision);
        return $percent>0 ? '-'.number_format_i18n($percent,$precision).'%' : '';
    }
    static function flash($html,$post,$p) {
        if (!$p instanceof WC_Product) return $html;
        if ($p->is_type('variable')) return self::strict_display() || SPCM_Global_Settings::get()['badges']==='no'?'':$html;
        if (!$p->is_type(['simple','variation'])) return $html;
        $text=self::badge('', $p); return $text===''?'':'<span class="onsale">'.esc_html($text).'</span>';
    }
    static function shortcode($atts) {
        $a=shortcode_atts(['id'=>0,'mode'=>'full'], $atts,'alm_offer_price'); $p=wc_get_product(absint($a['id'])?:get_the_ID());
        if (!$p || !$p->is_type(['simple','variation']) || $p->get_status()!=='publish' || post_password_required($p->get_id())) return '';
        if ($p->is_type('variation')) {
            $parent=wc_get_product($p->get_parent_id());
            if (!$parent || !$parent->is_type('variable') || $parent->get_status()!=='publish' || post_password_required($parent->get_id())) return '';
        }
        if ($a['mode']==='amount') { $o=self::offer($p); $v=$o===null?self::base($p):$o; return $v===''?'':wc_price(self::display($p,$v)).$p->get_price_suffix($v); }
        return self::public_price($p,$a['mode']!=='standard');
    }
    static function css() {
        wp_enqueue_style('spcm-storefront',plugins_url('storefront.css',__FILE__),[],'1.0.0');
    }
    static function conflicts($cart) {
        if (!$cart instanceof WC_Cart) return false;
        $protected=false;
        foreach ($cart->get_cart() as $item) {
            $p=$item['data']; $o=self::offer($p); if ($o===null) continue;
            $q=(float)$item['quantity']; $expected=wc_get_price_excluding_tax($p,['price'=>$o,'qty'=>$q]);
            $tol=pow(10,-wc_get_price_decimals())+0.000001;
            if (!self::fly_locked($p) && !self::locked($p)) continue;
            if (!isset($item['line_subtotal'], $item['line_total']) || !is_numeric($item['line_subtotal']) || !is_numeric($item['line_total'])) return true;
            if (self::fly_locked($p) && abs((float)$item['line_subtotal']-$expected)>$tol) return true;
            if (self::fly_locked($p) || self::locked($p)) $protected=true;
            if (self::locked($p) && abs((float)$item['line_total']-(float)$item['line_subtotal'])>$tol) return true;
        }
        if ($protected) foreach ($cart->get_fees() as $fee) if ($fee->amount<0 || $fee->total<0) return true;
        return false;
    }
    static function classic_check($data,$errors) { if (self::conflicts(WC()->cart)) $errors->add('alm_offer_conflict',__('A pricing promotion conflict was detected. Please contact support before placing your order.','suyogtech-smart-pricing-compliance-manager')); }
    static function block_check($errors,$cart=null) { if ($errors instanceof WP_Error && self::conflicts($cart instanceof WC_Cart ? $cart : WC()->cart)) $errors->add('alm_offer_conflict',__('A pricing promotion conflict was detected. Please contact support before placing your order.','suyogtech-smart-pricing-compliance-manager')); }
}
