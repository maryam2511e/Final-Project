
<?php
session_start();
require_once "db_connect.php";

if (!isset($_SESSION['hospital_id'])) {
    header("Location: hospital_login.php");
    exit();
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");

$hospital_id = (int)$_SESSION['hospital_id'];
$message = "";
$message_type = "success";

// Check hospital is active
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

// Read availability enum options from database
$availability_options = [];
$column_result = mysqli_query($conn, "SHOW COLUMNS FROM HOSPITAL_VACCINE LIKE 'availability'");
$column = $column_result ? mysqli_fetch_assoc($column_result) : null;

if ($column && preg_match("/^enum\\((.*)\\)$/i", $column['Type'], $matches)) {
    preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $matches[1], $enum_matches);
    $availability_options = $enum_matches[1];
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $vaccine_id = filter_input(INPUT_POST, 'vaccine_id', FILTER_VALIDATE_INT);
    $quantity = filter_input(INPUT_POST, 'stock_quantity', FILTER_VALIDATE_INT);
    $availability = $_POST['availability'] ?? '';

    if (!$vaccine_id || $quantity === false || $quantity === null || $quantity < 0) {
        $message = "Please enter a valid stock quantity.";
        $message_type = "error";
    } elseif (!in_array($availability, $availability_options, true)) {
        $message = "Please select a valid availability option.";
        $message_type = "error";
    } else {

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE HOSPITAL_VACCINE
             SET stock_quantity = ?, availability = ?, updated_at = NOW()
             WHERE hospital_id = ? AND vaccine_id = ?"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "isii",
            $quantity,
            $availability,
            $hospital_id,
            $vaccine_id
        );

        if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) >= 0) {
            $message = "Vaccine stock updated successfully!";
        } else {
            $message = "Unable to update stock. Please try again.";
            $message_type = "error";
        }

        mysqli_stmt_close($stmt);
    }
}

// Fetch only this hospital's stock
$stmt = mysqli_prepare(
    $conn,
    "SELECT V.vaccine_id, V.vaccine_name, V.diseases_protected,
            HV.stock_quantity, HV.availability, HV.updated_at
     FROM HOSPITAL_VACCINE HV
     INNER JOIN VACCINE V ON HV.vaccine_id = V.vaccine_id
     WHERE HV.hospital_id = ?
     ORDER BY V.vaccine_name"
);

mysqli_stmt_bind_param($stmt, "i", $hospital_id);
mysqli_stmt_execute($stmt);
$stock_result = mysqli_stmt_get_result($stmt);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Vaccine Stock | VMS</title>
<style>
*{margin:0;padding:0;box-sizing:border-box;font-family:Arial,sans-serif}
body{background:#f3f7fb;color:#263445}
.navbar{background:linear-gradient(135deg,#087f8c,#075b9a);padding:19px 6%;color:white;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
.navbar h2{font-size:21px}
.navbar a{color:white;text-decoration:none;background:rgba(255,255,255,.17);padding:10px 15px;border-radius:7px}
.container{width:92%;max-width:1100px;margin:35px auto}
.heading{margin-bottom:23px}
.heading h1{color:#075b7a;margin-bottom:8px}
.heading p{color:#758394}
.message{padding:13px;border-radius:8px;margin-bottom:18px}
.success{background:#e0f7e9;color:#187443}
.error{background:#ffeded;color:#b42318}
.table-wrap{background:white;padding:22px;border-radius:13px;box-shadow:0 5px 22px rgba(30,60,90,.07);overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:720px}
th{background:#eaf5f7;color:#075b7a;text-align:left;padding:14px;font-size:13px}
td{padding:14px;border-bottom:1px solid #edf0f4;font-size:14px}
input,select{padding:9px;border:1px solid #ccd5df;border-radius:6px;width:115px}
select{width:145px}
button{padding:10px 14px;background:#087f8c;color:white;border:0;border-radius:6px;cursor:pointer;font-weight:bold}
button:hover{background:#05636d}
.back{display:inline-block;margin-top:22px;color:#087f8c;text-decoration:none;font-weight:bold}
@media(max-width:600px){.container{width:95%;margin:22px auto}.table-wrap{padding:12px}}
</style>
</head>
<body>

<header class="navbar">
    <h2>💉 VMS | Manage Vaccine Stock</h2>
    <a href="hospital_dashboard.php">← Dashboard</a>
</header>

<main class="container">
    <div class="heading">
        <h1>Vaccine Stock Management</h1>
        <p>Update the quantity and availability of your hospital vaccines.</p>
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
                    <th>Vaccine</th>
                    <th>Diseases Protected</th>
                    <th>Stock Quantity</th>
                    <th>Availability</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if (mysqli_num_rows($stock_result) > 0) { ?>
                <?php while ($row = mysqli_fetch_assoc($stock_result)) { ?>
                    <tr>
                        <form method="POST">
                            <td>
                                <?php echo htmlspecialchars($row['vaccine_name']); ?>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($row['diseases_protected']); ?>
                            </td>
                            <td>
                                <input type="number" name="stock_quantity"
                                       min="0" required
                                       value="<?php echo (int)$row['stock_quantity']; ?>">
                            </td>
                            <td>
                                <select name="availability" required>
                                    <?php foreach ($availability_options as $option) { ?>
                                        <option value="<?php echo htmlspecialchars($option); ?>"
                                            <?php echo ($row['availability'] === $option) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($option); ?>
                                        </option>
                                    <?php } ?>
                                </select>
                            </td>
                            <td>
                                <input type="hidden" name="vaccine_id"
                                       value="<?php echo (int)$row['vaccine_id']; ?>">
                                <button type="submit">Update</button>
                            </td>
                        </form>
                    </tr>
                <?php } ?>
            <?php } else { ?>
                <tr>
                    <td colspan="5">No vaccine stock records found for this hospital.</td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </div>

    <a href="hospital_dashboard.php" class="back">← Back to Dashboard</a>
</main>

</body>
</html>
<?php
mysqli_stmt_close($stmt);
?>
