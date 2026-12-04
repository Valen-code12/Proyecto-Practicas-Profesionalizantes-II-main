<?php
// Ejecutar UNA vez desde el navegador y luego borrar este archivo.
// Funciona desde la raíz o desde includes/
require_once file_exists(__DIR__ . '/config.php') ? __DIR__ . '/config.php' : __DIR__ . '/includes/config.php';
$pdo = getDB();

function columnaExiste(PDO $pdo, string $tabla, string $col): bool {
    $s = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c");
    $s->execute([':t' => $tabla, ':c' => $col]);
    return $s->fetchColumn() > 0;
}

if (!columnaExiste($pdo, 'usuarios', 'primer_acceso')) {
    $pdo->exec("ALTER TABLE usuarios ADD COLUMN primer_acceso TINYINT(1) NOT NULL DEFAULT 0");
    echo "✅ Columna primer_acceso agregada.<br>";
}
if (!columnaExiste($pdo, 'usuarios', 'dos_pasos')) {
    $pdo->exec("ALTER TABLE usuarios ADD COLUMN dos_pasos TINYINT(1) NOT NULL DEFAULT 0");
    echo "✅ Columna dos_pasos agregada.<br>";
}

$pdo->exec("CREATE TABLE IF NOT EXISTS codigos_verificacion (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    tipo ENUM('reset','2fa') NOT NULL,
    codigo_hash CHAR(64) NOT NULL,
    intentos TINYINT NOT NULL DEFAULT 0,
    usado TINYINT(1) NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_tipo (user_id, tipo),
    FOREIGN KEY (user_id) REFERENCES usuarios(id) ON DELETE CASCADE
)");
echo "✅ Tabla codigos_verificacion verificada.<br><strong>Listo. Borrá este archivo.</strong>";