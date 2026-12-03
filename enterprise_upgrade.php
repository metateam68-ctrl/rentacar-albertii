<?php
declare(strict_types=1);

/**
 * RENT A CAR ALBERTI – Enterprise schema foundation.
 * Run once from an authenticated administrator session after a full DB backup.
 * Safe to re-run: checks tables/columns/indexes before creating them.
 * This creates the multi-branch data foundation; it does NOT activate branch-aware
 * screens, employee permissions, GPS, or payment workflows by itself.
 */
session_start();
if (empty($_SESSION['admin_id'])) {
    http_response_code(403);
    exit('Vetëm administratori mund të vazhdojë.');
}
require __DIR__ . '/config.local.php';

$pdo = new PDO(
    'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
    DB_USER,
    DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

function tableExists(PDO $pdo, string $table): bool {
    $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $s->execute([$table]);
    return (int)$s->fetchColumn() > 0;
}
function columnExists(PDO $pdo, string $table, string $column): bool {
    $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $s->execute([$table, $column]);
    return (int)$s->fetchColumn() > 0;
}
function indexExists(PDO $pdo, string $table, string $index): bool {
    $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?');
    $s->execute([$table, $index]);
    return (int)$s->fetchColumn() > 0;
}

$pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    migration_key VARCHAR(120) NOT NULL UNIQUE,
    applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS branches (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(30) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    address VARCHAR(255) NULL,
    phone VARCHAR(50) NULL,
    email VARCHAR(190) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->prepare("INSERT INTO branches(code,name,address,phone,is_default)
    VALUES('XERXE','Xerxe – Rahovec','Xerxe – Rahovec, Kosovë','044 548 111',1)
    ON DUPLICATE KEY UPDATE name=VALUES(name)")->execute();
$defaultBranchId = (int)$pdo->query("SELECT id FROM branches WHERE code='XERXE' LIMIT 1")->fetchColumn();

$tablesToBranch = ['vehicles', 'bookings', 'expenses', 'vehicle_events'];
foreach ($tablesToBranch as $table) {
    if (!tableExists($pdo, $table)) {
        continue;
    }
    if (!columnExists($pdo, $table, 'branch_id')) {
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN branch_id INT NULL");
    }
    $pdo->prepare("UPDATE `$table` SET branch_id=? WHERE branch_id IS NULL")->execute([$defaultBranchId]);
    if (!indexExists($pdo, $table, 'idx_' . $table . '_branch')) {
        $indexName = "idx_" . $table . "_branch";
        $pdo->exec("CREATE INDEX `$indexName` ON `$table`(branch_id)");
    }
}

if (tableExists($pdo, 'employees')) {
    if (!columnExists($pdo, 'employees', 'branch_id')) {
        $pdo->exec('ALTER TABLE employees ADD COLUMN branch_id INT NULL');
    }
    $pdo->prepare('UPDATE employees SET branch_id=? WHERE branch_id IS NULL')->execute([$defaultBranchId]);
    if (!indexExists($pdo, 'employees_branch_idx')) {
        $pdo->exec('CREATE INDEX employees_branch_idx ON employees(branch_id)');
    }
}

$pdo->exec("CREATE TABLE IF NOT EXISTS employee_branch_access (
    employee_id INT NOT NULL,
    branch_id INT NOT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(employee_id, branch_id),
    INDEX(branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS employee_permissions (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    permission_key VARCHAR(100) NOT NULL,
    allowed TINYINT(1) NOT NULL DEFAULT 0,
    UNIQUE KEY employee_permission_unique(employee_id, permission_key),
    INDEX(employee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS vehicle_transfers (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT NOT NULL,
    from_branch_id INT NULL,
    to_branch_id INT NOT NULL,
    transferred_by INT NULL,
    transfer_at DATETIME NOT NULL,
    note TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX(vehicle_id),
    INDEX(from_branch_id),
    INDEX(to_branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS booking_status_history (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    old_status VARCHAR(40) NULL,
    new_status VARCHAR(40) NOT NULL,
    changed_by INT NULL,
    note TEXT NULL,
    changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX(booking_id),
    INDEX(changed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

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

$pdo->exec("CREATE TABLE IF NOT EXISTS vehicle_blocks (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT NOT NULL,
    branch_id INT NULL,
    start_at DATETIME NOT NULL,
    end_at DATETIME NOT NULL,
    reason ENUM('maintenance','damage','inspection','internal_use','other') NOT NULL DEFAULT 'other',
    note TEXT NULL,
    status ENUM('active','cancelled','completed') NOT NULL DEFAULT 'active',
    created_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX(vehicle_id, start_at, end_at),
    INDEX(branch_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS rental_inspections (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NOT NULL,
    vehicle_id INT NOT NULL,
    inspection_type ENUM('pickup','return') NOT NULL,
    branch_id INT NULL,
    mileage INT NULL,
    fuel_level VARCHAR(40) NULL,
    cleanliness VARCHAR(40) NULL,
    damage_notes TEXT NULL,
    checklist_json LONGTEXT NULL,
    inspected_by INT NULL,
    inspected_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX(booking_id),
    INDEX(vehicle_id),
    INDEX(branch_id, inspected_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS document_files (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    booking_id INT NULL,
    customer_id INT NULL,
    vehicle_id INT NULL,
    document_type VARCHAR(60) NOT NULL,
    storage_path VARCHAR(500) NOT NULL,
    original_name VARCHAR(255) NULL,
    mime_type VARCHAR(120) NULL,
    file_size BIGINT NULL,
    uploaded_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX(booking_id),
    INDEX(customer_id),
    INDEX(vehicle_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS notification_queue (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    channel ENUM('whatsapp','email') NOT NULL,
    recipient VARCHAR(190) NOT NULL,
    template_key VARCHAR(120) NOT NULL,
    payload_json LONGTEXT NOT NULL,
    status ENUM('queued','processing','sent','failed','cancelled') NOT NULL DEFAULT 'queued',
    attempts TINYINT NOT NULL DEFAULT 0,
    next_attempt_at DATETIME NULL,
    last_error TEXT NULL,
    sent_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX(status, next_attempt_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

if (tableExists($pdo, 'bookings')) {
    $statusColumn = $pdo->query("SHOW COLUMNS FROM bookings LIKE 'status'")->fetch();
    if ($statusColumn && str_contains((string)$statusColumn['Type'], "'pending'") && !str_contains((string)$statusColumn['Type'], "'active'")) {
        $pdo->exec("ALTER TABLE bookings MODIFY status ENUM('pending','confirmed','ready','active','return_inspection','completed','cancelled') NOT NULL DEFAULT 'pending'");
    }
}

$pdo->prepare("INSERT IGNORE INTO schema_migrations(migration_key) VALUES(?)")->execute(['enterprise_foundation_2026_12']);
?><!doctype html>
<html lang="sq"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>ALBERTI – Enterprise foundation</title><link rel="stylesheet" href="style.css">
<main class="login"><h1>Themelet Enterprise u përgatitën</h1>
<p class="alert">Dega fillestare u krijua dhe të dhënat ekzistuese u lidhën me të. U krijuan tabelat bazë për qasje sipas degëve, transferime, histori statusesh, depozita, bllokime të veturave, inspektime, dokumente dhe radhë njoftimesh.</p>
<p><strong>Kujdes:</strong> Ky është migrim i skemës së databazës. Nuk aktivizon ende filtrimin e degëve në ekranet ekzistuese, hyrjen e punëtorëve, pagesat e depozitave, ngarkimin e fotografive apo njoftimet automatike. Këto kërkojnë modulet përkatëse dhe testim.</p>
<p>Bëj backup dhe fshije këtë skedar nga serveri pas ekzekutimit.</p><a href="index.php?admin=1">Kthehu në panel</a></main></html>
