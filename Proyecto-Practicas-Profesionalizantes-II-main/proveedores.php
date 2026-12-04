<?php
require_once 'includes/config.php';
requireLogin();

$pdo = getDB();
$error = "";
$exito = "";

// --- ELIMINAR proveedor (solo admin) ---
if (isset($_GET['eliminar'])) {
    if (!isAdmin()) {
        header("Location: proveedores.php?error=sin_permiso");
        exit();
    }
    $id = (int)$_GET['eliminar'];
    $stmt = $pdo->prepare("DELETE FROM proveedores WHERE id_pro = :id");
    $stmt->execute([':id' => $id]);
    header("Location: proveedores.php?msg=eliminado");
    exit();
}

// --- CREAR o EDITAR proveedor ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = "Token de seguridad inválido.";
    } elseif (!canEdit()) {
        $error = "No tienes permisos para realizar esta acción.";
    } else {
        $accion = $_POST['accion'] ?? 'crear';
        $nombre = trim($_POST['nombre'] ?? '');
        $email  = trim($_POST['email'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');
        $direccion = trim($_POST['direccion'] ?? '');
        $id_pro = (int)($_POST['id_pro'] ?? 0);
        
        if (empty($nombre) || empty($email)) {
            $error = "Nombre y email son obligatorios.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "El email no tiene un formato válido.";
        }
        elseif (emailExiste($pdo, $email, 'proveedores', $id_pro)) {
            $error = "⚠️ Proveedor ya registrado: el email <strong>" . e($email) . "</strong> ya existe.";
        } else {
            if ($accion === 'editar' && $id_pro > 0) {
                $stmt = $pdo->prepare("UPDATE proveedores SET 
                                       nombre_pro=:n, email_pro=:e, telefono_pro=:t, direccion_pro=:d
                                       WHERE id_pro=:id");
                $stmt->execute([':n'=>$nombre, ':e'=>$email, ':t'=>$telefono, ':d'=>$direccion, ':id'=>$id_pro]);
                header("Location: proveedores.php?msg=actualizado");
                exit();
            } else {
                $stmt = $pdo->prepare("INSERT INTO proveedores (nombre_pro, email_pro, telefono_pro, direccion_pro) 
                                       VALUES (:n, :e, :t, :d)");
                $stmt->execute([':n'=>$nombre, ':e'=>$email, ':t'=>$telefono, ':d'=>$direccion]);
                header("Location: proveedores.php?msg=creado");
                exit();
            }
        }
    }
}

$msg = $_GET['msg'] ?? '';
if ($msg === 'creado') $exito = "Proveedor creado correctamente.";
if ($msg === 'actualizado') $exito = "Proveedor actualizado correctamente.";
if ($msg === 'eliminado') $exito = "Proveedor eliminado correctamente.";
if (($_GET['error'] ?? '') === 'sin_permiso') $error = "No tienes permisos.";

$stmt = $pdo->query("SELECT * FROM proveedores ORDER BY id_pro ASC");
$proveedores = $stmt->fetchAll();

$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Proveedores</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        th.ordenable { cursor: pointer; user-select: none; white-space: nowrap; }
        th.ordenable:hover { background-color: #343a40; }
        .paginacion .page-link { cursor: pointer; }
    </style>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
    <link href="css/estilos.css" rel="stylesheet">
</head>
<body>
<div class="app">

<?php
$pagina_actual = 'proveedores';
include 'includes/menu.php';
?>

<main class="contenido">
    <div class="d-flex justify-content-between mb-3">
        <h2>Proveedores</h2>
        <div>
            <button type="button" class="btn btn-outline-primary" onclick="exportarCSV()">
                📥 Exportar CSV
            </button>
            <?php if (canEdit()): ?>
                <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalProveedor"
                        onclick="limpiarFormularioProveedor()">
                    + Nuevo Proveedor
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
                <div class="col-md-5">
                    <div class="input-group">
                        <span class="input-group-text">🔍</span>
                        <input type="text" id="buscador" class="form-control" 
                               placeholder="Buscar por nombre, email o teléfono...">
                        <button class="btn btn-outline-secondary" type="button" onclick="limpiarBuscador()">✕</button>
                    </div>
                </div>
                <div class="col-md-2">
                    <select id="porPagina" class="form-select" onchange="cambiarPorPagina()">
                        <option value="5">5 por página</option>
                        <option value="10" selected>10 por página</option>
                        <option value="25">25 por página</option>
                        <option value="50">50 por página</option>
                        <option value="9999">Todos</option>
                    </select>
                </div>
                <div class="col-md-5 text-md-end">
                    <span id="contadorResultados" class="text-muted small">
                        Mostrando <?php echo count($proveedores); ?> proveedor(es)
                    </span>
                </div>
            </div>
        </div>
    </div>

    <table class="table table-bordered table-striped" id="tablaProveedores">
        <thead class="table-dark">
            <tr>
                <th class="ordenable" onclick="ordenarPor('id_pro')">
                    ID <span class="orden-icono" data-col="id_pro">↕</span>
                </th>
                <th class="ordenable" onclick="ordenarPor('nombre_pro')">
                    Nombre <span class="orden-icono" data-col="nombre_pro">↕</span>
                </th>
                <th class="ordenable" onclick="ordenarPor('email_pro')">
                    Email <span class="orden-icono" data-col="email_pro">↕</span>
                </th>
                <th class="ordenable" onclick="ordenarPor('telefono_pro')">
                    Teléfono <span class="orden-icono" data-col="telefono_pro">↕</span>
                </th>
                <th class="ordenable" onclick="ordenarPor('direccion_pro')">
                    Dirección <span class="orden-icono" data-col="direccion_pro">↕</span>
                </th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody id="cuerpoTabla">
            <?php foreach($proveedores as $fila): ?>
            <tr 
                data-id_pro="<?php echo e($fila['id_pro']); ?>"
                data-nombre_pro="<?php echo e(strtolower($fila['nombre_pro'])); ?>"
                data-email_pro="<?php echo e(strtolower($fila['email_pro'])); ?>"
                data-telefono_pro="<?php echo e(strtolower($fila['telefono_pro'] ?? '')); ?>"
                data-direccion_pro="<?php echo e(strtolower($fila['direccion_pro'] ?? '')); ?>"
            >
                <td><?php echo e($fila['id_pro']); ?></td>
                <td class="celda-nombre"><?php echo e($fila['nombre_pro']); ?></td>
                <td class="celda-email"><?php echo e($fila['email_pro']); ?></td>
                <td class="celda-telefono"><?php echo e($fila['telefono_pro']); ?></td>
                <td class="celda-direccion"><?php echo e($fila['direccion_pro']); ?></td>
                <td>
                    <?php if (canEdit()): ?>
                        <button type="button" class="btn btn-warning btn-sm"
                                data-bs-toggle="modal" data-bs-target="#modalProveedor"
                                onclick='cargarProveedor(<?php echo json_encode($fila); ?>)'>Editar</button>
                    <?php endif; ?>
                    <?php if (isAdmin()): ?>
                        <a href="proveedores.php?eliminar=<?php echo e($fila['id_pro']); ?>" 
                           class="btn btn-danger btn-sm"
                           onclick="return confirm('¿Eliminar este proveedor?')">Eliminar</a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <!-- MENSAJE SIN RESULTADOS -->
    <div id="sinResultados" class="alert alert-info text-center" style="display:none;">
        🔍 No se encontraron proveedores que coincidan con la búsqueda.
    </div>

    <!-- 📄 PAGINACIÓN -->
    <nav aria-label="Paginación de proveedores">
        <ul class="pagination justify-content-center paginacion" id="paginacion"></ul>
    </nav>
</main>
</div>

<!-- MODAL PROVEEDOR -->
<div class="modal fade" id="modalProveedor" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                <input type="hidden" name="accion" id="accion_prov" value="crear">
                <input type="hidden" name="id_pro" id="id_pro" value="">

                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="modalProvTitulo">Nuevo Proveedor</h5>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label>Nombre</label>
                        <input type="text" name="nombre" id="p_nombre" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label>Email</label>
                        <input type="email" name="email" id="p_email" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label>Teléfono</label>
                        <input type="text" name="telefono" id="p_telefono" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label>Dirección</label>
                        <textarea name="direccion" id="p_direccion" class="form-control" rows="2"></textarea>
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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// ============================================================
// ESTADO GLOBAL
// ============================================================
let ordenActual = { columna: 'id_pro', direccion: 'asc' };
let paginaActual = 1;
let registrosPorPagina = 10;
let filasFiltradas = [];

// ============================================================
// MODAL
// ============================================================
function limpiarFormularioProveedor() {
    document.getElementById('modalProvTitulo').textContent = 'Nuevo Proveedor';
    document.getElementById('accion_prov').value = 'crear';
    document.getElementById('id_pro').value = '';
    document.getElementById('p_nombre').value = '';
    document.getElementById('p_email').value = '';
    document.getElementById('p_telefono').value = '';
    document.getElementById('p_direccion').value = '';
}

function cargarProveedor(p) {
    document.getElementById('modalProvTitulo').textContent = 'Editar Proveedor';
    document.getElementById('accion_prov').value = 'editar';
    document.getElementById('id_pro').value = p.id_pro;
    document.getElementById('p_nombre').value = p.nombre_pro;
    document.getElementById('p_email').value = p.email_pro;
    document.getElementById('p_telefono').value = p.telefono_pro;
    document.getElementById('p_direccion').value = p.direccion_pro;
}

// ============================================================
// FILTRADO + PAGINACIÓN
// ============================================================
function aplicarFiltros(resetPagina = true) {
    if (resetPagina) paginaActual = 1;
    
    const busqueda = document.getElementById('buscador').value.toLowerCase().trim();
    const todasLasFilas = Array.from(document.querySelectorAll('#cuerpoTabla tr'));
    
    filasFiltradas = todasLasFilas.filter(fila => {
        if (busqueda === '') return true;
        const nombre = fila.dataset.nombre_pro;
        const email = fila.dataset.email_pro;
        const telefono = fila.dataset.telefono_pro;
        return nombre.includes(busqueda) || email.includes(busqueda) || telefono.includes(busqueda);
    });
    
    todasLasFilas.forEach(f => f.style.display = 'none');
    
    const totalPaginas = Math.ceil(filasFiltradas.length / registrosPorPagina) || 1;
    if (paginaActual > totalPaginas) paginaActual = totalPaginas;
    
    const inicio = (paginaActual - 1) * registrosPorPagina;
    const fin = inicio + registrosPorPagina;
    
    filasFiltradas.slice(inicio, fin).forEach(f => f.style.display = '');
    
    document.getElementById('contadorResultados').textContent = 
        `Mostrando ${filasFiltradas.length} de ${todasLasFilas.length} proveedor(es) — Página ${paginaActual}/${totalPaginas}`;
    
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
        
        if (columna === 'id_pro') {
            valA = parseInt(a.dataset.id_pro) || 0;
            valB = parseInt(b.dataset.id_pro) || 0;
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
        alert('No hay proveedores para exportar.');
        return;
    }
    
    const encabezados = ['ID', 'Nombre', 'Email', 'Teléfono', 'Dirección'];
    const filasCSV = [encabezados.join(',')];
    
    filasExportar.forEach(fila => {
        const id = fila.dataset.id_pro;
        const nombre = fila.querySelector('.celda-nombre').textContent.trim();
        const email = fila.querySelector('.celda-email').textContent.trim();
        const telefono = fila.querySelector('.celda-telefono').textContent.trim();
        const direccion = fila.querySelector('.celda-direccion').textContent.trim();
        
        const filaCSV = [id, nombre, email, telefono, direccion]
            .map(v => `"${String(v).replace(/"/g, '""')}"`)
            .join(',');
        filasCSV.push(filaCSV);
    });
    
    const contenido = '\uFEFF' + filasCSV.join('\r\n');
    const blob = new Blob([contenido], { type: 'text/csv;charset=utf-8;' });
    
    const fecha = new Date().toISOString().slice(0, 10);
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `proveedores_${fecha}.csv`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(link.href);
}

// ============================================================
// INICIALIZACIÓN
// ============================================================
document.getElementById('buscador').addEventListener('input', () => aplicarFiltros());

window.addEventListener('DOMContentLoaded', () => {
    aplicarFiltros();
});
</script>

</body>
</html>