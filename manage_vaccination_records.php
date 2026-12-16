
<?php
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

include "db_connect.php";

$query = "SELECT
            VR.record_id,
            C.child_name,
            V.vaccine_name,
            D.dose_name,
            H.hospital_name,
            VR.due_date,
            VR.vaccinated_date,
            VR.status
          FROM VACCINATION_RECORD VR
          INNER JOIN CHILD C ON VR.child_id = C.child_id
          INNER JOIN VACCINE_DOSE D ON VR.dose_id = D.dose_id
          INNER JOIN VACCINE V ON D.vaccine_id = V.vaccine_id
          LEFT JOIN HOSPITAL H ON VR.hospital_id = H.hospital_id
          ORDER BY VR.record_id DESC";

$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Vaccination Records - VMS</title>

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
        }

        .container {
            max-width: 1250px;
            margin: 35px auto;
            padding: 20px;
        }

        h1 {
            color: #164e63;
        }

        .back {
            display: inline-block;
            background: #087f8c;
            color: white;
            padding: 10px 16px;
            text-decoration: none;
            border-radius: 5px;
            margin-bottom: 20px;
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
            min-width: 950px;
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

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 15px;
            background: #e0f2f1;
            color: #087f8c;
            font-weight: bold;
        }

        .empty {
            text-align: center;
            color: #64748b;
            padding: 25px;
        }
    </style>
</head>

<body>

<div class="navbar">
    <h2>Vaccination Management System</h2>
</div>

<div class="container">

    <h1>Vaccination Records</h1>
    <p>View children's vaccination history and status.</p>

    <a href="admin_dashboard.php" class="back">
        Back to Dashboard
    </a>

    <div class="table-box">

        <table>
            <tr>
                <th>Record ID</th>
                <th>Child Name</th>
                <th>Vaccine</th>
                <th>Dose</th>
                <th>Hospital</th>
                <th>Due Date</th>
                <th>Vaccinated Date</th>
                <th>Status</th>
            </tr>

            <?php if ($result && mysqli_num_rows($result) > 0): ?>

                <?php while ($record = mysqli_fetch_assoc($result)): ?>

                    <tr>
                        <td><?php echo htmlspecialchars($record['record_id']); ?></td>
                        <td><?php echo htmlspecialchars($record['child_name']); ?></td>
                        <td><?php echo htmlspecialchars($record['vaccine_name']); ?></td>
                        <td><?php echo htmlspecialchars($record['dose_name']); ?></td>
                        <td><?php echo htmlspecialchars($record['hospital_name'] ?? 'Not Assigned'); ?></td>
                        <td><?php echo htmlspecialchars($record['due_date']); ?></td>
                        <td><?php echo htmlspecialchars($record['vaccinated_date'] ?? 'Not Vaccinated'); ?></td>
                        <td>
                            <span class="status">
                                <?php echo htmlspecialchars($record['status']); ?>
                            </span>
                        </td>
                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="8" class="empty">
                        No vaccination records found.
                    </td>
                </tr>

            <?php endif; ?>

        </table>

    </div>

</div>

</body>
</html>
