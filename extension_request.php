<?php
declare(strict_types=1);
session_start();
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function admin_user():bool{return !empty($_SESSION['admin_id']);}
$pdo->exec("CREATE TABLE IF NOT EXISTS rental_extension_requests (
 id INT AUTO_INCREMENT PRIMARY KEY,
 booking_id INT NOT NULL,
 requested_end_date DATE NOT NULL,
 customer_note TEXT NULL,
 status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
 admin_note TEXT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 reviewed_at DATETIME NULL,
 INDEX(status), INDEX(booking_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$_SESSION['extension_csrf']??=bin2hex(random_bytes(32));
$csrf=$_SESSION['extension_csrf'];$error='';$success='';$booking=null;$requests=[];
function findBooking(PDO $pdo,string $no,string $phone):?array{
 if(!ctype_digit($no)|| (int)$no<1)return null;
 $q=$pdo->prepare("SELECT b.id,b.customer_name,b.phone,b.start_date,b.end_date,b.status,v.name vehicle,v.plate_number FROM bookings b LEFT JOIN vehicles v ON v.id=b.vehicle_id WHERE b.id=? AND REPLACE(REPLACE(REPLACE(b.phone,' ',''),'-',''),'+','')=REPLACE(REPLACE(REPLACE(?,' ',''),'-',''),'+','') LIMIT 1");
 $q->execute([(int)$no,preg_replace('/\s+/','',trim($phone))]);return $q->fetch()?:null;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!hash_equals($csrf,(string)($_POST['csrf']??'')))throw new RuntimeException('Sesioni skadoi. Rifresko faqen.');
  $action=(string)($_POST['action']??'');
  if($action==='request'){
   $no=trim((string)($_POST['booking_no']??''));$phone=trim((string)($_POST['phone']??''));$booking=findBooking($pdo,$no,$phone);
   if(!$booking)throw new RuntimeException('Nuk u gjet rezervim me këto të dhëna.');
   if(!in_array($booking['status'],['confirmed','ready','active'],true))throw new RuntimeException('Kërkesa për zgjatje mund të bëhet vetëm për rezervime të konfirmuara ose aktive.');
   $newDate=(string)($_POST['requested_end_date']??'');$dt=DateTime::createFromFormat('Y-m-d',$newDate);
   if(!$dt||$dt->format('Y-m-d')!==$newDate||$newDate<=$booking['end_date'])throw new RuntimeException('Data e re duhet të jetë pas datës aktuale të kthimit.');
   $pending=$pdo->prepare("SELECT COUNT(*) FROM rental_extension_requests WHERE booking_id=? AND status='pending'");$pending->execute([$booking['id']]);
   if((int)$pending->fetchColumn()>0)throw new RuntimeException('Ekziston tashmë një kërkesë në pritje për këtë rezervim.');
   $ins=$pdo->prepare("INSERT INTO rental_extension_requests(booking_id,requested_end_date,customer_note) VALUES(?,?,?)");
   $ins->execute([$booking['id'],$newDate,trim((string)($_POST['note']??''))]);
   $success='Kërkesa u dërgua me sukses. Zgjatja nuk është konfirmuar ende; ekipi ynë do t’ju kontaktojë.';
   $booking=findBooking($pdo,$no,$phone);
  }elseif($action==='review'&&admin_user()){
   $id=(int)($_POST['request_id']??0);$decision=(string)($_POST['decision']??'');$note=trim((string)($_POST['admin_note']??''));
   if(!in_array($decision,['approved','rejected'],true))throw new RuntimeException('Vendim i pavlefshëm.');
   $pdo->beginTransaction();
   $q=$pdo->prepare("SELECT r.*,b.vehicle_id,b.end_date current_end,b.status booking_status FROM rental_extension_requests r JOIN bookings b ON b.id=r.booking_id WHERE r.id=? FOR UPDATE");$q->execute([$id]);$r=$q->fetch();
   if(!$r||$r['status']!=='pending')throw new RuntimeException('Kjo kërkesë është shqyrtuar më herët ose nuk ekziston.');
   if($decision==='approved'){
    if(!in_array($r['booking_status'],['confirmed','ready','active'],true))throw new RuntimeException('Rezervimi nuk është më në gjendje për zgjatje.');
    if($r['requested_end_date']<=$r['current_end'])throw new RuntimeException('Data e kërkuar nuk është më pas datës aktuale.');
    $busy=$pdo->prepare("SELECT COUNT(*) FROM bookings WHERE vehicle_id=? AND id<>? AND status IN ('pending','confirmed','ready','active','return_inspection') AND start_date < ? AND end_date > ?");
    $busy->execute([$r['vehicle_id'],$r['booking_id'],$r['requested_end_date'],$r['current_end']]);
    if((int)$busy->fetchColumn()>0)throw new RuntimeException('Nuk mund të pranohet: vetura ka rezervim tjetër në periudhën e zgjatjes.');
    $pdo->prepare('UPDATE bookings SET end_date=? WHERE id=?')->execute([$r['requested_end_date'],$r['booking_id']]);
   }
   $pdo->prepare('UPDATE rental_extension_requests SET status=?,admin_note=?,reviewed_at=NOW() WHERE id=?')->execute([$decision,$note,$id]);
   $pdo->commit();header('Location: extension_request.php?admin=1&done='.$decision);exit;
  }else{throw new RuntimeException('Kërkesë e pavlefshme.');}
 }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();$error=$ex->getMessage();}
}
$isAdmin=isset($_GET['admin'])&&admin_user();
if($isAdmin){
 $requests=$pdo->query("SELECT r.*,b.customer_name,b.phone,b.start_date,b.end_date,b.vehicle_id,v.name vehicle,v.plate_number FROM rental_extension_requests r JOIN bookings b ON b.id=r.booking_id LEFT JOIN vehicles v ON v.id=b.vehicle_id ORDER BY FIELD(r.status,'pending','approved','rejected'),r.created_at DESC LIMIT 250")->fetchAll();
 if(isset($_GET['done']))$success=$_GET['done']==='approved'?'Zgjatja u pranua dhe data e kthimit u përditësua.':'Kërkesa u refuzua.';
}
?><!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $isAdmin?'Kërkesat për zgjatje':'Zgjat qiranë – ALBERTI' ?></title><style>
*{box-sizing:border-box}body{margin:0;background:#eef2f6;color:#172b42;font:15px Arial,sans-serif}.wrap{max-width:1100px;margin:28px auto;padding:0 16px}.card{background:#fff;border:1px solid #dfe5ec;border-radius:14px;padding:23px;margin-bottom:16px;box-shadow:0 8px 25px #14263c0b}.hero{background:#14263c;color:white;border-bottom:5px solid #d9a441}.logo{width:220px;max-width:100%;margin-bottom:12px}.hero p{color:#dce4ed}.btn{display:inline-block;background:#d9a441;color:#172536;border:0;border-radius:8px;padding:12px 17px;font-weight:bold;text-decoration:none;cursor:pointer}.grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.field label{display:block;font-weight:bold;font-size:13px;margin-bottom:6px}.field input,.field textarea{width:100%;padding:12px;border:1px solid #cbd5df;border-radius:8px;font:inherit}.field textarea{min-height:75px}.muted{color:#697789;font-size:13px}.error{background:#fff0ed;color:#a32e20;padding:12px;border-radius:8px}.success{background:#eaf7ef;color:#17633b;padding:12px;border-radius:8px}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:850px}th,td{text-align:left;padding:11px 9px;border-bottom:1px solid #edf0f4;vertical-align:top}th{font-size:12px;color:#657487}.pill{display:inline-block;border-radius:20px;padding:6px 9px;background:#edf2f7;font-size:12px;font-weight:bold}.pending{background:#fff4dc;color:#885a08}.approved{background:#e5f5eb;color:#17633b}.rejected{background:#ffeded;color:#a32e20}.inline{display:flex;gap:7px;align-items:center;flex-wrap:wrap}.inline input{max-width:160px;padding:8px;border:1px solid #cbd5df;border-radius:6px}.reject{background:#e8edf2;color:#26394d}@media(max-width:600px){.grid{grid-template-columns:1fr}.wrap{margin:12px auto}.card{padding:17px}}
</style></head><body><main class="wrap"><section class="card hero"><img class="logo" src="https://raw.githubusercontent.com/metateam68-ctrl/rentacar-albertii/main/assets/alberti-logo.svg" alt="RENT A CAR ALBERTI"><h1><?= $isAdmin?'Kërkesat për zgjatjen e qirasë':'Kërko zgjatjen e qirasë' ?></h1><p><?= $isAdmin?'Shqyrto kërkesat e klientëve dhe pranoji vetëm kur vetura është e lirë.':'Nëse dëshiron ta mbash veturën edhe disa ditë, dërgo kërkesën online.' ?></p><a class="btn" style="background:white;color:#172b42" href="index.php<?= $isAdmin?'?admin=1':'' ?>">← <?= $isAdmin?'Paneli kryesor':'Faqja kryesore' ?></a></section>
<?php if($error):?><p class="error"><?=h($error)?></p><?php endif;?><?php if($success):?><p class="success"><?=h($success)?></p><?php endif;?>
<?php if($isAdmin):?><section class="card"><h2>Lista e kërkesave</h2><?php if(!$requests):?><p class="muted">Nuk ka kërkesa për zgjatje.</p><?php else:?><div class="tablewrap"><table><thead><tr><th>Rezervimi / klienti</th><th>Vetura</th><th>Data aktuale</th><th>Kërkon deri më</th><th>Shënimi i klientit</th><th>Statusi / veprimi</th></tr></thead><tbody><?php foreach($requests as $r):?><tr><td>#<?=h($r['booking_id'])?><br><b><?=h($r['customer_name'])?></b><br><?=h($r['phone'])?></td><td><?=h($r['vehicle']??'—')?> <?=h($r['plate_number']??'')?></td><td><?=h(date('d.m.Y',strtotime($r['end_date'])))?></td><td><b><?=h(date('d.m.Y',strtotime($r['requested_end_date'])))?></b></td><td><?=h($r['customer_note']?:'—')?></td><td><span class="pill <?=h($r['status'])?>"><?=h(['pending'=>'Në pritje','approved'=>'Pranuar','rejected'=>'Refuzuar'][$r['status']]??$r['status'])?></span><?php if($r['status']==='pending'):?><form method="post" style="margin-top:9px"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="review"><input type="hidden" name="request_id" value="<?=h($r['id'])?>"><input name="admin_note" placeholder="Shënim (opsional)" style="padding:8px;width:100%;margin-bottom:7px;border:1px solid #cbd5df;border-radius:6px"><div class="inline"><button class="btn" name="decision" value="approved">Prano</button><button class="btn reject" name="decision" value="rejected">Refuzo</button></div></form><?php elseif($r['admin_note']):?><p class="muted"><?=h($r['admin_note'])?></p><?php endif;?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
<?php else:?><section class="card"><h2>Të dhënat e rezervimit</h2><p class="muted">Shkruaj numrin e rezervimit dhe telefonin e përdorur gjatë rezervimit.</p><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="request"><div class="grid"><div class="field"><label>Numri i rezervimit</label><input name="booking_no" inputmode="numeric" placeholder="p.sh. 25" required></div><div class="field"><label>Numri i telefonit</label><input name="phone" type="tel" placeholder="+383..." required></div><div class="field"><label>Data e re e kthimit</label><input name="requested_end_date" type="date" required></div><div class="field"><label>Arsyeja / shënimi (opsional)</label><textarea name="note" maxlength="500" placeholder="Na shkruaj nëse ke ndonjë kërkesë të veçantë..."></textarea></div></div><p><button class="btn" type="submit">Dërgo kërkesën për zgjatje</button></p></form><p class="muted">Dërgimi i kërkesës nuk e zgjat automatikisht qiranë. Zgjatja vlen vetëm pasi ta konfirmojë RENT A CAR ALBERTI.</p></section><?php endif;?>
</main></body></html>