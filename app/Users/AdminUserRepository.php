<?php
declare(strict_types=1);

namespace InfinityBlog\Users;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;

final class AdminUserRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** @return array{users: list<array<string, mixed>>, total: int} */
    public function listAuthors(int $page, int $perPage): array
    {
        $total = (int) $this->pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('user', 'author')")->fetchColumn();
        $statement = $this->pdo->prepare(
            "SELECT id, username, display_name, role, status, must_change_password, last_login_at, created_at, updated_at " .
            "FROM users WHERE role IN ('user', 'author') ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset"
        );
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        return [
            'users' => array_map(static fn (array $row): array => self::mapSafeUser($row), $statement->fetchAll(PDO::FETCH_ASSOC)),
            'total' => $total,
        ];
    }

    /**
     * List all accounts (including admins and authors) with search, role/status filtering, and activity counts.
     *
     * @return array{users: list<array<string, mixed>>, total: int}
     */
    public function listAllUsersForAdmin(string $search = '', string $roleFilter = '', string $statusFilter = '', int $page = 1, int $perPage = 100): array
    {
        $where = [];
        $params = [];

        if (trim($search) !== '') {
            $qVal = '%' . trim($search) . '%';
            $where[] = '(u.username LIKE :q1 OR u.display_name LIKE :q2 OR COALESCE(u.email, \'\') LIKE :q3)';
            $params[':q1'] = $qVal;
            $params[':q2'] = $qVal;
            $params[':q3'] = $qVal;
        }
        if (in_array($roleFilter, ['admin', 'user', 'author'], true)) {
            $where[] = 'u.role = :role';
            $params[':role'] = $roleFilter;
        }
        if (in_array($statusFilter, ['active', 'inactive'], true)) {
            $where[] = 'u.status = :status';
            $params[':status'] = $statusFilter;
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM users u {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $offset = max(0, ($page - 1) * $perPage);
        $sql = "SELECT u.id, u.username, u.display_name, u.email, u.role, u.status, u.profile_visibility, " .
            "u.must_change_password, u.last_login_at, u.created_at, u.updated_at, " .
            "(SELECT COUNT(*) FROM posts p WHERE p.author_id = u.id) AS post_count " .
            "FROM users u {$whereSql} ORDER BY CASE WHEN u.role = 'admin' THEN 0 ELSE 1 END ASC, u.id DESC LIMIT " . max(1, min(200, $perPage)) . " OFFSET " . $offset;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $users = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $mapped = self::mapSafeUser($row);
            $mapped['email'] = $row['email'] ?? null;
            $mapped['profile_visibility'] = (string) ($row['profile_visibility'] ?? 'public');
            $mapped['post_count'] = (int) ($row['post_count'] ?? 0);
            $users[] = $mapped;
        }

        return ['users' => $users, 'total' => $total];
    }

    /** @return array<string, mixed>|null */
    public function findUserForAdminDetail(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, username, display_name, email, bio, location, interests, website, " .
            "avatar_path, banner_path, profile_visibility, role, status, must_change_password, " .
            "last_login_at, created_at, updated_at FROM users WHERE id = :id LIMIT 1"
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed> */
    public function setRole(int $userId, string $role, int $actorId): array
    {
        if (!in_array($role, ['user', 'admin'], true)) {
            throw new \InvalidArgumentException('Role must be user or admin.');
        }
        if ($userId === $actorId && $role !== 'admin') {
            throw new \InvalidArgumentException('You cannot remove your own administrator role.');
        }

        $this->begin();
        try {
            $stmt = $this->pdo->prepare('SELECT id, role FROM users WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $userId]);
            $current = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($current)) {
                throw new AccountNotFoundException();
            }

            $upd = $this->pdo->prepare('UPDATE users SET role = :role, auth_version = auth_version + 1, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
            $upd->execute([':role' => $role, ':id' => $userId]);
            $this->writeAudit('user.role_updated', $userId, $actorId, ['from' => $current['role'], 'to' => $role]);

            $updated = $this->findUserForAdminDetail($userId);
            $this->pdo->commit();
            return $updated ?? [];
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    /** @return array<string, mixed>|null */
    public function findAuthor(int $userId): ?array
    {
        $statement = $this->pdo->prepare(
            "SELECT id, username, display_name, role, status, must_change_password, last_login_at, created_at, updated_at " .
            "FROM users WHERE id = :id AND role IN ('user', 'author') LIMIT 1"
        );
        $statement->execute(['id' => $userId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::mapSafeUser($row) : null;
    }

    /** @return array<string, mixed> */
    public function createAuthor(string $username, string $displayName, string $passwordHash, int $actorId): array
    {
        $this->begin();
        try {
            $insert = $this->pdo->prepare(
                "INSERT INTO users (username, display_name, password_hash, role, status) " .
                "VALUES (:username, :display_name, :password_hash, 'user', 'active')"
            );
            try {
                $insert->execute([
                    'username' => $username,
                    'display_name' => $displayName,
                    'password_hash' => $passwordHash,
                ]);
            } catch (PDOException $exception) {
                if (self::isUsernameConflict($exception)) {
                    throw new AccountConflictException();
                }
                throw $exception;
            }
            $userId = (int) $this->pdo->lastInsertId();
            $this->writeAudit('user.created', $userId, $actorId, ['username' => $username, 'role' => 'user']);
            $user = $this->findAuthor($userId);
            if ($user === null) {
                throw new RuntimeException('The new author account could not be loaded.');
            }
            $this->pdo->commit();
            return $user;
        } catch (Throwable $exception) {
            $this->rollback();
            throw $exception;
        }
    }

    /** @param array{display_name?: string, password_hash?: string} $changes
     *  @return array<string, mixed>
     */
    public function updateAuthor(int $userId, array $changes, int $actorId): array
    {
        $this->begin();
        try {
            $current = $this->findAuthorForUpdate($userId);
            if ($current === null) {
                throw new AccountNotFoundException();
            }
            $sets = [];
            $parameters = ['id' => $userId];
            if (array_key_exists('display_name', $changes)) {
                $sets[] = 'display_name = :display_name';
                $parameters['display_name'] = $changes['display_name'];
            }
            if (array_key_exists('password_hash', $changes)) {
                $sets[] = 'password_hash = :password_hash';
                $sets[] = 'auth_version = auth_version + 1';
                $parameters['password_hash'] = $changes['password_hash'];
            }
            $sets[] = 'updated_at = :updated_at';
            $parameters['updated_at'] = gmdate('Y-m-d H:i:s');
            $update = $this->pdo->prepare(
                "UPDATE users SET " . implode(', ', $sets) . " WHERE id = :id AND role IN ('user', 'author')"
            );
            $update->execute($parameters);
            $this->writeAudit(
                array_key_exists('password_hash', $changes) ? 'user.password_reset' : 'user.updated',
                $userId,
                $actorId,
                ['fields' => array_map(static fn (string $field): string => $field === 'password_hash' ? 'password' : $field, array_keys($changes))]
            );
            $user = $this->findAuthor($userId);
            if ($user === null) {
                throw new AccountNotFoundException();
            }
            $this->pdo->commit();
            return $user;
        } catch (Throwable $exception) {
            $this->rollback();
            throw $exception;
        }
    }

    /** @return array<string, mixed> */
    public function setActive(int $userId, bool $active, int $actorId): array
    {
        $this->begin();
        try {
            $current = $this->findAuthorForUpdate($userId);
            if ($current === null) {
                throw new AccountNotFoundException();
            }
            $status = $active ? 'active' : 'inactive';
            if ($current['status'] === $status) {
                $this->pdo->commit();
                return $current;
            }
            $update = $this->pdo->prepare(
                "UPDATE users SET status = :status, auth_version = auth_version + 1, updated_at = :updated_at " .
                "WHERE id = :id AND role IN ('user', 'author')"
            );
            $update->execute([
                'status' => $status,
                'updated_at' => gmdate('Y-m-d H:i:s'),
                'id' => $userId,
            ]);
            $this->writeAudit(
                $active ? 'user.activated' : 'user.deactivated',
                $userId,
                $actorId,
                ['username' => $current['username']]
            );
            $user = $this->findAuthor($userId);
            if ($user === null) {
                throw new AccountNotFoundException();
            }
            $this->pdo->commit();
            return $user;
        } catch (Throwable $exception) {
            $this->rollback();
            throw $exception;
        }
    }

    /** @return array<string, mixed>|null */
    private function findAuthorForUpdate(int $userId): ?array
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $lock = $driver === 'mysql' ? ' FOR UPDATE' : '';
        $statement = $this->pdo->prepare(
            "SELECT id, username, display_name, role, status, must_change_password, last_login_at, created_at, updated_at " .
            "FROM users WHERE id = :id AND role IN ('user', 'author') LIMIT 1" . $lock
        );
        $statement->execute(['id' => $userId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::mapSafeUser($row) : null;
    }

    private function writeAudit(string $action, int $userId, int $actorId, array $metadata): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, metadata) ' .
            'VALUES (:actor_id, :action, \'user\', :entity_id, :metadata)'
        );
        $statement->execute([
            'actor_id' => $actorId,
            'action' => $action,
            'entity_id' => $userId,
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        ]);
    }

    private function begin(): void
    {
        if ($this->pdo->inTransaction() || !$this->pdo->beginTransaction()) {
            throw new RuntimeException('The account operation could not begin.');
        }
    }

    private function rollback(): void
    {
        if (!$this->pdo->inTransaction()) {
            return;
        }
        try {
            $this->pdo->rollBack();
        } catch (Throwable) {
            // Preserve the original failure; callers receive only a generic API error.
        }
    }

    private static function isUsernameConflict(PDOException $exception): bool
    {
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);
        $message = strtolower((string) ($exception->errorInfo[2] ?? $exception->getMessage()));
        return ($driverCode === 1062 && str_contains($message, 'uq_users_username'))
            || ($driverCode === 19 && str_contains($message, 'unique constraint failed: users.username'));
    }

    /** @param array<string, mixed> $row
     *  @return array<string, mixed>
     */
    private static function mapSafeUser(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'username' => (string) $row['username'],
            'display_name' => (string) $row['display_name'],
            'role' => (string) $row['role'],
            'status' => (string) $row['status'],
            'must_change_password' => (bool) $row['must_change_password'],
            'last_login_at' => $row['last_login_at'] === null ? null : (string) $row['last_login_at'],
            'created_at' => (string) $row['created_at'],
            'updated_at' => (string) $row['updated_at'],
        ];
    }
}
