<?php
/**
 * Shared Helper Functions for Terms & Conditions
 */

function formatTermsRow(array $row): array
{
    return [
        'id'         => (int)$row['id'],
        'title'      => $row['title'],
        'content'    => $row['content'],
        'version'    => $row['version'],
        'audience'   => $row['audience'],
        'is_active'  => (bool)$row['is_active'],
        'created_by' => $row['created_by'] !== null ? (int)$row['created_by'] : null,
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    ];
}

function fetchTermsAndConditions(PDO $pdo, bool $isAdmin, array $query = []): array
{
    $where = [];
    $params = [];

    if (!empty($query['id'])) {
        $where[] = 'id = ?';
        $params[] = (int)$query['id'];
    }

    if ($isAdmin) {
        if (empty($query['include_inactive'])) {
            $where[] = 'is_active = 1';
        }
        if (!empty($query['audience']) && in_array($query['audience'], ['all', 'user', 'rider'], true)) {
            $where[] = 'audience = ?';
            $params[] = $query['audience'];
        }
    } else {
        $where[] = 'is_active = 1';
        $audience = in_array($query['audience'] ?? '', ['user', 'rider', 'all'], true)
            ? $query['audience']
            : 'user';

        if ($audience === 'all') {
            $where[] = 'audience = "all"';
        } else {
            $where[] = 'audience IN (?, "all")';
            $params[] = $audience;
        }
    }

    $sql = 'SELECT id, title, content, version, audience, is_active, created_by, created_at, updated_at FROM terms_and_conditions';
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return array_map('formatTermsRow', $stmt->fetchAll());
}
