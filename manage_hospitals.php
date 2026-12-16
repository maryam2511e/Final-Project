
<?php
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

include "db_connect.php";

$query = "SELECT hospital_id, hospital_name, address, city,
                 location, phone, email, status
          FROM HOSPITAL
          ORDER BY hospital_id DESC";

$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Hospitals - VMS</title>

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
            max-width: 1200px;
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
            padding: 5px 10px;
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

    <h1>Manage Hospitals</h1>
    <p>View all registered hospitals and their information.</p>

    <a href="admin_dashboard.php" class="back">
        Back to Dashboard
    </a>

    <div class="table-box">

        <table>
            <tr>
                <th>ID</th>
                <th>Hospital Name</th>
                <th>Address</th>
                <th>City</th>
                <th>Location</th>
                <th>Phone</th>
                <th>Email</th>
                <th>Status</th>
            </tr>

            <?php if ($result && mysqli_num_rows($result) > 0): ?>

                <?php while ($hospital = mysqli_fetch_assoc($result)): ?>

                    <tr>
                        <td><?php echo htmlspecialchars($hospital['hospital_id']); ?></td>
                        <td><?php echo htmlspecialchars($hospital['hospital_name']); ?></td>
                        <td><?php echo htmlspecialchars($hospital['address']); ?></td>
                        <td><?php echo htmlspecialchars($hospital['city']); ?></td>
                        <td><?php echo htmlspecialchars($hospital['location'] ?? 'N/A'); ?></td>
                        <td><?php echo htmlspecialchars($hospital['phone']); ?></td>
                        <td><?php echo htmlspecialchars($hospital['email']); ?></td>
                        <td>
                            <span class="status">
                                <?php echo htmlspecialchars($hospital['status']); ?>
                            </span>
                        </td>
                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="8" class="empty">
                        No hospitals registered yet.
                    </td>
                </tr>

            <?php endif; ?>

        </table>

    </div>

</div>

</body>
</html>
