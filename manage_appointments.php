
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
$message = "";
$message_type = "success";

// Verify hospital status
$stmt = mysqli_prepare($conn, "SELECT status FROM HOSPITAL WHERE hospital_id = ?");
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

// Find a valid completed/vaccinated value from record status ENUM
$record_status_options = [];
$column_result = mysqli_query($conn, "SHOW COLUMNS FROM VACCINATION_RECORD LIKE 'status'");
$column = $column_result ? mysqli_fetch_assoc($column_result) : null;

if ($column && preg_match("/^enum\\((.*)\\)$/i", $column['Type'], $matches)) {
    preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $matches[1], $enum_matches);
    $record_status_options = $enum_matches[1];
}

$completed_status = null;

foreach ($record_status_options as $option) {
    if (preg_match('/vaccinat|complet|done/i', $option)) {
        $completed_status = $option;
        break;
    }
}

// Confirm vaccination
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['confirm_record'])) {

    $appointment_id = filter_input(INPUT_POST, 'appointment_id', FILTER_VALIDATE_INT);

    if (!$appointment_id) {
        $message = "Invalid appointment.";
        $message_type = "error";

    } elseif ($completed_status === null) {
        $message = "Your VACCINATION_RECORD status ENUM does not contain a Vaccinated or Completed value. Please check the database status options.";
        $message_type = "error";

    } else {

        mysqli_begin_transaction($conn);

        try {
            // Get the appointment and its linked record for this hospital
            $stmt = mysqli_prepare(
                $conn,
                "SELECT A.appointment_id, A.child_id, A.dose_id,
                        R.record_id, R.status AS record_status,
                        D.vaccine_id
                 FROM APPOINTMENT A
                 INNER JOIN VACCINATION_RECORD R
                    ON R.appointment_id = A.appointment_id
                 INNER JOIN VACCINE_DOSE D
                    ON D.dose_id = A.dose_id
                 WHERE A.appointment_id = ?
                   AND A.hospital_id = ?
                   AND R.child_id = A.child_id
                 FOR UPDATE"
            );

            mysqli_stmt_bind_param($stmt, "ii", $appointment_id, $hospital_id);
            mysqli_stmt_execute($stmt);
            $record = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$record) {
                throw new Exception("No linked vaccination record was found for this appointment.");
            }

            if ($record['record_status'] === $completed_status) {
                throw new Exception("This vaccination has already been confirmed.");
            }

            // Decrease stock only when available
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE HOSPITAL_VACCINE
                 SET stock_quantity = stock_quantity - 1,
                     updated_at = NOW()
                 WHERE hospital_id = ?
                   AND vaccine_id = ?
                   AND stock_quantity > 0"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "ii",
                $hospital_id,
                $record['vaccine_id']
            );

            mysqli_stmt_execute($stmt);
            $stock_updated = mysqli_stmt_affected_rows($stmt);
            mysqli_stmt_close($stmt);

            if ($stock_updated !== 1) {
                throw new Exception("Vaccine stock is unavailable. Please update stock before confirming.");
            }

            // Update the vaccination record
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE VACCINATION_RECORD
                 SET status = ?,
                     vaccinated_date = CURDATE(),
                     hospital_id = ?,
                     confirmed_by_hospital = ?
                 WHERE record_id = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "siii",
                $completed_status,
                $hospital_id,
                $hospital_id,
                $record['record_id']
            );

            if (!mysqli_stmt_execute($stmt) || mysqli_stmt_affected_rows($stmt) !== 1) {
                throw new Exception("Could not update vaccination record.");
            }

            mysqli_stmt_close($stmt);

            mysqli_commit($conn);

            $message = "Vaccination confirmed successfully and vaccine stock updated!";

        } catch (Exception $e) {
            mysqli_rollback($conn);
            $message = $e->getMessage();
            $message_type = "error";
        }
    }
}

// Fetch appointments belonging to this hospital
$sql = "
    SELECT
        A.appointment_id,
        A.status AS appointment_status,
        A.remarks,
        A.requested_at,
        C.child_name,
        D.dose_name,
        D.dose_number,
        V.vaccine_name,
        T.slot_date,
        T.start_time,
        T.end_time,
        R.status AS record_status,
        R.due_date,
        R.vaccinated_date,
        R.record_id
    FROM APPOINTMENT A
    INNER JOIN CHILD C ON A.child_id = C.child_id
    INNER JOIN VACCINE_DOSE D ON A.dose_id = D.dose_id
    INNER JOIN VACCINE V ON D.vaccine_id = V.vaccine_id
    LEFT JOIN TIME_SLOT T ON A.slot_id = T.slot_id
    LEFT JOIN VACCINATION_RECORD R ON R.appointment_id = A.appointment_id
    WHERE A.hospital_id = ?
    ORDER BY A.requested_at DESC
";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "i", $hospital_id);
mysqli_stmt_execute($stmt);
$appointments = mysqli_stmt_get_result($stmt);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Appointments | VMS</title>
<style>
*{margin:0;padding:0;box-sizing:border-box;font-family:Arial,sans-serif}
body{background:#f3f7fb;color:#263445}
.navbar{background:linear-gradient(135deg,#087f8c,#075b9a);padding:19px 6%;color:white;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
.navbar h2{font-size:21px}
.navbar a{color:white;text-decoration:none;background:rgba(255,255,255,.17);padding:10px 15px;border-radius:7px}
.container{width:94%;max-width:1200px;margin:35px auto}
.heading{margin-bottom:23px}
.heading h1{color:#075b7a;margin-bottom:8px}
.heading p{color:#758394;line-height:1.5}
.message{padding:13px;border-radius:8px;margin-bottom:18px;line-height:1.5}
.success{background:#e0f7e9;color:#187443}
.error{background:#ffeded;color:#b42318}
.table-wrap{background:white;padding:20px;border-radius:13px;box-shadow:0 5px 22px rgba(30,60,90,.07);overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:1050px}
th{background:#eaf5f7;color:#075b7a;text-align:left;padding:14px;font-size:13px}
td{padding:14px;border-bottom:1px solid #edf0f4;font-size:13px;line-height:1.5}
.status{display:inline-block;padding:5px 10px;border-radius:20px;background:#edf2f7;color:#344054;font-size:12px}
button{padding:9px 12px;background:#087f8c;color:white;border:0;border-radius:6px;cursor:pointer;font-weight:bold}
button:hover{background:#05636d}
button:disabled{background:#aab4bd;cursor:not-allowed}
.back{display:inline-block;margin-top:22px;color:#087f8c;text-decoration:none;font-weight:bold}
.small{color:#7b8794;font-size:12px}
</style>
</head>

<body>

<header class="navbar">
    <h2>📅 VMS | Manage Appointments</h2>
    <a href="hospital_dashboard.php">← Dashboard</a>
</header>

<main class="container">

    <div class="heading">
        <h1>Hospital Appointments</h1>
        <p>View appointments booked at your hospital and confirm vaccinations after they are administered.</p>
    </div>

    <?php if ($message !== "") { ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php } ?>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Appointment ID</th>
                    <th>Child Name</th>
                    <th>Vaccine</th>
                    <th>Dose</th>
                    <th>Appointment Date</th>
                    <th>Time Slot</th>
                    <th>Appointment Status</th>
                    <th>Vaccination Record</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>

            <?php if (mysqli_num_rows($appointments) > 0) { ?>

                <?php while ($row = mysqli_fetch_assoc($appointments)) { ?>

                    <tr>
                        <td>#<?php echo (int)$row['appointment_id']; ?></td>

                        <td><?php echo htmlspecialchars($row['child_name']); ?></td>

                        <td><?php echo htmlspecialchars($row['vaccine_name']); ?></td>

                        <td>
                            <?php echo htmlspecialchars($row['dose_name']); ?>
                            <br>
                            <span class="small">Dose <?php echo (int)$row['dose_number']; ?></span>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($row['slot_date'] ?? 'Not assigned'); ?>
                        </td>

                        <td>
                            <?php
                            if ($row['start_time'] && $row['end_time']) {
                                echo htmlspecialchars($row['start_time'] . ' - ' . $row['end_time']);
                            } else {
                                echo 'Not assigned';
                            }
                            ?>
                        </td>

                        <td>
                            <span class="status">
                                <?php echo htmlspecialchars($row['appointment_status']); ?>
                            </span>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($row['record_status'] ?? 'No linked record'); ?>
                            <?php if (!empty($row['vaccinated_date'])) { ?>
                                <br><span class="small">
                                    Date: <?php echo htmlspecialchars($row['vaccinated_date']); ?>
                                </span>
                            <?php } ?>
                        </td>

                        <td>
                            <?php if ($row['record_id'] && $completed_status !== null
                                && $row['record_status'] !== $completed_status) { ?>

                                <form method="POST"
                                      onsubmit="return confirm('Confirm that this vaccination has actually been administered?');">
                                    <input type="hidden" name="appointment_id"
                                           value="<?php echo (int)$row['appointment_id']; ?>">
                                    <button type="submit" name="confirm_record">
                                        Confirm Vaccination
                                    </button>
                                </form>

                            <?php } elseif ($row['record_id'] && $row['record_status'] === $completed_status) { ?>

                                <span class="status">Confirmed</span>

                            <?php } else { ?>

                                <span class="small">No linked record</span>

                            <?php } ?>
                        </td>
                    </tr>

                <?php } ?>

            <?php } else { ?>

                <tr>
                    <td colspan="9">No appointments found for this hospital.</td>
                </tr>

            <?php } ?>

            </tbody>
        </table>
    </div>

    <a href="hospital_dashboard.php" class="back">← Back to Dashboard</a>

</main>

</body>
</html>

<?php mysqli_stmt_close($stmt); ?>
