<?php
declare(strict_types=1);
session_start();
if(empty($_SESSION['admin_id'])){http_response_code(403);exit('Vetëm stafi i autorizuar mund të shohë kthimet.');}
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$today=date('Y-m-d');$tomorrow=date('Y-m-d',strtotime('+1 day'));$week=date('Y-m-d',strtotime('+7 days'));
$sql="SELECT b.id,b.customer_name,b.phone,b.start_date,b.end_date,b.status,v.name AS vehicle,v.plate_number
FROM bookings b LEFT JOIN vehicles v ON v.id=b.vehicle_id
WHERE b.status='confirmed' AND b.end_date<=?
ORDER BY b.end_date ASC,b.id ASC";
$q=$pdo->prepare($sql);$q->execute([$week]);$rows=$q->fetchAll();
$groups=['overdue'=>[],'today'=>[],'tomorrow'=>[],'soon'=>[]];
foreach($rows as $r){
 if($r['end_date']<$today)$groups['overdue'][]=$r;
 elseif($r['end_date']===$today)$groups['today'][]=$r;
 elseif($r['end_date']===$tomorrow)$groups['tomorrow'][]=$r;
 else $groups['soon'][]=$r;
}
function renderRows(array $rows):void{
 if(!$rows){echo '<p class="empty">Nuk ka vetura në këtë kategori.</p>';return;}
 echo '<div class="tablewrap"><table><thead><tr><th>Rezervimi</th><th>Klienti</th><th>Vetura</th><th>Kthimi</th><th>Kontakti</th><th>Dokumentet</th></tr></thead><tbody>';
 foreach($rows as $r){
  $phone=preg_replace('/\D+/','',(string)$r['phone']);$wa=$phone?'<a target="_blank" rel="noopener" href="https://wa.me/'.h($phone).'">WhatsApp</a>':'—';
  echo '<tr><td>#'.(int)$r['id'].'</td><td>'.h($r['customer_name']).'<br><small>'.h($r['phone']).'</small></td><td><b>'.h($r['vehicle']??'—').'</b><br><small>'.h($r['plate_number']??'').'</small></td><td>'.h(date('d.m.Y',strtotime($r['end_date']))).'</td><td>'.$wa.'</td><td><a href="contract.php?id='.(int)$r['id'].'" target="_blank">Kontrata</a> · <a href="inspection.php?id='.(int)$r['id'].'" target="_blank">Kontrolli</a></td></tr>';
 }
 echo '</tbody></table></div>';
}
?><!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Kthimet e veturave – ALBERTI</title><style>
*{box-sizing:border-box}body{margin:0;background:#f2f5f8;color:#172536;font:14px Arial,sans-serif}.wrap{max-width:1250px;margin:auto;padding:24px}.head{background:#14263c;color:white;padding:22px 24px;border-radius:12px;border-bottom:4px solid #d9a441;display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap}.head h1{margin:0 0 7px;font-size:23px}.head p{margin:0;color:#d5dfeb}.btn{display:inline-block;padding:10px 14px;border-radius:7px;background:#d9a441;color:#172536;text-decoration:none;font-weight:bold}.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:18px 0}.stat,.section{background:white;border:1px solid #e1e7ee;border-radius:10px;padding:16px}.stat strong{display:block;font-size:27px;margin-bottom:5px}.stat span{color:#637386}.section{margin:14px 0}.section h2{margin:0 0 14px;font-size:18px}.section.overdue{border-left:5px solid #c94b4b}.section.today{border-left:5px solid #d99a22}.section.tomorrow{border-left:5px solid #397eb8}.section.soon{border-left:5px solid #31945b}.empty{color:#758397;margin:5px 0}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:700px}th,td{text-align:left;padding:11px 9px;border-bottom:1px solid #edf0f4}th{font-size:12px;color:#657487}td small{color:#718096}a{color:#1b5f91}@media(max-width:760px){.wrap{padding:10px}.stats{grid-template-columns:repeat(2,1fr)}.head{padding:17px}.head h1{font-size:19px}}
</style></head><body><main class="wrap"><header class="head"><div><img class="brand-logo" style="width:225px;margin-bottom:10px" src="https://raw.githubusercontent.com/metateam68-ctrl/rentacar-albertii/main/assets/alberti-logo.svg" alt="PREMIUM RENT ALBERTI"><h1>Menaxhimi i kthimeve të veturave</h1><p>Kontrollo veturat që duhej të ktheheshin dhe kthimet e ardhshme.</p></div><a class="btn" href="index.php?admin=1">← Paneli kryesor</a></header>
<div class="stats"><div class="stat"><strong><?=count($groups['overdue'])?></strong><span>Kthime me vonesë</span></div><div class="stat"><strong><?=count($groups['today'])?></strong><span>Kthehen sot</span></div><div class="stat"><strong><?=count($groups['tomorrow'])?></strong><span>Kthehen nesër</span></div><div class="stat"><strong><?=count($groups['soon'])?></strong><span>Brenda 7 ditëve</span></div></div>
<section class="section overdue"><h2>⚠ Kthime me vonesë</h2><?php renderRows($groups['overdue']);?></section>
<section class="section today"><h2>Kthimet e sotme – <?=h(date('d.m.Y'))?></h2><?php renderRows($groups['today']);?></section>
<section class="section tomorrow"><h2>Kthimet e nesërme – <?=h(date('d.m.Y',strtotime('+1 day')))?></h2><?php renderRows($groups['tomorrow']);?></section>
<section class="section soon"><h2>Kthimet në 7 ditët e ardhshme</h2><?php renderRows($groups['soon']);?></section>
<p class="empty">Ky modul është listë informuese: nuk dërgon vetë mesazhe dhe nuk ndryshon statusin e rezervimit. Lidhja WhatsApp hap bisedën me klientin që stafi t’i shkruajë manualisht.</p>
</main></body></html>