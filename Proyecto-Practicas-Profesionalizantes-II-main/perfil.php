<?php
require_once 'includes/config.php';
require_once 'includes/localidades.php';
requireLogin();

$error = "";
$exito = "";
$pdo = getDB();
$user_id = $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = :id");
$stmt->execute([':id' => $user_id]);
$usuario = $stmt->fetch();

if (!$usuario) {
    header("Location: logout.php");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = "Token de seguridad inválido.";
    } else {
        $nombre = trim($_POST['nombre'] ?? '');
        $email  = trim($_POST['email'] ?? '');
        $ubi    = trim($_POST['ubi'] ?? '');
        $password_actual  = $_POST['password_actual'] ?? '';
        $password_nueva   = $_POST['password_nueva'] ?? '';
        $password_confirm = $_POST['password_confirm'] ?? '';
        
        // --- Validaciones de datos básicos ---
        if (empty($nombre) || empty($email) || empty($ubi)) {
            $error = "Nombre, email y ubicación son obligatorios.";
        } elseif (!localidadValida($ubi)) {
            $error = "La localidad seleccionada no es válida.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "El email no tiene un formato válido.";
        } elseif (emailExiste($pdo, $email, 'usuarios', $user_id)) {
            $error = "⚠️ El email <strong>" . e($email) . "</strong> ya está registrado por otro usuario.";
        }
        
        // --- Actualizar datos si no hay error ---
        if (empty($error)) {
            $cambioDatos = ($nombre !== $usuario['nombre']) 
                        || ($email !== $usuario['email']) 
                        || ($ubi !== $usuario['ubi']);
            
            if ($cambioDatos) {
                $stmt = $pdo->prepare("UPDATE usuarios SET nombre = :nombre, email = :email, ubi = :ubi WHERE id = :id");
                $stmt->execute([
                    ':nombre' => $nombre,
                    ':email'  => $email,
                    ':ubi'    => $ubi,
                    ':id'     => $user_id
                ]);
                $usuario['nombre'] = $nombre;
                $usuario['email']  = $email;
                $usuario['ubi']    = $ubi;
                $_SESSION['user_nombre'] = $nombre;
                $_SESSION['user_email']  = $email;
                $_SESSION['user_ubi']    = $ubi;
                $exito = "Datos actualizados correctamente. ";
            }
        }
        
        // --- Verificación en dos pasos ---
        if (empty($error)) {
            $dosPasos = isset($_POST['dos_pasos']) ? 1 : 0;
            if ($dosPasos !== (int)$usuario['dos_pasos']) {
                $pdo->prepare("UPDATE usuarios SET dos_pasos = :d WHERE id = :id")
                    ->execute([':d' => $dosPasos, ':id' => $user_id]);
                $usuario['dos_pasos'] = $dosPasos;
                $exito .= $dosPasos ? "Verificación en dos pasos activada. " : "Verificación en dos pasos desactivada. ";
            }
        }

        // --- Cambio de contraseña ---
        $hayIntentoCambioPass = !empty($password_actual) || !empty($password_nueva) || !empty($password_confirm);
        
        if (empty($error) && $hayIntentoCambioPass) {
            if (empty($password_actual) || empty($password_nueva) || empty($password_confirm)) {
                $error = "Debes completar los tres campos para cambiar la contraseña.";
            } elseif (strlen($password_nueva) < 6) {
                $error = "La nueva contraseña debe tener al menos 6 caracteres.";
            } elseif ($password_nueva !== $password_confirm) {
                $error = "La nueva contraseña y su confirmación no coinciden.";
            } elseif (!password_verify($password_actual, $usuario['password'])) {
                $error = "La contraseña actual es incorrecta.";
            } else {
                $hash = password_hash($password_nueva, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE usuarios SET password = :password WHERE id = :id");
                $stmt->execute([':password' => $hash, ':id' => $user_id]);
                $exito .= "Contraseña actualizada correctamente.";
            }
        }
        
        if (empty($error) && !empty($exito)) {
            header("Refresh: 2; URL=dashboard.php");
        }
    }
}

$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Mi Perfil</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
    <!-- Tom Select CSS (tema Bootstrap 5) -->
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
    <link href="css/estilos.css" rel="stylesheet">
</head>
<body>
<div class="app">

<?php
$pagina_actual = 'perfil';
include 'includes/menu.php';
?>

<main class="contenido">
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0">Editar Perfil</h4>
                </div>
                <div class="card-body">
                    <?php if($error): ?>
                        <div class="alert alert-danger"><?php echo $error; ?></div>
                    <?php endif; ?>
                    <?php if($exito): ?>
                        <div class="alert alert-success">
                            <?php echo e($exito); ?>
                            <br><small>Redirigiendo...</small>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" <?php echo $exito ? 'style="display:none;"' : ''; ?>>
                        <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                        
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" 
                                   value="<?php echo e($usuario['email']); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Nombre</label>
                            <input type="text" name="nombre" class="form-control" 
                                   value="<?php echo e($usuario['nombre']); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Ubicación</label>
                            <?php echo renderSelectorLocalidades('ubi', $usuario['ubi']); ?>
                        </div>
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" name="dos_pasos" id="dos_pasos" value="1"
                                   <?php echo !empty($usuario['dos_pasos']) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="dos_pasos">
                                Verificación en dos pasos (código de 6 dígitos por email al iniciar sesión)
                            </label>
                        </div>
                        <hr>
                        <h5>Cambiar Contraseña</h5>

                        <!-- Contraseña actual -->
                        <div class="mb-3">
                            <label class="form-label">Contraseña Actual</label>
                            <div class="input-group">
                                <input type="password" name="password_actual" id="pass_actual"
                                       class="form-control" placeholder="Dejar en blanco para no cambiar">
                                <button type="button" class="btn btn-outline-secondary btn-toggle-pass"
                                        data-target="pass_actual" tabindex="-1" aria-label="Mostrar/ocultar contraseña">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Nueva contraseña -->
                        <div class="mb-3">
                            <label class="form-label">Nueva Contraseña</label>
                            <div class="input-group">
                                <input type="password" name="password_nueva" id="pass_nueva"
                                       class="form-control" placeholder="Mínimo 6 caracteres">
                                <button type="button" class="btn btn-outline-secondary btn-toggle-pass"
                                        data-target="pass_nueva" tabindex="-1" aria-label="Mostrar/ocultar contraseña">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Confirmar nueva contraseña -->
                        <div class="mb-3">
                            <label class="form-label">Confirmar Nueva Contraseña</label>
                            <div class="input-group">
                                <input type="password" name="password_confirm" id="pass_confirm"
                                       class="form-control" placeholder="Repetí la nueva contraseña">
                                <button type="button" class="btn btn-outline-secondary btn-toggle-pass"
                                        data-target="pass_confirm" tabindex="-1" aria-label="Mostrar/ocultar contraseña">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <small id="passMatchFeedback" class="form-text"></small>
                        </div>

                        <div class="d-flex justify-content-end">
                            <button type="submit" class="btn btn-primary">Guardar Cambios</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<!-- Tom Select JS -->
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script>
// ============================================================
// Tom Select para el selector de localidades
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
// Mostrar / ocultar contraseña (ojito)
// ============================================================
document.querySelectorAll('.btn-toggle-pass').forEach(btn => {
    btn.addEventListener('click', () => {
        const input = document.getElementById(btn.dataset.target);
        if (!input) return;
        const icon = btn.querySelector('i');
        if (input.type === 'password') {
            input.type = 'text';
            icon.classList.remove('bi-eye');
            icon.classList.add('bi-eye-slash');
        } else {
            input.type = 'password';
            icon.classList.remove('bi-eye-slash');
            icon.classList.add('bi-eye');
        }
    });
});

// ============================================================
// Feedback en vivo: coincidencia de contraseñas
// ============================================================
const passNueva   = document.getElementById('pass_nueva');
const passConfirm = document.getElementById('pass_confirm');
const feedback    = document.getElementById('passMatchFeedback');

function checkMatch() {
    if (!passNueva.value && !passConfirm.value) {
        feedback.textContent = '';
        feedback.className = 'form-text';
        return;
    }
    if (passNueva.value === passConfirm.value) {
        feedback.textContent = '✅ Las contraseñas coinciden.';
        feedback.className = 'form-text text-success';
    } else {
        feedback.textContent = '❌ Las contraseñas no coinciden.';
        feedback.className = 'form-text text-danger';
    }
}

if (passNueva && passConfirm) {
    passNueva.addEventListener('input', checkMatch);
    passConfirm.addEventListener('input', checkMatch);
}
</script>
</body>
</html>