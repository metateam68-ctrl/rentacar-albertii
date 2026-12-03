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
"CREATE TABLE IF NOT EXISTS settings(setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT)"
];
foreach($ddl as $sql)$pdo->exec($sql);
$pdo->exec("INSERT IGNORE INTO settings(setting_key,setting_value) VALUES ('business_name','RENT A CAR ALBERTI SH.P.K.'),('currency','EUR')");
?><!doctype html><meta charset="utf-8"><link rel="stylesheet" href="style.css"><main class="login"><h1>Modulet shtesë u instaluan</h1><p class="alert">Tabelat për klientë, punëtorë, blacklist, servis, shpenzime dhe ditëlindje u krijuan ose ekzistonin.</p><p>Fshije upgrade.php nga serveri pasi të përfundosh përditësimin.</p><a href="manage.php">Hap menaxhimin</a></main>