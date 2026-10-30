<?php
/**
 * Lifecycle & Provenance Service
 * Manages append-oriented lifecycle events and SHA-256 tamper-evident event hash chains.
 */

declare(strict_types=1);

require_once __DIR__ . '/LifecycleRepository.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

class LifecycleService
{
    public const EVENT_TYPES = [
        'MANUFACTURED',
        'SOLD',
        'REPAIRED',
        'RESOLD',
        'RECYCLED',
    ];

    public const EVENT_ROLE_MATRIX = [
        'MANUFACTURED' => ['MANUFACTURER', 'ADMIN'],
        'SOLD' => ['MANUFACTURER', 'CONSUMER', 'RESELLER', 'ADMIN'],
        'REPAIRED' => ['REPAIRER', 'ADMIN'],
        'RESOLD' => ['RESELLER', 'ADMIN'],
        'RECYCLED' => ['RECYCLER', 'ADMIN'],
    ];

    private LifecycleRepository $repo;

    public function __construct(private PDO $pdo)
    {
        $this->repo = new LifecycleRepository($pdo);
    }

    public static function genesisHash(): string
    {
        return str_repeat('0', 64);
    }

    public static function canonicalizeData(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $data;
        }
        $isAssoc = array_keys($data) !== range(0, count($data) - 1);
        if ($isAssoc) {
            ksort($data);
        }
        foreach ($data as $k => $v) {
            $data[$k] = self::canonicalizeData($v);
        }
        return $data;
    }

    public static function computeEventHash(
        string $productId,
        string $eventType,
        int $actorId,
        string $eventDataJson,
        string $timestamp,
        string $previousHash
    ): string {
        $payload = json_encode([
            'product_id' => $productId,
            'event_type' => $eventType,
            'actor_id' => $actorId,
            'event_data' => $eventDataJson,
            'event_timestamp' => $timestamp,
            'previous_hash' => $previousHash,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return hash('sha256', (string) $payload);
    }

    public function appendEventForUser(
        string $productId,
        array $actingUser,
        string $eventType,
        array $eventData = [],
        ?string $timestamp = null
    ): array {
        $type = strtoupper(trim($eventType));
        if (!in_array($type, self::EVENT_TYPES, true)) {
            throw new InvalidArgumentException("Unsupported lifecycle event type '{$eventType}'. Allowed: " . implode(', ', self::EVENT_TYPES));
        }

        $allowedRoles = self::EVENT_ROLE_MATRIX[$type] ?? ['ADMIN'];
        if (!dpp_has_role($allowedRoles, $actingUser)) {
            throw new RuntimeException("Role not authorized to record {$type} events.");
        }

        return $this->appendEvent($productId, (int) $actingUser['user_id'], $type, $eventData, $timestamp);
    }

    public function appendEvent(
        string $productId,
        int $actorId,
        string $eventType,
        array $eventData = [],
        ?string $timestamp = null
    ): array {
        $type = strtoupper(trim($eventType));
        if (!in_array($type, self::EVENT_TYPES, true)) {
            throw new InvalidArgumentException("Unsupported lifecycle event type '{$eventType}'.");
        }

        $ts = $timestamp ?? dpp_utc_now();
        $canonicalJson = json_encode(self::canonicalizeData($eventData), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($canonicalJson === false) {
            $canonicalJson = '{}';
        }

        $previousHash = $this->repo->getLastEventHash($productId) ?? self::genesisHash();
        $eventHash = self::computeEventHash($productId, $type, $actorId, $canonicalJson, $ts, $previousHash);

        $eventId = $this->repo->insertEvent([
            'product_id' => $productId,
            'actor_id' => $actorId,
            'event_type' => $type,
            'event_data' => $canonicalJson,
            'event_timestamp' => $ts,
            'previous_hash' => $previousHash,
            'event_hash' => $eventHash,
        ]);

        return [
            'event_id' => $eventId,
            'product_id' => $productId,
            'actor_id' => $actorId,
            'event_type' => $type,
            'event_data' => json_decode($canonicalJson, true) ?? [],
            'event_timestamp' => $ts,
            'previous_hash' => $previousHash,
            'event_hash' => $eventHash,
        ];
    }

    public function getTimeline(string $productId): array
    {
        $rows = $this->repo->getChronologicalEvents($productId);
        foreach ($rows as &$row) {
            $decoded = json_decode((string) $row['event_data'], true);
            $row['event_data_parsed'] = is_array($decoded) ? $decoded : [];
        }
        return $rows;
    }

    /**
     * Verifies the tamper-evident SHA-256 hash chain for all lifecycle events of a product.
     */
    public function verifyChain(string $productId): array
    {
        $events = $this->repo->getChronologicalEvents($productId);
        $expectedPrev = self::genesisHash();
        $tamperedIds = [];
        $latestHash = null;

        foreach ($events as $ev) {
            $computed = self::computeEventHash(
                (string) $ev['product_id'],
                (string) $ev['event_type'],
                (int) $ev['actor_id'],
                (string) $ev['event_data'],
                (string) $ev['event_timestamp'],
                (string) $ev['previous_hash']
            );

            $prevMatches = hash_equals($expectedPrev, (string) $ev['previous_hash']);
            $hashMatches = hash_equals($computed, (string) $ev['event_hash']);

            if (!$prevMatches || !$hashMatches) {
                $tamperedIds[] = (int) $ev['event_id'];
            }

            $expectedPrev = (string) $ev['event_hash'];
            $latestHash = (string) $ev['event_hash'];
        }

        return [
            'valid' => count($events) > 0 && $tamperedIds === [],
            'has_events' => count($events) > 0,
            'event_count' => count($events),
            'tampered_event_ids' => $tamperedIds,
            'latest_hash' => $latestHash,
        ];
    }
}
