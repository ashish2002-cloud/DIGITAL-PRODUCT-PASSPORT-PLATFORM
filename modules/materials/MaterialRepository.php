<?php
/**
 * Material Composition Data-Access Repository
 */

declare(strict_types=1);

class MaterialRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function getByProductId(string $productId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT material_id, product_id, material_type, percentage, source, is_recycled, created_at
             FROM materials
             WHERE product_id = :pid
             ORDER BY percentage DESC, material_id ASC'
        );
        $stmt->execute([':pid' => $productId]);
        return $stmt->fetchAll();
    }

    public function replaceForProduct(string $productId, array $materials): void
    {
        $this->pdo->prepare('DELETE FROM materials WHERE product_id = :pid')->execute([':pid' => $productId]);

        $now = dpp_utc_now();
        $stmt = $this->pdo->prepare(
            'INSERT INTO materials (product_id, material_type, percentage, source, is_recycled, created_at)
             VALUES (:pid, :type, :pct, :src, :rec, :created_at)'
        );
        foreach ($materials as $mat) {
            $stmt->execute([
                ':pid' => $productId,
                ':type' => $mat['material_type'],
                ':pct' => round((float) $mat['percentage'], 2),
                ':src' => $mat['source'],
                ':rec' => !empty($mat['is_recycled']) ? 1 : 0,
                ':created_at' => $now,
            ]);
        }
    }

    public static function validateMaterials(array $rawMaterials): array
    {
        $cleaned = [];
        $totalPct = 0.0;
        foreach ($rawMaterials as $item) {
            $type = trim((string) ($item['material_type'] ?? ''));
            $pctRaw = $item['percentage'] ?? '';
            $source = trim((string) ($item['source'] ?? ''));
            $isRecycled = !empty($item['is_recycled']);

            if ($type === '' && ($pctRaw === '' || $pctRaw === null) && $source === '') {
                continue;
            }
            if ($type === '') {
                throw new InvalidArgumentException('Each material entry requires a material type.');
            }
            if (!is_numeric($pctRaw) || (float) $pctRaw <= 0 || (float) $pctRaw > 100) {
                throw new InvalidArgumentException("Material '{$type}' percentage must be between 0.01 and 100.");
            }
            if ($source === '') {
                throw new InvalidArgumentException("Material '{$type}' requires a source.");
            }
            $pct = round((float) $pctRaw, 2);
            $totalPct += $pct;
            $cleaned[] = [
                'material_type' => $type,
                'percentage' => $pct,
                'source' => $source,
                'is_recycled' => $isRecycled,
            ];
        }

        if ($totalPct > 100.001) {
            throw new InvalidArgumentException("Total material percentage ({$totalPct}%) cannot exceed 100%.");
        }
        return $cleaned;
    }
}
