<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../core/helpers.php';
$database = new Database();
$conn = $database->getConnection();
$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$errors = [];
$validUser = null;
if ($token === '') {
    $errors[] = 'Invalid or missing password reset token.';
} else {
    $stmt = $conn->prepare("SELECT id FROM users WHERE reset_token = ? AND reset_expires_at > NOW() LIMIT 1");
    $stmt->execute([$token]);
    $validUser = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$validUser) {
        $errors[] = 'This reset link is invalid or has expired.';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $validUser) {
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    } elseif (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Password must include at least one uppercase letter.';
    } elseif (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'Password must include at least one lowercase letter.';
    } elseif (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password must include at least one number.';
    } elseif (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors[] = 'Password must include at least one special character.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }
    if (empty($errors)) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $upd = $conn->prepare("UPDATE users SET password_hash = ?, must_change_password = 0, reset_token = NULL, reset_expires_at = NULL WHERE id = ?");
        $upd->execute([$hash, $validUser['id']]);
        setFlash('success', 'Your password has been reset. You can now log in.');
        redirect('login.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Reset Password — VaxCare</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
  <link href="../assets/style.css" rel="stylesheet">
</head>
<body>
<div class="auth-wrapper">
  <div class="auth-card">
    <div class="auth-header">
      <div class="brand-badge"><i class="bi bi-shield-lock"></i></div>
      <h3>Reset Password</h3>
      <p>Create a strong new password for your account</p>
    </div>
    <div class="auth-body">
      <div id="js-errors" class="alert alert-danger d-none rounded-3"></div>
      <?= renderErrors($errors) ?>
      <?php if ($validUser): ?>
      <form method="POST" novalidate id="resetForm">
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <div class="mb-3">
          <label for="password" class="form-label">New Password</label>
          <input type="password" name="password" id="password" class="form-control" placeholder="Min. 8 chars, A-Z, a-z, 0-9, symbol">
        </div>
        <div class="mb-4">
          <label for="confirm_password" class="form-label">Confirm New Password</label>
          <input type="password" name="confirm_password" id="confirm_password" class="form-control" placeholder="Re-enter new password">
        </div>
        <button type="submit" class="btn btn-primary w-100">
          <i class="bi bi-check-lg me-1"></i> Update Password
        </button>
      </form>
      <?php endif; ?>
      <div class="mt-4 text-center small">
        <a href="login.php" class="text-decoration-none"><i class="bi bi-arrow-left me-1"></i> Back to Login</a>
      </div>
    </div>
  </div>
</div>
<script>
const form = document.getElementById('resetForm');
if (form) {
  form.addEventListener('submit', function(e) {
    const p1 = document.getElementById('password').value;
    const p2 = document.getElementById('confirm_password').value;
    const box = document.getElementById('js-errors');
    const errs = [];
    if (p1.length < 8) errs.push('Password must be at least 8 characters long.');
    else if (!/[A-Z]/.test(p1)) errs.push('Password must include at least one uppercase letter.');
    else if (!/[a-z]/.test(p1)) errs.push('Password must include at least one lowercase letter.');
    else if (!/[0-9]/.test(p1)) errs.push('Password must include at least one number.');
    else if (!/[^A-Za-z0-9]/.test(p1)) errs.push('Password must include at least one special character.');
    if (p1 !== p2) errs.push('Passwords do not match.');
    if (errs.length) {
      e.preventDefault();
      box.innerHTML = '<ul class="mb-0">' + errs.map(x => '<li>' + x + '</li>').join('') + '</ul>';
      box.classList.remove('d-none');
    }
  });
}
</script>
</body>
</html>