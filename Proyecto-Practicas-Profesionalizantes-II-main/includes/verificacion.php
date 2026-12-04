<?php
// ============================================================
// includes/verificacion.php
// Códigos de 6 dígitos (reset de contraseña y 2FA) + envío de email
// ============================================================

define('CODIGO_MINUTOS', 10);      // vigencia del código
define('CODIGO_MAX_INTENTOS', 5);  // intentos erróneos antes de invalidarlo
define('CODIGO_REENVIO_SEG', 60);  // espera mínima entre envíos
define('CODIGO_SECRET', 'k8Zp3vQ9xT2mW7rLc5NdY1aGb6HfJs4U'); // usada para hashear códigos

// MODO_DEV = true: el email se guarda en logs/mail_dev.log y el código se muestra en pantalla
// (útil en XAMPP donde mail() no funciona). En producción poner false.
define('MODO_DEV', false);

define('MAIL_FROM', 'no-reply@misistema.com');
define('MAIL_FROM_NAME', 'Sistema');

// SMTP opcional (requiere PHPMailer vía composer: composer require phpmailer/phpmailer)
define('SMTP_HOST', 'smtp.gmail.com');            // ej: smtp.gmail.com
define('SMTP_USER', 'sistemapp26@gmail.com');
define('SMTP_PASS', 'ocmlpnprahzrrbpj');
define('SMTP_PORT', 587);

function generarCodigo(): string {
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

function hashCodigo(string $codigo): string {
    return hash_hmac('sha256', $codigo, CODIGO_SECRET);
}

/**
 * Crea un código nuevo e invalida los anteriores.
 * Devuelve el código en claro, o null si se pidió otro hace menos de CODIGO_REENVIO_SEG.
 */
function crearCodigo(PDO $pdo, int $userId, string $tipo): ?string {
    $s = $pdo->prepare("SELECT COUNT(*) FROM codigos_verificacion
                        WHERE user_id = :u AND tipo = :t
                          AND created_at > (NOW() - INTERVAL " . CODIGO_REENVIO_SEG . " SECOND)");
    $s->execute([':u' => $userId, ':t' => $tipo]);
    if ($s->fetchColumn() > 0) return null;

    $pdo->prepare("UPDATE codigos_verificacion SET usado = 1 WHERE user_id = :u AND tipo = :t AND usado = 0")
        ->execute([':u' => $userId, ':t' => $tipo]);

    $codigo = generarCodigo();
    $pdo->prepare("INSERT INTO codigos_verificacion (user_id, tipo, codigo_hash, expires_at)
                   VALUES (:u, :t, :h, NOW() + INTERVAL " . CODIGO_MINUTOS . " MINUTE)")
        ->execute([':u' => $userId, ':t' => $tipo, ':h' => hashCodigo($codigo)]);

    return $codigo;
}

/**
 * Valida un código. Devuelve: 'ok' | 'invalido' | 'expirado' | 'bloqueado'
 */
function validarCodigo(PDO $pdo, int $userId, string $tipo, string $codigo): string {
    $s = $pdo->prepare("SELECT id, codigo_hash, intentos, (expires_at > NOW()) AS vigente
                        FROM codigos_verificacion
                        WHERE user_id = :u AND tipo = :t AND usado = 0
                        ORDER BY id DESC LIMIT 1");
    $s->execute([':u' => $userId, ':t' => $tipo]);
    $row = $s->fetch();

    if (!$row || !$row['vigente']) return 'expirado';
    if ($row['intentos'] >= CODIGO_MAX_INTENTOS) return 'bloqueado';

    if (!hash_equals($row['codigo_hash'], hashCodigo(trim($codigo)))) {
        $pdo->prepare("UPDATE codigos_verificacion SET intentos = intentos + 1 WHERE id = :id")
            ->execute([':id' => $row['id']]);
        return 'invalido';
    }

    $pdo->prepare("UPDATE codigos_verificacion SET usado = 1 WHERE id = :id")->execute([':id' => $row['id']]);
    return 'ok';
}

function mensajeErrorCodigo(string $resultado): string {
    if ($resultado === 'expirado')  return 'El código venció o no existe. Pedí uno nuevo.';
    if ($resultado === 'bloqueado') return 'Demasiados intentos. Pedí un código nuevo.';
    return 'Código incorrecto.';
}

function enviarEmail(string $para, string $asunto, string $html): bool {
    if (MODO_DEV) {
        $dir = __DIR__ . '/../logs';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        @file_put_contents($dir . '/mail_dev.log',
            "[" . date('Y-m-d H:i:s') . "] Para: $para | $asunto\n" . strip_tags($html) . "\n\n",
            FILE_APPEND | LOCK_EX);
        return true;
    }

    // PHPMailer: carpeta manual includes/PHPMailer/src o composer (vendor/autoload.php)
    $manual   = __DIR__ . '/PHPMailer/src/PHPMailer.php';
    $autoload = __DIR__ . '/../vendor/autoload.php';
    if (SMTP_HOST !== '' && (file_exists($manual) || file_exists($autoload))) {
        if (file_exists($manual)) {
            require_once __DIR__ . '/PHPMailer/src/Exception.php';
            require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
            require_once __DIR__ . '/PHPMailer/src/SMTP.php';
        } else {
            require_once $autoload;
        }
        try {
            $m = new PHPMailer\PHPMailer\PHPMailer(true);
            $m->isSMTP();
            $m->Host = SMTP_HOST; $m->SMTPAuth = true;
            $m->Username = SMTP_USER; $m->Password = SMTP_PASS;
            $m->SMTPSecure = 'tls'; $m->Port = SMTP_PORT; $m->CharSet = 'UTF-8';
            $m->setFrom(filter_var(SMTP_USER, FILTER_VALIDATE_EMAIL) ? SMTP_USER : MAIL_FROM, MAIL_FROM_NAME);
            $m->addAddress($para);
            $m->isHTML(true); $m->Subject = $asunto; $m->Body = $html;
            return $m->send();
        } catch (Throwable $e) {
            $dir = __DIR__ . '/../logs';
            if (!is_dir($dir)) @mkdir($dir, 0755, true);
            @file_put_contents($dir . '/mail_error.log', "[" . date('Y-m-d H:i:s') . "] " . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX);
            return false;
        }
    }

    $headers = "MIME-Version: 1.0\r\nContent-type: text/html; charset=UTF-8\r\n"
             . "From: " . MAIL_FROM_NAME . " <" . MAIL_FROM . ">\r\n";
    return @mail($para, '=?UTF-8?B?' . base64_encode($asunto) . '?=', $html, $headers);
}

function enviarCodigoPorEmail(string $email, string $nombre, string $codigo, string $motivo): bool {
    $html = "<p>Hola " . e($nombre) . ",</p>"
          . "<p>Este es tu código de 6 dígitos para " . e($motivo) . ":</p>"
          . "<h2 style='letter-spacing:6px'>" . e($codigo) . "</h2>"
          . "<p>Vence en " . CODIGO_MINUTOS . " minutos. Si no lo pediste vos, ignorá este mensaje.</p>"
          . "<p>— Sistema</p>";
    // Asunto del mail (lo que se ve en la bandeja de entrada)
    return enviarEmail($email, "Tu código de verificación", $html);
}

/**
 * Completa el login (después de contraseña y, si corresponde, 2FA).
 */
function iniciarSesionUsuario(array $user): void {
    session_regenerate_id(true);
    $_SESSION['user_id']     = $user['id'];
    $_SESSION['user_nombre'] = $user['nombre'];
    $_SESSION['user_email']  = $user['email'];
    $_SESSION['user_rol']    = $user['rol'];
    $_SESSION['user_ubi']    = $user['ubi'];

    if (!empty($user['primer_acceso'])) {
        $_SESSION['forzar_cambio'] = true;
        header("Location: cambiar_contrasena.php");
    } else {
        header("Location: dashboard.php");
    }
    exit();
}