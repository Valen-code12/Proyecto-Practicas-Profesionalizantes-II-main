<?php
require_once 'includes/config.php';
require_once 'includes/verificacion.php';

if (isset($_SESSION['user_id'])) { header("Location: dashboard.php"); exit(); }

$uid = (int)($_SESSION['2fa_user_id'] ?? 0);
$inicio = (int)($_SESSION['2fa_inicio'] ?? 0);
if ($uid === 0 || (time() - $inicio) > CODIGO_MINUTOS * 60 * 2) {
    unset($_SESSION['2fa_user_id'], $_SESSION['2fa_inicio'], $_SESSION['dev_codigo']);
    header("Location: login.php");
    exit();
}

$pdo = getDB();
$error = ""; $info = "";

$stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = :id AND activo = 1");
$stmt->execute([':id' => $uid]);
$user = $stmt->fetch();
if (!$user) { unset($_SESSION['2fa_user_id']); header("Location: login.php"); exit(); }

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = "Token de seguridad inválido. Recargá la página.";
    } elseif (isset($_POST['reenviar'])) {
        $codigo = crearCodigo($pdo, $uid, '2fa');
        if ($codigo !== null) {
            enviarCodigoPorEmail($user['email'], $user['nombre'], $codigo, 'iniciar sesión');
            if (MODO_DEV) $_SESSION['dev_codigo'] = $codigo;
            $info = "Te enviamos un nuevo código.";
        } else {
            $info = "Esperá " . CODIGO_REENVIO_SEG . " segundos antes de pedir otro código.";
        }
    } else {
        $codigo = preg_replace('/\D/', '', $_POST['codigo'] ?? '');
        if (strlen($codigo) !== 6) {
            $error = "El código debe tener 6 dígitos.";
        } else {
            $res = validarCodigo($pdo, $uid, '2fa', $codigo);
            if ($res === 'ok') {
                unset($_SESSION['2fa_user_id'], $_SESSION['2fa_inicio'], $_SESSION['dev_codigo']);
                iniciarSesionUsuario($user);
            }
            $error = mensajeErrorCodigo($res);
        }
    }
}
$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Verificación en dos pasos</title>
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
        <div class="card-header bg-dark text-white text-center"><h4>Verificación en dos pasos</h4></div>
        <div class="card-body">
          <p class="text-muted">Enviamos un código de 6 dígitos a <strong><?php echo e($user['email']); ?></strong>.</p>

          <?php if (MODO_DEV && !empty($_SESSION['dev_codigo'])): ?>
            <div class="alert alert-warning">🛠️ MODO DEV — código: <strong><?php echo e($_SESSION['dev_codigo']); ?></strong></div>
          <?php endif; ?>
          <?php if ($error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endif; ?>
          <?php if ($info): ?><div class="alert alert-info"><?php echo e($info); ?></div><?php endif; ?>

          <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
            <div class="mb-3">
              <input type="text" name="codigo" class="form-control text-center fs-3" inputmode="numeric"
                     pattern="\d{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" required autofocus>
            </div>
            <button type="submit" class="btn btn-primary w-100">Verificar</button>
          </form>

          <form method="POST" class="text-center mt-3">
            <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
            <button type="submit" name="reenviar" value="1" class="btn btn-link p-0">Reenviar código</button>
            · <a href="logout.php">Cancelar</a>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>
<script>
// Código: solo números, máximo 6 dígitos
document.querySelectorAll('input[name="codigo"]').forEach(i => {
    i.addEventListener('input', () => { i.value = i.value.replace(/\D/g, '').slice(0, 6); });
});
</script>
</body>
</html>