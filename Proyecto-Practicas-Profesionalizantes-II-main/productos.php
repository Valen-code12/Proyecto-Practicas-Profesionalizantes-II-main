<?php
require_once 'includes/config.php';
requireLogin();

$pdo = getDB();
$error = "";
$exito = "";

// --- ELIMINAR producto (solo admin) ---
if (isset($_GET['eliminar'])) {
    if (!isAdmin()) {
        header("Location: productos.php?error=sin_permiso");
        exit();
    }
    $id = (int)$_GET['eliminar'];
    $stmt = $pdo->prepare("DELETE FROM productos WHERE id_producto = :id");
    $stmt->execute([':id' => $id]);
    header("Location: productos.php?msg=eliminado");
    exit();
}

// --- CREAR o EDITAR producto (POST desde el modal) ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = "Token de seguridad inválido.";
    } elseif (!canEdit()) {
        $error = "No tienes permisos para realizar esta acción.";
    } else {
        $accion = $_POST['accion'] ?? 'crear';
        $codigo = trim($_POST['codigo'] ?? '');
        $nombre = trim($_POST['nombre'] ?? '');
        $precio = (float)($_POST['precio'] ?? 0);
        $stock  = (int)($_POST['stock'] ?? 0);
        $id_producto = (int)($_POST['id_producto'] ?? 0);
        
        if (empty($codigo)) {
            $error = "El código es obligatorio.";
        } elseif (strlen($nombre) < 2) {
            $error = "El nombre debe tener al menos 2 caracteres.";
        } elseif ($precio < 0) {
            $error = "El precio no puede ser negativo.";
        } elseif ($stock < 0) {
            $error = "El stock no puede ser negativo.";
        }
        elseif (codigoProductoExiste($pdo, $codigo, $id_producto)) {
            $error = "⚠️ Producto ya registrado: el código <strong>" . e($codigo) . "</strong> ya existe.";
        } else {
            try {
                if ($accion === 'editar' && $id_producto > 0) {
                    $stmt = $pdo->prepare("UPDATE productos SET 
                                           codigo_producto = :codigo,
                                           nombre_producto = :nombre,
                                           precio_producto = :precio,
                                           stock_producto = :stock
                                           WHERE id_producto = :id");
                    $stmt->execute([
                        ':codigo' => $codigo,
                        ':nombre' => $nombre,
                        ':precio' => $precio,
                        ':stock'  => $stock,
                        ':id'     => $id_producto
                    ]);
                    header("Location: productos.php?msg=actualizado");
                    exit();
                } else {
                    $stmt = $pdo->prepare("INSERT INTO productos 
                                           (codigo_producto, nombre_producto, precio_producto, stock_producto) 
                                           VALUES (:codigo, :nombre, :precio, :stock)");
                    $stmt->execute([
                        ':codigo' => $codigo,
                        ':nombre' => $nombre,
                        ':precio' => $precio,
                        ':stock'  => $stock
                    ]);
                    header("Location: productos.php?msg=creado");
                    exit();
                }
            } catch (PDOException $e) {
                $error = "Error al guardar el producto.";
            }
        }
    }
}

// --- Mensajes ---
$msg = $_GET['msg'] ?? '';
if ($msg === 'creado') $exito = "Producto creado correctamente.";
if ($msg === 'actualizado') $exito = "Producto actualizado correctamente.";
if ($msg === 'eliminado') $exito = "Producto eliminado correctamente.";
if (($_GET['error'] ?? '') === 'sin_permiso') $error = "No tienes permisos para eliminar productos.";

// --- Obtener todos los productos ---
$stmt = $pdo->query("SELECT * FROM productos ORDER BY id_producto ASC");
$productos = $stmt->fetchAll();

// --- Productos con stock bajo ---
$productosStockBajo = obtenerProductosStockBajo($pdo, 20);
$stockBajo = count($productosStockBajo);

$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Productos</title>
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
$pagina_actual = 'productos';
include 'includes/menu.php';
?>

<main class="contenido">
    <div class="d-flex justify-content-between mb-3">
        <h2>Productos</h2>
        <div>
            <button type="button" class="btn btn-outline-primary" onclick="exportarCSV()">
                📥 Exportar CSV
            </button>
            <?php if (canEdit()): ?>
                <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalProducto"
                        onclick="limpiarFormulario()">
                    + Nuevo Producto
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

    <!-- ⚠️ ALERTA DETALLADA DE STOCK BAJO -->
    <?php if ($stockBajo > 0): ?>
        <div class="alert alert-warning" role="alert">
            <h5 class="alert-heading">⚠️ Productos con Stock Bajo</h5>
            <p class="mb-2">
                Los siguientes <strong><?php echo $stockBajo; ?></strong> producto(s) tienen 
                <strong>20 unidades o menos</strong>. Considerá reponer el stock:
            </p>
            <ul class="mb-0">
                <?php foreach ($productosStockBajo as $prod): ?>
                    <li>
                        <strong><?php echo e($prod['nombre_producto']); ?></strong>
                        <span class="badge bg-secondary ms-1">Código: <?php echo e($prod['codigo_producto']); ?></span>
                        <span class="badge bg-danger ms-1">Stock: <?php echo e($prod['stock_producto']); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <hr>
            <small class="text-muted">
                💡 Tip: usá el botón <strong>Editar</strong> en cada fila para actualizar el stock.
            </small>
        </div>
    <?php endif; ?>

    <!-- 🔍 BARRA DE BÚSQUEDA + FILTROS -->
    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-2 align-items-center">
                <div class="col-md-4">
                    <div class="input-group">
                        <span class="input-group-text">🔍</span>
                        <input type="text" id="buscador" class="form-control" 
                               placeholder="Buscar por código o nombre...">
                        <button class="btn btn-outline-secondary" type="button" onclick="limpiarBuscador()">✕</button>
                    </div>
                </div>
                <div class="col-md-3">
                    <select id="filtroStock" class="form-select" onchange="aplicarFiltros()">
                        <option value="todos">📋 Todos los productos</option>
                        <option value="bajo">⚠️ Solo stock bajo (≤ 20)</option>
                        <option value="sin">❌ Sin stock (= 0)</option>
                        <option value="ok">✅ Stock normal (&gt; 20)</option>
                    </select>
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
                <div class="col-md-3 text-md-end">
                    <span id="contadorResultados" class="text-muted small">
                        Mostrando <?php echo count($productos); ?> producto(s)
                    </span>
                </div>
            </div>
        </div>
    </div>

    <table class="table table-bordered table-striped" id="tablaProductos">
        <thead class="table-dark">
            <tr>
                <th class="ordenable" onclick="ordenarPor('id_producto')">
                    ID <span class="orden-icono" data-col="id_producto">↕</span>
                </th>
                <th class="ordenable" onclick="ordenarPor('codigo_producto')">
                    Código <span class="orden-icono" data-col="codigo_producto">↕</span>
                </th>
                <th class="ordenable" onclick="ordenarPor('nombre_producto')">
                    Nombre <span class="orden-icono" data-col="nombre_producto">↕</span>
                </th>
                <th class="ordenable" onclick="ordenarPor('precio_producto')">
                    Precio <span class="orden-icono" data-col="precio_producto">↕</span>
                </th>
                <th class="ordenable" onclick="ordenarPor('stock_producto')">
                    Stock <span class="orden-icono" data-col="stock_producto">↕</span>
                </th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody id="cuerpoTabla">
            <?php foreach ($productos as $fila): ?>
            <tr 
                data-id="<?php echo e($fila['id_producto']); ?>"
                data-codigo="<?php echo e(strtolower($fila['codigo_producto'])); ?>"
                data-nombre="<?php echo e(strtolower($fila['nombre_producto'])); ?>"
                data-precio="<?php echo e($fila['precio_producto']); ?>"
                data-stock="<?php echo e($fila['stock_producto']); ?>"
            >
                <td><?php echo e($fila['id_producto']); ?></td>
                <td class="celda-codigo"><?php echo e($fila['codigo_producto']); ?></td>
                <td class="celda-nombre"><?php echo e($fila['nombre_producto']); ?></td>
                <td class="celda-precio">$<?php echo number_format($fila['precio_producto'], 2); ?></td>
                <td>
                    <?php echo e($fila['stock_producto']); ?>
                    <?php if ($fila['stock_producto'] <= 20): ?>
                        <span class="badge bg-warning text-dark ms-1">⚠️ Stock bajo</span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if (canEdit()): ?>
                        <button type="button" class="btn btn-warning btn-sm" 
                                data-bs-toggle="modal" data-bs-target="#modalProducto"
                                onclick='cargarProducto(<?php echo json_encode($fila); ?>)'>
                            Editar
                        </button>
                    <?php endif; ?>
                    <?php if (isAdmin()): ?>
                        <a href="productos.php?eliminar=<?php echo e($fila['id_producto']); ?>" 
                           class="btn btn-danger btn-sm"
                           onclick="return confirm('¿Eliminar este producto?')">Eliminar</a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <!-- MENSAJE SIN RESULTADOS -->
    <div id="sinResultados" class="alert alert-info text-center" style="display:none;">
        🔍 No se encontraron productos que coincidan con la búsqueda.
    </div>

    <!-- 📄 PAGINACIÓN -->
    <nav aria-label="Paginación de productos">
        <ul class="pagination justify-content-center paginacion" id="paginacion"></ul>
    </nav>
</main>
</div>

<!-- MODAL PRODUCTO -->
<div class="modal fade" id="modalProducto" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="formProducto">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                <input type="hidden" name="accion" id="accion" value="crear">
                <input type="hidden" name="id_producto" id="id_producto" value="">

                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="modalTitulo">Nuevo Producto</h5>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label>Código</label>
                        <input type="text" name="codigo" id="codigo" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label>Nombre</label>
                        <input type="text" name="nombre" id="nombre" class="form-control" required minlength="2">
                    </div>
                    <div class="mb-3">
                        <label>Precio</label>
                        <input type="number" step="0.01" min="0" name="precio" id="precio" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label>Stock</label>
                        <input type="number" min="0" name="stock" id="stock" class="form-control" required>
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
let ordenActual = { columna: 'id_producto', direccion: 'asc' };
let paginaActual = 1;
let registrosPorPagina = 10;
let filasFiltradas = [];

// ============================================================
// MODAL
// ============================================================
function limpiarFormulario() {
    document.getElementById('modalTitulo').textContent = 'Nuevo Producto';
    document.getElementById('accion').value = 'crear';
    document.getElementById('id_producto').value = '';
    document.getElementById('codigo').value = '';
    document.getElementById('nombre').value = '';
    document.getElementById('precio').value = '';
    document.getElementById('stock').value = '';
}

function cargarProducto(p) {
    document.getElementById('modalTitulo').textContent = 'Editar Producto';
    document.getElementById('accion').value = 'editar';
    document.getElementById('id_producto').value = p.id_producto;
    document.getElementById('codigo').value = p.codigo_producto;
    document.getElementById('nombre').value = p.nombre_producto;
    document.getElementById('precio').value = p.precio_producto;
    document.getElementById('stock').value  = p.stock_producto;
}

// ============================================================
// FILTRADO + PAGINACIÓN
// ============================================================
function aplicarFiltros(resetPagina = true) {
    if (resetPagina) paginaActual = 1;
    
    const busqueda = document.getElementById('buscador').value.toLowerCase().trim();
    const filtroStock = document.getElementById('filtroStock').value;
    const todasLasFilas = Array.from(document.querySelectorAll('#cuerpoTabla tr'));
    
    filasFiltradas = todasLasFilas.filter(fila => {
        const codigo = fila.dataset.codigo;
        const nombre = fila.dataset.nombre;
        const stock = parseInt(fila.dataset.stock);
        
        const coincideBusqueda = busqueda === '' || codigo.includes(busqueda) || nombre.includes(busqueda);
        
        let coincideStock = true;
        if (filtroStock === 'bajo') coincideStock = stock <= 20;
        else if (filtroStock === 'sin') coincideStock = stock === 0;
        else if (filtroStock === 'ok') coincideStock = stock > 20;
        
        return coincideBusqueda && coincideStock;
    });
    
    todasLasFilas.forEach(f => f.style.display = 'none');
    
    const totalPaginas = Math.ceil(filasFiltradas.length / registrosPorPagina) || 1;
    if (paginaActual > totalPaginas) paginaActual = totalPaginas;
    
    const inicio = (paginaActual - 1) * registrosPorPagina;
    const fin = inicio + registrosPorPagina;
    
    filasFiltradas.slice(inicio, fin).forEach(f => f.style.display = '');
    
    document.getElementById('contadorResultados').textContent = 
        `Mostrando ${filasFiltradas.length} de ${todasLasFilas.length} producto(s) — Página ${paginaActual}/${totalPaginas}`;
    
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
    document.getElementById('filtroStock').value = 'todos';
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
        
        if (columna === 'id_producto') {
            valA = parseInt(a.dataset.id) || 0;
            valB = parseInt(b.dataset.id) || 0;
            return ordenActual.direccion === 'asc' ? valA - valB : valB - valA;
        } else if (columna === 'precio_producto') {
            valA = parseFloat(a.dataset.precio) || 0;
            valB = parseFloat(b.dataset.precio) || 0;
            return ordenActual.direccion === 'asc' ? valA - valB : valB - valA;
        } else if (columna === 'stock_producto') {
            valA = parseInt(a.dataset.stock) || 0;
            valB = parseInt(b.dataset.stock) || 0;
            return ordenActual.direccion === 'asc' ? valA - valB : valB - valA;
        } else if (columna === 'codigo_producto') {
            valA = a.dataset.codigo;
            valB = b.dataset.codigo;
        } else if (columna === 'nombre_producto') {
            valA = a.dataset.nombre;
            valB = b.dataset.nombre;
        }
        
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
        alert('No hay productos para exportar.');
        return;
    }
    
    const encabezados = ['ID', 'Código', 'Nombre', 'Precio', 'Stock'];
    const filasCSV = [encabezados.join(',')];
    
    filasExportar.forEach(fila => {
        const id = fila.dataset.id;
        const codigo = fila.querySelector('.celda-codigo').textContent.trim();
        const nombre = fila.querySelector('.celda-nombre').textContent.trim();
        const precio = fila.querySelector('.celda-precio').textContent.replace('$', '').trim();
        const stock = fila.dataset.stock;
        
        const filaCSV = [id, codigo, nombre, precio, stock]
            .map(v => `"${String(v).replace(/"/g, '""')}"`)
            .join(',');
        filasCSV.push(filaCSV);
    });
    
    const contenido = '\uFEFF' + filasCSV.join('\r\n');
    const blob = new Blob([contenido], { type: 'text/csv;charset=utf-8;' });
    
    const fecha = new Date().toISOString().slice(0, 10);
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `productos_${fecha}.csv`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(link.href);
}

// ============================================================
// INICIALIZACIÓN
// ============================================================
document.getElementById('buscador').addEventListener('input', () => aplicarFiltros());
document.getElementById('filtroStock').addEventListener('change', () => aplicarFiltros());

window.addEventListener('DOMContentLoaded', () => {
    aplicarFiltros();
});
</script>
</body>
</html>