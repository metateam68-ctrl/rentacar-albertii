<?php
declare(strict_types=1);
session_start();
if(empty($_SESSION['admin_id'])){http_response_code(403);exit('Vetëm administratori mund të hapë këtë modul.');}
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
require_once __DIR__.'/audit_helper.php';alberti_audit_init($pdo);
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function csrf():string{if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));return $_SESSION['csrf'];}
function verify():void{if(!hash_equals($_SESSION['csrf']??'',$_POST['csrf']??'')){http_response_code(403);exit('Kërkesë e pavlefshme. Rifresko faqen.');}}
$pdo->exec("CREATE TABLE IF NOT EXISTS admin_tasks(
 id INT AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(190) NOT NULL,
 description TEXT NULL,
 category ENUM('operations','customer','vehicle','finance','documents','other') NOT NULL DEFAULT 'other',
 priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
 status ENUM('open','in_progress','done','cancelled') NOT NULL DEFAULT 'open',
 due_date DATE NULL,
 assigned_to INT NULL,
 created_by INT NULL,
 completed_at DATETIME NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX(status,due_date), INDEX(assigned_to)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$employees=[];$hasEmployees=false;
try{$pdo->query('SELECT id,full_name FROM employees LIMIT 1');$hasEmployees=true;$employees=$pdo->query('SELECT id,full_name FROM employees ORDER BY full_name')->fetchAll();}catch(Throwable $e){}
$msg='';$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify();$action=$_POST['action']??'';
 try{
  if($action==='save'){
   $id=(int)($_POST['id']??0);$title=trim((string)($_POST['title']??''));$description=trim((string)($_POST['description']??''));$category=(string)($_POST['category']??'other');$priority=(string)($_POST['priority']??'normal');$status=(string)($_POST['status']??'open');$due=trim((string)($_POST['due_date']??''));$assigned=(int)($_POST['assigned_to']??0);
   if($title==='')throw new RuntimeException('Shëno titullin e detyrës.');
   if(!in_array($category,['operations','customer','vehicle','finance','documents','other'],true))$category='other';
   if(!in_array($priority,['low','normal','high','urgent'],true))$priority='normal';
   if(!in_array($status,['open','in_progress','done','cancelled'],true))$status='open';
   if($due!==''&&!preg_match('/^\d{4}-\d{2}-\d{2}$/',$due))throw new RuntimeException('Data e përfundimit nuk është valide.');
   if(!$hasEmployees)$assigned=0;
   if($assigned && !in_array($assigned,array_map('intval',array_column($employees,'id')),true))$assigned=0;
   if($id){$s=$pdo->prepare("UPDATE admin_tasks SET title=?,description=?,category=?,priority=?,status=?,due_date=?,assigned_to=?,completed_at=IF(?='done',COALESCE(completed_at,NOW()),NULL) WHERE id=?");$s->execute([$title,$description?:null,$category,$priority,$status,$due?:null,$assigned?:null,$status,$id]);alberti_audit($pdo,'Ndryshim detyre administrimi','Detyra #'.$id.' · '.$title);}
   else{$s=$pdo->prepare("INSERT INTO admin_tasks(title,description,category,priority,status,due_date,assigned_to,created_by,completed_at) VALUES(?,?,?,?,?,?,?,?,IF(?='done',NOW(),NULL))");$s->execute([$title,$description?:null,$category,$priority,$status,$due?:null,$assigned?:null,(int)$_SESSION['admin_id'],$status]);alberti_audit($pdo,'Krijim detyre administrimi',$title);}
   header('Location: task_manager.php');exit;
  }
  if($action==='status'){$id=(int)($_POST['id']??0);$status=(string)($_POST['status']??'open');if(!in_array($status,['open','in_progress','done','cancelled'],true))throw new RuntimeException('Status i pavlefshëm.');$s=$pdo->prepare("UPDATE admin_tasks SET status=?,completed_at=IF(?='done',COALESCE(completed_at,NOW()),NULL) WHERE id=?");$s->execute([$status,$status,$id]);alberti_audit($pdo,'Ndryshim statusi detyre','Detyra #'.$id.' → '.$status);header('Location: task_manager.php');exit;}
  if($action==='delete'){$id=(int)($_POST['id']??0);$pdo->prepare('DELETE FROM admin_tasks WHERE id=?')->execute([$id]);alberti_audit($pdo,'Fshirje detyre administrimi','Detyra #'.$id);header('Location: task_manager.php');exit;}
 }catch(Throwable $e){$error=$e instanceof RuntimeException?$e->getMessage():'Nuk u ruajt veprimi. Kontrollo të dhënat dhe provo përsëri.';}
}
$edit=null;if(isset($_GET['edit'])){$s=$pdo->prepare('SELECT * FROM admin_tasks WHERE id=?');$s->execute([(int)$_GET['edit']]);$edit=$s->fetch()?:null;}
$filter=(string)($_GET['status']??'active');$where='';if($filter==='active')$where="WHERE t.status IN ('open','in_progress')";elseif(in_array($filter,['open','in_progress','done','cancelled'],true))$where='WHERE t.status='.$pdo->quote($filter);
$sql="SELECT t.*".($hasEmployees?",e.full_name AS employee_name":"")." FROM admin_tasks t".($hasEmployees?" LEFT JOIN employees e ON e.id=t.assigned_to":" ")." $where ORDER BY FIELD(t.status,'open','in_progress','done','cancelled'),FIELD(t.priority,'urgent','high','normal','low'),(t.due_date IS NULL),t.due_date,t.id DESC LIMIT 300";
$tasks=$pdo->query($sql)->fetchAll();
$stats=$pdo->query("SELECT COUNT(*) total,SUM(status IN ('open','in_progress')) active,SUM(status='done') done,SUM(status IN ('open','in_progress') AND due_date<CURDATE()) overdue,SUM(status IN ('open','in_progress') AND due_date=CURDATE()) today FROM admin_tasks")->fetch();
$cats=['operations'=>'Punë të përditshme','customer'=>'Klientë','vehicle'=>'Vetura / Flota','finance'=>'Financa','documents'=>'Dokumente','other'=>'Tjetër'];
$priorities=['low'=>'E ulët','normal'=>'Normale','high'=>'E lartë','urgent'=>'Urgjente'];
$statuses=['open'=>'E hapur','in_progress'=>'Në proces','done'=>'Përfunduar','cancelled'=>'Anuluar'];
?><!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Detyrat e administrimit – ALBERTI</title><style>
*{box-sizing:border-box}body{margin:0;background:#f2f4f7;color:#203047;font:14px Arial,sans-serif}.wrap{max-width:1180px;margin:auto;padding:22px}.head{background:#14263c;color:#fff;padding:22px 25px;border-bottom:4px solid #d9a441;border-radius:12px;display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap}.head h1{margin:0 0 6px;font-size:23px}.head p{margin:0;color:#d8e0ea}.btn,button{display:inline-block;border:0;border-radius:7px;padding:10px 14px;background:#d9a441;color:#172536;font-weight:bold;text-decoration:none;cursor:pointer}.dark{background:#20364f;color:#fff}.panel{background:#fff;border:1px solid #e1e6ed;border-radius:11px;padding:19px;margin-top:17px}.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-top:17px}.stat{background:#fff;border:1px solid #e1e6ed;border-radius:10px;padding:16px}.stat small{color:#6b7b8f}.stat b{display:block;font-size:27px;margin-top:7px}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.field{display:flex;flex-direction:column;gap:6px}.wide{grid-column:1/-1}label{font-weight:bold}input,select,textarea{padding:11px;border:1px solid #cdd6e0;border-radius:7px;font:inherit;width:100%}textarea{min-height:70px}.filters,.actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.filters a{padding:8px 12px;border-radius:20px;background:#e8edf3;color:#304258;text-decoration:none}.filters a.active{background:#14263c;color:#fff}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:800px}th,td{text-align:left;padding:12px 10px;border-bottom:1px solid #e8edf2;vertical-align:top}th{background:#f7f9fb;color:#58677a}.pill{display:inline-block;padding:5px 9px;border-radius:20px;background:#edf1f5;font-size:12px;font-weight:bold}.urgent,.overdue{background:#ffe8e8;color:#a22b2b}.high{background:#fff0dd;color:#96520b}.done{background:#e1f5e9;color:#17643a}.muted{color:#718096;font-size:12px}.msg{padding:12px;border-radius:8px;background:#fff0e5;color:#8b4618;margin-top:15px}.task-title{font-weight:bold;color:#203047}.desc{white-space:pre-wrap;color:#617187;margin-top:5px;max-width:430px}.inline-form{display:inline-flex;gap:5px;align-items:center}.inline-form select{width:auto;padding:7px}.inline-form button{padding:7px 9px}@media(max-width:650px){.wrap{padding:12px}.stats{grid-template-columns:repeat(2,1fr)}.grid{grid-template-columns:1fr}.wide{grid-column:auto}}
</style></head><body><div class="wrap"><header class="head"><div><h1>☑ Detyrat e administrimit</h1><p>Organizo punët e përditshme dhe mos harro asnjë obligim të biznesit.</p></div><div class="actions"><a class="btn dark" href="index.php?admin=1">← Paneli kryesor</a><a class="btn" href="#new-task">＋ Detyrë e re</a></div></header>
<div class="stats"><div class="stat"><small>Detyra aktive</small><b><?= (int)$stats['active']?></b></div><div class="stat"><small>Me afat sot</small><b><?= (int)$stats['today']?></b></div><div class="stat"><small>Të vonuara</small><b style="color:#b33"><?= (int)$stats['overdue']?></b></div><div class="stat"><small>Të përfunduara</small><b><?= (int)$stats['done']?></b></div></div>
<?php if($error):?><div class="msg"><?=h($error)?></div><?php endif;?>
<section class="panel" id="new-task"><h2 style="margin:0 0 14px"><?= $edit?'Ndrysho detyrën':'Regjistro detyrë të re'?></h2><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=(int)($edit['id']??0)?>"><div class="grid">
<div class="field wide"><label>Titulli i detyrës</label><input name="title" maxlength="190" required value="<?=h($edit['title']??'')?>" placeholder="P.sh. Kontrollo sigurimin e Golf 8"></div>
<div class="field"><label>Kategoria</label><select name="category"><?php foreach($cats as $k=>$v):?><option value="<?=h($k)?>" <?=($edit['category']??'other')===$k?'selected':''?>><?=h($v)?></option><?php endforeach;?></select></div>
<div class="field"><label>Prioriteti</label><select name="priority"><?php foreach($priorities as $k=>$v):?><option value="<?=h($k)?>" <?=($edit['priority']??'normal')===$k?'selected':''?>><?=h($v)?></option><?php endforeach;?></select></div>
<div class="field"><label>Afati</label><input type="date" name="due_date" value="<?=h($edit['due_date']??'')?>"></div>
<div class="field"><label>Statusi</label><select name="status"><?php foreach($statuses as $k=>$v):?><option value="<?=h($k)?>" <?=($edit['status']??'open')===$k?'selected':''?>><?=h($v)?></option><?php endforeach;?></select></div>
<?php if($hasEmployees):?><div class="field"><label>Përgjegjësi</label><select name="assigned_to"><option value="0">Pa caktuar</option><?php foreach($employees as $emp):?><option value="<?=(int)$emp['id']?>" <?=(int)($edit['assigned_to']??0)===(int)$emp['id']?'selected':''?>><?=h($emp['full_name'])?></option><?php endforeach;?></select><span class="muted">Caktimi është vetëm për organizim; hyrja e punëtorëve sipas roleve nuk aktivizohet nga ky modul.</span></div><?php endif;?>
<div class="field wide"><label>Detaje / shënime</label><textarea name="description" placeholder="Shëno çfarë duhet bërë..."><?=h($edit['description']??'')?></textarea></div></div><div class="actions" style="margin-top:13px"><button><?= $edit?'Ruaj ndryshimet':'＋ Ruaj detyrën'?></button><?php if($edit):?><a class="btn dark" href="task_manager.php">Anulo ndryshimet</a><?php endif;?></div></form></section>
<section class="panel"><div class="actions" style="justify-content:space-between"><h2 style="margin:0">Lista e detyrave</h2><div class="filters"><?php foreach(['active'=>'Aktive','open'=>'Të hapura','in_progress'=>'Në proces','done'=>'Përfunduara','cancelled'=>'Anuluara','all'=>'Të gjitha'] as $k=>$v):?><a class="<?=($filter===$k?'active':'')?>" href="?status=<?=h($k)?>"><?=h($v)?></a><?php endforeach;?></div></div><div class="tablewrap" style="margin-top:12px"><table><thead><tr><th>Detyra</th><th>Kategoria</th><th>Prioriteti</th><th>Afati</th><th>Përgjegjësi</th><th>Statusi / veprimet</th></tr></thead><tbody>
<?php if(!$tasks):?><tr><td colspan="6">Nuk ka detyra në këtë listë.</td></tr><?php endif;?>
<?php foreach($tasks as $t):$late=$t['due_date']&&$t['due_date']<date('Y-m-d')&&!in_array($t['status'],['done','cancelled'],true);?><tr><td><div class="task-title"><?=h($t['title'])?></div><?php if($t['description']):?><div class="desc"><?=h($t['description'])?></div><?php endif;?><div class="actions" style="margin-top:8px"><a class="muted" href="?edit=<?=(int)$t['id']?>">Ndrysho</a><form method="post" onsubmit="return confirm('A dëshiron ta fshish këtë detyrë?')"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$t['id']?>"><button style="background:#f3e7e7;color:#8c3333;padding:4px 7px">Fshij</button></form></div></td><td><?=h($cats[$t['category']]??'Tjetër')?></td><td><span class="pill <?=h($t['priority'])?>"><?=h($priorities[$t['priority']]??'Normale')?></span></td><td><?= $t['due_date']?date('d.m.Y',strtotime($t['due_date'])):'—'?><?php if($late):?><div class="pill overdue" style="margin-top:5px">E VONUAR</div><?php endif;?></td><td><?=h($t['employee_name']??'—')?></td><td><form method="post" class="inline-form"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?=(int)$t['id']?>"><select name="status"><?php foreach($statuses as $k=>$v):?><option value="<?=h($k)?>" <?=$t['status']===$k?'selected':''?>><?=h($v)?></option><?php endforeach;?></select><button>Ruaj</button></form></td></tr><?php endforeach;?></tbody></table></div></section>
<p class="muted" style="text-align:center;margin:18px">Detyrat ruhen në databazë. Ky modul nuk dërgon ende njoftime automatike për afatet.</p></div></body></html>