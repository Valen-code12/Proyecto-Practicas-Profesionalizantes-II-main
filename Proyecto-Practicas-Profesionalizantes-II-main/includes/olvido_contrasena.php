<?php
require_once 'includes/config.php';
require_once 'includes/verificacion.php';

if (isset($_SESSION['user_id'])) { header("Location: dashboard.php"); exit(); }

$error = "";
$pdo = getDB();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = "Token de seguridad inválido. Recargá la página.";
    } else {
        $email = trim($_POST['email'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Ingresá un email válido.";
        } else {
            $stmt = $pdo->prepare("SELECT id, nombre, email FROM usuarios WHERE email = :email AND activo = 1");
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if ($user) {
                $codigo = crearCodigo($pdo, (int)$user['id'], 'reset');
                if ($codigo !== null) {
                    enviarCodigoPorEmail($user['email'], $user['nombre'], $codigo, 'restablecer tu contraseña');
                    if (MODO_DEV) $_SESSION['dev_codigo'] = $codigo;
                }
            }
            // Respuesta idéntica exista o no el email (evita enumeración de usuarios)
            $_SESSION['reset_email'] = $email;
            header("Location: reestablecer_contrasena.php");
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
    <title>Recuperar contraseña</title>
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
        <div class="card-header bg-dark text-white text-center"><h4>Recuperar contraseña</h4></div>
        <div class="card-body">
          <p class="text-muted">Ingresá tu email. Si existe una cuenta activa, te enviaremos un código de 6 dígitos.</p>
          <?php if ($error): ?><div class="alert alert-danger"><?php echo e($error); ?></div><?php endif; ?>
          <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
            <div class="mb-3">
              <label>Email</label>
              <input type="email" name="email" class="form-control" value="<?php echo e($_POST['email'] ?? ''); ?>" required autofocus>
            </div>
            <button type="submit" class="btn btn-primary w-100">Enviar código</button>
          </form>
          <div class="text-center mt-3"><a href="login.php">← Volver al login</a></div>
        </div>
      </div>
    </div>
  </div>
</div>
</body>
</html>