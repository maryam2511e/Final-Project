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
        <a href="hospitals.php" class="nav-link-item <?= $currentPage === 'hospitals.php' ? 'active' : '' ?>">
            <i class="bi bi-hospital"></i> Hospitals
        </a>
        <a href="bookings.php" class="nav-link-item <?= $currentPage === 'bookings.php' ? 'active' : '' ?>">
            <i class="bi bi-calendar-check"></i> Booking Requests
        </a>
        <a href="reports.php" class="nav-link-item <?= $currentPage === 'reports.php' ? 'active' : '' ?>">
            <i class="bi bi-file-earmark-medical"></i> Vaccination Reports
        </a>
        <a href="../auth/logout.php" class="nav-link-item text-danger mt-4">
            <i class="bi bi-box-arrow-left"></i> Logout
        </a>
    </nav>
</aside>