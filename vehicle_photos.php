<?php
session_start();
if(empty($_SESSION['admin_id'])){http_response_code(403);exit('Vetem administratori.');}
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
$pdo->exec("CREATE TABLE IF NOT EXISTS vehicle_photos(id INT AUTO_INCREMENT PRIMARY KEY,vehicle_id INT NOT NULL,file_path VARCHAR(255) NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX(vehicle_id),FOREIGN KEY(vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$id=(int)($_GET['id']??0);$q=$pdo->prepare('SELECT * FROM vehicles WHERE id=?');$q->execute([$id]);$v=$q->fetch();if(!$v){http_response_code(404);exit('Vetura nuk u gjet.');}
$error='';$msg='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['csrf'],$_POST['csrf']??'')){http_response_code(403);exit('CSRF error');}
 if(($_POST['action']??'')==='upload'){
  $n=(int)$pdo->query('SELECT COUNT(*) FROM vehicle_photos WHERE vehicle_id='.$id)->fetchColumn();
  $dir=__DIR__.'/uploads/vehicles';if(!is_dir($dir))mkdir($dir,0755,true);
  $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];$added=0;
  foreach(($_FILES['photos']['tmp_name']??[]) as $i=>$tmp){
   if(($_FILES['photos']['error'][$i]??4)===4)continue;
   if($n+$added>=15){$error='Maksimumi 15 fotografi per veture.';break;}
   if(($_FILES['photos']['error'][$i]??1)!==0 || ($_FILES['photos']['size'][$i]??0)>5242880){$error='Maksimumi 5 MB per fotografi.';break;}
   $mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);if(!isset($types[$mime])){$error='Lejohen JPG, PNG, WEBP.';break;}
   $file='car_'.$id.'_'.bin2hex(random_bytes(8)).'.'.$types[$mime];
   if(!move_uploaded_file($tmp,$dir.'/'.$file)){$error='Ngarkimi deshtoi.';break;}
   $pdo->prepare('INSERT INTO vehicle_photos(vehicle_id,file_path) VALUES(?,?)')->execute([$id,'uploads/vehicles/'.$file]);$added++;
  }
  if(!$error)$msg=$added.' fotografi u shtuan.';
 }
 if(($_POST['action']??'')==='delete'){
  $s=$pdo->prepare('SELECT file_path FROM vehicle_photos WHERE id=? AND vehicle_id=?');$s->execute([(int)$_POST['photo_id'],$id]);$p=$s->fetch();
  if($p){$pdo->prepare('DELETE FROM vehicle_photos WHERE id=?')->execute([(int)$_POST['photo_id']]);if(is_file(__DIR__.'/'.$p['file_path']))unlink(__DIR__.'/'.$p['file_path']);$msg='Fotografia u fshi.';}
 }
}
$s=$pdo->prepare('SELECT * FROM vehicle_photos WHERE vehicle_id=? ORDER BY id DESC');$s->execute([$id]);$photos=$s->fetchAll();
?><!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Fotografite ALBERTI</title><style>body{font:15px Arial;background:#f1f4f8;color:#172536;margin:30px}.box{max-width:1000px;margin:auto;background:white;padding:24px;border-radius:10px}.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:14px;margin-top:20px}.grid img{width:100%;height:140px;object-fit:cover}.btn{padding:10px 14px;background:#d9a441;border:0;color:#172536;font-weight:bold;cursor:pointer;text-decoration:none}.danger{background:#a83232;color:white}.note{padding:10px;background:#eef2f6;margin:12px 0}</style></head><body><main class="box"><img class="brand-logo" style="width:225px;max-width:100%;margin-bottom:12px" src="assets/alberti-logo.svg" alt="PREMIUM RENT ALBERTI"><h1>Fotografite e vetures</h1><h3><?=h($v['name'])?> - <?=h($v['plate_number']??'')?></h3><a class="btn" href="index.php?admin=vehicles">Kthehu te flota</a><p>Mund te ngarkosh deri ne 15 fotografi, JPG/PNG/WEBP, maksimumi 5 MB secila.</p><?php if($error):?><p class="note"><?=h($error)?></p><?php endif;?><?php if($msg):?><p class="note"><?=h($msg)?></p><?php endif;?><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="action" value="upload"><input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required><button class="btn">Ngarko fotografite</button></form><div class="grid"><?php foreach($photos as $p):?><div><img src="<?=h($p['file_path'])?>"><form method="post" onsubmit="return confirm('Fshije?')"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="photo_id" value="<?=$p['id']?>"><button class="btn danger">Fshije</button></form></div><?php endforeach;?></div></main></body></html>