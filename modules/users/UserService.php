<?php
/**
 * User Authentication & Account Management Service
 */

declare(strict_types=1);

require_once __DIR__ . '/UserRepository.php';
require_once dirname(__DIR__, 2) . '/includes/auth.php';

class UserService
{
    private UserRepository $repo;

    public function __construct(private PDO $pdo)
    {
        $this->repo = new UserRepository($pdo);
    }

    public function register(array $input, bool $allowAdminRole = false): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $username = strtolower(trim((string) ($input['username'] ?? '')));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $password = (string) ($input['password'] ?? '');
        $organization = trim((string) ($input['organization'] ?? ''));
        $rolesInput = $input['roles'] ?? [$input['role'] ?? 'CONSUMER'];
        if (!is_array($rolesInput)) {
            $rolesInput = [$rolesInput];
        }

        $errors = [];
        if ($name === '' || mb_strlen($name) < 2) {
            $errors[] = 'Full name must be at least 2 characters.';
        }
        if (!preg_match('/^[a-z0-9_.-]{3,40}$/', $username)) {
            $errors[] = 'Username must be 3-40 characters (letters, numbers, _, ., -).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'A valid email address is required.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }

        $allowed = $allowAdminRole ? DPP_ROLES : DPP_PUBLIC_REGISTER_ROLES;
        $roles = [];
        foreach ($rolesInput as $r) {
            $upper = strtoupper(trim((string) $r));
            if (in_array($upper, $allowed, true)) {
                $roles[] = $upper;
            }
        }
        $roles = array_values(array_unique($roles));
        if ($roles === []) {
            $errors[] = 'Select at least one valid role.';
        }

        if ($this->repo->findByIdentifier($username) !== null) {
            $errors[] = 'Username is already taken.';
        }
        if ($this->repo->findByIdentifier($email) !== null) {
            $errors[] = 'Email is already registered.';
        }

        if ($errors !== []) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }

        $userId = dpp_transaction($this->pdo, function () use ($name, $username, $email, $password, $roles, $organization) {
            return $this->repo->create([
                'name' => $name,
                'username' => $username,
                'email' => $email,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'role' => $roles[0],
                'roles' => $roles,
                'organization' => $organization !== '' ? $organization : null,
            ]);
        });

        return $this->repo->findById($userId);
    }

    public function authenticate(string $identifier, string $password): array
    {
        $identifier = trim($identifier);
        if ($identifier === '' || $password === '') {
            throw new InvalidArgumentException('Username/email and password are required.');
        }
        $user = $this->repo->findByIdentifier($identifier);
        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            throw new RuntimeException('Invalid credentials.');
        }
        if ((int) $user['is_active'] !== 1) {
            throw new RuntimeException('This account is deactivated. Contact an administrator.');
        }
        unset($user['password_hash']);
        return $user;
    }

    public function updateUserRoles(int $targetUserId, array $roles, array $actingUser): void
    {
        if (!dpp_is_admin($actingUser)) {
            throw new RuntimeException('Only administrators may modify user roles.');
        }
        $valid = [];
        foreach ($roles as $r) {
            $u = strtoupper(trim((string) $r));
            if (in_array($u, DPP_ROLES, true)) {
                $valid[] = $u;
            }
        }
        if ($valid === []) {
            throw new InvalidArgumentException('At least one valid role must be assigned.');
        }
        dpp_transaction($this->pdo, function () use ($targetUserId, $valid) {
            $this->repo->replaceRoles($targetUserId, $valid);
        });
    }

    public function setActiveStatus(int $targetUserId, bool $active, array $actingUser): void
    {
        if (!dpp_is_admin($actingUser)) {
            throw new RuntimeException('Only administrators may change account status.');
        }
        if ($targetUserId === (int) $actingUser['user_id'] && !$active) {
            throw new InvalidArgumentException('You cannot deactivate your own admin account.');
        }
        $this->repo->setActiveStatus($targetUserId, $active);
    }

    public function listUsers(): array
    {
        return $this->repo->listAll();
    }

    public function findByIdentifier(string $identifier): ?array
    {
        $user = $this->repo->findByIdentifier(trim($identifier));
        if ($user !== null) {
            unset($user['password_hash'], $user['api_token']);
        }
        return $user;
    }
}
