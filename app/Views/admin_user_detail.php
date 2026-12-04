<?php
declare(strict_types=1);
/**
 * Admin User & Profile Full Inspector
 */
require __DIR__ . '/partials/admin_nav.php';
$u = $targetUser ?? [];
$uId = (int) ($u['id'] ?? 0);
$uName = (string) ($u['display_name'] ?: $u['username'] ?? 'User');
$uUsername = (string) ($u['username'] ?? (string) $uId);
$uAvatar = \InfinityBlog\Posts\ArticleImageHelper::resolveAvatarUrl($u['avatar_path'] ?? null);
$isSelfAdmin = ((int) ($currentAdminId ?? 0)) === $uId;
?>

<div class="dashboard-header dashboard-page-bg" style="margin-bottom: 20px;">
  <div>
    <div style="font-size: 0.8rem; color: var(--text-muted); margin-bottom: 6px;">
      <a href="/admin/users-page" style="color: var(--text-muted); text-decoration: none;">← Back to Users Management</a>
    </div>
    <h1 class="dashboard-greeting"><?= htmlspecialchars($uName, ENT_QUOTES, 'UTF-8') ?></h1>
    <p class="dashboard-subhead">
      @<?= htmlspecialchars($uUsername, ENT_QUOTES, 'UTF-8') ?> · User #<?= $uId ?> · Full Administrative Profile &amp; Activity Inspector
    </p>
  </div>
  <div style="display: flex; gap: 8px; flex-wrap: wrap;">
    <a href="/author/<?= urlencode($uUsername) ?>" class="btn btn-secondary btn-pill btn-sm">👤 Open Public Profile</a>
    <?php if (($u['role'] ?? '') !== 'admin'): ?>
      <button type="button" class="btn btn-primary btn-pill btn-sm"
              onclick="adminToggleUserAccount(<?= $uId ?>, '<?= ($u['status'] ?? '') === 'active' ? 'deactivate' : 'activate' ?>')">
        <?= ($u['status'] ?? '') === 'active' ? 'Deactivate Account' : 'Activate Account' ?>
      </button>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($roleUpdated)): ?>
  <div class="glass-panel admin-feedback-banner ok"><span>✅</span><div>Account role updated successfully.</div></div>
<?php endif; ?>
<?php if (!empty($roleError)): ?>
  <div class="glass-panel admin-feedback-banner err"><span>⚠️</span><div><?= htmlspecialchars((string) $roleError, ENT_QUOTES, 'UTF-8') ?></div></div>
<?php endif; ?>

<div class="admin-two-col" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1.35fr);">
  <!-- Left: Full Profile Metadata & Role Controls -->
  <section class="glass-panel admin-card">
    <div style="display: flex; align-items: center; gap: 16px; margin-bottom: 18px;">
      <?php if (!empty($uAvatar)): ?>
        <img src="<?= htmlspecialchars($uAvatar, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($uName, ENT_QUOTES, 'UTF-8') ?>" style="width: 68px; height: 68px; border-radius: 50%; object-fit: cover;">
      <?php else: ?>
        <div style="width: 68px; height: 68px; border-radius: 50%; background: var(--primary-gradient); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 1.8rem; font-weight: 800;">
          <?= strtoupper(mb_substr($uName, 0, 1)) ?>
        </div>
      <?php endif; ?>
      <div>
        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
          <h2 class="admin-card-title"><?= htmlspecialchars($uName, ENT_QUOTES, 'UTF-8') ?></h2>
          <span class="user-role-badge <?= ($u['role'] ?? '') === 'admin' ? 'admin' : '' ?>"><?= htmlspecialchars((string) ($u['role'] ?? 'user'), ENT_QUOTES, 'UTF-8') ?></span>
          <span class="badge <?= ($u['status'] ?? '') === 'active' ? 'badge-published' : 'badge-draft' ?>"><?= htmlspecialchars((string) ($u['status'] ?? 'active'), ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div style="font-size: 0.84rem; color: var(--text-muted); margin-top: 4px;">
          <?= !empty($u['email']) ? htmlspecialchars((string) $u['email'], ENT_QUOTES, 'UTF-8') : 'No email set' ?>
        </div>
      </div>
    </div>

    <div class="admin-health-grid" style="margin-bottom: 18px;">
      <div class="admin-health-item">
        <span class="admin-health-label">Profile Visibility</span>
        <strong class="admin-health-val"><?= htmlspecialchars(ucfirst((string) ($u['profile_visibility'] ?? 'public')), ENT_QUOTES, 'UTF-8') ?></strong>
      </div>
      <div class="admin-health-item">
        <span class="admin-health-label">Social Reach</span>
        <strong class="admin-health-val"><?= (int) ($followerCount ?? 0) ?> followers · <?= (int) ($followingCount ?? 0) ?> following</strong>
      </div>
      <div class="admin-health-item">
        <span class="admin-health-label">Last Login</span>
        <strong class="admin-health-val"><?= !empty($u['last_login_at']) ? htmlspecialchars((string) $u['last_login_at'], ENT_QUOTES, 'UTF-8') : 'Never' ?></strong>
      </div>
      <div class="admin-health-item">
        <span class="admin-health-label">Joined On</span>
        <strong class="admin-health-val"><?= !empty($u['created_at']) ? htmlspecialchars((string) $u['created_at'], ENT_QUOTES, 'UTF-8') : '—' ?></strong>
      </div>
    </div>

    <?php if (!empty($u['bio']) || !empty($u['location']) || !empty($u['website'])): ?>
      <div style="padding: 12px 14px; border-radius: 12px; background: var(--glass-bg); border: 1px solid var(--glass-border); margin-bottom: 18px; font-size: 0.86rem; color: var(--text-muted);">
        <?php if (!empty($u['bio'])): ?><p style="margin: 0 0 8px; color: var(--text-dark);"><?= nl2br(htmlspecialchars((string) $u['bio'], ENT_QUOTES, 'UTF-8')) ?></p><?php endif; ?>
        <?php if (!empty($u['location'])): ?><div>📍 <?= htmlspecialchars((string) $u['location'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
        <?php if (!empty($u['website'])): ?><div>🔗 <?= htmlspecialchars((string) $u['website'], ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
      </div>
    <?php endif; ?>

    <!-- Role & Access Controls -->
    <div style="padding-top: 14px; border-top: 1px solid var(--glass-border);">
      <h3 class="admin-mini-heading">Role Management</h3>
      <?php if ($isSelfAdmin): ?>
        <p style="font-size: 0.82rem; color: var(--text-muted); margin: 0;">You are currently signed in as this administrator account.</p>
      <?php else: ?>
        <form method="POST" action="/admin/users/<?= $uId ?>/role" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
          <select name="role" class="form-select" style="max-width: 220px;">
            <option value="user" <?= ($u['role'] ?? '') !== 'admin' ? 'selected' : '' ?>>Author / User (Can Write Articles)</option>
            <option value="admin" <?= ($u['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Administrator (Notices &amp; Full Moderation)</option>
          </select>
          <button type="submit" class="btn btn-primary btn-sm" onclick="return confirm('Change account role? Existing sessions will be refreshed.');">Update Role</button>
        </form>
      <?php endif; ?>
    </div>
  </section>

  <!-- Right: Joined Groups, Posts, Comments & Audit Trail -->
  <div style="display: flex; flex-direction: column; gap: 20px;">
    <section class="glass-panel admin-card">
      <div class="admin-card-head">
        <div>
          <h2 class="admin-card-title">Joined Community Groups (<?= count($joinedGroups ?? []) ?>)</h2>
          <p class="admin-card-subtitle">Groups this account belongs to — click any group to inspect members or enter chat</p>
        </div>
        <a href="/admin/communities-page" class="section-link">Groups Admin →</a>
      </div>
      <?php if (empty($joinedGroups)): ?>
        <div class="admin-empty-mini">Not a member of any community groups yet.</div>
      <?php else: ?>
        <div style="display: flex; flex-wrap: wrap; gap: 8px;">
          <?php foreach ($joinedGroups as $grp): ?>
            <div class="admin-queue-chip">
              <a href="/admin/communities-page?inspect=<?= urlencode((string) $grp['slug']) ?>" style="color: inherit; text-decoration: none; font-weight: 700;">
                🏘️ <?= htmlspecialchars(\InfinityBlog\Community\CommunityNameFormatter::format((string) $grp['name']), ENT_QUOTES, 'UTF-8') ?>
              </a>
              <a href="/chat/<?= urlencode((string) $grp['slug']) ?>" style="font-size: 0.75rem; color: #2563eb; text-decoration: none;">Chat</a>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <section class="glass-panel admin-card">
      <div class="admin-card-head">
        <div>
          <h2 class="admin-card-title">Articles &amp; Drafts (<?= count($userPosts ?? []) ?>)</h2>
          <p class="admin-card-subtitle">Content owned by this account</p>
        </div>
      </div>
      <?php if (empty($userPosts)): ?>
        <div class="admin-empty-mini">No articles or drafts created by this account.</div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="data-table">
            <thead><tr><th>Title</th><th>Status</th><th>Views</th><th style="text-align: right;">Open</th></tr></thead>
            <tbody>
              <?php foreach ($userPosts as $p): ?>
                <tr>
                  <td style="font-weight: 600;"><?= htmlspecialchars((string) $p['title'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td><span class="badge <?= ($p['status'] ?? '') === 'published' ? 'badge-published' : 'badge-draft' ?>"><?= htmlspecialchars((string) $p['status'], ENT_QUOTES, 'UTF-8') ?></span></td>
                  <td><?= (int) ($p['views_count'] ?? 0) ?></td>
                  <td style="text-align: right;">
                    <?php if (($p['status'] ?? '') === 'published'): ?>
                      <a href="/article/<?= (int) $p['id'] ?>" class="btn btn-secondary btn-sm">View</a>
                    <?php endif; ?>
                    <a href="/posts/<?= (int) $p['id'] ?>/edit" class="btn btn-secondary btn-sm">Edit</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <section class="glass-panel admin-card">
      <div class="admin-card-head">
        <div>
          <h2 class="admin-card-title">Recent Audit Events (<?= count($userAuditLogs ?? []) ?>)</h2>
          <p class="admin-card-subtitle">Security and account actions linked to this user</p>
        </div>
      </div>
      <?php if (empty($userAuditLogs)): ?>
        <div class="admin-empty-mini">No audit records found for this user.</div>
      <?php else: ?>
        <div class="admin-audit-feed">
          <?php foreach ($userAuditLogs as $log): ?>
            <div class="admin-audit-row">
              <span class="badge badge-category" style="font-family: monospace; font-size: 0.74rem;"><?= htmlspecialchars((string) $log['action'], ENT_QUOTES, 'UTF-8') ?></span>
              <time class="admin-audit-time"><?= htmlspecialchars((string) $log['created_at'], ENT_QUOTES, 'UTF-8') ?></time>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>
</div>

<script>
async function adminToggleUserAccount(id, action) {
  if (!confirm(`Are you sure you want to ${action} this account?`)) return;
  try {
    const csrf = (window.BlogCMS && typeof window.BlogCMS.ensureCsrfToken === 'function')
      ? await window.BlogCMS.ensureCsrfToken()
      : (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '');
    const res = await fetch(`/admin/users/${id}/${action}`, {
      method: 'POST',
      headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf }
    });
    if (res.ok) window.location.reload();
    else {
      const data = await res.json().catch(() => ({}));
      alert(data.error?.message || `Failed to ${action} account.`);
    }
  } catch (e) {
    alert('Network error.');
  }
}
</script>
