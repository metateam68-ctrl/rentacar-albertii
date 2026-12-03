<?php
declare(strict_types=1);
session_start();
if(empty($_SESSION['admin_id'])){http_response_code(403);exit('Vetëm administratori mund të përdorë kontrollin e veturës.');}
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
$error='';$saved=$_GET['saved']??'';
try{
 // No foreign key dependency: works with existing cPanel databases regardless of their table engine.
 $pdo->exec("CREATE TABLE IF NOT EXISTS rental_inspections(
  id INT AUTO_INCREMENT PRIMARY KEY,booking_id INT NOT NULL UNIQUE,
  pickup_km INT NULL,pickup_fuel VARCHAR(30) NULL,pickup_condition TEXT NULL,pickup_equipment TEXT NULL,pickup_notes TEXT NULL,pickup_checked_at DATETIME NULL,
  return_km INT NULL,return_fuel VARCHAR(30) NULL,return_condition TEXT NULL,return_equipment TEXT NULL,return_notes TEXT NULL,return_checked_at DATETIME NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_rental_inspections_booking(booking_id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $id=(int)($_GET['id']??$_POST['booking_id']??0);
 if($id<1)throw new RuntimeException('Mungon numri i rezervimit. Hape kontrollin nga një rezervim ekzistues.');
 $q=$pdo->prepare('SELECT b.*,v.name AS vehicle,v.plate_number FROM bookings b LEFT JOIN vehicles v ON v.id=b.vehicle_id WHERE b.id=?');$q->execute([$id]);$b=$q->fetch();
 if(!$b)throw new RuntimeException('Rezervimi #'.(int)$id.' nuk u gjet. Kontrollo nëse rezervimi ekziston.');
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!hash_equals($_SESSION['csrf'],(string)($_POST['csrf']??'')))throw new RuntimeException('Sesioni skadoi. Rifresko faqen dhe provo përsëri.');
  $type=(string)($_POST['type']??'');
  if(!in_array($type,['pickup','return'],true))throw new RuntimeException('Lloji i kontrollit nuk është valid.');
  $km=trim((string)($_POST['km']??''));$fuel=trim((string)($_POST['fuel']??''));$condition=trim((string)($_POST['condition']??''));$equipment=trim((string)($_POST['equipment']??''));$notes=trim((string)($_POST['notes']??''));
  if($km!==''&&(!ctype_digit($km)||(int)$km<0))throw new RuntimeException('Kilometrazha duhet të jetë numër i plotë pozitiv.');
  $allowedFuel=['','Rezervë','1/4','1/2','3/4','Plot'];
  if(!in_array($fuel,$allowedFuel,true))throw new RuntimeException('Niveli i karburantit nuk është valid.');
  if($type==='return' && $km!==''){
   $check=$pdo->prepare('SELECT pickup_km FROM rental_inspections WHERE booking_id=?');$check->execute([$id]);$pickupKm=$check->fetchColumn();
   if($pickupKm!==false && $pickupKm!==null && (int)$km<(int)$pickupKm)throw new RuntimeException('Kilometrazha në kthim nuk mund të jetë më e vogël se kilometrazha në dorëzim ('.(int)$pickupKm.' km).');
  }
  $prefix=$type==='pickup'?'pickup_':'return_';
  $sql="INSERT INTO rental_inspections(booking_id,{$prefix}km,{$prefix}fuel,{$prefix}condition,{$prefix}equipment,{$prefix}notes,{$prefix}checked_at)
   VALUES(?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE {$prefix}km=VALUES({$prefix}km),{$prefix}fuel=VALUES({$prefix}fuel),{$prefix}condition=VALUES({$prefix}condition),{$prefix}equipment=VALUES({$prefix}equipment),{$prefix}notes=VALUES({$prefix}notes),{$prefix}checked_at=NOW()";
  $pdo->prepare($sql)->execute([$id,$km===''?null:(int)$km,$fuel?:null,$condition?:null,$equipment?:null,$notes?:null]);
  header('Location: inspection.php?id='.$id.'&saved='.$type);exit;
 }
 $s=$pdo->prepare('SELECT * FROM rental_inspections WHERE booking_id=?');$s->execute([$id]);$d=$s->fetch()?:[];
}catch(Throwable $ex){$error=$ex->getMessage();$id=(int)($_GET['id']??$_POST['booking_id']??0);$b=$b??null;$d=$d??[];}
function field(array $d,string $key):string{return h($d[$key]??'');}
?><!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Pranimi dhe kthimi – ALBERTI</title><style>
*{box-sizing:border-box}body{margin:0;padding:24px;background:#f2f5f8;color:#172536;font:14px Arial,sans-serif}.wrap{max-width:1100px;margin:auto}.head,.card{background:white;border:1px solid #e2e8ef;border-radius:13px;padding:22px;margin-bottom:17px}.head{background:#14263c;color:#fff;border-bottom:4px solid #d9a441}.head h1{margin:0 0 8px}.head p{margin:4px 0;color:#d5dfeb}.cols{display:grid;grid-template-columns:1fr 1fr;gap:17px}.card h2{margin:0 0 16px;color:#172b43}.card label{display:block;font-weight:bold;margin:12px 0 5px}.card input,.card select,.card textarea{width:100%;padding:11px;border:1px solid #d5dde6;border-radius:7px;font:inherit}.card textarea{min-height:80px;resize:vertical}.btn{display:inline-block;border:0;border-radius:7px;background:#d9a441;color:#172536;padding:11px 16px;font-weight:bold;text-decoration:none;cursor:pointer;margin-top:14px}.muted{color:#718096;font-size:12px;line-height:1.5}.notice{background:#e8f5ec;color:#256642;padding:12px;border-radius:7px;margin:12px 0}.error{background:#fff0e8;color:#963e20;padding:12px;border-radius:7px;margin:12px 0;overflow-wrap:anywhere}.state{padding:10px;background:#f3f6fa;border-radius:7px;margin:10px 0;line-height:1.6}.actions{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px}@media(max-width:760px){body{padding:12px}.cols{grid-template-columns:1fr}}@media print{body{background:white;padding:0}.actions,.btn{display:none}.head,.card{break-inside:avoid;box-shadow:none}}
</style></head><body><main class="wrap"><header class="head"><img class="brand-logo" style="width:245px;margin-bottom:12px" src="https://raw.githubusercontent.com/metateam68-ctrl/rentacar-albertii/main/assets/alberti-logo.svg" alt="PREMIUM RENT ALBERTI"><h1>Kontrolli i veturës – RENT A CAR ALBERTI</h1><?php if($b):?><p>Rezervimi #<?=h($id)?> · <?=h($b['customer_name'])?> · <?=h($b['phone'])?></p><p><?=h($b['vehicle']??'—')?> · <?=h($b['plate_number']??'')?> · <?=h($b['start_date'])?> deri <?=h($b['end_date'])?></p><?php else:?><p>Kontrolli i pranimit dhe kthimit të veturës</p><?php endif;?></header>
<div class="actions"><a class="btn" href="index.php?admin=bookings">← Rezervimet</a><?php if($b):?><a class="btn" href="contract.php?id=<?=$id?>" target="_blank">Hap kontratën</a><button class="btn" onclick="window.print()">Printo raportin</button><?php endif;?></div>
<?php if($error):?><div class="error"><b>Nuk u hap / ruajt kontrolli:</b> <?=h($error)?></div><?php endif;?>
<?php if($b):?><?php if($saved==='pickup'||$saved==='return'):?><div class="notice">Kontrolli i <?=h($saved==='pickup'?'pranimit':'kthimit')?> u ruajt me sukses.</div><?php endif;?>
<?php if(!empty($d['pickup_checked_at'])&&!empty($d['return_checked_at'])):$driven=($d['pickup_km']!==null&&$d['return_km']!==null)?max(0,(int)$d['return_km']-(int)$d['pickup_km']):null;?><section class="card"><h2>3. Krahasimi i pranimit me kthimin</h2><div class="state"><b>Kilometra të përshkuara:</b> <?=$driven!==null?number_format($driven).' km':'Nuk janë plotësuar të dy kilometrazhat'?><br><b>Karburanti në dorëzim:</b> <?=h($d['pickup_fuel']??'—')?> · <b>Në kthim:</b> <?=h($d['return_fuel']??'—')?></div><div class="cols"><div><b>Gjendja në dorëzim</b><p><?=nl2br(h($d['pickup_condition']??'—'))?></p></div><div><b>Gjendja në kthim</b><p><?=nl2br(h($d['return_condition']??'—'))?></p></div></div></section><?php endif;?>
<div class="cols">
<section class="card"><h2>1. Pranimi / dorëzimi i veturës</h2><div class="state"><b>Statusi:</b> <?=!empty($d['pickup_checked_at'])?'U ruajt më '.h($d['pickup_checked_at']):'Ende nuk është plotësuar'?></div><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="booking_id" value="<?=$id?>"><input type="hidden" name="type" value="pickup"><label>Kilometrazha në dorëzim</label><input type="number" min="0" step="1" name="km" value="<?=field($d,'pickup_km')?>"><label>Niveli i karburantit</label><select name="fuel"><option value="">Zgjidh</option><?php foreach(['Rezervë','1/4','1/2','3/4','Plot'] as $x):?><option value="<?=h($x)?>" <?=($d['pickup_fuel']??'')===$x?'selected':''?>><?=h($x)?></option><?php endforeach;?></select><label>Gjendja / dëmtimet ekzistuese</label><textarea name="condition" placeholder="Shëno gërvishtjet, dëmtimet, xhamat, gomat..."><?=field($d,'pickup_condition')?></textarea><label>Pajisjet e dorëzuara</label><textarea name="equipment" placeholder="Dokumentet, çelësat, jeleku, trekëndëshi..."><?=field($d,'pickup_equipment')?></textarea><label>Vërejtje shtesë</label><textarea name="notes"><?=field($d,'pickup_notes')?></textarea><button class="btn">Ruaj pranimin</button></form></section>
<section class="card"><h2>2. Kthimi i veturës</h2><div class="state"><b>Statusi:</b> <?=!empty($d['return_checked_at'])?'U ruajt më '.h($d['return_checked_at']):'Ende nuk është plotësuar'?></div><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="booking_id" value="<?=$id?>"><input type="hidden" name="type" value="return"><label>Kilometrazha në kthim</label><input type="number" min="0" step="1" name="km" value="<?=field($d,'return_km')?>"><label>Niveli i karburantit</label><select name="fuel"><option value="">Zgjidh</option><?php foreach(['Rezervë','1/4','1/2','3/4','Plot'] as $x):?><option value="<?=h($x)?>" <?=($d['return_fuel']??'')===$x?'selected':''?>><?=h($x)?></option><?php endforeach;?></select><label>Gjendja / dëmtimet pas kthimit</label><textarea name="condition" placeholder="Shëno dëmtimet e reja, pastërtinë dhe gjendjen..."><?=field($d,'return_condition')?></textarea><label>Pajisjet e kthyera</label><textarea name="equipment"><?=field($d,'return_equipment')?></textarea><label>Vërejtje shtesë</label><textarea name="notes"><?=field($d,'return_notes')?></textarea><button class="btn">Ruaj kthimin</button></form></section></div><p class="muted">Plotësoje kontrollin në praninë e klientit. Ky modul ruan të dhënat dhe kohën e kontrollit; nuk ndryshon vetë statusin e rezervimit ose pagesat.</p><?php endif;?></main></body></html>