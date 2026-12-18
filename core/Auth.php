<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

class Auth {
    // Login ke waqt user ka role aur saari permissions session mein load karna
    public static function loginUser($db, $user) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['email'] = $user['email'];

        // Fetch User Role
        $roleStmt = $db->prepare("
            SELECT r.id, r.name 
            FROM roles r
            JOIN user_roles ur ON r.id = ur.role_id
            WHERE ur.user_id = ? LIMIT 1
        ");
        $roleStmt->execute([$user['id']]);
        $role = $roleStmt->fetch();
        $_SESSION['role'] = $role ? $role['name'] : null;

        // Fetch Dynamic Permissions from role_permissions
        $permStmt = $db->prepare("
            SELECT DISTINCT p.slug 
            FROM permissions p
            JOIN role_permissions rp ON p.id = rp.permission_id
            JOIN user_roles ur ON rp.role_id = ur.role_id
            WHERE ur.user_id = ?
        ");
        $permStmt->execute([$user['id']]);
        $_SESSION['permissions'] = $permStmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function check() {
        return isset($_SESSION['user_id']);
    }

    public static function role() {
        return $_SESSION['role'] ?? null;
    }

    // Check if user has a specific permission slug (e.g., 'hospital.create')
    public static function can($permissionSlug) {
        if (!self::check() || empty($_SESSION['permissions'])) {
            return false;
        }
        return in_array($permissionSlug, $_SESSION['permissions']);
    }

    // Protect entire page by permission
    public static function requirePermission($permissionSlug) {
        $folder = basename(dirname(__DIR__));
        if (!self::check()) {
            header("Location: /$folder/auth/login.php");
            exit;
        }
        if (!self::can($permissionSlug)) {
            http_response_code(403);
            die("<h3>403 Forbidden: You do not have permission ($permissionSlug) to access this resource.</h3>");
        }
    }

    public static function logout() {
        $folder = basename(dirname(__DIR__));
        session_unset();
        session_destroy();
        header("Location: /$folder/auth/login.php");
        exit;
    }
}
