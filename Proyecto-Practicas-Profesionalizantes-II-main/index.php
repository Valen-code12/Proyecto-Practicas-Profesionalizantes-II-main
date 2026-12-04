<?php
// ============================================================
// INSTALADOR / ACTUALIZADOR DEL SISTEMA
// ============================================================
// - Crea la base de datos y todas las tablas que usa el sistema.
// - Si ya existen, agrega las columnas que falten (no borra datos).
// - Se puede ejecutar todas las veces que haga falta.
// - Solo funciona desde localhost.
//
// Uso normal:        http://localhost/tu-proyecto/index.php
// Resetear al admin: http://localhost/tu-proyecto/index.php?reset_admin=1
//   (le vuelve a poner la contraseña temporal Admin123!)
//
// ⚠️ Borrá este archivo cuando el sistema esté en un servidor real.
// ============================================================

require_once __DIR__ . '/includes/config.php';   // usa DB_HOST, DB_NAME, DB_USER, DB_PASS

// --- Solo desde la propia computadora ---
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($ip, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    die('Instalador disponible solo desde localhost.');
}

// --- Helpers de salida ---
$salida = [];
function ok(string $m)   { global $salida; $salida[] = ['ok',   $m]; }
function info(string $m) { global $salida; $salida[] = ['info', $m]; }
function aviso(string $m){ global $salida; $salida[] = ['warn', $m]; }
function fallo(string $m){ global $salida; $salida[] = ['err',  $m]; }

// --- Helpers de base de datos ---
function columnaExiste(PDO $pdo, string $tabla, string $columna): bool {
    $s = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c");
    $s->execute([':t' => $tabla, ':c' => $columna]);
    return (int)$s->fetchColumn() > 0;
}

function asegurarColumna(PDO $pdo, string $tabla, string $columna, string $definicion): void {
    if (columnaExiste($pdo, $tabla, $columna)) return;
    $pdo->exec("ALTER TABLE `$tabla` ADD COLUMN `$columna` $definicion");
    ok("Columna <code>$tabla.$columna</code> agregada.");
}

$admin_msg = '';
$terminado = false;

try {
    if (!preg_match('/^[A-Za-z0-9_]+$/', DB_NAME)) {
        throw new Exception('DB_NAME tiene caracteres no válidos.');
    }

    // 1. Conectar sin base de datos y crearla si no existe
    $pdo = new PDO("mysql:host=" . DB_HOST . ";charset=utf8mb4", DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `" . DB_NAME . "`");
    ok("Base de datos <code>" . DB_NAME . "</code> lista.");

    // ==========================================================
    // USUARIOS
    // ==========================================================
    $pdo->exec("CREATE TABLE IF NOT EXISTS usuarios (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(100) NOT NULL,
        email VARCHAR(150) NOT NULL UNIQUE,
        ubi VARCHAR(100) NOT NULL,
        password VARCHAR(255) NOT NULL,
        rol ENUM('usuario','admin','espectador') NOT NULL DEFAULT 'usuario',
        activo TINYINT(1) NOT NULL DEFAULT 1,
        intentos_fallidos INT NOT NULL DEFAULT 0,
        bloqueado_hasta DATETIME DEFAULT NULL,
        dos_pasos TINYINT(1) NOT NULL DEFAULT 0,
        primer_acceso TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ok("Tabla <code>usuarios</code> verificada.");

    // Si la tabla ya existía de una versión vieja, agregar lo que falte
    asegurarColumna($pdo, 'usuarios', 'activo',            "TINYINT(1) NOT NULL DEFAULT 1");
    asegurarColumna($pdo, 'usuarios', 'intentos_fallidos', "INT NOT NULL DEFAULT 0");
    asegurarColumna($pdo, 'usuarios', 'bloqueado_hasta',   "DATETIME DEFAULT NULL");
    asegurarColumna($pdo, 'usuarios', 'dos_pasos',         "TINYINT(1) NOT NULL DEFAULT 0");
    asegurarColumna($pdo, 'usuarios', 'primer_acceso',     "TINYINT(1) NOT NULL DEFAULT 0");
    asegurarColumna($pdo, 'usuarios', 'created_at',        "TIMESTAMP DEFAULT CURRENT_TIMESTAMP");

    // Asegurar que el ENUM de roles incluya 'espectador'
    $pdo->exec("ALTER TABLE usuarios
                MODIFY COLUMN rol ENUM('usuario','admin','espectador') NOT NULL DEFAULT 'usuario'");
    ok("Roles verificados (usuario, admin, espectador).");

    // ==========================================================
    // PRODUCTOS
    // ==========================================================
    $pdo->exec("CREATE TABLE IF NOT EXISTS productos (
        id_producto INT AUTO_INCREMENT PRIMARY KEY,
        codigo_producto VARCHAR(50) NOT NULL,
        nombre_producto VARCHAR(100) NOT NULL,
        precio_producto DECIMAL(10,2),
        stock_producto INT DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ok("Tabla <code>productos</code> verificada.");

    // ==========================================================
    // PROVEEDORES
    // ==========================================================
    $pdo->exec("CREATE TABLE IF NOT EXISTS proveedores (
        id_pro INT AUTO_INCREMENT PRIMARY KEY,
        nombre_pro VARCHAR(100) NOT NULL,
        email_pro VARCHAR(100) NOT NULL,
        telefono_pro VARCHAR(50),
        direccion_pro TEXT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ok("Tabla <code>proveedores</code> verificada.");

    // ==========================================================
    // CÓDIGOS DE VERIFICACIÓN (recuperar contraseña y 2FA)
    // ==========================================================
    $pdo->exec("CREATE TABLE IF NOT EXISTS codigos_verificacion (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        tipo VARCHAR(20) NOT NULL,
        codigo_hash CHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        usado TINYINT(1) NOT NULL DEFAULT 0,
        intentos INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_codigo_busqueda (user_id, tipo, usado),
        FOREIGN KEY (user_id) REFERENCES usuarios(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ok("Tabla <code>codigos_verificacion</code> verificada.");

    // ==========================================================
    // REMEMBER TOKENS (logout.php y reestablecer_contrasena.php los usan)
    // ==========================================================
    $pdo->exec("CREATE TABLE IF NOT EXISTS remember_tokens (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        token VARCHAR(64) NOT NULL UNIQUE,
        expires_at DATETIME NOT NULL,
        FOREIGN KEY (user_id) REFERENCES usuarios(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ok("Tabla <code>remember_tokens</code> verificada.");

    // ==========================================================
    // USUARIO ADMIN
    // ==========================================================
    $adminEmail = 'admin@sistema.com';
    $adminPass  = 'Admin123!';

    $s = $pdo->prepare("SELECT id FROM usuarios WHERE email = :e");
    $s->execute([':e' => $adminEmail]);
    $admin = $s->fetch();

    if (!$admin) {
        // Admin nuevo: con contraseña temporal, que debe cambiar al primer ingreso
        $pdo->prepare("INSERT INTO usuarios (nombre, email, ubi, password, rol, activo, primer_acceso)
                       VALUES ('Administrador', :e, 'Lomas de Zamora', :p, 'admin', 1, 1)")
            ->execute([':e' => $adminEmail, ':p' => password_hash($adminPass, PASSWORD_DEFAULT)]);
        ok("Usuario administrador creado.");
        $admin_msg = "Ingresá con <strong>$adminEmail</strong> y la contraseña temporal <strong>$adminPass</strong>. El sistema te va a pedir que la cambies.";
    } else {
        // Admin existente: destrabarlo (rol, activo, bloqueo) sin tocar su contraseña
        $pdo->prepare("UPDATE usuarios
                       SET rol = 'admin', activo = 1, intentos_fallidos = 0, bloqueado_hasta = NULL
                       WHERE email = :e")
            ->execute([':e' => $adminEmail]);
        info("El administrador ya existía: se destrabó (activo, sin bloqueo). Su contraseña no se modificó.");

        if (($_GET['reset_admin'] ?? '') === '1') {
            $pdo->prepare("UPDATE usuarios SET password = :p, primer_acceso = 1 WHERE email = :e")
                ->execute([':p' => password_hash($adminPass, PASSWORD_DEFAULT), ':e' => $adminEmail]);
            aviso("Contraseña del administrador reseteada.");
            $admin_msg = "Ingresá con <strong>$adminEmail</strong> y la contraseña temporal <strong>$adminPass</strong>. El sistema te va a pedir que la cambies.";
        } else {
            $admin_msg = "Si no recordás la contraseña del admin, abrí <code>index.php?reset_admin=1</code>.";
        }
    }

    // Desbloquear también a cualquier usuario que haya quedado bloqueado por intentos
    $pdo->exec("UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL WHERE bloqueado_hasta IS NOT NULL");

    $pdo = null;
    $terminado = true;

} catch (Throwable $e) {
    error_log('[instalador] ' . $e->getMessage());
    fallo("Error durante la instalación: " . e($e->getMessage()));
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Instalación del sistema</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container mt-5" style="max-width: 640px;">
    <div class="card shadow">
        <div class="card-header bg-dark text-white"><h4 class="mb-0">🔧 Instalación / Actualización</h4></div>
        <div class="card-body">
            <ul class="list-unstyled mb-3">
                <?php foreach ($salida as [$tipo, $msg]):
                    $icono = ['ok' => '✅', 'info' => 'ℹ️', 'warn' => '⚠️', 'err' => '❌'][$tipo];
                    $clase = $tipo === 'err' ? 'text-danger' : ($tipo === 'warn' ? 'text-warning' : '');
                ?>
                    <li class="<?php echo $clase; ?>"><?php echo $icono . ' ' . $msg; ?></li>
                <?php endforeach; ?>
            </ul>

            <?php if ($terminado): ?>
                <div class="alert alert-success"><strong>Proceso completado.</strong></div>
                <?php if ($admin_msg): ?>
                    <div class="alert alert-info"><?php echo $admin_msg; ?></div>
                <?php endif; ?>
                <a href="login.php" class="btn btn-primary">Ir al Login</a>
                <p class="text-muted small mt-3 mb-0">
                    Podés volver a abrir esta página cuando quieras: no borra datos, solo agrega lo que falte.
                    Eliminá <code>index.php</code> antes de publicar el sistema en un servidor.
                </p>
            <?php else: ?>
                <div class="alert alert-danger mb-0">
                    La instalación no se completó. Verificá que MySQL esté iniciado en XAMPP y que los datos de
                    <code>includes/config.php</code> sean correctos.
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>