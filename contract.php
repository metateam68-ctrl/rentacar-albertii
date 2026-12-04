<?php
declare(strict_types=1);
session_start();
if (empty($_SESSION['admin_id'])) { http_response_code(403); exit('Vetëm stafi i autorizuar mund të hapë kontratat.'); }
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function h($v): string { return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
function money($v): string { return number_format((float)$v,2,'.',''); }
$id=(int)($_GET['id']??0);
$q=$pdo->prepare('SELECT b.*,v.name AS vehicle,v.daily_price,v.plate_number AS vehicle_plate,v.model_year AS fleet_year,v.vin AS fleet_vin,v.color AS fleet_color,v.fuel AS fleet_fuel,v.transmission AS fleet_transmission,v.registration_expiry AS fleet_registration_expiry FROM bookings b LEFT JOIN vehicles v ON v.id=b.vehicle_id WHERE b.id=?');
$q->execute([$id]); $b=$q->fetch();
if(!$b){http_response_code(404);exit('Rezervimi nuk u gjet.');}
$pdo->exec("CREATE TABLE IF NOT EXISTS booking_details (
 booking_id INT PRIMARY KEY, birth_date DATE NULL, birth_place VARCHAR(150) NULL, personal_id VARCHAR(80) NULL,
 nationality VARCHAR(100) NULL, address TEXT NULL, licence_no VARCHAR(100) NULL, licence_category VARCHAR(80) NULL,
 licence_expiry DATE NULL, emergency_contact VARCHAR(100) NULL, extra_driver VARCHAR(160) NULL,
 extra_driver_licence VARCHAR(100) NULL, extra_driver_expiry DATE NULL, vehicle_year VARCHAR(10) NULL,
 vin VARCHAR(80) NULL, vehicle_color VARCHAR(60) NULL, vehicle_fuel VARCHAR(40) NULL, vehicle_transmission VARCHAR(40) NULL,
 registration_expiry DATE NULL, green_card VARCHAR(10) NULL, equipment TEXT NULL, cross_border VARCHAR(10) NULL,
 allowed_countries VARCHAR(255) NULL, km_limit VARCHAR(80) NULL, pickup_time VARCHAR(10) NULL, return_time VARCHAR(10) NULL,
 pickup_location VARCHAR(160) NULL, return_location VARCHAR(160) NULL, pickup_km VARCHAR(30) NULL, return_km VARCHAR(30) NULL,
 pickup_fuel VARCHAR(30) NULL, return_fuel VARCHAR(30) NULL, extras DECIMAL(10,2) NOT NULL DEFAULT 0,
 paid DECIMAL(10,2) NOT NULL DEFAULT 0, payment_method VARCHAR(40) NULL, deposit DECIMAL(10,2) NOT NULL DEFAULT 0,
 deposit_method VARCHAR(40) NULL, excess DECIMAL(10,2) NOT NULL DEFAULT 0, notes TEXT NULL, damage_check TEXT NULL,
 representative VARCHAR(160) NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$priceColumn=$pdo->query("SHOW COLUMNS FROM booking_details LIKE 'agreed_daily_price'")->fetch();
if(!$priceColumn)$pdo->exec("ALTER TABLE booking_details ADD COLUMN agreed_daily_price DECIMAL(10,2) NULL");
$dq=$pdo->prepare('SELECT * FROM booking_details WHERE booking_id=?');$dq->execute([$id]);$d=$dq->fetch()?:[];
$inspection=[];$inspectionTable=$pdo->query("SHOW TABLES LIKE 'rental_inspections'")->fetchColumn();
if($inspectionTable){$iq=$pdo->prepare('SELECT * FROM rental_inspections WHERE booking_id=?');$iq->execute([$id]);$inspection=$iq->fetch()?:[];}
function damageLabels(array $row,string $side):array{$raw=json_decode((string)($row[$side.'_damage_map']??'[]'),true);return is_array($raw)?$raw:[];}
$pickupMarks=damageLabels($inspection,'pickup');$returnMarks=damageLabels($inspection,'return');
$viewNames=['lart'=>'Nga lart','para'=>'Përpara','prapa'=>'Prapa','majtas'=>'Ana majtas','djathtas'=>'Ana djathtas'];

$eq=$pdo->prepare('SELECT name_snapshot,pricing_type,unit_price,quantity,line_total FROM booking_extras WHERE booking_id=? ORDER BY id');$eq->execute([$id]);$selectedExtras=$eq->fetchAll();$selectedExtrasTotal=array_sum(array_map(fn($x)=>(float)$x['line_total'],$selectedExtras));
$cq=$pdo->prepare('SELECT * FROM customers WHERE phone=? ORDER BY id DESC LIMIT 1');$cq->execute([$b['phone']]);$customer=$cq->fetch()?:[];
$fields=['birth_date','birth_place','personal_id','nationality','address','licence_no','licence_category','licence_expiry','emergency_contact','extra_driver','extra_driver_licence','extra_driver_expiry','vehicle_year','vin','vehicle_color','vehicle_fuel','vehicle_transmission','registration_expiry','green_card','equipment','cross_border','allowed_countries','km_limit','pickup_time','return_time','pickup_location','return_location','pickup_km','return_km','pickup_fuel','return_fuel','agreed_daily_price','extras','paid','payment_method','deposit','deposit_method','excess','notes','damage_check','representative'];
$defaults=['birth_date'=>$customer['birth_date']??'','personal_id'=>$customer['personal_id']??'','address'=>$customer['address']??''];
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['csrf']??'',$_POST['csrf']??'')){http_response_code(403);exit('Kërkesë e pavlefshme.');}
 $values=[];foreach($fields as $f){$v=trim((string)($_POST[$f]??''));$values[$f]=($v===''?null:$v);}foreach(['agreed_daily_price','extras','paid','deposit','excess'] as $numericField){$values[$numericField]=($values[$numericField]===null)?0:(float)$values[$numericField];}
 $values['booking_id']=$id;
 $cols=array_merge(['booking_id'],$fields);
 $updates=implode(',',array_map(fn($f)=>"$f=VALUES($f)",$fields));
 $sql='INSERT INTO booking_details('.implode(',',$cols).') VALUES('.implode(',',array_fill(0,count($cols),'?')).') ON DUPLICATE KEY UPDATE '.$updates;
 $pdo->prepare($sql)->execute(array_map(fn($f)=>$values[$f],$cols));
 header('Location: contract.php?id='.$id);exit;
}
foreach($defaults as $k=>$v){if(empty($d[$k]) && $v!=='')$d[$k]=$v;}
$days=max(1,(int)((strtotime($b['end_date'])-strtotime($b['start_date']))/86400));
$daily=(float)($d['agreed_daily_price']??$b['daily_price']);$manualExtras=(float)($d['extras']??0);$extras=$manualExtras+$selectedExtrasTotal;$total=$days*$daily+$extras;
$paid=(float)($d['paid']??0);$remaining=max(0,$total-$paid);
$edit=isset($_GET['edit']);
function val($d,$k,$fallback=''): string { return h($d[$k]??$fallback); }
$csrf=$_SESSION['csrf']??=bin2hex(random_bytes(32));
?>
<!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Kontrata #<?=h($id)?> – RENT A CAR ALBERTI</title>
<style>
:root{--navy:#102b49;--gold:#c99836;--line:#cbd3dc;--ink:#172536}*{box-sizing:border-box}body{margin:0;background:#eef1f4;color:var(--ink);font:12px Arial,sans-serif}.toolbar{max-width:210mm;margin:18px auto;display:flex;gap:10px;justify-content:flex-end}.btn{background:var(--navy);color:#fff;border:0;padding:11px 17px;border-radius:5px;text-decoration:none;font-weight:bold;cursor:pointer}.btn.gold{background:var(--gold);color:#172536}.sheet{width:210mm;min-height:297mm;margin:0 auto 20px;background:#fff;padding:11mm 12mm;box-shadow:0 5px 24px #0002}.head{display:flex;justify-content:space-between;gap:20px;background:var(--navy);color:white;padding:15px 17px;border-bottom:5px solid var(--gold)}.head h1{font-size:17px;margin:0 0 5px}.head p{margin:4px 0;color:#e5edf5;font-size:10px}.head .right{text-align:right}.head .right h2{font-size:15px;margin:0 0 8px}.section-title{font-weight:bold;color:var(--navy);font-size:12px;border-bottom:2px solid var(--navy);padding:10px 0 5px;margin:8px 0 5px}.grid{display:grid;grid-template-columns:1fr 1fr;gap:0 12px}.field{display:flex;gap:5px;align-items:baseline;border-bottom:1px solid var(--line);padding:5px 2px;min-height:25px}.field span{color:#526170}.field b{font-weight:700}.table{width:100%;border-collapse:collapse;margin:5px 0}.table th,.table td{border:1px solid var(--line);padding:6px;text-align:left}.table th{background:#eaf0f6;color:var(--navy)}.checks{display:grid;grid-template-columns:repeat(4,1fr);gap:7px;border:1px solid var(--line);padding:9px}.box{border:1px solid var(--line);padding:9px;margin-top:7px}.terms p{margin:5px 0;line-height:1.35;text-align:justify}.sign{display:flex;justify-content:space-between;gap:35px;margin:32px 10px 5px}.sign div{width:48%;border-top:1px solid #333;text-align:center;padding-top:7px}.muted{color:#687786;font-size:10px}.editform{max-width:1100px;margin:20px auto;background:#fff;padding:25px;border-radius:10px}.editform h2{color:var(--navy)}.formgrid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}.formgrid label{display:block;font-weight:bold;font-size:12px}.formgrid input,.formgrid select,.formgrid textarea{width:100%;padding:9px;margin-top:5px;border:1px solid var(--line);border-radius:4px;font:inherit}.wide{grid-column:1/-1}.hint{background:#fff6df;padding:10px;border-left:4px solid var(--gold);line-height:1.4}
@media print{body{background:#fff}.toolbar,.editform{display:none!important}.sheet{margin:0;width:210mm;min-height:297mm;box-shadow:none;padding:9mm 10mm;page-break-after:always}@page{size:A4;margin:0}}
@media(max-width:800px){.sheet{width:100%;padding:15px}.formgrid{grid-template-columns:1fr 1fr}.head{flex-direction:column}.head .right{text-align:left}.checks{grid-template-columns:1fr 1fr}}
</style></head><body>
<?php if($edit): ?>
<div class="editform"><a class="btn" href="contract.php?id=<?=$id?>">← Kthehu te dokumenti</a><h2>Plotëso të dhënat e kontratës #<?=h($id)?></h2><p class="hint">Të dhënat që dihen nga rezervimi dhe profili i klientit ruhen automatikisht. Plotëso vetëm fushat që mungojnë; pas ruajtjes dokumenti përgatitet për printim.</p>
<form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>">
<?php
$groups=[
'Klienti dhe shoferi'=>['birth_date'=>'Data e lindjes','birth_place'=>'Vendi i lindjes','personal_id'=>'Nr. personal / ID','nationality'=>'Shtetësia','address'=>'Adresa e plotë','licence_no'=>'Nr. patentës','licence_category'=>'Kategoria e patentës','licence_expiry'=>'Skadon patenta','emergency_contact'=>'Kontakt emergjent','extra_driver'=>'Shoferi shtesë – emri','extra_driver_licence'=>'Patenta e shoferit shtesë','extra_driver_expiry'=>'Skadon patenta shtesë'],
'Automjeti'=>['agreed_daily_price'=>'Çmimi i dakorduar / ditë (€)','vehicle_year'=>'Viti i prodhimit','vin'=>'Nr. shasisë (VIN)','vehicle_color'=>'Ngjyra','vehicle_fuel'=>'Karburanti','vehicle_transmission'=>'Transmisioni','registration_expiry'=>'Regjistrimi deri më','green_card'=>'Karton i gjelbër / sigurim','equipment'=>'Pajisjet e dorëzuara','cross_border'=>'Dalja jashtë Kosovës','allowed_countries'=>'Shtetet e lejuara','km_limit'=>'Limiti i kilometrave'],
'Marrja dhe kthimi'=>['pickup_time'=>'Ora e marrjes','return_time'=>'Ora e kthimit','pickup_location'=>'Vendi i marrjes','return_location'=>'Vendi i kthimit','pickup_km'=>'KM në marrje','return_km'=>'KM në kthim','pickup_fuel'=>'Derivati në marrje','return_fuel'=>'Derivati në kthim'],
'Pagesa dhe kontrolli'=>['extras'=>'Shtesa (€)','paid'=>'Shuma e paguar (€)','payment_method'=>'Mënyra e pagesës','deposit'=>'Depozita (€)','deposit_method'=>'Mënyra e depozitës','excess'=>'Franshiza / përgjegjësia (€)','damage_check'=>'Kontrolli i dëmtimeve / checklist','notes'=>'Vërejtje dhe dëmtime ekzistuese','representative'=>'Përfaqësuesi i biznesit']
];
foreach($groups as $heading=>$items){echo '<h3>'.h($heading).'</h3><div class="formgrid">';foreach($items as $key=>$label){$value=$d[$key]??'';$type=(str_contains($key,'date')||str_contains($key,'expiry'))?'date':'text';if(in_array($key,['green_card','cross_border'])){echo '<label>'.h($label).'<select name="'.h($key).'"><option value="">Zgjidh</option><option '.(($value==='Po')?'selected':'').'>Po</option><option '.(($value==='Jo')?'selected':'').'>Jo</option></select></label>';continue;}if(in_array($key,['equipment','damage_check','notes'])){echo '<label class="wide">'.h($label).'<textarea name="'.h($key).'" rows="2">'.h($value).'</textarea></label>';continue;}if(in_array($key,['extras','paid','deposit','excess']))$type='number';echo '<label>'.h($label).'<input name="'.h($key).'" type="'.$type.'" '.($type==='number'?'step="0.01" min="0"':'').' value="'.h($value).'"></label>';}echo '</div>';}
?><button class="btn gold" type="submit">Ruaj të dhënat dhe përgatit kontratën</button></form></div>
<?php else: ?>
<div class="toolbar"><a class="btn" href="contract.php?id=<?=$id?>&edit=1">✎ Plotëso / Ndrysho të dhënat</a><a class="btn" href="authorization.php?id=<?=$id?>" target="_blank">Hap autorizimin</a><button class="btn gold" onclick="window.print()">Printo kontratën / Ruaj PDF</button></div>
<div class="sheet">
<div class="head"><div><img class="brand-logo" style="width:245px;margin-bottom:9px" src="https://raw.githubusercontent.com/metateam68-ctrl/rentacar-albertii/main/assets/alberti-logo.svg" alt="PREMIUM RENT ALBERTI"><h1>RENT A CAR ALBERTI SH.P.K.</h1><p>Xërxë – Rahovec, Republika e Kosovës · NUI: 810132225</p><p>Tel / Viber / WhatsApp: 044 548 111 | 049 424 111 | 043 543 145</p></div><div class="right"><h2>KONTRATË PËR QIRA TË AUTOMJETIT</h2><b>Nr. <?=h($id)?> / <?=date('Y')?></b><p>Data e lidhjes: <?=date('d.m.Y')?> · Vendi: Xërxë, Rahovec</p></div></div>
<div class="section-title">1. TË DHËNAT E QIRAMARRËSIT (KLIENTIT) DHE SHOFERIT SHTESË</div>
<div class="grid">
<div class="field"><span>Emri dhe mbiemri:</span><b><?=h($b['customer_name'])?></b></div><div class="field"><span>Data / vendi i lindjes:</span><b><?=val($d,'birth_date')?> <?=val($d,'birth_place')?></b></div>
<div class="field"><span>Letërnjoftim / Pasaportë:</span><b><?=val($d,'personal_id')?></b></div><div class="field"><span>Nr. personal (ID):</span><b><?=val($d,'personal_id')?></b></div>
<div class="field"><span>Shtetësia:</span><b><?=val($d,'nationality')?></b></div><div class="field"><span>Adresa:</span><b><?=val($d,'address')?></b></div>
<div class="field"><span>Nr. patentë shoferit:</span><b><?=val($d,'licence_no')?></b></div><div class="field"><span>Kategoria / skadimi:</span><b><?=val($d,'licence_category')?> / <?=val($d,'licence_expiry')?></b></div>
<div class="field"><span>Telefoni:</span><b><?=h($b['phone'])?></b></div><div class="field"><span>Email / kontakt emergjent:</span><b><?=h($b['email']??'')?> / <?=val($d,'emergency_contact')?></b></div>
<div class="field"><span>Shoferi shtesë:</span><b><?=val($d,'extra_driver')?></b></div><div class="field"><span>Patenta shtesë / skadimi:</span><b><?=val($d,'extra_driver_licence')?> / <?=val($d,'extra_driver_expiry')?></b></div>
</div>
<div class="section-title">2. TË DHËNAT E AUTOMJETIT ME QIRA</div><div class="grid">
<div class="field"><span>Marka dhe modeli:</span><b><?=h($b['vehicle']??'')?></b></div><div class="field"><span>Targat:</span><b><?=val($d,'plate_number',$b['vehicle_plate']??'________________')?></b></div>
<div class="field"><span>Viti:</span><b><?=val($d,'vehicle_year',$b['fleet_year']??'')?></b></div><div class="field"><span>Nr. shasisë (VIN):</span><b><?=val($d,'vin',$b['fleet_vin']??'')?></b></div>
<div class="field"><span>Ngjyra:</span><b><?=val($d,'vehicle_color',$b['fleet_color']??'')?></b></div><div class="field"><span>Karburanti / marshi:</span><b><?=val($d,'vehicle_fuel',$b['fleet_fuel']??'')?> / <?=val($d,'vehicle_transmission',$b['fleet_transmission']??'')?></b></div>
<div class="field"><span>Regjistrimi deri më:</span><b><?=val($d,'registration_expiry',$b['fleet_registration_expiry']??'')?></b></div><div class="field"><span>Karton i gjelbër / sigurim:</span><b><?=val($d,'green_card')?></b></div>
<div class="field"><span>Pajisjet e dorëzuara:</span><b><?=val($d,'equipment')?></b></div><div class="field"><span>Dalja jashtë shtetit:</span><b><?=val($d,'cross_border')?> <?=val($d,'allowed_countries')?></b></div>
<div class="field"><span>Limiti i kilometrave:</span><b><?=val($d,'km_limit')?></b></div><div class="field"><span>Çmimi ditor:</span><b><?=money($daily)?> €</b></div>
</div>
<div class="section-title">3. KOHËZGJATJA E QIRASË, KILOMETRAT DHE DERIVATET</div>
<table class="table"><tr><th>Parametri</th><th>Në dorëzim (marrje)</th><th>Në kthim</th></tr>
<tr><td>Data dhe ora</td><td><?=h(date('d.m.Y',strtotime($b['start_date'])))?> · <?=val($d,'pickup_time')?></td><td><?=h(date('d.m.Y',strtotime($b['end_date'])))?> · <?=val($d,'return_time')?></td></tr>
<tr><td>Vendi</td><td><?=val($d,'pickup_location')?></td><td><?=val($d,'return_location')?></td></tr>
<tr><td>Kilometrat</td><td><?=val($d,'pickup_km')?> km</td><td><?=val($d,'return_km')?> km</td></tr>
<tr><td>Derivati</td><td><?=val($inspection,'pickup_fuel',val($d,'pickup_fuel'))?></td><td><?=val($inspection,'return_fuel',val($d,'return_fuel'))?></td></tr></table>
<?php if($pickupMarks||$returnMarks||!empty($inspection['pickup_checked_at'])||!empty($inspection['return_checked_at'])):?>
<div class="section-title">4. GJENDJA VIZUALE E AUTOMJETIT DHE DËMTIMET</div>
<div class="grid">
<div class="box"><b>Në dorëzim</b><p>Nafta: <?=val($inspection,'pickup_fuel','—')?> · KM: <?=val($inspection,'pickup_km','—')?></p>
<?php if($pickupMarks):?><b>Shenjat e regjistruara:</b><ul><?php foreach($pickupMarks as $m):?><li><?=h($m['kind']??'Dëmtim')?> – <?=h($viewNames[$m['view']??'']??'Pozicion tjetër')?></li><?php endforeach;?></ul><?php else:?><p class="muted">Nuk janë shënuar dëmtime në skicë.</p><?php endif;?><?=!empty($inspection['pickup_condition'])?'<p>'.nl2br(h($inspection['pickup_condition'])).'</p>':''?></div>
<div class="box"><b>Në kthim</b><p>Nafta: <?=val($inspection,'return_fuel','—')?> · KM: <?=val($inspection,'return_km','—')?></p>
<?php if($returnMarks):?><b>Shenjat e regjistruara:</b><ul><?php foreach($returnMarks as $m):?><li><?=h($m['kind']??'Dëmtim')?> – <?=h($viewNames[$m['view']??'']??'Pozicion tjetër')?></li><?php endforeach;?></ul><?php else:?><p class="muted">Nuk janë shënuar dëmtime në skicë.</p><?php endif;?><?=!empty($inspection['return_condition'])?'<p>'.nl2br(h($inspection['return_condition'])).'</p>':''?></div></div>
<?php endif;?>
<div class="section-title">4. TARIFAT, SHËRBIMET SHTESË, PAGESA DHE DEPOZITA</div>
<?php if($selectedExtras):?><table class="table"><tr><th>Shërbimi shtesë</th><th>Çmimi</th><th>Sasia</th><th>Gjithsej</th></tr><?php foreach($selectedExtras as $sx):?><tr><td><?=h($sx['name_snapshot'])?></td><td><?=(float)$sx['unit_price']>0?money($sx['unit_price']).' €'.($sx['pricing_type']==='per_day'?' / ditë':''):'Sipas marrëveshjes'?></td><td><?=h($sx['quantity'])?></td><td><?=(float)$sx['line_total']>0?money($sx['line_total']).' €':'Konfirmohet nga stafi'?></td></tr><?php endforeach;?></table><?php endif;?>
<div class="grid">
<div class="field"><span>Numri i ditëve:</span><b><?=$days?> ditë</b></div><div class="field"><span>Çmimi ditor:</span><b><?=money($daily)?> €</b></div>
<div class="field"><span>Shtesa:</span><b><?=money($extras)?> €</b></div><div class="field"><span>Totali i qirasë:</span><b><?=money($total)?> €</b></div>
<div class="field"><span>Shuma e paguar:</span><b><?=money($paid)?> € (<?=val($d,'payment_method')?>)</b></div><div class="field"><span>Mbetja për pagesë:</span><b><?=money($remaining)?> €</b></div>
<div class="field"><span>Depozita / mënyra:</span><b><?=money($d['deposit']??0)?> € / <?=val($d,'deposit_method')?></b></div><div class="field"><span>Franshiza / përgjegjësia:</span><b><?=money($d['excess']??0)?> €</b></div>
</div>
<div class="section-title">5. INSPEKTIMI VIZUAL DHE TEKNIK I AUTOMJETIT</div><div class="checks"><?php foreach(['Xhami i përparmë / pasëm','Parakolpi i përparmë','Parakolpi i pasëm','Dritat / stopat / sinjalet','Dyert dhe pasqyrat majtas','Dyert dhe pasqyrat djathtas','Tavani dhe kofano','Gomat dhe fellnet','Enterieri / ulëset','Klima / radio / ekrani','Pastërtia e brendshme','Pastërtia e jashtme'] as $x):?><div>☐ <?=h($x)?></div><?php endforeach;?></div>
<div class="box"><b>Vërejtje / gërvishtje ekzistuese në marrje:</b><p><?=nl2br(val($d,'notes','Pa shënime të regjistruara.'))?></p><b>Kontrolli shtesë:</b><p><?=nl2br(val($d,'damage_check'))?></p></div>
<div class="section-title">6. KUSHTET E PËRGJITHSHME DHE PËRGJEGJËSITË LIGJORE</div><div class="terms">
<p><b>Neni 1 – Dorëzimi dhe kthimi.</b> Qiramarrësi pranon automjetin në gjendje të rregullt teknike, të pastër dhe me dokumentacionin përkatës. Automjeti duhet të kthehet në datën, orën dhe vendin e caktuar në këtë kontratë. Vonesa mbi 60 minuta pa njoftim dhe miratim paraprak tarifohet si një ditë e plotë shtesë. Vazhdimi kërkohet dhe paguhet së paku 24 orë para skadimit.</p>
<p><b>Neni 2 – Kushtet e drejtimit dhe ndalesat.</b> Automjeti mund të drejtohet vetëm nga qiramarrësi dhe shoferi shtesë i shënuar, me patentë valide. Ndalohet dhënia e automjetit personave të tretë, drejtimi nën ndikimin e alkoolit/narkotikëve, përdorimi për gara ose veprimtari të paligjshme dhe dalja jashtë Kosovës pa leje me shkrim të qiradhënësit.</p>
<p><b>Neni 3 – Karburanti dhe pastërtia.</b> Automjeti kthehet me nivelin e njëjtë të karburantit si në marrje. Në rast mungese, qiramarrësi paguan diferencën dhe tarifën administrative të mbushjes prej 10 €. Për ndotje të rëndë të brendshme mund të aplikohet tarifë pastrimi 30–80 €, sipas gjendjes dhe njoftimit paraprak.</p>
<p><b>Neni 4 – Gjobat dhe parkimi.</b> Qiramarrësi mban përgjegjësi për gjobat e trafikut, parkimit dhe taksat rrugore të shkaktuara gjatë periudhës së qirasë, përfshirë ato që arrijnë pas përfundimit të kontratës.</p>
<p><b>Neni 5 – Aksidentet, dëmtimet dhe sigurimi.</b> Në rast aksidenti, vjedhjeje ose dëmtimi, qiramarrësi njofton menjëherë Policinë e Kosovës (192) dhe qiradhënësin, siguron raportin zyrtar dhe nuk e braktis automjetin. Përjashtimet e sigurimit dhe përgjegjësia për dëmet zbatohen sipas policës dhe kushteve të shkruara të sigurimit.</p>
<p><b>Neni 6 – Depozita e sigurisë.</b> Depozita mbahet si garanci për detyrimet kontraktuale dhe kthehet pas kontrollit të automjetit, karburantit dhe detyrimeve të hapura. Dëmet ose gjobat e dokumentuara mund të zbriten nga depozita.</p>
<p><b>Neni 7 – Zgjidhja e kontesteve.</b> Palët deklarojnë se i kanë lexuar dhe kuptuar kushtet. Mosmarrëveshjet zgjidhen fillimisht me marrëveshje; në të kundërtën, kompetente është gjykata përkatëse në Republikën e Kosovës.</p></div>
<div class="box"><b>DEKLARATË:</b> Me nënshkrim, qiramarrësi konfirmon se të dhënat janë kontrolluar, e ka pranuar automjetin dhe pajtohet me kushtet e kësaj kontrate.</div>
<div class="sign"><div>PËR QIRADHËNËSIN<br><br><?=val($d,'representative','RENT A CAR ALBERTI SH.P.K.')?><br>Nënshkrimi dhe vula</div><div>QIRAMARRËSI (KLIENTI)<br><br><?=h($b['customer_name'])?><br>Nënshkrimi</div></div>
<p class="muted">Dokumenti i gjeneruar nga sistemi për rezervimin #<?=h($id)?>. Kontrolloni të gjitha fushat dhe plotësoni ato që mungojnë para nënshkrimit.</p>
</div><?php endif;?></body></html>