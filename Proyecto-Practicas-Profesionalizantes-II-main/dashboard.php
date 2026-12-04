<?php
require_once 'includes/config.php';
requireLogin();

$nombre = $_SESSION['user_nombre'] ?? 'Usuario';
$email = $_SESSION['user_email'] ?? '';
$rol = $_SESSION['user_rol'] ?? 'usuario';

if ($rol === 'admin') {
    $mensaje_rol = "👑 Bienvenido <strong>" . e($nombre) . "</strong>. Tienes acceso completo al sistema.";
} elseif ($rol === 'espectador') {
    $mensaje_rol = "👁️ Bienvenido <strong>" . e($nombre) . "</strong>. Tienes acceso de solo lectura.";
} else {
    $mensaje_rol = "👤 Bienvenido <strong>" . e($nombre) . "</strong>. Puedes gestionar productos y proveedores.";
}

$error_acceso = $_GET['error'] ?? '';
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
    <link href="css/estilos.css" rel="stylesheet">
</head>
<body>
<div class="app">

    <?php
    $pagina_actual = 'dashboard';
    include 'includes/menu.php';
    ?>

    <main class="contenido">
        <?php if ($error_acceso === 'acceso_denegado'): ?>
            <div class="alert alert-danger">Acceso denegado. No tienes permisos para esa sección.</div>
        <?php endif; ?>

        <header>
            <h1>Hola, <?php echo e($nombre); ?></h1>
            <p class="subtitulo"><?php echo $mensaje_rol; ?></p>
        </header>

        <section class="datos">
            <div><small>Email</small><span><?php echo e($email); ?></span></div>
            <div><small>Ubicación</small><span><?php echo e($_SESSION['user_ubi'] ?? 'No especificada'); ?></span></div>
            <div><small>Rol</small><span class="rol-badge"><?php echo e($rol); ?></span></div>
        </section>

        <section>
            <h2 class="h5 mb-3">Módulos del sistema</h2>
            <div class="modulos">
                <?php if (in_array($rol, ['admin', 'espectador'], true)): ?>
    <div class="card modulo">
        <div class="modulo-icono teal"><i class="bi bi-people"></i></div>
        <h3 class="h5 m-0">Usuarios</h3>
        <p>Gestión de usuarios del sistema</p>
        <a href="usuarios.php" class="btn btn-primary align-self-start">Acceder</a>
    </div>
<?php endif; ?>
                <div class="card modulo">
                    <div class="modulo-icono ink"><i class="bi bi-box-seam"></i></div>
                    <h3 class="h5 m-0">Productos</h3>
                    <p>Gestión de productos</p>
                    <a href="productos.php" class="btn btn-primary align-self-start">Acceder</a>
                </div>
                <div class="card modulo">
                    <div class="modulo-icono amber"><i class="bi bi-building"></i></div>
                    <h3 class="h5 m-0">Proveedores</h3>
                    <p>Gestión de proveedores</p>
                    <a href="proveedores.php" class="btn btn-primary align-self-start">Acceder</a>
                </div>
            </div>
        </section>
    </main>
</div>
</body>
</html>