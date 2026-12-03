<?php
session_start();
if(empty($_SESSION['admin_id'])){http_response_code(403);exit('Vetëm administratori mund të vazhdojë.');}
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$ddl=[
"CREATE TABLE IF NOT EXISTS customers(id INT AUTO_INCREMENT PRIMARY KEY,full_name VARCHAR(160) NOT NULL,phone VARCHAR(40) NOT NULL,email VARCHAR(190),personal_id VARCHAR(80),birth_date DATE,address TEXT,whatsapp_opt_in TINYINT(1) NOT NULL DEFAULT 0,notes TEXT,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX(phone),INDEX(birth_date))",
"CREATE TABLE IF NOT EXISTS employees(id INT AUTO_INCREMENT PRIMARY KEY,full_name VARCHAR(160) NOT NULL,username VARCHAR(80) NOT NULL UNIQUE,password_hash VARCHAR(255) NOT NULL,role ENUM('admin','worker') NOT NULL DEFAULT 'worker',active TINYINT(1) NOT NULL DEFAULT 1,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
"CREATE TABLE IF NOT EXISTS blacklist(id INT AUTO_INCREMENT PRIMARY KEY,customer_name VARCHAR(160) NOT NULL,phone VARCHAR(40),personal_id VARCHAR(80),reason TEXT NOT NULL,created_by INT,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
"CREATE TABLE IF NOT EXISTS vehicle_events(id INT AUTO_INCREMENT PRIMARY KEY,vehicle_id INT NOT NULL,event_type ENUM('maintenance','damage','inspection','fuel','other') NOT NULL,event_date DATE NOT NULL,mileage INT,description TEXT NOT NULL,cost DECIMAL(10,2) DEFAULT 0,status VARCHAR(40) DEFAULT 'open',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,FOREIGN KEY(vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE)",
"CREATE TABLE IF NOT EXISTS expenses(id INT AUTO_INCREMENT PRIMARY KEY,category VARCHAR(100) NOT NULL,description TEXT,amount DECIMAL(10,2) NOT NULL,expense_date DATE NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
"CREATE TABLE IF NOT EXISTS birthday_log(id INT AUTO_INCREMENT PRIMARY KEY,customer_id INT NOT NULL,year_sent INT NOT NULL,sent_at DATETIME NOT NULL,status VARCHAR(40),response TEXT,UNIQUE KEY once_per_year(customer_id,year_sent),FOREIGN KEY(customer_id) REFERENCES customers(id) ON DELETE CASCADE)",
"CREATE TABLE IF NOT EXISTS audit_log(id BIGINT AUTO_INCREMENT PRIMARY KEY,admin_id INT,action VARCHAR(120) NOT NULL,details TEXT,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
"CREATE TABLE IF NOT EXISTS booking_details(booking_id INT PRIMARY KEY,birth_date DATE NULL,birth_place VARCHAR(150) NULL,personal_id VARCHAR(80) NULL,nationality VARCHAR(100) NULL,address TEXT NULL,licence_no VARCHAR(100) NULL,licence_category VARCHAR(80) NULL,licence_expiry DATE NULL,emergency_contact VARCHAR(100) NULL,extra_driver VARCHAR(160) NULL,extra_driver_licence VARCHAR(100) NULL,extra_driver_expiry DATE NULL,vehicle_year VARCHAR(10) NULL,vin VARCHAR(80) NULL,vehicle_color VARCHAR(60) NULL,vehicle_fuel VARCHAR(40) NULL,vehicle_transmission VARCHAR(40) NULL,registration_expiry DATE NULL,green_card VARCHAR(10) NULL,equipment TEXT NULL,cross_border VARCHAR(10) NULL,allowed_countries VARCHAR(255) NULL,km_limit VARCHAR(80) NULL,pickup_time VARCHAR(10) NULL,return_time VARCHAR(10) NULL,pickup_location VARCHAR(160) NULL,return_location VARCHAR(160) NULL,pickup_km VARCHAR(30) NULL,return_km VARCHAR(30) NULL,pickup_fuel VARCHAR(30) NULL,return_fuel VARCHAR(30) NULL,extras DECIMAL(10,2) NOT NULL DEFAULT 0,paid DECIMAL(10,2) NOT NULL DEFAULT 0,payment_method VARCHAR(40) NULL,deposit DECIMAL(10,2) NOT NULL DEFAULT 0,deposit_method VARCHAR(40) NULL,excess DECIMAL(10,2) NOT NULL DEFAULT 0,notes TEXT NULL,damage_check TEXT NULL,representative VARCHAR(160) NULL,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS settings(setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT)",
"CREATE TABLE IF NOT EXISTS extras_catalog(id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(120) NOT NULL UNIQUE,description VARCHAR(255) NULL,price DECIMAL(10,2) NOT NULL DEFAULT 0,pricing_type ENUM('per_booking','per_day') NOT NULL DEFAULT 'per_booking',active TINYINT(1) NOT NULL DEFAULT 1,sort_order INT NOT NULL DEFAULT 0,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)",
"CREATE TABLE IF NOT EXISTS booking_extras(id INT AUTO_INCREMENT PRIMARY KEY,booking_id INT NOT NULL,extra_id INT NULL,name_snapshot VARCHAR(120) NOT NULL,pricing_type VARCHAR(20) NOT NULL,unit_price DECIMAL(10,2) NOT NULL,quantity DECIMAL(10,2) NOT NULL DEFAULT 1,line_total DECIMAL(10,2) NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX(booking_id),FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE CASCADE,FOREIGN KEY(extra_id) REFERENCES extras_catalog(id) ON DELETE SET NULL)"
];
foreach($ddl as $sql)$pdo->exec($sql);
$vehicleColumns=[
 'plate_number'=>"VARCHAR(30) NULL",
 'model_year'=>"VARCHAR(4) NULL",
 'vin'=>"VARCHAR(80) NULL",
 'color'=>"VARCHAR(60) NULL",
 'registration_expiry'=>"DATE NULL",
 'engine'=>"VARCHAR(80) NULL",
 'seats'=>"TINYINT NULL",
 'mileage'=>"INT NULL",
 'description'=>"TEXT NULL"
];
foreach($vehicleColumns as $column=>$definition){
 $check=$pdo->prepare("SHOW COLUMNS FROM vehicles LIKE ?");
 $check->execute([$column]);
 if(!$check->fetch())$pdo->exec("ALTER TABLE vehicles ADD COLUMN `$column` $definition");
}

$pdo->exec("INSERT IGNORE INTO settings(setting_key,setting_value) VALUES ('business_name','RENT A CAR ALBERTI SH.P.K.'),('currency','EUR')");
$pdo->exec("INSERT IGNORE INTO extras_catalog(name,description,price,pricing_type,active,sort_order) VALUES
('Karton i gjelbër','Tarifë shërbimi; vlefshmëria dhe mbulimi konfirmohen veçmas',5.00,'per_booking',1,10),
('Karrige për fëmijë','Sipas moshës dhe disponueshmërisë',0.00,'per_day',1,20),
('Shofer i dytë','Regjistrim i shoferit shtesë në kontratë',0.00,'per_booking',1,30),
('Dërgim / marrje e veturës','Çmimi caktohet sipas lokacionit',0.00,'per_booking',1,40),
('Wi-Fi në veturë','Sipas disponueshmërisë',0.00,'per_day',1,50),
('Zinxhirë bore','Sipas disponueshmërisë',0.00,'per_booking',1,60),
('Bagazh në kulm','Sipas veturës dhe disponueshmërisë',0.00,'per_booking',1,70),
('Kilometra shtesë','Tarifa caktohet sipas marrëveshjes',0.00,'per_booking',1,80),
('Pastrimi special','Vetëm kur kërkohet paraprakisht',0.00,'per_booking',1,90)");
?><!doctype html><meta charset="utf-8"><link rel="stylesheet" href="style.css"><main class="login"><h1>Modulet shtesë u instaluan</h1><p class="alert">Tabelat për klientë, punëtorë, servis, financa, shërbime shtesë dhe rezervime u krijuan ose ekzistonin. Katalogu fillestar i shërbimeve shtesë u shtua.</p><p>Fshije upgrade.php nga serveri pasi të përfundosh përditësimin.</p><a href="manage.php">Hap menaxhimin</a></main>