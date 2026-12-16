
<?php
session_start();
require_once "db_connect.php";

if (!isset($_SESSION['hospital_id'])) {
    header("Location: hospital_login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

$hospital_id = (int)$_SESSION['hospital_id'];

$stmt = mysqli_prepare($conn, "SELECT * FROM HOSPITAL WHERE hospital_id = ?");
mysqli_stmt_bind_param($stmt, "i", $hospital_id);
mysqli_stmt_execute($stmt);
$hospital = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$hospital || $hospital['status'] !== 'Active') {
    $_SESSION = [];
    session_destroy();
    header("Location: hospital_login.php");
    exit();
}

$_SESSION['hospital_name'] = $hospital['hospital_name'];

$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM HOSPITAL_VACCINE WHERE hospital_id = ?");
mysqli_stmt_bind_param($stmt, "i", $hospital_id);
mysqli_stmt_execute($stmt);
$stock_count = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['total'];
mysqli_stmt_close($stmt);

$stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS total FROM APPOINTMENT WHERE hospital_id = ?");
mysqli_stmt_bind_param($stmt, "i", $hospital_id);
mysqli_stmt_execute($stmt);
$appointment_count = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['total'];
mysqli_stmt_close($stmt);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Hospital Dashboard | VMS</title>
<style>
*{margin:0;padding:0;box-sizing:border-box;font-family:Arial,sans-serif}
body{background:#f3f7fb;color:#263445}
.navbar{background:linear-gradient(135deg,#087f8c,#075b9a);padding:20px 6%;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:15px;color:white}
.brand{font-size:22px;font-weight:bold}
.nav-right{display:flex;align-items:center;gap:15px}
.logout{background:#e74c3c;color:white;text-decoration:none;padding:10px 17px;border-radius:7px;font-weight:bold}
.container{width:90%;max-width:1150px;margin:40px auto}
.welcome{margin-bottom:28px}
.welcome h1{color:#075b7a;font-size:29px;margin-bottom:10px}
.welcome p{color:#758394;line-height:1.6}
.cards{display:grid;grid-template-columns:repeat(2,1fr);gap:22px;margin-bottom:30px}
.card{background:white;padding:25px;border-radius:14px;box-shadow:0 5px 22px rgba(30,60,90,.07);border:1px solid #e8eef4}
.card h3{color:#718096;font-size:14px;margin-bottom:13px}
.number{font-size:32px;color:#087f8c;font-weight:bold}
.actions{display:grid;grid-template-columns:repeat(2,1fr);gap:22px}
.action-card{background:white;padding:28px;border-radius:14px;box-shadow:0 5px 22px rgba(30,60,90,.07);text-align:center}
.action-icon{font-size:38px;margin-bottom:15px}
.action-card h2{color:#075b7a;font-size:20px;margin-bottom:10px}
.action-card p{color:#758394;font-size:14px;line-height:1.6;margin-bottom:20px}
.action-btn{display:inline-block;background:#087f8c;color:white;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:bold}
.action-btn:hover{background:#05636d}
.footer{text-align:center;color:#98a2b3;padding:35px 10px;font-size:13px}
@media(max-width:650px){.container{margin:25px auto}.cards,.actions{grid-template-columns:1fr}.welcome h1{font-size:24px}.nav-right{width:100%;justify-content:space-between}.brand{font-size:19px}}
</style>
</head>
<body>

<header class="navbar">
    <div class="brand">💉 VMS | Hospital Portal</div>
    <div class="nav-right">
        <span>Welcome, <?php echo htmlspecialchars($hospital['hospital_name']); ?></span>
        <a href="hospital_logout.php" class="logout">Logout</a>
    </div>
</header>

<main class="container">
    <section class="welcome">
        <h1>Hospital Dashboard</h1>
        <p>Manage your hospital's vaccine stock and vaccination appointments.</p>
    </section>

    <section class="cards">
        <div class="card">
            <h3>Vaccine Stock Entries</h3>
            <div class="number"><?php echo (int)$stock_count; ?></div>
        </div>
        <div class="card">
            <h3>Total Appointments</h3>
            <div class="number"><?php echo (int)$appointment_count; ?></div>
        </div>
    </section>

    <section class="actions">
        <div class="action-card">
            <div class="action-icon">💉</div>
            <h2>Manage Vaccine Stock</h2>
            <p>View vaccine stock, update quantities and manage availability.</p>
            <a href="manage_vaccine_stock.php" class="action-btn">Manage Stock</a>
        </div>

        <div class="action-card">
            <div class="action-icon">📅</div>
            <h2>Manage Appointments</h2>
            <p>View appointments booked at your hospital and vaccination details.</p>
            <a href="manage_appointments.php" class="action-btn">View Appointments</a>
        </div>
    </section>
</main>

<footer class="footer">
    © 2026 Vaccination Management System | Hospital Portal
</footer>

</body>
</html>
