<?php
/**
 * WhatsApp Cloud API helper. Keep credentials in config.local.php or server environment,
 * never in Git. Requires approved template and opt-in for business-initiated messages.
 */
function alberti_whatsapp_send_template(string $phone,string $template,array $components=[]): array {
 if(!defined('WA_ACCESS_TOKEN')||!defined('WA_PHONE_NUMBER_ID'))return ['ok'=>false,'error'=>'WhatsApp API nuk është konfiguruar.'];
 if(!function_exists('curl_init'))return ['ok'=>false,'error'=>'PHP cURL extension mungon.'];
 $phone=preg_replace('/\D+/','',$phone);
 $payload=['messaging_product'=>'whatsapp','to'=>$phone,'type'=>'template','template'=>['name'=>$template,'language'=>['code'=>defined('WA_TEMPLATE_LANGUAGE')?WA_TEMPLATE_LANGUAGE:'sq'],'components'=>$components]];
 $ch=curl_init('https://graph.facebook.com/v21.0/'.WA_PHONE_NUMBER_ID.'/messages');
 curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.WA_ACCESS_TOKEN,'Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode($payload,JSON_UNESCAPED_UNICODE),CURLOPT_TIMEOUT=>20]);
 $body=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);curl_close($ch);
 return ['ok'=>$code>=200&&$code<300,'http_code'=>$code,'response'=>$body,'error'=>$err?:null];
}