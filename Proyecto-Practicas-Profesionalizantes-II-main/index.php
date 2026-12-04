<?php
// ============================================================
// INSTALADOR / ACTUALIZADOR DEL SISTEMA - VERSIÓN CON PDO
// ============================================================
// Ejecutar UNA SOLA VEZ para crear/actualizar la base de datos.
// Detecta si las tablas ya existen y actualiza la estructura.

try {
    // 1. Conectar a MySQL sin seleccionar base de datos
    $pdo = new PDO("mysql:host=localhost;charset=utf8mb4", "root", "", [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);

    // 2. Crear base de datos si no existe
    $pdo->exec("CREATE DATABASE IF NOT EXISTS sistema_tm CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE sistema_tm");

    echo "<h2>🔧 Instalación / Actualización</h2>";

    // ==========================================================
    // TABLA DE USUARIOS
    // ==========================================================
    $pdo->exec("CREATE TABLE IF NOT EXISTS usuarios (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(100) NOT NULL,
        email VARCHAR(150) NOT NULL UNIQUE,
        ubi VARCHAR(100) NOT NULL,
        password VARCHAR(255) NOT NULL,
        rol ENUM('usuario', 'admin', 'espectador') DEFAULT 'usuario',
        activo TINYINT(1) DEFAULT 1,
        intentos_fallidos INT DEFAULT 0,
        bloqueado_hasta DATETIME DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    echo "✅ Tabla 'usuarios' verificada.<br>";

    // 🔧 ACTUALIZAR ENUM si la tabla ya existía con solo ('usuario','admin')
    try {
        $pdo->exec("ALTER TABLE usuarios 
                    MODIFY COLUMN rol ENUM('usuario', 'admin', 'espectador') DEFAULT 'usuario'");
        echo "✅ ENUM de roles actualizado (admin, espectador, usuario).<br>";
    } catch (PDOException $e) {
        echo "ℹ️ ENUM de roles ya estaba actualizado.<br>";
    }

    // ==========================================================
    // TABLA DE PRODUCTOS
    // ==========================================================
    $pdo->exec("CREATE TABLE IF NOT EXISTS productos (
        id_producto INT AUTO_INCREMENT PRIMARY KEY,
        codigo_producto VARCHAR(50) NOT NULL,
        nombre_producto VARCHAR(100) NOT NULL,
        precio_producto DECIMAL(10, 2),
        stock_producto INT DEFAULT 0
    )");
    echo "✅ Tabla 'productos' verificada.<br>";

    // ==========================================================
    // TABLA DE PROVEEDORES
    // ==========================================================
    $pdo->exec("CREATE TABLE IF NOT EXISTS proveedores (
        id_pro INT AUTO_INCREMENT PRIMARY KEY,
        nombre_pro VARCHAR(100) NOT NULL,
        email_pro VARCHAR(100) NOT NULL,
        telefono_pro VARCHAR(50),
        direccion_pro TEXT
    )");
    echo "✅ Tabla 'proveedores' verificada.<br>";

    // ==========================================================
    // TABLAS AUXILIARES
    // ==========================================================
    $pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (
        id INT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(150) NOT NULL,
        token VARCHAR(64) NOT NULL UNIQUE,
        expires_at DATETIME NOT NULL,
        used TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS remember_tokens (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        token VARCHAR(64) NOT NULL UNIQUE,
        expires_at DATETIME NOT NULL,
        FOREIGN KEY (user_id) REFERENCES usuarios(id) ON DELETE CASCADE
    )");
    echo "✅ Tablas auxiliares verificadas.<br>";

    // ==========================================================
    // CREAR / REPARAR USUARIO ADMIN POR DEFECTO
    // ==========================================================
    $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE email = 'admin@sistema.com'");
    $stmt->execute();
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$admin) {
        // Crear admin nuevo
        $hash = password_hash("Admin123!", PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO usuarios (nombre, email, ubi, password, rol, activo) 
                               VALUES ('Administrador', 'admin@sistema.com', 'Sede Central', :password, 'admin', 1)");
        $stmt->execute([':password' => $hash]);
        echo "✅ Usuario administrador creado: <strong>admin@sistema.com / Admin123!</strong><br>";
    } else {
        // Reparar admin existente (por si el rol está mal, la cuenta está bloqueada o inactiva)
        $hash = password_hash("Admin123!", PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE usuarios 
                               SET rol = 'admin', 
                                   activo = 1, 
                                   intentos_fallidos = 0, 
                                   bloqueado_hasta = NULL,
                                   password = :password
                               WHERE email = 'admin@sistema.com'");
        $stmt->execute([':password' => $hash]);
        echo "🔧 Usuario administrador <strong>reparado</strong> y contraseña reseteada a <strong>Admin123!</strong><br>";
    }

    echo "<br><strong>✅ Proceso completado.</strong><br>";
    echo "<a href='login.php' class='btn btn-primary mt-3'>Ir al Login</a>";
    echo "<br><br><small class='text-muted'>⚠️ Por seguridad, eliminá este archivo (index.php) después de usarlo.</small>";

    $pdo = null;

} catch (PDOException $e) {
    die("❌ Error en la instalación: " . $e->getMessage());
}
?>