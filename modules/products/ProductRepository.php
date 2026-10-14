<?php
/**
 * Product & Batch Data-Access Repository
 */

declare(strict_types=1);

class ProductRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findByProductId(string $productId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, 
                    m.name AS manufacturer_name, m.username AS manufacturer_username, m.organization AS manufacturer_org,
                    o.name AS owner_name, o.username AS owner_username, o.email AS owner_email,
                    b.batch_code, b.facility AS batch_facility, b.production_date AS batch_date, b.notes AS batch_notes
             FROM products p
             JOIN users m ON m.user_id = p.manufacturer_id
             LEFT JOIN users o ON o.user_id = p.current_owner_id
             LEFT JOIN batches b ON b.batch_id = p.batch_id
             WHERE p.product_id = :pid
             LIMIT 1'
        );
        $stmt->execute([':pid' => $productId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function existsByProductId(string $productId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM products WHERE product_id = :pid LIMIT 1');
        $stmt->execute([':pid' => $productId]);
        return (bool) $stmt->fetchColumn();
    }

    public function findOrCreateBatch(int $manufacturerId, string $batchCode, ?string $facility = null, ?string $prodDate = null, ?string $notes = null): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT batch_id FROM batches WHERE manufacturer_id = :mfg AND batch_code = :code LIMIT 1'
        );
        $stmt->execute([':mfg' => $manufacturerId, ':code' => $batchCode]);
        $existing = $stmt->fetchColumn();
        if ($existing !== false) {
            return (int) $existing;
        }

        $ins = $this->pdo->prepare(
            'INSERT INTO batches (manufacturer_id, batch_code, facility, production_date, notes, created_at)
             VALUES (:mfg, :code, :fac, :pdate, :notes, :created_at)'
        );
        $ins->execute([
            ':mfg' => $manufacturerId,
            ':code' => $batchCode,
            ':fac' => $facility,
            ':pdate' => $prodDate,
            ':notes' => $notes,
            ':created_at' => dpp_utc_now(),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function insertProduct(array $data): int
    {
        $now = dpp_utc_now();
        $stmt = $this->pdo->prepare(
            'INSERT INTO products (
                product_id, manufacturer_id, current_owner_id, batch_id,
                name, category, brand, manufacture_date, origin, status, condition_status,
                sustainability_notes, internal_notes, qr_payload, created_at, updated_at
             ) VALUES (
                :product_id, :manufacturer_id, :current_owner_id, :batch_id,
                :name, :category, :brand, :manufacture_date, :origin, :status, :condition_status,
                :sustainability_notes, :internal_notes, :qr_payload, :created_at, :updated_at
             )'
        );
        $stmt->execute([
            ':product_id' => $data['product_id'],
            ':manufacturer_id' => $data['manufacturer_id'],
            ':current_owner_id' => $data['current_owner_id'],
            ':batch_id' => $data['batch_id'],
            ':name' => $data['name'],
            ':category' => $data['category'],
            ':brand' => $data['brand'],
            ':manufacture_date' => $data['manufacture_date'],
            ':origin' => $data['origin'],
            ':status' => $data['status'] ?? 'MANUFACTURED',
            ':condition_status' => $data['condition_status'] ?? 'NEW',
            ':sustainability_notes' => $data['sustainability_notes'] ?? null,
            ':internal_notes' => $data['internal_notes'] ?? null,
            ':qr_payload' => $data['qr_payload'],
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateProductDetails(string $productId, array $fields): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE products
             SET name = :name, category = :category, brand = :brand,
                 manufacture_date = :manufacture_date, origin = :origin,
                 sustainability_notes = :sustainability_notes, internal_notes = :internal_notes,
                 updated_at = :updated_at
             WHERE product_id = :pid'
        );
        $stmt->execute([
            ':name' => $fields['name'],
            ':category' => $fields['category'],
            ':brand' => $fields['brand'],
            ':manufacture_date' => $fields['manufacture_date'],
            ':origin' => $fields['origin'],
            ':sustainability_notes' => $fields['sustainability_notes'] ?? null,
            ':internal_notes' => $fields['internal_notes'] ?? null,
            ':updated_at' => dpp_utc_now(),
            ':pid' => $productId,
        ]);
    }

    public function updateLifecycleState(string $productId, string $status, ?string $condition = null, ?int $newOwnerId = null, bool $updateOwner = false): void
    {
        $sql = 'UPDATE products SET status = :status, updated_at = :at';
        $params = [':status' => $status, ':at' => dpp_utc_now(), ':pid' => $productId];

        if ($condition !== null) {
            $sql .= ', condition_status = :cond';
            $params[':cond'] = $condition;
        }
        if ($updateOwner) {
            $sql .= ', current_owner_id = :owner';
            $params[':owner'] = $newOwnerId;
        }
        $sql .= ' WHERE product_id = :pid';
        $this->pdo->prepare($sql)->execute($params);
    }

    public function addDocument(array $doc): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO product_documents (product_id, uploaded_by, doc_type, original_name, stored_path, mime_type, created_at)
             VALUES (:pid, :uid, :dtype, :orig, :path, :mime, :at)'
        );
        $stmt->execute([
            ':pid' => $doc['product_id'],
            ':uid' => $doc['uploaded_by'],
            ':dtype' => $doc['doc_type'] ?? 'CERTIFICATE',
            ':orig' => $doc['original_name'],
            ':path' => $doc['stored_path'],
            ':mime' => $doc['mime_type'],
            ':at' => dpp_utc_now(),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function getDocuments(string $productId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT document_id, product_id, uploaded_by, doc_type, original_name, stored_path, mime_type, created_at
             FROM product_documents
             WHERE product_id = :pid
             ORDER BY created_at DESC'
        );
        $stmt->execute([':pid' => $productId]);
        return $stmt->fetchAll();
    }

    public function listAll(int $limit = 50): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, m.name AS manufacturer_name
             FROM products p
             JOIN users m ON m.user_id = p.manufacturer_id
             ORDER BY p.created_at DESC, p.id DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function listByManufacturer(int $manufacturerId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, m.name AS manufacturer_name
             FROM products p
             JOIN users m ON m.user_id = p.manufacturer_id
             WHERE p.manufacturer_id = :mfg
             ORDER BY p.created_at DESC, p.id DESC'
        );
        $stmt->execute([':mfg' => $manufacturerId]);
        return $stmt->fetchAll();
    }

    public function listByOwner(int $ownerId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, m.name AS manufacturer_name
             FROM products p
             JOIN users m ON m.user_id = p.manufacturer_id
             WHERE p.current_owner_id = :owner
             ORDER BY p.updated_at DESC, p.id DESC'
        );
        $stmt->execute([':owner' => $ownerId]);
        return $stmt->fetchAll();
    }

    public function search(string $query, int $limit = 25): array
    {
        $q = '%' . trim($query) . '%';
        $stmt = $this->pdo->prepare(
            'SELECT p.*, m.name AS manufacturer_name
             FROM products p
             JOIN users m ON m.user_id = p.manufacturer_id
             WHERE p.product_id LIKE :q1 OR p.name LIKE :q2 OR p.brand LIKE :q3 OR p.category LIKE :q4
             ORDER BY p.updated_at DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':q1', $q);
        $stmt->bindValue(':q2', $q);
        $stmt->bindValue(':q3', $q);
        $stmt->bindValue(':q4', $q);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
