<?php
declare(strict_types=1);
function alberti_audit_init(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS audit_log (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        admin_id INT NULL,
        action VARCHAR(120) NOT NULL,
        details TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(created_at), INDEX(admin_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
/** Shkruan ngjarjen; gabimi i auditimit nuk e ndal veprimin kryesor. */
function alberti_audit(PDO $pdo, string $action, string $details=''): void {
    try {
        $stmt=$pdo->prepare('INSERT INTO audit_log(admin_id,action,details) VALUES(?,?,?)');
        $stmt->execute([isset($_SESSION['admin_id'])?(int)$_SESSION['admin_id']:null,mb_substr($action,0,120),mb_substr($details,0,1500)]);
    } catch (Throwable $e) {
        error_log('ALBERTI audit log: '.$e->getMessage());
    }
}
