<?php $currentPage = basename($_SERVER['PHP_SELF']); ?>
<aside class="sidebar">
    <div class="sidebar-brand">
        <i class="bi bi-heart-pulse"></i>
        <span>VaxCare Parent</span>
    </div>
    <nav class="sidebar-nav">
        <a href="dashboard.php" class="nav-link-item <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
            <i class="bi bi-grid-1x2"></i> Dashboard
        </a>
        <a href="children.php" class="nav-link-item <?= $currentPage === 'children.php' ? 'active' : '' ?>">
            <i class="bi bi-people"></i> My Children
        </a>
        <a href="book_hospital.php" class="nav-link-item <?= $currentPage === 'book_hospital.php' ? 'active' : '' ?>">
            <i class="bi bi-calendar-plus"></i> Book Hospital
        </a>
        <a href="reports.php" class="nav-link-item <?= $currentPage === 'reports.php' ? 'active' : '' ?>">
            <i class="bi bi-file-earmark-medical"></i> Vaccination History
        </a>
        <a href="profile.php" class="nav-link-item <?= $currentPage === 'profile.php' ? 'active' : '' ?>">
            <i class="bi bi-person-gear"></i> My Profile
        </a>
        <a href="../auth/change_password.php" class="nav-link-item mt-3">
            <i class="bi bi-key"></i> Change Password
        </a>
        <a href="../auth/logout.php" class="nav-link-item text-danger mt-2">
            <i class="bi bi-box-arrow-left"></i> Logout
        </a>
    </nav>
</aside>