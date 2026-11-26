<?php
defined('ABSPATH') || exit;
class Tosee_SMS_Account_Icons {
 static function allowed_markup(){
     return [
         'svg'=>array_fill_keys(['class','width','height','viewbox','fill','stroke','stroke-width','stroke-linecap','stroke-linejoin','aria-hidden','focusable'],true),
         'path'=>array_fill_keys(['d','stroke-linecap','stroke-linejoin'],true),
         'rect'=>array_fill_keys(['x','y','width','height','rx'],true),
         'circle'=>array_fill_keys(['cx','cy','r'],true),
         'img'=>array_fill_keys(['class','src','width','height','alt','aria-hidden'],true),
     ];
 }
 static function render($name){
 $paths=[
'home'=>'<path d="m3 10 9-7 9 7M5 9v12h14V9M10 21v-6h4v6"/>',
'bag'=>'<rect x="4" y="8" width="16" height="13" rx="3"/><path d="M8 8V6a4 4 0 0 1 8 0v2"/>',
'heart'=>'<path d="M20 5a5 5 0 0 0-8 2 5 5 0 0 0-8-2c-5 5 1 10 8 16 7-6 13-11 8-16z"/>',
'chat'=>'<path d="M21 11a8 8 0 0 1-8 8H5l1-3a8 8 0 1 1 15-5z"/>',
'sign'=>'<path d="M12 2v20M6 5h11l2 2-2 2H6zM18 13H7l-2 2 2 2h11z"/>',
'pin'=>'<path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 0 1 16 0z"/><circle cx="12" cy="10" r="2.5"/>',
'bell'=>'<path d="M5 17h14l-1.5-2V10a5.5 5.5 0 0 0-11 0v5zM10 20h4"/>',
'user'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
'logout'=>'<path d="M10 4H5v16h5M14 8l4 4-4 4M8 12h10"/>',
'card'=>'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M6 15h4"/>',
'shield'=>'<path d="m12 2 8 3v6c0 5-3 8-8 11-5-3-8-6-8-11V5zM9 12l2 2 4-4"/>',
'clock'=>'<circle cx="12" cy="12" r="9"/><path d="M12 6v6l4 2"/>',
'edit'=>'<path d="M4 20h4L20 8l-4-4L4 16zM14 6l4 4M4 22h16"/>',
'check'=>'<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
'close'=>'<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6m0-6-6 6"/>',
'truck'=>'<path d="M3 5h11v12H3zM14 9h4l3 3v5h-7z"/><circle cx="7" cy="18" r="2"/><circle cx="18" cy="18" r="2"/>',
'receipt'=>'<path d="M5 3h14v18l-3-2-4 2-4-2-3 2zM8 8h8M8 12h8"/>',
'gift'=>'<rect x="3" y="8" width="18" height="13" rx="2"/><path d="M12 8v13M3 12h18M12 8C3 8 6 0 12 8c6-8 9 0 0 0"/>',
'accessibility'=>'<circle cx="12" cy="4" r="2"/><path d="M4 9h16M12 7v8m0 0-5 7m5-7 5 7"/>',
'link'=>'<path d="m10 14 4-4M8 16l-2 2a4 4 0 0 1-6-6l4-4a4 4 0 0 1 6 0M14 8l2-2a4 4 0 0 1 6 6l-4 4a4 4 0 0 1-6 0"/>',
];
 return '<svg class="tsa-icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.($paths[$name]??$paths['link']).'</svg>';
 }
 static function menu($key){if($key==='tosee-club'&&class_exists('Tosee_Loyalty_UI'))return Tosee_Loyalty_UI::coin_icon();$map=['dashboard'=>'home','orders'=>'bag','downloads'=>'receipt','edit-address'=>'sign','edit-account'=>'user','customer-logout'=>'logout','support'=>'chat','branches'=>'home','phone'=>'user','notifications'=>'bell','recent'=>'clock','favorites'=>'heart','reviews'=>'chat','finance'=>'card','security'=>'shield','accessibility'=>'accessibility'];return self::render($map[str_replace('tosee-panel-','',$key)]??'link');}
}
