<?php
defined('ABSPATH') || exit;
class Tosee_Loyalty {
    private static $event_handlers=[];
    static function register_event($key,$label,$handler){if(!preg_match('/^[a-z][a-z0-9_]{1,30}$/D',$key)||!is_callable($handler))throw new InvalidArgumentException('نوع رویداد معتبر نیست.');self::$event_handlers[$key]=['label'=>$label,'match'=>$handler];}

    static function settings(){return array_replace(['enabled'=>0,'missions'=>1,'shop'=>1,'club_name'=>'سکه‌چین','singular'=>'سکه','plural'=>'سکه','icon'=>'','expiry_days'=>0,'refund'=>'proportional','status'=>'completed','product_hint'=>1,'basis'=>'after','tax'=>0,'shipping'=>0,'started_at'=>0,'earned_message'=>'امتیاز خرید شما ثبت شد.','redeemed_message'=>'جایزهٔ شما آماده است.'],(array)get_option('tosee_loyalty',[]));}
    static function club_name(){return self::clean_club_name(self::settings()['club_name']);}
    static function clean_club_name($value){$name=is_string($value)?mb_substr(sanitize_text_field($value),0,60):'';return trim($name)!==''?$name:'سکه‌چین';}
    static function enabled(){return !empty(self::settings()['enabled']);}
    static function types(){$types=['order'=>'هر خرید موفق','first_order'=>'اولین خرید موفق','products'=>'محصولات منتخب','category'=>'دستهٔ منتخب','spend'=>'مجموع خرید در بازه','count'=>'تعداد خرید در بازه','review'=>'دیدگاه محصول تأییدشده','profile'=>'تکمیل اطلاعات حساب'];foreach(self::$event_handlers as $key=>$h)$types[$key]=$h['label'];return $types;}
    static function boot(){
        Tosee_Loyalty_Store::install();
        add_action('admin_post_tosee_loyalty_admin',['Tosee_Loyalty_Admin','save']);
        add_action('admin_post_tosee_loyalty_redeem',['Tosee_Loyalty_UI','redeem']);
        add_action('woocommerce_order_status_changed',[__CLASS__,'order_status'],40,4);
        add_action('tosee_loyalty_order_retry',function($id){if(!function_exists('wc_get_order'))return;$o=wc_get_order($id);if($o)self::order_status($id,'',$o->get_status(),$o);});
        add_action('woocommerce_order_refunded',fn($id)=>self::reconcile_order($id));
        add_action('transition_comment_status',function($new,$old,$comment){if($new==='approved')self::review($comment->comment_ID);elseif($old==='approved')self::revoke_review($comment->comment_ID);},40,3);
        add_action('delete_comment',[__CLASS__,'revoke_review']);
        add_action('comment_post',function($id,$approved){if((string)$approved==='1')self::review($id);},40,2);
        add_action('woocommerce_save_account_details',[__CLASS__,'profile'],40);
        add_action('profile_update',[__CLASS__,'profile'],40);
        add_action('init',function(){if(!wp_next_scheduled('tosee_loyalty_maintenance'))wp_schedule_event(time()+300,'hourly','tosee_loyalty_maintenance');});
        add_action('tosee_loyalty_maintenance',[__CLASS__,'maintenance']);
        Tosee_Loyalty_UI::boot();
        add_filter('woocommerce_coupon_is_valid',[__CLASS__,'coupon_valid'],50,3);
        add_action('woocommerce_checkout_create_order_coupon_item',function($item,$code,$coupon,$order){$uid=(int)$coupon->get_meta('_tosee_loyalty_owner');if($uid&&$uid!==(int)$order->get_customer_id())throw new Exception('این جایزه متعلق به حساب شما نیست.');},50,4);
        do_action('tosee_loyalty_register');
    }
    static function safe($fn){try{return $fn();}catch(Throwable $e){return new WP_Error('loyalty_error','عملیات باشگاه انجام نشد؛ لطفاً دوباره تلاش کنید.');}}
    static function eligible($cfg,$at){return !empty($cfg['active'])&&$at>=(int)$cfg['created_at']&&(!$cfg['start']||$at>=$cfg['start'])&&(!$cfg['end']||$at<=$cfg['end']);}
    static function order_context($o){
        $items=[];$s=self::settings();foreach($o->get_items() as $id=>$i){$p=$i->get_product();if(!$p)continue;$total=(float)$i->get_total();$subtotal=(float)$i->get_subtotal();$ref=max(0,(float)$o->get_total_refunded_for_item($id));$tax=(float)$i->get_total_tax();$refTax=0;foreach(array_keys(($i->get_taxes()['total']??[])) as $tax_id)$refTax+=max(0,(float)$o->get_tax_refunded_for_item($id,$tax_id));
            $items[]=['id'=>$p->get_id(),'parent'=>$p->get_parent_id(),'categories'=>wc_get_product_term_ids($p->get_parent_id()?:$p->get_id(),'product_cat'),'before'=>$subtotal,'after'=>$total,'tax'=>$tax,'refund'=>$ref,'refund_tax'=>$refTax,'quantity'=>$i->get_quantity()];}
        $shippingTaxFromItems=0.0;foreach($o->get_items('shipping') as $sid=>$sitem)foreach(array_keys((array)($sitem->get_taxes()['total']??[])) as $tax_id)$shippingTaxFromItems+=max(0.0,(float)$o->get_tax_refunded_for_item($sid,$tax_id,'shipping'));
        $shippingTaxFromRefunds=0.0;$feeRefund=0.0;$feeTaxRefund=0.0;
        foreach($o->get_refunds() as $refund){
            $rShipTax=abs((float)$refund->get_shipping_tax());$rShipItemTax=0.0;
            foreach($refund->get_items('shipping') as $shippingItem){$itemTaxes=array_sum(array_map(fn($v)=>abs((float)$v),(array)($shippingItem->get_taxes()['total']??[])));$rShipItemTax+=max(abs((float)$shippingItem->get_total_tax()),$itemTaxes);}
            $shippingTaxFromRefunds+=max($rShipTax,$rShipItemTax);
            foreach($refund->get_items('fee') as $feeItem){$feeRefund+=abs((float)$feeItem->get_total());$feeTaxes=array_sum(array_map(fn($v)=>abs((float)$v),(array)($feeItem->get_taxes()['total']??[])));$feeTaxRefund+=max(abs((float)$feeItem->get_total_tax()),$feeTaxes);}
        }
        $shippingTaxFromTotal=max(0.0,(float)$o->get_total_tax_refunded()-array_sum(array_column($items,'refund_tax'))-$feeTaxRefund);
        $shippingTaxRefund=max($shippingTaxFromItems,$shippingTaxFromRefunds,$shippingTaxFromTotal);
        $paid=$o->get_date_paid();return ['items'=>$items,'shipping'=>(float)$o->get_shipping_total(),'shipping_tax'=>(float)$o->get_shipping_tax(),'shipping_refund'=>(float)$o->get_total_shipping_refunded(),'shipping_tax_refund'=>$shippingTaxRefund,'at'=>$paid?$paid->getTimestamp():time(),'unallocated_refund'=>max(0,(float)$o->get_total_refunded()-array_sum(array_column($items,'refund'))-array_sum(array_column($items,'refund_tax'))-(float)$o->get_total_shipping_refunded()-$shippingTaxRefund-$feeRefund-$feeTaxRefund),'order_total'=>(float)$o->get_total(),'currency'=>$o->get_currency(),'valid'=>$o->has_status(['processing','completed']),'first'=>false];
    }
    static function amount($ctx,$cfg,$net=false){
        $sum=0;foreach($ctx['items']??[] as $i){if(!empty($cfg['products'])&&!array_intersect($cfg['products'],[$i['id'],$i['parent']]))continue;if(!empty($cfg['categories'])&&!array_intersect($cfg['categories'],$i['categories']))continue;
            $n=(float)$i[$cfg['basis']??'after'];if($net){$ratio=$i['after']>0?max(0,1-$i['refund']/$i['after']):1;$n*=$ratio;}if(!empty($cfg['tax']))$n+=max(0,$i['tax']-($net?$i['refund_tax']:0));$sum+=$n;
        }if(!empty($cfg['shipping'])&&empty($cfg['products'])&&empty($cfg['categories']))$sum+=max(0,($ctx['shipping']??0)-($net?($ctx['shipping_refund']??0):0))+(!empty($cfg['tax'])?max(0,($ctx['shipping_tax']??0)-($net?($ctx['shipping_tax_refund']??0):0)):0);if($net&&!empty($ctx['unallocated_refund'])&&!empty($ctx['order_total']))$sum*=max(0,1-$ctx['unallocated_refund']/$ctx['order_total']);return max(0,$sum);
    }
    static function order_status($id,$from,$to,$order){
        if(in_array($to,['cancelled','refunded','failed'],true)){self::reconcile_order($id);return;}
        if(!self::enabled()||$to!==self::settings()['status']||!$order->get_customer_id()||!$order->is_paid())return;
        $result=self::safe(function()use($order,$id){$ctx=self::order_context($order);if($ctx['currency']!==get_woocommerce_currency())return; // Never mix currencies.
            $uid=$order->get_customer_id();$ctx['first']=self::is_first_order($uid,$id);
            self::event($uid,'order',$id,$ctx,$ctx['at']);});if(is_wp_error($result)&&!wp_next_scheduled('tosee_loyalty_order_retry',[$id]))wp_schedule_single_event(time()+300,'tosee_loyalty_order_retry',[$id]);
    }
    /** Two IDs suffice: at most one can be the current order. Keep WooCommerce's data store for HPOS compatibility. */
    static function is_first_order($uid,$current_id){
        if((int)$uid<=0)return false;
        $ids=wc_get_orders(['customer_id'=>(int)$uid,'status'=>['processing','completed'],'limit'=>2,'return'=>'ids']);
        foreach($ids as $other_id)if((int)$other_id!==(int)$current_id)return false;
        return true;
    }
    static function event($uid,$kind,$source,$ctx,$at=null){
        if(!self::enabled()||!get_userdata($uid))return;$at=$at??time();if($at<(int)self::settings()['started_at'])return;
        return Tosee_Loyalty_Store::transaction($uid,function()use($uid,$kind,$source,$ctx,$at){global $wpdb;$t=Tosee_Loyalty_Store::table('events');$key=hash('sha256',$kind.':'.$source.':'.$uid);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles transactional loyalty balances, grants and redemptions; use the database directly to preserve current state and SQL semantics.
            $existing=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE event_key=%s",$t,$key));
            if($existing){
                $previous=json_decode($existing->data,true);
                if($kind==='review'&&empty($previous['valid'])&&(int)($previous['comment_id']??0)===(int)($ctx['comment_id']??0)){
                    $previous['valid']=true;
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live transactional query on custom loyalty tables.
                    Tosee_Loyalty_Store::check_query_result($wpdb->update($t,['data'=>wp_json_encode($previous)],['id'=>$existing->id]));
                    $ledger=Tosee_Loyalty_Store::table('ledger');
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live transactional query on custom loyalty tables.
                    foreach($wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE user_id=%d AND kind='earn' AND reversed>0",$ledger,$uid)) as $g){
                        $d=json_decode($g->data,true);
                        if(($d['event_kind']??'')==='review'&&(int)($d['event_source']??0)===$source)Tosee_Loyalty_Store::restore_grant($g);
                    }
                    self::missions($uid);
                }
                return;
            }
            Tosee_Loyalty_Store::expire_locked($uid);$ctx['valid']=true;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- This query handles transactional loyalty balances, grants and redemptions; use the database directly to preserve current state and SQL semantics.
            if(!$wpdb->insert($t,['event_key'=>$key,'user_id'=>$uid,'kind'=>$kind,'source_id'=>$source,'amount'=>self::amount($ctx,self::settings()),'created_at'=>$at,'data'=>wp_json_encode($ctx)]))throw new RuntimeException('ثبت رویداد باشگاه انجام نشد.');
            $rules=Tosee_Loyalty_Store::entities('rule');usort($rules,fn($a,$b)=>($b['priority']<=>$a['priority'])?:($a['id']<=>$b['id']));
            foreach($rules as $r){if(!self::eligible($r,$at)||!self::matches($r,$kind,$ctx))continue;$points=self::rule_points($r,$uid,$kind,$ctx,$at);if(!$points)continue;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles transactional loyalty balances, grants and redemptions; use the database directly to preserve current state and SQL semantics.
                $l=Tosee_Loyalty_Store::table('ledger');$count=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE user_id=%d AND entity_id=%d AND kind='earn'",$l,$uid,$r['id']));$issued=(int)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM %i WHERE user_id=%d AND entity_id=%d AND kind='earn'",$l,$uid,$r['id']));
                if($count>=$r['limit'])continue;if($r['cap'])$points=min($points,max(0,$r['cap']-$issued));
                if($points)self::grant($uid,$points,'rule:'.$r['id'].':'.$uid.':'.$kind.':'.$source,'earn',$r['title'],$kind==='order'?$source:0,$r['id'],['rule'=>$r,'event_kind'=>$kind,'event_source'=>$source,'basis'=>self::amount($ctx,$r)]);
                if(!$r['stack'])break;
            }
            self::missions($uid);do_action('tosee_loyalty_event_processed',$kind,$source,$uid);
        });
    }
    static function matches($r,$kind,$ctx){$type=$r['event'];if(isset(self::$event_handlers[$type]))return (bool)call_user_func(self::$event_handlers[$type]['match'],$kind,$ctx,$r);if($kind==='profile')return $type==='profile';if($kind==='review')return $type==='review';if($kind!=='order'||!in_array($type,['order','first_order','products','category','spend','count'],true))return false;if($type==='first_order'&&empty($ctx['first']))return false;return self::amount($ctx,$r)>=(float)$r['minimum']&&((empty($r['products'])&&empty($r['categories']))||self::amount($ctx,$r)>0);}
    static function history($uid,$cfg,$kind='order'){
        global $wpdb;$since=max((int)$cfg['created_at'],(int)$cfg['start']);if($cfg['window_days'])$since=max($since,time()-$cfg['window_days']*DAY_IN_SECONDS);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles transactional loyalty balances, grants and redemptions; use the database directly to preserve current state and SQL semantics.
        $rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE user_id=%d AND kind=%s AND created_at>=%d AND created_at<=%d ORDER BY id',Tosee_Loyalty_Store::table('events'),$uid,$kind,$since,$cfg['end']?:time()));$count=0;$sum=0;foreach($rows as $row){$c=json_decode($row->data,true);if(empty($c['valid']))continue;if($kind==='order'){if(!self::matches(array_merge($cfg,['event'=>'order']),$kind,$c))continue;$amount=self::amount($c,$cfg,true);if($amount<=0)continue;$sum+=$amount;}$count++;}return ['count'=>$count,'sum'=>$sum];
    }
    static function rule_points($r,$uid,$kind,$ctx,$at){$amount=$kind==='order'?self::amount($ctx,$r):0;
        if(in_array($r['event'],['count','spend'],true)){$h=self::history($uid,$r);if(($r['event']==='count'?$h['count']:$h['sum'])<$r['target'])return 0;}
        return $r['calculation']==='amount'?self::calculated_points($amount,$r['unit_amount'],$r['points']):$r['points'];
    }
    static function calculated_points($amount,$unit,$points){$units=(int)round($amount*1000000);$step=max(1,(int)round($unit*1000000));$count=intdiv($units,$step);if($count>intdiv(1000000000000,max(1,$points)))throw new RuntimeException('سقف ایمن امتیاز هر رویداد یک تریلیون است.');return $count*$points;}
    static function grant($uid,$points,$key,$kind,$reason,$source=0,$entity=0,$data=[]){$days=(int)self::settings()['expiry_days'];return Tosee_Loyalty_Store::ledger($uid,$points,$key,$kind,$reason,$source,$entity,$data,$days?time()+$days*DAY_IN_SECONDS:0);}
    static function missions($uid,$reconcile=false){
        if(!self::settings()['missions']&&!$reconcile)return;global $wpdb;$t=Tosee_Loyalty_Store::table('progress');
        foreach(Tosee_Loyalty_Store::entities('mission',!$reconcile) as $m){if(!$reconcile&&!self::eligible($m,time()))continue;$kind=in_array($m['event'],['review','profile'],true)?$m['event']:'order';$h=self::history($uid,$m,$kind);$value=$m['event']==='spend'?$h['sum']:$h['count'];$done=min($m['limit'],(int)floor($value/$m['target']));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles transactional loyalty balances, grants and redemptions; use the database directly to preserve current state and SQL semantics.
            $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE user_id=%d AND entity_id=%d",$t,$uid,$m['id']));$awarded=$row?(int)$row->awarded:0;
            for($n=$awarded+1;!$reconcile&&$n<=$done;$n++)self::grant($uid,$m['points'],'mission:'.$m['id'].':'.$uid.':'.$n,'mission',$m['title'],0,$m['id'],['round'=>$n]);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles transactional loyalty balances, grants and redemptions; use the database directly to preserve current state and SQL semantics.
            if($done<$awarded){$l=Tosee_Loyalty_Store::table('ledger');foreach($wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE user_id=%d AND entity_id=%d AND kind='mission'",$l,$uid,$m['id'])) as $g){$d=json_decode($g->data,true);if(($d['round']??0)>$done)Tosee_Loyalty_Store::reverse_grant($g,$g->amount,'اصلاح پاداش مأموریت پس از مرجوعی');}}
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live transactional query on custom loyalty tables.
            if(!$reconcile&&$done>0){$l=Tosee_Loyalty_Store::table('ledger');foreach($wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE user_id=%d AND entity_id=%d AND kind='mission' AND reversed>0",$l,$uid,$m['id'])) as $g){$gd=json_decode($g->data,true);if((int)($gd['round']??0)<=$done)Tosee_Loyalty_Store::restore_grant($g);}}
            $data=['progress'=>$value,'completions'=>$done,'awarded'=>$reconcile?$awarded:max($done,$awarded),'updated_at'=>time()];
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles transactional loyalty balances, grants and redemptions; use the database directly to preserve current state and SQL semantics.
            if($row){if($wpdb->update($t,$data,['id'=>$row->id])===false)throw new RuntimeException('ثبت پیشرفت انجام نشد.');}else{if(!$wpdb->insert($t,$data+['user_id'=>$uid,'entity_id'=>$m['id']]))throw new RuntimeException('ثبت پیشرفت انجام نشد.');}
        }
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles transactional loyalty balances, grants and redemptions; use the database directly to preserve current state and SQL semantics.
    static function reconcile_order($id){return self::safe(function()use($id){$o=wc_get_order($id);if(!$o||!$o->get_customer_id())return;$uid=$o->get_customer_id();return Tosee_Loyalty_Store::transaction($uid,function()use($uid,$o,$id){global $wpdb;$e=Tosee_Loyalty_Store::table('events');$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE kind='order' AND source_id=%d AND user_id=%d",$e,$id,$uid));if(!$row)return;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles transactional loyalty balances, grants and redemptions; use the database directly to preserve current state and SQL semantics.
        $old=json_decode($row->data,true);$ctx=self::order_context($o);$ctx['first']=$old['first']??false;$ctx['valid']=!$o->has_status(['cancelled','failed','refunded']);if($wpdb->update($e,['data'=>wp_json_encode($ctx),'amount'=>self::amount($ctx,self::settings(),true)],['id'=>$row->id])===false)throw new RuntimeException('اصلاح رویداد انجام نشد.');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles transactional loyalty balances, grants and redemptions; use the database directly to preserve current state and SQL semantics.
        if(self::settings()['refund']==='proportional'){$l=Tosee_Loyalty_Store::table('ledger');foreach($wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE user_id=%d AND kind='earn'",$l,$uid)) as $g){$data=json_decode($g->data,true);$cfg=$data['rule'];if(($data['event_kind']??'')!=='order')continue;if(in_array($cfg['event'],['count','spend'],true)){$h=self::history($uid,$cfg);if(($cfg['event']==='count'?$h['count']:$h['sum'])<$cfg['target'])Tosee_Loyalty_Store::reverse_grant($g,$g->amount,'اصلاح حدنصاب خرید');continue;}if((int)$g->source_id!==$id)continue;$original=(float)$data['basis'];$left=$ctx['valid']?self::amount($ctx,$cfg,true):0;$ratio=$original>0?min(1,$left/$original):($ctx['valid']?1:0);$target=(int)ceil($g->amount*(1-$ratio)-0.00000001);Tosee_Loyalty_Store::reverse_grant($g,$target,'اصلاح امتیاز سفارش '.$o->get_order_number());}self::missions($uid,true);}
    });});}
    static function review($id){$c=get_comment($id);if(!$c||!$c->user_id||$c->comment_approved!=='1'||$c->comment_type!=='review'||!function_exists('wc_customer_bought_product'))return;if(!wc_customer_bought_product('',$c->user_id,$c->comment_post_ID))return;self::safe(fn()=>self::event((int)$c->user_id,'review',(int)$c->comment_post_ID,['comment_id'=>$id,'items'=>[]],strtotime($c->comment_date_gmt.' UTC')));}
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles transactional loyalty balances, grants and redemptions; use the database directly to preserve current state and SQL semantics.
    static function revoke_review($id){global $wpdb;$c=get_comment($id);if(!$c||!$c->user_id)return;self::safe(fn()=>Tosee_Loyalty_Store::transaction($c->user_id,function()use($wpdb,$c,$id){$e=Tosee_Loyalty_Store::table('events');$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE user_id=%d AND kind='review' AND source_id=%d",$e,$c->user_id,$c->comment_post_ID));if(!$row)return;$data=json_decode($row->data,true);if(($data['comment_id']??0)!=$id)return;$data['valid']=false;$wpdb->update($e,['data'=>wp_json_encode($data)],['id'=>$row->id]);$t=Tosee_Loyalty_Store::table('ledger');foreach($wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE user_id=%d AND kind='earn'",$t,$c->user_id)) as $g){$d=json_decode($g->data,true);if(($d['event_kind']??'')==='review'&&($d['event_source']??0)==$c->comment_post_ID)Tosee_Loyalty_Store::reverse_grant($g,$g->amount,'حذف تأیید دیدگاه');}self::missions($c->user_id,true);}));}
    static function profile($uid){if(!self::enabled())return;$u=get_userdata($uid);if(!$u||!$u->first_name||!$u->last_name||!is_email($u->user_email))return;self::safe(fn()=>self::event($uid,'profile',$uid,['items'=>[]],time()));}
    static function redeem($uid,$reward_id,$request){
        if(!self::enabled()||!self::settings()['shop']||!class_exists('WC_Coupon')||!$uid||!get_userdata($uid))throw new RuntimeException('فروشگاه جوایز در دسترس نیست.');
        if(!preg_match('/^[a-zA-Z0-9-]{16,80}$/D',$request))throw new RuntimeException('شناسهٔ درخواست معتبر نیست.');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles transactional loyalty balances, grants and redemptions; use the database directly to preserve current state and SQL semantics.
        $coupon_id=0;try{return Tosee_Loyalty_Store::transaction($uid,function()use($uid,$reward_id,$request,&$coupon_id){global $wpdb;$t=Tosee_Loyalty_Store::table('redemptions');$key=hash('sha256',$uid.':'.$request);$existing=$wpdb->get_var($wpdb->prepare("SELECT coupon_id FROM %i WHERE request_key=%s",$t,$key));if($existing)return (int)$existing;
            $r=Tosee_Loyalty_Store::entity($reward_id);if(!$r||$r['kind']!=='reward'||!self::eligible($r,time()))throw new RuntimeException('این جایزه در دسترس نیست.');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles transactional loyalty balances, grants and redemptions; use the database directly to preserve current state and SQL semantics.
            $last=(int)$wpdb->get_var($wpdb->prepare("SELECT MAX(created_at) FROM %i WHERE user_id=%d",$t,$uid));if($last>time()-2)throw new RuntimeException('برای دریافت جایزهٔ بعدی کمی صبر کنید.');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles transactional loyalty balances, grants and redemptions; use the database directly to preserve current state and SQL semantics.
            $count=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE user_id=%d AND reward_id=%d",$t,$uid,$reward_id));if($count>=$r['limit']||($r['capacity']&&$r['issued']>=$r['capacity']))throw new RuntimeException('ظرفیت دریافت جایزه تمام شده است.');
            Tosee_Loyalty_Store::expire_locked($uid);if((int)Tosee_Loyalty_Store::wallet($uid)['balance']<$r['cost'])throw new RuntimeException('امتیاز کافی ندارید.');
            $coupon=new WC_Coupon();$coupon->set_code('tosee-'.strtolower(wp_generate_password(24,false,false)));$coupon->set_discount_type($r['reward_type']==='percent'?'percent':'fixed_cart');$coupon->set_amount($r['reward_type']==='free_shipping'?0:$r['value']);$coupon->set_free_shipping($r['reward_type']==='free_shipping');$coupon->set_usage_limit(1);$coupon->set_usage_limit_per_user(1);$coupon->set_individual_use(!$r['combine']);$coupon->set_minimum_amount($r['minimum']);$coupon->set_product_ids($r['products']);$coupon->set_product_categories($r['categories']);if($r['valid_days'])$coupon->set_date_expires(time()+$r['valid_days']*DAY_IN_SECONDS);$coupon->set_description($r['title']);$coupon->update_meta_data('_tosee_loyalty_owner',$uid);$coupon->update_meta_data('_tosee_loyalty_reward',$reward_id);$coupon_id=$coupon->save();if(!$coupon_id)throw new RuntimeException('صدور کوپن انجام نشد.');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- This query handles transactional loyalty balances, grants and redemptions; use the database directly to preserve current state and SQL semantics.
            if(!$wpdb->insert($t,['user_id'=>$uid,'reward_id'=>$reward_id,'request_key'=>$key,'cost'=>$r['cost'],'coupon_id'=>$coupon_id,'created_at'=>time(),'data'=>wp_json_encode($r)]))throw new RuntimeException('ثبت جایزه انجام نشد.');
            Tosee_Loyalty_Store::ledger($uid,-$r['cost'],'redeem:'.$key,'redeem','دریافت '.$r['title'],0,$reward_id,['coupon_id'=>$coupon_id]);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles transactional loyalty balances, grants and redemptions; use the database directly to preserve current state and SQL semantics.
            Tosee_Loyalty_Store::check_query_result($wpdb->query($wpdb->prepare('UPDATE %i SET issued=issued+1 WHERE id=%d',Tosee_Loyalty_Store::table('entities'),$reward_id)));return $coupon_id;
        },$reward_id);}catch(Throwable $e){if($coupon_id){clean_post_cache($coupon_id);WC_Cache_Helper::invalidate_cache_group('coupons');}throw $e;}
    }
    static function coupon_valid($valid,$coupon,$discounts){$owner=(int)$coupon->get_meta('_tosee_loyalty_owner');if($owner&&$owner!==get_current_user_id())throw new Exception('این کوپن فقط برای حساب دریافت‌کننده قابل استفاده است.');return $valid;}
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles transactional loyalty balances, grants and redemptions; use the database directly to preserve current state and SQL semantics.
    static function maintenance(){global $wpdb;$t=Tosee_Loyalty_Store::table('ledger');$uids=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT user_id FROM %i WHERE remaining>0 AND expires>0 AND expires<=%d LIMIT 100",$t,time()));foreach($uids as $uid)self::safe(fn()=>Tosee_Loyalty_Store::transaction($uid,fn()=>Tosee_Loyalty_Store::expire_locked($uid)));}
}
