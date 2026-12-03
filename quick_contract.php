<?php
declare(strict_types=1);
session_start();
if (empty($_SESSION['admin_id'])) { http_response_code(403); exit('Vetëm stafi i autorizuar mund të vazhdojë.'); }
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
require_once __DIR__.'/audit_helper.php';alberti_audit_init($pdo);
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
$successId=(int)($_GET['created']??0);$error='';
$vehicles=$pdo->query("SELECT id,name,plate_number,daily_price,available FROM vehicles ORDER BY available DESC,name")->fetchAll();
$customers=$pdo->query("SELECT id,full_name,phone,personal_id,address FROM customers ORDER BY full_name")->fetchAll();
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
  if(!hash_equals($_SESSION['csrf'],$_POST['csrf']??''))throw new RuntimeException('Sesioni skadoi. Rifresko faqen.');
  $vehicleId=(int)($_POST['vehicle_id']??0);$customerId=(int)($_POST['customer_id']??0);
  $start=trim($_POST['start_date']??'');$end=trim($_POST['end_date']??'');
  $price=(float)($_POST['daily_price']??0);$paid=(float)($_POST['paid']??0);$deposit=(float)($_POST['deposit']??0);
  $name=trim($_POST['full_name']??'');$phone=trim($_POST['phone']??'');
  $vehicleQ=$pdo->prepare('SELECT * FROM vehicles WHERE id=?');$vehicleQ->execute([$vehicleId]);$vehicle=$vehicleQ->fetch();
  if(!$vehicle)throw new RuntimeException('Zgjidh një veturë valide.');
  if(!$start||!$end||$end<=$start)throw new RuntimeException('Kontrollo datat e marrjes dhe kthimit.');
  if($price<=0||$paid<0||$deposit<0)throw new RuntimeException('Kontrollo çmimin, pagesën dhe depozitën.');
  if($customerId){
   $cq=$pdo->prepare('SELECT * FROM customers WHERE id=?');$cq->execute([$customerId]);$customer=$cq->fetch();
   if(!$customer)throw new RuntimeException('Klienti i zgjedhur nuk u gjet.');
   $name=$customer['full_name'];$phone=$customer['phone'];
  }else{
   if($name===''||$phone==='')throw new RuntimeException('Plotëso emrin dhe telefonin e klientit të ri.');
   $customer=['personal_id'=>trim($_POST['personal_id']??''),'address'=>trim($_POST['address']??''),'birth_date'=>null,'nationality'=>trim($_POST['nationality']??'')];
  }
  $busy=$pdo->prepare("SELECT COUNT(*) FROM bookings WHERE vehicle_id=? AND status IN ('pending','confirmed','ready','active','return_inspection') AND start_date < ? AND end_date > ?");
  $busy->execute([$vehicleId,$end,$start]);
  if((int)$busy->fetchColumn()>0)throw new RuntimeException('Kjo veturë ka rezervim tjetër në këto data. Zgjidh veturë ose data tjera.');
  $days=max(1,(int)((strtotime($end)-strtotime($start))/86400));$total=$days*$price;
  $pdo->exec("CREATE TABLE IF NOT EXISTS booking_details (
   booking_id INT PRIMARY KEY,birth_date DATE NULL,birth_place VARCHAR(150) NULL,personal_id VARCHAR(80) NULL,nationality VARCHAR(100) NULL,address TEXT NULL,licence_no VARCHAR(100) NULL,licence_category VARCHAR(80) NULL,licence_expiry DATE NULL,emergency_contact VARCHAR(100) NULL,extra_driver VARCHAR(160) NULL,extra_driver_licence VARCHAR(100) NULL,extra_driver_expiry DATE NULL,vehicle_year VARCHAR(10) NULL,vin VARCHAR(80) NULL,vehicle_color VARCHAR(60) NULL,vehicle_fuel VARCHAR(40) NULL,vehicle_transmission VARCHAR(40) NULL,registration_expiry DATE NULL,green_card VARCHAR(10) NULL,equipment TEXT NULL,cross_border VARCHAR(10) NULL,allowed_countries VARCHAR(255) NULL,km_limit VARCHAR(80) NULL,pickup_time VARCHAR(10) NULL,return_time VARCHAR(10) NULL,pickup_location VARCHAR(160) NULL,return_location VARCHAR(160) NULL,pickup_km VARCHAR(30) NULL,return_km VARCHAR(30) NULL,pickup_fuel VARCHAR(30) NULL,return_fuel VARCHAR(30) NULL,extras DECIMAL(10,2) NOT NULL DEFAULT 0,paid DECIMAL(10,2) NOT NULL DEFAULT 0,payment_method VARCHAR(40) NULL,deposit DECIMAL(10,2) NOT NULL DEFAULT 0,deposit_method VARCHAR(40) NULL,excess DECIMAL(10,2) NOT NULL DEFAULT 0,notes TEXT NULL,damage_check TEXT NULL,representative VARCHAR(160) NULL,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
  $hasPrice=$pdo->query("SHOW COLUMNS FROM booking_details LIKE 'agreed_daily_price'")->fetch();
  if(!$hasPrice)$pdo->exec("ALTER TABLE booking_details ADD COLUMN agreed_daily_price DECIMAL(10,2) NULL");
  $pdo->beginTransaction();
  if(!$customerId){
   $find=$pdo->prepare('SELECT id FROM customers WHERE phone=? ORDER BY id DESC LIMIT 1');$find->execute([$phone]);$existing=(int)$find->fetchColumn();
   if($existing){$customerId=$existing;$pdo->prepare('UPDATE customers SET full_name=?,personal_id=?,address=? WHERE id=?')->execute([$name,$customer['personal_id'],$customer['address'],$customerId]);}
   else{$pdo->prepare('INSERT INTO customers(full_name,phone,personal_id,address) VALUES(?,?,?,?)')->execute([$name,$phone,$customer['personal_id'],$customer['address']]);$customerId=(int)$pdo->lastInsertId();}
  }
  $ins=$pdo->prepare("INSERT INTO bookings(customer_name,phone,email,vehicle_id,start_date,end_date,message,status,created_at) VALUES(?,?,?,?,?,?,?,'confirmed',NOW())");
  $ins->execute([$name,$phone,trim($_POST['email']??''),$vehicleId,$start,$end,'Krijuar nga Kontrata e Shpejtë']);$bookingId=(int)$pdo->lastInsertId();
  $detail=$pdo->prepare("INSERT INTO booking_details(booking_id,agreed_daily_price,personal_id,address,nationality,vehicle_year,vin,vehicle_color,vehicle_fuel,vehicle_transmission,registration_expiry,licence_no,licence_category,licence_expiry,pickup_time,return_time,pickup_location,return_location,cross_border,allowed_countries,paid,payment_method,deposit,deposit_method,representative,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
  $detail->execute([$bookingId,$price,$customer['personal_id']??trim($_POST['personal_id']??''),$customer['address']??trim($_POST['address']??''),$customer['nationality']??trim($_POST['nationality']??''),$vehicle['model_year']??null,$vehicle['vin']??null,$vehicle['color']??null,$vehicle['fuel']??null,$vehicle['transmission']??null,$vehicle['registration_expiry']??null,trim($_POST['licence_no']??''),trim($_POST['licence_category']??''),($_POST['licence_expiry']??'')?:null,($_POST['pickup_time']??'')?:null,($_POST['return_time']??'')?:null,trim($_POST['pickup_location']??''),trim($_POST['return_location']??''),trim($_POST['cross_border']??'Jo'),trim($_POST['allowed_countries']??''),$paid,trim($_POST['payment_method']??'Cash'),$deposit,trim($_POST['deposit_method']??'Cash'),'RENT A CAR ALBERTI SH.P.K.',trim($_POST['notes']??'')]);
  if($paid>0)$pdo->prepare('INSERT INTO payments(booking_id,amount,method,note,paid_at) VALUES(?,?,?,?,NOW())')->execute([$bookingId,$paid,trim($_POST['payment_method']??'Cash'),'Pagesë fillestare nga Kontrata e Shpejtë']);
  alberti_audit($pdo,'Krijim kontrate te shpejte','Rezervimi #'.$bookingId.' · Vetura #'.$vehicleId.' · '.$start.' deri '.$end.' · €'.number_format($price,2).'/ditë');
  $pdo->commit();header('Location: quick_contract.php?created='.$bookingId);exit;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e->getMessage();}
}
?><!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Kontratë e shpejtë – ALBERTI</title><link rel="stylesheet" href="style.css"><style>
body{background:#eef1f5;font-family:Arial,sans-serif;color:#233246}.quick{max-width:1120px;margin:28px auto;padding:0 18px}.quick-head{background:#111d2d;color:#fff;padding:22px 26px;border-bottom:4px solid #d9a441}.quick-head h1{margin:0 0 6px;font-size:24px}.quick-head p{margin:0;color:#d6dee7;font-size:13px}.quick-card{background:#fff;padding:24px;margin-top:16px;border:1px solid #dfe5ec}.quick-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}.quick label{display:block;font-size:12px;font-weight:700;color:#566579}.quick input,.quick select,.quick textarea{width:100%;box-sizing:border-box;padding:12px;border:1px solid #d7dee7;border-radius:5px;margin-top:6px;font:inherit;background:#fff}.quick h2{font-size:16px;margin:0 0 15px;color:#172b42}.quick .wide{grid-column:1/-1}.quick .actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:18px}.quick button,.quick .btn{border:0;background:#d9a441;color:#172536;font-weight:800;padding:13px 18px;border-radius:5px;text-decoration:none;cursor:pointer}.quick .secondary{background:#172b42;color:#fff}.quick .alert{padding:12px;background:#fff2df;color:#8b5611;margin:12px 0}.quick .success{background:#e6f5eb;color:#246a42;padding:18px;margin-top:16px}.quick .success a{display:inline-block;margin:8px 8px 0 0}.quick .muted{font-size:11px;color:#7e8996}@media(max-width:760px){.quick-grid{grid-template-columns:1fr 1fr}}@media(max-width:520px){.quick-grid{grid-template-columns:1fr}.quick .wide{grid-column:auto}}
</style></head><body><main class="quick"><header class="quick-head"><img class="brand-logo" style="width:245px;margin-bottom:12px" src="https://raw.githubusercontent.com/metateam68-ctrl/rentacar-albertii/main/assets/alberti-logo.svg" alt="PREMIUM RENT ALBERTI"><h1>ALBERTI · KONTRATË E SHPEJTË</h1><p>Krijo rezervimin, regjistro klientin dhe përgatit dokumentet në një hap.</p></header>
<?php if($successId):?><section class="quick-card success"><h2>Rezervimi #<?=h($successId)?> u krijua me sukses.</h2><p>Hap dokumentet, kontrolloji dhe plotëso fushat që mungojnë para nënshkrimit.</p><a class="btn secondary" href="index.php?admin=1">← Kthehu në panelin kryesor</a><a class="btn" target="_blank" href="document_checklist.php?id=<?=$successId?>">Kontrollo dokumentet</a><a class="btn secondary" target="_blank" href="contract.php?id=<?=$successId?>&edit=1">Plotëso kontratën</a><a class="btn" target="_blank" href="contract.php?id=<?=$successId?>">Shiko / printo kontratën</a><a class="btn" target="_blank" href="authorization.php?id=<?=$successId?>">Hap autorizimin</a><a class="btn secondary" href="quick_contract.php">Kontratë e re</a></section>
<?php else:?><?php if($error):?><div class="alert"><?=h($error)?></div><?php endif;?>
<form method="post" class="quick-card"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>">
<h2>1. Zgjedh veturën dhe periudhën</h2><div class="quick-grid">
<label class="wide">Vetura<select name="vehicle_id" id="vehicle" required><option value="">Zgjedh veturën</option><?php foreach($vehicles as $v):?><option value="<?=$v['id']?>" data-price="<?=h($v['daily_price'])?>" <?=!$v['available']?'disabled':''?>><?=h($v['name'])?> · <?=h($v['plate_number']??'Pa targa')?> · €<?=h($v['daily_price'])?>/ditë <?=!$v['available']?'(jo aktive)':''?></option><?php endforeach;?></select></label>
<label>Data e marrjes<input type="date" name="start_date" required></label><label>Data e kthimit<input type="date" name="end_date" required></label><label>Çmimi për ditë (€)<input type="number" name="daily_price" id="daily_price" min="1" step=".01" required></label>
</div><p class="muted">Sistemi kontrollon nëse vetura ka rezervim tjetër në periudhën e zgjedhur.</p>
<h2 style="margin-top:24px">2. Klienti</h2><div class="quick-grid">
<label class="wide">Zgjedh klient ekzistues (opsionale)<select name="customer_id" id="customer"><option value="0">+ Regjistro klient të ri</option><?php foreach($customers as $c):?><option value="<?=$c['id']?>"><?=h($c['full_name'])?> · <?=h($c['phone'])?></option><?php endforeach;?></select></label>
<label>Emri dhe mbiemri<input name="full_name" id="full_name" placeholder="Emri i klientit"></label><label>Telefoni<input name="phone" id="phone" placeholder="+383..." ></label><label>Email<input name="email" type="email" placeholder="Email (opsionale)"></label>
<label>Nr. personal / ID<input name="personal_id" id="personal_id"></label><label>Shtetësia<input name="nationality" id="nationality"></label><label>Adresa<input name="address" id="address"></label>
<label>Nr. patentë shoferit<input name="licence_no"></label><label>Kategoria e patentës<input name="licence_category"></label><label>Skadimi i patentës<input name="licence_expiry" type="date"></label>
</div>
<h2 style="margin-top:24px">3. Pagesa dhe dorëzimi</h2><div class="quick-grid">
<label>Pagesa fillestare (€)<input name="paid" type="number" min="0" step=".01" value="0"></label><label>Mënyra e pagesës<select name="payment_method"><option>Cash</option><option>Bankë</option><option>POS</option></select></label><label>Depozita (€)<input name="deposit" type="number" min="0" step=".01" value="0"></label><label>Ora e marrjes<input name="pickup_time" type="time"></label><label>Ora e kthimit<input name="return_time" type="time"></label><label>Vendi i marrjes<input name="pickup_location" placeholder="Xërxë / Aeroport..."></label><label>Vendi i kthimit<input name="return_location" placeholder="Xërxë / Aeroport..."></label><label>Lejohet jashtë Kosovës?<select name="cross_border"><option>Jo</option><option>Po</option></select></label><label>Shtetet e lejuara<input name="allowed_countries" placeholder="Plotëso vetëm nëse lejohet"></label><label>Mënyra e depozitës<select name="deposit_method"><option>Cash</option><option>Bankë</option><option>POS</option></select></label><label class="wide">Shënime<textarea name="notes" rows="2" placeholder="Kushtet ose vërejtjet për këtë qira"></textarea></label></div>
<div class="actions"><button type="submit">Krijo rezervimin + kontratën + autorizimin</button><a class="btn secondary" href="index.php?admin=1">Kthehu në panel</a></div></form>
<?php endif;?></main><script>
const vehicle=document.getElementById('vehicle'),price=document.getElementById('daily_price');if(vehicle&&price){vehicle.addEventListener('change',()=>{const opt=vehicle.options[vehicle.selectedIndex];if(opt&&opt.dataset.price)price.value=opt.dataset.price;});}
const customer=document.getElementById('customer');if(customer){const fields=['full_name','phone','personal_id','address'];const data=<?=json_encode(array_column($customers,null,'id'),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;customer.addEventListener('change',()=>{const c=data[customer.value];fields.forEach(k=>{const el=document.getElementById(k);if(el){el.value=c?(c[k]||''):'';el.readOnly=!!c;}});const n=document.getElementById('nationality');if(n)n.value=c?(c.nationality||''):'';});}
</script></body></html>