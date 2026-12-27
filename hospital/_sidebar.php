<?php $currentPage = basename($_SERVER['PHP_SELF']); ?>
<aside class="sidebar">
    <div class="sidebar-brand">
        <i class="bi bi-hospital"></i>
        <span>VaxCare Hospital</span>
    </div>
    <nav class="sidebar-nav">
        <a href="dashboard.php" class="nav-link-item <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
            <i class="bi bi-grid-1x2"></i> Dashboard
        </a>
        <a href="update_vaccine.php" class="nav-link-item <?= $currentPage === 'update_vaccine.php' ? 'active' : '' ?>">
            <i class="bi bi-capsule"></i> Vaccine Stock
        </a>
        <a href="profile.php" class="nav-link-item <?= $currentPage === 'profile.php' ? 'active' : '' ?>">
            <i class="bi bi-building-gear"></i> Edit Hospital
        </a>
        <a href="../auth/change_password.php" class="nav-link-item mt-3">
            <i class="bi bi-key"></i> Change Password
        </a>
        <a href="../auth/logout.php" class="nav-link-item text-danger mt-2">
            <i class="bi bi-box-arrow-left"></i> Logout
        </a>
    </nav>
</aside>