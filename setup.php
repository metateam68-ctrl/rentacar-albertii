<?php
declare(strict_types=1);
$config=__DIR__.'/config.local.php';
if(file_exists($config)){http_response_code(403);exit('Aplikacioni është instaluar. Fshije setup.php nga serveri për siguri.');}
$error='';$done=false;
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
 $host=trim($_POST['host']);$db=trim($_POST['db']);$user=trim($_POST['user']);$pass=$_POST['pass'];$admin=trim($_POST['admin']);$apass=$_POST['apass'];
 if(strlen($apass)<12)throw new Exception('Fjalëkalimi i administratorit duhet të ketë së paku 12 karaktere.');
 $pdo=new PDO("mysql:host=$host;charset=utf8mb4",$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $pdo->exec("CREATE DATABASE IF NOT EXISTS \`$db\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
 $pdo->exec("USE \`$db\`");
 $sql=[
 "CREATE TABLE admins(id INT AUTO_INCREMENT PRIMARY KEY,username VARCHAR(80) UNIQUE NOT NULL,password_hash VARCHAR(255) NOT NULL)",
 "CREATE TABLE vehicles(id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(150) NOT NULL,category VARCHAR(80),daily_price DECIMAL(10,2) NOT NULL,transmission VARCHAR(50),fuel VARCHAR(50),image_url TEXT,available TINYINT(1) DEFAULT 1,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
 "CREATE TABLE bookings(id INT AUTO_INCREMENT PRIMARY KEY,customer_name VARCHAR(160) NOT NULL,phone VARCHAR(40) NOT NULL,email VARCHAR(190),vehicle_id INT NULL,start_date DATE NOT NULL,end_date DATE NOT NULL,message TEXT,status ENUM('pending','confirmed','cancelled','completed') DEFAULT 'pending',created_at DATETIME NOT NULL,FOREIGN KEY(vehicle_id) REFERENCES vehicles(id) ON DELETE SET NULL)",
 "CREATE TABLE payments(id INT AUTO_INCREMENT PRIMARY KEY,booking_id INT NOT NULL,amount DECIMAL(10,2) NOT NULL,method VARCHAR(50),note TEXT,paid_at DATETIME,FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE CASCADE)"
 ];foreach($sql as $q)$pdo->exec($q);
 $hash=password_hash($apass,PASSWORD_DEFAULT);
 $s=$pdo->prepare('INSERT INTO admins(username,password_hash) VALUES(?,?)');$s->execute([$admin,$hash]);
 $content="<?php\ndefine('DB_HOST',".var_export($host,true).");\ndefine('DB_NAME',".var_export($db,true).");\ndefine('DB_USER',".var_export($user,true).");\ndefine('DB_PASS',".var_export($pass,true).");\n";
 if(file_put_contents($config,$content,LOCK_EX)===false)throw new Exception('Nuk u krijua config.local.php. Kontrollo lejet e shkrimit.');
 $done=true;
 }catch(Throwable $e){$error=$e->getMessage();}
}
?><!doctype html><html lang="sq"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Instalimi – Alberti</title><link rel="stylesheet" href="style.css"><main class="login"><h1>Instalimi i Rent a Car Alberti</h1><?php if($done):?><p class="alert">Instalimi përfundoi. Fshije setup.php nga hostimi dhe hyr në <a href="index.php?admin=1">panelin administrativ</a>.</p><?php else:?><?php if($error)echo '<p class="alert">'.htmlspecialchars($error,ENT_QUOTES,'UTF-8').'</p>';?><p>Plotëso të dhënat e MySQL nga cPanel → MySQL Databases. Krijo paraprakisht databazën dhe përdoruesin, pastaj vendosi këtu.</p><form method="post"><label>MySQL host</label><input name="host" value="localhost" required><label>Emri i databazës</label><input name="db" required><label>Përdoruesi MySQL</label><input name="user" required><label>Fjalëkalimi MySQL</label><input name="pass" type="password" required><hr><label>Emri i administratorit</label><input name="admin" value="admin" required><label>Fjalëkalimi i administratorit (min. 12 karaktere)</label><input name="apass" type="password" minlength="12" required><button>Instalo platformën</button></form><?php endif;?></main></html>