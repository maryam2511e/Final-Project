<?php $currentPage = basename($_SERVER['PHP_SELF']); ?>
<aside class="sidebar">
    <div class="sidebar-brand">
        <i class="bi bi-shield-plus"></i>
        <span>VaxCare Admin</span>
    </div>
    <nav class="sidebar-nav">
        <a href="dashboard.php" class="nav-link-item <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
            <i class="bi bi-grid-1x2"></i> Dashboard
        </a>
        <a href="parents.php" class="nav-link-item <?= $currentPage === 'parents.php' ? 'active' : '' ?>">
            <i class="bi bi-people"></i> Parents
        </a>
        <a href="hospitals.php" class="nav-link-item <?= $currentPage === 'hospitals.php' ? 'active' : '' ?>">
            <i class="bi bi-hospital"></i> Hospitals
        </a>
        <a href="vaccines.php" class="nav-link-item <?= $currentPage === 'vaccines.php' ? 'active' : '' ?>">
            <i class="bi bi-capsule"></i> Vaccines
        </a>
        <a href="bookings.php" class="nav-link-item <?= $currentPage === 'bookings.php' ? 'active' : '' ?>">
            <i class="bi bi-calendar-check"></i> Booking Requests
        </a>
        <a href="reports.php" class="nav-link-item <?= $currentPage === 'reports.php' ? 'active' : '' ?>">
            <i class="bi bi-file-earmark-medical"></i> Vaccination Reports
        </a>
        <a href="../auth/change_password.php" class="nav-link-item mt-3">
            <i class="bi bi-key"></i> Change Password
        </a>
        <a href="../auth/logout.php" class="nav-link-item text-danger mt-2">
            <i class="bi bi-box-arrow-left"></i> Logout
        </a>
    </nav>
</aside>