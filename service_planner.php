<?php
declare(strict_types=1);
session_start();
if(empty($_SESSION['admin_id'])){http_response_code(403);exit('Vetëm stafi i autorizuar.');}
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE IF NOT EXISTS vehicle_service_plans (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 vehicle_id INT NOT NULL,
 service_name VARCHAR(150) NOT NULL,
 current_mileage INT NOT NULL DEFAULT 0,
 due_mileage INT NULL,
 due_date DATE NULL,
 estimated_cost DECIMAL(10,2) NOT NULL DEFAULT 0,
 notes TEXT NULL,
 status ENUM('planned','in_progress','completed','cancelled') NOT NULL DEFAULT 'planned',
 completed_at DATETIME NULL,
 completed_mileage INT NULL,
 created_by INT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX(vehicle_id,status), INDEX(due_date), INDEX(due_mileage)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
if(empty($_SESSION['csrf_service']))$_SESSION['csrf_service']=bin2hex(random_bytes(32));
$msg='';$err='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['csrf_service'],$_POST['csrf']??'')){http_response_code(403);exit('Kërkesë e pavlefshme. Rifresko faqen.');}
 try{
  $action=$_POST['action']??'';
  if($action==='save'){
   $vehicle=(int)($_POST['vehicle_id']??0);$name=trim($_POST['service_name']??'');$current=max(0,(int)($_POST['current_mileage']??0));$dueMileage=($_POST['due_mileage']??'')!==''?(int)$_POST['due_mileage']:null;$dueDate=($_POST['due_date']??'')?:null;$cost=max(0,(float)($_POST['estimated_cost']??0));$notes=trim($_POST['notes']??'');
   if($vehicle<1||$name===''||($dueMileage===null&&$dueDate===null))throw new RuntimeException('Zgjidh veturën, emrin e servisit dhe cakto së paku kilometrat ose datën e ardhshme.');
   if($dueMileage!==null&&$dueMileage<$current)throw new RuntimeException('Kilometrat e servisit të ardhshëm nuk mund të jenë më të vegjël se kilometrat aktualë.');
   $q=$pdo->prepare("INSERT INTO vehicle_service_plans(vehicle_id,service_name,current_mileage,due_mileage,due_date,estimated_cost,notes,created_by) VALUES(?,?,?,?,?,?,?,?)");
   $q->execute([$vehicle,$name,$current,$dueMileage,$dueDate,$cost,$notes,(int)$_SESSION['admin_id']]);$msg='Plani i servisit u ruajt.';
  }elseif($action==='complete'){
   $id=(int)($_POST['id']??0);$km=max(0,(int)($_POST['completed_mileage']??0));$q=$pdo->prepare("UPDATE vehicle_service_plans SET status='completed',completed_at=NOW(),completed_mileage=? WHERE id=? AND status IN ('planned','in_progress')");$q->execute([$km?:null,$id]);if(!$q->rowCount())throw new RuntimeException('Plani nuk u gjet ose është përfunduar më parë.');$msg='Servisi u shënua si i përfunduar.';
  }elseif($action==='progress'){
   $q=$pdo->prepare("UPDATE vehicle_service_plans SET status='in_progress' WHERE id=? AND status='planned'");$q->execute([(int)$_POST['id']]);$msg='Statusi u ndryshua në proces.';
  }elseif($action==='cancel'){
   $q=$pdo->prepare("UPDATE vehicle_service_plans SET status='cancelled' WHERE id=? AND status IN ('planned','in_progress')");$q->execute([(int)$_POST['id']]);$msg='Plani u anulua.';
  }
 }catch(Throwable $e){$err=$e->getMessage();}
}
$vehicles=$pdo->query('SELECT id,name,plate_number FROM vehicles ORDER BY name')->fetchAll();
$plans=$pdo->query("SELECT p.*,v.name AS vehicle_name,v.plate_number FROM vehicle_service_plans p JOIN vehicles v ON v.id=p.vehicle_id ORDER BY CASE p.status WHEN 'planned' THEN 0 WHEN 'in_progress' THEN 1 ELSE 2 END,COALESCE(p.due_date,'9999-12-31'),p.due_mileage")->fetchAll();
$today=date('Y-m-d');$active=array_filter($plans,fn($p)=>in_array($p['status'],['planned','in_progress'],true));$dateDue=0;foreach($active as $p){if($p['due_date']&&$p['due_date']<=$today)$dateDue++;}
?><!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Plani i servisit – ALBERTI</title><style>
*{box-sizing:border-box}body{margin:0;background:#f2f5f8;color:#182c43;font:14px Arial,sans-serif}.wrap{max-width:1150px;margin:24px auto;padding:0 15px}.hero,.panel{background:#fff;border:1px solid #e1e7ed;border-radius:12px;padding:20px;margin-bottom:15px}.hero{background:#14263c;color:#fff;border-bottom:4px solid #d9a441}.hero h1{margin:0 0 7px}.hero p{color:#d8e1ea;margin:0}.actions{display:flex;gap:9px;flex-wrap:wrap;margin-top:14px}.btn,button{border:0;display:inline-block;padding:10px 13px;border-radius:7px;background:#d9a441;color:#172b42;text-decoration:none;font-weight:bold;cursor:pointer}.btn.dark{background:#fff}.metrics{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}.metric{background:#fff;border:1px solid #e1e7ed;border-radius:10px;padding:15px}.metric b{display:block;font-size:25px;margin-top:5px}.formgrid{display:grid;grid-template-columns:repeat(2,1fr);gap:12px}.formgrid label{display:block;font-weight:bold}.formgrid input,.formgrid select,.formgrid textarea{width:100%;margin-top:5px;padding:10px;border:1px solid #cbd5df;border-radius:7px;font:inherit}.formgrid textarea{min-height:75px}.wide{grid-column:1/-1}.alert{padding:12px;border-radius:8px;background:#fff2df;color:#80500e;margin-bottom:12px}.success{background:#e8f6ed;color:#276342}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:800px}th,td{text-align:left;padding:10px;border-bottom:1px solid #edf0f3}th{background:#f7f9fb}.pill{font-weight:bold}.due{color:#ad4b20}.good{color:#26734b}.muted{font-size:12px;color:#748296;line-height:1.5}.inline{display:inline-flex;gap:5px;align-items:center}.inline input{width:100px;padding:7px;border:1px solid #ccd5df;border-radius:6px}.small{padding:7px 9px;font-size:12px;background:#14263c;color:white}.cancel{background:#f5e9e7;color:#8b3528}@media(max-width:700px){.metrics,.formgrid{grid-template-columns:1fr}.wrap{margin:12px auto;padding:0 10px}.hero,.panel{padding:15px}}
</style></head><body><main class="wrap"><header class="hero"><img class="brand-logo" style="width:225px;margin-bottom:10px" src="assets/alberti-logo.svg" alt="PREMIUM RENT ALBERTI"><h1>ALBERTI · PLANI I SERVISIT</h1><p>Planifiko serviset sipas kilometrave dhe datave, përcill statusin dhe shpenzimet e pritshme.</p><div class="actions"><a class="btn dark" href="index.php?admin=1">← Paneli kryesor</a><a class="btn" href="fleet_alerts.php">Alarmet e flotës</a><a class="btn dark" href="manage.php?tab=fleet">Regjistro servis të kryer</a></div></header>
<?php if($msg):?><p class="alert success"><?=h($msg)?></p><?php endif;?><?php if($err):?><p class="alert"><?=h($err)?></p><?php endif;?>
<section class="metrics"><div class="metric">Plane aktive<b><?=count($active)?></b></div><div class="metric">Afate sipas datës që kanë ardhur<b><?=h($dateDue)?></b></div><div class="metric">Plane të përfunduara<b><?=count(array_filter($plans,fn($p)=>$p['status']==='completed'))?></b></div></section>
<section class="panel"><h2 style="margin-top:0">＋ Planifiko servis të ri</h2><form method="post" class="formgrid"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf_service'])?>"><input type="hidden" name="action" value="save"><label>Vetura<select name="vehicle_id" required><option value="">Zgjidh veturën</option><?php foreach($vehicles as $v):?><option value="<?=$v['id']?>"><?=h($v['name'].' · '.($v['plate_number']??''))?></option><?php endforeach;?></select></label><label>Lloji i servisit<input name="service_name" required placeholder="p.sh. Vaj + filtra, goma, frena"></label><label>Kilometrazha aktuale<input name="current_mileage" type="number" min="0" value="0" required></label><label>Servisi në kilometrazhën<input name="due_mileage" type="number" min="0" placeholder="p.sh. 150000"></label><label>Data e ardhshme<input name="due_date" type="date"></label><label>Kosto e parashikuar (€)<input name="estimated_cost" type="number" min="0" step=".01" value="0"></label><label class="wide">Shënime<textarea name="notes" placeholder="Pjesët, servisi, vërejtje..."></textarea></label><div class="wide"><button>Ruaj planin e servisit</button></div></form><p class="muted">Duhet të caktohet së paku një afat: kilometrazha ose data. Kilometrat aktualë plotësohen manualisht nga stafi.</p></section>
<section class="panel"><h2 style="margin-top:0">Plani dhe historiku i serviseve</h2><?php if(!$plans):?><p>Nuk ka plane servisi ende. Krijo planin e parë më sipër.</p><?php else:?><div class="tablewrap"><table><tr><th>Vetura</th><th>Servisi</th><th>Km aktuale / afati</th><th>Data e afatit</th><th>Kosto e pritshme</th><th>Statusi</th><th>Veprimet</th></tr><?php foreach($plans as $p):$late=$p['status']!=='completed'&&$p['status']!=='cancelled'&&$p['due_date']&&$p['due_date']<$today;?><tr><td><b><?=h($p['vehicle_name'])?></b><br><?=h($p['plate_number']??'')?></td><td><?=h($p['service_name'])?><br><small><?=h($p['notes'])?></small></td><td><?=number_format((int)$p['current_mileage'])?> km<br><?= $p['due_mileage']? 'Afati: '.number_format((int)$p['due_mileage']).' km':'—' ?></td><td class="<?=$late?'due':''?>"><?=h($p['due_date']?:'Pa datë')?><br><?=$late?'<b>AFATI KA KALUAR</b>':''?></td><td>€<?=number_format((float)$p['estimated_cost'],2)?></td><td class="pill"><?=h(['planned'=>'Planifikuar','in_progress'=>'Në proces','completed'=>'Përfunduar','cancelled'=>'Anuluar'][$p['status']]??$p['status'])?></td><td><?php if(in_array($p['status'],['planned','in_progress'],true)):?><form method="post" class="inline"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf_service'])?>"><input type="hidden" name="id" value="<?=$p['id']?>"><input type="number" name="completed_mileage" min="0" placeholder="Km përfund." aria-label="Kilometrazha kur përfundon"><button class="small" name="action" value="complete">Përfundo</button></form><?php if($p['status']==='planned'):?><form method="post" class="inline"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf_service'])?>"><input type="hidden" name="id" value="<?=$p['id']?>"><button class="small" name="action" value="progress">Në proces</button></form><?php endif;?><form method="post" class="inline"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf_service'])?>"><input type="hidden" name="id" value="<?=$p['id']?>"><button class="small cancel" name="action" value="cancel" onclick="return confirm('Të anulohet ky plan?')">Anulo</button></form><?php else:?><small><?=h($p['completed_at']??'')?></small><?php endif;?></td></tr><?php endforeach;?></table></div><?php endif;?></section>
<p class="muted">Ky modul mban planifikimin dhe historikun e afateve. Nuk lexon automatikisht kilometrat nga vetura dhe nuk dërgon ende njoftime WhatsApp/SMS. Për shpenzimin real, regjistro faturën edhe te “Servisi & dëmet”.</p></main></body></html>