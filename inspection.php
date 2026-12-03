<?php
declare(strict_types=1);
session_start();
if(empty($_SESSION['admin_id'])){http_response_code(403);exit('Vetëm administratori mund të përdorë kontrollin e veturës.');}
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
$pdo->exec("CREATE TABLE IF NOT EXISTS rental_inspections(
 id INT AUTO_INCREMENT PRIMARY KEY,
 booking_id INT NOT NULL UNIQUE,
 pickup_km INT NULL,pickup_fuel VARCHAR(30) NULL,pickup_condition TEXT NULL,pickup_equipment TEXT NULL,pickup_notes TEXT NULL,pickup_checked_at DATETIME NULL,
 return_km INT NULL,return_fuel VARCHAR(30) NULL,return_condition TEXT NULL,return_equipment TEXT NULL,return_notes TEXT NULL,return_checked_at DATETIME NULL,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX(booking_id),FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$id=(int)($_GET['id']??0);
$q=$pdo->prepare('SELECT b.*,v.name AS vehicle,v.plate_number FROM bookings b LEFT JOIN vehicles v ON v.id=b.vehicle_id WHERE b.id=?');$q->execute([$id]);$b=$q->fetch();
if(!$b){http_response_code(404);exit('Rezervimi nuk u gjet.');}
$s=$pdo->prepare('SELECT * FROM rental_inspections WHERE booking_id=?');$s->execute([$id]);$d=$s->fetch()?:[];
$err='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['csrf'],$_POST['csrf']??'')){http_response_code(403);exit('Kërkesë e pavlefshme. Rifresko faqen.');}
 $type=$_POST['type']??'';
 if(!in_array($type,['pickup','return'],true)){http_response_code(400);exit('Lloj kontrolli i pavlefshëm.');}
 $km=trim((string)($_POST['km']??''));$fuel=trim((string)($_POST['fuel']??''));$condition=trim((string)($_POST['condition']??''));$equipment=trim((string)($_POST['equipment']??''));$notes=trim((string)($_POST['notes']??''));
 if($km!=='' && (!ctype_digit($km)|| (int)$km<0))$err='Kilometrazha duhet të jetë numër pozitiv.';
 if(!$err){
  $cols=$type==='pickup'?['pickup_km','pickup_fuel','pickup_condition','pickup_equipment','pickup_notes','pickup_checked_at']:['return_km','return_fuel','return_condition','return_equipment','return_notes','return_checked_at'];
  $sql="INSERT INTO rental_inspections(booking_id,".implode(',',$cols).") VALUES(?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE ".$cols[0]."=VALUES(".$cols[0]."),".$cols[1]."=VALUES(".$cols[1]."),".$cols[2]."=VALUES(".$cols[2]."),".$cols[3]."=VALUES(".$cols[3]."),".$cols[4]."=VALUES(".$cols[4]."),".$cols[5]."=NOW()";
  $pdo->prepare($sql)->execute([$id,$km===''?null:(int)$km,$fuel?:null,$condition?:null,$equipment?:null,$notes?:null]);
  header('Location: inspection.php?id='.$id.'&saved='.$type);exit;
 }
}
$s->execute([$id]);$d=$s->fetch()?:[];
function field($d,$key){return h($d[$key]??'');}
?><!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pranimi dhe kthimi – ALBERTI</title><style>
*{box-sizing:border-box}body{margin:0;padding:24px;background:#f2f5f8;color:#172536;font:14px Arial,sans-serif}.wrap{max-width:1100px;margin:auto}.head,.card{background:white;border:1px solid #e2e8ef;border-radius:13px;padding:22px;margin-bottom:17px}.head{background:#14263c;color:#fff;border-bottom:4px solid #d9a441}.head h1{margin:0 0 8px}.head p{margin:4px 0;color:#d5dfeb}.cols{display:grid;grid-template-columns:1fr 1fr;gap:17px}.card h2{margin:0 0 16px;color:#172b43}.card label{display:block;font-weight:bold;margin:12px 0 5px}.card input,.card select,.card textarea{width:100%;padding:11px;border:1px solid #d5dde6;border-radius:7px;font:inherit}.card textarea{min-height:80px;resize:vertical}.btn{display:inline-block;border:0;border-radius:7px;background:#d9a441;color:#172536;padding:11px 16px;font-weight:bold;text-decoration:none;cursor:pointer;margin-top:14px}.muted{color:#718096;font-size:12px;line-height:1.5}.notice{background:#e8f5ec;color:#256642;padding:12px;border-radius:7px;margin:12px 0}.error{background:#fff0e8;color:#963e20;padding:12px;border-radius:7px;margin:12px 0}.state{padding:10px;background:#f3f6fa;border-radius:7px;margin:10px 0;line-height:1.6}.actions{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px}@media(max-width:760px){body{padding:12px}.cols{grid-template-columns:1fr}}
@media print{body{background:white;padding:0}.actions,.btn{display:none}.head,.card{break-inside:avoid;box-shadow:none}}
</style></head><body><main class="wrap"><header class="head"><h1>Kontrolli i veturës – RENT A CAR ALBERTI</h1><p>Rezervimi #<?=h($id)?> · <?=h($b['customer_name'])?> · <?=h($b['phone'])?></p><p><?=h($b['vehicle'])?> · <?=h($b['plate_number']??'')?> · <?=h($b['start_date'])?> deri <?=h($b['end_date'])?></p></header>
<div class="actions"><a class="btn" href="index.php?admin=bookings">← Rezervimet</a><a class="btn" href="contract.php?id=<?=$id?>" target="_blank">Hap kontratën</a><button class="btn" onclick="window.print()">Printo raportin</button></div>
<?php if(isset($_GET['saved'])):?><div class="notice">Kontrolli i <?=h($_GET['saved']==='pickup'?'marrjes':'kthimit')?> u ruajt me sukses.</div><?php endif;?><?php if($err):?><div class="error"><?=h($err)?></div><?php endif;?>
<div class="cols">
<section class="card"><h2>1. Pranimi / dorëzimi i veturës</h2><div class="state"><b>Statusi:</b> <?=!empty($d['pickup_checked_at'])?'Kontrolli u ruajt më '.h($d['pickup_checked_at']):'Ende nuk është plotësuar'?></div><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="type" value="pickup"><label>Kilometrazha në dorëzim</label><input type="number" min="0" name="km" value="<?=field($d,'pickup_km')?>"><label>Niveli i karburantit</label><select name="fuel"><option value="">Zgjidh</option><?php foreach(['Rezervë','1/4','1/2','3/4','Plot'] as $x):?><option <?=($d['pickup_fuel']??'')===$x?'selected':''?>><?=h($x)?></option><?php endforeach;?></select><label>Gjendja / dëmtimet ekzistuese</label><textarea name="condition" placeholder="Shëno gërvishtjet, dëmtimet, xhamat, gomat..."><?=field($d,'pickup_condition')?></textarea><label>Pajisjet e dorëzuara</label><textarea name="equipment" placeholder="Dokumentet, çelësat, jeleku, trekëndëshi..."><?=field($d,'pickup_equipment')?></textarea><label>Vërejtje shtesë</label><textarea name="notes"><?=field($d,'pickup_notes')?></textarea><button class="btn">Ruaj pranimin</button></form></section>
<section class="card"><h2>2. Kthimi i veturës</h2><div class="state"><b>Statusi:</b> <?=!empty($d['return_checked_at'])?'Kontrolli u ruajt më '.h($d['return_checked_at']):'Ende nuk është plotësuar'?></div><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="type" value="return"><label>Kilometrazha në kthim</label><input type="number" min="0" name="km" value="<?=field($d,'return_km')?>"><label>Niveli i karburantit</label><select name="fuel"><option value="">Zgjidh</option><?php foreach(['Rezervë','1/4','1/2','3/4','Plot'] as $x):?><option <?=($d['return_fuel']??'')===$x?'selected':''?>><?=h($x)?></option><?php endforeach;?></select><label>Gjendja / dëmtimet pas kthimit</label><textarea name="condition" placeholder="Shëno dëmtimet e reja, pastërtinë dhe gjendjen..."><?=field($d,'return_condition')?></textarea><label>Pajisjet e kthyera</label><textarea name="equipment"><?=field($d,'return_equipment')?></textarea><label>Vërejtje shtesë</label><textarea name="notes"><?=field($d,'return_notes')?></textarea><button class="btn">Ruaj kthimin</button></form></section></div>
<p class="muted">Këshillë: plotësoje kontrollin në praninë e klientit dhe ruaj fotografi të gjendjes së veturës veçmas. Ky modul regjistron të dhënat dhe kohën e kontrollit; nuk ndryshon automatikisht statusin e rezervimit ose pagesat.</p></main></body></html>