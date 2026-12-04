<?php
// includes/menu.php - Sidebar lateral fijo (estilo dashboard.php)
$pagina_actual = $pagina_actual ?? '';
$rolActual = $_SESSION['user_rol'] ?? 'usuario';
?>
<aside class="sidebar">
    <div class="marca">Mi Sistema</div>
    <nav>
        <a href="dashboard.php" class="<?php echo $pagina_actual === 'dashboard' ? 'activo' : ''; ?>">
            <i class="bi bi-grid"></i> Panel
        </a>

        <?php if (in_array($rolActual, ['admin', 'espectador'], true)): ?>
            <a href="usuarios.php" class="<?php echo $pagina_actual === 'usuarios' ? 'activo' : ''; ?>">
                <i class="bi bi-people"></i> Usuarios
            </a>
        <?php endif; ?>

        <a href="productos.php" class="<?php echo $pagina_actual === 'productos' ? 'activo' : ''; ?>">
            <i class="bi bi-box-seam"></i> Productos
        </a>
        <a href="proveedores.php" class="<?php echo $pagina_actual === 'proveedores' ? 'activo' : ''; ?>">
            <i class="bi bi-building"></i> Proveedores
        </a>
        <a href="perfil.php" class="<?php echo $pagina_actual === 'perfil' ? 'activo' : ''; ?>">
            <i class="bi bi-person-circle"></i> Mi perfil
        </a>
    </nav>
    <a href="logout.php" class="salir">
        <i class="bi bi-box-arrow-right"></i> Cerrar sesión
    </a>
</aside>