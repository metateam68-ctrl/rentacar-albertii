<?php
declare(strict_types=1);
session_start();
if(empty($_SESSION['admin_id'])){http_response_code(403);exit('Vetëm stafi i autorizuar mund të vazhdojë.');}
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$id=(int)($_GET['id']??0);
if($id<1){http_response_code(400);exit('Mungon numri i rezervimit.');}
$q=$pdo->prepare('SELECT b.*,v.name AS vehicle,v.plate_number,v.model_year,v.vin,v.color,v.fuel,v.transmission,v.registration_expiry FROM bookings b LEFT JOIN vehicles v ON v.id=b.vehicle_id WHERE b.id=?');
$q->execute([$id]);$b=$q->fetch();
if(!$b){http_response_code(404);exit('Rezervimi nuk u gjet.');}
$detailsExists=(bool)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='booking_details'")->fetchColumn();
$d=[];
if($detailsExists){$s=$pdo->prepare('SELECT * FROM booking_details WHERE booking_id=?');$s->execute([$id]);$d=$s->fetch()?:[];}
$pick=$ret=false;
$inspectionExists=(bool)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='rental_inspections'")->fetchColumn();
if($inspectionExists){$s=$pdo->prepare('SELECT pickup_checked_at,return_checked_at FROM rental_inspections WHERE booking_id=?');$s->execute([$id]);$ins=$s->fetch()?:[];$pick=!empty($ins['pickup_checked_at']);$ret=!empty($ins['return_checked_at']);}
$items=[
 ['Të dhënat e klientit','Emri i klientit',$b['customer_name']??''],
 ['Të dhënat e klientit','Numri i telefonit',$b['phone']??''],
 ['Të dhënat e klientit','Numri personal / ID',$d['personal_id']??''],
 ['Të dhënat e klientit','Adresa',$d['address']??''],
 ['Patentë shoferi','Numri i patentës',$d['licence_no']??''],
 ['Patentë shoferi','Kategoria e patentës',$d['licence_category']??''],
 ['Patentë shoferi','Data e skadimit të patentës',$d['licence_expiry']??''],
 ['Automjeti','Marka / modeli',$b['vehicle']??''],
 ['Automjeti','Targat',$b['plate_number']??''],
 ['Automjeti','Numri VIN',$d['vin']??$b['vin']??''],
 ['Automjeti','Viti dhe ngjyra',trim(($d['vehicle_year']??$b['model_year']??'').' '.($d['vehicle_color']??$b['color']??''))],
 ['Qiraja','Data e marrjes',$b['start_date']??''],
 ['Qiraja','Data e kthimit',$b['end_date']??''],
 ['Qiraja','Çmimi ditor',((float)($d['agreed_daily_price']??0)>0?'€'.number_format((float)$d['agreed_daily_price'],2):'')],
 ['Qiraja','Ora dhe vendi i marrjes',trim(($d['pickup_time']??'').' '.($d['pickup_location']??''))],
 ['Qiraja','Ora dhe vendi i kthimit',trim(($d['return_time']??'').' '.($d['return_location']??''))],
 ['Pagesa','Depozita e regjistruar',((float)($d['deposit']??0)>0?'€'.number_format((float)$d['deposit'],2):'')],
 ['Udhëtimi jashtë vendit','Lejohet dalja jashtë Kosovës',($d['cross_border']??'')],
 ['Udhëtimi jashtë vendit','Shtetet e lejuara',(($d['cross_border']??'')==='Po'?($d['allowed_countries']??'Nuk janë shënuar shtetet'):'Nuk aplikohet')],
];
$missing=[];$groups=[];
foreach($items as $it){$value=trim((string)$it[2]);$required=!($it[0]==='Udhëtimi jashtë vendit'&&$it[1]==='Shtetet e lejuara'&&($d['cross_border']??'')!=='Po');$ok=$value!==''&&$value!=='0';if($required&&!$ok)$missing[]=$it[1];$groups[$it[0]][]=['label'=>$it[1],'value'=>$value,'ok'=>$ok||!$required];}
$done=count($items)-count($missing);$percent=(int)round($done/max(1,count($items))*100);
?><!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Kontrolli i dokumenteve #<?=h($id)?> – ALBERTI</title><style>
*{box-sizing:border-box}body{margin:0;background:#f1f4f8;color:#1b2d42;font:14px Arial,sans-serif}.wrap{max-width:1050px;margin:26px auto;padding:0 16px}.head,.panel{background:#fff;border:1px solid #e0e6ed;border-radius:12px;padding:22px;margin-bottom:15px}.head{background:#14263c;color:#fff;border-bottom:4px solid #d9a441}.head h1{margin:0 0 7px;font-size:23px}.head p{margin:5px 0;color:#d8e1eb}.stats{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-top:16px}.stat{background:#ffffff16;border:1px solid #ffffff2b;padding:10px 13px;border-radius:8px}.bar{height:9px;background:#e8edf2;border-radius:10px;overflow:hidden;margin-top:10px}.bar i{display:block;height:100%;background:#d9a441}.actions{display:flex;gap:9px;flex-wrap:wrap;margin:14px 0}.btn{display:inline-block;background:#d9a441;color:#172536;text-decoration:none;padding:11px 14px;border-radius:7px;font-weight:bold}.btn.dark{background:#14263c;color:#fff}.groups{display:grid;grid-template-columns:1fr 1fr;gap:14px}.panel h2{font-size:16px;margin:0 0 12px}.item{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid #edf0f4}.item:last-child{border:0}.item small{display:block;color:#748194;margin-top:3px}.ok{color:#26764c;font-weight:bold}.missing{color:#b15b24;font-weight:bold}.notice{background:#fff2df;color:#86530c;padding:13px;border-radius:8px;line-height:1.5}.muted{color:#728095;font-size:12px;line-height:1.5}@media(max-width:700px){.groups{grid-template-columns:1fr}.wrap{margin:12px auto;padding:0 10px}.head,.panel{padding:16px}}@media print{body{background:#fff}.actions{display:none}.wrap{margin:0;max-width:none}.head,.panel{break-inside:avoid}}
</style></head><body><main class="wrap">
<header class="head"><img class="brand-logo" style="width:225px;max-width:100%;margin-bottom:12px" src="assets/alberti-logo.svg" alt="PREMIUM RENT ALBERTI"><h1>KONTROLLI I DOKUMENTEVE · #<?=h($id)?></h1><p><?=h($b['customer_name'])?> · <?=h($b['phone'])?></p><p><?=h($b['vehicle']??'—')?> · <?=h($b['plate_number']??'')?> · <?=h($b['start_date'])?> – <?=h($b['end_date'])?></p><div class="stats"><div class="stat"><b><?=count($missing)?> fusha për plotësim</b></div><div class="stat"><?=h($percent)?>% e plotësuar</div><div class="stat">Pranimi: <?=$pick?'Plotësuar':'Në pritje'?></div><div class="stat">Kthimi: <?=$ret?'Plotësuar':'Në pritje'?></div></div><div class="bar"><i style="width:<?=$percent?>%"></i></div></header>
<div class="actions"><a class="btn dark" href="contract.php?id=<?=$id?>&edit=1">Plotëso kontratën</a><a class="btn" href="authorization.php?id=<?=$id?>" target="_blank">Hap autorizimin</a><a class="btn dark" href="inspection.php?id=<?=$id?>">Pranimi / Kthimi</a><a class="btn" href="contract.php?id=<?=$id?>" target="_blank">Shiko / printo kontratën</a><button class="btn dark" onclick="window.print()">Printo listën</button></div>
<?php if($missing):?><div class="notice"><b>Kujdes para nënshkrimit:</b> Plotëso fushat që mungojnë në kontratë dhe kontrollo saktësinë e dokumenteve. Ky kontroll është ndihmës; stafi duhet të verifikojë dokumentet origjinale.</div><?php else:?><div class="notice">Fushat kryesore të kontrollit janë plotësuar. Verifiko dokumentet origjinale para nënshkrimit.</div><?php endif;?>
<div class="groups"><?php foreach($groups as $name=>$list):?><section class="panel"><h2><?=h($name)?></h2><?php foreach($list as $it):?><div class="item"><div><?=h($it['label'])?><small><?=h($it['value']!==''?$it['value']:'Nuk është plotësuar')?></small></div><strong class="<?=$it['ok']?'ok':'missing'?>"><?=$it['ok']?'✓ Në rregull':'! Mungon'?></strong></div><?php endforeach;?></section><?php endforeach;?></div>
<p class="muted">Lista kontrollon plotësimin e të dhënave në sistem. Nuk verifikon vlefshmërinë ligjore të patentës, identitetin apo sigurimin. Nëse dalja jashtë Kosovës është shënuar “Po”, kontrollo lejet dhe dokumentet përkatëse.</p></main></body></html>