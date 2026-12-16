
<?php
include 'db_connect.php';

$hashed_password = password_hash("admin123", PASSWORD_DEFAULT);

$sql = "UPDATE ADMIN SET password = ? WHERE email = ?";
$stmt = mysqli_prepare($conn, $sql);

$email = "admin@gmail.com";

mysqli_stmt_bind_param($stmt, "ss", $hashed_password, $email);

if (mysqli_stmt_execute($stmt)) {
    echo "Admin Password Updated Successfully!";
} else {
    echo "Password Update Failed!";
}
?>
