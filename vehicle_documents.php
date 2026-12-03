<?php
declare(strict_types=1);
session_start();
if(empty($_SESSION['admin_id'])){http_response_code(403);exit('Vetëm stafi i autorizuar mund të vazhdojë.');}
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE IF NOT EXISTS vehicle_documents (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 vehicle_id INT NOT NULL,
 document_type VARCHAR(80) NOT NULL,
 document_number VARCHAR(120) NULL,
 provider VARCHAR(160) NULL,
 issue_date DATE NULL,
 expiry_date DATE NOT NULL,
 cost DECIMAL(10,2) NOT NULL DEFAULT 0,
 notes TEXT NULL,
 created_by INT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX(vehicle_id), INDEX(expiry_date), INDEX(document_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
if(empty($_SESSION['csrf_docs']))$_SESSION['csrf_docs']=bin2hex(random_bytes(32));
$msg='';$err='';
$types=['Sigurimi','Kontrolli teknik','Regjistrimi','Kartoni i gjelbër','Autorizimi','Tjetër'];
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['csrf_docs'],$_POST['csrf']??'')){http_response_code(403);exit('Kërkesë e pavlefshme. Rifresko faqen.');}
 try{
  $action=$_POST['action']??'';
  if($action==='save'){
   $id=(int)($_POST['id']??0);$vehicle=(int)($_POST['vehicle_id']??0);$type=trim($_POST['document_type']??'');$number=trim($_POST['document_number']??'');$provider=trim($_POST['provider']??'');$issue=($_POST['issue_date']??'')?:null;$expiry=$_POST['expiry_date']??'';$cost=(float)($_POST['cost']??0);$notes=trim($_POST['notes']??'');
   if($vehicle<1||!in_array($type,$types,true)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$expiry))throw new RuntimeException('Plotëso veturën, llojin dhe datën e skadimit.');
   if($issue!==null&&!preg_match('/^\d{4}-\d{2}-\d{2}$/',$issue))throw new RuntimeException('Data e lëshimit nuk është valide.');
   if($cost<0)throw new RuntimeException('Kostoja nuk mund të jetë negative.');
   $check=$pdo->prepare('SELECT id FROM vehicles WHERE id=?');$check->execute([$vehicle]);if(!$check->fetchColumn())throw new RuntimeException('Vetura nuk u gjet.');
   $data=[$vehicle,$type,$number,$provider,$issue,$expiry,$cost,$notes];
   if($id){$data[]=$id;$pdo->prepare('UPDATE vehicle_documents SET vehicle_id=?,document_type=?,document_number=?,provider=?,issue_date=?,expiry_date=?,cost=?,notes=? WHERE id=?')->execute($data);$msg='Dokumenti u përditësua.';}
   else{$data[]=(int)$_SESSION['admin_id'];$pdo->prepare('INSERT INTO vehicle_documents(vehicle_id,document_type,document_number,provider,issue_date,expiry_date,cost,notes,created_by) VALUES(?,?,?,?,?,?,?,?,?)')->execute($data);$msg='Dokumenti u regjistrua.';}
  }elseif($action==='delete'){
   $pdo->prepare('DELETE FROM vehicle_documents WHERE id=?')->execute([(int)($_POST['id']??0)]);$msg='Dokumenti u fshi.';
  }
 }catch(Throwable $e){$err=$e->getMessage();}
}
$vehicles=$pdo->query('SELECT id,name,plate_number FROM vehicles ORDER BY name')->fetchAll();
$edit=null;if(isset($_GET['edit'])){$q=$pdo->prepare('SELECT * FROM vehicle_documents WHERE id=?');$q->execute([(int)$_GET['edit']]);$edit=$q->fetch()?:null;}
$filter=$_GET['filter']??'all';$where='';if($filter==='expired')$where='WHERE d.expiry_date<CURDATE()';elseif($filter==='soon')$where='WHERE d.expiry_date>=CURDATE() AND d.expiry_date<=DATE_ADD(CURDATE(),INTERVAL 30 DAY)';
$sql='SELECT d.*,v.name vehicle_name,v.plate_number FROM vehicle_documents d JOIN vehicles v ON v.id=d.vehicle_id '.$where.' ORDER BY d.expiry_date ASC,d.id DESC';
$docs=$pdo->query($sql)->fetchAll();$total=(int)$pdo->query('SELECT COUNT(*) FROM vehicle_documents')->fetchColumn();$expired=(int)$pdo->query('SELECT COUNT(*) FROM vehicle_documents WHERE expiry_date<CURDATE()')->fetchColumn();$soon=(int)$pdo->query('SELECT COUNT(*) FROM vehicle_documents WHERE expiry_date>=CURDATE() AND expiry_date<=DATE_ADD(CURDATE(),INTERVAL 30 DAY)')->fetchColumn();
?><!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Dokumentet e flotës – ALBERTI</title><style>
*{box-sizing:border-box}body{margin:0;background:#f2f5f8;color:#172b42;font:14px Arial,sans-serif}.wrap{max-width:1180px;margin:24px auto;padding:0 15px}.hero,.panel,.metric{background:#fff;border:1px solid #e1e7ed;border-radius:12px;padding:18px;margin-bottom:14px}.hero{background:#14263c;color:#fff;border-bottom:4px solid #d9a441}.hero h1{margin:0 0 7px}.hero p{color:#d8e1ea;margin:0}.brand-logo{display:block;width:225px;max-width:100%;margin-bottom:10px}.actions{display:flex;gap:8px;flex-wrap:wrap;margin:14px 0}.btn,button{border:0;border-radius:7px;padding:10px 13px;background:#d9a441;color:#172b42;text-decoration:none;font-weight:bold;cursor:pointer}.btn.dark{background:#fff}.metrics{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}.metric b{display:block;font-size:26px;margin-top:5px}.grid{display:grid;grid-template-columns:repeat(2,1fr);gap:12px}.grid label{font-weight:bold}.grid input,.grid select,.grid textarea{display:block;width:100%;padding:10px;border:1px solid #cbd5df;border-radius:7px;margin-top:5px;font:inherit}.wide{grid-column:1/-1}.grid textarea{min-height:65px}.notice{padding:11px;border-radius:8px;background:#fff2df;color:#80500e;margin:12px 0}.ok{background:#e8f6ed;color:#276342}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:850px}th,td{text-align:left;padding:10px;border-bottom:1px solid #edf0f3;vertical-align:top}th{background:#f7f9fb}.expired{color:#b42318;font-weight:bold}.soon{color:#9a5b00;font-weight:bold}.valid{color:#26734b;font-weight:bold}.muted{color:#718096;font-size:12px}.inline{display:inline}.inline button{padding:6px 8px;font-size:12px}.tabs{display:flex;gap:8px;flex-wrap:wrap}.tabs a{padding:8px 11px;border-radius:7px;background:#eef2f6;color:#172b42;text-decoration:none}.tabs a.active{background:#14263c;color:white}@media(max-width:700px){.metrics,.grid{grid-template-columns:1fr}.wrap{margin:12px auto;padding:0 10px}.hero,.panel{padding:14px}.wide{grid-column:auto}}
</style></head><body><main class="wrap">
<header class="hero"><img class="brand-logo" src="https://raw.githubusercontent.com/metateam68-ctrl/rentacar-albertii/main/assets/alberti-logo.svg" alt="PREMIUM RENT ALBERTI"><h1>DOKUMENTET E FLOTËS</h1><p>Regjistro afatet e sigurimit, kontrollit teknik, regjistrimit dhe dokumenteve të tjera të secilës veturë.</p><div class="actions"><a class="btn dark" href="index.php?admin=1">← Paneli kryesor</a><a class="btn" href="fleet_alerts.php">Alarmet e flotës</a><a class="btn dark" href="service_planner.php">Plani i servisit</a></div></header>
<section class="metrics"><div class="metric">Dokumente të regjistruara<b><?=$total?></b></div><div class="metric">Të skaduara<b class="expired"><?=$expired?></b></div><div class="metric">Skadojnë brenda 30 ditëve<b class="soon"><?=$soon?></b></div></section>
<?php if($msg):?><p class="notice ok"><?=h($msg)?></p><?php endif;?><?php if($err):?><p class="notice"><?=h($err)?></p><?php endif;?>
<section class="panel"><h2 style="margin-top:0"><?=$edit?'Përditëso dokumentin':'＋ Regjistro dokument të ri'?></h2><form method="post" class="grid"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf_docs'])?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=h($edit['id']??0)?>"><label>Vetura<select name="vehicle_id" required><option value="">Zgjidh veturën</option><?php foreach($vehicles as $v):?><option value="<?=$v['id']?>" <?=((int)($edit['vehicle_id']??0)===(int)$v['id'])?'selected':''?>><?=h($v['name'].' · '.($v['plate_number']??''))?></option><?php endforeach;?></select></label><label>Lloji i dokumentit<select name="document_type" required><?php foreach($types as $t):?><option <?=($edit['document_type']??'')===$t?'selected':''?>><?=h($t)?></option><?php endforeach;?></select></label><label>Numri i dokumentit / policës<input name="document_number" value="<?=h($edit['document_number']??'')?>"></label><label>Kompania / institucioni<input name="provider" value="<?=h($edit['provider']??'')?>"></label><label>Data e lëshimit<input type="date" name="issue_date" value="<?=h($edit['issue_date']??'')?>"></label><label>Data e skadimit<input type="date" name="expiry_date" required value="<?=h($edit['expiry_date']??'')?>"></label><label>Kosto (€)<input type="number" name="cost" min="0" step=".01" value="<?=h($edit['cost']??'0')?>"></label><label class="wide">Shënime<textarea name="notes"><?=h($edit['notes']??'')?></textarea></label><div class="wide"><button>Ruaj dokumentin</button> <?php if($edit):?><a class="btn" href="vehicle_documents.php">Anulo</a><?php endif;?></div></form><p class="muted">Këtu regjistrohen afatet dhe të dhënat e dokumenteve; ngarkimi i kopjeve PDF/fotografi dhe njoftimet automatike janë hapa të veçantë.</p></section>
<section class="panel"><h2 style="margin-top:0">Regjistri dhe alarmet</h2><nav class="tabs"><a class="<?=$filter==='all'?'active':''?>" href="?filter=all">Të gjitha</a><a class="<?=$filter==='expired'?'active':''?>" href="?filter=expired">Të skaduara</a><a class="<?=$filter==='soon'?'active':''?>" href="?filter=soon">30 ditët e ardhshme</a></nav><div class="tablewrap"><table><tr><th>Vetura</th><th>Dokumenti</th><th>Numri / kompania</th><th>Lëshuar</th><th>Skadon</th><th>Kosto</th><th>Statusi</th><th>Veprime</th></tr><?php if(!$docs):?><tr><td colspan="8">Nuk ka dokumente në këtë listë.</td></tr><?php endif;?><?php foreach($docs as $d):$days=(int)floor((strtotime($d['expiry_date'])-strtotime(date('Y-m-d')))/86400);$status=$days<0?'E SKADUAR':($days<=30?'Skadon së shpejti':'Në rregull');?><tr><td><b><?=h($d['vehicle_name'])?></b><br><?=h($d['plate_number']??'')?></td><td><?=h($d['document_type'])?></td><td><?=h($d['document_number']?:'—')?><br><?=h($d['provider']?:'—')?></td><td><?=h($d['issue_date']?:'—')?></td><td><?=h($d['expiry_date'])?></td><td>€<?=number_format((float)$d['cost'],2)?></td><td class="<?=$days<0?'expired':($days<=30?'soon':'valid')?>"><?=h($status)?><?php if($days>=0):?><br><small><?=$days?> ditë</small><?php endif;?></td><td><a href="?edit=<?=$d['id']?>">Edito</a> <form method="post" class="inline" onsubmit="return confirm('Ta fshijmë këtë dokument?')"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf_docs'])?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$d['id']?>"><button>Fshij</button></form></td></tr><?php endforeach;?></table></div></section></main></body></html>