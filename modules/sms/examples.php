<?php
defined('ABSPATH') || exit;

/** Suggested copy only; provider templates still need the merchant's approval. */
class Tosee_SMS_Examples {
    static function brand() {
        $name=trim(preg_replace('/\s+/u',' ',wp_strip_all_tags(wp_specialchars_decode(get_bloginfo('name'),ENT_QUOTES))));
        // Never permit token syntax or newlines in a fixed provider brand.
        return str_replace(['%','{','}'], '', $name) ?: 'فروشگاه شما';
    }
    static function branded($text) { return str_replace('طوسی',self::brand(),$text); }
    static function feature($kind) {
        if(in_array($kind,['delivery_customer','delivery_admin'],true)&&class_exists('Tosee_Delivery_Checkout'))return Tosee_Delivery_Checkout::example(substr($kind,9));
        $catalog=[
            'otp'=>['کد ورود','LoginCode',"کد ورود شما به طوسی: %token\nاین کد را در اختیار دیگران قرار ندهید.",['token'=>['کد ورود','123456']]],
            'voice'=>['کد ورود با تماس صوتی','VoiceCode',"کد ورود شما به طوسی، %token است. این کد را در اختیار دیگران قرار ندهید.",['token'=>['کد ورود','123456']]],
            'review'=>['درخواست ثبت دیدگاه','OrderReviewRequest',"%token2 عزیز، تجربه‌ات از سفارش %token در طوسی را با ما در میان بگذار.\nثبت دیدگاه: %token3",['token'=>['شماره سفارش','1042'],'token2'=>['نام کوچک مشتری','نگار'],'token3'=>['پیوند امن دیدگاه','https://example.com/?review=sample']]],
            'return_request'=>['درخواست مرجوعی به مدیر','ReturnRequest',"درخواست مرجوعی در طوسی ثبت شد.\nسفارش: %token\nمشتری: %token2\nمبلغ سفارش: %token3\nجزئیات را در پیشخوان بررسی کنید.",['token'=>['شماره سفارش','1042'],'token2'=>['نام کوچک مشتری','نگار'],'token3'=>['مبلغ در واحد پول فروشگاه','1250000']]],
            'return_status'=>['وضعیت مرجوعی','ReturnStatus',"وضعیت مرجوعی سفارش %token در طوسی: %token20\nجزئیات در حساب کاربری شما در دسترس است.",['token'=>['شماره سفارش','1042'],'token20'=>['وضعیت درخواست مرجوعی','در حال بررسی']]],
            'shipment'=>['به‌روزرسانی مرسوله','ShipmentUpdate',"اطلاعات ارسال سفارش %token در طوسی تغییر کرد.\nوضعیت: %token20\nجزئیات مرسوله را در حساب کاربری ببینید.",['token'=>['شماره سفارش','1042'],'token20'=>['عنوان وضعیت ارسال','به‌روزرسانی ارسال']]],
            'deletion'=>['درخواست حذف حساب به مدیر','AccountDeletion',"درخواست حذف حساب در طوسی ثبت شد.\nنام کاربر: %token\nشناسه حساب: %token2\nدرخواست را در پیشخوان بررسی کنید.",['token'=>['نام کاربر بدون فاصله','نگاررضایی'],'token2'=>['شناسه حساب','82']]],
            'invoice'=>['آماده‌شدن فاکتور','InvoiceReady',"فاکتور سفارش %token در طوسی آماده است.\nمشاهده فاکتور: %token3",['token'=>['شماره سفارش','1042'],'token3'=>['پیوند امضاشده فاکتور','https://example.com/?invoice=sample']]],
            'recovery'=>['یادآوری بعدی سبد خرید','CartReminder',"%token10 عزیز، خریدت در طوسی هنوز نهایی نشده.\nادامه خرید: %token2\nشناسه پیگیری: %token",['token'=>['شناسه پیگیری','123'],'token2'=>['لینک بازیابی سبد','https://example.com/?tsr=sample'],'token10'=>['نام مشتری','نگار رضایی']]],
            'repeat'=>['یادآوری خرید مجدد','RepeatPurchase',"%token10 عزیز، زمان خرید دوباره از طوسی رسیده؟\nمشاهده محصول: %token2\nشناسه پیگیری: %token",['token'=>['شناسه پیگیری','123'],'token2'=>['لینک خرید مجدد','https://example.com/?tsr=sample'],'token10'=>['نام مشتری','نگار رضایی']]],
            'form_customer'=>['تأیید دریافت فرم برای مشتری','FormReceived',"سلام %token10، فرم شما در طوسی دریافت شد.\nشماره تماس ثبت‌شده: %token",['token'=>['موبایل ثبت‌شده در فرم','09123456789'],'token10'=>['نام ثبت‌کنندهٔ فرم','نگار رضایی']]],
            'form_admin'=>['اعلان فرم جدید برای مدیر','NewForm',"فرم جدیدی از %token10 با شماره %token در سایت طوسی دریافت شد.",['token'=>['موبایل ثبت‌شده در فرم','09123456789'],'token10'=>['نام ثبت‌کنندهٔ فرم','نگار رضایی']]],
            'stock'=>['اعلان موجودشدن محصول','StockAvailable',"محصول %token10 در طوسی موجود شد.\nمشاهده محصول: %token2\nشناسه محصول: %token",['token'=>['شناسه محصول','123'],'token2'=>['پیوند محصول','https://example.com/product/coffee'],'token10'=>['نام محصول','قهوه عربیکا']]],
        ];
        if(!isset($catalog[$kind]))return null;
        [$title,$name,$text,$tokens]=$catalog[$kind];$text=self::branded($text);$replace=[];
        $autofill_host=$kind==='otp' ? wp_parse_url(home_url('/'),PHP_URL_HOST) : '';
        if($autofill_host)$text.="\n\n@".$autofill_host.' #%token';
        foreach($tokens as $token=>$data)$replace['%'.$token]=$data[1];
        return ['title'=>$title,'name'=>$name,'text'=>$text,'tokens'=>$tokens,'preview'=>strtr($text,$replace),'autofill'=>!empty($autofill_host)];
    }
    static function get($event, $label='') {
        $admin=Tosee_SMS_Core::is_admin_event($event);
        $base=$admin ? str_replace('admin_status:','status:',$event) : $event;
        $map=['token'=>'order_id','token2'=>'','token3'=>'','token10'=>'full_name','token20'=>''];
        $names=['status:pending'=>'PaymentPending','status:on-hold'=>'OrderReview','status:processing'=>'OrderPreparing','status:completed'=>'OrderCompleted','status:cancelled'=>'OrderCancelled','status:refunded'=>'OrderRefunded','status:failed'=>'PaymentFailed'];
        $texts=[
            'status:pending'=>"%token10 عزیز، سفارش %token در طوسی منتظر پرداخت است.\nبرای ادامه، وارد حساب کاربری‌ات شو.",
            'status:on-hold'=>"%token10 عزیز، سفارش %token ثبت شده و در حال بررسی است.\nجزئیات را از حساب کاربری‌ات در طوسی پیگیری کن.",
            'status:processing'=>"%token10 عزیز، آماده‌سازی سفارش %token در طوسی شروع شد.\nاز همراهی‌ات ممنونیم.",
            'status:completed'=>"%token10 عزیز، سفارش %token در طوسی تکمیل شد.\nاز اعتمادت ممنونیم.",
            'status:cancelled'=>"%token10 عزیز، سفارش %token در طوسی لغو شد.\nجزئیات سفارش در حساب کاربری‌ات در دسترس است.",
            'status:refunded'=>"%token10 عزیز، وضعیت سفارش %token در طوسی به مرجوع‌شده تغییر کرد.\nجزئیات را از حساب کاربری‌ات بررسی کن.",
            'status:failed'=>"%token10 عزیز، پرداخت سفارش %token تأیید نشد.\nاگر مبلغی کسر شده، وضعیت آن را از پشتیبانی طوسی پیگیری کن.",
        ];
        if ($admin) {
            $text="وضعیت سفارش %token به «%token10» تغییر کرد.\nطوسی\nجزئیات را از پیشخوان فروشگاه بررسی کنید.";
            $map['token10']='status';
        } elseif (isset($texts[$base])) {
            $text=$texts[$base];
        } else {
            $text="وضعیت سفارش %token به «%token10» تغییر کرد.\nجزئیات در حساب کاربری‌ات در طوسی در دسترس است.";
            $map['token10']='status';
        }
        $text=self::branded($text);
        $status_labels=['pending'=>'در انتظار پرداخت','on-hold'=>'در حال بررسی','processing'=>'در حال آماده‌سازی','completed'=>'تکمیل‌شده','cancelled'=>'لغوشده','refunded'=>'مرجوع‌شده','failed'=>'ناموفق'];
        $status=isset($status_labels[substr($base,7)])?$status_labels[substr($base,7)]:preg_replace('/^وضعیت(?: سفارش)?:\s*/u','',$label);
        $values=['order_id'=>'۱۰۴۲','total'=>'۱۲۵۰۰۰۰','full_name'=>'نگار رضایی','status'=>$status?:'آمادهٔ دریافت'];
        $replacements=[];$tokens=[];$sources=Tosee_SMS_Admin::order_sources();
        foreach($map as $token=>$source) if($source!==''){$replacements['%'.$token]=$values[$source];$tokens[$token]=[$sources[$source],$values[$source]];}
        // strtr uses longest matches first, so %token never corrupts %token10.
        return ['title'=>$label?:'نمونهٔ پیامک سفارش','text'=>$text,'preview'=>strtr($text,$replacements),'map'=>$map,'tokens'=>$tokens,'name'=>($admin?'Admin':'').($names[$base]??'OrderStatus')];
    }
}
