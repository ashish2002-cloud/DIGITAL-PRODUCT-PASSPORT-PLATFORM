<?php
/**
 * Recycling & End-of-Life Data-Access Repository
 */

declare(strict_types=1);

class RecyclingRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function insertRecycling(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO recycling_records (product_id, recycler_id, recycling_date, method, recovery_percentage, notes, created_at)
             VALUES (:pid, :rec_id, :rdate, :method, :pct, :notes, :created_at)'
        );
        $stmt->execute([
            ':pid' => $data['product_id'],
            ':rec_id' => $data['recycler_id'],
            ':rdate' => $data['recycling_date'],
            ':method' => $data['method'],
            ':pct' => $data['recovery_percentage'],
            ':notes' => $data['notes'] ?? null,
            ':created_at' => dpp_utc_now(),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function getByProductId(string $productId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT rec.*, u.name AS recycler_name, u.organization AS recycler_org
             FROM recycling_records rec
             JOIN users u ON u.user_id = rec.recycler_id
             WHERE rec.product_id = :pid
             ORDER BY rec.recycling_date ASC, rec.recycling_id ASC'
        );
        $stmt->execute([':pid' => $productId]);
        return $stmt->fetchAll();
    }
}
