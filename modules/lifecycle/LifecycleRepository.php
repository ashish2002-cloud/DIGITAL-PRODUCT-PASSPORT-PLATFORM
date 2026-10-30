<?php
/**
 * Lifecycle Events Data-Access Repository
 */

declare(strict_types=1);

class LifecycleRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function getChronologicalEvents(string $productId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT le.event_id, le.product_id, le.actor_id, le.event_type, le.event_data,
                    le.event_timestamp, le.previous_hash, le.event_hash, le.created_at,
                    u.name AS actor_name, u.username AS actor_username, u.role AS actor_role, u.organization AS actor_org
             FROM lifecycle_events le
             JOIN users u ON u.user_id = le.actor_id
             WHERE le.product_id = :pid
             ORDER BY le.event_timestamp ASC, le.event_id ASC'
        );
        $stmt->execute([':pid' => $productId]);
        return $stmt->fetchAll();
    }

    public function getLastEventHash(string $productId): ?string
    {
        $stmt = $this->pdo->prepare(
            'SELECT event_hash FROM lifecycle_events
             WHERE product_id = :pid
             ORDER BY event_timestamp DESC, event_id DESC
             LIMIT 1'
        );
        $stmt->execute([':pid' => $productId]);
        $val = $stmt->fetchColumn();
        return $val === false ? null : (string) $val;
    }

    public function insertEvent(array $row): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO lifecycle_events (product_id, actor_id, event_type, event_data, event_timestamp, previous_hash, event_hash, created_at)
             VALUES (:pid, :actor_id, :event_type, :event_data, :ts, :prev_hash, :event_hash, :created_at)'
        );
        $stmt->execute([
            ':pid' => $row['product_id'],
            ':actor_id' => $row['actor_id'],
            ':event_type' => $row['event_type'],
            ':event_data' => $row['event_data'],
            ':ts' => $row['event_timestamp'],
            ':prev_hash' => $row['previous_hash'],
            ':event_hash' => $row['event_hash'],
            ':created_at' => dpp_utc_now(),
        ]);
        return (int) $this->pdo->lastInsertId();
    }
}
