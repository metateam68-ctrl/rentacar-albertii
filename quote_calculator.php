<?php
declare(strict_types=1);
session_start();
if(empty($_SESSION['admin_id'])){http_response_code(403);exit('Vetëm administratori mund të hapë ofertat.');}
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function money($v):string{return '€'.number_format((float)$v,2,'.',',');}
function csrf_token():string{if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));return $_SESSION['csrf'];}
function verify_csrf():void{if(!hash_equals($_SESSION['csrf']??'',$_POST['csrf']??'')){http_response_code(403);exit('Kërkesë e pavlefshme. Rifresko faqen.');}}
$pdo->exec("CREATE TABLE IF NOT EXISTS rental_quotes (
 id INT AUTO_INCREMENT PRIMARY KEY,
 quote_number VARCHAR(40) NOT NULL UNIQUE,
 customer_name VARCHAR(160) NOT NULL,
 customer_phone VARCHAR(40) NOT NULL,
 customer_email VARCHAR(190) DEFAULT NULL,
 vehicle_id INT NOT NULL,
 vehicle_name VARCHAR(160) NOT NULL,
 plate_number VARCHAR(40) DEFAULT NULL,
 start_date DATE NOT NULL,
 end_date DATE NOT NULL,
 rental_days INT NOT NULL,
 daily_price DECIMAL(10,2) NOT NULL,
 discount_type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
 discount_value DECIMAL(10,2) NOT NULL DEFAULT 0,
 discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
 extras_json TEXT DEFAULT NULL,
 extras_total DECIMAL(10,2) NOT NULL DEFAULT 0,
 subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
 total DECIMAL(10,2) NOT NULL DEFAULT 0,
 notes TEXT DEFAULT NULL,
 status ENUM('draft','sent','accepted','declined','expired') NOT NULL DEFAULT 'draft',
 valid_until DATE NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 INDEX(status), INDEX(valid_until), INDEX(customer_phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$today=date('Y-m-d');$action=$_POST['action']??'';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();
 if($action==='save'){
  $customer=trim($_POST['customer_name']??'');$phone=trim($_POST['customer_phone']??'');$email=trim($_POST['customer_email']??'');
  $vehicleId=(int)($_POST['vehicle_id']??0);$start=(string)($_POST['start_date']??'');$end=(string)($_POST['end_date']??'');
  $daily=max(0,(float)($_POST['daily_price']??0));$discountType=($_POST['discount_type']??'percent')==='fixed'?'fixed':'percent';$discountValue=max(0,(float)($_POST['discount_value']??0));
  $valid=(string)($_POST['valid_until']??date('Y-m-d',strtotime('+3 days')));$notes=trim($_POST['notes']??'');
  $errors=[];
  if($customer===''||$phone==='')$errors[]='Shëno emrin dhe telefonin e klientit.';
  if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$start)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$end)||$end<=$start)$errors[]='Datat e qirasë nuk janë valide.';
  if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$valid)||$valid<$today)$errors[]='Data e vlefshmërisë duhet të jetë sot ose në të ardhmen.';
  $v=$pdo->prepare('SELECT id,name,plate_number,daily_price FROM vehicles WHERE id=?');$v->execute([$vehicleId]);$vehicle=$v->fetch();
  if(!$vehicle)$errors[]='Zgjidh një veturë valide.';
  if($daily<=0)$errors[]='Çmimi ditor duhet të jetë më i madh se zero.';
  if(!$errors){
   $days=max(1,(int)((strtotime($end)-strtotime($start))/86400));$subtotal=$days*$daily;
   $discountAmount=$discountType==='percent'?$subtotal*min(100,$discountValue)/100:min($subtotal,$discountValue);
   $extras=[];$extrasTotal=0.0;$selected=array_values(array_unique(array_filter(array_map('intval',$_POST['extras']??[]))));
   if($selected){$marks=implode(',',array_fill(0,count($selected),'?'));$q=$pdo->prepare("SELECT id,name,price,pricing_type FROM extras_catalog WHERE active=1 AND id IN ($marks)");$q->execute($selected);foreach($q as $x){$qty=$x['pricing_type']==='per_day'?$days:1;$line=(float)$x['price']*$qty;$extras[]=['name'=>$x['name'],'unit_price'=>(float)$x['price'],'pricing_type'=>$x['pricing_type'],'quantity'=>$qty,'total'=>$line];$extrasTotal+=$line;}}
   $total=max(0,$subtotal-$discountAmount)+$extrasTotal;
   $quoteNo='ALB-'.date('ymd').'-'.str_pad((string)random_int(1,9999),4,'0',STR_PAD_LEFT);
   $ins=$pdo->prepare("INSERT INTO rental_quotes(quote_number,customer_name,customer_phone,customer_email,vehicle_id,vehicle_name,plate_number,start_date,end_date,rental_days,daily_price,discount_type,discount_value,discount_amount,extras_json,extras_total,subtotal,total,notes,status,valid_until) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'draft',?)");
   $ins->execute([$quoteNo,$customer,$phone,$email?:null,$vehicleId,$vehicle['name'],$vehicle['plate_number']??null,$start,$end,$days,$daily,$discountType,$discountValue,$discountAmount,json_encode($extras,JSON_UNESCAPED_UNICODE),$extrasTotal,$subtotal,$total,$notes?:null,$valid]);
   header('Location: quote_calculator.php?view='.(int)$pdo->lastInsertId());exit;
  }
 }
 if($action==='status'){
  $id=(int)($_POST['id']??0);$status=(string)($_POST['status']??'draft');
  if(in_array($status,['draft','sent','accepted','declined','expired'],true)){$s=$pdo->prepare('UPDATE rental_quotes SET status=? WHERE id=?');$s->execute([$status,$id]);}
  header('Location: quote_calculator.php?view='.$id);exit;
 }
}
$vehicles=$pdo->query('SELECT id,name,plate_number,daily_price,available FROM vehicles ORDER BY name')->fetchAll();
$extras=$pdo->query('SELECT id,name,price,pricing_type FROM extras_catalog WHERE active=1 ORDER BY sort_order,name')->fetchAll();
$viewId=(int)($_GET['view']??0);$quote=null;
if($viewId){$q=$pdo->prepare('SELECT * FROM rental_quotes WHERE id=?');$q->execute([$viewId]);$quote=$q->fetch();if(!$quote){http_response_code(404);exit('Oferta nuk u gjet.');}}
$quotes=$pdo->query('SELECT id,quote_number,customer_name,customer_phone,vehicle_name,start_date,end_date,total,status,valid_until,created_at FROM rental_quotes ORDER BY id DESC LIMIT 100')->fetchAll();
$errors=$errors??[];
?><!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Ofertat për klientë – ALBERTI</title><style>
*{box-sizing:border-box}body{margin:0;background:#f2f4f7;color:#203047;font:14px Arial,sans-serif}.wrap{max-width:1200px;margin:auto;padding:22px}.head{background:#14263c;color:#fff;padding:22px 25px;border-bottom:4px solid #d9a441;border-radius:12px;display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap}.head h1{margin:0 0 6px;font-size:24px}.head p{margin:0;color:#d8e0ea}.btn,button{display:inline-block;border:0;border-radius:7px;padding:11px 15px;background:#d9a441;color:#172536;font-weight:bold;text-decoration:none;cursor:pointer}.btn.dark{background:#20364f;color:white}.panel{background:white;border:1px solid #e1e6ed;border-radius:11px;padding:20px;margin-top:18px;box-shadow:0 4px 18px #15263c0a}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px}.field{display:flex;flex-direction:column;gap:6px}.field.wide{grid-column:1/-1}label{font-weight:bold;color:#34445a}input,select,textarea{width:100%;padding:11px;border:1px solid #ccd5df;border-radius:7px;font:inherit;background:#fff;color:#203047}textarea{min-height:75px;resize:vertical}.muted{color:#718096;font-size:12px}.extras{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.extra{border:1px solid #e2e7ed;border-radius:8px;padding:10px;display:flex;gap:9px;align-items:center}.extra input{width:auto}.alert{background:#fff2e8;color:#8b3b12;padding:12px;border-radius:7px}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:760px}th,td{text-align:left;padding:11px;border-bottom:1px solid #e8edf2}th{background:#f7f9fb;color:#536277}.pill{display:inline-block;border-radius:30px;padding:5px 9px;background:#edf1f5;font-size:12px;font-weight:bold}.pill.accepted{background:#e0f5e9;color:#17643a}.pill.declined,.pill.expired{background:#ffeded;color:#9a3333}.pill.sent{background:#e7f0ff;color:#28538e}.actions{display:flex;gap:8px;flex-wrap:wrap}.quote-paper{max-width:850px;margin:20px auto;background:white;padding:38px;border:1px solid #e1e5ea}.quote-top{display:flex;justify-content:space-between;gap:15px;border-bottom:3px solid #d9a441;padding-bottom:18px}.quote-top img{width:190px;max-height:75px;object-fit:contain}.quote-paper h2{margin:28px 0 18px}.quote-meta{display:grid;grid-template-columns:1fr 1fr;gap:15px;margin:20px 0}.quote-meta div{background:#f6f8fa;padding:13px;border-radius:7px}.quote-total{margin-left:auto;width:min(340px,100%);background:#14263c;color:white;padding:18px;border-radius:8px}.quote-total strong{font-size:26px}.quote-foot{margin-top:35px;border-top:1px solid #ddd;padding-top:15px;color:#66758a;font-size:12px}.no-print{display:block}@media(max-width:650px){.wrap{padding:12px}.grid,.extras,.quote-meta{grid-template-columns:1fr}.quote-paper{padding:18px}.quote-top{flex-direction:column}.head h1{font-size:20px}}@media print{body{background:#fff}.wrap{padding:0;max-width:none}.head,.no-print,.panel.list-panel{display:none!important}.quote-paper{border:0;margin:0;padding:12mm;max-width:none}.quote-paper .quote-total{break-inside:avoid} @page{size:A4;margin:10mm}}
</style></head><body><div class="wrap">
<header class="head"><div><h1>✦ Ofertat për klientë</h1><p>Përgatit çmimin, zbritjen dhe ofertën profesionale pa hapur kontratë.</p></div><div class="actions"><a class="btn dark" href="index.php?admin=1">← Paneli kryesor</a><a class="btn" href="quote_calculator.php">＋ Ofertë e re</a></div></header>
<?php if($quote): $extraRows=json_decode((string)$quote['extras_json'],true)?:[]; ?>
<section class="quote-paper" id="print-area"><div class="quote-top"><div><img src="https://raw.githubusercontent.com/metateam68-ctrl/rentacar-albertii/main/assets/alberti-logo.svg" alt="RENT A CAR ALBERTI"><p><b>RENT A CAR ALBERTI SH.P.K.</b><br>Xerxe – Rahovec, Kosovë<br>044 548 111 · 049 424 111 · 043 543 145</p></div><div style="text-align:right"><h2 style="margin:0">OFERTË QIRAJE</h2><b><?=h($quote['quote_number'])?></b><p>Data: <?=date('d.m.Y',strtotime($quote['created_at']))?><br>E vlefshme deri: <?=date('d.m.Y',strtotime($quote['valid_until']))?></p></div></div>
<div class="quote-meta"><div><b>Klienti</b><br><?=h($quote['customer_name'])?><br><?=h($quote['customer_phone'])?><?= $quote['customer_email']?'<br>'.h($quote['customer_email']):'' ?></div><div><b>Vetura</b><br><?=h($quote['vehicle_name'])?><br>Targat: <?=h($quote['plate_number']?:'—')?></div><div><b>Marrja</b><br><?=date('d.m.Y',strtotime($quote['start_date']))?></div><div><b>Kthimi</b><br><?=date('d.m.Y',strtotime($quote['end_date']))?></div></div>
<h3>Detajet e ofertës</h3><table><thead><tr><th>Përshkrimi</th><th>Sasia</th><th>Çmimi</th><th style="text-align:right">Totali</th></tr></thead><tbody><tr><td>Qira – <?=h($quote['vehicle_name'])?></td><td><?= (int)$quote['rental_days']?> ditë</td><td><?=money($quote['daily_price'])?> / ditë</td><td style="text-align:right"><?=money($quote['subtotal'])?></td></tr>
<?php if((float)$quote['discount_amount']>0):?><tr><td>Zbritje (<?=h($quote['discount_type']==='percent'?number_format((float)$quote['discount_value'],2).'%':money($quote['discount_value']))?>)</td><td>—</td><td>—</td><td style="text-align:right">−<?=money($quote['discount_amount'])?></td></tr><?php endif;?>
<?php foreach($extraRows as $x):?><tr><td><?=h($x['name'])?></td><td><?= (int)$x['quantity']?> <?=($x['pricing_type']==='per_day'?'ditë':'')?></td><td><?=money($x['unit_price'])?></td><td style="text-align:right"><?=money($x['total'])?></td></tr><?php endforeach;?>
</tbody></table><div class="quote-total"><div>Çmimi përfundimtar i ofertës</div><strong><?=money($quote['total'])?></strong><div style="font-size:11px;margin-top:8px">Përfshin zbritjen dhe shërbimet shtesë të listuara.</div></div>
<?php if($quote['notes']):?><p><b>Shënime:</b><br><?=nl2br(h($quote['notes']))?></p><?php endif;?>
<div class="quote-foot">Kjo është ofertë informative dhe nuk përbën rezervim apo kontratë. Vetura dhe datat nuk bllokohen me krijimin e ofertës. Disponueshmëria dhe kushtet përfundimtare konfirmohen nga RENT A CAR ALBERTI SH.P.K.<br><br>Faleminderit për interesimin dhe besimin tuaj!</div></section>
<div class="actions no-print" style="justify-content:center;margin:16px"><button onclick="window.print()">🖨 Printo / Ruaj PDF</button><a class="btn dark" href="quote_calculator.php">Kthehu te ofertat</a></div>
<section class="panel no-print"><b>Statusi i ofertës</b><form method="post" class="actions" style="margin-top:12px"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?=(int)$quote['id']?>"><select name="status" style="max-width:240px"><?php foreach(['draft'=>'Draft','sent'=>'Dërguar klientit','accepted'=>'Pranuar','declined'=>'Refuzuar','expired'=>'Skaduar'] as $k=>$v):?><option value="<?=h($k)?>" <?=$quote['status']===$k?'selected':''?>><?=h($v)?></option><?php endforeach;?></select><button>Ruaj statusin</button><span class="pill <?=h($quote['status'])?>"><?=h(strtoupper($quote['status']))?></span></form></section>
<?php else: ?>
<?php if($errors):?><div class="alert"><?=implode('<br>',array_map('h',$errors))?></div><?php endif;?>
<section class="panel"><h2 style="margin-top:0">Krijo ofertë të re</h2><form method="post" id="quote-form"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="save"><div class="grid">
<div class="field"><label>Emri i klientit</label><input name="customer_name" required placeholder="Emri dhe mbiemri"></div><div class="field"><label>Telefoni</label><input name="customer_phone" required placeholder="+383..."></div><div class="field"><label>Email (opsionale)</label><input type="email" name="customer_email"></div>
<div class="field"><label>Vetura</label><select name="vehicle_id" id="vehicle" required><option value="">Zgjidh veturën</option><?php foreach($vehicles as $v):?><option value="<?=(int)$v['id']?>" data-price="<?=h($v['daily_price'])?>"><?=h($v['name'])?> · <?=h(($v['plate_number'] ?? '') !== '' ? $v['plate_number'] : 'Pa targa')?> · <?=money($v['daily_price'])?>/ditë<?=empty($v['available'])?' · ÇAKTIV':'']?></option><?php endforeach;?></select><span class="muted">Çmimi fillestar merret nga kartela e veturës, por mund ta ndryshosh për këtë ofertë.</span></div>
<div class="field"><label>Çmimi ditor (€)</label><input type="number" name="daily_price" id="daily" min="0.01" step="0.01" required></div><div class="field"><label>Data e marrjes</label><input type="date" name="start_date" id="start" value="<?=$today?>" required></div><div class="field"><label>Data e kthimit</label><input type="date" name="end_date" id="end" value="<?=date('Y-m-d',strtotime('+1 day'))?>" required></div><div class="field"><label>Lloji i zbritjes</label><select name="discount_type" id="dtype"><option value="percent">Përqindje (%)</option><option value="fixed">Shumë fikse (€)</option></select></div><div class="field"><label>Zbritja</label><input type="number" name="discount_value" id="discount" min="0" step="0.01" value="0"></div><div class="field"><label>Oferta vlen deri më</label><input type="date" name="valid_until" value="<?=date('Y-m-d',strtotime('+3 days'))?>" min="<?=$today?>" required></div>
<div class="field wide"><label>Shërbime shtesë</label><div class="extras"><?php if(!$extras):?><span class="muted">Nuk ka shërbime shtesë aktive. Mund t'i shtosh te paneli → Shërbime shtesë.</span><?php endif;?><?php foreach($extras as $x):?><label class="extra"><input type="checkbox" name="extras[]" value="<?=(int)$x['id']?>" data-price="<?=h($x['price'])?>" data-type="<?=h($x['pricing_type'])?>"><span><?=h($x['name'])?> <small class="muted">(<?=money($x['price'])?><?=($x['pricing_type']==='per_day'?'/ditë':'') ?>)</small></span></label><?php endforeach;?></div></div>
<div class="field wide"><label>Shënime për klientin (opsionale)</label><textarea name="notes" placeholder="P.sh. kushtet e dorëzimit, kilometrazha e përfshirë, marrëveshje të veçanta..."></textarea></div></div>
<div class="panel" style="background:#f7f9fb"><h3 style="margin-top:0">Llogaritja automatike</h3><div id="calculation" style="font-size:16px;line-height:1.9">Zgjidh veturën dhe datat për të parë totalin.</div><button style="margin-top:12px">Ruaj ofertën dhe hap dokumentin</button></div></form></section>
<section class="panel list-panel"><h2 style="margin-top:0">Ofertat e ruajtura</h2><div class="tablewrap"><table><thead><tr><th>Numri</th><th>Klienti</th><th>Vetura</th><th>Periudha</th><th>Totali</th><th>Statusi</th><th>Vlefshmëria</th><th></th></tr></thead><tbody><?php if(!$quotes):?><tr><td colspan="8">Ende nuk ka oferta të ruajtura.</td></tr><?php endif;?><?php foreach($quotes as $q):?><tr><td><b><?=h($q['quote_number'])?></b></td><td><?=h($q['customer_name'])?><br><small><?=h($q['customer_phone'])?></small></td><td><?=h($q['vehicle_name'])?></td><td><?=date('d.m.Y',strtotime($q['start_date']))?> – <?=date('d.m.Y',strtotime($q['end_date']))?></td><td><b><?=money($q['total'])?></b></td><td><span class="pill <?=h($q['status'])?>"><?=h($q['status'])?></span></td><td><?=date('d.m.Y',strtotime($q['valid_until']))?></td><td><a class="btn dark" href="?view=<?=(int)$q['id']?>">Hap ofertën</a></td></tr><?php endforeach;?></tbody></table></div></section>
<?php endif;?>
</div><script>
(function(){const vehicle=document.getElementById('vehicle'),daily=document.getElementById('daily'),start=document.getElementById('start'),end=document.getElementById('end'),discount=document.getElementById('discount'),dtype=document.getElementById('dtype'),calc=document.getElementById('calculation');if(!calc)return;const eur=n=>'€'+Number(n||0).toFixed(2);function update(){const days=start.value&&end.value?Math.max(0,Math.round((new Date(end.value+'T00:00:00')-new Date(start.value+'T00:00:00'))/86400000)):0;const rate=Math.max(0,Number(daily.value)||0),sub=days*rate,dv=Math.max(0,Number(discount.value)||0),off=dtype.value==='percent'?sub*Math.min(100,dv)/100:Math.min(sub,dv);let extras=0;document.querySelectorAll('input[name="extras[]"]:checked').forEach(x=>extras+=Number(x.dataset.price||0)*(x.dataset.type==='per_day'?days:1));calc.innerHTML='<div>Ditë qiraje: <b>'+days+'</b></div><div>Qiraja: <b>'+eur(sub)+'</b></div><div>Zbritja: <b>−'+eur(off)+'</b></div><div>Shërbime shtesë: <b>'+eur(extras)+'</b></div><hr><div style="font-size:23px;font-weight:bold;color:#14263c">TOTALI: '+eur(Math.max(0,sub-off)+extras)+'</div>';}vehicle.addEventListener('change',()=>{const o=vehicle.options[vehicle.selectedIndex];if(o&&o.dataset.price)daily.value=o.dataset.price;update();});[daily,start,end,discount,dtype,...document.querySelectorAll('input[name="extras[]"]')].forEach(x=>x.addEventListener('input',update));document.querySelectorAll('input[name="extras[]"]').forEach(x=>x.addEventListener('change',update));update();})();
</script></div></body></html>