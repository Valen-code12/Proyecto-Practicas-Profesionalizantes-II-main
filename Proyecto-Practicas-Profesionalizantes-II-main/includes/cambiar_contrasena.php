<?php
require_once 'includes/config.php';
requireLogin();

$pdo = getDB();
$error = "";

$stmt = $pdo->prepare("SELECT password FROM usuarios WHERE id = :id");
$stmt->execute([':id' => $_SESSION['user_id']]);
$actual = $stmt->fetchColumn();
if ($actual === false) { header("Location: logout.php"); exit(); }

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = "Token de seguridad inválido. Recargá la página.";
    } else {
        $nueva   = $_POST['password_nueva'] ?? '';
        $confirm = $_POST['password_confirm'] ?? '';

        if (strlen($nueva) < 6) {
            $error = "La contraseña debe tener al menos 6 caracteres.";
        } elseif ($nueva !== $confirm) {
            $error = "Las contraseñas no coinciden.";
        } elseif (password_verify($nueva, $actual)) {
            $error = "La nueva contraseña no puede ser igual a la temporal.";
        } else {
            $pdo->prepare("UPDATE usuarios SET password = :p, primer_acceso = 0 WHERE id = :id")
                ->execute([':p' => password_hash($nueva, PASSWORD_DEFAULT), ':id' => $_SESSION['user_id']]);
            unset($_SESSION['forzar_cambio']);
            header("Location: dashboard.php");
            exit();
        }
    }
}
$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Cambiar contraseña</title>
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
        <div class="card-header bg-dark text-white text-center"><h4>Elegí tu contraseña</h4></div>
        <div class="card-body">
          <div class="alert alert-info">Es tu primer ingreso (o un administrador te asignó una contraseña temporal). Tenés que definir una nueva para continuar.</div>
          <?php if ($error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endif; ?>
          <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
            <div class="mb-3">
              <label>Nueva contraseña</label>
              <div class="input-group">
                <input type="password" name="password_nueva" id="p1" class="form-control" minlength="6" required autofocus>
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
            <button type="submit" class="btn btn-primary w-100">Guardar y continuar</button>
          </form>
          <div class="text-center mt-3"><a href="logout.php">Cerrar sesión</a></div>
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
</body></html>