<?php
require_once 'includes/config.php';
require_once 'includes/localidades.php';

if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

$error = "";
$pdo = getDB();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = "Token de seguridad inválido.";
    } else {
        $nombre = trim($_POST['nombre'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $ubi = trim($_POST['ubi'] ?? '');
        $password = $_POST['password'] ?? '';
        $password_confirm = $_POST['password_confirm'] ?? '';
        
        // 🔒 SEGURIDAD: Forzar el rol a 'usuario' SIEMPRE
        $rol = 'usuario';
        
        // Validaciones
        if (empty($nombre) || empty($email) || empty($ubi) || empty($password) || empty($password_confirm)) {
            $error = "Todos los campos son obligatorios.";
        } elseif (!localidadValida($ubi)) {
            $error = "La localidad seleccionada no es válida.";
        } elseif (strlen($password) < 6) {
            $error = "La contraseña debe tener al menos 6 caracteres.";
        } elseif ($password !== $password_confirm) {
            $error = "Las contraseñas no coinciden.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "El email no tiene un formato válido.";
        } else {
            $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE email = :email");
            $stmt->execute([':email' => $email]);
            
            if ($stmt->fetch()) {
                $error = "Este email ya está registrado.";
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                
                $stmt = $pdo->prepare("INSERT INTO usuarios (nombre, email, ubi, password, rol) 
                                       VALUES (:nombre, :email, :ubi, :password, :rol)");
                
                if ($stmt->execute([
                    ':nombre'   => $nombre,
                    ':email'    => $email,
                    ':ubi'      => $ubi,
                    ':password' => $hash,
                    ':rol'      => $rol
                ])) {
                    // ✅ Auto-login: obtener el usuario recién creado
                    $nuevoId = $pdo->lastInsertId();
                    
                    // Regenerar ID de sesión (protección contra Session Fixation)
                    session_regenerate_id(true);
                    
                    // Guardar datos en sesión
                    $_SESSION['user_id']     = $nuevoId;
                    $_SESSION['user_nombre'] = $nombre;
                    $_SESSION['user_email']  = $email;
                    $_SESSION['user_rol']    = $rol;
                    $_SESSION['user_ubi']    = $ubi;
                    
                    header("Location: dashboard.php");
                    exit();
                } else {
                    $error = "Error al registrar. Intenta nuevamente.";
                }
            }
        }
    }
}

$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Registro</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <!-- Tom Select CSS (tema Bootstrap 5) -->
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-4">
            <div class="card shadow">
                <div class="card-header bg-success text-white text-center">
                    <h4>Registro</h4>
                </div>
                <div class="card-body">
                    
                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?php echo e($error); ?></div>
                    <?php endif; ?>
                    
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                        
                        <div class="mb-3">
                            <label>Nombre</label>
                            <input type="text" name="nombre" class="form-control" 
                                   value="<?php echo e($_POST['nombre'] ?? ''); ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label>Email</label>
                            <input type="email" name="email" class="form-control" 
                                   value="<?php echo e($_POST['email'] ?? ''); ?>" required>
                        </div>

                        <div class="mb-3">
                            <label>Ubicación</label>
                            <?php echo renderSelectorLocalidades('ubi', $_POST['ubi'] ?? ''); ?>
                        </div>
                        
                        <div class="mb-3">
                            <label>Contraseña</label>
                            <div class="input-group">
                                <input type="password" name="password" id="reg_pass"
                                       class="form-control" required minlength="6">
                                <button type="button" class="btn btn-outline-secondary btn-toggle-pass"
                                        data-target="reg_pass" tabindex="-1" aria-label="Mostrar/ocultar contraseña">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <small class="text-muted">Mínimo 6 caracteres</small>
                        </div>

                        <div class="mb-3">
                            <label>Confirmar Contraseña</label>
                            <div class="input-group">
                                <input type="password" name="password_confirm" id="reg_pass_confirm"
                                       class="form-control" required minlength="6">
                                <button type="button" class="btn btn-outline-secondary btn-toggle-pass"
                                        data-target="reg_pass_confirm" tabindex="-1" aria-label="Mostrar/ocultar contraseña">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                            <small id="regPassFeedback" class="form-text"></small>
                        </div>
                        
                        <button type="submit" class="btn btn-success w-100">Registrarse</button>
                    </form>
                    
                    <div class="text-center mt-3">
                        <a href="login.php">Ya tengo cuenta</a>
                    </div>
                    
                </div>
            </div>
        </div>
    </div>
</div>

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
const regPass        = document.getElementById('reg_pass');
const regPassConfirm = document.getElementById('reg_pass_confirm');
const regFeedback    = document.getElementById('regPassFeedback');

function checkRegMatch() {
    if (!regPass.value && !regPassConfirm.value) {
        regFeedback.textContent = '';
        regFeedback.className = 'form-text';
        return;
    }
    if (regPass.value === regPassConfirm.value) {
        regFeedback.textContent = '✅ Las contraseñas coinciden.';
        regFeedback.className = 'form-text text-success';
    } else {
        regFeedback.textContent = '❌ Las contraseñas no coinciden.';
        regFeedback.className = 'form-text text-danger';
    }
}

if (regPass && regPassConfirm) {
    regPass.addEventListener('input', checkRegMatch);
    regPassConfirm.addEventListener('input', checkRegMatch);
}
</script>
</body>
</html>