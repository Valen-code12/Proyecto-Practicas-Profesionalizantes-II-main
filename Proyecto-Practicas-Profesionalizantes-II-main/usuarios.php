<?php
require_once 'includes/config.php';
require_once 'includes/localidades.php';
requireLogin(); // ← cualquier usuario logueado puede VER la tabla

$pdo = getDB();
$error = "";
$exito = "";

// ============================================================
// ACCIONES SOLO PARA ADMIN (bloqueadas para espectador/usuario)
// ============================================================

// --- TOGGLE activo/inactivo ---
if (isset($_GET['toggle']) && isset($_GET['id'])) {
    if (!isAdmin()) {
        header("Location: usuarios.php?error=sin_permiso");
        exit();
    }
    $id = (int)$_GET['id'];
    $estado = (int)$_GET['toggle'];
    
    if ($id == $_SESSION['user_id']) {
        header("Location: usuarios.php?error=no_te_puedes_desactivar");
        exit();
    }
    
    $stmt = $pdo->prepare("UPDATE usuarios SET activo = :activo WHERE id = :id");
    $stmt->execute([':activo' => $estado, ':id' => $id]);
    header("Location: usuarios.php?msg=estado_cambiado");
    exit();
}

// --- CAMBIAR ROL ---
if (isset($_POST['cambiar_rol'])) {
    if (!isAdmin()) {
        $error = "Solo administradores pueden cambiar roles.";
    } elseif (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = "Token de seguridad inválido.";
    } else {
        $id = (int)$_POST['id_usuario'];
        $nuevoRol = $_POST['nuevo_rol'] ?? 'usuario';
        
        if (!in_array($nuevoRol, ['admin', 'espectador', 'usuario'])) {
            $error = "Rol inválido.";
        } elseif ($id == $_SESSION['user_id'] && $nuevoRol !== 'admin') {
            $error = "No puedes quitarte a ti mismo el rol de administrador.";
        } else {
            $stmt = $pdo->prepare("UPDATE usuarios SET rol = :rol WHERE id = :id");
            $stmt->execute([':rol' => $nuevoRol, ':id' => $id]);
            header("Location: usuarios.php?msg=rol_cambiado");
            exit();
        }
    }
}

// --- ELIMINAR usuario ---
if (isset($_GET['eliminar'])) {
    if (!isAdmin()) {
        header("Location: usuarios.php?error=sin_permiso");
        exit();
    }
    $id = (int)$_GET['eliminar'];
    if ($id == $_SESSION['user_id']) {
        header("Location: usuarios.php?error=no_te_puedes_eliminar");
        exit();
    }
    $stmt = $pdo->prepare("DELETE FROM usuarios WHERE id = :id");
    $stmt->execute([':id' => $id]);
    header("Location: usuarios.php?msg=eliminado");
    exit();
}

// --- CREAR o EDITAR usuario (solo admin) ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && !isset($_POST['cambiar_rol'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = "Token de seguridad inválido.";
    } elseif (!isAdmin()) {
        $error = "Solo administradores pueden gestionar usuarios.";
    } else {
        $accion = $_POST['accion'] ?? 'crear';
        $nombre = trim($_POST['nombre'] ?? '');
        $email  = trim($_POST['email'] ?? '');
        $ubi    = trim($_POST['ubi'] ?? '');
        $rol    = $_POST['rol'] ?? 'usuario';
        $password = $_POST['password'] ?? '';
        $id_usuario = (int)($_POST['id_usuario'] ?? 0);
        
        if (!in_array($rol, ['admin', 'espectador', 'usuario'])) {
            $rol = 'usuario';
        }
        
        if (empty($nombre) || empty($email) || empty($ubi)) {
            $error = "Todos los campos obligatorios deben estar completos.";
        } elseif (!localidadValida($ubi)) {
            $error = "La localidad seleccionada no es válida.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "El email no tiene un formato válido.";
        }
        elseif (emailExiste($pdo, $email, 'usuarios', $id_usuario)) {
            $error = "⚠️ Usuario ya registrado: el email <strong>" . e($email) . "</strong> ya existe.";
        } else {
            if ($accion === 'editar' && $id_usuario > 0) {
                if (!empty($password)) {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    // Si el admin asigna una contraseña a OTRO usuario, es temporal: obligar a cambiarla
                    $esTemporal = ($id_usuario !== (int)$_SESSION['user_id']) ? 1 : 0;
                    $stmt = $pdo->prepare("UPDATE usuarios SET nombre=:n, email=:e, ubi=:u, rol=:r, password=:p, primer_acceso=$esTemporal WHERE id=:id");
                    $stmt->execute([':n'=>$nombre, ':e'=>$email, ':u'=>$ubi, ':r'=>$rol, ':p'=>$hash, ':id'=>$id_usuario]);
                } else {
                    $stmt = $pdo->prepare("UPDATE usuarios SET nombre=:n, email=:e, ubi=:u, rol=:r WHERE id=:id");
                    $stmt->execute([':n'=>$nombre, ':e'=>$email, ':u'=>$ubi, ':r'=>$rol, ':id'=>$id_usuario]);
                }
                header("Location: usuarios.php?msg=actualizado");
                exit();
            } else {
                if (strlen($password) < 6) {
                    $error = "La contraseña debe tener al menos 6 caracteres.";
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("INSERT INTO usuarios (nombre, email, ubi, password, rol, primer_acceso) 
                                           VALUES (:n, :e, :u, :p, :r, 1)");
                    $stmt->execute([':n'=>$nombre, ':e'=>$email, ':u'=>$ubi, ':p'=>$hash, ':r'=>$rol]);
                    header("Location: usuarios.php?msg=creado");
                    exit();
                }
            }
        }
    }
}

// --- Mensajes ---
$msg = $_GET['msg'] ?? '';
if ($msg === 'creado') $exito = "Usuario creado correctamente.";
if ($msg === 'actualizado') $exito = "Usuario actualizado correctamente.";
if ($msg === 'eliminado') $exito = "Usuario eliminado correctamente.";
if ($msg === 'estado_cambiado') $exito = "Estado del usuario actualizado.";
if ($msg === 'rol_cambiado') $exito = "Rol del usuario actualizado.";
if (($_GET['error'] ?? '') === 'sin_permiso') $error = "No tienes permisos.";
if (($_GET['error'] ?? '') === 'no_te_puedes_eliminar') $error = "No puedes eliminarte a ti mismo.";
if (($_GET['error'] ?? '') === 'no_te_puedes_desactivar') $error = "No puedes desactivar tu propia cuenta.";

// --- Obtener usuarios ---
$stmt = $pdo->query("SELECT * FROM usuarios ORDER BY id ASC");
$usuarios = $stmt->fetchAll();

$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Usuarios</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        th.ordenable { cursor: pointer; user-select: none; white-space: nowrap; }
        th.ordenable:hover { background-color: #343a40; }
        .paginacion .page-link { cursor: pointer; }
        .selector-rol { min-width: 120px; }
    </style>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    <link href="css/estilos.css" rel="stylesheet">
</head>
<body>
<div class="app">

<?php
$pagina_actual = 'usuarios';
include 'includes/menu.php';
?>

<main class="contenido">
    <div class="d-flex justify-content-between mb-3">
        <h2>Usuarios</h2>
        <div>
            <button type="button" class="btn btn-outline-primary" onclick="exportarCSV()">
                📥 Exportar CSV
            </button>
            <?php if (isAdmin()): ?>
                <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalUsuario"
                        onclick="limpiarFormularioUsuario()">
                    + Nuevo Usuario
                </button>
            <?php endif; ?>
        </div>
    </div>

    <?php if($error): ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>
    
    <?php if($exito): ?>
        <div class="alert alert-success"><?php echo e($exito); ?></div>
    <?php endif; ?>

    <!-- 🔍 BARRA DE BÚSQUEDA + FILTROS -->
    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-2 align-items-center">
                <div class="col-md-<?php echo isAdmin() ? '4' : '6'; ?>">
                    <div class="input-group">
                        <span class="input-group-text">🔍</span>
                        <input type="text" id="buscador" class="form-control" 
                               placeholder="Buscar por nombre o email...">
                        <button class="btn btn-outline-secondary" type="button" onclick="limpiarBuscador()">✕</button>
                    </div>
                </div>
                <?php if (isAdmin()): ?>
                    <div class="col-md-2">
                        <select id="filtroRol" class="form-select" onchange="aplicarFiltros()">
                            <option value="todos">📋 Todos los roles</option>
                            <option value="admin">👑 Administradores</option>
                            <option value="usuario">👤 Usuarios</option>
                            <option value="espectador">👁️ Espectadores</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select id="filtroEstado" class="form-select" onchange="aplicarFiltros()">
                            <option value="todos">📋 Todos los estados</option>
                            <option value="activos">✅ Solo activos</option>
                            <option value="inactivos">❌ Solo inactivos</option>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="col-md-2">
                    <select id="porPagina" class="form-select" onchange="cambiarPorPagina()">
                        <option value="5">5 por página</option>
                        <option value="10" selected>10 por página</option>
                        <option value="25">25 por página</option>
                        <option value="50">50 por página</option>
                        <option value="9999">Todos</option>
                    </select>
                </div>
                <div class="col-md-<?php echo isAdmin() ? '2' : '4'; ?> text-md-end">
                    <span id="contadorResultados" class="text-muted small">
                        Mostrando <?php echo count($usuarios); ?> usuario(s)
                    </span>
                </div>
            </div>
        </div>
    </div>

    <table class="table table-bordered table-striped" id="tablaUsuarios">
        <thead class="table-dark">
            <tr>
                <th class="ordenable" onclick="ordenarPor('id')">
                    ID <span class="orden-icono" data-col="id">↕</span>
                </th>
                <th class="ordenable" onclick="ordenarPor('nombre')">
                    Nombre <span class="orden-icono" data-col="nombre">↕</span>
                </th>
                <th class="ordenable" onclick="ordenarPor('email')">
                    Email <span class="orden-icono" data-col="email">↕</span>
                </th>
                <th class="ordenable" onclick="ordenarPor('ubi')">
                    Ubicación <span class="orden-icono" data-col="ubi">↕</span>
                </th>
                <th class="ordenable" onclick="ordenarPor('rol')">
                    Rol <span class="orden-icono" data-col="rol">↕</span>
                </th>
                <?php if (isAdmin()): ?>
                    <th class="ordenable" onclick="ordenarPor('activo')">
                        Estado <span class="orden-icono" data-col="activo">↕</span>
                    </th>
                <?php endif; ?>
                <?php if (isAdmin()): ?>
                    <th>Acciones</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody id="cuerpoTabla">
            <?php foreach($usuarios as $fila): ?>
            <tr 
                data-id="<?php echo e($fila['id']); ?>"
                data-nombre="<?php echo e(strtolower($fila['nombre'])); ?>"
                data-email="<?php echo e(strtolower($fila['email'])); ?>"
                data-ubi="<?php echo e(strtolower($fila['ubi'])); ?>"
                data-rol="<?php echo e($fila['rol']); ?>"
                data-activo="<?php echo e($fila['activo']); ?>"
            >
                <td><?php echo e($fila['id']); ?></td>
                <td class="celda-nombre"><?php echo e($fila['nombre']); ?></td>
                <td class="celda-email"><?php echo e($fila['email']); ?></td>
                <td class="celda-ubi"><?php echo e($fila['ubi']); ?></td>
                <td>
                    <?php
                        $badge = 'bg-secondary';
                        if ($fila['rol'] === 'admin') $badge = 'bg-danger';
                        elseif ($fila['rol'] === 'espectador') $badge = 'bg-info text-dark';
                    ?>
                    <span class="badge <?php echo $badge; ?>"><?php echo e($fila['rol']); ?></span>
                </td>
                <?php if (isAdmin()): ?>
                    <td>
                        <?php if($fila['activo']): ?>
                            <span class="badge bg-success">Activo</span>
                        <?php else: ?>
                            <span class="badge bg-danger">Inactivo</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <button type="button" class="btn btn-warning btn-sm mb-1"
                                data-bs-toggle="modal" data-bs-target="#modalUsuario"
                                onclick='cargarUsuario(<?php echo json_encode($fila); ?>)'>
                            Editar
                        </button>

                        <?php if($fila['id'] != $_SESSION['user_id']): ?>
                            <a href="usuarios.php?toggle=<?php echo $fila['activo'] ? '0' : '1'; ?>&id=<?php echo e($fila['id']); ?>" 
                               class="btn btn-sm <?php echo $fila['activo'] ? 'btn-outline-warning' : 'btn-outline-success'; ?> mb-1"
                               onclick="return confirm('¿Cambiar estado de este usuario?')">
                                <?php echo $fila['activo'] ? 'Desactivar' : 'Activar'; ?>
                            </a>
                            <a href="usuarios.php?eliminar=<?php echo e($fila['id']); ?>" 
                               class="btn btn-danger btn-sm mb-1"
                               onclick="return confirm('¿Eliminar este usuario?')">Eliminar</a>
                        <?php else: ?>
                            <span class="badge bg-secondary ms-1">Eres tú</span>
                        <?php endif; ?>
                    </td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <!-- MENSAJE SIN RESULTADOS -->
    <div id="sinResultados" class="alert alert-info text-center" style="display:none;">
        🔍 No se encontraron usuarios que coincidan con los filtros.
    </div>

    <!-- 📄 PAGINACIÓN -->
    <nav aria-label="Paginación de usuarios">
        <ul class="pagination justify-content-center paginacion" id="paginacion"></ul>
    </nav>
</main>
</div>

<!-- MODAL USUARIO (solo se renderiza si es admin) -->
<?php if (isAdmin()): ?>
<div class="modal fade" id="modalUsuario" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                <input type="hidden" name="accion" id="accion_usuario" value="crear">
                <input type="hidden" name="id_usuario" id="id_usuario" value="">

                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="modalUsuarioTitulo">Nuevo Usuario</h5>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label>Nombre</label>
                        <input type="text" name="nombre" id="u_nombre" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label>Email</label>
                        <input type="email" name="email" id="u_email" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label>Ubicación</label>
                        <?php echo renderSelectorLocalidades('ubi', '', 'u_ubi'); ?>
                    </div>
                    <div class="mb-3">
                        <label>Rol</label>
                        <select name="rol" id="u_rol" class="form-select" required>
                            <option value="usuario">Usuario (puede editar)</option>
                            <option value="espectador">Espectador (solo lectura)</option>
                            <option value="admin">Administrador (todo)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label>Contraseña <small class="text-muted" id="passHint">(mínimo 6 caracteres)</small></label>
                        <input type="password" name="password" id="u_password" class="form-control" minlength="6">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script>
// ============================================================
// ESTADO GLOBAL
// ============================================================
let ordenActual = { columna: 'id', direccion: 'asc' };
let paginaActual = 1;
let registrosPorPagina = 10;
let filasFiltradas = [];

// ============================================================
// Tom Select para el selector de localidades del modal
// ============================================================
document.querySelectorAll('select.localidades-select').forEach(sel => {
    new TomSelect(sel, {
        create: false,
        sortField: { field: 'text', direction: 'asc' },
        placeholder: sel.querySelector('option[value=""]')?.textContent || 'Seleccioná una localidad',
        maxOptions: 100,
        render: {
            no_results: function(data, escape) {
                return '<div class="no-results p-2 text-muted">No se encontró "' + escape(data.input) + '"</div>';
            }
        }
    });
});

// ============================================================
// MODAL (solo admin)
// ============================================================
function limpiarFormularioUsuario() {
    const el = document.getElementById('modalUsuarioTitulo');
    if (!el) return;
    el.textContent = 'Nuevo Usuario';
    document.getElementById('accion_usuario').value = 'crear';
    document.getElementById('id_usuario').value = '';
    document.getElementById('u_nombre').value = '';
    document.getElementById('u_email').value = '';
    const ubiSel = document.getElementById('u_ubi');
    if (ubiSel && ubiSel.tomselect) {
        ubiSel.tomselect.clear(true);
    } else if (ubiSel) {
        ubiSel.value = '';
    }
    document.getElementById('u_rol').value = 'usuario';
    document.getElementById('u_password').value = '';
    document.getElementById('u_password').required = true;
    document.getElementById('passHint').textContent = '(mínimo 6 caracteres)';
}

function cargarUsuario(u) {
    const el = document.getElementById('modalUsuarioTitulo');
    if (!el) return;
    el.textContent = 'Editar Usuario';
    document.getElementById('accion_usuario').value = 'editar';
    document.getElementById('id_usuario').value = u.id;
    document.getElementById('u_nombre').value = u.nombre;
    document.getElementById('u_email').value = u.email;
    const ubiSel = document.getElementById('u_ubi');
    if (ubiSel && ubiSel.tomselect) {
        ubiSel.tomselect.setValue(u.ubi || '', true);
    } else if (ubiSel) {
        ubiSel.value = u.ubi || '';
    }
    document.getElementById('u_rol').value = u.rol || 'usuario';
    document.getElementById('u_password').value = '';
    document.getElementById('u_password').required = false;
    document.getElementById('passHint').textContent = '(dejar en blanco para no cambiar)';
}

// ============================================================
// FILTRADO + PAGINACIÓN
// ============================================================
function aplicarFiltros(resetPagina = true) {
    if (resetPagina) paginaActual = 1;
    
    const busqueda = document.getElementById('buscador').value.toLowerCase().trim();
    const filtroRolEl = document.getElementById('filtroRol');
    const filtroEstadoEl = document.getElementById('filtroEstado');
    const filtroRol = filtroRolEl ? filtroRolEl.value : 'todos';
    const filtroEstado = filtroEstadoEl ? filtroEstadoEl.value : 'todos';
    
    const todasLasFilas = Array.from(document.querySelectorAll('#cuerpoTabla tr'));
    
    filasFiltradas = todasLasFilas.filter(fila => {
        const nombre = fila.dataset.nombre;
        const email = fila.dataset.email;
        const rol = fila.dataset.rol;
        const activo = parseInt(fila.dataset.activo);
        
        const coincideBusqueda = busqueda === '' || 
                                 nombre.includes(busqueda) || 
                                 email.includes(busqueda);
        
        const coincideRol = filtroRol === 'todos' || rol === filtroRol;
        
        let coincideEstado = true;
        if (filtroEstado === 'activos') coincideEstado = activo === 1;
        else if (filtroEstado === 'inactivos') coincideEstado = activo === 0;
        
        return coincideBusqueda && coincideRol && coincideEstado;
    });
    
    todasLasFilas.forEach(f => f.style.display = 'none');
    
    const totalPaginas = Math.ceil(filasFiltradas.length / registrosPorPagina) || 1;
    if (paginaActual > totalPaginas) paginaActual = totalPaginas;
    
    const inicio = (paginaActual - 1) * registrosPorPagina;
    const fin = inicio + registrosPorPagina;
    
    filasFiltradas.slice(inicio, fin).forEach(f => f.style.display = '');
    
    document.getElementById('contadorResultados').textContent = 
        `Mostrando ${filasFiltradas.length} de ${todasLasFilas.length} usuario(s) — Página ${paginaActual}/${totalPaginas}`;
    
    document.getElementById('sinResultados').style.display = 
        filasFiltradas.length === 0 ? 'block' : 'none';
    
    generarPaginacion(totalPaginas);
}

function generarPaginacion(totalPaginas) {
    const ul = document.getElementById('paginacion');
    ul.innerHTML = '';
    
    if (totalPaginas <= 1) return;
    
    ul.innerHTML += `
        <li class="page-item ${paginaActual === 1 ? 'disabled' : ''}">
            <a class="page-link" onclick="irAPagina(1)">«</a>
        </li>`;
    
    ul.innerHTML += `
        <li class="page-item ${paginaActual === 1 ? 'disabled' : ''}">
            <a class="page-link" onclick="irAPagina(${paginaActual - 1})">‹</a>
        </li>`;
    
    let inicio = Math.max(1, paginaActual - 2);
    let fin = Math.min(totalPaginas, paginaActual + 2);
    
    if (inicio > 1) ul.innerHTML += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
    
    for (let i = inicio; i <= fin; i++) {
        ul.innerHTML += `
            <li class="page-item ${i === paginaActual ? 'active' : ''}">
                <a class="page-link" onclick="irAPagina(${i})">${i}</a>
            </li>`;
    }
    
    if (fin < totalPaginas) ul.innerHTML += `<li class="page-item disabled"><span class="page-link">...</span></li>`;
    
    ul.innerHTML += `
        <li class="page-item ${paginaActual === totalPaginas ? 'disabled' : ''}">
            <a class="page-link" onclick="irAPagina(${paginaActual + 1})">›</a>
        </li>`;
    
    ul.innerHTML += `
        <li class="page-item ${paginaActual === totalPaginas ? 'disabled' : ''}">
            <a class="page-link" onclick="irAPagina(${totalPaginas})">»</a>
        </li>`;
}

function irAPagina(n) {
    const totalPaginas = Math.ceil(filasFiltradas.length / registrosPorPagina) || 1;
    if (n < 1 || n > totalPaginas) return;
    paginaActual = n;
    aplicarFiltros(false);
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function cambiarPorPagina() {
    registrosPorPagina = parseInt(document.getElementById('porPagina').value);
    paginaActual = 1;
    aplicarFiltros();
}

function limpiarBuscador() {
    document.getElementById('buscador').value = '';
    const fRol = document.getElementById('filtroRol');
    const fEst = document.getElementById('filtroEstado');
    if (fRol) fRol.value = 'todos';
    if (fEst) fEst.value = 'todos';
    paginaActual = 1;
    aplicarFiltros();
}

// ============================================================
// ORDENAMIENTO
// ============================================================
function ordenarPor(columna) {
    const tbody = document.getElementById('cuerpoTabla');
    const filas = Array.from(tbody.querySelectorAll('tr'));
    
    if (ordenActual.columna === columna) {
        ordenActual.direccion = ordenActual.direccion === 'asc' ? 'desc' : 'asc';
    } else {
        ordenActual.columna = columna;
        ordenActual.direccion = 'asc';
    }
    
    filas.sort((a, b) => {
        let valA, valB;
        
        if (columna === 'id') {
            valA = parseInt(a.dataset.id) || 0;
            valB = parseInt(b.dataset.id) || 0;
            return ordenActual.direccion === 'asc' ? valA - valB : valB - valA;
        } else if (columna === 'activo') {
            valA = parseInt(a.dataset.activo) || 0;
            valB = parseInt(b.dataset.activo) || 0;
            return ordenActual.direccion === 'asc' ? valA - valB : valB - valA;
        }
        
        valA = a.dataset[columna] || '';
        valB = b.dataset[columna] || '';
        
        if (valA < valB) return ordenActual.direccion === 'asc' ? -1 : 1;
        if (valA > valB) return ordenActual.direccion === 'asc' ? 1 : -1;
        return 0;
    });
    
    filas.forEach(fila => tbody.appendChild(fila));
    
    document.querySelectorAll('.orden-icono').forEach(i => i.textContent = '↕');
    const iconoActual = document.querySelector(`.orden-icono[data-col="${columna}"]`);
    if (iconoActual) iconoActual.textContent = ordenActual.direccion === 'asc' ? '↑' : '↓';
    
    aplicarFiltros();
}

// ============================================================
// 📥 EXPORTAR A CSV
// ============================================================
function exportarCSV() {
    const filasExportar = filasFiltradas.length > 0 ? filasFiltradas : 
                          Array.from(document.querySelectorAll('#cuerpoTabla tr'));
    
    if (filasExportar.length === 0) {
        alert('No hay usuarios para exportar.');
        return;
    }
    
    const encabezados = ['ID', 'Nombre', 'Email', 'Ubicación', 'Rol'];
    const filasCSV = [encabezados.join(',')];
    
    filasExportar.forEach(fila => {
        const id = fila.dataset.id;
        const nombre = fila.querySelector('.celda-nombre').textContent.trim();
        const email = fila.querySelector('.celda-email').textContent.trim();
        const ubi = fila.querySelector('.celda-ubi').textContent.trim();
        const rol = fila.dataset.rol;
        
        const filaCSV = [id, nombre, email, ubi, rol]
            .map(v => `"${String(v).replace(/"/g, '""')}"`)
            .join(',');
        filasCSV.push(filaCSV);
    });
    
    const contenido = '\uFEFF' + filasCSV.join('\r\n');
    const blob = new Blob([contenido], { type: 'text/csv;charset=utf-8;' });
    
    const fecha = new Date().toISOString().slice(0, 10);
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `usuarios_${fecha}.csv`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(link.href);
}

// ============================================================
// INICIALIZACIÓN
// ============================================================
document.getElementById('buscador').addEventListener('input', () => aplicarFiltros());
const fRolEl = document.getElementById('filtroRol');
const fEstEl = document.getElementById('filtroEstado');
if (fRolEl) fRolEl.addEventListener('change', () => aplicarFiltros());
if (fEstEl) fEstEl.addEventListener('change', () => aplicarFiltros());

window.addEventListener('DOMContentLoaded', () => {
    aplicarFiltros();
});
</script>

</body>
</html>