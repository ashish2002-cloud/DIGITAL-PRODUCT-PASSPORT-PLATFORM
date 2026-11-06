<?php
/**
 * Ownership Transfer Service
 * Enforces owner/authorized actor permissions and records transfer + lifecycle event atomically.
 */

declare(strict_types=1);

require_once __DIR__ . '/OwnershipRepository.php';
require_once dirname(__DIR__) . '/products/ProductRepository.php';
require_once dirname(__DIR__) . '/users/UserRepository.php';
require_once dirname(__DIR__) . '/lifecycle/LifecycleService.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

class OwnershipService
{
    private OwnershipRepository $repo;
    private ProductRepository $productRepo;
    private UserRepository $userRepo;
    private LifecycleService $lifecycleService;

    public function __construct(private PDO $pdo)
    {
        $this->repo = new OwnershipRepository($pdo);
        $this->productRepo = new ProductRepository($pdo);
        $this->userRepo = new UserRepository($pdo);
        $this->lifecycleService = new LifecycleService($pdo);
    }

    public function transferOwnership(string $productId, string $toIdentifier, array $actingUser, string $notes = '', string $eventType = 'SOLD'): array
    {
        $product = $this->productRepo->findByProductId($productId);
        if ($product === null) {
            throw new InvalidArgumentException("Product '{$productId}' not found.");
        }
        if ($product['status'] === 'RECYCLED') {
            throw new InvalidArgumentException('Cannot transfer ownership of a product that has already been recycled.');
        }

        $actorId = (int) $actingUser['user_id'];
        $currentOwnerId = $product['current_owner_id'] !== null ? (int) $product['current_owner_id'] : null;

        $isCurrentOwner = ($currentOwnerId !== null && $currentOwnerId === $actorId);
        $isReseller = dpp_has_role('RESELLER', $actingUser);
        $isAdmin = dpp_is_admin($actingUser);

        if (!$isCurrentOwner && !$isReseller && !$isAdmin) {
            throw new RuntimeException('Only the current owner, an authorized reseller, or an administrator can transfer ownership.');
        }

        $targetUser = $this->userRepo->findByIdentifier(trim($toIdentifier));
        if ($targetUser === null) {
            throw new InvalidArgumentException("Destination user '{$toIdentifier}' not found.");
        }
        if ((int) $targetUser['is_active'] !== 1) {
            throw new InvalidArgumentException('Destination user account is inactive.');
        }

        $toOwnerId = (int) $targetUser['user_id'];
        if ($currentOwnerId !== null && $toOwnerId === $currentOwnerId) {
            throw new InvalidArgumentException('Destination owner is already the current owner of this product.');
        }

        $normalizedEventType = strtoupper($eventType) === 'RESOLD' ? 'RESOLD' : 'SOLD';
        if ($normalizedEventType === 'RESOLD' && !dpp_has_role(['RESELLER', 'ADMIN'], $actingUser)) {
            $normalizedEventType = 'SOLD';
        }

        $now = dpp_utc_now();

        $transferId = dpp_transaction($this->pdo, function () use (
            $productId, $currentOwnerId, $toOwnerId, $actorId, $now, $notes, $normalizedEventType
        ) {
            $tid = $this->repo->insertTransfer([
                'product_id' => $productId,
                'from_owner_id' => $currentOwnerId,
                'to_owner_id' => $toOwnerId,
                'initiated_by' => $actorId,
                'transfer_date' => $now,
                'notes' => trim($notes) !== '' ? trim($notes) : null,
            ]);

            $this->productRepo->updateLifecycleState($productId, $normalizedEventType, null, $toOwnerId, true);

            $this->lifecycleService->appendEvent($productId, $actorId, $normalizedEventType, [
                'transfer_id' => $tid,
                'from_owner_id' => $currentOwnerId,
                'to_owner_id' => $toOwnerId,
                'notes' => trim($notes) !== '' ? trim($notes) : null,
            ], $now);

            return $tid;
        });

        return [
            'transfer_id' => $transferId,
            'product_id' => $productId,
            'from_owner_id' => $currentOwnerId,
            'to_owner_id' => $toOwnerId,
            'transfer_date' => $now,
            'status' => $normalizedEventType,
        ];
    }

    public function getHistory(string $productId): array
    {
        return $this->repo->getHistoryByProductId($productId);
    }
}
