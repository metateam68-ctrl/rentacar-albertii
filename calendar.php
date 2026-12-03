<?php
declare(strict_types=1);
session_start();
if (empty($_SESSION['admin_id'])) { http_response_code(403); exit('Vetëm stafi i autorizuar mund të hapë kalendarin.'); }
require __DIR__ . '/config.local.php';
$pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
$month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
$first = DateTimeImmutable::createFromFormat('!Y-m-d', $month.'-01');
if (!$first || $first->format('Y-m') !== $month) { $first = new DateTimeImmutable('first day of this month'); $month = $first->format('Y-m'); }
$last = $first->modify('first day of next month');
$gridStart = $first->modify('-'.((int)$first->format('N')-1).' days');
$gridEnd = $gridStart->modify('+42 days');
$q = $pdo->prepare("SELECT b.id,b.customer_name,b.phone,b.start_date,b.end_date,b.status,v.name AS vehicle,v.plate_number FROM bookings b LEFT JOIN vehicles v ON v.id=b.vehicle_id WHERE b.start_date < ? AND b.end_date > ? ORDER BY b.start_date,b.id");
$q->execute([$last->format('Y-m-d'), $gridStart->format('Y-m-d')]);
$bookings = $q->fetchAll();
$byDay = [];
foreach ($bookings as $b) {
    $start = new DateTimeImmutable($b['start_date']);
    $end = new DateTimeImmutable($b['end_date']);
    for ($d = $start < $gridStart ? $gridStart : $start; $d < $end && $d < $gridEnd; $d = $d->modify('+1 day')) {
        $key = $d->format('Y-m-d');
        $byDay[$key][] = $b;
    }
}
$prev = $first->modify('-1 month')->format('Y-m');
$next = $first->modify('+1 month')->format('Y-m');
$today = date('Y-m-d');
$activeCount = count(array_filter($bookings, fn($b) => in_array($b['status'], ['pending','confirmed'], true)));
$statusNames = ['pending'=>'Në pritje','confirmed'=>'Konfirmuar','cancelled'=>'Anuluar','completed'=>'Përfunduar'];
$days = ['Hënë','Martë','Mërkurë','Enjte','Premte','Shtunë','Diel'];
?><!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Kalendar i rezervimeve – ALBERTI</title><style>
*{box-sizing:border-box}body{margin:0;background:#f2f5f8;color:#172536;font:14px Arial,sans-serif}.wrap{max-width:1450px;margin:0 auto;padding:24px}.top{display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;background:#14263c;color:#fff;padding:20px 24px;border-bottom:4px solid #d9a441;border-radius:12px}.top h1{font-size:22px;margin:0 0 6px}.top p{margin:0;color:#d5dfeb}.btn{display:inline-block;padding:10px 14px;border-radius:7px;background:#d9a441;color:#172536;text-decoration:none;font-weight:bold}.btn.alt{background:#fff;color:#172536;border:1px solid #d7dee7}.toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin:18px 0}.toolbar h2{margin:0;font-size:20px}.stats{display:flex;gap:10px;flex-wrap:wrap}.stat{background:#fff;border:1px solid #e0e6ed;border-radius:9px;padding:11px 15px}.stat b{font-size:18px;display:block}.calendar{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:7px}.weekday{font-weight:bold;color:#536477;padding:8px;text-align:center}.day{background:#fff;border:1px solid #e1e7ee;border-radius:8px;min-height:132px;padding:8px;min-width:0}.day.out{opacity:.48;background:#f8fafc}.day.today{border:2px solid #d9a441}.num{font-weight:bold;margin-bottom:7px}.event{display:block;margin:4px 0;padding:5px 6px;border-radius:5px;font-size:11px;line-height:1.35;text-decoration:none;color:#172536;overflow-wrap:anywhere}.event.pending{background:#fff0c9;border-left:3px solid #d99a22}.event.confirmed{background:#dff3e6;border-left:3px solid #31945b}.event.cancelled{background:#f4e2e2;border-left:3px solid #b94b4b;text-decoration:line-through}.event.completed{background:#e5eaf0;border-left:3px solid #718096}.empty{color:#a0aab6;font-size:11px}.legend{display:flex;gap:14px;flex-wrap:wrap;margin:14px 0;color:#536477;font-size:12px}.dot{display:inline-block;width:9px;height:9px;border-radius:50%;margin-right:5px}.list{margin-top:22px;background:#fff;border:1px solid #e0e6ed;border-radius:10px;padding:16px;overflow:auto}.list h3{margin:0 0 12px}.list table{width:100%;border-collapse:collapse;min-width:650px}.list th,.list td{text-align:left;padding:10px;border-bottom:1px solid #edf0f4}.pill{padding:4px 7px;border-radius:5px;background:#eef2f6;font-size:11px}.small{font-size:12px;color:#718096}@media(max-width:800px){.wrap{padding:10px}.calendar{gap:3px}.weekday{font-size:10px;padding:5px 0}.day{min-height:100px;padding:4px;border-radius:5px}.num{font-size:12px}.event{font-size:9px;padding:4px 3px}.top{padding:16px}.top h1{font-size:18px}}@media(max-width:480px){.day{min-height:80px}.event{font-size:8px}.event .detail{display:none}}
</style></head><body><main class="wrap">
<header class="top"><div><img class="brand-logo" style="width:225px;margin-bottom:10px" src="https://raw.githubusercontent.com/metateam68-ctrl/rentacar-albertii/main/assets/alberti-logo.svg" alt="PREMIUM RENT ALBERTI"><h1>RENT A CAR ALBERTI – Kalendari i rezervimeve</h1><p>Shiko automjetet e zëna dhe rezervimet sipas ditëve.</p></div><a class="btn alt" href="index.php?admin=bookings">← Kthehu te administrimi</a></header>
<div class="toolbar"><div><a class="btn alt" href="?month=<?=h($prev)?>">‹ Muaji paraprak</a> <a class="btn alt" href="?month=<?=date('Y-m')?>">Sot</a> <a class="btn alt" href="?month=<?=h($next)?>">Muaji tjetër ›</a></div><h2><?=h($first->format('m/Y'))?></h2><div class="stats"><div class="stat"><b><?=count($bookings)?></b><span class="small">Rezervime në kalendar</span></div><div class="stat"><b><?=$activeCount?></b><span class="small">Në pritje / konfirmuara</span></div></div></div>
<div class="calendar"><?php foreach($days as $day):?><div class="weekday"><?=h($day)?></div><?php endforeach; ?>
<?php for($i=0;$i<42;$i++):$date=$gridStart->modify('+'.$i.' days');$key=$date->format('Y-m-d');$isCurrent=$date->format('Y-m')===$month;$items=$byDay[$key]??[];?><section class="day <?=!$isCurrent?'out':''?> <?=$key===$today?'today':''?>"><div class="num"><?=$date->format('j')?> <?=$date->format('m')!==$first->format('m')?'<span class="small">'.$date->format('m').'</span>':''?></div><?php if(!$items):?><span class="empty">—</span><?php else:foreach($items as $b):$status=$b['status'];?><a class="event <?=h($status)?>" href="contract.php?id=<?=(int)$b['id']?>" title="<?=h($b['customer_name'].' · '.$b['vehicle'].' · '.$b['phone'].' · '.$statusNames[$status]??$status)?>"><b>#<?=(int)$b['id']?> <?=h($b['vehicle']??'Vetura')?></b><br><?=h($b['customer_name'])?><br><span class="detail"><?=h($b['start_date'])?> – <?=h($b['end_date'])?></span></a><?php endforeach;endif;?></section><?php endfor;?></div>
<div class="legend"><span><i class="dot" style="background:#d99a22"></i>Në pritje</span><span><i class="dot" style="background:#31945b"></i>Konfirmuar</span><span><i class="dot" style="background:#b94b4b"></i>Anuluar</span><span><i class="dot" style="background:#718096"></i>Përfunduar</span></div>
<section class="list"><h3>Rezervimet e këtij muaji</h3><?php if(!$bookings):?><p>Nuk ka rezervime për këtë periudhë.</p><?php else:?><table><tr><th>Nr.</th><th>Klienti</th><th>Vetura</th><th>Periudha</th><th>Statusi</th><th>Dokumentet</th></tr><?php foreach($bookings as $b):?><tr><td>#<?=(int)$b['id']?></td><td><?=h($b['customer_name'])?><br><span class="small"><?=h($b['phone'])?></span></td><td><?=h($b['vehicle']??'—')?> <span class="small"><?=h($b['plate_number']??'')?></span></td><td><?=h($b['start_date'])?> – <?=h($b['end_date'])?></td><td><span class="pill"><?=h($statusNames[$b['status']]??$b['status'])?></span></td><td><a href="contract.php?id=<?=(int)$b['id']?>" target="_blank">Kontrata</a> · <a href="inspection.php?id=<?=(int)$b['id']?>" target="_blank">Kontrolli</a></td></tr><?php endforeach;?></table><?php endif;?></section>
<p class="small">Shënim: kalendari shfaq periudhën e rezervimit sipas datave të ruajtura në sistem. Dita e kthimit konsiderohet ditë lirimi, në përputhje me kontrollin e mbivendosjes së rezervimeve.</p>
</main></body></html>