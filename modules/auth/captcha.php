<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Captcha {
    static function create() {
        if(!Tosee_SMS_Core::rate('captcha-ip:'.((is_string($_SERVER['REMOTE_ADDR']??null)?sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])):'')),120,600))return Tosee_SMS_Core::error('captcha_rate','درخواست تصویر زیاد است؛ کمی بعد تلاش کنید.');
        $id=bin2hex(random_bytes(24));$code=(string)random_int(1000,9999);
        $old=Tosee_SMS_Core::get('captcha-active:'.Tosee_SMS_Auth::session());if($old)Tosee_SMS_Core::forget('captcha:'.$old);
        $ttl=Tosee_SMS_Limits::get('captcha_ttl');
        Tosee_SMS_Core::put('captcha:'.$id,['browser'=>Tosee_SMS_Core::hash(Tosee_SMS_Auth::session()),'answer'=>Tosee_SMS_Core::hash($id.':'.$code)],$ttl);
        Tosee_SMS_Core::put('captcha-active:'.Tosee_SMS_Auth::session(),$id,$ttl);
        return ['id'=>$id,'image'=>'data:image/png;base64,'.base64_encode(self::image($code)),'expires'=>$ttl];
    }
    static function check($id,$answer) {
        if(!preg_match('/^[a-f0-9]{48}$/D',$id)||!Tosee_SMS_Core::lock('captcha-use:'.$id,60))return false;
        try{
            $d=Tosee_SMS_Core::get('captcha:'.$id);Tosee_SMS_Core::forget('captcha:'.$id);
            return $d&&hash_equals($d['browser'],Tosee_SMS_Core::hash(Tosee_SMS_Auth::session()))&&hash_equals($d['answer'],Tosee_SMS_Core::hash($id.':'.Tosee_SMS_Core::digits(trim($answer))));
        }finally{Tosee_SMS_Core::unlock('captcha-use:'.$id);}
    }
    static function image($code) {
        // PNG pixels, not SVG text or machine-readable glyph paths. No GD dependency.
        $w=180;$h=64;$rows=array_fill(0,$h,str_repeat(chr(244).chr(238).chr(232),$w));
        $pixel=static function($x,$y,$rgb)use(&$rows,$w,$h){$x=(int)round($x);$y=(int)round($y);if($x<0||$x>=$w||$y<0||$y>=$h)return;$p=$x*3;$rows[$y][$p]=chr($rgb[0]);$rows[$y][$p+1]=chr($rgb[1]);$rows[$y][$p+2]=chr($rgb[2]);};
        $segments=[[4,2,18,3],[22,6,3,16],[22,25,3,16],[4,42,18,3],[1,25,3,16],[1,6,3,16],[4,22,18,3]];
        $digits=['1111110','0110000','1101101','1111001','0110011','1011011','1011111','1110000','1111111','1111011'];
        foreach(str_split($code) as $i=>$digit){$angle=deg2rad(random_int(-12,12));$cos=cos($angle);$sin=sin($angle);$top=random_int(6,12);
            foreach(str_split($digits[(int)$digit]) as $j=>$on)if($on==='1'){[$x,$y,$sw,$sh]=$segments[$j];for($dx=0;$dx<$sw;$dx++)for($dy=0;$dy<$sh;$dy++){$gx=$x+$dx-13;$gy=$y+$dy-22;$pixel(17+$i*39+13+$gx*$cos-$gy*$sin,$top+22+$gx*$sin+$gy*$cos,[38,57,78]);}}
        }
        for($i=0;$i<5;$i++){$x1=random_int(0,179);$y1=random_int(0,63);$x2=random_int(0,179);$y2=random_int(0,63);$steps=max(1,abs($x2-$x1),abs($y2-$y1));for($j=0;$j<=$steps;$j++)$pixel($x1+($x2-$x1)*$j/$steps,$y1+($y2-$y1)*$j/$steps,[187,146,123]);}
        for($i=0;$i<65;$i++)$pixel(random_int(0,179),random_int(0,63),[187,146,123]);
        $chunk=static function($type,$data){return pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data));};$raw='';foreach($rows as $row)$raw.="\0".$row;
        return "\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',$w,$h,8,2,0,0,0)).$chunk('IDAT',gzcompress($raw,6)).$chunk('IEND','');
    }
}
