<?php
defined('ABSPATH') || exit;
/** In-account alerts for saved products; never sends promotional template SMS. */
class Tosee_SMS_Account_Favorites {
    private static $before=[];
    static function boot(){
        if(!Tosee_SMS_Account::ready())return;
        add_action('woocommerce_before_product_object_save',[__CLASS__,'before']);
        add_action('woocommerce_after_product_object_save',[__CLASS__,'after']);
        add_action('tosee_sms_favorite_alert',[__CLASS__,'batch'],10,2);
    }
    static function before($product){if(!$product->get_id())return;$id=$product->get_id();self::$before[$id]=['price'=>get_post_meta($id,'_price',true),'stock'=>get_post_meta($id,'_stock_status',true)];}
    static function after($product){
        $id=$product->get_id();$before=self::$before[$id]??null;unset(self::$before[$id]);if(!$before||empty(Tosee_SMS_Account::settings()['experience']['favorites']))return;
        $parent=$product->get_parent_id()?:$id;$events=[];$price=$product->get_price();
        if($before['price']!==''&&$price!==''&&(float)$price<(float)$before['price'])$events[]=['kind'=>'discount','title'=>'محصول علاقه‌مندی شما ارزان‌تر شد','body'=>$product->get_name().' اکنون با قیمت کمتری در دسترس است.','value'=>(string)$price];
        if($before['stock']==='outofstock'&&$product->is_in_stock())$events[]=['kind'=>'activity','title'=>'محصول علاقه‌مندی شما موجود شد','body'=>$product->get_name().' دوباره موجود است.','value'=>'instock'];
        foreach($events as $event){$event['product']=$parent;$event['key']='favorite-'.substr(hash('sha256',$id.':'.$event['kind'].':'.$event['value'].':'.gmdate('Y-m-d')),0,32);Tosee_SMS_Account_Experience::schedule_once('tosee_sms_favorite_alert',[$event,0],time()+30);}
    }
    static function batch($event,$cursor=0){
        if(!is_array($event)||empty($event['product'])||empty($event['key'])||!Tosee_SMS_Account::ready()||empty(Tosee_SMS_Account::settings()['experience']['favorites'])||empty(Tosee_SMS_Account::settings()['experience']['inbox']))return;
        $product=wc_get_product(absint($event['product']));if(!$product||!$product->is_visible())return;
        global $wpdb;$like='%'.$wpdb->esc_like('i:'.$product->get_id().';').'%';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles a bounded, cursor-based lookup of serialized favorite IDs in usermeta; use the database directly to preserve current state and SQL semantics.
        $ids=$wpdb->get_col($wpdb->prepare("SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key=%s AND meta_value LIKE %s AND user_id>%d ORDER BY user_id ASC LIMIT 100",'tosee_sms_favorite_products',$like,absint($cursor)));
        foreach($ids as $uid){$uid=(int)$uid;if(!in_array($product->get_id(),Tosee_SMS_Account_Experience::favorite_ids($uid),true))continue;Tosee_SMS_Account_Experience::notice($uid,$event['kind'],$event['title'],$event['body'],get_permalink($product->get_id()),0,$product->get_id(),$event['key']);}
        if(count($ids)===100)Tosee_SMS_Account_Experience::schedule_once('tosee_sms_favorite_alert',[$event,(int)end($ids)],time()+15);
    }
}
