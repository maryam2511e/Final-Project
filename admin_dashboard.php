
<?php
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

include "db_connect.php";

$admin_id = $_SESSION['admin_id'];

$stmt = mysqli_prepare($conn, "SELECT full_name FROM ADMIN WHERE admin_id = ?");
mysqli_stmt_bind_param($stmt, "i", $admin_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$admin = mysqli_fetch_assoc($result);

function getCount($conn, $table) {
    $allowed_tables = [
        "PARENT", "CHILD", "HOSPITAL",
        "VACCINE", "APPOINTMENT", "VACCINATION_RECORD"
    ];

    if (!in_array($table, $allowed_tables)) {
        return 0;
    }

    $result = mysqli_query($conn, "SELECT COUNT(*) AS total FROM `$table`");

    if ($result) {
        $row = mysqli_fetch_assoc($result);
        return (int)$row['total'];
    }

    return 0;
}

$parent_count = getCount($conn, "PARENT");
$child_count = getCount($conn, "CHILD");
$hospital_count = getCount($conn, "HOSPITAL");
$vaccine_count = getCount($conn, "VACCINE");
$appointment_count = getCount($conn, "APPOINTMENT");
$record_count = getCount($conn, "VACCINATION_RECORD");

$pending_count = 0;
$pending_result = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS total FROM APPOINTMENT WHERE status = 'Pending'"
);

if ($pending_result) {
    $pending_row = mysqli_fetch_assoc($pending_result);
    $pending_count = (int)$pending_row['total'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard - VMS</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #f1f5f9;
    min-height: 100vh;
}

.navbar {
    background: #087f8c;
    color: white;
    padding: 18px 35px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.navbar h2 {
    font-size: 23px;
}

.logout-btn {
    background: white;
    color: #087f8c;
    text-decoration: none;
    padding: 10px 18px;
    border-radius: 6px;
    font-weight: bold;
}

.logout-btn:hover {
    background: #e0f2f1;
}

.container {
    max-width: 1100px;
    margin: 40px auto;
    padding: 0 20px;
}

.welcome {
    margin-bottom: 30px;
}

.welcome h1 {
    color: #164e63;
    margin-bottom: 8px;
}

.welcome p {
    color: #64748b;
}

.dashboard-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 22px;
}

.card {
    display: block;
    background: white;
    padding: 28px;
    border-radius: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.07);
    border-left: 5px solid #087f8c;
    text-decoration: none;
    transition: 0.3s;
}

.card:hover {
    transform: translateY(-5px);
    box-shadow: 0 6px 18px rgba(0,0,0,0.12);
}

.card h3 {
    color: #475569;
    font-size: 17px;
    margin-bottom: 15px;
}

.card .number {
    color: #087f8c;
    font-size: 34px;
    font-weight: bold;
}

.card p {
    color: #087f8c;
    margin-top: 12px;
    font-weight: bold;
}

.pending-card {
    border-left-color: #e59b18;
}

.pending-card .number,
.pending-card p {
    color: #c47b08;
}

footer {
    text-align: center;
    color: #64748b;
    padding: 30px;
    margin-top: 30px;
}

@media (max-width: 750px) {
    .dashboard-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .navbar {
        padding: 15px;
    }
}

@media (max-width: 480px) {
    .dashboard-grid {
        grid-template-columns: 1fr;
    }

    .navbar h2 {
        font-size: 18px;
    }
}
</style>
</head>

<body>

<div class="navbar">
    <h2>Vaccination Management System</h2>
    <a href="admin_logout.php" class="logout-btn">Logout</a>
</div>

<div class="container">

    <div class="welcome">
        <h1>
            Welcome,
            <?php echo htmlspecialchars($admin['full_name'] ?? 'Admin'); ?>!
        </h1>
        <p>Admin Dashboard - Manage your vaccination system.</p>
    </div>

    <div class="dashboard-grid">

        <a href="manage_parents.php" class="card">
            <h3>Total Parents</h3>
            <div class="number"><?php echo $parent_count; ?></div>
            <p>View Parents →</p>
        </a>

        <a href="manage_children.php" class="card">
            <h3>Total Children</h3>
            <div class="number"><?php echo $child_count; ?></div>
            <p>View Children →</p>
        </a>

        <a href="manage_hospitals.php" class="card">
            <h3>Total Hospitals</h3>
            <div class="number"><?php echo $hospital_count; ?></div>
            <p>View Hospitals →</p>
        </a>

        <a href="manage_vaccines.php" class="card">
            <h3>Total Vaccines</h3>
            <div class="number"><?php echo $vaccine_count; ?></div>
            <p>View Vaccines →</p>
        </a>

        <a href="admin_manage_appointments.php" class="card">
            <h3>Total Appointments</h3>
            <div class="number"><?php echo $appointment_count; ?></div>
            <p>View All Appointments →</p>
        </a>

        <a href="admin_manage_appointments.php" class="card pending-card">
            <h3>Pending Requests</h3>
            <div class="number"><?php echo $pending_count; ?></div>
            <p>Approve / Reject Requests →</p>
        </a>

        <a href="manage_vaccination_records.php" class="card">
            <h3>Vaccination Records</h3>
            <div class="number"><?php echo $record_count; ?></div>
            <p>View Records →</p>
        </a>

    </div>

</div>

<footer>
    Vaccination Management System &copy; 2026
</footer>

</body>
</html>
