<?php
/**
 * Resale & Recycling Management Service
 */

declare(strict_types=1);

require_once __DIR__ . '/RecyclingRepository.php';
require_once dirname(__DIR__) . '/products/ProductRepository.php';
require_once dirname(__DIR__) . '/ownership/OwnershipService.php';
require_once dirname(__DIR__) . '/lifecycle/LifecycleService.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

class RecyclingService
{
    private RecyclingRepository $repo;
    private ProductRepository $productRepo;
    private LifecycleService $lifecycleService;

    public function __construct(private PDO $pdo)
    {
        $this->repo = new RecyclingRepository($pdo);
        $this->productRepo = new ProductRepository($pdo);
        $this->lifecycleService = new LifecycleService($pdo);
    }

    public function recordResale(string $productId, array $input, array $actingUser): array
    {
        if (!dpp_has_role(['RESELLER', 'ADMIN'], $actingUser)) {
            throw new RuntimeException('Only authorized resellers or administrators can record resale events.');
        }

        $product = $this->productRepo->findByProductId($productId);
        if ($product === null) {
            throw new InvalidArgumentException("Product '{$productId}' not found.");
        }
        if ($product['status'] === 'RECYCLED') {
            throw new InvalidArgumentException('Cannot resell a product that has already been recycled.');
        }

        $conditionGrade = strtoupper(trim((string) ($input['condition_grade'] ?? $product['condition_status'])));
        $notes = trim((string) ($input['notes'] ?? ''));
        $buyerIdentifier = trim((string) ($input['to_owner'] ?? ''));

        if ($buyerIdentifier !== '') {
            $ownershipService = new OwnershipService($this->pdo);
            $transfer = $ownershipService->transferOwnership($productId, $buyerIdentifier, $actingUser, $notes, 'RESOLD');
            if ($conditionGrade !== '') {
                $this->productRepo->updateLifecycleState($productId, 'RESOLD', $conditionGrade);
            }
            return $transfer;
        }

        $actorId = (int) $actingUser['user_id'];
        $event = dpp_transaction($this->pdo, function () use ($productId, $actorId, $conditionGrade, $notes, $actingUser) {
            $this->productRepo->updateLifecycleState($productId, 'RESOLD', $conditionGrade !== '' ? $conditionGrade : null);
            return $this->lifecycleService->appendEvent($productId, $actorId, 'RESOLD', [
                'reseller' => $actingUser['organization'] ?: $actingUser['name'],
                'condition_grade' => $conditionGrade !== '' ? $conditionGrade : null,
                'notes' => $notes !== '' ? $notes : null,
            ]);
        });

        return [
            'product_id' => $productId,
            'status' => 'RESOLD',
            'event' => $event,
        ];
    }

    public function recordRecycling(string $productId, array $input, array $actingUser): array
    {
        if (!dpp_has_role(['RECYCLER', 'ADMIN'], $actingUser)) {
            throw new RuntimeException('Only authorized recyclers or administrators can record recycling/disposal events.');
        }

        $product = $this->productRepo->findByProductId($productId);
        if ($product === null) {
            throw new InvalidArgumentException("Product '{$productId}' not found.");
        }

        $recyclingDate = trim((string) ($input['recycling_date'] ?? gmdate('Y-m-d')));
        $method = trim((string) ($input['method'] ?? ''));
        $recoveryRaw = $input['recovery_percentage'] ?? null;
        $notes = trim((string) ($input['notes'] ?? ''));

        $errors = [];
        if (!dpp_validate_date($recyclingDate)) {
            $errors[] = 'Valid recycling date (YYYY-MM-DD) is required.';
        }
        if ($method === '') {
            $errors[] = 'Recycling / disposal method is required.';
        }
        $recoveryPct = null;
        if ($recoveryRaw !== null && $recoveryRaw !== '') {
            if (!is_numeric($recoveryRaw) || (float) $recoveryRaw < 0 || (float) $recoveryRaw > 100) {
                $errors[] = 'Recovery percentage must be between 0 and 100.';
            } else {
                $recoveryPct = round((float) $recoveryRaw, 2);
            }
        }
        if ($errors !== []) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }

        $recyclerId = (int) $actingUser['user_id'];

        $recId = dpp_transaction($this->pdo, function () use (
            $productId, $recyclerId, $recyclingDate, $method, $recoveryPct, $notes
        ) {
            $id = $this->repo->insertRecycling([
                'product_id' => $productId,
                'recycler_id' => $recyclerId,
                'recycling_date' => $recyclingDate,
                'method' => $method,
                'recovery_percentage' => $recoveryPct,
                'notes' => $notes !== '' ? $notes : null,
            ]);

            $this->productRepo->updateLifecycleState($productId, 'RECYCLED', 'RECYCLED');

            $this->lifecycleService->appendEvent($productId, $recyclerId, 'RECYCLED', [
                'recycling_id' => $id,
                'recycling_date' => $recyclingDate,
                'method' => $method,
                'recovery_percentage' => $recoveryPct,
                'notes' => $notes !== '' ? $notes : null,
            ]);

            return $id;
        });

        return [
            'recycling_id' => $recId,
            'product_id' => $productId,
            'recycling_date' => $recyclingDate,
            'method' => $method,
            'recovery_percentage' => $recoveryPct,
            'status' => 'RECYCLED',
        ];
    }

    public function getRecyclingRecords(string $productId): array
    {
        return $this->repo->getByProductId($productId);
    }
}
