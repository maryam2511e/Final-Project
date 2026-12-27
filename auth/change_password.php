<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../core/helpers.php';
$database = new Database();
$conn = $database->getConnection();
if (empty($_SESSION['user_id'])) {
    redirect('login.php');
}
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = $_POST['current_password'] ?? '';
    $newPass = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $stmt = $conn->prepare("SELECT password_hash FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user || !password_verify($current, $user['password_hash'])) {
        $errors[] = 'Current password is incorrect.';
    }
    if (strlen($newPass) < 8) {
        $errors[] = 'New password must be at least 8 characters long.';
    } elseif (!preg_match('/[A-Z]/', $newPass)) {
        $errors[] = 'New password must include at least one uppercase letter.';
    } elseif (!preg_match('/[a-z]/', $newPass)) {
        $errors[] = 'New password must include at least one lowercase letter.';
    } elseif (!preg_match('/[0-9]/', $newPass)) {
        $errors[] = 'New password must include at least one number.';
    } elseif (!preg_match('/[^A-Za-z0-9]/', $newPass)) {
        $errors[] = 'New password must include at least one special character.';
    }
    if ($newPass !== $confirm) {
        $errors[] = 'New password and confirmation do not match.';
    }
    if (empty($errors)) {
        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        $upd = $conn->prepare("UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?");
        $upd->execute([$hash, $_SESSION['user_id']]);
        $_SESSION['must_change_password'] = 0;
        setFlash('success', 'Password updated successfully.');
        $role = strtoupper($_SESSION['role'] ?? '');
        if ($role === 'ADMIN') redirect('../admin/dashboard.php');
        if ($role === 'HOSPITAL') redirect('../hospital/dashboard.php');
        redirect('../parent/dashboard.php');
    }
}
$role = strtoupper($_SESSION['role'] ?? '');
$backUrl = '../parent/dashboard.php';
if ($role === 'ADMIN') $backUrl = '../admin/dashboard.php';
elseif ($role === 'HOSPITAL') $backUrl = '../hospital/dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Change Password — VaxCare</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
  <link href="../assets/style.css" rel="stylesheet">
</head>
<body>
<div class="auth-wrapper">
  <div class="auth-card">
    <div class="auth-header">
      <div class="brand-badge"><i class="bi bi-key"></i></div>
      <h3>Update Password</h3>
      <p>Keep your VaxCare account secure</p>
    </div>
    <div class="auth-body">
      <?php if (!empty($_SESSION['must_change_password'])): ?>
        <div class="alert alert-warning rounded-3 small">
          <i class="bi bi-exclamation-triangle me-1"></i> Please update your one-time password before continuing.
        </div>
      <?php endif; ?>
      <div id="js-errors" class="alert alert-danger d-none rounded-3"></div>
      <?= renderErrors($errors) ?>
      <form method="POST" novalidate id="changeForm">
        <div class="mb-3">
          <label for="current_password" class="form-label">Current / One-Time Password</label>
          <input type="password" name="current_password" id="current_password" class="form-control" placeholder="Enter current password">
        </div>
        <div class="mb-3">
          <label for="new_password" class="form-label">New Password</label>
          <input type="password" name="new_password" id="new_password" class="form-control" placeholder="Min. 8 chars, A-Z, a-z, 0-9, symbol">
        </div>
        <div class="mb-4">
          <label for="confirm_password" class="form-label">Confirm New Password</label>
          <input type="password" name="confirm_password" id="confirm_password" class="form-control" placeholder="Re-enter new password">
        </div>
        <button type="submit" class="btn btn-primary w-100">
          <i class="bi bi-save me-1"></i> Save New Password
        </button>
      </form>
      <?php if (empty($_SESSION['must_change_password'])): ?>
        <div class="mt-4 text-center small">
          <a href="<?= e($backUrl) ?>" class="text-decoration-none"><i class="bi bi-arrow-left me-1"></i> Back to Dashboard</a>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<script>
document.getElementById('changeForm').addEventListener('submit', function(e) {
  const cur = document.getElementById('current_password').value;
  const p1 = document.getElementById('new_password').value;
  const p2 = document.getElementById('confirm_password').value;
  const box = document.getElementById('js-errors');
  const errs = [];
  if (!cur) errs.push('Current password is required.');
  if (p1.length < 8) errs.push('New password must be at least 8 characters long.');
  else if (!/[A-Z]/.test(p1)) errs.push('New password must include at least one uppercase letter.');
  else if (!/[a-z]/.test(p1)) errs.push('New password must include at least one lowercase letter.');
  else if (!/[0-9]/.test(p1)) errs.push('New password must include at least one number.');
  else if (!/[^A-Za-z0-9]/.test(p1)) errs.push('New password must include at least one special character.');
  if (p1 !== p2) errs.push('New password and confirmation do not match.');
  if (errs.length) {
    e.preventDefault();
    box.innerHTML = '<ul class="mb-0">' + errs.map(x => '<li>' + x + '</li>').join('') + '</ul>';
    box.classList.remove('d-none');
  }
});
</script>
</body>
</html>