<?php
/**
 * Repair & Service Data-Access Repository
 */

declare(strict_types=1);

class RepairRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function insertRepair(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO repairs (product_id, repairer_id, repair_date, description, parts_replaced, condition_after, created_at)
             VALUES (:pid, :rep_id, :rdate, :desc, :parts, :cond, :created_at)'
        );
        $stmt->execute([
            ':pid' => $data['product_id'],
            ':rep_id' => $data['repairer_id'],
            ':rdate' => $data['repair_date'],
            ':desc' => $data['description'],
            ':parts' => $data['parts_replaced'] ?? null,
            ':cond' => $data['condition_after'],
            ':created_at' => dpp_utc_now(),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function getByProductId(string $productId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.*, u.name AS repairer_name, u.organization AS repairer_org
             FROM repairs r
             JOIN users u ON u.user_id = r.repairer_id
             WHERE r.product_id = :pid
             ORDER BY r.repair_date ASC, r.repair_id ASC'
        );
        $stmt->execute([':pid' => $productId]);
        return $stmt->fetchAll();
    }
}
