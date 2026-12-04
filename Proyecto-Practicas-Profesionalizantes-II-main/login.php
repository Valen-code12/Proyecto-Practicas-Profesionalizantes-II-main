<?php
require_once 'includes/config.php';
require_once 'includes/verificacion.php';

// Si ya está logueado, ir al dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

$error = "";
$pdo = getDB();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // --- Validar CSRF ---
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = "Token de seguridad inválido. Por favor, recarga la página.";
    } else {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        
        // Buscar usuario por email
        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE email = :email");
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();
        
        // --- Verificar si existe el usuario ---
        if (!$user) {
            $error = "Credenciales incorrectas";
        }
        // --- Verificar si la cuenta está bloqueada ---
        else if ($user['bloqueado_hasta'] && strtotime($user['bloqueado_hasta']) > time()) {
            $restante = ceil((strtotime($user['bloqueado_hasta']) - time()) / 60);
            $error = "Cuenta bloqueada por seguridad. Intenta nuevamente en {$restante} minutos.";
        }
        // --- Verificar si la cuenta está activa ---
        else if ($user['activo'] == 0) {
            $error = "Esta cuenta ha sido desactivada. Contacta al administrador.";
        }
        // --- Verificar contraseña ---
        else if (password_verify($password, $user['password'])) {
            // ✅ Login exitoso: resetear intentos fallidos
            $stmt = $pdo->prepare("UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = :id");
            $stmt->execute([':id' => $user['id']]);
            
            // 2FA activado: mandar código por email y pedirlo antes de iniciar sesión
            if (!empty($user['dos_pasos'])) {
                $codigo = crearCodigo($pdo, (int)$user['id'], '2fa');
                if ($codigo !== null) {
                    enviarCodigoPorEmail($user['email'], $user['nombre'], $codigo, 'iniciar sesión');
                    if (MODO_DEV) $_SESSION['dev_codigo'] = $codigo;
                }
                $_SESSION['2fa_user_id'] = (int)$user['id'];
                $_SESSION['2fa_inicio']  = time();
                header("Location: verificar_dos.php");
                exit();
            }

            // Sin 2FA: login directo (si es primer acceso, redirige a cambiar_contrasena.php)
            iniciarSesionUsuario($user);
        }
        // --- Contraseña incorrecta ---
        else {
            // Incrementar intentos fallidos
            $intentos = $user['intentos_fallidos'] + 1;
            $bloqueado = null;
            
            if ($intentos >= 5) {
                $bloqueado = date('Y-m-d H:i:s', time() + 900); // 15 minutos
                $error = "Demasiados intentos fallidos. Cuenta bloqueada por 15 minutos.";
            } else {
                $error = "Credenciales incorrectas";
            }
            
            $stmt = $pdo->prepare("UPDATE usuarios SET intentos_fallidos = :intentos, bloqueado_hasta = :bloqueado WHERE id = :id");
            $stmt->execute([
                ':intentos' => $intentos,
                ':bloqueado' => $bloqueado,
                ':id' => $user['id']
            ]);
        }
    }
}

// Generar token CSRF
$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Login</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&display=swap" rel="stylesheet">
    <link href="css/estilos.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-4">
            <div class="card shadow">
                <div class="card-header bg-dark text-white text-center">
                    <h4>Mi Sistema</h4>
                </div>
                <div class="card-body">
                    <h5 class="text-center">Iniciar Sesión</h5>

                    <p style="color:red;font-size:12px"><?php echo __FILE__; ?></p>
                    
                    <?php if (($_GET['msg'] ?? '') === 'pass_ok'): ?>
                        <div class="alert alert-success">Contraseña actualizada. Ya podés ingresar.</div>
                    <?php endif; ?>

                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?php echo e($error); ?></div>
                    <?php endif; ?>
                    
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                        
                        <div class="mb-3">
                            <label>Email</label>
                            <input type="email" name="email" class="form-control" 
                                   value="<?php echo e($_POST['email'] ?? ''); ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label>Contraseña</label>
                            <div class="input-group">
                                <input type="password" name="password" id="login_pass"
                                       class="form-control" required>
                                <button type="button" class="btn btn-outline-secondary btn-toggle-pass"
                                        data-target="login_pass" tabindex="-1" aria-label="Mostrar/ocultar contraseña">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>
                        
                        <div class="text-end mb-3">
                            <a href="olvido_contrasena.php">¿Olvidaste tu contraseña?</a>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Ingresar</button>
                    </form>
                    
                    <div class="text-center mt-3">
                        <a href="registro.php">Registrarse</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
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
</script>

</body>
</html>