<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../core/helpers.php';
require_once __DIR__ . '/../core/Mailer.php';

$database = new Database();
$conn = $database->getConnection();


$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if ($email === '') {
        $errors[] = 'Email address is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("SELECT id, full_name, email FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            $token = bin2hex(random_bytes(32));
            $upd = $conn->prepare("UPDATE users SET reset_token = ?, reset_expires_at = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?");
            $upd->execute([$token, $user['id']]);

            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $basePath = rtrim(dirname($_SERVER['PHP_SELF']), '/\\');
            $resetLink = "{$scheme}://{$_SERVER['HTTP_HOST']}{$basePath}/reset_password.php?token={$token}";

            sendPasswordResetEmail($user['email'], $user['full_name'], $resetLink);
        }

        // Same message whether user exists or not for security
        $success = 'If an account matches that email, a password reset link has been sent.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Forgot Password - VaxCare</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width: 460px;">
  <div class="card shadow-sm">
    <div class="card-body p-4">
      <h4 class="mb-3">Forgot Password</h4>
      <div id="js-errors" class="alert alert-danger d-none"></div>
      <?= renderErrors($errors) ?>
      <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

      <form method="POST" novalidate id="forgotForm">
        <div class="mb-3">
          <label for="email" class="form-label">Email Address</label>
          <input type="email" name="email" id="email" class="form-control" value="<?= old($_POST, 'email') ?>">
        </div>
        <button type="submit" class="btn btn-primary w-100">Send Reset Link</button>
      </form>
      <div class="mt-3 text-center">
        <a href="login.php">Back to Login</a>
      </div>
    </div>
  </div>
</div>
<script>
document.getElementById('forgotForm').addEventListener('submit', function(e) {
  const email = document.getElementById('email').value.trim();
  const box = document.getElementById('js-errors');
  const errs = [];
  if (!email) errs.push('Email address is required.');
  else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) errs.push('Please enter a valid email address.');
  if (errs.length) {
    e.preventDefault();
    box.innerHTML = '<ul class="mb-0">' + errs.map(x => '<li>' + x + '</li>').join('') + '</ul>';
    box.classList.remove('d-none');
  }
});
</script>
</body>
</html>