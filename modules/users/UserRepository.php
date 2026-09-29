<?php
/**
 * User Data-Access Repository
 */

declare(strict_types=1);

class UserRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findById(int $userId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT user_id, name, username, email, role, organization, is_active, created_at FROM users WHERE user_id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['roles'] = $this->getUserRoles((int) $row['user_id'], (string) $row['role']);
        return $row;
    }

    public function findByIdentifier(string $identifier): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT user_id, name, username, email, password_hash, role, organization, api_token, is_active, created_at
             FROM users
             WHERE username = :u OR email = :e
             LIMIT 1'
        );
        $stmt->execute([':u' => $identifier, ':e' => $identifier]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['roles'] = $this->getUserRoles((int) $row['user_id'], (string) $row['role']);
        return $row;
    }

    public function getUserRoles(int $userId, ?string $fallbackRole = null): array
    {
        $stmt = $this->pdo->prepare('SELECT role FROM user_roles WHERE user_id = :uid ORDER BY role ASC');
        $stmt->execute([':uid' => $userId]);
        $roles = array_column($stmt->fetchAll(), 'role');
        if ($roles === [] && $fallbackRole !== null && $fallbackRole !== '') {
            $roles = [$fallbackRole];
        }
        return array_values(array_unique(array_map('strtoupper', $roles)));
    }

    public function create(array $data): int
    {
        $now = dpp_utc_now();
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (name, username, email, password_hash, role, organization, api_token, is_active, created_at, updated_at)
             VALUES (:name, :username, :email, :password_hash, :role, :organization, :api_token, 1, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':name' => $data['name'],
            ':username' => $data['username'],
            ':email' => $data['email'],
            ':password_hash' => $data['password_hash'],
            ':role' => $data['role'],
            ':organization' => $data['organization'] ?? null,
            ':api_token' => $data['api_token'] ?? bin2hex(random_bytes(24)),
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);
        $userId = (int) $this->pdo->lastInsertId();

        $roles = $data['roles'] ?? [$data['role']];
        $this->replaceRoles($userId, $roles);
        return $userId;
    }

    public function replaceRoles(int $userId, array $roles): void
    {
        $cleanRoles = array_values(array_unique(array_map('strtoupper', $roles)));
        if ($cleanRoles === []) {
            throw new InvalidArgumentException('At least one role is required.');
        }

        $this->pdo->prepare('DELETE FROM user_roles WHERE user_id = :uid')->execute([':uid' => $userId]);
        $now = dpp_utc_now();
        $ins = $this->pdo->prepare('INSERT INTO user_roles (user_id, role, assigned_at) VALUES (:uid, :role, :at)');
        foreach ($cleanRoles as $r) {
            $ins->execute([':uid' => $userId, ':role' => $r, ':at' => $now]);
        }

        $this->pdo->prepare('UPDATE users SET role = :primary, updated_at = :at WHERE user_id = :uid')
            ->execute([':primary' => $cleanRoles[0], ':at' => $now, ':uid' => $userId]);
    }

    public function setActiveStatus(int $userId, bool $active): void
    {
        $this->pdo->prepare('UPDATE users SET is_active = :active, updated_at = :at WHERE user_id = :uid')
            ->execute([':active' => $active ? 1 : 0, ':at' => dpp_utc_now(), ':uid' => $userId]);
    }

    public function listAll(): array
    {
        $rows = $this->pdo->query(
            'SELECT user_id, name, username, email, role, organization, is_active, created_at
             FROM users ORDER BY user_id ASC'
        )->fetchAll();

        foreach ($rows as &$row) {
            $row['roles'] = $this->getUserRoles((int) $row['user_id'], (string) $row['role']);
        }
        return $rows;
    }
}
