<?php
/**
 * Ownership Transfer Data-Access Repository
 */

declare(strict_types=1);

class OwnershipRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function insertTransfer(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO ownership_transfers (product_id, from_owner_id, to_owner_id, initiated_by, transfer_date, notes, created_at)
             VALUES (:pid, :from_id, :to_id, :init_id, :tdate, :notes, :created_at)'
        );
        $stmt->execute([
            ':pid' => $data['product_id'],
            ':from_id' => $data['from_owner_id'],
            ':to_id' => $data['to_owner_id'],
            ':init_id' => $data['initiated_by'],
            ':tdate' => $data['transfer_date'],
            ':notes' => $data['notes'] ?? null,
            ':created_at' => dpp_utc_now(),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function getHistoryByProductId(string $productId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ot.transfer_id, ot.product_id, ot.from_owner_id, ot.to_owner_id,
                    ot.initiated_by, ot.transfer_date, ot.notes, ot.created_at,
                    uf.name AS from_owner_name, uf.username AS from_owner_username, uf.role AS from_owner_role,
                    ut.name AS to_owner_name, ut.username AS to_owner_username, ut.role AS to_owner_role,
                    ui.name AS initiated_by_name, ui.role AS initiated_by_role
             FROM ownership_transfers ot
             LEFT JOIN users uf ON uf.user_id = ot.from_owner_id
             JOIN users ut ON ut.user_id = ot.to_owner_id
             JOIN users ui ON ui.user_id = ot.initiated_by
             WHERE ot.product_id = :pid
             ORDER BY ot.transfer_date ASC, ot.transfer_id ASC'
        );
        $stmt->execute([':pid' => $productId]);
        return $stmt->fetchAll();
    }
}
