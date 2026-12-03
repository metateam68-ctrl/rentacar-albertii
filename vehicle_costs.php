<?php
declare(strict_types=1);
session_start();
if(empty($_SESSION['admin_id'])){http_response_code(403);exit('Vetëm administratori mund të përdorë këtë modul.');}
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
require_once __DIR__.'/audit_helper.php';
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
if(empty($_SESSION['csrf_vehicle_cost']))$_SESSION['csrf_vehicle_cost']=bin2hex(random_bytes(32));
$pdo->exec("CREATE TABLE IF NOT EXISTS vehicle_cost_entries(
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 vehicle_id INT NOT NULL,
 entry_date DATE NOT NULL,
 category VARCHAR(40) NOT NULL,
 description VARCHAR(255) NOT NULL,
 amount DECIMAL(12,2) NOT NULL DEFAULT 0,
 supplier VARCHAR(160) NULL,
 reference_no VARCHAR(100) NULL,
 notes TEXT NULL,
 created_by INT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_vce_vehicle_date(vehicle_id,entry_date),
 INDEX idx_vce_category(category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$categories=['purchase'=>'Blerja e veturës','service'=>'Servisi dhe mirëmbajtja','insurance'=>'Sigurimi','registration'=>'Regjistrimi dhe kontrolli teknik','tires'=>'Gomat','damage'=>'Dëmtimet','cleaning'=>'Pastrimi','tax'=>'Taksa dhe tarifa','other'=>'Tjetër'];
$msg='';$err='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['csrf_vehicle_cost'],(string)($_POST['csrf']??''))){http_response_code(403);exit('Sesioni skadoi. Rifresko faqen.');}
 try{
  $action=(string)($_POST['action']??'');
  if($action==='save'){
   $id=(int)($_POST['id']??0);$vehicle=(int)($_POST['vehicle_id']??0);$date=(string)($_POST['entry_date']??'');$cat=(string)($_POST['category']??'');$desc=trim((string)($_POST['description']??''));$amount=(float)($_POST['amount']??0);
   if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!isset($categories[$cat])||$desc===''||$amount<=0)throw new RuntimeException('Plotëso datën, kategorinë, përshkrimin dhe shumën pozitive.');
   $v=$pdo->prepare('SELECT id FROM vehicles WHERE id=?');$v->execute([$vehicle]);if(!$v->fetchColumn())throw new RuntimeException('Zgjidh një veturë valide.');
   $data=[$vehicle,$date,$cat,$desc,$amount,trim((string)($_POST['supplier']??'')),trim((string)($_POST['reference_no']??'')),trim((string)($_POST['notes']??''))];
   if($id){$data[]=$id;$pdo->prepare('UPDATE vehicle_cost_entries SET vehicle_id=?,entry_date=?,category=?,description=?,amount=?,supplier=?,reference_no=?,notes=? WHERE id=?')->execute($data);$msg='Shpenzimi u përditësua.';}
   else{$data[]=(int)$_SESSION['admin_id'];$pdo->prepare('INSERT INTO vehicle_cost_entries(vehicle_id,entry_date,category,description,amount,supplier,reference_no,notes,created_by) VALUES(?,?,?,?,?,?,?,?,?)')->execute($data);$msg='Shpenzimi u regjistrua.';}
   alberti_audit_init($pdo);alberti_audit($pdo,$id?'Përditësim kostoje të veturës':'Regjistrim kostoje të veturës','Vetura #'.$vehicle.' · '.$categories[$cat].' · €'.number_format($amount,2));
  }elseif($action==='delete'){
   $id=(int)($_POST['id']??0);$pdo->prepare('DELETE FROM vehicle_cost_entries WHERE id=?')->execute([$id]);alberti_audit_init($pdo);alberti_audit($pdo,'Fshirje kostoje të veturës','Regjistrimi #'.$id);$msg='Regjistrimi u fshi.';
  }
 }catch(Throwable $e){$err=$e->getMessage();}
}
$vehicles=$pdo->query('SELECT id,name,plate_number,daily_price,available FROM vehicles ORDER BY name')->fetchAll();
$selected=(int)($_GET['vehicle_id']??0);$edit=null;
if(isset($_GET['edit'])){$q=$pdo->prepare('SELECT * FROM vehicle_cost_entries WHERE id=?');$q->execute([(int)$_GET['edit']]);$edit=$q->fetch()?:null;if($edit)$selected=(int)$edit['vehicle_id'];}
$where=$selected?' WHERE e.vehicle_id=?':'';
$sql="SELECT e.*,v.name vehicle_name,v.plate_number FROM vehicle_cost_entries e JOIN vehicles v ON v.id=e.vehicle_id".$where." ORDER BY e.entry_date DESC,e.id DESC LIMIT 500";
$q=$pdo->prepare($sql);$q->execute($selected?[$selected]:[]);$entries=$q->fetchAll();
$summarySql="SELECT v.id,v.name,v.plate_number,COALESCE(cost.total_cost,0) total_cost,COALESCE(inc.total_income,0) total_income,COALESCE(cost.entries,0) entries FROM vehicles v LEFT JOIN (SELECT vehicle_id,SUM(amount) total_cost,COUNT(*) entries FROM vehicle_cost_entries GROUP BY vehicle_id) cost ON cost.vehicle_id=v.id LEFT JOIN (SELECT b.vehicle_id,SUM(p.amount) total_income FROM bookings b JOIN payments p ON p.booking_id=b.id GROUP BY b.vehicle_id) inc ON inc.vehicle_id=v.id ORDER BY (COALESCE(inc.total_income,0)-COALESCE(cost.total_cost,0)) DESC";
$summary=$pdo->query($summarySql)->fetchAll();
$totalCost=array_sum(array_map(fn($r)=>(float)$r['total_cost'],$summary));$totalIncome=array_sum(array_map(fn($r)=>(float)$r['total_income'],$summary));
$editValues=$edit?:['entry_date'=>date('Y-m-d'),'category'=>'service','description'=>'','amount'=>'','supplier'=>'','reference_no'=>'','notes'=>''];
?><!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Dosja financiare e flotës – ALBERTI</title><style>
*{box-sizing:border-box}body{margin:0;background:#f2f5f8;color:#172b42;font:14px Arial,sans-serif}.wrap{max-width:1250px;margin:24px auto;padding:0 16px}.hero,.panel,.metric{background:#fff;border:1px solid #e1e7ed;border-radius:13px;padding:18px;margin-bottom:15px}.hero{background:#14263c;color:#fff;border-bottom:4px solid #d9a441}.hero h1{margin:0 0 7px}.hero p{color:#d5deea}.btn,button{display:inline-block;border:0;border-radius:7px;background:#d9a441;color:#172b42;padding:10px 13px;text-decoration:none;font-weight:bold;cursor:pointer}.btn.dark{background:#e9eef3}.grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}.metric small{color:#6b7b8e}.metric b{display:block;font-size:25px;margin-top:7px}.formgrid{display:grid;grid-template-columns:repeat(3,1fr);gap:11px}.formgrid label{display:block;font-weight:bold;font-size:12px;color:#586a7d;margin-bottom:5px}.formgrid input,.formgrid select,.formgrid textarea{width:100%;padding:10px;border:1px solid #ccd5df;border-radius:7px;font:inherit}.formgrid textarea{min-height:70px}.wide{grid-column:1/-1}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:760px}th,td{text-align:left;padding:11px;border-bottom:1px solid #edf0f3;vertical-align:top}th{background:#f6f8fa}.muted{color:#718096;font-size:12px}.alert{padding:12px;border-radius:8px;background:#fff1e9;color:#8a3b17}.success{padding:12px;border-radius:8px;background:#eaf7ef;color:#23613d}.filters{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px}.filters select{padding:9px;border:1px solid #ccd5df;border-radius:7px}.actions{display:flex;gap:6px;align-items:center}.actions form{display:inline}.small{padding:7px 9px;font-size:12px}.negative{color:#a33}.positive{color:#23734a}@media(max-width:760px){.grid,.formgrid{grid-template-columns:1fr}.wrap{margin:12px auto;padding:0 10px}}
</style></head><body><main class="wrap">
<header class="hero"><img src="https://raw.githubusercontent.com/metateam68-ctrl/rentacar-albertii/main/assets/alberti-logo.svg" alt="ALBERTI" style="width:205px;max-width:65%;margin-bottom:10px"><h1>DOSJA FINANCIARE E FLOTËS</h1><p>Shiko investimin, shpenzimet dhe pagesat e regjistruara për secilën veturë.</p><a class="btn dark" href="index.php?admin=1">← Paneli kryesor</a> <a class="btn dark" href="fleet_performance.php">Performanca e flotës</a></header>
<?php if($err):?><p class="alert"><?=h($err)?></p><?php endif;?><?php if($msg):?><p class="success"><?=h($msg)?></p><?php endif;?>
<section class="grid"><div class="metric"><small>Të hyra nga pagesat e regjistruara</small><b>€<?=number_format($totalIncome,2)?></b></div><div class="metric"><small>Kosto të regjistruara në këtë modul</small><b>€<?=number_format($totalCost,2)?></b></div><div class="metric"><small>Diferenca orientuese</small><b class="<?=$totalIncome-$totalCost>=0?'positive':'negative'?>">€<?=number_format($totalIncome-$totalCost,2)?></b></div></section>
<section class="panel"><h2 style="margin-top:0">Regjistro investim ose shpenzim</h2><form method="post" class="formgrid"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf_vehicle_cost'])?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=h($edit['id']??0)?>">
<div><label>Vetura *</label><select name="vehicle_id" required><option value="">Zgjedh veturën</option><?php foreach($vehicles as $v):?><option value="<?=$v['id']?>" <?=($selected===(int)$v['id'])?'selected':''?>><?=h($v['name'].' · '.$v['plate_number'])?></option><?php endforeach;?></select></div>
<div><label>Data *</label><input type="date" name="entry_date" value="<?=h($editValues['entry_date'])?>" required></div>
<div><label>Kategoria *</label><select name="category"><?php foreach($categories as $k=>$label):?><option value="<?=h($k)?>" <?=($editValues['category']===$k)?'selected':''?>><?=h($label)?></option><?php endforeach;?></select></div>
<div><label>Përshkrimi *</label><input name="description" value="<?=h($editValues['description'])?>" placeholder="p.sh. Ndërrim vaji 5W30" required></div>
<div><label>Shuma (€) *</label><input type="number" name="amount" min=".01" step=".01" value="<?=h($editValues['amount'])?>" required></div>
<div><label>Furnitori / servisi</label><input name="supplier" value="<?=h($editValues['supplier'])?>" placeholder="Emri i servisit ose kompanisë"></div>
<div><label>Nr. faturës / referencës</label><input name="reference_no" value="<?=h($editValues['reference_no'])?>"></div>
<div class="wide"><label>Shënime</label><textarea name="notes"><?=h($editValues['notes'])?></textarea></div>
<div class="wide"><button><?= $edit?'Ruaj ndryshimet':'＋ Regjistro shpenzimin'?></button><?php if($edit):?> <a class="btn" href="vehicle_costs.php?vehicle_id=<?=$selected?>">Anulo</a><?php endif;?></div></form><p class="muted">Për blerjen fillestare të veturës, regjistroje si “Blerja e veturës”. Çdo faturë regjistroje vetëm një herë.</p></section>
<section class="panel"><h2 style="margin-top:0">Përmbledhja sipas veturës</h2><div class="tablewrap"><table><thead><tr><th>Vetura</th><th>Pagesa të regjistruara</th><th>Kosto të regjistruara</th><th>Diferenca orientuese</th><th>Regjistrime</th><th></th></tr></thead><tbody><?php foreach($summary as $r):$diff=(float)$r['total_income']-(float)$r['total_cost'];?><tr><td><b><?=h($r['name'])?></b><br><span class="muted"><?=h($r['plate_number'])?></span></td><td>€<?=number_format((float)$r['total_income'],2)?></td><td>€<?=number_format((float)$r['total_cost'],2)?></td><td class="<?=$diff>=0?'positive':'negative'?>"><b>€<?=number_format($diff,2)?></b></td><td><?=number_format((int)$r['entries'])?></td><td><a class="btn small" href="vehicle_costs.php?vehicle_id=<?=$r['id']?>">Hap dosjen</a> <a class="btn small" href="vehicle_dossier.php?id=<?=$r['id']?>">Dosja e veturës</a></td></tr><?php endforeach;?></tbody></table></div></section>
<section class="panel"><h2 style="margin-top:0">Regjistri i kostove</h2><form class="filters" method="get"><select name="vehicle_id"><option value="0">Të gjitha veturat</option><?php foreach($vehicles as $v):?><option value="<?=$v['id']?>" <?=$selected===(int)$v['id']?'selected':''?>><?=h($v['name'].' · '.$v['plate_number'])?></option><?php endforeach;?></select><button class="small">Filtro</button></form><div class="tablewrap"><table><thead><tr><th>Data</th><th>Vetura</th><th>Kategoria</th><th>Përshkrimi</th><th>Furnitori / fatura</th><th>Shuma</th><th>Veprime</th></tr></thead><tbody><?php if(!$entries):?><tr><td colspan="7">Nuk ka kosto të regjistruara.</td></tr><?php endif;?><?php foreach($entries as $r):?><tr><td><?=h(date('d.m.Y',strtotime($r['entry_date'])))?></td><td><?=h($r['vehicle_name'].' · '.$r['plate_number'])?></td><td><?=h($categories[$r['category']]??$r['category'])?></td><td><b><?=h($r['description'])?></b><?php if($r['notes']):?><br><span class="muted"><?=h($r['notes'])?></span><?php endif;?></td><td><?=h($r['supplier'])?><br><span class="muted"><?=h($r['reference_no'])?></span></td><td><b>€<?=number_format((float)$r['amount'],2)?></b></td><td><div class="actions"><a class="btn small" href="vehicle_costs.php?edit=<?=$r['id']?>">Edito</a><form method="post" onsubmit="return confirm('Ta fshijmë këtë regjistrim?')"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf_vehicle_cost'])?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="small">Fshi</button></form></div></td></tr><?php endforeach;?></tbody></table></div><p class="muted">Diferenca është llogaritje orientuese: pagesat e regjistruara minus kostot e futura në këtë modul. Nuk përfshin automatikisht amortizimin, taksat, kostot e papaguara ose shpenzimet e regjistruara në module të tjera, për të shmangur numërimin e dyfishtë.</p></section></main></body></html>