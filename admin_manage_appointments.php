
<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

include "db_connect.php";

$error = "";
$success = "";

$admin_id = (int)$_SESSION['admin_id'];

// APPROVE / REJECT APPOINTMENT
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['appointment_action'])) {

    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    $action = $_POST['appointment_action'];

    if ($appointment_id <= 0 || !in_array($action, ['Approved', 'Rejected'], true)) {
        $error = "Invalid appointment request.";
    } else {

        $stmt = mysqli_prepare($conn,
            "UPDATE APPOINTMENT
             SET status = ?, approved_by = ?
             WHERE appointment_id = ? AND status = 'Pending'");

        mysqli_stmt_bind_param(
            $stmt,
            "sii",
            $action,
            $admin_id,
            $appointment_id
        );

        if (mysqli_stmt_execute($stmt)) {
            if (mysqli_stmt_affected_rows($stmt) > 0) {
                $success = "Appointment successfully " . strtolower($action) . "!";
            } else {
                $error = "Appointment update nahi hui. Ho sakta hai ye pehle hi process ho chuki ho.";
            }
        } else {
            $error = "Appointment update karte waqt error aa gaya.";
        }

        mysqli_stmt_close($stmt);
    }
}

// GET APPOINTMENTS
$sql = "
SELECT
    a.appointment_id,
    a.status,
    a.requested_at,
    a.remarks,

    c.child_name,
    c.date_of_birth,

    p.full_name AS parent_name,
    p.phone AS parent_phone,

    h.hospital_name,

    v.vaccine_name,
    vd.dose_name,
    vd.dose_number,

    ts.slot_date,
    ts.start_time,
    ts.end_time

FROM APPOINTMENT a

INNER JOIN CHILD c
    ON a.child_id = c.child_id

INNER JOIN PARENT p
    ON c.parent_id = p.parent_id

INNER JOIN HOSPITAL h
    ON a.hospital_id = h.hospital_id

INNER JOIN VACCINE_DOSE vd
    ON a.dose_id = vd.dose_id

INNER JOIN VACCINE v
    ON vd.vaccine_id = v.vaccine_id

INNER JOIN TIME_SLOT ts
    ON a.slot_id = ts.slot_id

ORDER BY
    CASE
        WHEN a.status = 'Pending' THEN 1
        ELSE 2
    END,
    a.appointment_id DESC
";

$result = mysqli_query($conn, $sql);

if (!$result) {
    $error = "Appointments load nahi ho sake: " . mysqli_error($conn);
}

// COUNTS
$count_result = mysqli_query($conn, "
    SELECT
        COUNT(*) AS total,
        SUM(status = 'Pending') AS pending,
        SUM(status = 'Approved') AS approved,
        SUM(status = 'Rejected') AS rejected
    FROM APPOINTMENT
");

$counts = mysqli_fetch_assoc($count_result);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manage Appointments | VMS</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f1f5f9;
    color: #334155;
}

.navbar {
    background: #087f8c;
    color: white;
    padding: 17px 5%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.12);
}

.navbar h2 {
    margin: 0;
    font-size: 21px;
}

.navbar a {
    color: white;
    text-decoration: none;
    background: rgba(255,255,255,0.16);
    padding: 9px 16px;
    border-radius: 6px;
    font-size: 14px;
    font-weight: bold;
}

.navbar a:hover {
    background: rgba(255,255,255,0.28);
}

.container {
    max-width: 1250px;
    margin: 30px auto;
    padding: 0 20px;
}

.heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 22px;
}

.heading h1 {
    color: #087f8c;
    margin: 0;
    font-size: 28px;
}

.back-btn {
    background: #087f8c;
    color: white;
    text-decoration: none;
    padding: 10px 16px;
    border-radius: 6px;
    font-weight: bold;
    font-size: 14px;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.06);
    border: 1px solid #e2e8f0;
}

.stat-card h3 {
    margin: 0 0 10px;
    color: #64748b;
    font-size: 14px;
}

.stat-card p {
    margin: 0;
    font-size: 27px;
    font-weight: bold;
    color: #087f8c;
}

.table-box {
    background: white;
    padding: 23px;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.07);
    border: 1px solid #e2e8f0;
}

.table-box h2 {
    color: #087f8c;
    margin-top: 0;
    margin-bottom: 20px;
    font-size: 21px;
}

.message {
    padding: 13px 16px;
    border-radius: 7px;
    margin-bottom: 18px;
}

.error {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fecaca;
}

.success {
    background: #dcfce7;
    color: #166534;
    border: 1px solid #bbf7d0;
}

.table-scroll {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 1250px;
    border-collapse: collapse;
}

th, td {
    padding: 13px 12px;
    border: 1px solid #e2e8f0;
    text-align: left;
    font-size: 13px;
}

th {
    background: #087f8c;
    color: white;
}

tr:nth-child(even) {
    background: #f8fafc;
}

tr:hover {
    background: #eaf6f7;
}

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.Pending {
    background: #fef3c7;
    color: #92400e;
}

.Approved {
    background: #dcfce7;
    color: #166534;
}

.Rejected {
    background: #fee2e2;
    color: #991b1b;
}

.Cancelled {
    background: #e2e8f0;
    color: #475569;
}

.action-form {
    display: inline-block;
    margin: 2px;
}

button {
    border: none;
    padding: 9px 12px;
    border-radius: 5px;
    color: white;
    font-weight: bold;
    cursor: pointer;
    font-size: 12px;
}

.approve {
    background: #16a34a;
}

.reject {
    background: #dc2626;
}

.approve:hover {
    background: #15803d;
}

.reject:hover {
    background: #b91c1c;
}

.no-data {
    text-align: center;
    padding: 25px;
    color: #64748b;
}

@media(max-width: 800px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 500px) {
    .stats {
        grid-template-columns: 1fr;
    }

    .container {
        padding: 0 12px;
    }

    .table-box {
        padding: 15px;
    }

    .heading h1 {
        font-size: 23px;
    }
}
</style>
</head>

<body>

<div class="navbar">
    <h2>💉 Vaccination Management System</h2>
    <a href="admin_logout.php">Logout</a>
</div>

<div class="container">

    <div class="heading">
        <h1>Manage Appointments</h1>
        <a href="admin_dashboard.php" class="back-btn">
            ← Back to Dashboard
        </a>
    </div>

    <?php if ($error != ""): ?>
        <div class="message error">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <?php if ($success != ""): ?>
        <div class="message success">
            <?php echo htmlspecialchars($success); ?>
        </div>
    <?php endif; ?>

    <div class="stats">

        <div class="stat-card">
            <h3>Total Appointments</h3>
            <p><?php echo (int)$counts['total']; ?></p>
        </div>

        <div class="stat-card">
            <h3>Pending Requests</h3>
            <p><?php echo (int)$counts['pending']; ?></p>
        </div>

        <div class="stat-card">
            <h3>Approved</h3>
            <p><?php echo (int)$counts['approved']; ?></p>
        </div>

        <div class="stat-card">
            <h3>Rejected</h3>
            <p><?php echo (int)$counts['rejected']; ?></p>
        </div>

    </div>

    <div class="table-box">

        <h2>All Appointment Requests</h2>

        <div class="table-scroll">

            <table>

                <tr>
                    <th>ID</th>
                    <th>Parent</th>
                    <th>Phone</th>
                    <th>Child</th>
                    <th>Date of Birth</th>
                    <th>Hospital</th>
                    <th>Vaccine</th>
                    <th>Dose</th>
                    <th>Appointment Date</th>
                    <th>Time</th>
                    <th>Status</th>
                    <th>Requested At</th>
                    <th>Action</th>
                </tr>

                <?php if ($result && mysqli_num_rows($result) > 0): ?>

                    <?php while ($row = mysqli_fetch_assoc($result)): ?>

                        <tr>

                            <td>
                                <?php echo (int)$row['appointment_id']; ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($row['parent_name']); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($row['parent_phone']); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($row['child_name']); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($row['date_of_birth']); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($row['hospital_name']); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($row['vaccine_name']); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($row['dose_name']); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($row['slot_date']); ?>
                            </td>

                            <td>
                                <?php
                                echo htmlspecialchars(
                                    date("h:i A", strtotime($row['start_time'])) .
                                    " - " .
                                    date("h:i A", strtotime($row['end_time']))
                                );
                                ?>
                            </td>

                            <td>
                                <span class="status <?php echo htmlspecialchars($row['status']); ?>">
                                    <?php echo htmlspecialchars($row['status']); ?>
                                </span>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($row['requested_at']); ?>
                            </td>

                            <td>

                                <?php if ($row['status'] === 'Pending'): ?>

                                    <form method="POST" class="action-form"
                                    onsubmit="return confirm('Kya aap is appointment ko approve karna chahte hain?');">

                                        <input type="hidden" name="appointment_id"
                                        value="<?php echo (int)$row['appointment_id']; ?>">

                                        <button type="submit"
                                        name="appointment_action"
                                        value="Approved"
                                        class="approve">
                                            Approve
                                        </button>

                                    </form>

                                    <form method="POST" class="action-form"
                                    onsubmit="return confirm('Kya aap is appointment ko reject karna chahte hain?');">

                                        <input type="hidden" name="appointment_id"
                                        value="<?php echo (int)$row['appointment_id']; ?>">

                                        <button type="submit"
                                        name="appointment_action"
                                        value="Rejected"
                                        class="reject">
                                            Reject
                                        </button>

                                    </form>

                                <?php else: ?>

                                    <span>—</span>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="13" class="no-data">
                            No appointments found.
                        </td>
                    </tr>

                <?php endif; ?>

            </table>

        </div>

    </div>

</div>

</body>
</html>
