<?php
/** WooCommerce date for display. All timestamps, math and native format()/date() stay Gregorian. */
defined('ABSPATH') || exit;

final class Tosee_SMS_Woo_Display_Date extends WC_DateTime {
    public static function from_wc(WC_DateTime $source){
        $date=self::createFromInterface($source);
        if($date->getOffset()!==$source->getOffset())$date->set_utc_offset($source->getOffset());
        return $date;
    }

    public function date_i18n($format='Y-m-d'){
        // Woo's human date formatters call date_i18n(). Preserve wire formats and edit fields.
        if(!is_string($format)||$format===''||strlen($format)>100){
            return parent::date_i18n($format);
        }
        $zone=$this->getTimezone();
        $offset=$this->getOffset();
        if($zone->getOffset($this)!==$offset){
            // Some legacy orders have a fixed UTC offset instead of a named timezone.
            $minutes=intdiv(abs($offset),60);
            $zone=new DateTimeZone(sprintf('%s%02d:%02d',$offset<0?'-':'+',intdiv($minutes,60),$minutes%60));
        }
        return Tosee_SMS_Calendar::format($format,$this->getTimestamp(),$zone);
    }
}
