<?php
defined('ABSPATH') || exit;
/** Integer ledger. All balance writes take a database transaction and a wallet row lock. */
class Tosee_Loyalty_Storage_Error extends RuntimeException {
    public $diagnostics_context;
}
class Tosee_Loyalty_Store {
    static function table($name){global $wpdb;return $wpdb->prefix.'tosee_loyalty_'.$name;}
    static function check_query_result($r){if($r===false)throw new RuntimeException('خطای پایگاه دادهٔ باشگاه؛ عملیات انجام نشد.');return $r;}
    static function sqlite(){return defined('DB_ENGINE')&&DB_ENGINE==='sqlite';}
    static function install(){
        if(get_option('tosee_loyalty_db')==='1')return;
        global $wpdb;require_once ABSPATH.'wp-admin/includes/upgrade.php';$c=$wpdb->get_charset_collate();
        $defs=[
        'entities'=>"id bigint unsigned NOT NULL AUTO_INCREMENT,\nkind varchar(16) NOT NULL,\nactive tinyint NOT NULL DEFAULT 0,\nrevision bigint NOT NULL DEFAULT 1,\nissued bigint NOT NULL DEFAULT 0,\ndata longtext NOT NULL,\ncreated_at bigint NOT NULL,\nPRIMARY KEY  (id),\nKEY kind_active (kind,active)",
        'wallets'=>"user_id bigint unsigned NOT NULL,\nbalance bigint NOT NULL DEFAULT 0,\nearned bigint NOT NULL DEFAULT 0,\nspent bigint NOT NULL DEFAULT 0,\nexpired bigint NOT NULL DEFAULT 0,\nupdated_at bigint NOT NULL DEFAULT 0,\nPRIMARY KEY  (user_id)",
        'ledger'=>"id bigint unsigned NOT NULL AUTO_INCREMENT,\nuser_id bigint unsigned NOT NULL,\nevent_key varchar(64) NOT NULL,\namount bigint NOT NULL,\nremaining bigint NOT NULL DEFAULT 0,\nexpired_points bigint NOT NULL DEFAULT 0,\nreversed bigint NOT NULL DEFAULT 0,\nkind varchar(24) NOT NULL,\nsource_id bigint NOT NULL DEFAULT 0,\nentity_id bigint NOT NULL DEFAULT 0,\nexpires bigint NOT NULL DEFAULT 0,\ncreated_at bigint NOT NULL,\nreason varchar(250) NOT NULL,\ndata longtext NOT NULL,\nPRIMARY KEY  (id),\nUNIQUE KEY event_key (event_key),\nKEY owner_date (user_id,id),\nKEY source (source_id,kind),\nKEY expiry (expires,remaining)",
        'events'=>"id bigint unsigned NOT NULL AUTO_INCREMENT,\nevent_key varchar(64) NOT NULL,\nuser_id bigint unsigned NOT NULL,\nkind varchar(24) NOT NULL,\nsource_id bigint NOT NULL,\namount decimal(24,6) NOT NULL DEFAULT 0,\ncreated_at bigint NOT NULL,\ndata longtext NOT NULL,\nPRIMARY KEY  (id),\nUNIQUE KEY event_key (event_key),\nKEY owner_time (user_id,kind,created_at),\nKEY source (kind,source_id)",
        'progress'=>"id bigint unsigned NOT NULL AUTO_INCREMENT,\nuser_id bigint unsigned NOT NULL,\nentity_id bigint unsigned NOT NULL,\nprogress decimal(24,6) NOT NULL DEFAULT 0,\ncompletions bigint NOT NULL DEFAULT 0,\nawarded bigint NOT NULL DEFAULT 0,\nupdated_at bigint NOT NULL,\nPRIMARY KEY  (id),\nUNIQUE KEY owner_mission (user_id,entity_id)",
        'redemptions'=>"id bigint unsigned NOT NULL AUTO_INCREMENT,\nuser_id bigint unsigned NOT NULL,\nreward_id bigint unsigned NOT NULL,\nrequest_key varchar(64) NOT NULL,\ncost bigint NOT NULL,\ncoupon_id bigint NOT NULL DEFAULT 0,\ncreated_at bigint NOT NULL,\ndata longtext NOT NULL,\nPRIMARY KEY  (id),\nUNIQUE KEY request_key (request_key),\nKEY owner_reward (user_id,reward_id),\nKEY coupon (coupon_id)"
        ];
        foreach($defs as $name=>$sql)dbDelta('CREATE TABLE '.self::table($name)." (\n$sql\n) ENGINE=InnoDB $c;");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
        foreach(array_keys($defs) as $name){$table=self::table($name);if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))!==$table)return;}
        update_option('tosee_loyalty_db','1',false);
    }
    static function transaction($uid,$fn,$entity=0){
        global $wpdb;
        // Coupon CRUD also writes WP posts/meta. Fail closed if any participating table is nontransactional.
        if(!self::sqlite()){
            $tables=[$wpdb->posts,$wpdb->postmeta];foreach(['wallets','ledger','entities','events','progress','redemptions'] as $t)$tables[]=self::table($t);
            foreach($tables as $t){
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
                $row=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name=%s',$t));
                if(!$row||strtolower($row->Engine)!=='innodb'){
                    $error=new Tosee_Loyalty_Storage_Error('تراکنش سکه‌چین متوقف شد؛ جدول سازگار با InnoDB در دسترس نیست. سازگاری موتور InnoDB جداول پایگاه داده را بررسی کنید.');
                    $error->diagnostics_context=['table'=>$t,'engine'=>$row?($row->Engine??'unknown'):'unavailable'];
                    throw $error;
                }
            }
        }
        $outer=Tosee_SMS_DB_Transactions::outer();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
        if($outer)self::check_query_result($wpdb->query('SAVEPOINT tosee_loyalty'));else self::check_query_result($wpdb->query('START TRANSACTION'));
        try{
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
            $e=self::table('entities');if($entity){self::check_query_result($wpdb->query($wpdb->prepare("UPDATE %i SET issued=issued WHERE id=%d",$e,$entity)));}
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
            $w=self::table('wallets');self::check_query_result($wpdb->query($wpdb->prepare("INSERT IGNORE INTO %i (user_id) VALUES (%d)",$w,$uid)));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
            self::check_query_result($wpdb->query($wpdb->prepare("UPDATE %i SET updated_at=%d WHERE user_id=%d",$w,time(),$uid)));
            // UPDATE takes a write lock on SQLite and InnoDB; no unlocked read/check/write sequence.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
            $result=$fn();if($outer)self::check_query_result($wpdb->query('RELEASE SAVEPOINT tosee_loyalty'));else self::check_query_result($wpdb->query('COMMIT'));return $result;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
        }catch(Throwable $e){if($outer)$wpdb->query('ROLLBACK TO SAVEPOINT tosee_loyalty');else $wpdb->query('ROLLBACK');throw $e;}
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
    static function wallet($uid){global $wpdb;return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE user_id=%d',self::table('wallets'),$uid),ARRAY_A)?:['balance'=>0,'earned'=>0,'spent'=>0,'expired'=>0];}
    static function ledger($uid,$amount,$key,$kind,$reason,$source=0,$entity=0,$data=[],$expires=0){
        global $wpdb;$amount=(int)$amount;if(!$amount)return 0;$key=hash('sha256',$key);$t=self::table('ledger');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
        $exists=$wpdb->get_var($wpdb->prepare("SELECT id FROM %i WHERE event_key=%s",$t,$key));if($exists)return (int)$exists;
        $remaining=max(0,$amount);
        // New earnings first repay an existing debt, and only the remaining spendable part expires.
        if($amount>0)$remaining=max(0,$amount+min(0,(int)self::wallet($uid)['balance']));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
        $ok=$wpdb->insert($t,['user_id'=>$uid,'event_key'=>$key,'amount'=>$amount,'remaining'=>$remaining,'kind'=>$kind,'source_id'=>$source,'entity_id'=>$entity,'expires'=>$expires,'created_at'=>time(),'reason'=>mb_substr($reason,0,250),'data'=>wp_json_encode($data)]);
        if(!$ok)throw new RuntimeException('ثبت تراکنش امتیاز انجام نشد.');$id=(int)$wpdb->insert_id;
        if($amount<0&&in_array($kind,['redeem','adjustment'],true))self::consume($uid,-$amount);
        $w=self::table('wallets');$earned=$amount>0?$amount:0;$spent=$kind==='redeem'?-$amount:0;$expired=$kind==='expiry'?-$amount:0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
        self::check_query_result($wpdb->query($wpdb->prepare("UPDATE %i SET balance=balance+%d,earned=earned+%d,spent=spent+%d,expired=expired+%d WHERE user_id=%d",$w,$amount,$earned,$spent,$expired,$uid)));return $id;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
    static function consume($uid,$amount){global $wpdb;$t=self::table('ledger');$rows=$wpdb->get_results($wpdb->prepare("SELECT id,remaining FROM %i WHERE user_id=%d AND remaining>0 ORDER BY CASE WHEN expires=0 THEN 1 ELSE 0 END,expires,id",$t,$uid));foreach($rows as $r){$n=min($amount,(int)$r->remaining);self::check_query_result($wpdb->query($wpdb->prepare("UPDATE %i SET remaining=remaining-%d WHERE id=%d",$t,$n,$r->id)));$amount-=$n;if(!$amount)break;}}
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
    static function expire_locked($uid){global $wpdb;$t=self::table('ledger');$rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE user_id=%d AND remaining>0 AND expires>0 AND expires<=%d",$t,$uid,time()));foreach($rows as $r){$n=(int)$r->remaining;self::ledger($uid,-$n,'expire:'.$r->id,'expiry','انقضای امتیاز',0,0,['grant'=>$r->id]);self::check_query_result($wpdb->query($wpdb->prepare("UPDATE %i SET remaining=0,expired_points=expired_points+%d WHERE id=%d",$t,$n,$r->id)));}}
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
    static function reverse_grant($grant,$target,$reason){global $wpdb;$t=self::table('ledger');$grant=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d",$t,$grant->id));if(!$grant)return;$target=min((int)$grant->amount,max(0,(int)$target));$delta=$target-(int)$grant->reversed;if($delta<=0)return;
        // Expired credits have already been removed. Never debit the same points twice.
        $skip=min($delta,max(0,(int)$grant->expired_points-(int)$grant->reversed));$debit=$delta-$skip;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live transactional query on custom loyalty tables.
        if($debit)self::ledger($grant->user_id,-$debit,'reverse:'.$grant->id.':'.$target.':'.(int)($wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE user_id=%d AND kind='restoration'",$t,$grant->user_id))),'reversal',$reason,$grant->source_id,$grant->entity_id,['grant'=>$grant->id]);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
        $own=min($debit,(int)$grant->remaining);$remaining=max(0,(int)$grant->remaining-$debit);self::check_query_result($wpdb->query($wpdb->prepare("UPDATE %i SET reversed=%d,remaining=%d WHERE id=%d",$t,$target,$remaining,$grant->id)));if($debit>$own)self::consume($grant->user_id,$debit-$own);
    }
    static function restore_grant($g){
        global $wpdb;$t=self::table('ledger');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live transactional query on custom loyalty tables.
        $g=$wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%d',$t,$g->id));
        if(!$g||!$g->reversed||($g->expires&&$g->expires<=time()))return;
        $amount=max(0,(int)$g->reversed-(int)$g->expired_points);
        if($amount){
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live transactional query on custom loyalty tables.
            $cycle=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE user_id=%d AND kind='restoration'",$t,$g->user_id));
            $id=self::ledger($g->user_id,$amount,'restore:'.$g->id.':'.$cycle,'restoration','بازگرداندن امتیاز تأییدشده',$g->source_id,$g->entity_id,['grant'=>$g->id],$g->expires);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live transactional query on custom loyalty tables.
            $remaining=(int)$wpdb->get_var($wpdb->prepare('SELECT remaining FROM %i WHERE id=%d',$t,$id));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live transactional query on custom loyalty tables.
            self::check_query_result($wpdb->update($t,['remaining'=>0],['id'=>$id]));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live transactional query on custom loyalty tables.
            self::check_query_result($wpdb->query($wpdb->prepare('UPDATE %i SET remaining=remaining+%d WHERE id=%d',$t,$remaining,$g->id)));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live transactional query on custom loyalty tables.
            self::check_query_result($wpdb->query($wpdb->prepare('UPDATE %i SET earned=earned-%d WHERE user_id=%d',self::table('wallets'),$amount,$g->user_id)));
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live transactional query on custom loyalty tables.
        self::check_query_result($wpdb->update($t,['reversed'=>0],['id'=>$g->id]));
    }
    private static function hydrate_entity($row){
        if(!$row)return null;
        $data=json_decode($row['data'],true);
        $data=is_array($data)?$data:[];
        return array_merge($data,$row,['data'=>$data]);
    }
    static function entity($id){
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
        return self::hydrate_entity($wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%d',self::table('entities'),$id),ARRAY_A));
    }
    static function listed_entities($kind){return array_values(array_filter(self::entities($kind,false),static fn($entity)=>$entity&&!self::archived($entity)));}
    static function archived($entity){return !empty($entity['data']['archived']);}
    static function entities($kind,$active=true){
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles the custom loyalty tables, row locks and transactions; use the database directly to preserve current state and SQL semantics.
        $rows=$wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE kind=%s AND (%d=0 OR active=1) ORDER BY id',self::table('entities'),$kind,(int)(bool)$active),ARRAY_A);
        return array_map([__CLASS__,'hydrate_entity'],$rows?:[]);
    }
}
