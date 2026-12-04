<?php
declare(strict_types=1);

namespace InfinityBlog\Admin;

use InfinityBlog\Config\AppConfig;
use PDO;
use Throwable;

/**
 * Aggregates platform-wide metrics, time-series diagram data,
 * moderation queues, top content/authors, and system health telemetry
 * for the Admin Control Center.
 */
final class AdminDashboardService
{
    private PDO $pdo;
    private ?AppConfig $config;

    public function __construct(PDO $pdo, ?AppConfig $config = null)
    {
        $this->pdo = $pdo;
        $this->config = $config;
    }

    /**
     * Collect all summary KPIs, chart datasets, queues, and telemetry.
     *
     * @return array<string, mixed>
     */
    public function getOverviewData(int $days = 30): array
    {
        $days = max(7, min(90, $days));

        $users = $this->getUserStats();
        $posts = $this->getPostStats();
        $engagement = $this->getEngagementStats();
        $ebooks = $this->getEbookStats();
        $moderation = $this->getModerationQueue();

        return [
            'users' => $users,
            'posts' => $posts,
            'engagement' => $engagement,
            'ebooks' => $ebooks,
            'moderation' => $moderation,
            'timeline' => $this->getActivityTimeline($days),
            'categories' => $this->getCategoryDistribution(),
            'contentTypes' => $this->getContentTypeBreakdown(),
            'auditBreakdown' => $this->getAuditActionBreakdown(),
            'recentAuditLogs' => $this->getRecentAuditLogs(10),
            'topPosts' => $this->getTopPosts(6),
            'topAuthors' => $this->getTopAuthors(6),
            'recentUsers' => $this->getRecentUsers(6),
            'topChatRooms' => $this->getTopChatRooms(6),
            'pendingEbooksList' => $this->getPendingEbooks(5),
            'recentInquiries' => $this->getRecentInquiries(5),
            'readerFunnel' => $this->getReaderFunnel($posts, $engagement, $ebooks),
            'activeNoticesCount' => $this->getActiveNoticesCount(),
            'generatedAt' => gmdate('Y-m-d H:i:s') . ' UTC',
        ];
    }

    /** @return array<string, int> */
    public function getModerationQueue(): array
    {
        $pendingEbooks = $this->safeScalar("SELECT COUNT(*) FROM ebooks WHERE status = 'pending'");
        $pendingPostReports = $this->safeScalar("SELECT COUNT(*) FROM post_reports WHERE status IN ('pending', 'under_review')");
        $pendingEbookReports = $this->safeScalar("SELECT COUNT(*) FROM ebook_reports WHERE status = 'pending'");
        $pendingCommentReports = $this->safeScalar("SELECT COUNT(*) FROM comment_reports WHERE status = 'pending'");
        $pendingReviewReports = $this->safeScalar("SELECT COUNT(*) FROM review_reports WHERE status = 'pending'");
        $pendingUserReports = $this->safeScalar("SELECT COUNT(*) FROM user_reports WHERE status = 'pending'");
        $unreadContact = $this->safeScalar("SELECT COUNT(*) FROM contact_messages WHERE status = 'received'");

        $now = gmdate('Y-m-d H:i:s');
        $activeRateLimits = $this->safeScalar(
            'SELECT COUNT(*) FROM login_rate_limits WHERE failed_attempts >= 5 AND expires_at > :now',
            [':now' => $now]
        );

        $totalActionable = $pendingEbooks
            + $pendingPostReports
            + $pendingEbookReports
            + $pendingCommentReports
            + $pendingReviewReports
            + $pendingUserReports
            + $unreadContact;

        return [
            'pending_ebooks' => $pendingEbooks,
            'pending_post_reports' => $pendingPostReports,
            'pending_ebook_reports' => $pendingEbookReports,
            'pending_comment_reports' => $pendingCommentReports,
            'pending_review_reports' => $pendingReviewReports,
            'pending_user_reports' => $pendingUserReports,
            'unread_contact_messages' => $unreadContact,
            'active_rate_limits' => $activeRateLimits,
            'total_actionable' => $totalActionable,
        ];
    }

    /** @return array<string, int> */
    private function getUserStats(): array
    {
        $cutoff24h = gmdate('Y-m-d H:i:s', time() - 86400);
        $cutoff7d = gmdate('Y-m-d H:i:s', time() - (7 * 86400));
        $cutoff30d = gmdate('Y-m-d H:i:s', time() - (30 * 86400));

        $row = $this->safeRow(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active,
                SUM(CASE WHEN status != 'active' THEN 1 ELSE 0 END) AS inactive,
                SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) AS admins,
                SUM(CASE WHEN role IN ('user', 'author') THEN 1 ELSE 0 END) AS authors
             FROM users"
        );

        return [
            'total' => (int) ($row['total'] ?? 0),
            'active' => (int) ($row['active'] ?? 0),
            'inactive' => (int) ($row['inactive'] ?? 0),
            'admins' => (int) ($row['admins'] ?? 0),
            'authors' => (int) ($row['authors'] ?? 0),
            'verified_mobile' => $this->safeScalar('SELECT COUNT(*) FROM users WHERE mobile_number_verified_at IS NOT NULL'),
            'new_7d' => $this->safeScalar('SELECT COUNT(*) FROM users WHERE created_at >= :c', [':c' => $cutoff7d]),
            'new_30d' => $this->safeScalar('SELECT COUNT(*) FROM users WHERE created_at >= :c', [':c' => $cutoff30d]),
            'active_24h' => $this->safeScalar('SELECT COUNT(*) FROM users WHERE last_login_at >= :c', [':c' => $cutoff24h]),
        ];
    }

    /** @return array<string, int|float> */
    private function getPostStats(): array
    {
        $cutoff7d = gmdate('Y-m-d H:i:s', time() - (7 * 86400));

        $row = $this->safeRow(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) AS published,
                SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS drafts,
                SUM(CASE WHEN status NOT IN ('published', 'draft') THEN 1 ELSE 0 END) AS other_status,
                SUM(CASE WHEN scheduled_at IS NOT NULL AND status = 'draft' THEN 1 ELSE 0 END) AS scheduled,
                COALESCE(SUM(views_count), 0) AS total_views,
                SUM(CASE WHEN summary IS NOT NULL AND summary != '' THEN 1 ELSE 0 END) AS with_summary,
                SUM(CASE WHEN cover_image_path IS NOT NULL AND cover_image_path != '' THEN 1 ELSE 0 END) AS with_cover,
                SUM(CASE WHEN video_path IS NOT NULL AND video_path != '' THEN 1 ELSE 0 END) AS with_video,
                SUM(CASE WHEN remixed_from_post_id IS NOT NULL THEN 1 ELSE 0 END) AS remixes
             FROM posts"
        );

        $total = (int) ($row['total'] ?? 0);
        $published = (int) ($row['published'] ?? 0);
        $totalViews = (int) ($row['total_views'] ?? 0);

        return [
            'total' => $total,
            'published' => $published,
            'drafts' => (int) ($row['drafts'] ?? 0),
            'scheduled' => (int) ($row['scheduled'] ?? 0),
            'other_status' => (int) ($row['other_status'] ?? 0),
            'total_views' => $totalViews,
            'avg_views' => $published > 0 ? round($totalViews / $published, 1) : 0.0,
            'with_summary' => (int) ($row['with_summary'] ?? 0),
            'with_audio' => $this->safeScalar("SELECT COUNT(*) FROM posts WHERE audio_path IS NOT NULL AND audio_path != ''"),
            'with_cover' => (int) ($row['with_cover'] ?? 0),
            'with_video' => (int) ($row['with_video'] ?? 0),
            'remixes' => (int) ($row['remixes'] ?? 0),
            'new_7d' => $this->safeScalar('SELECT COUNT(*) FROM posts WHERE created_at >= :c', [':c' => $cutoff7d]),
            'versions_total' => $this->safeScalar('SELECT COUNT(*) FROM post_versions'),
        ];
    }

    /** @return array<string, int|float> */
    private function getEngagementStats(): array
    {
        $scoreRow = $this->safeRow('SELECT COUNT(*) AS cnt, COALESCE(AVG(score), 0) AS avg_score FROM post_scores');
        $readRow = $this->safeRow(
            'SELECT COUNT(*) AS total, SUM(CASE WHEN completed = 1 THEN 1 ELSE 0 END) AS completed FROM user_reading_history'
        );

        return [
            'comments' => $this->safeScalar('SELECT COUNT(*) FROM article_comments'),
            'reviews' => $this->safeScalar('SELECT COUNT(*) FROM post_reviews'),
            'scores_count' => (int) ($scoreRow['cnt'] ?? 0),
            'avg_score' => round((float) ($scoreRow['avg_score'] ?? 0), 2),
            'follows' => $this->safeScalar('SELECT COUNT(*) FROM user_follows'),
            'bookmarks' => $this->safeScalar('SELECT COUNT(*) FROM user_bookmarks'),
            'reading_sessions' => (int) ($readRow['total'] ?? 0),
            'completed_reads' => (int) ($readRow['completed'] ?? 0),
            'chat_rooms_active' => $this->safeScalar('SELECT COUNT(*) FROM chat_rooms WHERE is_active = 1'),
            'chat_messages' => $this->safeScalar('SELECT COUNT(*) FROM chat_room_messages'),
            'direct_messages' => $this->safeScalar('SELECT COUNT(*) FROM direct_messages'),
            'ai_assistant_chats' => $this->safeScalar('SELECT COUNT(*) FROM article_assistant_chats'),
            'notifications_total' => $this->safeScalar('SELECT COUNT(*) FROM user_notifications'),
            'notifications_unread' => $this->safeScalar('SELECT COUNT(*) FROM user_notifications WHERE is_read = 0'),
        ];
    }

    /** @return array<string, int> */
    private function getEbookStats(): array
    {
        $row = $this->safeRow(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) AS published,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) AS rejected,
                SUM(CASE WHEN status = 'hidden' THEN 1 ELSE 0 END) AS hidden,
                COALESCE(SUM(read_count), 0) AS reads_total,
                COALESCE(SUM(download_count), 0) AS downloads_total
             FROM ebooks"
        );

        return [
            'total' => (int) ($row['total'] ?? 0),
            'published' => (int) ($row['published'] ?? 0),
            'pending' => (int) ($row['pending'] ?? 0),
            'rejected' => (int) ($row['rejected'] ?? 0),
            'hidden' => (int) ($row['hidden'] ?? 0),
            'reads_total' => (int) ($row['reads_total'] ?? 0),
            'downloads_total' => (int) ($row['downloads_total'] ?? 0),
            'saved_count' => $this->safeScalar('SELECT COUNT(*) FROM user_saved_ebooks'),
        ];
    }

    /**
     * Build a continuous daily timeline for the last $days days.
     *
     * @return list<array{date: string, label: string, users: int, posts: int, interactions: int, audit: int}>
     */
    private function getActivityTimeline(int $days): array
    {
        $startTs = strtotime('-' . ($days - 1) . ' days', strtotime(gmdate('Y-m-d')));
        $since = gmdate('Y-m-d 00:00:00', $startTs);

        $usersByDay = $this->groupCountsByDay('users', 'created_at', $since);
        $postsByDay = $this->groupCountsByDay('posts', 'created_at', $since);
        $commentsByDay = $this->groupCountsByDay('article_comments', 'created_at', $since);
        $aiByDay = $this->groupCountsByDay('article_assistant_chats', 'created_at', $since);
        $auditByDay = $this->groupCountsByDay('audit_logs', 'created_at', $since);

        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $ts = $startTs + ($i * 86400);
            $date = gmdate('Y-m-d', $ts);
            $series[] = [
                'date' => $date,
                'label' => gmdate('M j', $ts),
                'users' => $usersByDay[$date] ?? 0,
                'posts' => $postsByDay[$date] ?? 0,
                'interactions' => ($commentsByDay[$date] ?? 0) + ($aiByDay[$date] ?? 0),
                'audit' => $auditByDay[$date] ?? 0,
            ];
        }

        return $series;
    }

    /** @return list<array<string, mixed>> */
    private function getCategoryDistribution(): array
    {
        return $this->safeAll(
            "SELECT
                c.id,
                c.name,
                c.slug,
                c.is_active,
                COUNT(p.id) AS total_posts,
                SUM(CASE WHEN p.status = 'published' THEN 1 ELSE 0 END) AS published_posts,
                COALESCE(SUM(p.views_count), 0) AS total_views
             FROM categories c
             LEFT JOIN posts p ON p.category_id = c.id
             GROUP BY c.id, c.name, c.slug, c.is_active
             ORDER BY total_posts DESC, total_views DESC, c.name ASC
             LIMIT 10"
        );
    }

    /** @return array{total: int, by_domain: list<array{domain: string, count: int, color: string}>, top_actions: list<array{action: string, count: int}>} */
    private function getAuditActionBreakdown(): array
    {
        $cutoff30d = gmdate('Y-m-d H:i:s', time() - (30 * 86400));
        $rows = $this->safeAll(
            'SELECT action, COUNT(*) AS cnt FROM audit_logs WHERE created_at >= :c GROUP BY action ORDER BY cnt DESC LIMIT 20',
            [':c' => $cutoff30d]
        );

        $domains = [
            'Authentication' => ['count' => 0, 'color' => '#4f46e5'],
            'Content & Posts' => ['count' => 0, 'color' => '#10b981'],
            'Users & Profiles' => ['count' => 0, 'color' => '#0ea5e9'],
            'Moderation & Admin' => ['count' => 0, 'color' => '#f59e0b'],
            'Other Events' => ['count' => 0, 'color' => '#8b5cf6'],
        ];

        $total = 0;
        $topActions = [];

        foreach ($rows as $row) {
            $action = (string) ($row['action'] ?? '');
            $cnt = (int) ($row['cnt'] ?? 0);
            $total += $cnt;

            if (count($topActions) < 6) {
                $topActions[] = ['action' => $action, 'count' => $cnt];
            }

            if (str_starts_with($action, 'auth.')) {
                $domains['Authentication']['count'] += $cnt;
            } elseif (str_starts_with($action, 'post.') || str_starts_with($action, 'score.') || str_starts_with($action, 'ebook.')) {
                $domains['Content & Posts']['count'] += $cnt;
            } elseif (str_starts_with($action, 'user.')) {
                $domains['Users & Profiles']['count'] += $cnt;
            } elseif (str_starts_with($action, 'category.') || str_starts_with($action, 'report.') || str_starts_with($action, 'admin.')) {
                $domains['Moderation & Admin']['count'] += $cnt;
            } else {
                $domains['Other Events']['count'] += $cnt;
            }
        }

        $domainList = [];
        foreach ($domains as $label => $info) {
            $domainList[] = [
                'domain' => $label,
                'count' => $info['count'],
                'color' => $info['color'],
            ];
        }

        return [
            'total' => $total,
            'by_domain' => $domainList,
            'top_actions' => $topActions,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function getRecentAuditLogs(int $limit): array
    {
        $limit = max(1, min(25, $limit));
        return $this->safeAll(
            "SELECT a.id, a.actor_user_id, a.action, a.entity_type, a.entity_id, a.created_at,
                    u.username AS actor_username, u.display_name AS actor_display_name
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.actor_user_id
             ORDER BY a.id DESC
             LIMIT " . $limit
        );
    }

    /** @return list<array<string, mixed>> */
    private function getTopPosts(int $limit): array
    {
        $limit = max(1, min(20, $limit));
        return $this->safeAll(
            "SELECT p.id, p.title, p.status, p.views_count, p.created_at, p.published_at,
                    u.display_name AS author_name, u.username AS author_username,
                    c.name AS category_name,
                    (SELECT COALESCE(AVG(s.score), 0) FROM post_scores s WHERE s.post_id = p.id) AS avg_score,
                    (SELECT COUNT(*) FROM article_comments cm WHERE cm.post_id = p.id) AS comment_count
             FROM posts p
             LEFT JOIN users u ON u.id = p.author_id
             LEFT JOIN categories c ON c.id = p.category_id
             ORDER BY p.views_count DESC, p.id DESC
             LIMIT " . $limit
        );
    }

    /** @return list<array<string, mixed>> */
    private function getTopAuthors(int $limit): array
    {
        $limit = max(1, min(20, $limit));
        return $this->safeAll(
            "SELECT u.id, u.username, u.display_name, u.role, u.status, u.last_login_at,
                    COUNT(p.id) AS post_count,
                    SUM(CASE WHEN p.status = 'published' THEN 1 ELSE 0 END) AS published_count,
                    COALESCE(SUM(p.views_count), 0) AS total_views
             FROM users u
             LEFT JOIN posts p ON p.author_id = u.id
             GROUP BY u.id, u.username, u.display_name, u.role, u.status, u.last_login_at
             ORDER BY total_views DESC, published_count DESC, u.id ASC
             LIMIT " . $limit
        );
    }

    /** @return list<array<string, mixed>> */
    private function getRecentUsers(int $limit): array
    {
        $limit = max(1, min(20, $limit));
        return $this->safeAll(
            "SELECT id, username, display_name, role, status, created_at, last_login_at
             FROM users
             ORDER BY id DESC
             LIMIT " . $limit
        );
    }

    /** @return list<array{type: string, count: int}> */
    private function getContentTypeBreakdown(): array
    {
        $rows = $this->safeAll(
            'SELECT content_type AS type, COUNT(*) AS cnt FROM posts GROUP BY content_type ORDER BY cnt DESC'
        );
        return array_map(static fn (array $r): array => [
            'type' => (string) ($r['type'] ?? 'article'),
            'count' => (int) ($r['cnt'] ?? 0),
        ], $rows);
    }

    /** @return list<array<string, mixed>> */
    private function getTopChatRooms(int $limit): array
    {
        $limit = max(1, min(20, $limit));
        return $this->safeAll(
            "SELECT r.id, r.name, r.slug, r.is_active,
                    (SELECT COUNT(*) FROM chat_room_members m WHERE m.room_id = r.id) AS member_count,
                    (SELECT COUNT(*) FROM chat_room_messages msg WHERE msg.room_id = r.id) AS message_count
             FROM chat_rooms r
             ORDER BY message_count DESC, member_count DESC, r.id ASC
             LIMIT " . $limit
        );
    }

    /** @return list<array<string, mixed>> */
    private function getPendingEbooks(int $limit): array
    {
        $limit = max(1, min(20, $limit));
        return $this->safeAll(
            "SELECT e.id, e.title, e.status, e.created_at,
                    u.display_name AS user_display_name, u.username AS user_username
             FROM ebooks e
             LEFT JOIN users u ON u.id = e.user_id
             WHERE e.status = 'pending'
             ORDER BY e.id DESC
             LIMIT " . $limit
        );
    }

    /** @return list<array<string, mixed>> */
    private function getRecentInquiries(int $limit): array
    {
        $limit = max(1, min(20, $limit));
        return $this->safeAll(
            "SELECT id, name, email, subject, status, created_at
             FROM contact_messages
             ORDER BY id DESC
             LIMIT " . $limit
        );
    }

    /**
     * Build a multi-stage reader discovery & engagement funnel dataset.
     *
     * @param array<string, int|float> $posts
     * @param array<string, int|float> $engagement
     * @param array<string, int> $ebooks
     * @return list<array{label: string, value: int, pct: float, color: string, hint: string}>
     */
    private function getReaderFunnel(array $posts, array $engagement, array $ebooks): array
    {
        $views = (int) ($posts['total_views'] ?? 0) + (int) ($ebooks['reads_total'] ?? 0);
        $sessions = (int) ($engagement['reading_sessions'] ?? 0);
        $completed = (int) ($engagement['completed_reads'] ?? 0);
        $saved = (int) ($engagement['bookmarks'] ?? 0) + (int) ($ebooks['saved_count'] ?? 0);
        $rated = (int) ($engagement['scores_count'] ?? 0) + (int) ($engagement['reviews'] ?? 0);
        $discussed = (int) ($engagement['comments'] ?? 0) + (int) ($engagement['ai_assistant_chats'] ?? 0);

        $top = max(1, $views, $sessions, $discussed);

        $stages = [
            ['label' => 'Content Reach (Article Views + eBook Reads)', 'value' => $views, 'color' => '#2563eb', 'hint' => 'Total reader impressions'],
            ['label' => 'Tracked Reading Sessions', 'value' => $sessions, 'color' => '#4f46e5', 'hint' => 'Readers scrolling & engaging'],
            ['label' => 'Completed Reads', 'value' => $completed, 'color' => '#10b981', 'hint' => 'Finished full articles'],
            ['label' => 'Bookmarks & Saved eBooks', 'value' => $saved, 'color' => '#0ea5e9', 'hint' => 'Library saves for later'],
            ['label' => 'Ratings & Reviews', 'value' => $rated, 'color' => '#f59e0b', 'hint' => 'Explicit reader feedback'],
            ['label' => 'Comments & AI Reader Q&As', 'value' => $discussed, 'color' => '#8b5cf6', 'hint' => 'Deep reader interactions'],
        ];

        return array_map(static function (array $s) use ($top): array {
            $s['pct'] = round(min(100, ($s['value'] / $top) * 100), 1);
            return $s;
        }, $stages);
    }

    private function getActiveNoticesCount(): int
    {
        $now = gmdate('Y-m-d H:i:s');
        return $this->safeScalar(
            'SELECT COUNT(*) FROM admin_notices WHERE is_active = 1 AND (expires_at IS NULL OR expires_at > :now)',
            [':now' => $now]
        );
    }

    /** @return array<string, int> */
    private function groupCountsByDay(string $table, string $column, string $since): array
    {
        $rows = $this->safeAll(
            "SELECT SUBSTR($column, 1, 10) AS day_key, COUNT(*) AS cnt " .
            "FROM $table WHERE $column >= :since GROUP BY SUBSTR($column, 1, 10)",
            [':since' => $since]
        );

        $map = [];
        foreach ($rows as $row) {
            $day = (string) ($row['day_key'] ?? '');
            if ($day !== '') {
                $map[$day] = (int) ($row['cnt'] ?? 0);
            }
        }
        return $map;
    }

    /** @param array<string, mixed> $params */
    private function safeScalar(string $sql, array $params = []): int
    {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $val = $stmt->fetchColumn();
            return $val === false ? 0 : (int) $val;
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function safeRow(string $sql, array $params = []): array
    {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param array<string, mixed> $params
     * @return list<array<string, mixed>>
     */
    private function safeAll(string $sql, array $params = []): array
    {
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            return is_array($rows) ? $rows : [];
        } catch (Throwable) {
            return [];
        }
    }
}
