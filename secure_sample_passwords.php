
<?php
include "db_connect.php";

// Parent password update
$parent_password = password_hash("parent123", PASSWORD_DEFAULT);

$stmt = mysqli_prepare($conn,
    "UPDATE PARENT SET password = ? WHERE email = ?");

$email = "parent@gmail.com";

mysqli_stmt_bind_param($stmt, "ss", $parent_password, $email);
mysqli_stmt_execute($stmt);

echo "Parent password secured successfully!<br>";

mysqli_stmt_close($stmt);


// Hospital password update
$hospital_password = password_hash("hospital123", PASSWORD_DEFAULT);

$stmt = mysqli_prepare($conn,
    "UPDATE HOSPITAL SET password = ? WHERE email = ?");

$email = "hospital@gmail.com";

mysqli_stmt_bind_param($stmt, "ss", $hospital_password, $email);
mysqli_stmt_execute($stmt);

echo "Hospital password secured successfully!<br>";

mysqli_stmt_close($stmt);

mysqli_close($conn);
?>
