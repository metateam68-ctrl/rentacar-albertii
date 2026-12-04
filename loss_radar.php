<?php
declare(strict_types=1);
session_start();
if(empty($_SESSION['admin_id'])){http_response_code(403);exit('Vetëm administratori mund të hapë Radarin e Humbjeve.');}
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function hasTable(PDO $pdo,string $name):bool{$q=$pdo->prepare('SHOW TABLES LIKE ?');$q->execute([$name]);return (bool)$q->fetchColumn();}
$today=date('Y-m-d');$now=date('Y-m-d H:i:s');$alerts=[];
$pendingQ=$pdo->prepare("SELECT id,customer_name,phone,start_date,end_date,created_at FROM bookings WHERE status='pending' AND created_at < DATE_SUB(?,INTERVAL 24 HOUR) ORDER BY created_at ASC LIMIT 100");
$pendingQ->execute([$now]);$pending=$pendingQ->fetchAll();
foreach($pending as $r){$alerts[]=['level'=>'warning','type'=>'Rezervim pa konfirmim','title'=>'Rezervimi #'.$r['id'].' · '.($r['customer_name']??'Klient'),'detail'=>'Në pritje mbi 24 orë · '.($r['phone']??''),'date'=>$r['created_at'],'link'=>'?admin=bookings'];}
$lateQ=$pdo->prepare("SELECT b.id,b.customer_name,b.phone,b.end_date,v.name vehicle,v.plate_number FROM bookings b LEFT JOIN vehicles v ON v.id=b.vehicle_id WHERE b.status IN ('confirmed','ready','active','return_inspection') AND b.end_date < ? ORDER BY b.end_date ASC LIMIT 100");
$lateQ->execute([$today]);$late=$lateQ->fetchAll();
foreach($late as $r){$alerts[]=['level'=>'danger','type'=>'Kthim i vonuar','title'=>'Rezervimi #'.$r['id'].' · '.($r['customer_name']??'Klient'),'detail'=>($r['vehicle']??'Vetura'). ' '.($r['plate_number']??'').' · '.($r['phone']??''),'date'=>$r['end_date'],'link'=>'returns.php'];}
$openEvents=[];
if(hasTable($pdo,'vehicle_events')){
 $openEvents=$pdo->query("SELECT e.id,e.event_type,e.event_date,e.description,e.cost,e.status,v.name vehicle,v.plate_number FROM vehicle_events e JOIN vehicles v ON v.id=e.vehicle_id WHERE LOWER(COALESCE(e.status,'open')) NOT IN ('closed','done','completed','resolved') ORDER BY e.event_date ASC LIMIT 100")->fetchAll();
 foreach($openEvents as $r){$alerts[]=['level'=>'warning','type'=>'Problem i hapur i veturës','title'=>($r['vehicle']??'Vetura').' '.($r['plate_number']??''),'detail'=>($r['description']??''). ' · Kosto e regjistruar €'.number_format((float)$r['cost'],2),'date'=>$r['event_date'],'link'=>'manage.php?tab=fleet'];}
}
$docs=[];
if(hasTable($pdo,'vehicle_documents')){
 $docs=$pdo->query("SELECT d.id,d.document_type,d.expiry_date,v.name vehicle,v.plate_number FROM vehicle_documents d JOIN vehicles v ON v.id=d.vehicle_id WHERE d.expiry_date IS NOT NULL AND d.expiry_date<=DATE_ADD(CURDATE(),INTERVAL 14 DAY) ORDER BY d.expiry_date ASC LIMIT 100")->fetchAll();
 foreach($docs as $r){$expired=$r['expiry_date']<$today;$alerts[]=['level'=>$expired?'danger':'warning','type'=>$expired?'Dokument i skaduar':'Dokument skadon së shpejti','title'=>($r['vehicle']??'Vetura').' '.($r['plate_number']??''),'detail'=>$r['document_type'].' · Skadon: '.$r['expiry_date'],'date'=>$r['expiry_date'],'link'=>'vehicle_documents.php'];}
}
$receivables=[];
$extrasExists=hasTable($pdo,'booking_extras');
$extraJoin=$extrasExists?"LEFT JOIN (SELECT booking_id,SUM(line_total) extras_total FROM booking_extras GROUP BY booking_id) ex ON ex.booking_id=b.id":"";
$extraSelect=$extrasExists?"COALESCE(ex.extras_total,0)":"0";
$receivableSql="SELECT b.id,b.customer_name,b.phone,b.start_date,b.end_date,b.status,v.name vehicle,v.plate_number,COALESCE(v.daily_price,0) daily_price,{$extraSelect} extras_total,COALESCE(p.paid,0) paid,GREATEST(0,(GREATEST(1,DATEDIFF(b.end_date,b.start_date))*COALESCE(v.daily_price,0))+{$extraSelect}-COALESCE(p.paid,0)) balance FROM bookings b LEFT JOIN vehicles v ON v.id=b.vehicle_id {$extraJoin} LEFT JOIN (SELECT booking_id,SUM(amount) paid FROM payments GROUP BY booking_id) p ON p.booking_id=b.id WHERE b.status<>'cancelled' AND b.vehicle_id IS NOT NULL HAVING balance>0.009 ORDER BY (b.end_date<CURDATE()) DESC,b.end_date ASC LIMIT 100";
$receivables=$pdo->query($receivableSql)->fetchAll();
$pastDueReceivables=array_values(array_filter($receivables,fn($r)=>$r['end_date']<$today));
foreach($pastDueReceivables as $r){$alerts[]=['level'=>'danger','type'=>'Pagesë e papërfunduar','title'=>'Rezervimi #'.$r['id'].' · '.($r['customer_name']??'Klient'),'detail'=>($r['vehicle']??'Vetura').' · Mbetja indikative €'.number_format((float)$r['balance'],2).' · '.($r['phone']??''),'date'=>$r['end_date'],'link'=>'receivables.php'];}
usort($alerts,function($a,$b){$rank=['danger'=>0,'warning'=>1];return ($rank[$a['level']]??2)<=>($rank[$b['level']]??2) ?: strcmp((string)$a['date'],(string)$b['date']);});
$danger=count(array_filter($alerts,fn($a)=>$a['level']==='danger'));
$warning=count($alerts)-$danger;
$openCost=array_sum(array_map(fn($r)=>(float)$r['cost'],$openEvents));
$balanceTotal=array_sum(array_map(fn($r)=>(float)$r['balance'],$receivables));
?><!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Radari i Humbjeve – ALBERTI</title><style>
*{box-sizing:border-box}body{margin:0;background:#f1f4f8;color:#1b2d42;font:14px Arial,sans-serif}.wrap{max-width:1250px;margin:0 auto;padding:24px}.top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:20px}.top a,.btn{display:inline-block;padding:10px 14px;background:#172b43;color:#fff;text-decoration:none;border-radius:9px}.intro{color:#607086;line-height:1.55}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin:18px 0}.card{background:#fff;border:1px solid #e0e6ed;border-radius:14px;padding:17px;box-shadow:0 3px 12px #172b4308}.k{color:#68788d;font-size:12px}.v{font-size:28px;font-weight:700;margin:8px 0 3px}.small{font-size:12px;color:#68788d}.section{font-size:18px;margin:24px 0 10px}.alert{background:#fff;border:1px solid #e0e6ed;border-left:5px solid #d99a2b;border-radius:10px;padding:14px;margin:9px 0;display:flex;justify-content:space-between;gap:12px;align-items:center}.alert.danger{border-left-color:#c94a4a}.alert a{color:#1b5d91;font-weight:700;text-decoration:none;white-space:nowrap}.tag{font-size:11px;font-weight:700;text-transform:uppercase;color:#98651b}.danger .tag{color:#b23b3b}.empty{padding:24px;text-align:center;color:#55715f;background:#fff;border-radius:12px}.note{background:#fff8e8;border:1px solid #f0dfb8;padding:14px;border-radius:10px;color:#705622;line-height:1.5;margin-top:18px}@media(max-width:600px){.wrap{padding:14px}.alert{align-items:flex-start;flex-direction:column}.alert a{white-space:normal}.v{font-size:24px}}
</style></head><body><main class="wrap">
<div class="top"><div><h1 style="margin:0 0 6px">◈ RADARI I HUMBJEVE</h1><div class="intro">Sinjalizon para se një problem i vogël të kthehet në humbje për biznesin.</div></div><a href="index.php?admin=1">← Paneli kryesor</a></div>
<div class="grid">
 <div class="card"><div class="k">Sinjale urgjente</div><div class="v" style="color:#bd4545"><?=count(array_filter($alerts,fn($a)=>$a['level']==='danger'))?></div><div class="small">Kthime, pagesa ose dokumente me afat të kaluar</div></div>
 <div class="card"><div class="k">Sinjale për kontroll</div><div class="v"><?=number_format($warning)?></div><div class="small">Rezervime pa konfirmim, servis dhe afate</div></div>
 <div class="card"><div class="k">Mbetje pagesash indikative</div><div class="v">€<?=number_format($balanceTotal,2)?></div><div class="small"><?=count($receivables)?> rezervime me bilanc të pambuluar</div></div>
 <div class="card"><div class="k">Kosto në probleme të hapura</div><div class="v">€<?=number_format($openCost,2)?></div><div class="small"><?=count($openEvents)?> raste me status jo të mbyllur</div></div>
</div>
<h2 class="section">Sinjalet që kërkojnë vëmendje</h2>
<?php if(!$alerts):?><div class="empty">Nuk u gjet asnjë sinjal sipas kontrolleve aktuale. Vazhdoni kështu!</div><?php else:foreach($alerts as $a):?><div class="alert <?=$a['level']==='danger'?'danger':''?>"><div><div class="tag"><?=h($a['type'])?></div><strong><?=h($a['title'])?></strong><div class="small"><?=h($a['detail'])?> · <?=h($a['date'])?></div></div><a href="<?=h($a['link'])?>">Hap regjistrimin →</a></div><?php endforeach;endif;?>
<div class="note"><strong>Si t'i lexosh shifrat:</strong> Ky radar është kontroll ndihmës, jo raport kontabël dhe nuk provon vetvetiu se ka humbje. Bilanci i pagesave llogaritet në mënyrë indikative nga çmimi ditor aktual i veturës, ditët e rezervimit dhe shërbimet shtesë, minus pagesat e regjistruara; nuk i njeh domosdoshmërisht çmimet e negociuara në kontratë dhe nuk përfshin depozitat. Kostoja e problemeve të hapura është shuma e regjistruar në vehicle_events, jo vlerësim i ditëve të humbura. Kontrolloni çdo rast përpara vendimit.</div>
</main></body></html>
