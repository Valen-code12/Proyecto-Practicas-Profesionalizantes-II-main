<?php
// ============================================================
// CONFIGURACIÓN CENTRAL - VERSIÓN PDO
// ============================================================

// --- Configuración de sesión segura ---
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_samesite', 'Strict');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Configuración de base de datos ---
define('DB_HOST', 'localhost');
define('DB_NAME', 'sistema_tm');
define('DB_USER', 'root');
define('DB_PASS', '');

// --- Función para obtener conexión PDO (Singleton) ---
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]);
        } catch (PDOException $e) {
            die("Error de conexión a la base de datos: " . $e->getMessage());
        }
    }
    return $pdo;
}

// --- Función para proteger páginas ---
function requireLogin(): void {
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit();
    }
    // Primer acceso / contraseña temporal: obligar a cambiarla antes de usar el sistema
    if (!empty($_SESSION['forzar_cambio']) && basename($_SERVER['SCRIPT_NAME']) !== 'cambiar_contrasena.php') {
        header("Location: cambiar_contrasena.php");
        exit();
    }
}

// --- Función para requerir admin ---
function requireAdmin(): void {
    requireLogin();
    if (!isAdmin()) {
        header("Location: dashboard.php?error=acceso_denegado");
        exit();
    }
}

// --- Función para verificar admin ---
function isAdmin(): bool {
    return isset($_SESSION['user_rol']) && $_SESSION['user_rol'] === 'admin';
}

// --- Función para verificar si puede editar (admin o usuario) ---
function canEdit(): bool {
    return isset($_SESSION['user_rol']) && in_array($_SESSION['user_rol'], ['admin', 'usuario']);
}

// --- Función para escapar salidas (XSS) ---
function e(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

// --- Función para generar token CSRF ---
function generateCSRFToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// --- Función para validar CSRF ---
function validateCSRFToken(string $token): bool {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

// --- Botón "Volver al inicio" reutilizable ---
function botonVolverInicio(string $extra = ''): string {
    return '<a href="dashboard.php" class="btn btn-outline-secondary btn-sm ' . $extra . '">🏠 Volver al Inicio</a>';
}

// --- Botón "Volver" a página anterior ---
function botonVolver(string $url = 'dashboard.php', string $label = '← Volver'): string {
    return '<a href="' . e($url) . '" class="btn btn-secondary btn-sm">' . $label . '</a>';
}

// --- Función para verificar si un email ya existe ---
function emailExiste(PDO $pdo, string $email, string $tabla = 'usuarios', int $excluirId = 0): bool {
    $columna = ($tabla === 'proveedores') ? 'email_pro' : 'email';
    $columnaId = ($tabla === 'proveedores') ? 'id_pro' : 'id';
    
    $sql = "SELECT COUNT(*) FROM $tabla WHERE $columna = :email";
    $params = [':email' => $email];
    
    if ($excluirId > 0) {
        $sql .= " AND $columnaId != :id";
        $params[':id'] = $excluirId;
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn() > 0;
}

// --- Función para verificar si un código de producto ya existe ---
function codigoProductoExiste(PDO $pdo, string $codigo, int $excluirId = 0): bool {
    $sql = "SELECT COUNT(*) FROM productos WHERE codigo_producto = :codigo";
    $params = [':codigo' => $codigo];
    
    if ($excluirId > 0) {
        $sql .= " AND id_producto != :id";
        $params[':id'] = $excluirId;
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn() > 0;
}

// --- Función para obtener productos con stock bajo ---
function obtenerProductosStockBajo(PDO $pdo, int $limite = 20): array {
    $stmt = $pdo->prepare("SELECT id_producto, codigo_producto, nombre_producto, stock_producto 
                           FROM productos 
                           WHERE stock_producto <= :limite 
                           ORDER BY stock_producto ASC");
    $stmt->execute([':limite' => $limite]);
    return $stmt->fetchAll();
}
?>