<?php
/**
 * Admin Roles & Permissions Fetch API (Admin Only)
 * Endpoint: GET /admin/api/roles/list
 * Optional query params: ?id=1 or ?slug=manager or ?include_inactive=1
 */

require_once __DIR__ . '/../../../shared/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed. Use GET.', null, 405);
}

// Strictly allow admin users only
authenticate($pdo, 'admin');

try {
    $where = [];
    $params = [];

    if (!empty($_GET['id'])) {
        $where[] = 'id = ?';
        $params[] = (int)$_GET['id'];
    } elseif (!empty($_GET['slug'])) {
        $where[] = 'slug = ?';
        $params[] = trim($_GET['slug']);
    }

    if (empty($_GET['include_inactive'])) {
        $where[] = 'is_active = 1';
    }

    $sql = 'SELECT id, name, slug, description, is_active, created_at FROM admin_roles';
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $roles = $stmt->fetchAll();

    if (empty($roles)) {
        sendResponse(true, 'No roles found.', []);
    }

    // Fetch permissions for all matched roles in one query
    $roleIds = array_column($roles, 'id');
    $placeholders = implode(',', array_fill(0, count($roleIds), '?'));

    $permStmt = $pdo->prepare("
        SELECT rp.role_id, p.id, p.name, p.slug, p.module
        FROM role_permissions rp
        INNER JOIN permissions p ON p.id = rp.permission_id
        WHERE rp.role_id IN ($placeholders)
        ORDER BY p.module ASC, p.id ASC
    ");
    $permStmt->execute($roleIds);

    $permissionsByRole = [];
    foreach ($permStmt->fetchAll() as $row) {
        $rId = (int)$row['role_id'];
        $permissionsByRole[$rId][] = [
            'id'     => (int)$row['id'],
            'name'   => $row['name'],
            'slug'   => $row['slug'],
            'module' => $row['module'],
        ];
    }

    // Attach permissions to each role
    $result = [];
    foreach ($roles as $role) {
        $rId = (int)$role['id'];
        $result[] = [
            'id'          => $rId,
            'name'        => $role['name'],
            'slug'        => $role['slug'],
            'description' => $role['description'],
            'is_active'   => (bool)$role['is_active'],
            'permissions' => $permissionsByRole[$rId] ?? [],
            'created_at'  => $role['created_at'],
        ];
    }

    sendResponse(true, 'Admin roles fetched successfully.', $result);
} catch (PDOException $e) {
    sendResponse(false, 'Database error: ' . $e->getMessage(), null, 500);
}
