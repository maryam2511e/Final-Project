<?php
require_once '../config/database.php';
require_once '../core/Auth.php';
require_once '../core/helpers.php';

if (Auth::check()) {
    redirect('/vaccination-system/index.php');
}

$database = new Database();
$db = $database->getConnection();
$error = '';
$flash = getFlash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = clean($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = "Please enter both email and password.";
    } else {
        $stmt = $db->prepare("SELECT * FROM users WHERE email = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            Auth::loginUser($db, $user);
            redirect('/vaccination-system/index.php');
        } else {
            $error = "Invalid email, password, or inactive account.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Login - E-Vaccination System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card shadow-sm">
                <div class="card-header bg-dark text-white text-center">
                    <h4 class="mb-0">E-Vaccination System Login</h4>
                </div>
                <div class="card-body p-4">
                    <?php if ($flash): ?>
                        <div class="alert alert-<?= $flash['type'] ?>"><?= $flash['message'] ?></div>
                    <?php endif; ?>

                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?= $error ?></div>
                    <?php endif; ?>

                    <form method="POST" action="">
                        <div class="mb-3">
                            <label class="form-label">Email Address</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>

                        <button type="submit" class="btn btn-dark w-100">Login</button>
                    </form>
                </div>
                <div class="card-footer text-center">
                    New Parent or Hospital? <a href="register.php">Create an account</a>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>