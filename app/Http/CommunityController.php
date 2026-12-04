<?php
declare(strict_types=1);

namespace InfinityBlog\Http;

use InfinityBlog\Auth\AuthGuard;
use InfinityBlog\Auth\SessionManager;
use InfinityBlog\Community\CommunityRepository;
use InfinityBlog\Community\CommunityNameFormatter;
use InfinityBlog\Posts\PostRepository;

final class CommunityController
{
    private CommunityRepository $community;
    private AuthGuard $guard;
    private SessionManager $sessions;
    private PostRepository $posts;

    public function __construct(
        CommunityRepository $community,
        AuthGuard $guard,
        SessionManager $sessions,
        PostRepository $posts
    ) {
        $this->community = $community;
        $this->guard = $guard;
        $this->sessions = $sessions;
        $this->posts = $posts;
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handle(Request $request): array
    {
        $path = $request->path;
        $method = $request->method;

        // Get post comments: GET /api/posts/{id}/comments
        if ($method === 'GET' && preg_match('#^/api/posts/([0-9]+)/comments$#D', $path, $m)) {
            $user = $this->guard->user();
            $postId = (int) $m[1];
            $comments = $this->community->getPostComments($postId, $user?->id);
            $totalCount = $this->community->getCommentCount($postId);
            $post = null;
            try {
                $post = $this->posts->findPublished($postId);
            } catch (\Throwable) {
            }
            return [
                'status' => 200,
                'body' => [
                    'data' => $comments,
                    'total_count' => $totalCount,
                    'post' => $post !== null ? [
                        'id' => (int) $post['id'],
                        'title' => (string) $post['title'],
                        'author_id' => (int) $post['author_id'],
                        'author_name' => (string) ($post['author_name'] ?? ''),
                        'author_handle' => \InfinityBlog\Support\UserIdentityHelper::formatHandle($post['author_username'] ?? '', $post['author_name'] ?? ''),
                    ] : null,
                    'viewer' => $user !== null ? [
                        'id' => $user->id,
                        'name' => $user->displayName,
                        'handle' => \InfinityBlog\Support\UserIdentityHelper::formatHandle($user->username, $user->displayName),
                        'avatar_url' => \InfinityBlog\Support\UserIdentityHelper::resolveAvatarUrl($user->avatarPath, $user->displayName),
                        'role' => $user->role,
                    ] : null,
                ],
            ];
        }

        // Add comment: POST /api/posts/{id}/comments
        if ($method === 'POST' && preg_match('#^/api/posts/([0-9]+)/comments$#D', $path, $m)) {
            return $this->addComment($request, (int) $m[1]);
        }

        // React to comment: POST /api/comments/{id}/react or /like or /dislike
        if ($method === 'POST' && preg_match('#^/api/comments/([0-9]+)/(?:react|like|dislike)$#D', $path, $m)) {
            return $this->reactComment($request, (int) $m[1]);
        }

        // Pin/unpin comment: POST /api/comments/{id}/pin
        if ($method === 'POST' && preg_match('#^/api/comments/([0-9]+)/pin$#D', $path, $m)) {
            return $this->pinComment($request, (int) $m[1]);
        }

        // Edit comment: PUT /api/comments/{id} or POST /api/comments/{id}/edit or PUT /api/comments/{id}/edit
        if (($method === 'PUT' || $method === 'POST') && preg_match('#^/api/comments/([0-9]+)(?:/edit)?$#D', $path, $m)) {
            return $this->editComment($request, (int) $m[1]);
        }

        // Delete comment: DELETE /api/comments/{id} or POST /api/comments/{id}/delete or DELETE /api/comments/{id}/delete
        if (($method === 'DELETE' || $method === 'POST') && preg_match('#^/api/comments/([0-9]+)(?:/delete)?$#D', $path, $m)) {
            return $this->deleteComment($request, (int) $m[1]);
        }

        // Report comment: POST /api/comments/{id}/report
        if ($method === 'POST' && preg_match('#^/api/comments/([0-9]+)/report$#D', $path, $m)) {
            return $this->reportComment($request, (int) $m[1]);
        }

        // Chat rooms list: GET /api/chat/rooms
        if ($method === 'GET' && $path === '/api/chat/rooms') {
            $user = $this->guard->user();
            if ($user === null) {
                return ['status' => 401, 'body' => ApiErrorResponder::build('UNAUTHENTICATED', 'Please sign in to access chat rooms.')];
            }
            $roomsList = $user->role === 'admin'
                ? $this->community->getAllChatRoomsForAdmin()
                : $this->community->getChatRooms();
            return ['status' => 200, 'body' => ['data' => $roomsList]];
        }

        // Group members list: GET /api/chat/rooms/{slug}/members
        if ($method === 'GET' && preg_match('#^/api/chat/rooms/([a-zA-Z0-9_\-]+)/members$#D', $path, $m)) {
            $user = $this->guard->user();
            if ($user === null) {
                return ['status' => 401, 'body' => ApiErrorResponder::build('UNAUTHENTICATED', 'Please sign in to view group members.')];
            }
            $room = $this->community->getChatRoomBySlug($m[1]);
            if ($room === null || ($user->role !== 'admin' && empty($room['is_active']))) {
                return ['status' => 404, 'body' => ApiErrorResponder::build('NOT_FOUND', 'Group not found.')];
            }
            $rawMembers = $this->community->getRoomMembers((int) $room['id']);
            $isAdmin = $user->role === 'admin';
            $members = array_map(static function (array $mem) use ($isAdmin): array {
                $item = [
                    'id' => (int) $mem['id'],
                    'username' => (string) ($mem['username'] ?? ''),
                    'display_name' => (string) ($mem['display_name'] ?? $mem['username'] ?? ''),
                    'avatar_url' => $mem['avatar_url'] ?? null,
                    'role' => (string) ($mem['role'] ?? 'user'),
                    'joined_at' => $mem['joined_at'] ?? null,
                    'profile_url' => '/author/' . urlencode((string) ($mem['username'] ?? (string) $mem['id'])),
                ];
                if ($isAdmin) {
                    $item['email'] = $mem['email'] ?? null;
                    $item['status'] = $mem['status'] ?? 'active';
                    $item['profile_visibility'] = $mem['profile_visibility'] ?? 'public';
                    $item['last_login_at'] = $mem['last_login_at'] ?? null;
                    $item['admin_inspect_url'] = '/admin/users/' . (int) $mem['id'] . '/view';
                }
                return $item;
            }, $rawMembers);
            return ['status' => 200, 'body' => ['data' => ['members' => $members, 'count' => count($members)]]];
        }

        // Chat messages: GET /api/chat/rooms/{slug}/messages
        if ($method === 'GET' && preg_match('#^/api/chat/rooms/([a-zA-Z0-9_\-]+)/messages$#D', $path, $m)) {
            $user = $this->guard->user();
            if ($user === null) {
                return ['status' => 401, 'body' => ApiErrorResponder::build('UNAUTHENTICATED', 'Please sign in to access chat messages.')];
            }
            $room = $this->community->getChatRoomBySlug($m[1]);
            if ($room === null || ($user->role !== 'admin' && empty($room['is_active']))) {
                return ['status' => 404, 'body' => ApiErrorResponder::build('NOT_FOUND', 'Chat room not found.')];
            }
            $isMember = $user->role === 'admin' || $this->community->isMember((int) $room['id'], $user->id);
            $memberCount = $this->community->getRoomMemberCount((int) $room['id']);
            $afterId = isset($_GET['after']) ? (int) $_GET['after'] : (isset($_GET['after_id']) ? (int) $_GET['after_id'] : null);
            $messages = $this->community->getChatMessages((int) $room['id'], 50, $afterId, $user->id);
            return [
                'status' => 200,
                'body' => [
                    'data' => $messages,
                    'room' => $room,
                    'is_member' => $isMember,
                    'is_admin' => $user->role === 'admin',
                    'member_count' => $memberCount,
                ],
            ];
        }

        // Admin delete chat message: POST|DELETE /api/admin/chat/messages/{id}/delete
        if (($method === 'POST' || $method === 'DELETE') && preg_match('#^/api/admin/chat/messages/([0-9]+)/delete$#D', $path, $m)) {
            if (!$this->validateCsrf($request)) {
                return ['status' => 403, 'body' => ApiErrorResponder::build('CSRF_INVALID', 'Security verification failed.')];
            }
            $user = $this->guard->user();
            if ($user === null || $user->role !== 'admin') {
                return ['status' => 403, 'body' => ApiErrorResponder::build('FORBIDDEN', 'Admin authorization required.')];
            }
            $ok = $this->community->deleteChatMessage((int) $m[1]);
            return ['status' => $ok ? 200 : 404, 'body' => ['data' => ['deleted' => $ok]]];
        }

        // Join chat room: POST /api/chat/rooms/{slug}/join
        if ($method === 'POST' && preg_match('#^/api/chat/rooms/([a-zA-Z0-9_\-]+)/join$#D', $path, $m)) {
            return $this->joinChatRoom($request, $m[1]);
        }

        // Post chat message: POST /api/chat/rooms/{slug}/messages
        if ($method === 'POST' && preg_match('#^/api/chat/rooms/([a-zA-Z0-9_\-]+)/messages$#D', $path, $m)) {
            return $this->postChatMessage($request, $m[1]);
        }

        // Create chat room: POST /api/chat/rooms
        if ($method === 'POST' && $path === '/api/chat/rooms') {
            return $this->createChatRoom($request);
        }

        // Block user: POST /api/users/{id}/block
        if ($method === 'POST' && preg_match('#^/api/users/([0-9]+)/block$#D', $path, $m)) {
            return $this->blockUser($request, (int) $m[1]);
        }

        // Unblock user: POST /api/users/{id}/unblock
        if ($method === 'POST' && preg_match('#^/api/users/([0-9]+)/unblock$#D', $path, $m)) {
            return $this->unblockUser($request, (int) $m[1]);
        }

        // Report user: POST /api/users/{id}/report
        if ($method === 'POST' && preg_match('#^/api/users/([0-9]+)/report$#D', $path, $m)) {
            return $this->reportUser($request, (int) $m[1]);
        }

        // Notifications: GET /api/notifications
        if ($method === 'GET' && $path === '/api/notifications') {
            $user = $this->guard->user();
            if ($user === null) {
                return ['status' => 401, 'body' => ApiErrorResponder::build('UNAUTHENTICATED', 'Please sign in.')];
            }
            return ['status' => 200, 'body' => ['data' => $this->community->getUserNotifications($user->id)]];
        }

        // Mark notifications read: POST /api/notifications/read
        if ($method === 'POST' && $path === '/api/notifications/read') {
            $user = $this->guard->user();
            if ($user !== null) {
                $this->community->markNotificationsRead($user->id);
            }
            return ['status' => 200, 'body' => ['data' => ['success' => true]]];
        }

        return ['status' => 404, 'body' => ApiErrorResponder::build('NOT_FOUND', 'Community endpoint not found.')];
    }

    private function validateCsrf(Request $request): bool
    {
        $token = $request->header('X-CSRF-Token') ?? $request->postParameter('csrf_token');
        return is_string($token) && $this->sessions->validateCsrfToken($token);
    }

    private function addComment(Request $request, int $postId): array
    {
        if (!$this->validateCsrf($request)) {
            return ['status' => 403, 'body' => ApiErrorResponder::build('CSRF_INVALID', 'Security verification failed.')];
        }

        $user = $this->guard->user();
        if ($user === null) {
            return ['status' => 401, 'body' => ApiErrorResponder::build('UNAUTHENTICATED', 'Please sign in to post a comment.')];
        }

        $input = $request->input();
        $content = trim((string) ($input['content'] ?? ''));
        $parentId = !empty($input['parent_id']) ? (int) $input['parent_id'] : null;

        if ($content === '' || strlen($content) > 3000) {
            return ['status' => 422, 'body' => ApiErrorResponder::build('VALIDATION_ERROR', 'Comment must be between 1 and 3000 characters.')];
        }

        $commentId = $this->community->addComment($postId, $user->id, $content, $parentId);

        // Notify article author
        $post = null;
        try {
            $post = $this->posts->findPublished($postId);
        } catch (\Throwable) {
        }
        if ($post && (int) $post['author_id'] !== $user->id) {
            $this->community->createNotification(
                (int) $post['author_id'],
                $user->id,
                'comment',
                $postId,
                $user->displayName . ' commented on your article "' . mb_substr($post['title'], 0, 40) . '..."'
            );
        }

        $newComment = $this->community->getCommentById($commentId, $user->id);

        return [
            'status' => 201,
            'body' => [
                'data' => $newComment ?? [
                    'id' => $commentId,
                    'post_id' => $postId,
                    'user_id' => $user->id,
                    'user_name' => $user->displayName,
                    'content' => $content,
                    'created_at' => date('Y-m-d H:i:s'),
                    'message' => 'Comment posted successfully.',
                ],
                'total_count' => $this->community->getCommentCount($postId),
            ],
        ];
    }

    private function reactComment(Request $request, int $commentId): array
    {
        if (!$this->validateCsrf($request)) {
            return ['status' => 403, 'body' => ApiErrorResponder::build('CSRF_INVALID', 'Security verification failed.')];
        }

        $user = $this->guard->user();
        if ($user === null) {
            return ['status' => 401, 'body' => ApiErrorResponder::build('UNAUTHENTICATED', 'Please sign in to react to comments.')];
        }

        $input = $request->input();
        $reaction = strtolower(trim((string) ($input['reaction'] ?? '')));
        if ($reaction === '') {
            if (str_ends_with($request->path, '/dislike')) {
                $reaction = 'dislike';
            } else {
                $reaction = 'like';
            }
        }

        if (!in_array($reaction, ['like', 'dislike'], true)) {
            return ['status' => 422, 'body' => ApiErrorResponder::build('VALIDATION_ERROR', 'Reaction must be "like" or "dislike".')];
        }

        try {
            $result = $this->community->reactToComment($commentId, $user->id, $reaction);
            return [
                'status' => 200,
                'body' => [
                    'data' => array_merge(['comment_id' => $commentId], $result),
                ],
            ];
        } catch (\RuntimeException $e) {
            return ['status' => 404, 'body' => ApiErrorResponder::build('NOT_FOUND', $e->getMessage())];
        }
    }

    private function pinComment(Request $request, int $commentId): array
    {
        if (!$this->validateCsrf($request)) {
            return ['status' => 403, 'body' => ApiErrorResponder::build('CSRF_INVALID', 'Security verification failed.')];
        }

        $user = $this->guard->user();
        if ($user === null) {
            return ['status' => 401, 'body' => ApiErrorResponder::build('UNAUTHENTICATED', 'Please sign in.')];
        }

        $success = $this->community->pinComment($commentId, $user->id, $user->role === 'admin');
        if (!$success) {
            return ['status' => 403, 'body' => ApiErrorResponder::build('FORBIDDEN', 'Permission denied.')];
        }

        return ['status' => 200, 'body' => ['data' => ['success' => true]]];
    }

    private function editComment(Request $request, int $commentId): array
    {
        if (!$this->validateCsrf($request)) {
            return ['status' => 403, 'body' => ApiErrorResponder::build('CSRF_INVALID', 'Security verification failed.')];
        }

        $user = $this->guard->user();
        if ($user === null) {
            return ['status' => 401, 'body' => ApiErrorResponder::build('UNAUTHENTICATED', 'Please sign in.')];
        }

        $input = $request->input();
        $content = trim((string) ($input['content'] ?? ''));
        if ($content === '' || strlen($content) > 3000) {
            return ['status' => 422, 'body' => ApiErrorResponder::build('VALIDATION_ERROR', 'Comment must be between 1 and 3000 characters.')];
        }

        $success = $this->community->editComment($commentId, $user->id, $content, $user->role === 'admin');
        if (!$success) {
            return ['status' => 403, 'body' => ApiErrorResponder::build('FORBIDDEN', 'Permission denied.')];
        }

        return ['status' => 200, 'body' => ['data' => ['success' => true, 'content' => $content]]];
    }

    private function deleteComment(Request $request, int $commentId): array
    {
        if (!$this->validateCsrf($request)) {
            return ['status' => 403, 'body' => ApiErrorResponder::build('CSRF_INVALID', 'Security verification failed.')];
        }

        $user = $this->guard->user();
        if ($user === null) {
            return ['status' => 401, 'body' => ApiErrorResponder::build('UNAUTHENTICATED', 'Please sign in.')];
        }

        $success = $this->community->deleteComment($commentId, $user->id, $user->role === 'admin');
        if (!$success) {
            return ['status' => 403, 'body' => ApiErrorResponder::build('FORBIDDEN', 'Permission denied.')];
        }

        return ['status' => 200, 'body' => ['data' => ['success' => true]]];
    }

    private function reportComment(Request $request, int $commentId): array
    {
        if (!$this->validateCsrf($request)) {
            return ['status' => 403, 'body' => ApiErrorResponder::build('CSRF_INVALID', 'Security verification failed.')];
        }

        $user = $this->guard->user();
        if ($user === null) {
            return ['status' => 401, 'body' => ApiErrorResponder::build('UNAUTHENTICATED', 'Please sign in to report content.')];
        }

        $input = $request->input();
        $reason = trim((string) ($input['reason'] ?? ''));
        if ($reason === '') {
            return ['status' => 422, 'body' => ApiErrorResponder::build('VALIDATION_ERROR', 'Please provide a reason for the report.')];
        }

        $this->community->reportComment($commentId, $user->id, $reason);
        return ['status' => 200, 'body' => ['data' => ['success' => true, 'message' => 'Thank you. The comment has been flagged for moderation.']]];
    }

    private function postChatMessage(Request $request, string $slug): array
    {
        if (!$this->validateCsrf($request)) {
            return ['status' => 403, 'body' => ApiErrorResponder::build('CSRF_INVALID', 'Security verification failed.')];
        }

        $user = $this->guard->user();
        if ($user === null) {
            return ['status' => 401, 'body' => ApiErrorResponder::build('UNAUTHENTICATED', 'Please sign in to chat.')];
        }

        $room = $this->community->getChatRoomBySlug($slug);
        if ($room === null) {
            return ['status' => 404, 'body' => ApiErrorResponder::build('NOT_FOUND', 'Room not found.')];
        }

        if (empty($room['is_active']) && $user->role !== 'admin') {
            return ['status' => 403, 'body' => ApiErrorResponder::build('ROOM_INACTIVE', 'This community room is inactive.')];
        }

        // Server-side membership authorization check (admins have full access to all groups)
        if ($user->role !== 'admin' && !$this->community->isMember((int) $room['id'], $user->id)) {
            return ['status' => 403, 'body' => ApiErrorResponder::build('MEMBERSHIP_REQUIRED', 'You must join this community before sending messages.')];
        }

        $input = $request->input();
        $message = trim((string) ($input['message'] ?? ''));
        if ($message === '' || strlen($message) > 1000) {
            return ['status' => 422, 'body' => ApiErrorResponder::build('VALIDATION_ERROR', 'Message cannot be empty and max 1000 characters.')];
        }

        try {
            $msgId = $this->community->postChatMessage((int) $room['id'], $user->id, $message);
        } catch (\InvalidArgumentException $e) {
            if (str_contains($e->getMessage(), 'join this community') || str_contains($e->getMessage(), 'MEMBERSHIP_REQUIRED')) {
                return ['status' => 403, 'body' => ApiErrorResponder::build('MEMBERSHIP_REQUIRED', $e->getMessage())];
            }
            $isRateLimit = str_contains($e->getMessage(), 'Rate limit') || str_contains($e->getMessage(), 'wait a moment');
            $status = $isRateLimit ? 429 : 422;
            $code = $isRateLimit ? 'RATE_LIMITED' : 'VALIDATION_ERROR';
            return ['status' => $status, 'body' => ApiErrorResponder::build($code, $e->getMessage())];
        } catch (\Throwable $e) {
            return ['status' => 500, 'body' => ApiErrorResponder::build('CHAT_ERROR', 'Unable to send message at this time. Please try again.')];
        }
        return [
            'status' => 201,
            'body' => [
                'data' => [
                    'id' => $msgId,
                    'room_id' => (int) $room['id'],
                    'user_id' => $user->id,
                    'user_name' => $user->displayName,
                    'user_username' => $user->username,
                    'user_avatar' => $user->avatarPath,
                    'message' => $message,
                    'created_at' => date('Y-m-d H:i:s'),
                ],
            ],
        ];
    }

    private function joinChatRoom(Request $request, string $slug): array
    {
        if (!$this->validateCsrf($request)) {
            return ['status' => 403, 'body' => ApiErrorResponder::build('CSRF_INVALID', 'Security verification failed.')];
        }

        $user = $this->guard->user();
        if ($user === null) {
            return ['status' => 401, 'body' => ApiErrorResponder::build('UNAUTHENTICATED', 'Please sign in to join this community.')];
        }

        $room = $this->community->getChatRoomBySlug($slug);
        if ($room === null) {
            return ['status' => 404, 'body' => ApiErrorResponder::build('NOT_FOUND', 'Room not found.')];
        }

        if (empty($room['is_active'])) {
            return ['status' => 403, 'body' => ApiErrorResponder::build('ROOM_INACTIVE', 'This community room is inactive.')];
        }

        try {
            $this->community->joinRoom((int) $room['id'], $user->id);
            $memberCount = $this->community->getRoomMemberCount((int) $room['id']);
            return [
                'status' => 200,
                'body' => [
                    'data' => [
                        'success' => true,
                        'is_member' => true,
                        'room_id' => (int) $room['id'],
                        'slug' => $room['slug'],
                        'member_count' => $memberCount,
                        'message' => 'You have joined the ' . CommunityNameFormatter::format((string) ($room['name'] ?? '')) . ' community.',
                    ],
                ],
            ];
        } catch (\Throwable $e) {
            return ['status' => 500, 'body' => ApiErrorResponder::build('JOIN_ERROR', 'Unable to join community at this time. Please try again.')];
        }
    }

    private function createChatRoom(Request $request): array
    {
        if (!$this->validateCsrf($request)) {
            return ['status' => 403, 'body' => ApiErrorResponder::build('CSRF_INVALID', 'Security verification failed.')];
        }

        $user = $this->guard->user();
        if ($user === null) {
            return ['status' => 401, 'body' => ApiErrorResponder::build('UNAUTHENTICATED', 'Please sign in.')];
        }

        $input = $request->input();
        $name = trim((string) ($input['name'] ?? ''));
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
        $desc = isset($input['description']) ? trim((string) $input['description']) : null;
        $catId = !empty($input['category_id']) ? (int) $input['category_id'] : null;

        if ($name === '' || strlen($name) > 100) {
            return ['status' => 422, 'body' => ApiErrorResponder::build('VALIDATION_ERROR', 'Room name must be between 1 and 100 characters.')];
        }

        if ($catId !== null) {
            $existingCatRoom = $this->community->getChatRoomByCategoryId($catId);
            if ($existingCatRoom !== null) {
                return ['status' => 422, 'body' => ApiErrorResponder::build('DUPLICATE_CATEGORY_ROOM', 'A chat room for this category already exists.')];
            }
        }

        $existing = $this->community->getChatRoomBySlug($slug);
        if ($existing !== null) {
            $slug .= '-' . substr(md5((string) microtime(true)), 0, 4);
        }

        $roomId = $this->community->createChatRoom($name, $slug, $desc, $catId, $user->id);
        return ['status' => 201, 'body' => ['data' => ['id' => $roomId, 'slug' => $slug, 'name' => $name]]];
    }

    private function blockUser(Request $request, int $targetUserId): array
    {
        if (!$this->validateCsrf($request)) {
            return ['status' => 403, 'body' => ApiErrorResponder::build('CSRF_INVALID', 'Security verification failed.')];
        }
        $user = $this->guard->user();
        if ($user === null) {
            return ['status' => 401, 'body' => ApiErrorResponder::build('UNAUTHENTICATED', 'Please sign in.')];
        }

        $this->community->blockUser($user->id, $targetUserId);
        return ['status' => 200, 'body' => ['data' => ['success' => true, 'message' => 'User blocked.']]];
    }

    private function unblockUser(Request $request, int $targetUserId): array
    {
        if (!$this->validateCsrf($request)) {
            return ['status' => 403, 'body' => ApiErrorResponder::build('CSRF_INVALID', 'Security verification failed.')];
        }
        $user = $this->guard->user();
        if ($user === null) {
            return ['status' => 401, 'body' => ApiErrorResponder::build('UNAUTHENTICATED', 'Please sign in.')];
        }

        $this->community->unblockUser($user->id, $targetUserId);
        return ['status' => 200, 'body' => ['data' => ['success' => true, 'message' => 'User unblocked.']]];
    }

    private function reportUser(Request $request, int $targetUserId): array
    {
        if (!$this->validateCsrf($request)) {
            return ['status' => 403, 'body' => ApiErrorResponder::build('CSRF_INVALID', 'Security verification failed.')];
        }
        $user = $this->guard->user();
        if ($user === null) {
            return ['status' => 401, 'body' => ApiErrorResponder::build('UNAUTHENTICATED', 'Please sign in.')];
        }

        $input = $request->input();
        $reason = trim((string) ($input['reason'] ?? ''));
        if ($reason === '') {
            return ['status' => 422, 'body' => ApiErrorResponder::build('VALIDATION_ERROR', 'Please provide a reason.')];
        }

        $this->community->reportUser($user->id, $targetUserId, $reason);
        return ['status' => 200, 'body' => ['data' => ['success' => true, 'message' => 'Report submitted for review.']]];
    }
}
