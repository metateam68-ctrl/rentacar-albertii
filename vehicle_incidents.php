<?php
declare(strict_types=1);
session_start();
if(empty($_SESSION['admin_id'])){http_response_code(403);exit('Vetëm administratori mund të përdorë këtë modul.');}
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
require_once __DIR__.'/audit_helper.php';
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
$pdo->exec("CREATE TABLE IF NOT EXISTS vehicle_incidents(
 id BIGINT AUTO_INCREMENT PRIMARY KEY, vehicle_id INT NOT NULL, booking_id INT NULL,
 incident_date DATE NOT NULL, incident_type VARCHAR(40) NOT NULL DEFAULT 'damage',
 customer_name VARCHAR(160) NOT NULL DEFAULT '', customer_phone VARCHAR(40) NOT NULL DEFAULT '',
 location VARCHAR(190) NOT NULL DEFAULT '', description TEXT NOT NULL,
 third_party VARCHAR(190) NOT NULL DEFAULT '', insurance_company VARCHAR(160) NOT NULL DEFAULT '',
 claim_number VARCHAR(100) NOT NULL DEFAULT '', estimated_cost DECIMAL(10,2) NOT NULL DEFAULT 0,
 actual_cost DECIMAL(10,2) NOT NULL DEFAULT 0, status VARCHAR(30) NOT NULL DEFAULT 'reported',
 resolution TEXT NULL, created_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_incident_vehicle(vehicle_id), INDEX idx_incident_date(incident_date), INDEX idx_incident_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$err='';$msg='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['csrf'],(string)($_POST['csrf']??''))){http_response_code(403);exit('Sesioni skadoi. Rifresko faqen.');}
 try{
  $action=(string)($_POST['action']??'');
  if($action==='create'){
   $vehicle=(int)($_POST['vehicle_id']??0);$booking=(int)($_POST['booking_id']??0);
   $type=(string)($_POST['incident_type']??'damage');$status=(string)($_POST['status']??'reported');
   if(!in_array($type,['accident','damage','theft','glass','other'],true)||!in_array($status,['reported','insurance','repair','resolved','closed'],true))throw new RuntimeException('Lloji ose statusi nuk është valid.');
   $v=$pdo->prepare('SELECT id FROM vehicles WHERE id=?');$v->execute([$vehicle]);if(!$v->fetch())throw new RuntimeException('Zgjidh një veturë valide.');
   if($booking){$b=$pdo->prepare('SELECT id FROM bookings WHERE id=? AND vehicle_id=?');$b->execute([$booking,$vehicle]);if(!$b->fetch())throw new RuntimeException('Rezervimi nuk i përket veturës së zgjedhur.');}
   $date=(string)($_POST['incident_date']??'');$desc=trim((string)($_POST['description']??''));
   if(!$date||!$desc)throw new RuntimeException('Data dhe përshkrimi janë të detyrueshme.');
   $estimated=max(0,(float)($_POST['estimated_cost']??0));$actual=max(0,(float)($_POST['actual_cost']??0));
   $q=$pdo->prepare("INSERT INTO vehicle_incidents(vehicle_id,booking_id,incident_date,incident_type,customer_name,customer_phone,location,description,third_party,insurance_company,claim_number,estimated_cost,actual_cost,status,resolution,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
   $q->execute([$vehicle,$booking?:null,$date,$type,trim((string)($_POST['customer_name']??'')),trim((string)($_POST['customer_phone']??'')),trim((string)($_POST['location']??'')),$desc,trim((string)($_POST['third_party']??'')),trim((string)($_POST['insurance_company']??'')),trim((string)($_POST['claim_number']??'')),$estimated,$actual,$status,trim((string)($_POST['resolution']??'')),(int)$_SESSION['admin_id']]);
   $id=(int)$pdo->lastInsertId();alberti_audit_init($pdo);alberti_audit($pdo,'Regjistrim incidenti të veturës','Incident #'.$id.' · Vetura #'.$vehicle.' · '.number_format($estimated,2).' EUR');$msg='Incidenti u regjistrua me sukses.';
  }elseif($action==='update'){
   $id=(int)($_POST['id']??0);$status=(string)($_POST['status']??'reported');
   if(!in_array($status,['reported','insurance','repair','resolved','closed'],true))throw new RuntimeException('Statusi nuk është valid.');
   $q=$pdo->prepare('UPDATE vehicle_incidents SET status=?,insurance_company=?,claim_number=?,estimated_cost=?,actual_cost=?,resolution=? WHERE id=?');
   $q->execute([$status,trim((string)($_POST['insurance_company']??'')),trim((string)($_POST['claim_number']??'')),max(0,(float)($_POST['estimated_cost']??0)),max(0,(float)($_POST['actual_cost']??0)),trim((string)($_POST['resolution']??'')),$id]);
   alberti_audit_init($pdo);alberti_audit($pdo,'Përditësim incidenti','Incident #'.$id.' · Statusi: '.$status);$msg='Incidenti u përditësua.';
  }
 }catch(Throwable $e){$err=$e->getMessage();}
}
$vehicles=$pdo->query('SELECT id,name,plate_number FROM vehicles ORDER BY name')->fetchAll();
$filter=(string)($_GET['status']??'all');$allowed=['all','reported','insurance','repair','resolved','closed'];if(!in_array($filter,$allowed,true))$filter='all';
$where=$filter==='all'?'':' WHERE i.status=?';
$sql="SELECT i.*,v.name AS vehicle_name,v.plate_number FROM vehicle_incidents i LEFT JOIN vehicles v ON v.id=i.vehicle_id".$where." ORDER BY CASE i.status WHEN 'reported' THEN 1 WHEN 'insurance' THEN 2 WHEN 'repair' THEN 3 WHEN 'resolved' THEN 4 ELSE 5 END,i.incident_date DESC,i.id DESC LIMIT 300";
$q=$pdo->prepare($sql);$q->execute($filter==='all'?[]:[$filter]);$rows=$q->fetchAll();
$stats=$pdo->query("SELECT COUNT(*) total,SUM(status NOT IN ('resolved','closed')) open_count,COALESCE(SUM(estimated_cost),0) estimated,COALESCE(SUM(actual_cost),0) actual FROM vehicle_incidents")->fetch();
$labels=['reported'=>'I raportuar','insurance'=>'Te sigurimi','repair'=>'Në riparim','resolved'=>'I zgjidhur','closed'=>'Mbyllur'];
$types=['accident'=>'Aksident','damage'=>'Dëmtim','theft'=>'Vjedhje','glass'=>'Xham','other'=>'Tjetër'];
?><!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Incidentet e flotës – ALBERTI</title><style>
*{box-sizing:border-box}body{margin:0;background:#f2f5f8;color:#172b42;font:14px Arial,sans-serif}.wrap{max-width:1250px;margin:24px auto;padding:0 16px}.hero,.panel,.metric{background:#fff;border:1px solid #e1e7ed;border-radius:13px;padding:18px;margin-bottom:15px}.hero{background:#14263c;color:#fff;border-bottom:4px solid #d9a441}.hero h1{margin:0 0 7px}.hero p{color:#d5deea}.btn,button{display:inline-block;border:0;border-radius:7px;background:#d9a441;color:#172b42;padding:10px 13px;text-decoration:none;font-weight:bold;cursor:pointer}.btn.dark{background:#e9eef3}.grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px}.metric small{color:#6b7b8e}.metric b{display:block;font-size:25px;margin-top:7px}.formgrid{display:grid;grid-template-columns:repeat(3,1fr);gap:11px}.formgrid label{display:block;font-weight:bold;font-size:12px;color:#586a7d;margin-bottom:5px}.formgrid input,.formgrid select,.formgrid textarea{width:100%;padding:10px;border:1px solid #ccd5df;border-radius:7px;font:inherit}.formgrid textarea{min-height:76px;resize:vertical}.wide{grid-column:1/-1}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:850px}th,td{text-align:left;padding:11px;border-bottom:1px solid #edf0f3;vertical-align:top}th{background:#f6f8fa}.pill{display:inline-block;border-radius:20px;padding:5px 9px;background:#eef2f6;font-size:12px;font-weight:bold}.alert{padding:12px;border-radius:8px;background:#fff1e9;color:#8a3b17}.success{padding:12px;border-radius:8px;background:#eaf7ef;color:#23613d}.muted{color:#718096;font-size:12px}.filters{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px}.filters a{padding:8px 11px;border-radius:20px;background:#edf1f5;color:#30445b;text-decoration:none}.filters a.active{background:#172b42;color:#fff}.edit{min-width:230px}.edit input,.edit select,.edit textarea{width:100%;padding:7px;margin:3px 0;border:1px solid #ccd5df;border-radius:6px}@media(max-width:760px){.grid{grid-template-columns:1fr 1fr}.formgrid{grid-template-columns:1fr}.wrap{margin:12px auto;padding:0 10px}}@media(max-width:420px){.grid{grid-template-columns:1fr}}
</style></head><body><main class="wrap">
<header class="hero"><img src="https://raw.githubusercontent.com/metateam68-ctrl/rentacar-albertii/main/assets/alberti-logo.svg" alt="ALBERTI" style="width:210px;max-width:65%;margin-bottom:10px"><h1>QENDRA E INCIDENTEVE TË FLOTËS</h1><p>Aksidente, dëmtime, raste sigurimi dhe shpenzime riparimi — të gjitha në një vend.</p><a class="btn dark" href="index.php?admin=1">← Paneli kryesor</a></header>
<?php if($err):?><p class="alert"><?=h($err)?></p><?php endif;?><?php if($msg):?><p class="success"><?=h($msg)?></p><?php endif;?>
<section class="grid"><div class="metric"><small>Incidente gjithsej</small><b><?=number_format((int)$stats['total'])?></b></div><div class="metric"><small>Raste të hapura</small><b><?=number_format((int)$stats['open_count'])?></b></div><div class="metric"><small>Kosto e parashikuar</small><b>€<?=number_format((float)$stats['estimated'],2)?></b></div><div class="metric"><small>Kosto reale e regjistruar</small><b>€<?=number_format((float)$stats['actual'],2)?></b></div></section>
<section class="panel"><h2 style="margin-top:0">＋ Regjistro incident të ri</h2><form method="post" class="formgrid"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="action" value="create">
<div><label>Vetura *</label><select name="vehicle_id" required><option value="">Zgjedh veturën</option><?php foreach($vehicles as $v):?><option value="<?=$v['id']?>"><?=h($v['name'].' · '.$v['plate_number'])?></option><?php endforeach;?></select></div>
<div><label>Nr. rezervimit (opsionale)</label><input type="number" name="booking_id" min="1" placeholder="p.sh. 125"></div>
<div><label>Data e incidentit *</label><input type="date" name="incident_date" value="<?=date('Y-m-d')?>" required></div>
<div><label>Lloji</label><select name="incident_type"><?php foreach($types as $k=>$v):?><option value="<?=h($k)?>"><?=h($v)?></option><?php endforeach;?></select></div>
<div><label>Statusi fillestar</label><select name="status"><?php foreach($labels as $k=>$v):?><option value="<?=h($k)?>"><?=h($v)?></option><?php endforeach;?></select></div>
<div><label>Lokacioni</label><input name="location" placeholder="Ku ndodhi?"></div>
<div><label>Emri i klientit</label><input name="customer_name"></div>
<div><label>Telefoni i klientit</label><input name="customer_phone"></div>
<div><label>Personi/pala e tretë</label><input name="third_party"></div>
<div class="wide"><label>Përshkrimi i ngjarjes *</label><textarea name="description" required placeholder="Përshkruaj çfarë ndodhi, dëmet dhe rrethanat..."></textarea></div>
<div><label>Kompania e sigurimit</label><input name="insurance_company"></div>
<div><label>Numri i rastit të sigurimit</label><input name="claim_number"></div>
<div><label>Kosto e parashikuar (€)</label><input type="number" name="estimated_cost" min="0" step="0.01" value="0"></div>
<div><label>Kosto reale (€)</label><input type="number" name="actual_cost" min="0" step="0.01" value="0"></div>
<div class="wide"><label>Rezolucioni / çfarë duhet bërë</label><textarea name="resolution" placeholder="Hapat e radhës, përgjegjësi, marrëveshja me sigurimin..."></textarea></div>
<div class="wide"><button>Ruaj incidentin</button></div></form></section>
<section class="panel"><h2 style="margin-top:0">Regjistri i incidenteve</h2><nav class="filters"><?php foreach($allowed as $f):?><a class="<?=$filter===$f?'active':''?>" href="?status=<?=h($f)?>"><?=h($f==='all'?'Të gjitha':$labels[$f])?></a><?php endforeach;?></nav>
<div class="tablewrap"><table><thead><tr><th>Data / Nr.</th><th>Vetura</th><th>Rasti</th><th>Përshkrimi</th><th>Klienti</th><th>Statusi</th><th>Kostot</th><th>Përditëso</th></tr></thead><tbody>
<?php if(!$rows):?><tr><td colspan="8">Nuk ka incidente të regjistruara në këtë filtër.</td></tr><?php endif;?>
<?php foreach($rows as $r):?><tr><td><b><?=h(date('d.m.Y',strtotime($r['incident_date'])))?></b><br><span class="muted">#<?=$r['id']?></span><?php if($r['booking_id']):?><br><a href="contract.php?id=<?=$r['booking_id']?>">Rezervimi #<?=$r['booking_id']?></a><?php endif;?></td><td><b><?=h($r['vehicle_name']??'Vetura')?></b><br><?=h($r['plate_number']??'')?></td><td><?=h($types[$r['incident_type']]??$r['incident_type'])?><br><span class="muted"><?=h($r['location'])?></span></td><td><?=nl2br(h($r['description']))?><?php if($r['insurance_company']||$r['claim_number']):?><br><span class="muted">Sigurimi: <?=h($r['insurance_company'])?> · <?=h($r['claim_number'])?></span><?php endif;?></td><td><?=h($r['customer_name'])?><br><span class="muted"><?=h($r['customer_phone'])?></span></td><td><span class="pill"><?=h($labels[$r['status']]??$r['status'])?></span></td><td>Parashikuar: €<?=number_format((float)$r['estimated_cost'],2)?><br>Reale: €<?=number_format((float)$r['actual_cost'],2)?></td><td><form class="edit" method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?=$r['id']?>"><select name="status"><?php foreach($labels as $k=>$v):?><option value="<?=h($k)?>" <?=$r['status']===$k?'selected':''?>><?=h($v)?></option><?php endforeach;?></select><input name="insurance_company" placeholder="Sigurimi" value="<?=h($r['insurance_company'])?>"><input name="claim_number" placeholder="Nr. rasti" value="<?=h($r['claim_number'])?>"><input type="number" min="0" step=".01" name="estimated_cost" placeholder="Parashikimi" value="<?=h($r['estimated_cost'])?>"><input type="number" min="0" step=".01" name="actual_cost" placeholder="Kosto reale" value="<?=h($r['actual_cost'])?>"><textarea name="resolution" placeholder="Përfundimi / shënime"><?=h($r['resolution'])?></textarea><button>Ruaj ndryshimet</button></form></td></tr><?php endforeach;?>
</tbody></table></div><p class="muted">Ky regjistër është evidencë e brendshme. Për çdo rast, ruaji veçmas dokumentet origjinale, fotografitë dhe komunikimet me sigurimin.</p></section></main></body></html>