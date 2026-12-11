<?php
/**
 * Shared Helper Functions for Terms & Conditions (For ALL)
 */

function formatTermsRow(array $row): array
{
    return [
        'id'         => (int)$row['id'],
        'title'      => $row['title'],
        'content'    => $row['content'],
        'created_by' => $row['created_by'] !== null ? (int)$row['created_by'] : null,
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    ];
}

function fetchTermsAndConditions(PDO $pdo, array $query = []): array
{
    $where  = [];
    $params = [];

    if (!empty($query['id'])) {
        $where[]  = 'id = ?';
        $params[] = (int)$query['id'];
    }

    $sql = 'SELECT id, title, content, created_by, created_at, updated_at FROM terms_and_conditions';
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return array_map('formatTermsRow', $stmt->fetchAll());
}
