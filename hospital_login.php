
<?php
session_start();

include "db_connect.php";

$message = "";

// Already logged-in hospital
if (isset($_SESSION['hospital_id'])) {
    header("Location: hospital_dashboard.php");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $email = trim($_POST['email']);
    $password = $_POST['password'];

    $sql = "SELECT * FROM HOSPITAL WHERE email = ?";

    $stmt = mysqli_prepare($conn, $sql);

    mysqli_stmt_bind_param($stmt, "s", $email);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $hospital = mysqli_fetch_assoc($result);

    if ($hospital && password_verify($password, $hospital['password'])) {

        // Check hospital status
        if ($hospital['status'] == 'Active') {

            session_regenerate_id(true);

            $_SESSION['hospital_id'] = $hospital['hospital_id'];
            $_SESSION['hospital_name'] = $hospital['hospital_name'];
            $_SESSION['hospital_email'] = $hospital['email'];

            header("Location: hospital_dashboard.php");
            exit();

        } else {

            $message = "Your hospital account is not active yet!";

        }

    } else {

        $message = "Invalid Email or Password!";

    }

    mysqli_stmt_close($stmt);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Hospital Login | VMS</title>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: linear-gradient(135deg, #e0f7fa, #e8eaf6);
    min-height: 100vh;
    display: flex;
    justify-content: center;
    align-items: center;
}

.login-container {
    background: white;
    width: 380px;
    max-width: 90%;
    padding: 40px 35px;
    border-radius: 15px;
    box-shadow: 0 8px 25px rgba(0,0,0,0.12);
}

.logo {
    text-align: center;
    font-size: 42px;
    margin-bottom: 10px;
}

h2 {
    text-align: center;
    color: #087f8c;
    margin-bottom: 8px;
}

.subtitle {
    text-align: center;
    color: #777;
    font-size: 14px;
    margin-bottom: 30px;
}

label {
    display: block;
    margin-bottom: 8px;
    color: #333;
    font-weight: bold;
}

input {
    width: 100%;
    padding: 12px;
    border: 1px solid #ccc;
    border-radius: 7px;
    margin-bottom: 20px;
    font-size: 14px;
}

input:focus {
    outline: none;
    border-color: #087f8c;
}

button {
    width: 100%;
    padding: 13px;
    background: #087f8c;
    color: white;
    border: none;
    border-radius: 7px;
    font-size: 16px;
    cursor: pointer;
    font-weight: bold;
}

button:hover {
    background: #05636d;
}

.error {
    color: #d32f2f;
    text-align: center;
    margin-bottom: 15px;
    font-size: 14px;
}

.footer {
    text-align: center;
    color: #888;
    font-size: 12px;
    margin-top: 25px;
}

</style>

</head>

<body>

<div class="login-container">

    <div class="logo">💉</div>

    <h2>VMS Hospital Login</h2>

    <p class="subtitle">
        Vaccination Management System
    </p>

    <?php if (!empty($message)) { ?>

        <p class="error">
            <?php echo htmlspecialchars($message); ?>
        </p>

    <?php } ?>

    <form method="POST">

        <label>Email Address</label>

        <input
            type="email"
            name="email"
            placeholder="Enter your email"
            required
        >

        <label>Password</label>

        <input
            type="password"
            name="password"
            placeholder="Enter your password"
            required
        >

        <button type="submit">Login</button>

    </form>

    <div class="footer">
        © 2026 Vaccination Management System
    </div>

</div>

</body>
</html>
