<?php
/**
 * Shared Helper for Ride Ratings & Reviews (User <-> Captain Dynamic Ratings)
 */

function ensureReviewSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $pdo->exec('
            CREATE TABLE IF NOT EXISTS ride_reviews (
                id INT AUTO_INCREMENT PRIMARY KEY,
                ride_id INT NOT NULL,
                reviewer_id INT NOT NULL,
                reviewer_role ENUM("user", "rider") NOT NULL,
                reviewee_id INT NOT NULL,
                reviewee_role ENUM("user", "rider") NOT NULL,
                rating TINYINT NOT NULL,
                review TEXT DEFAULT NULL,
                tags VARCHAR(255) DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_ride_reviewer (ride_id, reviewer_role),
                KEY idx_reviewee (reviewee_id, reviewee_role),
                KEY idx_reviewer (reviewer_id, reviewer_role)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ');
    } catch (Throwable $ignored) {
    }

    try {
        $hasUserRating = $pdo->query("SHOW COLUMNS FROM users LIKE 'rating'")->fetch();
        if (!$hasUserRating) {
            $pdo->exec('ALTER TABLE users ADD COLUMN rating DECIMAL(3,2) NOT NULL DEFAULT 5.00');
        }
    } catch (Throwable $ignored) {
    }
}

function recalculateDynamicRatings(PDO $pdo, int $revieweeId, string $revieweeRole): array
{
    ensureReviewSchema($pdo);
    $stmt = $pdo->prepare('
        SELECT COUNT(*) AS review_count,
               COALESCE(ROUND(AVG(rating), 2), 5.00) AS avg_rating
        FROM ride_reviews
        WHERE reviewee_id = ? AND reviewee_role = ?
    ');
    $stmt->execute([$revieweeId, $revieweeRole]);
    $row = $stmt->fetch();

    $count = (int)($row['review_count'] ?? 0);
    $avg   = $count > 0 ? (float)($row['avg_rating'] ?? 5.00) : 5.00;

    $pdo->prepare('UPDATE users SET rating = ? WHERE id = ?')->execute([$avg, $revieweeId]);
    if ($revieweeRole === 'rider') {
        $pdo->prepare('UPDATE rider_profiles SET rating = ? WHERE user_id = ?')->execute([$avg, $revieweeId]);
    }

    return [
        'average_rating' => $avg,
        'review_count'   => $count,
    ];
}

function formatReviewTagsInput($tags): string
{
    if (is_array($tags)) {
        $clean = array_values(array_filter(array_map(
            fn ($t) => trim((string)$t),
            $tags
        ), fn ($t) => $t !== ''));
        return substr(implode(', ', $clean), 0, 255);
    }
    return substr(trim((string)$tags), 0, 255);
}
