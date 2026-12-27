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
  <title>Forgot Password — VaxCare</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
  <link href="../assets/style.css" rel="stylesheet">
</head>
<body>
<div class="auth-wrapper">
  <div class="auth-card">
    <div class="auth-header">
      <div class="brand-badge"><i class="bi bi-envelope-paper"></i></div>
      <h3>Forgot Password</h3>
      <p>Enter your registered email to receive a reset link</p>
    </div>
    <div class="auth-body">
      <div id="js-errors" class="alert alert-danger d-none rounded-3"></div>
      <?= renderErrors($errors) ?>
      <?php if ($success): ?>
        <div class="alert alert-success rounded-3"><?= e($success) ?></div>
      <?php endif; ?>
      <form method="POST" novalidate id="forgotForm">
        <div class="mb-4">
          <label for="email" class="form-label">Email Address</label>
          <input type="email" name="email" id="email" class="form-control" placeholder="name@example.com" value="<?= old($_POST, 'email') ?>">
        </div>
        <button type="submit" class="btn btn-primary w-100">
          <i class="bi bi-send me-1"></i> Send Reset Link
        </button>
      </form>
      <div class="mt-4 text-center small">
        <a href="login.php" class="text-decoration-none"><i class="bi bi-arrow-left me-1"></i> Back to Login</a>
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