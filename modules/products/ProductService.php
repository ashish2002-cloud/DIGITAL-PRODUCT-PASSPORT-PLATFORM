<?php
/**
 * Product Registration & Management Service
 */

declare(strict_types=1);

require_once __DIR__ . '/ProductRepository.php';
require_once dirname(__DIR__) . '/materials/MaterialRepository.php';
require_once dirname(__DIR__) . '/lifecycle/LifecycleService.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

class ProductService
{
    private ProductRepository $repo;
    private MaterialRepository $materialRepo;
    private LifecycleService $lifecycleService;

    public function __construct(private PDO $pdo)
    {
        $this->repo = new ProductRepository($pdo);
        $this->materialRepo = new MaterialRepository($pdo);
        $this->lifecycleService = new LifecycleService($pdo);
    }

    public function createProduct(array $input, array $actingUser, ?array $uploadedDoc = null): array
    {
        if (!dpp_has_role(['MANUFACTURER', 'ADMIN'], $actingUser)) {
            throw new RuntimeException('Only manufacturers or administrators can register products.');
        }

        $name = trim((string) ($input['name'] ?? ''));
        $category = trim((string) ($input['category'] ?? ''));
        $brand = trim((string) ($input['brand'] ?? ($actingUser['organization'] ?: $actingUser['name'])));
        $manufactureDate = trim((string) ($input['manufacture_date'] ?? ''));
        $origin = trim((string) ($input['origin'] ?? ''));
        $sustainabilityNotes = trim((string) ($input['sustainability_notes'] ?? ''));
        $internalNotes = trim((string) ($input['internal_notes'] ?? ''));
        $batchCode = trim((string) ($input['batch_code'] ?? ''));
        $batchFacility = trim((string) ($input['batch_facility'] ?? ''));
        $batchNotes = trim((string) ($input['batch_notes'] ?? ''));

        $errors = [];
        if ($name === '') {
            $errors[] = 'Product name is required.';
        }
        if ($category === '') {
            $errors[] = 'Category is required.';
        }
        if ($brand === '') {
            $errors[] = 'Brand / manufacturer name is required.';
        }
        if (!dpp_validate_date($manufactureDate)) {
            $errors[] = 'Valid manufacturing date (YYYY-MM-DD) is required.';
        }
        if ($origin === '') {
            $errors[] = 'Manufacturing origin is required.';
        }
        if ($errors !== []) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }

        $materials = MaterialRepository::validateMaterials((array) ($input['materials'] ?? []));

        // Enforce unique Product ID (both generated and DB UNIQUE constraint)
        $requestedPid = trim((string) ($input['product_id'] ?? ''));
        if ($requestedPid !== '') {
            if (!dpp_is_valid_product_id_format($requestedPid)) {
                throw new InvalidArgumentException('Invalid Product ID format. Must start with DPP- followed by alphanumeric characters.');
            }
            if ($this->repo->existsByProductId($requestedPid)) {
                throw new InvalidArgumentException("Product ID '{$requestedPid}' already exists.");
            }
            $productId = $requestedPid;
        } else {
            $productId = dpp_generate_product_id();
            $attempts = 0;
            while ($this->repo->existsByProductId($productId) && $attempts < 5) {
                $productId = dpp_generate_product_id();
                $attempts++;
            }
        }

        $qrPayload = dpp_passport_url($productId);
        $mfgId = (int) $actingUser['user_id'];

        dpp_transaction($this->pdo, function () use (
            $mfgId, $batchCode, $batchFacility, $manufactureDate, $batchNotes,
            $productId, $name, $category, $brand, $origin,
            $sustainabilityNotes, $internalNotes, $qrPayload, $materials, $uploadedDoc
        ) {
            $batchId = null;
            if ($batchCode !== '') {
                $batchId = $this->repo->findOrCreateBatch(
                    $mfgId,
                    $batchCode,
                    $batchFacility !== '' ? $batchFacility : null,
                    $manufactureDate,
                    $batchNotes !== '' ? $batchNotes : null
                );
            }

            $this->repo->insertProduct([
                'product_id' => $productId,
                'manufacturer_id' => $mfgId,
                'current_owner_id' => $mfgId,
                'batch_id' => $batchId,
                'name' => $name,
                'category' => $category,
                'brand' => $brand,
                'manufacture_date' => $manufactureDate,
                'origin' => $origin,
                'status' => 'MANUFACTURED',
                'condition_status' => 'NEW',
                'sustainability_notes' => $sustainabilityNotes !== '' ? $sustainabilityNotes : null,
                'internal_notes' => $internalNotes !== '' ? $internalNotes : null,
                'qr_payload' => $qrPayload,
            ]);

            if ($materials !== []) {
                $this->materialRepo->replaceForProduct($productId, $materials);
            }

            if ($uploadedDoc !== null) {
                $this->repo->addDocument([
                    'product_id' => $productId,
                    'uploaded_by' => $mfgId,
                    'doc_type' => 'CERTIFICATE',
                    'original_name' => $uploadedDoc['original_name'],
                    'stored_path' => $uploadedDoc['stored_path'],
                    'mime_type' => $uploadedDoc['mime_type'],
                ]);
            }

            $this->lifecycleService->appendEvent($productId, $mfgId, 'MANUFACTURED', [
                'name' => $name,
                'brand' => $brand,
                'origin' => $origin,
                'batch_code' => $batchCode !== '' ? $batchCode : null,
                'material_count' => count($materials),
            ]);
        });

        return $this->getProductDetails($productId);
    }

    public function updateProduct(string $productId, array $input, array $actingUser): array
    {
        $product = $this->repo->findByProductId($productId);
        if ($product === null) {
            throw new InvalidArgumentException("Product '{$productId}' not found.");
        }
        $isOwnerMfg = (int) $product['manufacturer_id'] === (int) $actingUser['user_id'] && dpp_has_role('MANUFACTURER', $actingUser);
        if (!dpp_is_admin($actingUser) && !$isOwnerMfg) {
            throw new RuntimeException('Only the creating manufacturer or an administrator can edit this product.');
        }

        $name = trim((string) ($input['name'] ?? $product['name']));
        $category = trim((string) ($input['category'] ?? $product['category']));
        $brand = trim((string) ($input['brand'] ?? $product['brand']));
        $manufactureDate = trim((string) ($input['manufacture_date'] ?? $product['manufacture_date']));
        $origin = trim((string) ($input['origin'] ?? $product['origin']));
        $sustainabilityNotes = trim((string) ($input['sustainability_notes'] ?? (string) $product['sustainability_notes']));
        $internalNotes = trim((string) ($input['internal_notes'] ?? (string) $product['internal_notes']));

        if ($name === '' || $category === '' || $brand === '' || !dpp_validate_date($manufactureDate) || $origin === '') {
            throw new InvalidArgumentException('All required product fields must be valid.');
        }

        $hasMaterials = array_key_exists('materials', $input);
        $materials = $hasMaterials ? MaterialRepository::validateMaterials((array) $input['materials']) : null;

        dpp_transaction($this->pdo, function () use (
            $productId, $name, $category, $brand, $manufactureDate, $origin,
            $sustainabilityNotes, $internalNotes, $hasMaterials, $materials
        ) {
            $this->repo->updateProductDetails($productId, [
                'name' => $name,
                'category' => $category,
                'brand' => $brand,
                'manufacture_date' => $manufactureDate,
                'origin' => $origin,
                'sustainability_notes' => $sustainabilityNotes !== '' ? $sustainabilityNotes : null,
                'internal_notes' => $internalNotes !== '' ? $internalNotes : null,
            ]);
            if ($hasMaterials && $materials !== null) {
                $this->materialRepo->replaceForProduct($productId, $materials);
            }
        });

        return $this->getProductDetails($productId);
    }

    public function getProductDetails(string $productId): ?array
    {
        $product = $this->repo->findByProductId($productId);
        if ($product === null) {
            return null;
        }
        $product['materials'] = $this->materialRepo->getByProductId($productId);
        $product['documents'] = $this->repo->getDocuments($productId);
        return $product;
    }

    public function attachDocument(string $productId, array $actingUser, array $uploadedDoc, string $docType = 'CERTIFICATE'): void
    {
        $product = $this->repo->findByProductId($productId);
        if ($product === null) {
            throw new InvalidArgumentException("Product '{$productId}' not found.");
        }
        $isCreator = (int) $product['manufacturer_id'] === (int) $actingUser['user_id'];
        if (!dpp_is_admin($actingUser) && !($isCreator && dpp_has_role('MANUFACTURER', $actingUser))) {
            throw new RuntimeException('Only the manufacturer or admin can attach certificates.');
        }
        $this->repo->addDocument([
            'product_id' => $productId,
            'uploaded_by' => (int) $actingUser['user_id'],
            'doc_type' => $docType,
            'original_name' => $uploadedDoc['original_name'],
            'stored_path' => $uploadedDoc['stored_path'],
            'mime_type' => $uploadedDoc['mime_type'],
        ]);
    }

    public function listForDashboard(array $user): array
    {
        if (dpp_is_admin($user) || dpp_has_role(['REPAIRER', 'RESELLER', 'RECYCLER'], $user)) {
            return $this->repo->listAll(50);
        }
        if (dpp_has_role('MANUFACTURER', $user)) {
            return $this->repo->listByManufacturer((int) $user['user_id']);
        }
        return $this->repo->listByOwner((int) $user['user_id']);
    }

    public function search(string $query): array
    {
        return $this->repo->search($query);
    }
}
