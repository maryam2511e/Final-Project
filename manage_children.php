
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

// CHILD VALIDATION FUNCTION
function validateChild($name, $dob, $gender, $birth_cert, $parent_id) {

    if (!preg_match("/^[a-zA-Z ]+$/", $name)) {
        return "Child name mein sirf alphabets aur spaces allowed hain.";
    }

    if ($dob == "") {
        return "Date of birth select karein.";
    }

    $date = DateTime::createFromFormat('Y-m-d', $dob);

    if (!$date || $date->format('Y-m-d') !== $dob) {
        return "Valid date of birth enter karein.";
    }

    if ($dob > date('Y-m-d')) {
        return "Future date of birth allowed nahi hai.";
    }

    if (!in_array($gender, ["Male", "Female"], true)) {
        return "Valid gender select karein.";
    }

    if ($birth_cert == "") {
        return "Birth certificate number required hai.";
    }

    if (!preg_match("/^[a-zA-Z0-9-]+$/", $birth_cert)) {
        return "Birth certificate number mein alphabets, numbers aur hyphen allowed hain.";
    }

    if ($parent_id <= 0) {
        return "Parent select karein.";
    }

    return "";
}


// CHECK PARENT EXISTS
function parentExists($conn, $parent_id) {

    $stmt = mysqli_prepare($conn,
        "SELECT parent_id FROM PARENT WHERE parent_id = ?");

    mysqli_stmt_bind_param($stmt, "i", $parent_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);

    $exists = mysqli_stmt_num_rows($stmt) > 0;

    mysqli_stmt_close($stmt);

    return $exists;
}


// ADD CHILD
if (isset($_POST['add_child'])) {

    $name = trim($_POST['child_name']);
    $dob = $_POST['date_of_birth'];
    $gender = $_POST['gender'];
    $birth_cert = trim($_POST['birth_cert_no']);
    $parent_id = (int)$_POST['parent_id'];

    $error = validateChild(
        $name, $dob, $gender, $birth_cert, $parent_id
    );

    if ($error == "" && !parentExists($conn, $parent_id)) {
        $error = "Selected parent database mein available nahi hai.";
    }

    if ($error == "") {

        $stmt = mysqli_prepare($conn,
            "INSERT INTO CHILD
            (parent_id, child_name, date_of_birth, gender, birth_cert_no)
            VALUES (?, ?, ?, ?, ?)");

        mysqli_stmt_bind_param(
            $stmt, "issss",
            $parent_id, $name, $dob, $gender, $birth_cert
        );

        if (mysqli_stmt_execute($stmt)) {
            $success = "Child successfully add ho gaya!";
        } else {
            $error = mysqli_stmt_errno($stmt) == 1062
                ? "Ye birth certificate number pehle se registered hai."
                : "Child add nahi ho saka.";
        }

        mysqli_stmt_close($stmt);
    }
}


// EDIT CHILD
if (isset($_POST['update_child'])) {

    $id = (int)$_POST['child_id'];
    $name = trim($_POST['child_name']);
    $dob = $_POST['date_of_birth'];
    $gender = $_POST['gender'];
    $birth_cert = trim($_POST['birth_cert_no']);
    $parent_id = (int)$_POST['parent_id'];

    $error = validateChild(
        $name, $dob, $gender, $birth_cert, $parent_id
    );

    if ($error == "" && $id <= 0) {
        $error = "Invalid child ID.";
    }

    if ($error == "" && !parentExists($conn, $parent_id)) {
        $error = "Selected parent database mein available nahi hai.";
    }

    if ($error == "") {

        $stmt = mysqli_prepare($conn,
            "UPDATE CHILD
             SET parent_id=?, child_name=?, date_of_birth=?,
                 gender=?, birth_cert_no=?
             WHERE child_id=?");

        mysqli_stmt_bind_param(
            $stmt, "issssi",
            $parent_id, $name, $dob, $gender, $birth_cert, $id
        );

        if (mysqli_stmt_execute($stmt)) {
            $success = "Child details successfully update ho gayi!";
        } else {
            $error = mysqli_stmt_errno($stmt) == 1062
                ? "Ye birth certificate number kisi aur child ka hai."
                : "Child update nahi ho saka.";
        }

        mysqli_stmt_close($stmt);
    }
}


// DELETE CHILD
if (isset($_POST['delete_child'])) {

    $id = (int)$_POST['child_id'];

    if ($id <= 0) {
        $error = "Invalid child ID.";
    } else {

        // Check appointments
        $stmt = mysqli_prepare($conn,
            "SELECT COUNT(*) FROM APPOINTMENT WHERE child_id = ?");

        mysqli_stmt_bind_param($stmt, "i", $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_bind_result($stmt, $appointment_count);
        mysqli_stmt_fetch($stmt);
        mysqli_stmt_close($stmt);

        // Check vaccination records
        $stmt = mysqli_prepare($conn,
            "SELECT COUNT(*) FROM VACCINATION_RECORD WHERE child_id = ?");

        mysqli_stmt_bind_param($stmt, "i", $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_bind_result($stmt, $record_count);
        mysqli_stmt_fetch($stmt);
        mysqli_stmt_close($stmt);

        if ($appointment_count > 0 || $record_count > 0) {

            $error = "Is child ke appointment ya vaccination records mojood hain. Is wajah se delete nahi kar sakte.";

        } else {

            $stmt = mysqli_prepare($conn,
                "DELETE FROM CHILD WHERE child_id = ?");

            mysqli_stmt_bind_param($stmt, "i", $id);

            if (mysqli_stmt_execute($stmt) &&
                mysqli_stmt_affected_rows($stmt) > 0) {

                $success = "Child successfully delete ho gaya!";

            } else {
                $error = "Child delete nahi ho saka.";
            }

            mysqli_stmt_close($stmt);
        }
    }
}


// GET PARENTS FOR DROPDOWN
$parents = mysqli_query($conn,
    "SELECT parent_id, full_name FROM PARENT ORDER BY full_name ASC");

$parent_options = [];

if ($parents) {
    while ($p = mysqli_fetch_assoc($parents)) {
        $parent_options[] = $p;
    }
}


// GET ALL CHILDREN
$query = "SELECT
            CHILD.child_id,
            CHILD.parent_id,
            CHILD.child_name,
            CHILD.date_of_birth,
            CHILD.gender,
            CHILD.birth_cert_no,
            PARENT.full_name AS parent_name,
            PARENT.phone AS parent_phone
          FROM CHILD
          INNER JOIN PARENT
          ON CHILD.parent_id = PARENT.parent_id
          ORDER BY CHILD.child_id DESC";

$result = mysqli_query($conn, $query);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manage Children - VMS</title>

<style>

* {
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    margin: 0;
    background: #f1f5f9;
    color: #1e293b;
}

.navbar {
    background: #087f8c;
    color: white;
    padding: 18px 30px;
}

.container {
    max-width: 1200px;
    margin: 30px auto;
    padding: 20px;
}

h1 {
    color: #164e63;
}

h2 {
    color: #164e63;
    margin-top: 0;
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

.form-box, .table-box {
    background: white;
    padding: 25px;
    border-radius: 10px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.06);
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

label {
    display: block;
    font-weight: bold;
    margin-bottom: 7px;
}

input, select {
    width: 100%;
    padding: 12px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    font-size: 14px;
}

button {
    border: none;
    padding: 10px 16px;
    color: white;
    border-radius: 5px;
    cursor: pointer;
    margin-top: 15px;
}

button:hover {
    opacity: 0.85;
}

.add-btn {
    background: #087f8c;
}

.edit-btn {
    background: #16a34a;
}

.delete-btn {
    background: #dc2626;
}

.cancel-btn {
    background: #64748b;
}

.message {
    padding: 13px;
    border-radius: 6px;
    margin-bottom: 20px;
}

.error {
    background: #fee2e2;
    color: #991b1b;
}

.success {
    background: #dcfce7;
    color: #166534;
}

.table-scroll {
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 1050px;
    border-collapse: collapse;
}

th, td {
    padding: 12px;
    text-align: left;
    border: 1px solid #e2e8f0;
}

th {
    background: #087f8c;
    color: white;
}

tr:nth-child(even) {
    background: #f8fafc;
}

.empty {
    text-align: center;
    color: #64748b;
    padding: 25px;
}

#editForm {
    display: none;
}

.action-form {
    display: inline;
}

@media(max-width: 650px) {

    .container {
        padding: 12px;
    }

    .form-box, .table-box {
        padding: 15px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

}

</style>

</head>

<body>

<div class="navbar">
    <h2>Vaccination Management System</h2>
</div>

<div class="container">

<h1>Manage Children</h1>

<p>Add, edit, delete and view registered children.</p>

<a href="admin_dashboard.php" class="back">
    Back to Dashboard
</a>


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


<!-- ADD CHILD FORM -->

<div class="form-box">

<h2>Add New Child</h2>

<form method="POST">

<div class="form-grid">

<div>
<label>Child Name</label>

<input type="text"
name="child_name"
pattern="[A-Za-z ]+"
title="Sirf alphabets aur spaces allowed hain."
required>
</div>


<div>
<label>Select Parent</label>

<select name="parent_id" required>

<option value="">-- Select Parent --</option>

<?php foreach ($parent_options as $p): ?>

<option value="<?php echo (int)$p['parent_id']; ?>">
<?php echo htmlspecialchars($p['full_name']); ?>
</option>

<?php endforeach; ?>

</select>
</div>


<div>
<label>Date of Birth</label>

<input type="date"
name="date_of_birth"
max="<?php echo date('Y-m-d'); ?>"
required>
</div>


<div>
<label>Gender</label>

<select name="gender" required>
<option value="">-- Select Gender --</option>
<option value="Male">Male</option>
<option value="Female">Female</option>
</select>

</div>


<div>
<label>Birth Certificate Number</label>

<input type="text"
name="birth_cert_no"
pattern="[A-Za-z0-9-]+"
title="Alphabets, numbers aur hyphen allowed hain."
required>
</div>

</div>

<button type="submit" name="add_child" class="add-btn">
Add Child
</button>

</form>

</div>


<!-- EDIT CHILD FORM -->

<div class="form-box" id="editForm">

<h2>Edit Child Details</h2>

<form method="POST" id="updateForm">

<input type="hidden" name="child_id" id="edit_id">

<div class="form-grid">

<div>
<label>Child Name</label>

<input type="text"
name="child_name"
id="edit_name"
pattern="[A-Za-z ]+"
required>
</div>


<div>
<label>Select Parent</label>

<select name="parent_id" id="edit_parent" required>

<option value="">-- Select Parent --</option>

<?php foreach ($parent_options as $p): ?>

<option value="<?php echo (int)$p['parent_id']; ?>">
<?php echo htmlspecialchars($p['full_name']); ?>
</option>

<?php endforeach; ?>

</select>
</div>


<div>
<label>Date of Birth</label>

<input type="date"
name="date_of_birth"
id="edit_dob"
max="<?php echo date('Y-m-d'); ?>"
required>
</div>


<div>
<label>Gender</label>

<select name="gender" id="edit_gender" required>
<option value="">-- Select Gender --</option>
<option value="Male">Male</option>
<option value="Female">Female</option>
</select>
</div>


<div>
<label>Birth Certificate Number</label>

<input type="text"
name="birth_cert_no"
id="edit_birth_cert"
pattern="[A-Za-z0-9-]+"
required>
</div>

</div>

<button type="submit" name="update_child" class="edit-btn">
Update Child
</button>

<button type="button"
class="cancel-btn"
onclick="closeEditForm()">
Cancel
</button>

</form>

</div>


<!-- ALL CHILDREN TABLE -->

<div class="table-box">

<h2>All Registered Children</h2>

<div class="table-scroll">

<table>

<tr>
<th>Child ID</th>
<th>Child Name</th>
<th>Date of Birth</th>
<th>Gender</th>
<th>Birth Certificate No.</th>
<th>Parent Name</th>
<th>Parent Phone</th>
<th>Actions</th>
</tr>


<?php if ($result && mysqli_num_rows($result) > 0): ?>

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

<td>
<?php echo htmlspecialchars($child['parent_name']); ?>
</td>

<td>
<?php echo htmlspecialchars($child['parent_phone'] ?? 'N/A'); ?>
</td>

<td>

<button type="button"
class="edit-btn"
onclick='editChild(
<?php echo json_encode((int)$child["child_id"]); ?>,
<?php echo json_encode($child["child_name"]); ?>,
<?php echo json_encode($child["date_of_birth"]); ?>,
<?php echo json_encode($child["gender"]); ?>,
<?php echo json_encode($child["birth_cert_no"]); ?>,
<?php echo json_encode((int)$child["parent_id"]); ?>
)'>
Edit
</button>


<form method="POST"
class="action-form"
onsubmit="return confirm('Kya aap is child ko delete karna chahte hain?');">

<input type="hidden"
name="child_id"
value="<?php echo (int)$child['child_id']; ?>">

<button type="submit"
name="delete_child"
class="delete-btn">
Delete
</button>

</form>

</td>

</tr>

<?php endwhile; ?>


<?php else: ?>

<tr>
<td colspan="8" class="empty">
No children registered yet.
</td>
</tr>

<?php endif; ?>

</table>

</div>
</div>

</div>


<script>

function editChild(id, name, dob, gender, birthCert, parentId) {

    document.getElementById("editForm").style.display = "block";

    document.getElementById("edit_id").value = id;
    document.getElementById("edit_name").value = name;
    document.getElementById("edit_dob").value = dob;
    document.getElementById("edit_gender").value = gender;
    document.getElementById("edit_birth_cert").value = birthCert;
    document.getElementById("edit_parent").value = parentId;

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
