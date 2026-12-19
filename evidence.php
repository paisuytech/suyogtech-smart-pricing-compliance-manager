<?php
defined('ABSPATH') || exit;
final class SPCM_Evidence {
    const LIMIT=20;
    static function parse($fp,$now,$currency){
        $header=fgetcsv($fp,4096,',','"','');
        if(is_array($header) && isset($header[0])) $header[0]=preg_replace('/^\xEF\xBB\xBF/','',$header[0]);
        if($header!==['start_local','end_local','currency','lowest_price','source']) throw new InvalidArgumentException('Incorrect CSV header.');
        $out=[];
        while(($r=fgetcsv($fp,4096,',','"',''))!==false){
            if(count($out)>=self::LIMIT || count($r)!==5) throw new InvalidArgumentException('Maximum 20 rows; each must contain five fields.');
            [$start,$end,$cur,$price,$source]=$r;
            $a=SPCM_Offers::date($start);$b=SPCM_Offers::date($end);
            $note=sanitize_text_field($source);
            if(!$a || !$b || $a >= $b || $b>$now || $cur!==$currency || !preg_match('/^\d{1,12}(?:\.\d{1,8})?$/D',$price) || !$note || strlen($note)>250) throw new InvalidArgumentException('Invalid evidence row '.(count($out)+2).'. Check dates, currency, price and source.');
            $out[]=[$a,$b,$price,$note];
        }
        if(!$out) throw new InvalidArgumentException('No evidence rows.');
        return $out;
    }
    static function screen($id){
        echo '<section><h2>'.esc_html__('Historical evidence and reports','suyogtech-smart-pricing-compliance-manager').'</h2><p>Add documented past prices or download a report. A price observation alone does not establish continuous coverage. Times use '.esc_html(wp_timezone_string()).'.</p><form method="get"><input type="hidden" name="page" value="'.esc_attr(SPCM_Dashboard::PAGE).'"><input type="hidden" name="tab" value="evidence"><label>Product ID <input type="number" min="1" name="pid" required value="'.esc_attr($id?:'').'"></label><button class="button">Open</button></form>';
        SPCM_Intelligence::picker('evidence',$id);
        $p=$id?wc_get_product($id):false;
        if(!$p || !$p->is_type(['simple','variation']) || !current_user_can('edit_post',$id)){echo '</section>';return;}
        $w=SPCM_Log::window($id,time(),true); $coverage=max(0,min(100,100*(1-$w['gap']/(30*DAY_IN_SECONDS))));
        echo '<p><strong>Documented coverage: '.esc_html(number_format_i18n($coverage,1)).'%</strong></p><progress max="100" value="'.esc_attr($coverage).'"></progress><p><a class="button" href="'.esc_url(SPCM_Dashboard::link('history',$id)).'">Add evidence manually / view history</a></p>';
        SPCM_Intelligence::timeline($w);
        echo '<h3>'.esc_html($p->get_name()).'</h3><p>'.esc_html__('CSV header:','suyogtech-smart-pricing-compliance-manager').' <code>'.esc_html__('start_local,end_local,currency,lowest_price,source','suyogtech-smart-pricing-compliance-manager').'</code>'.esc_html__('. Use YYYY-MM-DDTHH:MM dates, store currency and tax basis. Maximum 20 rows / 32 KiB. Evidence is append-only and can invalidate existing disclosures.','suyogtech-smart-pricing-compliance-manager').'</p>';
        SPCM_Dashboard::form('template',$id);SPCM_Dashboard::button('Download CSV template');
        echo '<form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="spcm_manage"><input type="hidden" name="op" value="import_evidence"><input type="hidden" name="pid" value="'.absint($id).'">';wp_nonce_field('spcm_import_evidence_'.$id);
        echo '<p>'.esc_html__('Preview validates the file without writing any records. Upload the same file again to import after reviewing.','suyogtech-smart-pricing-compliance-manager').'</p><p><input type="file" name="evidence_csv" accept=".csv,text/csv" required></p><p><label><input type="checkbox" name="confirm" value="1" required> '.esc_html__('I verified all intervals, public discounts and tax basis. I understand evidence is append-only.','suyogtech-smart-pricing-compliance-manager').'</label></p>';echo '<button class="button" name="preview" value="1" formnovalidate>'.esc_html__('Preview CSV','suyogtech-smart-pricing-compliance-manager').'</button> ';SPCM_Dashboard::button('Validate and import evidence');
        SPCM_Dashboard::form('report_print',$id);SPCM_Dashboard::button('Download printable HTML report');
        SPCM_Dashboard::form('report',$id);SPCM_Dashboard::button('Download compliance report JSON');
        echo '<p>'.esc_html__('Reports describe configured prices and documented coverage, not legal certification.','suyogtech-smart-pricing-compliance-manager').'</p></section>';
    }
    static function printable($r){
        $w=$r['rolling_window'];$s=$r['state'];$cur=$r['currency'];
        $money=static function($v)use($cur){return $v===null || $v===''?'Not available':$cur.' '.$v;};
        $fields=['Product'=>$r['product_name'],'Product ID'=>$r['product_id'],'Generated (UTC)'=>$r['generated_utc'],'Review from (UTC)'=>gmdate('c',$w['from']),'Review until (UTC)'=>gmdate('c',$w['at']),'Regular price'=>$money($s['regular']),'Base price'=>$money($s['base']),'Offer price'=>$money($s['offer']),'Configured public price'=>$money($s['effective']),'Observed lowest price'=>$money($w['lowest']),'Published reference'=>$money($r['published_reference']),'Documented coverage'=>number_format(max(0,min(100,100*(1-$w['gap']/(30*DAY_IN_SECONDS)))),1).'%','Uncovered minutes'=>ceil($w['gap']/60),'Review status'=>$r['status']];
        $html='<!doctype html><html lang="en"><meta charset="utf-8"><title>'.esc_html__('Historical pricing report','suyogtech-smart-pricing-compliance-manager').'</title><style>'.esc_html__('body{font:16px system-ui,sans-serif;color:#302747;max-width:850px;margin:40px auto;padding:20px}table{border-collapse:collapse;width:100%}th,td{text-align:left;padding:10px;border-bottom:1px solid #ddd}th{width:40%;background:#f4effa}p{line-height:1.5}@media print{body{margin:0;padding:0}}','suyogtech-smart-pricing-compliance-manager').'</style><h1>'.esc_html__('Historical pricing report','suyogtech-smart-pricing-compliance-manager').'</h1><p>SuyogTech Smart Pricing &amp; Compliance Manager '.esc_html($r['version']).'</p><table>';
        foreach($fields as $k=>$v)$html.='<tr><th>'.esc_html($k).'</th><td>'.esc_html((string)$v).'</td></tr>';
        return $html.'</table><h2>'.esc_html__('Limitations','suyogtech-smart-pricing-compliance-manager').'</h2><p>'.esc_html($r['limitations']).'</p><p>'.esc_html__('Open in a browser and use Print to print or save as PDF.','suyogtech-smart-pricing-compliance-manager').'</p></html>';
    }
    static function run($op,$p){
        $id=$p->get_id();
        if (!current_user_can('manage_woocommerce') || !current_user_can('edit_post',$id)) wp_die(esc_html__('Permission denied.','suyogtech-smart-pricing-compliance-manager'));
        check_admin_referer('spcm_'.$op.'_'.$id);
        $currency=get_option('woocommerce_currency');
        if($op==='template'){
            nocache_headers();header('Content-Type: text/csv');header('Content-Disposition: attachment; filename="evidence-template.csv"');echo "start_local,end_local,currency,lowest_price,source\r\n";exit;
        }
        if(in_array($op,['report','report_print'],true)){
            $now=time();$state=SPCM_Log::state($p);$window=SPCM_Log::window($id,$now);$prior=SPCM_Log::prior($p);
            $report=['version'=>'1.0.0','generated_utc'=>gmdate('c',$now),'product_id'=>$id,'product_name'=>$p->get_name(),'currency'=>$currency,'state'=>$state,'rolling_window'=>$window,'published_reference'=>$prior,'status'=>SPCM_Compliance::assess($state,$window,$prior,defined('SPCM_ACTIVE')),'limitations'=>'Configured prices and merchant evidence only. External promotions, tax basis, public coupons and cached pages require independent review. Not legal certification.'];
            if($op==='report_print'){
                nocache_headers();header('Content-Type: text/html; charset=UTF-8');header('X-Content-Type-Options: nosniff');header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'");header('Content-Disposition: attachment; filename="compliance-report-'.$id.'.html"');
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Complete HTML document; printable() escapes every dynamic field.
                echo self::printable($report);exit;
            }
            nocache_headers();header('Content-Type: application/json');header('Content-Disposition: attachment; filename="compliance-report-'.$id.'.json"');echo wp_json_encode($report,JSON_PRETTY_PRINT);exit;
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Upload metadata is validated by type, upload provenance and actual file size below; do not mutate the temporary path.
        $f=$_FILES['evidence_csv']??null;
        if((SPCM_Dashboard::field('preview')!=='1' && SPCM_Dashboard::field('confirm')!=='1') || !is_array($f) || ($f['error']??-1)!==UPLOAD_ERR_OK || !is_string($f['tmp_name']??null) || !is_uploaded_file($f['tmp_name']) || !is_int($size=filesize($f['tmp_name'])) || $size<1 || $size>32768) wp_die(esc_html__('Choose a verified CSV no larger than 32 KiB.','suyogtech-smart-pricing-compliance-manager'));
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Verified PHP upload temporary file; CSV stream parser requires a local handle.
        $fp=fopen($f['tmp_name'],'rb');if(!$fp)wp_die(esc_html__('Unable to read CSV.','suyogtech-smart-pricing-compliance-manager'));
        try {
            $rows=self::parse($fp,time(),$currency);
        } catch(InvalidArgumentException $e) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close verified temporary upload stream.
            fclose($fp);
            wp_die(esc_html($e->getMessage()));
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close verified temporary upload stream.
        fclose($fp);
        if(SPCM_Dashboard::field('preview')==='1'){
            $html='<p>'.esc_html__('No records written. Review the intervals and upload the same CSV again to import.','suyogtech-smart-pricing-compliance-manager').'</p><table><thead><tr><th>'.esc_html__('Start','suyogtech-smart-pricing-compliance-manager').'</th><th>'.esc_html__('End','suyogtech-smart-pricing-compliance-manager').'</th><th>'.esc_html__('Price','suyogtech-smart-pricing-compliance-manager').'</th><th>'.esc_html__('Source','suyogtech-smart-pricing-compliance-manager').'</th></tr></thead><tbody>';
            foreach($rows as [$a,$b,$price,$note]) $html.='<tr><td>'.esc_html(wp_date('Y-m-d H:i',$a)).'</td><td>'.esc_html(wp_date('Y-m-d H:i',$b)).'</td><td>'.esc_html($currency.' '.$price).'</td><td>'.esc_html($note).'</td></tr>';
            wp_die(wp_kses_post($html.'</tbody></table><p><a href="'.esc_url(SPCM_Dashboard::link('evidence',$id)).'">Return to evidence</a></p>'),'Evidence preview',['response'=>200]);
        }
        if(!add_option('spcm_import_lock_'.$id,time(),'',false))wp_die(esc_html__('Import locked. Contact an administrator if a previous import was interrupted.','suyogtech-smart-pricing-compliance-manager'));
        $saved=0;$skipped=0;$failed=false;
        try{
            global $wpdb;$t=SPCM_Log::table();
            foreach($rows as [$a,$b,$price,$note]){
                $sig=hash('sha256',wp_json_encode([$id,$currency,$a,$b,$price,$note]));
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Duplicate check inside the import lock must see earlier inserts.
                $exists=$wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE product_id=%d AND stamp=%d AND kind='evidence' AND signature=%s LIMIT 1",$t,$id,$a,$sig));
                if($wpdb->last_error){$failed=true;break;}
                if($exists){$skipped++;continue;}
                if(!SPCM_Log::write($id,'evidence',$price,$sig,['source'=>$note,'user'=>get_current_user_id(),'entered'=>time(),'import'=>'csv'],$a,$b)){$failed=true;break;}$saved++;
            }
        }finally{delete_option('spcm_import_lock_'.$id);}
        if($saved){wc_delete_product_transients($id);clean_post_cache($id);}
        wp_die(esc_html(sprintf('Imported: %d. Duplicate rows skipped: %d. %s',$saved,$skipped,$failed?'Stopped on database error; earlier rows remain saved. Retry the same file to skip identical rows.':'Import completed. Review history and clear page caches.')).' <a href="'.esc_url(SPCM_Dashboard::link('history',$id)).'">Review history</a>','Evidence import',['response'=>$failed?500:200]);
    }
}
