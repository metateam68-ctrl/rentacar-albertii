<?php
declare(strict_types=1);
session_start();
if (empty($_SESSION['admin_id'])) { http_response_code(403); exit('Vetëm administratori mund të vazhdojë.'); }
require __DIR__.'/config.local.php';
$pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC
]);
require_once __DIR__.'/audit_helper.php';alberti_audit_init($pdo);
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

/* DDL is intentionally outside transactions: MySQL implicitly commits schema changes. */
$pdo->exec("CREATE TABLE IF NOT EXISTS deposit_transactions (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    transaction_type ENUM('received','returned','retained','adjustment') NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    method VARCHAR(40) NULL,
    reason VARCHAR(255) NULL,
    reference_no VARCHAR(100) NULL,
    recorded_by INT NULL,
    transaction_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX(booking_id),
    INDEX(transaction_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$hasDetails = (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='booking_details'")->fetchColumn();
$error = ''; $success = '';
if (!$hasDetails) {
    $error = 'Tabela e detajeve të kontratave mungon. Hap fillimisht një kontratë të shpejtë që sistemi ta krijojë, pastaj provo përsëri.';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error) {
    try {
        if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) throw new RuntimeException('Sesioni skadoi. Rifresko faqen.');
        $bookingId = (int)($_POST['booking_id'] ?? 0);
        $type = (string)($_POST['transaction_type'] ?? '');
        $amount = round((float)($_POST['amount'] ?? 0), 2);
        $method = trim((string)($_POST['method'] ?? 'Cash'));
        $reason = trim((string)($_POST['reason'] ?? ''));
        if ($bookingId < 1 || !in_array($type, ['received','returned','retained'], true)) throw new RuntimeException('Veprimi nuk është valid.');
        if (!is_finite($amount) || $amount <= 0) throw new RuntimeException('Shuma duhet të jetë më e madhe se zero.');
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT b.id, COALESCE(d.deposit,0) AS deposit FROM bookings b LEFT JOIN booking_details d ON d.booking_id=b.id WHERE b.id=? FOR UPDATE');
        $lock->execute([$bookingId]); $booking = $lock->fetch();
        if (!$booking) throw new RuntimeException('Rezervimi nuk u gjet.');
        $sum = $pdo->prepare("SELECT
            COALESCE(SUM(CASE WHEN transaction_type='received' THEN amount ELSE 0 END),0) AS received,
            COALESCE(SUM(CASE WHEN transaction_type='returned' THEN amount ELSE 0 END),0) AS returned,
            COALESCE(SUM(CASE WHEN transaction_type='retained' THEN amount ELSE 0 END),0) AS retained
            FROM deposit_transactions WHERE booking_id=?");
        $sum->execute([$bookingId]); $totals = $sum->fetch();
        $declared = (float)$booking['deposit'];
        $ledgerReceived = (float)$totals['received'];
        $received = $ledgerReceived > 0 ? $ledgerReceived : $declared;
        $balance = max(0, $received - (float)$totals['returned'] - (float)$totals['retained']);
        if ($type === 'received') {
            if ($declared <= 0) throw new RuntimeException('Kjo kontratë nuk ka depozitë të deklaruar. Plotëso depozitën te kontrata fillimisht.');
            $toReceive = max(0, $declared - $ledgerReceived);
            if ($amount > $toReceive + 0.001) throw new RuntimeException('Shuma tejkalon depozitën e deklaruar që mbetet për pranim (€'.number_format($toReceive,2).').');
        } elseif ($amount > $balance + 0.001) {
            throw new RuntimeException('Shuma tejkalon depozitën e mbetur (€'.number_format($balance,2).').');
        }
        if ($type === 'retained' && $reason === '') throw new RuntimeException('Shëno arsyen e mbajtjes së depozitës.');
        $ins = $pdo->prepare('INSERT INTO deposit_transactions(booking_id,transaction_type,amount,method,reason,recorded_by,transaction_at) VALUES(?,?,?,?,?,?,NOW())');
        $ins->execute([$bookingId,$type,$amount,$method,$reason !== '' ? $reason : ($type === 'returned' ? 'Kthim depozite klientit' : null),(int)$_SESSION['admin_id']]);
        alberti_audit($pdo,'Veprim në depozitë','Rezervimi #'.$bookingId.' · '.$type.' · €'.number_format($amount,2).' · '.$method);
        $pdo->commit();
        $success = $type === 'received' ? 'Pranimi i depozitës u regjistrua.' : ($type === 'returned' ? 'Kthimi i depozitës u regjistrua.' : 'Mbajtja e shumës nga depozita u regjistrua.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $e->getMessage();
    }
}

$rows = [];
if ($hasDetails) {
    $q = $pdo->query("SELECT b.id AS booking_id,b.customer_name,b.phone,b.start_date,b.end_date,b.status,
        v.name AS vehicle,v.plate_number,COALESCE(d.deposit,0) AS declared_deposit,
        COALESCE(t.received,0) AS ledger_received,COALESCE(t.returned,0) AS returned,COALESCE(t.retained,0) AS retained
        FROM bookings b
        LEFT JOIN vehicles v ON v.id=b.vehicle_id
        LEFT JOIN booking_details d ON d.booking_id=b.id
        LEFT JOIN (
            SELECT booking_id,
            SUM(CASE WHEN transaction_type='received' THEN amount ELSE 0 END) AS received,
            SUM(CASE WHEN transaction_type='returned' THEN amount ELSE 0 END) AS returned,
            SUM(CASE WHEN transaction_type='retained' THEN amount ELSE 0 END) AS retained
            FROM deposit_transactions GROUP BY booking_id
        ) t ON t.booking_id=b.id
        WHERE COALESCE(d.deposit,0)>0 OR COALESCE(t.received,0)>0 OR COALESCE(t.returned,0)>0 OR COALESCE(t.retained,0)>0
        ORDER BY b.end_date DESC,b.id DESC");
    $rows = $q->fetchAll();
}
?>
<!doctype html><html lang="sq"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Depozitat – RENT A CAR ALBERTI</title><link rel="stylesheet" href="style.css">
<style>
body{background:#eef1f5;color:#203047;font-family:Arial,sans-serif}.dep{max-width:1200px;margin:28px auto;padding:0 16px}.dep-head{background:#12263d;color:#fff;padding:22px 25px;border-bottom:4px solid #d9a441}.dep-head h1{margin:0 0 6px;font-size:23px}.dep-head p{margin:0;color:#d9e2ec}.dep-card{background:#fff;padding:20px;margin-top:16px;border:1px solid #dfe5ec;overflow-x:auto}.dep table{width:100%;border-collapse:collapse;min-width:850px}.dep th,.dep td{padding:11px 9px;border-bottom:1px solid #e5eaf0;text-align:left;font-size:13px}.dep th{background:#f3f6f9;color:#526276}.dep small{color:#748194}.dep .money{font-weight:700;white-space:nowrap}.dep .balance{color:#9b6714}.dep .done{color:#26734d}.dep form{display:flex;gap:6px;flex-wrap:wrap;min-width:260px}.dep input,.dep select{padding:8px;border:1px solid #ccd5df;border-radius:4px;max-width:130px}.dep button,.dep .back{background:#d9a441;color:#172536;border:0;border-radius:4px;padding:9px 12px;font-weight:700;cursor:pointer;text-decoration:none}.dep .back{display:inline-block;background:#fff;color:#172536;margin-top:12px}.dep .alert{padding:12px;background:#fff1dc;color:#85540e;margin-top:14px}.dep .success{padding:12px;background:#e6f5eb;color:#236b43;margin-top:14px}.dep .muted{font-size:12px;color:#6e7b8b;line-height:1.5}.dep .actions{display:grid;gap:7px}.dep .actions form{min-width:290px}.dep .actions input[name=reason]{max-width:170px;width:170px}
@media(max-width:650px){.dep{margin:12px auto}.dep-head{padding:18px}.dep-card{padding:12px}}
</style></head><body><main class="dep">
<header class="dep-head"><img class="brand-logo" style="width:225px;max-width:100%;margin-bottom:12px" src="assets/alberti-logo.svg" alt="PREMIUM RENT ALBERTI"><h1>DEPOZITAT E KLIENTËVE</h1><p>Regjistro pranimin, kthimin ose mbajtjen e depozitës për dëme dhe shpenzime.</p><a class="back" href="index.php?admin=1">← Kthehu në panel</a></header>
<?php if($error):?><div class="alert"><?=h($error)?></div><?php endif;?>
<?php if($success):?><div class="success"><?=h($success)?></div><?php endif;?>
<section class="dep-card"><p class="muted">Depozita fillestare merret nga kontrata. Regjistro pranimin real, kthimet dhe mbajtjet; këto nuk ndryshojnë pagesat e qirasë. Shuma e mbajtur kërkon arsye. Çdo veprim ruhet me datë dhe administrator.</p>
<table><thead><tr><th>Rezervimi</th><th>Klienti</th><th>Vetura</th><th>Depozita</th><th>Kthyer</th><th>Mbajtur</th><th>Mbetja</th><th>Regjistro veprim</th></tr></thead><tbody>
<?php foreach($rows as $r):
$received=(float)$r['ledger_received']>0?(float)$r['ledger_received']:(float)$r['declared_deposit'];
$balance=max(0,$received-(float)$r['returned']-(float)$r['retained']);?>
<tr><td><b>#<?=h($r['booking_id'])?></b><br><small><?=h($r['start_date'])?> – <?=h($r['end_date'])?></small></td>
<td><?=h($r['customer_name'])?><br><small><?=h($r['phone'])?></small></td>
<td><?=h($r['vehicle']??'—')?><br><small><?=h($r['plate_number']??'')?></small></td>
<td class="money">€<?=number_format($received,2)?></td><td>€<?=number_format((float)$r['returned'],2)?></td><td>€<?=number_format((float)$r['retained'],2)?></td>
<td class="money <?= $balance>0.001?'balance':'done' ?>">€<?=number_format($balance,2)?></td>
<td><div class="actions"><?php if((float)$r['ledger_received']+0.001 < (float)$r['declared_deposit']):?>
<form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="booking_id" value="<?=h($r['booking_id'])?>"><input type="hidden" name="transaction_type" value="received"><input type="number" name="amount" min="0.01" max="<?=h(number_format(max(0,(float)$r['declared_deposit']-(float)$r['ledger_received']),2,'.',''))?>" step=".01" placeholder="Prano €" required><select name="method"><option>Cash</option><option>Bankë</option><option>POS</option></select><button>Regjistro pranimin</button></form>
<?php endif;?><?php if($balance>0.001):?>
<form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="booking_id" value="<?=h($r['booking_id'])?>"><input type="hidden" name="transaction_type" value="returned"><input type="number" name="amount" min="0.01" max="<?=h(number_format($balance,2,'.',''))?>" step=".01" placeholder="Shuma €" required><select name="method"><option>Cash</option><option>Bankë</option><option>POS</option></select><button>Kthe depozitën</button></form>
<form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['csrf'])?>"><input type="hidden" name="booking_id" value="<?=h($r['booking_id'])?>"><input type="hidden" name="transaction_type" value="retained"><input type="number" name="amount" min="0.01" max="<?=h(number_format($balance,2,'.',''))?>" step=".01" placeholder="Shuma €" required><input name="reason" placeholder="Arsyeja e mbajtjes" required><button>Mbaj shumën</button></form>
<?php else:?><small class="done">Depozita u mbyll</small><?php endif;?></div></td></tr>
<?php endforeach;?>
<?php if(!$rows):?><tr><td colspan="8">Nuk ka depozita të regjistruara në kontrata.</td></tr><?php endif;?>
</tbody></table></section></main></body></html>