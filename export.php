<?php
session_start();if(empty($_SESSION['admin_id'])){http_response_code(403);exit('Forbidden');}
require __DIR__.'/config.local.php';
$pdo=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="alberti-backup-'.date('Y-m-d-His').'.sql"');
$q=chr(96);echo "-- RENT A CAR ALBERTI database backup\nSET FOREIGN_KEY_CHECKS=0;\n";
$tables=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
foreach($tables as $table){
 $safe=str_replace($q,$q.$q,$table);$ident=$q.$safe.$q;
 echo "\nDROP TABLE IF EXISTS ".$ident.";\n";
 $create=$pdo->query("SHOW CREATE TABLE ".$ident)->fetch(PDO::FETCH_NUM);echo $create[1].";\n";
 foreach($pdo->query("SELECT * FROM ".$ident) as $row){
  $cols=array_map(fn($x)=>$q.str_replace($q,$q.$q,$x).$q,array_keys($row));
  $vals=array_map(fn($v)=>$v===null?'NULL':$pdo->quote((string)$v),array_values($row));
  echo "INSERT INTO ".$ident." (".implode(',',$cols).") VALUES (".implode(',',$vals).");\n";
 }
}
echo "SET FOREIGN_KEY_CHECKS=1;\n";
