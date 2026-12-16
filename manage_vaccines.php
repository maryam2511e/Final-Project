
<?php
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

include "db_connect.php";

$query = "SELECT vaccine_id, vaccine_name, diseases_protected
          FROM VACCINE
          ORDER BY vaccine_id DESC";

$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Vaccines - VMS</title>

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
            max-width: 1000px;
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
            border-collapse: collapse;
        }

        th, td {
            padding: 15px;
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
    </style>
</head>

<body>

<div class="navbar">
    <h2>Vaccination Management System</h2>
</div>

<div class="container">

    <h1>Manage Vaccines</h1>
    <p>View all vaccines available in the vaccination system.</p>

    <a href="admin_dashboard.php" class="back">
        Back to Dashboard
    </a>

    <div class="table-box">

        <table>
            <tr>
                <th>Vaccine ID</th>
                <th>Vaccine Name</th>
                <th>Diseases Protected</th>
            </tr>

            <?php if ($result && mysqli_num_rows($result) > 0): ?>

                <?php while ($vaccine = mysqli_fetch_assoc($result)): ?>

                    <tr>
                        <td><?php echo htmlspecialchars($vaccine['vaccine_id']); ?></td>
                        <td><?php echo htmlspecialchars($vaccine['vaccine_name']); ?></td>
                        <td><?php echo htmlspecialchars($vaccine['diseases_protected']); ?></td>
                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="3" class="empty">
                        No vaccines found.
                    </td>
                </tr>

            <?php endif; ?>

        </table>

    </div>

</div>

</body>
</html>
