<?php
require_once 'core/Auth.php';
require_once 'core/helpers.php';

$folder = basename(__DIR__);

if (Auth::check()) {
    $role = Auth::role();
    if ($role === 'ADMIN') {
        redirect("/$folder/admin/dashboard.php");
    } elseif ($role === 'PARENT') {
        redirect("/$folder/parent/dashboard.php");
    } elseif ($role === 'HOSPITAL') {
        redirect("/$folder/hospital/dashboard.php");
    }
}

redirect("/$folder/auth/login.php");
