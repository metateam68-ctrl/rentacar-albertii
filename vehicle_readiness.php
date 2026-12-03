<?php
declare(strict_types=1);
session_start();
if(empty($_SESSION['admin_id'])){http_response_code(403);exit('Vetëm administratori mund të përdorë këtë modul.');}
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
require_once __DIR__.'/audit_helper.php';
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
$pdo->exec("CREATE TABLE IF NOT EXISTS vehicle_readiness(
 id INT AUTO_INCREMENT PRIMARY KEY,booking_id INT NOT NULL UNIQUE,vehicle_id INT NOT NULL,
 status ENUM('pending','cleaning','ready','issue') NOT NULL DEFAULT 'pending',
 exterior_ok TINYINT(1) NOT NULL DEFAULT 0,interior_ok TINYINT(1) NOT NULL DEFAULT 0,
 fuel_ok TINYINT(1) NOT NULL DEFAULT 0,documents_ok TINYINT(1) NOT NULL DEFAULT 0,
 equipment_ok TINYINT(1) NOT NULL DEFAULT 0,notes TEXT NULL,updated_by INT NULL,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX(vehicle_id),INDEX(status),INDEX(updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$error='';$success='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['csrf'],(string)($_POST['csrf']??''))){http_response_code(403);exit('Sesioni skadoi. Rifresko faqen.');}
 $booking=(int)($_POST['booking_id']??0);$status=(string)($_POST['status']??'pending');
 if(!in_array($status,['pending','cleaning','ready','issue'],true))$status='pending';
 try{
  $q=$pdo->prepare("SELECT b.id,b.vehicle_id FROM bookings b WHERE b.id=? AND b.status IN ('confirmed','pending')");$q->execute([$booking]);$b=$q->fetch();
  if(!$b)throw new RuntimeException('Rezervimi nuk është aktiv ose nuk u gjet.');
  $sql="INSERT INTO vehicle_readiness(booking_id,vehicle_id,status,exterior_ok,interior_ok,fuel_ok,documents_ok,equipment_ok,notes,updated_by)
  VALUES(?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status),exterior_ok=VALUES(exterior_ok),interior_ok=VALUES(interior_ok),fuel_ok=VALUES(fuel_ok),documents_ok=VALUES(documents_ok),equipment_ok=VALUES(equipment_ok),notes=VALUES(notes),updated_by=VALUES(updated_by)";
  $pdo->prepare($sql)->execute([$booking,(int)$b['vehicle_id'],$status,isset($_POST['exterior_ok'])?1:0,isset($_POST['interior_ok'])?1:0,isset($_POST['fuel_ok'])?1:0,isset($_POST['documents_ok'])?1:0,isset($_POST['equipment_ok'])?1:0,trim((string)($_POST['notes']??'')),(int)$_SESSION['admin_id']]);
  alberti_audit_init($pdo);alberti_audit($pdo,'Përditësim përgatitjeje veture','Rezervimi #'.$booking.' · '.$status);
  header('Location: vehicle_readiness.php?saved=1');exit;
 }catch(Throwable $e){$error=$e->getMessage();}
}
$from=date('Y-m-d');$to=date('Y-m-d',strtotime('+14 days'));
$q=$pdo->prepare("SELECT b.id,b.customer_name,b.phone,b.start_date,b.end_date,b.status AS booking_status,v.name AS vehicle,v.plate_number,
 r.status AS prep_status,r.exterior_ok,r.interior_ok,r.fuel_ok,r.documents_ok,r.equipment_ok,r.notes,r.updated_at
 FROM bookings b LEFT JOIN vehicles v ON v.id=b.vehicle_id LEFT JOIN vehicle_readiness r ON r.booking_id=b.id
 WHERE b.status IN ('confirmed','pending') AND b.start_date>=? AND b.start_date<? ORDER BY b.start_date ASC,b.id ASC");
$q->execute([$from,date('Y-m-d',strtotime($to.' +1 day'))]);$rows=$q->fetchAll();
$ready=0;$issues=0;$pending=0;foreach($rows as $r){if(($r['prep_status']??'pending')==='ready')$ready++;elseif(($r['prep_status']??'pending')==='issue')$issues++;else $pending++;}
$labels=['pending'=>'Në pritje','cleaning'=>'Në pastrim','ready'=>'Gati për klientin','issue'=>'Ka problem'];
?><!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Përgatitja e veturave – ALBERTI</title><style>
*{box-sizing:border-box}body{margin:0;background:#f2f5f8;color:#17283d;font:14px Arial,sans-serif}.wrap{max-width:1250px;margin:24px auto;padding:0 16px}.hero{background:#14263c;color:#fff;padding:24px;border-radius:15px;border-bottom:4px solid #d9a441}.hero h1{margin:0 0 7px}.hero p{color:#d8e1e9;margin:0}.toplinks{display:flex;gap:9px;flex-wrap:wrap;margin-top:16px}.btn{display:inline-block;border:0;border-radius:8px;padding:10px 13px;background:#d9a441;color:#172536;font-weight:bold;text-decoration:none;cursor:pointer}.btn.light{background:#fff}.metrics{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:16px 0}.metric,.card{background:#fff;border:1px solid #e1e7ee;border-radius:12px;padding:16px}.metric small{color:#718096}.metric b{display:block;font-size:25px;margin-top:5px}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.card h2{font-size:18px;margin:0 0 7px}.meta{color:#6b7b8d;line-height:1.7}.status{display:inline-block;padding:6px 9px;border-radius:20px;background:#edf1f5;font-weight:bold;font-size:12px}.status.ready{background:#e1f5e9;color:#17633a}.status.issue{background:#fde8e7;color:#a32e27}.status.cleaning{background:#fff1d7;color:#895b08}.checks{display:grid;grid-template-columns:repeat(2,1fr);gap:9px;margin:15px 0}.checks label{background:#f5f7fa;padding:10px;border-radius:8px;display:flex;gap:8px;align-items:center}.checks input{width:17px;height:17px}.fields{display:grid;grid-template-columns:1fr 1fr;gap:9px}.fields select,.fields textarea{width:100%;padding:10px;border:1px solid #d8e0e8;border-radius:8px;background:white}.fields textarea{grid-column:1/-1;min-height:62px}.actions{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}.notice{padding:12px;border-radius:9px;background:#e7f5eb;color:#17633a;margin:14px 0}.error{background:#fde8e7;color:#a32e27}.empty{background:#fff;padding:25px;border-radius:12px;text-align:center;color:#66778a}.hint{font-size:12px;color:#758397;margin-top:10px}@media(max-width:760px){.grid{grid-template-columns:1fr}.metrics{grid-template-columns:repeat(2,1fr)}.wrap{margin:12px auto;padding:0 10px}.hero{padding:18px}}@media(max-width:430px){.checks,.fields{grid-template-columns:1fr}.fields textarea{grid-column:auto}}
</style></head><body><main class="wrap">
<header class="hero"><h1>✦ Përgatitja e veturave</h1><p>Kontrollo paraprakisht çdo veturë para se t’ia dorëzosh klientit. Asnjë detaj mos të mbetet pa u verifikuar.</p><div class="toplinks"><a class="btn light" href="index.php?admin=1">← Paneli kryesor</a><a class="btn" href="calendar.php">Hap kalendarin</a><a class="btn light" href="returns.php">Kthimet e veturave</a></div></header>
<?php if(isset($_GET['saved'])):?><div class="notice">✓ Përgatitja u ruajt me sukses.</div><?php endif;?><?php if($error):?><div class="notice error"><?=h($error)?></div><?php endif;?>
<section class="metrics"><div class="metric"><small>Rezervime 15 ditët e ardhshme</small><b><?=count($rows)?></b></div><div class="metric"><small>Gati për klientin</small><b><?=$ready?></b></div><div class="metric"><small>Në pritje / pastrim</small><b><?=$pending?></b></div><div class="metric"><small>Kërkojnë vëmendje</small><b><?=$issues?></b></div></section>
<?php if(!$rows):?><div class="empty">Nuk ka rezervime në 15 ditët e ardhshme për t’u përgatitur.</div><?php else:?><section class="grid"><?php foreach($rows as $r):$st=$r['prep_status']??'pending';$done=(int)$r['exterior_ok']+(int)$r['interior_ok']+(int)$r['fuel_ok']+(int)$r['documents_ok']+(int)$r['equipment_ok'];?><article class="card"><div class="actions"><h2><?=h($r['vehicle']??'Vetura')?></h2><span class="status <?=h($st)?>"><?=h($labels[$st]??$labels['pending'])?></span></div><div class="meta"><b><?=h($r['plate_number']??'Pa targa')?></b> · <?=h($r['customer_name'])?><br>Tel: <?=h($r['phone'])?><br>Dorëzimi: <b><?=h(date('d.m.Y',strtotime($r['start_date'])))?></b> · Kthimi: <?=h(date('d.m.Y',strtotime($r['end_date'])))?><br>Rezervimi #<?= (int)$r['id']?> · <?=h($r['booking_status'])?></div><p><b>Kontrolli: <?=$done?> / 5</b></p><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="booking_id" value="<?=(int)$r['id']?>"><div class="checks"><?php foreach(['exterior_ok'=>'Eksterieri i pastër','interior_ok'=>'Enterieri i pastër','fuel_ok'=>'Karburanti në nivel','documents_ok'=>'Dokumentet në veturë','equipment_ok'=>'Pajisjet / çelësat'] as $key=>$label):?><label><input type="checkbox" name="<?=$key?>" value="1" <?=!empty($r[$key])?'checked':''?>><?=h($label)?></label><?php endforeach;?></div><div class="fields"><select name="status"><?php foreach($labels as $key=>$label):?><option value="<?=h($key)?>" <?=$st===$key?'selected':''?>><?=h($label)?></option><?php endforeach;?></select><textarea name="notes" placeholder="Shënime: gërvishtje, mungesë pajisjesh, kërkesë speciale..."><?=h($r['notes']??'')?></textarea></div><div class="actions" style="margin-top:12px"><span class="hint">Përditësuar: <?=h($r['updated_at']??'Ende jo')?></span><button class="btn">Ruaj kontrollin</button></div></form></article><?php endforeach;?></section><?php endif;?>
<p class="hint">Ky modul organizon përgatitjen para dorëzimit. Nuk ndryshon statusin e rezervimit dhe nuk e zëvendëson procesverbalin zyrtar të pranimit/kthimit.</p>
</main></body></html>