
<?php
session_start();

// Disable browser cache
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

// Check parent login session
if (
    !isset($_SESSION['parent_id']) ||
    empty($_SESSION['parent_id'])
) {
    $_SESSION = array();
    header("Location: parent_login.php");
    exit();
}

include "db_connect.php";

$parent_id = (int) $_SESSION['parent_id'];

$parent_name = $_SESSION['parent_name'] ?? "Parent";
$parent_email = $_SESSION['parent_email'] ?? "";

// Fetch parent's children
$stmt = mysqli_prepare($conn,
    "SELECT child_id, child_name, date_of_birth, gender, birth_cert_no
     FROM CHILD
     WHERE parent_id = ?
     ORDER BY child_id DESC");

if (!$stmt) {
    die("Database query failed.");
}

mysqli_stmt_bind_param($stmt, "i", $parent_id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);


// FETCH UPCOMING VACCINATIONS
$vaccine_stmt = mysqli_prepare($conn, "
    SELECT
        vr.record_id,
        vr.due_date,
        vr.status,
        c.child_name,
        v.vaccine_name,
        vd.dose_name
    FROM VACCINATION_RECORD vr
    INNER JOIN CHILD c
        ON vr.child_id = c.child_id
    INNER JOIN VACCINE_DOSE vd
        ON vr.dose_id = vd.dose_id
    INNER JOIN VACCINE v
        ON vd.vaccine_id = v.vaccine_id
    WHERE c.parent_id = ?
      AND vr.status = 'Pending'
      AND vr.due_date IS NOT NULL
      AND vr.due_date >= CURDATE()
    ORDER BY vr.due_date ASC
");

if (!$vaccine_stmt) {
    die("Vaccination notification query failed.");
}

mysqli_stmt_bind_param($vaccine_stmt, "i", $parent_id);
mysqli_stmt_execute($vaccine_stmt);

$vaccine_result = mysqli_stmt_get_result($vaccine_stmt);


// FETCH PARENT'S APPOINTMENTS
$appointment_stmt = mysqli_prepare($conn, "
    SELECT
        a.appointment_id,
        a.status,
        a.requested_at,
        c.child_name,
        h.hospital_name,
        v.vaccine_name,
        vd.dose_name,
        ts.slot_date,
        ts.start_time,
        ts.end_time
    FROM APPOINTMENT a
    INNER JOIN CHILD c
        ON a.child_id = c.child_id
    INNER JOIN HOSPITAL h
        ON a.hospital_id = h.hospital_id
    INNER JOIN VACCINE_DOSE vd
        ON a.dose_id = vd.dose_id
    INNER JOIN VACCINE v
        ON vd.vaccine_id = v.vaccine_id
    INNER JOIN TIME_SLOT ts
        ON a.slot_id = ts.slot_id
    WHERE c.parent_id = ?
    ORDER BY a.appointment_id DESC
");

if (!$appointment_stmt) {
    die("Appointment query failed.");
}

mysqli_stmt_bind_param($appointment_stmt, "i", $parent_id);
mysqli_stmt_execute($appointment_stmt);

$appointment_result = mysqli_stmt_get_result($appointment_stmt);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Parent Dashboard - VMS</title>

<!-- Back button and page cache protection -->
<script>
window.addEventListener("pageshow", function(event) {

    if (event.persisted) {
        window.location.reload();
    }

});

window.addEventListener("load", function() {

    if (window.performance &&
        window.performance.getEntriesByType("navigation")[0] &&
        window.performance.getEntriesByType("navigation")[0].type === "back_forward") {

        window.location.reload();
    }

});
</script>

<style>

* {
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    margin: 0;
    background: #f1f5f9;
}

.navbar {
    background: #087f8c;
    color: white;
    padding: 18px 30px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}

.navbar h2 {
    margin: 0;
}

.logout {
    background: #dc2626;
    color: white;
    padding: 10px 16px;
    text-decoration: none;
    border-radius: 5px;
}

.container {
    max-width: 1100px;
    margin: 35px auto;
    padding: 20px;
}

.welcome-box {
    background: white;
    padding: 25px;
    border-radius: 10px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.06);
}

h1, h2 {
    color: #164e63;
}

.table-box {
    background: white;
    padding: 20px;
    border-radius: 10px;
    overflow-x: auto;
    box-shadow: 0 3px 12px rgba(0,0,0,0.06);
}

table {
    width: 100%;
    min-width: 650px;
    border-collapse: collapse;
}

th, td {
    padding: 13px;
    text-align: left;
    border-bottom: 1px solid #e2e8f0;
}

th {
    background: #087f8c;
    color: white;
}

tr:hover {
    background: #f0fdfa;
}

.empty {
    text-align: center;
    color: #64748b;
    padding: 25px;
}

/* NEW NOTIFICATION STYLING */
.notification-section {
    margin-bottom: 25px;
}

.notification-item {
    padding: 15px;
    border: 1px solid #e2e8f0;
    border-left: 4px solid #087f8c;
    border-radius: 7px;
    margin-bottom: 12px;
    background: #ffffff;
}

.notification-item:last-child {
    margin-bottom: 0;
}

.notification-item p {
    margin: 7px 0;
    font-size: 14px;
    color: #475569;
}

.notification-item strong {
    color: #164e63;
}

.status-badge {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.status-Pending {
    background: #fef3c7;
    color: #92400e;
}

.status-Approved {
    background: #dcfce7;
    color: #166534;
}

.status-Rejected {
    background: #fee2e2;
    color: #991b1b;
}

.status-Cancelled {
    background: #e2e8f0;
    color: #475569;
}

.notification-empty {
    background: #f8fafc;
    padding: 16px;
    text-align: center;
    border-radius: 7px;
    color: #64748b;
    font-size: 14px;
}

.section-subtitle {
    color: #64748b;
    font-size: 13px;
    margin-top: -10px;
    margin-bottom: 18px;
}

</style>

</head>

<body>

<div class="navbar">

<h2>Vaccination Management System</h2>

<a href="parent_logout.php" class="logout">
Logout
</a>

</div>

<div class="container">

<!-- WELCOME SECTION -->
<div class="welcome-box">

<h1>
Welcome, <?php echo htmlspecialchars($parent_name); ?>!
</h1>

<p>
Email:
<?php echo htmlspecialchars($parent_email); ?>
</p>

</div>


<!-- UPCOMING VACCINATION NOTIFICATIONS -->
<div class="table-box notification-section">

<h2>Upcoming Vaccination Notifications</h2>

<p class="section-subtitle">
Your children's upcoming pending vaccinations.
</p>

<?php if (mysqli_num_rows($vaccine_result) > 0): ?>

    <?php while ($vaccine = mysqli_fetch_assoc($vaccine_result)): ?>

        <div class="notification-item">

            <p>
                <strong>Child:</strong>
                <?php echo htmlspecialchars($vaccine['child_name']); ?>
            </p>

            <p>
                <strong>Vaccine:</strong>
                <?php echo htmlspecialchars($vaccine['vaccine_name']); ?>
            </p>

            <p>
                <strong>Dose:</strong>
                <?php echo htmlspecialchars($vaccine['dose_name']); ?>
            </p>

            <p>
                <strong>Due Date:</strong>
                <?php echo htmlspecialchars(date("d M Y", strtotime($vaccine['due_date']))); ?>
            </p>

            <p>
                <strong>Status:</strong>
                <span class="status-badge status-Pending">
                    Pending
                </span>
            </p>

        </div>

    <?php endwhile; ?>

<?php else: ?>

    <div class="notification-empty">
        No upcoming pending vaccinations found.
    </div>

<?php endif; ?>

</div>


<!-- APPOINTMENT STATUS SECTION -->
<div class="table-box notification-section">

<h2>My Appointment Booking Status</h2>

<p class="section-subtitle">
Check the latest status of your appointment requests.
</p>

<?php if (mysqli_num_rows($appointment_result) > 0): ?>

    <?php while ($appointment = mysqli_fetch_assoc($appointment_result)): ?>

        <?php
        $status_class = preg_replace(
            '/[^a-zA-Z0-9_-]/',
            '',
            $appointment['status']
        );
        ?>

        <div class="notification-item">

            <p>
                <strong>Appointment ID:</strong>
                <?php echo (int)$appointment['appointment_id']; ?>
            </p>

            <p>
                <strong>Child:</strong>
                <?php echo htmlspecialchars($appointment['child_name']); ?>
            </p>

            <p>
                <strong>Hospital:</strong>
                <?php echo htmlspecialchars($appointment['hospital_name']); ?>
            </p>

            <p>
                <strong>Vaccine:</strong>
                <?php echo htmlspecialchars($appointment['vaccine_name']); ?>
            </p>

            <p>
                <strong>Dose:</strong>
                <?php echo htmlspecialchars($appointment['dose_name']); ?>
            </p>

            <p>
                <strong>Appointment Date:</strong>
                <?php echo htmlspecialchars(date("d M Y", strtotime($appointment['slot_date']))); ?>
            </p>

            <p>
                <strong>Time:</strong>
                <?php
                echo htmlspecialchars(
                    date("h:i A", strtotime($appointment['start_time'])) .
                    " - " .
                    date("h:i A", strtotime($appointment['end_time']))
                );
                ?>
            </p>

            <p>
                <strong>Booking Status:</strong>

                <span class="status-badge status-<?php echo htmlspecialchars($status_class); ?>">
                    <?php echo htmlspecialchars($appointment['status']); ?>
                </span>
            </p>

        </div>

    <?php endwhile; ?>

<?php else: ?>

    <div class="notification-empty">
        You have not submitted any appointment requests yet.
    </div>

<?php endif; ?>

</div>


<!-- REGISTERED CHILDREN SECTION -->
<div class="table-box">

<h2>My Registered Children</h2>

<table>

<tr>
<th>Child ID</th>
<th>Child Name</th>
<th>Date of Birth</th>
<th>Gender</th>
<th>Birth Certificate No.</th>
</tr>

<?php if (mysqli_num_rows($result) > 0): ?>

    <?php while ($child = mysqli_fetch_assoc($result)): ?>

        <tr>

        <td>
        <?php echo (int)$child['child_id']; ?>
        </td>

        <td>
        <?php echo htmlspecialchars($child['child_name']); ?>
        </td>

        <td>
        <?php echo htmlspecialchars($child['date_of_birth']); ?>
        </td>

        <td>
        <?php echo htmlspecialchars($child['gender']); ?>
        </td>

        <td>
        <?php echo htmlspecialchars($child['birth_cert_no']); ?>
        </td>

        </tr>

    <?php endwhile; ?>

<?php else: ?>

    <tr>
    <td colspan="5" class="empty">
    No children registered yet.
    </td>
    </tr>

<?php endif; ?>

</table>

</div>

</div>

</body>
</html>

<?php
mysqli_stmt_close($stmt);
mysqli_stmt_close($vaccine_stmt);
mysqli_stmt_close($appointment_stmt);

mysqli_close($conn);
?>
