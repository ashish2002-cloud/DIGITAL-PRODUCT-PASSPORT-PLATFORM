<?php
/**
 * Repair & Service Management Service
 */

declare(strict_types=1);

require_once __DIR__ . '/RepairRepository.php';
require_once dirname(__DIR__) . '/products/ProductRepository.php';
require_once dirname(__DIR__) . '/lifecycle/LifecycleService.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

class RepairService
{
    private RepairRepository $repo;
    private ProductRepository $productRepo;
    private LifecycleService $lifecycleService;

    public function __construct(private PDO $pdo)
    {
        $this->repo = new RepairRepository($pdo);
        $this->productRepo = new ProductRepository($pdo);
        $this->lifecycleService = new LifecycleService($pdo);
    }

    public function recordRepair(string $productId, array $input, array $actingUser): array
    {
        if (!dpp_has_role(['REPAIRER', 'ADMIN'], $actingUser)) {
            throw new RuntimeException('Only authorized repairers or administrators can record repair events.');
        }

        $product = $this->productRepo->findByProductId($productId);
        if ($product === null) {
            throw new InvalidArgumentException("Product '{$productId}' not found.");
        }
        if ($product['status'] === 'RECYCLED') {
            throw new InvalidArgumentException('Cannot record a repair on a recycled product.');
        }

        $repairDate = trim((string) ($input['repair_date'] ?? gmdate('Y-m-d')));
        $description = trim((string) ($input['description'] ?? ''));
        $partsReplaced = trim((string) ($input['parts_replaced'] ?? ''));
        $conditionAfter = strtoupper(trim((string) ($input['condition_after'] ?? '')));

        $errors = [];
        if (!dpp_validate_date($repairDate)) {
            $errors[] = 'Valid repair date (YYYY-MM-DD) is required.';
        }
        if ($description === '') {
            $errors[] = 'Repair description is required.';
        }
        if ($conditionAfter === '') {
            $errors[] = 'Product condition after service is required.';
        }
        if ($errors !== []) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }

        $repairerId = (int) $actingUser['user_id'];

        $repairId = dpp_transaction($this->pdo, function () use (
            $productId, $repairerId, $repairDate, $description, $partsReplaced, $conditionAfter
        ) {
            $rid = $this->repo->insertRepair([
                'product_id' => $productId,
                'repairer_id' => $repairerId,
                'repair_date' => $repairDate,
                'description' => $description,
                'parts_replaced' => $partsReplaced !== '' ? $partsReplaced : null,
                'condition_after' => $conditionAfter,
            ]);

            $this->productRepo->updateLifecycleState($productId, 'REPAIRED', $conditionAfter);

            $this->lifecycleService->appendEvent($productId, $repairerId, 'REPAIRED', [
                'repair_id' => $rid,
                'repair_date' => $repairDate,
                'description' => $description,
                'parts_replaced' => $partsReplaced !== '' ? $partsReplaced : null,
                'condition_after' => $conditionAfter,
            ]);

            return $rid;
        });

        return [
            'repair_id' => $repairId,
            'product_id' => $productId,
            'repair_date' => $repairDate,
            'condition_after' => $conditionAfter,
            'status' => 'REPAIRED',
        ];
    }

    public function getRepairs(string $productId): array
    {
        return $this->repo->getByProductId($productId);
    }
}
