<?php
declare(strict_types=1);
session_start();
if (empty($_SESSION['admin_id'])) { http_response_code(403); exit('Hyr si administrator për të ngarkuar të dhënat demo.'); }
require __DIR__ . '/config.local.php';
$pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE IF NOT EXISTS customers(id INT AUTO_INCREMENT PRIMARY KEY,full_name VARCHAR(160) NOT NULL,phone VARCHAR(40) NOT NULL,email VARCHAR(190),personal_id VARCHAR(80),birth_date DATE,address TEXT,whatsapp_opt_in TINYINT(1) NOT NULL DEFAULT 0,notes TEXT,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX(phone),INDEX(birth_date))");
$pdo->exec("CREATE TABLE IF NOT EXISTS demo_seed_runs(id INT AUTO_INCREMENT PRIMARY KEY,seed_key VARCHAR(80) NOT NULL UNIQUE,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
if ($pdo->query("SELECT COUNT(*) FROM demo_seed_runs WHERE seed_key='alberti_demo_fleet_v1'")->fetchColumn()) {
  exit('<meta charset="utf-8"><p>Demo është ngarkuar më herët. Nuk u shtuan kopje të dyfishta. <a href="index.php?admin=1">Kthehu në panel</a></p>');
}
$vehicles = [
 ['Volkswagen Golf 7 1.6 TDI Comfortline',25,'Manual','Naftë'],['Volkswagen Golf 7 2.0 TDI Highline',29,'Automatik','Naftë'],
 ['Volkswagen Golf 7 1.6 TDI Bluemotion',27,'Manual','Naftë'],['Volkswagen Golf 7 2.0 TDI GTD',35,'Automatik','Naftë'],
 ['Volkswagen Golf 7 1.4 TSI',30,'Automatik','Benzinë'],['Volkswagen Golf 7 1.6 TDI',26,'Manual','Naftë'],
 ['Volkswagen Golf 7 2.0 TDI R-Line',34,'Automatik','Naftë'],['Volkswagen Golf 7 Variant',28,'Manual','Naftë'],
 ['Volkswagen Golf 7 1.4 TSI Highline',32,'Automatik','Benzinë'],['Volkswagen Golf 7 2.0 TDI',31,'Manual','Naftë'],
 ['Volkswagen Golf 8 2.0 TDI Life',39,'Automatik','Naftë'],['Volkswagen Golf 8 2.0 TDI Style',45,'Automatik','Naftë'],
 ['Volkswagen Golf 8 1.5 eTSI',42,'Automatik','Benzinë'],['Volkswagen Golf 8 R-Line',49,'Automatik','Naftë'],
 ['Volkswagen Golf 8 2.0 TDI DSG',47,'Automatik','Naftë'],['Volkswagen Golf 8 1.5 TSI',40,'Manual','Benzinë'],
 ['Volkswagen Golf 8 GTD',55,'Automatik','Naftë'],['Volkswagen Golf 8 Life',38,'Manual','Naftë'],
 ['Volkswagen Golf 8 Style',52,'Automatik','Benzinë'],['Volkswagen Golf 8 R-Line DSG',55,'Automatik','Naftë']
];
$names=['Ardit Krasniqi','Blerim Gashi','Dardan Berisha','Erion Shala','Flaka Morina','Gent Hoxha','Ilir Bytyqi','Kreshnik Dema','Liridona Rama','Mentor Kelmendi','Nora Syla','Orges Kastrati','Petrit Zeka','Rina Berisha','Sokol Thaçi','Trim Gashi','Valon Morina','Yllka Hoxha','Alban Shabani','Besnik Leka'];
$pdo->beginTransaction();
try {
  $vehicleIds=[];
  $findV=$pdo->prepare('SELECT id FROM vehicles WHERE name=? LIMIT 1');
  $addV=$pdo->prepare('INSERT INTO vehicles(name,category,daily_price,transmission,fuel,image_url,available) VALUES(?,?,?,?,?,?,1)');
  foreach($vehicles as $v){$findV->execute([$v[0]]);$id=$findV->fetchColumn();if(!$id){$addV->execute([$v[0],'Volkswagen Golf',$v[1],$v[2],$v[3],'']);$id=$pdo->lastInsertId();}$vehicleIds[]=(int)$id;}
  $customerIds=[];
  $findC=$pdo->prepare('SELECT id FROM customers WHERE full_name=? LIMIT 1');
  $addC=$pdo->prepare('INSERT INTO customers(full_name,phone,email,personal_id,birth_date,address,whatsapp_opt_in,notes) VALUES(?,?,?,?,?,?,0,?)');
  foreach($names as $i=>$name){$demoName='DEMO · '.$name;$findC->execute([$demoName]);$id=$findC->fetchColumn();if(!$id){$phone='+38349000'.str_pad((string)(101+$i),3,'0',STR_PAD_LEFT);$addC->execute([$demoName,$phone,'demo'.($i+1).'@example.test','DEMO-'.str_pad((string)($i+1),4,'0',STR_PAD_LEFT),date('Y-m-d',strtotime('-'.(25+$i%18).' years')),'DEMO · Kosovë',0,'Të dhëna fiktive vetëm për demonstrim.']);$id=$pdo->lastInsertId();}$customerIds[]=(int)$id;}
  $addB=$pdo->prepare("INSERT INTO bookings(customer_name,phone,email,vehicle_id,start_date,end_date,message,status,created_at) VALUES(?,?,?,?,?,?,? ,?,NOW())");
  $addP=$pdo->prepare('INSERT INTO payments(booking_id,amount,method,note,paid_at) VALUES(?,?,?,?,?)');
  for($i=0;$i<20;$i++){
    if($i<12){$start=date('Y-m-d',strtotime('-'.(20+$i*13).' days'));$end=date('Y-m-d',strtotime($start.' +'.(2+$i%5).' days'));$status='completed';}
    else{$offset=1+(($i-12)%7);$start=date('Y-m-d',strtotime('+'.$offset.' days'));$end=date('Y-m-d',strtotime($start.' +'.(2+$i%4).' days'));$status=($i%2?'confirmed':'pending');}
    $c=$customerIds[$i];$customer=$pdo->prepare('SELECT full_name,phone FROM customers WHERE id=?');$customer->execute([$c]);$person=$customer->fetch();
    $vehicle=$vehicleIds[$i];$addB->execute([$person['full_name'],$person['phone'],'demo'.($i+1).'@example.test',$vehicle,$start,$end,'DEMO DATA – jo rezervim real',$status]);
    $bookingId=(int)$pdo->lastInsertId();
    if($i<12){$amount=(float)$vehicles[$i][1]*(2+$i%5);$addP->execute([$bookingId,$amount,'Cash','DEMO – pagesë fiktive',date('Y-m-d H:i:s',strtotime($end))]);}
  }
  $pdo->prepare("INSERT INTO demo_seed_runs(seed_key) VALUES('alberti_demo_fleet_v1')")->execute();
  $pdo->commit();
} catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();http_response_code(500);exit('Gabim gjatë ngarkimit të demo: '.htmlspecialchars($e->getMessage(),ENT_QUOTES,'UTF-8'));}
?><!doctype html><html lang="sq"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Demo Alberti</title><link rel="stylesheet" href="style.css?v=20261203-pro"><main class="login"><h1>Demo u ngarkua me sukses</h1><p class="alert">U shtuan 20 vetura Golf 7/8 me çmime 25–55 € në ditë, 20 klientë fiktivë, 20 rezervime demonstrimi dhe pagesa testuese. Të dhënat janë shënuar DEMO.</p><p>Fshije tani skedarin <b>demo_seed.php</b> nga hostimi. Pastaj kthehu në panel.</p><a class="button" href="index.php?admin=1">Hap panelin profesional</a></main></html>
