<?php
require_once 'core/Auth.php';
require_once 'core/helpers.php';

if (Auth::check()) {
    $role = Auth::role();
    if ($role === 'ADMIN') {
        redirect('/vaccination-system/admin/dashboard.php');
    } elseif ($role === 'PARENT') {
        redirect('/vaccination-system/parent/dashboard.php');
    } elseif ($role === 'HOSPITAL') {
        redirect('/vaccination-system/hospital/dashboard.php');
    }
}

redirect('/vaccination-system/auth/login.php');