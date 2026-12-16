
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

// Validation function
function validateParent($name, $email, $phone, $address) {
    if (!preg_match("/^[a-zA-Z ]+$/", $name)) {
        return "Name mein sirf alphabets aur spaces allowed hain.";
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return "Please valid email address enter karein.";
    }

    if (!preg_match("/^[0-9]{11}$/", $phone)) {
        return "Phone number exactly 11 digits ka hona chahiye.";
    }

    if (!preg_match("/^[a-zA-Z0-9 ,\/.-]+$/", $address)) {
        return "Address mein alphabets aur numbers allowed hain.";
    }

    return "";
}

// ADD PARENT
if (isset($_POST['add_parent'])) {
    $name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);

    $error = validateParent($name, $email, $phone, $address);

    if ($error == "" && strlen($password) < 6) {
        $error = "Password minimum 6 characters ka hona chahiye.";
    }

    if ($error == "") {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        $stmt = mysqli_prepare($conn,
            "INSERT INTO PARENT (full_name, email, password, phone, address)
             VALUES (?, ?, ?, ?, ?)");

        mysqli_stmt_bind_param(
            $stmt, "sssss",
            $name, $email, $hashed_password, $phone, $address
        );

        if (mysqli_stmt_execute($stmt)) {
            $success = "Parent successfully add ho gaya!";
        } else {
            $error = mysqli_stmt_errno($stmt) == 1062
                ? "Ye email pehle se registered hai."
                : "Parent add nahi ho saka.";
        }

        mysqli_stmt_close($stmt);
    }
}

// EDIT PARENT
if (isset($_POST['update_parent'])) {
    $id = (int)$_POST['parent_id'];
    $name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);

    $error = validateParent($name, $email, $phone, $address);

    if ($error == "") {
        $stmt = mysqli_prepare($conn,
            "UPDATE PARENT
             SET full_name=?, email=?, phone=?, address=?
             WHERE parent_id=?");

        mysqli_stmt_bind_param(
            $stmt, "ssssi",
            $name, $email, $phone, $address, $id
        );

        if (mysqli_stmt_execute($stmt)) {
            $success = "Parent details successfully update ho gayi!";
        } else {
            $error = mysqli_stmt_errno($stmt) == 1062
                ? "Ye email kisi aur parent ke paas registered hai."
                : "Parent update nahi ho saka.";
        }

        mysqli_stmt_close($stmt);
    }
}

// DELETE PARENT
if (isset($_POST['delete_parent'])) {
    $id = (int)$_POST['parent_id'];

    $check = mysqli_prepare($conn,
        "SELECT COUNT(*) FROM CHILD WHERE parent_id=?");

    mysqli_stmt_bind_param($check, "i", $id);
    mysqli_stmt_execute($check);
    mysqli_stmt_bind_result($check, $child_count);
    mysqli_stmt_fetch($check);
    mysqli_stmt_close($check);

    if ($child_count > 0) {
        $error = "Is parent ke children registered hain. Pehle child records handle karein.";
    } else {
        $stmt = mysqli_prepare($conn,
            "DELETE FROM PARENT WHERE parent_id=?");

        mysqli_stmt_bind_param($stmt, "i", $id);

        if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) > 0) {
            $success = "Parent successfully delete ho gaya!";
        } else {
            $error = "Parent delete nahi ho saka.";
        }

        mysqli_stmt_close($stmt);
    }
}

// GET ALL PARENTS
$result = mysqli_query($conn,
    "SELECT * FROM PARENT ORDER BY parent_id DESC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Parents | Vaccination Management System</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 0;
    font-family: Arial, sans-serif;
    background: #f1f5f9;
    color: #334155;
}

/* NAVBAR */
.navbar {
    background: #087f8c;
    color: white;
    padding: 17px 5%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 2px 8px rgba(0,0,0,0.12);
}

.navbar h2 {
    margin: 0;
    font-size: 21px;
    color: white;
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

/* MAIN CONTAINER */
.container {
    max-width: 1200px;
    margin: 30px auto;
    padding: 0 20px;
}

.page-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 22px;
}

.page-heading h1 {
    color: #087f8c;
    margin: 0;
    font-size: 28px;
}

.back-btn {
    background: #087f8c;
    color: white;
    padding: 10px 16px;
    border-radius: 6px;
    text-decoration: none;
    font-size: 14px;
    font-weight: bold;
}

.back-btn:hover {
    background: #066b76;
}

/* CARDS */
.form-box, .table-box {
    background: white;
    padding: 25px;
    margin-bottom: 25px;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.07);
    border: 1px solid #e2e8f0;
}

.form-box h2, .table-box h2 {
    color: #087f8c;
    margin-top: 0;
    margin-bottom: 22px;
    font-size: 21px;
    border-bottom: 2px solid #e6f3f4;
    padding-bottom: 12px;
}

/* FORM */
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

label {
    font-weight: bold;
    display: block;
    margin-bottom: 7px;
    color: #334155;
    font-size: 14px;
}

input {
    width: 100%;
    padding: 12px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    font-size: 14px;
    outline: none;
    background: #fff;
}

input:focus {
    border-color: #087f8c;
    box-shadow: 0 0 0 3px rgba(8,127,140,0.12);
}

/* BUTTONS */
button {
    border: none;
    padding: 10px 17px;
    border-radius: 6px;
    color: white;
    cursor: pointer;
    font-size: 14px;
    font-weight: bold;
    margin-top: 15px;
}

.add-btn {
    background: #087f8c;
}

.add-btn:hover {
    background: #066b76;
}

.edit-btn {
    background: #0d9488;
}

.edit-btn:hover {
    background: #0f766e;
}

.delete-btn {
    background: #dc2626;
}

.delete-btn:hover {
    background: #b91c1c;
}

.cancel-btn {
    background: #64748b;
}

.cancel-btn:hover {
    background: #475569;
}

/* MESSAGES */
.message {
    padding: 13px 16px;
    border-radius: 7px;
    margin-bottom: 18px;
    font-size: 14px;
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

/* TABLE */
.table-scroll {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

th, td {
    padding: 13px 12px;
    border: 1px solid #e2e8f0;
    text-align: left;
    font-size: 14px;
}

th {
    background: #087f8c;
    color: white;
    font-weight: bold;
}

tr:nth-child(even) {
    background: #f8fafc;
}

tr:hover {
    background: #eaf6f7;
}

td button {
    margin: 2px;
}

/* EDIT FORM */
#editForm {
    display: none;
}

/* RESPONSIVE */
@media(max-width: 650px) {
    .navbar {
        padding: 15px 18px;
        gap: 12px;
    }

    .navbar h2 {
        font-size: 17px;
    }

    .container {
        margin: 22px auto;
        padding: 0 12px;
    }

    .page-heading h1 {
        font-size: 23px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-box, .table-box {
        padding: 17px;
    }
}
</style>
</head>

<body>

<!-- NAVBAR -->
<div class="navbar">
    <h2>💉 Vaccination Management System</h2>
    <a href="admin_logout.php">Logout</a>
</div>

<div class="container">

    <div class="page-heading">
        <h1>Manage Parents</h1>
        <a href="admin_dashboard.php" class="back-btn">← Back to Dashboard</a>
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

    <!-- ADD PARENT FORM -->
    <div class="form-box">
        <h2>Add New Parent</h2>

        <form method="POST" onsubmit="return validatePhone(this.phone)">
            <div class="form-grid">

                <div>
                    <label>Full Name</label>
                    <input type="text" name="full_name"
                    pattern="[A-Za-z ]+"
                    title="Sirf alphabets aur spaces allowed hain."
                    required>
                </div>

                <div>
                    <label>Email</label>
                    <input type="email" name="email" required>
                </div>

                <div>
                    <label>Password</label>
                    <input type="password" name="password"
                    minlength="6" required>
                </div>

                <div>
                    <label>Phone Number</label>
                    <input type="tel" name="phone"
                    pattern="[0-9]{11}"
                    minlength="11" maxlength="11"
                    inputmode="numeric"
                    title="Exactly 11 digits enter karein."
                    required>
                </div>

                <div>
                    <label>Address</label>
                    <input type="text" name="address"
                    pattern="[A-Za-z0-9 ,/.-]+"
                    title="Alphabets aur numbers allowed hain."
                    required>
                </div>

            </div>

            <button type="submit" name="add_parent" class="add-btn">
                + Add Parent
            </button>
        </form>
    </div>

    <!-- EDIT PARENT FORM -->
    <div class="form-box" id="editForm">
        <h2>Edit Parent</h2>

        <form method="POST" onsubmit="return validatePhone(this.phone)">

            <input type="hidden" name="parent_id" id="edit_id">

            <div class="form-grid">

                <div>
                    <label>Full Name</label>
                    <input type="text" name="full_name" id="edit_name"
                    pattern="[A-Za-z ]+" required>
                </div>

                <div>
                    <label>Email</label>
                    <input type="email" name="email" id="edit_email" required>
                </div>

                <div>
                    <label>Phone Number</label>
                    <input type="tel" name="phone" id="edit_phone"
                    pattern="[0-9]{11}"
                    minlength="11" maxlength="11"
                    inputmode="numeric" required>
                </div>

                <div>
                    <label>Address</label>
                    <input type="text" name="address" id="edit_address"
                    pattern="[A-Za-z0-9 ,/.-]+" required>
                </div>

            </div>

            <button type="submit" name="update_parent" class="edit-btn">
                Update Parent
            </button>

            <button type="button" class="cancel-btn"
            onclick="closeEditForm()">
                Cancel
            </button>

        </form>
    </div>

    <!-- PARENT LIST -->
    <div class="table-box">
        <h2>All Parents</h2>

        <div class="table-scroll">
            <table>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Address</th>
                    <th>Created At</th>
                    <th>Actions</th>
                </tr>

                <?php if ($result && mysqli_num_rows($result) > 0): ?>

                    <?php while ($row = mysqli_fetch_assoc($result)): ?>
                        <tr>
                            <td><?php echo (int)$row['parent_id']; ?></td>

                            <td><?php echo htmlspecialchars($row['full_name']); ?></td>

                            <td><?php echo htmlspecialchars($row['email']); ?></td>

                            <td><?php echo htmlspecialchars($row['phone']); ?></td>

                            <td><?php echo htmlspecialchars($row['address']); ?></td>

                            <td><?php echo htmlspecialchars($row['created_at']); ?></td>

                            <td>
                                <button type="button" class="edit-btn"
                                onclick='editParent(
                                    <?php echo json_encode($row["parent_id"]); ?>,
                                    <?php echo json_encode($row["full_name"]); ?>,
                                    <?php echo json_encode($row["email"]); ?>,
                                    <?php echo json_encode($row["phone"]); ?>,
                                    <?php echo json_encode($row["address"]); ?>
                                )'>
                                    Edit
                                </button>

                                <form method="POST"
                                onsubmit="return confirm('Kya aap is parent ko delete karna chahte hain?');"
                                style="display:inline;">

                                    <input type="hidden" name="parent_id"
                                    value="<?php echo (int)$row['parent_id']; ?>">

                                    <button type="submit" name="delete_parent"
                                    class="delete-btn">
                                        Delete
                                    </button>

                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="7" style="text-align:center;">
                            No parents found.
                        </td>
                    </tr>

                <?php endif; ?>
            </table>
        </div>
    </div>

</div>

<script>
function validatePhone(phoneInput) {
    if (!/^[0-9]{11}$/.test(phoneInput.value)) {
        alert("Phone number exactly 11 digits ka hona chahiye.");
        phoneInput.focus();
        return false;
    }

    return true;
}

function editParent(id, name, email, phone, address) {
    document.getElementById("editForm").style.display = "block";

    document.getElementById("edit_id").value = id;
    document.getElementById("edit_name").value = name;
    document.getElementById("edit_email").value = email;
    document.getElementById("edit_phone").value = phone;
    document.getElementById("edit_address").value = address;

    document.getElementById("editForm").scrollIntoView({
        behavior: "smooth"
    });
}

function closeEditForm() {
    document.getElementById("editForm").style.display = "none";
}
</script>

</body>
</html>
