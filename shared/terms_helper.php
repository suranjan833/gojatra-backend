<?php
/**
 * Shared Helper Functions for Terms & Conditions (Customer / Captain / All)
 */

function ensureTermsAudienceColumn(PDO $pdo): void
{
    try {
        $col = $pdo->query("SHOW COLUMNS FROM terms_and_conditions LIKE 'audience'")->fetch();
        if (!$col) {
            $pdo->exec("ALTER TABLE terms_and_conditions ADD COLUMN audience VARCHAR(20) NOT NULL DEFAULT 'all' AFTER content");
        }
    } catch (Throwable $ignored) {
    }
}

function normalizeTermsAudience(?string $raw): string
{
    $val = strtolower(trim((string)($raw ?? 'all')));
    if (in_array($val, ['user', 'users', 'customer', 'customers'], true)) {
        return 'user';
    }
    if (in_array($val, ['rider', 'riders', 'captain', 'captains', 'driver', 'drivers', 'partner', 'partners'], true)) {
        return 'rider';
    }
    return 'all';
}

function formatTermsRow(array $row): array
{
    return [
        'id'         => (int)$row['id'],
        'title'      => $row['title'],
        'content'    => $row['content'],
        'audience'   => normalizeTermsAudience($row['audience'] ?? 'all'),
        'created_by' => $row['created_by'] !== null ? (int)$row['created_by'] : null,
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    ];
}

function fetchTermsAndConditions(PDO $pdo, array $query = []): array
{
    ensureTermsAudienceColumn($pdo);

    $where  = [];
    $params = [];

    if (!empty($query['id'])) {
        $where[]  = 'id = ?';
        $params[] = (int)$query['id'];
    }

    if (!empty($query['audience'])) {
        $aud = normalizeTermsAudience((string)$query['audience']);
        if (!empty($query['strict'])) {
            $where[]  = 'audience = ?';
            $params[] = $aud;
        } elseif ($aud !== 'all') {
            $where[]  = '(audience = ? OR audience = "all")';
            $params[] = $aud;
        }
    }

    $sql = 'SELECT id, title, content, audience, created_by, created_at, updated_at FROM terms_and_conditions';
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return array_map('formatTermsRow', $stmt->fetchAll());
}
