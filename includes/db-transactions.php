<?php
defined('ABSPATH') || exit;
/** Probe the existing connection without starting/committing an enclosing transaction. */
class Tosee_SMS_DB_Transactions {
    static function outer() {
        if(defined('DB_ENGINE') && DB_ENGINE==='sqlite')return false;
        global $wpdb;
        $name='tosee_probe_'.bin2hex(random_bytes(6));
        $previous=$wpdb->suppress_errors(true);$last=$wpdb->last_error;
        try {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles connection-local savepoints and transaction detection; use the database directly to preserve current state and SQL semantics.
            if($wpdb->query($wpdb->prepare('SAVEPOINT %i',$name))===false)throw new RuntimeException('بررسی وضعیت تراکنش پایگاه داده انجام نشد.');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This query handles connection-local savepoints and transaction detection; use the database directly to preserve current state and SQL semantics.
            try{$released=$wpdb->query($wpdb->prepare('RELEASE SAVEPOINT %i',$name));}catch(Throwable $e){if((int)$e->getCode()===1305)return false;throw new RuntimeException('بررسی تراکنش پایگاه داده با خطا مواجه شد.');}
            if($released!==false)return true;
            // MySQL/MariaDB accept SAVEPOINT outside a transaction but do not retain it.
            if(preg_match('/SAVEPOINT\b.*\bdoes not exist\b/i',(string)$wpdb->last_error))return false;
            throw new RuntimeException('وضعیت تراکنش پایگاه داده قابل تأیید نیست؛ عملیات متوقف شد.');
        }finally{$wpdb->last_error=$last;$wpdb->suppress_errors($previous);}
    }
}
