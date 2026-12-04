<?php
declare(strict_types=1);
/**
 * Shared Admin Navigation Sub-Bar across all Admin Control Center pages.
 * Expects $activeNav and optional $adminNavQueue.
 */
$queue = $adminNavQueue ?? [];
$navItems = [
    [
        'key' => 'admin_overview',
        'href' => '/admin/dashboard',
        'icon' => '📊',
        'label' => 'Overview & Stats',
        'badge' => 0,
    ],
    [
        'key' => 'users',
        'href' => '/admin/users-page',
        'icon' => '👤',
        'label' => 'Users',
        'badge' => 0,
    ],
    [
        'key' => 'admin_communities',
        'href' => '/admin/communities-page',
        'icon' => '🏘️',
        'label' => 'Groups',
        'badge' => 0,
    ],
    [
        'key' => 'admin_categories',
        'href' => '/admin/categories-page',
        'icon' => '📁',
        'label' => 'Categories',
        'badge' => 0,
    ],
    [
        'key' => 'ebook_moderation',
        'href' => '/admin/ebook-moderation',
        'icon' => '📖',
        'label' => 'eBook Queue',
        'badge' => (int) ($queue['pending_ebooks'] ?? 0),
    ],
    [
        'key' => 'reported_posts',
        'href' => '/admin/reported-posts-page',
        'icon' => '🚩',
        'label' => 'Post Reports',
        'badge' => (int) ($queue['pending_post_reports'] ?? 0)
            + (int) ($queue['pending_comment_reports'] ?? 0)
            + (int) ($queue['pending_review_reports'] ?? 0)
            + (int) ($queue['pending_user_reports'] ?? 0),
    ],
    [
        'key' => 'reported_ebooks',
        'href' => '/admin/reported-ebooks-page',
        'icon' => '📚',
        'label' => 'eBook Reports',
        'badge' => (int) ($queue['pending_ebook_reports'] ?? 0),
    ],
    [
        'key' => 'contact_messages',
        'href' => '/admin/contact-messages-page',
        'icon' => '✉️',
        'label' => 'Inquiries',
        'badge' => (int) ($queue['unread_contact_messages'] ?? 0),
    ],
    [
        'key' => 'audit',
        'href' => '/admin/audit-logs-page',
        'icon' => '🛡️',
        'label' => 'Audit Logs',
        'badge' => 0,
    ],
];
?>
<nav class="admin-subnav glass-panel" aria-label="Admin Control Center Navigation">
  <div class="admin-subnav-brand">
    <span class="admin-subnav-dot" aria-hidden="true"></span>
    <span>Admin Console</span>
  </div>
  <div class="admin-subnav-links">
    <?php foreach ($navItems as $item): ?>
      <?php $isActive = ($activeNav ?? '') === $item['key']; ?>
      <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>"
         class="admin-subnav-link <?= $isActive ? 'active' : '' ?>">
        <span aria-hidden="true"><?= $item['icon'] ?></span>
        <span><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
        <?php if ($item['badge'] > 0): ?>
          <span class="admin-subnav-badge"><?= $item['badge'] ?></span>
        <?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>
</nav>
