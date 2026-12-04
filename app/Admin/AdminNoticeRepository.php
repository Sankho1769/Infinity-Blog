<?php
declare(strict_types=1);

namespace InfinityBlog\Admin;

use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Manages official platform notices published exclusively by administrators.
 */
final class AdminNoticeRepository
{
    public const ALLOWED_SEVERITIES = ['info', 'important', 'warning', 'maintenance'];
    public const ALLOWED_AUDIENCES = ['all', 'authors', 'readers'];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Create and publish a new official admin notice.
     *
     * @return array<string, mixed>
     */
    public function createNotice(
        int $adminId,
        string $title,
        string $body,
        string $severity = 'info',
        string $audience = 'all',
        bool $isPinned = false,
        ?string $expiresAt = null
    ): array {
        $title = trim($title);
        $body = trim($body);
        if ($title === '' || mb_strlen($title) > 180) {
            throw new InvalidArgumentException('Notice title is required and must be 180 characters or fewer.');
        }
        if ($body === '' || mb_strlen($body) > 4000) {
            throw new InvalidArgumentException('Notice message is required and must be 4000 characters or fewer.');
        }

        $severity = in_array($severity, self::ALLOWED_SEVERITIES, true) ? $severity : 'info';
        $audience = in_array($audience, self::ALLOWED_AUDIENCES, true) ? $audience : 'all';

        $cleanExpires = null;
        if ($expiresAt !== null && trim($expiresAt) !== '') {
            $ts = strtotime(trim($expiresAt));
            if ($ts === false) {
                throw new InvalidArgumentException('Invalid expiration date format.');
            }
            $cleanExpires = gmdate('Y-m-d H:i:s', $ts);
        }

        $now = gmdate('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'INSERT INTO admin_notices (admin_id, title, body, severity, audience, is_pinned, is_active, expires_at, created_at, updated_at) ' .
            'VALUES (:admin_id, :title, :body, :severity, :audience, :is_pinned, 1, :expires_at, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':admin_id' => $adminId,
            ':title' => $title,
            ':body' => $body,
            ':severity' => $severity,
            ':audience' => $audience,
            ':is_pinned' => $isPinned ? 1 : 0,
            ':expires_at' => $cleanExpires,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);

        $noticeId = (int) $this->pdo->lastInsertId();
        $this->recordAudit($adminId, 'admin.notice_published', $noticeId, [
            'title' => $title,
            'severity' => $severity,
            'audience' => $audience,
        ]);

        return $this->findById($noticeId) ?? [
            'id' => $noticeId,
            'admin_id' => $adminId,
            'title' => $title,
            'body' => $body,
            'severity' => $severity,
            'audience' => $audience,
            'is_pinned' => $isPinned ? 1 : 0,
            'is_active' => 1,
            'expires_at' => $cleanExpires,
            'created_at' => $now,
        ];
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT n.*, u.username AS admin_username, u.display_name AS admin_display_name ' .
                'FROM admin_notices n LEFT JOIN users u ON u.id = n.admin_id WHERE n.id = :id LIMIT 1'
            );
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return list<array<string, mixed>> */
    public function listAll(int $limit = 30): array
    {
        $limit = max(1, min(100, $limit));
        try {
            $stmt = $this->pdo->query(
                "SELECT n.*, u.username AS admin_username, u.display_name AS admin_display_name " .
                "FROM admin_notices n LEFT JOIN users u ON u.id = n.admin_id " .
                "ORDER BY n.is_active DESC, n.is_pinned DESC, n.id DESC LIMIT {$limit}"
            );
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return is_array($rows) ? $rows : [];
        } catch (Throwable) {
            return [];
        }
    }

    /** @return list<array<string, mixed>> */
    public function listActivePublic(int $limit = 5): array
    {
        $limit = max(1, min(20, $limit));
        $now = gmdate('Y-m-d H:i:s');
        try {
            $stmt = $this->pdo->prepare(
                'SELECT n.*, u.username AS admin_username, u.display_name AS admin_display_name ' .
                'FROM admin_notices n LEFT JOIN users u ON u.id = n.admin_id ' .
                'WHERE n.is_active = 1 AND (n.expires_at IS NULL OR n.expires_at > :now) ' .
                'ORDER BY n.is_pinned DESC, n.id DESC LIMIT ' . $limit
            );
            $stmt->execute([':now' => $now]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return is_array($rows) ? $rows : [];
        } catch (Throwable) {
            return [];
        }
    }

    public function toggleActive(int $id, int $adminId): bool
    {
        $notice = $this->findById($id);
        if ($notice === null) {
            return false;
        }
        $next = ((int) ($notice['is_active'] ?? 0)) === 1 ? 0 : 1;
        $stmt = $this->pdo->prepare('UPDATE admin_notices SET is_active = :val, updated_at = :now WHERE id = :id');
        $stmt->execute([':val' => $next, ':now' => gmdate('Y-m-d H:i:s'), ':id' => $id]);
        $this->recordAudit($adminId, $next === 1 ? 'admin.notice_activated' : 'admin.notice_paused', $id);
        return true;
    }

    public function togglePinned(int $id, int $adminId): bool
    {
        $notice = $this->findById($id);
        if ($notice === null) {
            return false;
        }
        $next = ((int) ($notice['is_pinned'] ?? 0)) === 1 ? 0 : 1;
        $stmt = $this->pdo->prepare('UPDATE admin_notices SET is_pinned = :val, updated_at = :now WHERE id = :id');
        $stmt->execute([':val' => $next, ':now' => gmdate('Y-m-d H:i:s'), ':id' => $id]);
        $this->recordAudit($adminId, $next === 1 ? 'admin.notice_pinned' : 'admin.notice_unpinned', $id);
        return true;
    }

    public function deleteNotice(int $id, int $adminId): bool
    {
        $notice = $this->findById($id);
        if ($notice === null) {
            return false;
        }
        $stmt = $this->pdo->prepare('DELETE FROM admin_notices WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $this->recordAudit($adminId, 'admin.notice_deleted', $id, ['title' => (string) ($notice['title'] ?? '')]);
        return $stmt->rowCount() > 0;
    }

    /** @param array<string, mixed> $meta */
    private function recordAudit(int $actorId, string $action, int $entityId, array $meta = []): void
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, metadata, created_at) ' .
                'VALUES (:actor, :action, :etype, :eid, :meta, :now)'
            );
            $stmt->execute([
                ':actor' => $actorId,
                ':action' => $action,
                ':etype' => 'admin_notice',
                ':eid' => $entityId,
                ':meta' => $meta !== [] ? json_encode($meta) : null,
                ':now' => gmdate('Y-m-d H:i:s'),
            ]);
        } catch (Throwable) {
        }
    }
}
