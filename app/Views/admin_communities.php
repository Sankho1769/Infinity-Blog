<?php
declare(strict_types=1);
/**
 * Admin Groups & Members Control Center
 */
require __DIR__ . '/partials/admin_nav.php';
$roomsList = $rooms ?? [];
$catsList = $categories ?? [];
$selectedRoom = $inspectedRoom ?? null;
$membersList = $inspectedMembers ?? [];
?>

<div class="dashboard-header dashboard-page-bg" style="margin-bottom: 20px;">
  <div>
    <h1 class="dashboard-greeting">Groups &amp; Members Control</h1>
    <p class="dashboard-subhead">Full admin access to inspect any community group, view all members and profiles, create rooms, or moderate membership.</p>
  </div>
  <button type="button" class="btn btn-primary btn-pill" onclick="openCreateGroupModal()">
    + Create Community Group
  </button>
</div>

<?php if (!empty($groupCreated)): ?>
  <div class="glass-panel admin-feedback-banner ok"><span>✅</span><div>Community group created successfully.</div></div>
<?php endif; ?>
<?php if (!empty($groupUpdated)): ?>
  <div class="glass-panel admin-feedback-banner ok"><span>✅</span><div>Group or membership updated.</div></div>
<?php endif; ?>
<?php if (!empty($groupError)): ?>
  <div class="glass-panel admin-feedback-banner err"><span>⚠️</span><div><?= htmlspecialchars((string) $groupError, ENT_QUOTES, 'UTF-8') ?></div></div>
<?php endif; ?>

<div class="admin-two-col" style="grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);">
  <!-- Left: All Groups Directory -->
  <section class="glass-panel admin-card">
    <div class="admin-card-head">
      <div>
        <h2 class="admin-card-title">All Community Groups (<?= count($roomsList) ?>)</h2>
        <p class="admin-card-subtitle">Admins can access active and inactive groups without joining</p>
      </div>
    </div>

    <div class="table-responsive">
      <table class="data-table">
        <thead>
          <tr>
            <th>Group</th>
            <th>Members</th>
            <th>Msgs</th>
            <th>Status</th>
            <th style="text-align: right;">Access &amp; Controls</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($roomsList as $rm): ?>
            <?php
              $rmSlug = (string) ($rm['slug'] ?? '');
              $isSelected = $selectedRoom !== null && (int) $selectedRoom['id'] === (int) $rm['id'];
            ?>
            <tr style="<?= $isSelected ? 'background: rgba(37, 99, 235, 0.06);' : '' ?>">
              <td>
                <div style="font-weight: 700; color: var(--text-dark);">
                  <?= htmlspecialchars(\InfinityBlog\Community\CommunityNameFormatter::format((string) ($rm['name'] ?? '')), ENT_QUOTES, 'UTF-8') ?>
                </div>
                <div style="font-size: 0.76rem; color: var(--text-muted); font-family: monospace;">/<?= htmlspecialchars($rmSlug, ENT_QUOTES, 'UTF-8') ?></div>
              </td>
              <td><strong><?= (int) ($rm['member_count'] ?? 0) ?></strong></td>
              <td><?= (int) ($rm['message_count'] ?? 0) ?></td>
              <td>
                <span class="badge <?= !empty($rm['is_active']) ? 'badge-published' : 'badge-draft' ?>">
                  <?= !empty($rm['is_active']) ? 'Active' : 'Inactive' ?>
                </span>
              </td>
              <td style="text-align: right; white-space: nowrap;">
                <div style="display: inline-flex; gap: 4px; flex-wrap: wrap; justify-content: flex-end;">
                  <a href="/admin/communities-page?inspect=<?= urlencode($rmSlug) ?>" class="btn <?= $isSelected ? 'btn-primary' : 'btn-secondary' ?> btn-sm" title="Inspect Group Members">
                    👥 Members
                  </a>
                  <a href="/chat/<?= urlencode($rmSlug) ?>" class="btn btn-secondary btn-sm" title="Open Live Chat as Admin">
                    💬 Chat
                  </a>
                  <a href="/community/<?= urlencode($rmSlug) ?>" class="btn btn-secondary btn-sm" title="Open Group Page">
                    🔗 View
                  </a>
                  <form method="POST" action="/admin/communities/<?= (int) $rm['id'] ?>/toggle" style="display: inline;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <button type="submit" class="btn btn-secondary btn-sm">
                      <?= !empty($rm['is_active']) ? 'Pause' : 'Activate' ?>
                    </button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- Right: Inspected Group Members & Profile Links -->
  <section class="glass-panel admin-card">
    <div class="admin-card-head">
      <div>
        <h2 class="admin-card-title">
          <?php if ($selectedRoom !== null): ?>
            Members: <?= htmlspecialchars(\InfinityBlog\Community\CommunityNameFormatter::format((string) ($selectedRoom['name'] ?? '')), ENT_QUOTES, 'UTF-8') ?>
          <?php else: ?>
            Select a Group
          <?php endif; ?>
        </h2>
        <p class="admin-card-subtitle">
          <?= $selectedRoom !== null ? (count($membersList) . ' joined member(s) · Click any member to view their profile') : 'Click "Members" on any group to inspect its members and profiles.' ?>
        </p>
      </div>
      <?php if ($selectedRoom !== null): ?>
        <a href="/chat/<?= urlencode((string) $selectedRoom['slug']) ?>" class="btn btn-primary btn-sm btn-pill">Enter Group Chat →</a>
      <?php endif; ?>
    </div>

    <?php if ($selectedRoom === null): ?>
      <div class="admin-empty-mini">Select a community group on the left to inspect its members.</div>
    <?php elseif (empty($membersList)): ?>
      <div class="admin-empty-mini">No users have joined this group yet. As admin, you still have full access to <a href="/chat/<?= urlencode((string) $selectedRoom['slug']) ?>">enter its live chat</a> or <a href="/community/<?= urlencode((string) $selectedRoom['slug']) ?>">view its feed</a>.</div>
    <?php else: ?>
      <div style="display: flex; flex-direction: column; gap: 10px;">
        <?php foreach ($membersList as $mem): ?>
          <?php
            $mName = (string) ($mem['display_name'] ?: $mem['username']);
            $mUsername = (string) ($mem['username'] ?? $mem['id']);
            $mAvatar = $mem['avatar_url'] ?? null;
          ?>
          <div class="admin-audit-row" style="align-items: center;">
            <div style="display: flex; align-items: center; gap: 10px; min-width: 0; flex: 1;">
              <?php if (!empty($mAvatar)): ?>
                <img src="<?= htmlspecialchars((string) $mAvatar, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($mName, ENT_QUOTES, 'UTF-8') ?>" style="width: 38px; height: 38px; border-radius: 50%; object-fit: cover; flex-shrink: 0;">
              <?php else: ?>
                <div style="width: 38px; height: 38px; border-radius: 50%; background: var(--primary-gradient); color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 800; flex-shrink: 0;">
                  <?= strtoupper(mb_substr($mName, 0, 1)) ?>
                </div>
              <?php endif; ?>
              <div style="min-width: 0;">
                <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                  <strong style="color: var(--text-dark);"><?= htmlspecialchars($mName, ENT_QUOTES, 'UTF-8') ?></strong>
                  <span class="user-role-badge <?= ($mem['role'] ?? '') === 'admin' ? 'admin' : '' ?>"><?= htmlspecialchars((string) ($mem['role'] ?? 'user'), ENT_QUOTES, 'UTF-8') ?></span>
                  <span class="badge <?= ($mem['status'] ?? '') === 'active' ? 'badge-published' : 'badge-draft' ?>" style="font-size: 0.68rem;"><?= htmlspecialchars((string) ($mem['status'] ?? 'active'), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div style="font-size: 0.78rem; color: var(--text-muted);">
                  @<?= htmlspecialchars($mUsername, ENT_QUOTES, 'UTF-8') ?>
                  <?php if (!empty($mem['email'])): ?> · <?= htmlspecialchars((string) $mem['email'], ENT_QUOTES, 'UTF-8') ?><?php endif; ?>
                  · Joined <?= !empty($mem['joined_at']) ? date('M j, Y', strtotime((string) $mem['joined_at'])) : '—' ?>
                </div>
              </div>
            </div>

            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
              <a href="/author/<?= urlencode($mUsername) ?>" class="btn btn-secondary btn-sm">Profile</a>
              <a href="/admin/users/<?= (int) $mem['id'] ?>/view" class="btn btn-primary btn-sm">Inspect</a>
              <form method="POST" action="/admin/communities/<?= (int) $selectedRoom['id'] ?>/members/<?= (int) $mem['id'] ?>/remove" style="display: inline;" onsubmit="return confirm('Remove this member from the group?');">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="return_to" value="/admin/communities-page?inspect=<?= urlencode((string) $selectedRoom['slug']) ?>">
                <button type="submit" class="btn btn-danger-subtle btn-sm">Remove</button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>

<!-- Modal: Create Community Group -->
<div id="create-group-modal" class="admin-modal-overlay" role="dialog" aria-modal="true" style="display: none;">
  <div class="admin-modal-card">
    <h3 class="modal-title">Create Community Group</h3>
    <p class="modal-desc">Create a new topic community and live chat room.</p>
    <form method="POST" action="/admin/communities/create">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      <div class="form-group">
        <label for="cg-name" class="form-label">Group Name <span style="color: var(--danger-color);">*</span></label>
        <input type="text" id="cg-name" name="name" class="form-input" maxlength="100" required placeholder="e.g. Cloud Native Architecture">
      </div>
      <div class="form-group">
        <label for="cg-cat" class="form-label">Linked Category (Optional)</label>
        <select id="cg-cat" name="category_id" class="form-select">
          <option value="">None (Standalone Group)</option>
          <?php foreach ($catsList as $cat): ?>
            <option value="<?= (int) $cat['id'] ?>"><?= htmlspecialchars((string) $cat['name'], ENT_QUOTES, 'UTF-8') ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="cg-desc" class="form-label">Description</label>
        <textarea id="cg-desc" name="description" class="form-input" rows="3" maxlength="400" placeholder="Describe what members discuss in this group..."></textarea>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn btn-secondary" onclick="closeCreateGroupModal()">Cancel</button>
        <button type="submit" class="btn btn-primary">Create Group</button>
      </div>
    </form>
  </div>
</div>

<script>
function openCreateGroupModal() {
  const m = document.getElementById('create-group-modal');
  if (!m) return;
  if (m.parentElement !== document.body) document.body.appendChild(m);
  m.style.display = 'flex';
  m.classList.add('open');
}
function closeCreateGroupModal() {
  const m = document.getElementById('create-group-modal');
  m.classList.remove('open');
  m.style.display = 'none';
}
document.getElementById('create-group-modal')?.addEventListener('click', (e) => {
  if (e.target.id === 'create-group-modal') closeCreateGroupModal();
});
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') closeCreateGroupModal();
});
</script>
