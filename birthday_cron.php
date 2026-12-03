<?php
// Run daily via cPanel Cron Jobs, e.g. php /home/CPANELUSER/public_html/birthday_cron.php
// Configure WA_ACCESS_TOKEN, WA_PHONE_NUMBER_ID and WA_BIRTHDAY_TEMPLATE in config.local.php.
if(PHP_SAPI!=='cli'){http_response_code(403);exit("CLI only\n");}
require __DIR__.'/config.local.php';require __DIR__.'/whatsapp.php';
if(!defined('WA_BIRTHDAY_TEMPLATE')){fwrite(STDERR,"Missing WA_BIRTHDAY_TEMPLATE configuration\n");exit(1);}
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$today=date('m-d');$year=(int)date('Y');
$s=$pdo->prepare("SELECT c.* FROM customers c LEFT JOIN birthday_log l ON l.customer_id=c.id AND l.year_sent=? WHERE c.whatsapp_opt_in=1 AND c.birth_date IS NOT NULL AND DATE_FORMAT(c.birth_date,'%m-%d')=? AND l.id IS NULL");
$s->execute([$year,$today]);
foreach($s as $c){
 $name=trim(explode(' ',$c['full_name'])[0]);
 $components=[['type'=>'body','parameters'=>[['type'=>'text','text'=>$name]]]];
 $result=alberti_whatsapp_send_template($c['phone'],WA_BIRTHDAY_TEMPLATE,$components);
 $ins=$pdo->prepare('INSERT IGNORE INTO birthday_log(customer_id,year_sent,sent_at,status,response) VALUES(?,?,NOW(),?,?)');
 $ins->execute([$c['id'],$year,$result['ok']?'sent':'failed',substr((string)($result['response']??$result['error']??''),0,4000)]);
 echo $c['id'].': '.($result['ok']?'sent':'failed').PHP_EOL;
}