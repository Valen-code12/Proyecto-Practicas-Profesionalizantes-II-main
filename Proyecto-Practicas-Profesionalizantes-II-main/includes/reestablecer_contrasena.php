<?php
require_once 'includes/config.php';
require_once 'includes/verificacion.php';

if (isset($_SESSION['user_id'])) { header("Location: dashboard.php"); exit(); }
if (empty($_SESSION['reset_email'])) { header("Location: olvido_contrasena.php"); exit(); }

$pdo = getDB();
$email = $_SESSION['reset_email'];
$error = "";
$info  = "";

$stmt = $pdo->prepare("SELECT id, nombre, email FROM usuarios WHERE email = :e AND activo = 1");
$stmt->execute([':e' => $email]);
$user = $stmt->fetch();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = "Token de seguridad inválido. Recargá la página.";

    } elseif (isset($_POST['reenviar'])) {
        // --- Reenviar código ---
        if ($user) {
            $codigo = crearCodigo($pdo, (int)$user['id'], 'reset');
            if ($codigo !== null) {
                enviarCodigoPorEmail($user['email'], $user['nombre'], $codigo, 'restablecer tu contraseña');
                if (MODO_DEV) $_SESSION['dev_codigo'] = $codigo;
            }
        }
        $info = "Si el email corresponde a una cuenta, enviamos un nuevo código (podés pedir uno cada " . CODIGO_REENVIO_SEG . " segundos).";

    } else {
        // --- Validar código + cambiar contraseña ---
        $codigo  = preg_replace('/\D/', '', $_POST['codigo'] ?? '');
        $nueva   = $_POST['password_nueva'] ?? '';
        $confirm = $_POST['password_confirm'] ?? '';

        if (strlen($codigo) !== 6) {
            $error = "El código debe tener 6 dígitos.";
        } elseif (strlen($nueva) < 6) {
            $error = "La contraseña debe tener al menos 6 caracteres.";
        } elseif ($nueva !== $confirm) {
            $error = "Las contraseñas no coinciden.";
        } elseif (!$user) {
            $error = "Código incorrecto o vencido.";
        } else {
            $res = validarCodigo($pdo, (int)$user['id'], 'reset', $codigo);
            if ($res !== 'ok') {
                $error = mensajeErrorCodigo($res);
            } else {
                $hash = password_hash($nueva, PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE usuarios
                               SET password = :p, primer_acceso = 0, intentos_fallidos = 0, bloqueado_hasta = NULL
                               WHERE id = :id")
                    ->execute([':p' => $hash, ':id' => $user['id']]);
                // Cerrar sesiones "recordadas" anteriores
                try { $pdo->prepare("DELETE FROM remember_tokens WHERE user_id = :id")->execute([':id' => $user['id']]); } catch (Exception $e) {}

                unset($_SESSION['reset_email'], $_SESSION['dev_codigo']);
                header("Location: login.php?msg=pass_ok");
                exit();
            }
        }
    }
}
$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Restablecer contraseña</title>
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
        <div class="card-header bg-dark text-white text-center"><h4>Restablecer contraseña</h4></div>
        <div class="card-body">
          <p class="text-muted">Si <strong><?php echo e($email); ?></strong> tiene una cuenta, te enviamos un código de 6 dígitos. Vence en <?php echo CODIGO_MINUTOS; ?> minutos.</p>

          <?php if (MODO_DEV && !empty($_SESSION['dev_codigo'])): ?>
            <div class="alert alert-warning">🛠️ MODO DEV — código: <strong><?php echo e($_SESSION['dev_codigo']); ?></strong></div>
          <?php endif; ?>
          <?php if ($error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endif; ?>
          <?php if ($info): ?><div class="alert alert-info"><?php echo e($info); ?></div><?php endif; ?>

          <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">

            <div class="mb-3">
              <label>Código de 6 dígitos</label>
              <input type="text" name="codigo" class="form-control text-center fs-4" inputmode="numeric"
                     pattern="\d{6}" maxlength="6" autocomplete="one-time-code" required autofocus>
            </div>

            <div class="mb-3">
              <label>Nueva contraseña</label>
              <div class="input-group">
                <input type="password" name="password_nueva" id="p1" class="form-control" minlength="6" required>
                <button type="button" class="btn btn-outline-secondary btn-toggle-pass" data-target="p1" tabindex="-1"><i class="bi bi-eye"></i></button>
              </div>
            </div>

            <div class="mb-3">
              <label>Confirmar contraseña</label>
              <div class="input-group">
                <input type="password" name="password_confirm" id="p2" class="form-control" minlength="6" required>
                <button type="button" class="btn btn-outline-secondary btn-toggle-pass" data-target="p2" tabindex="-1"><i class="bi bi-eye"></i></button>
              </div>
            </div>

            <button type="submit" class="btn btn-primary w-100">Cambiar contraseña</button>
          </form>

          <form method="POST" class="text-center mt-3">
            <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
            <button type="submit" name="reenviar" value="1" class="btn btn-link p-0">Reenviar código</button>
            · <a href="login.php">Cancelar</a>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>
<script>
document.querySelectorAll(".btn-toggle-pass").forEach(btn => {
    btn.addEventListener("click", () => {
        const input = document.getElementById(btn.dataset.target);
        const icon = btn.querySelector("i");
        const ver = input.type === "password";
        input.type = ver ? "text" : "password";
        icon.classList.toggle("bi-eye", !ver);
        icon.classList.toggle("bi-eye-slash", ver);
    });
});
</script>
<script>
// Código: solo números, máximo 6 dígitos
document.querySelectorAll('input[name="codigo"]').forEach(i => {
    i.addEventListener('input', () => { i.value = i.value.replace(/\D/g, '').slice(0, 6); });
});
</script>
</body></html>