<?php require __DIR__ . '/partials/admin_nav.php'; ?>
<!-- Users & Profiles Management (Admin) -->
<div class="dashboard-header dashboard-page-bg">
  <div>
    <h1 class="dashboard-greeting">Users &amp; Profiles Management</h1>
    <p class="dashboard-subhead">Full administrative view of all accounts, roles, profiles, and access controls (<?= (int) ($totalUsers ?? count($users ?? [])) ?> matching).</p>
  </div>

  <button type="button" class="btn btn-primary btn-pill" onclick="openNewUserModal()">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
      <line x1="12" y1="5" x2="12" y2="19"></line>
      <line x1="5" y1="12" x2="19" y2="12"></line>
    </svg>
    Add Author
  </button>
</div>

<!-- Search & Filter Bar -->
<div class="glass-panel" style="padding: 14px 20px; margin-bottom: 18px;">
  <form method="GET" action="/admin/users-page" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
    <input type="search" name="q" class="form-input" placeholder="Search name, @username, or email..."
           value="<?= htmlspecialchars((string) ($searchQuery ?? ''), ENT_QUOTES, 'UTF-8') ?>"
           style="flex: 1; min-width: 220px;">
    <select name="role" class="form-select" style="width: auto; min-width: 130px;">
      <option value="">All Roles</option>
      <option value="admin" <?= ($roleFilter ?? '') === 'admin' ? 'selected' : '' ?>>Admins</option>
      <option value="user" <?= ($roleFilter ?? '') === 'user' ? 'selected' : '' ?>>Users / Authors</option>
    </select>
    <select name="status" class="form-select" style="width: auto; min-width: 130px;">
      <option value="">All Statuses</option>
      <option value="active" <?= ($statusFilter ?? '') === 'active' ? 'selected' : '' ?>>Active</option>
      <option value="inactive" <?= ($statusFilter ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
    </select>
    <button type="submit" class="btn btn-primary btn-sm btn-pill">Filter</button>
    <?php if (!empty($searchQuery) || !empty($roleFilter) || !empty($statusFilter)): ?>
      <a href="/admin/users-page" class="btn btn-secondary btn-sm btn-pill">Reset</a>
    <?php endif; ?>
  </form>
</div>

<div class="glass-panel" style="padding: 24px;">
  <div class="table-responsive">
    <table class="data-table">
      <thead>
        <tr>
          <th style="width: 50px;">#</th>
          <th>Name / Username / Email</th>
          <th>Role</th>
          <th>Status</th>
          <th>Posts</th>
          <th>Last Login</th>
          <th style="text-align: right;">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $user): ?>
          <?php $uUsername = (string) ($user['username'] ?? (string) $user['id']); ?>
          <tr>
            <td style="color: var(--text-muted); font-size: 0.85rem;"><?= (int) $user['id'] ?></td>
            <td>
              <div style="font-weight: 700; color: var(--text-dark);"><?= htmlspecialchars($user['display_name'] ?? $user['username'], ENT_QUOTES, 'UTF-8') ?></div>
              <div style="font-size: 0.8rem; color: var(--text-muted); font-family: monospace;">
                <?= htmlspecialchars(\InfinityBlog\Support\UserIdentityHelper::formatHandle($user['username'] ?? null, $user['display_name'] ?? null), ENT_QUOTES, 'UTF-8') ?>
                <?php if (!empty($user['email'])): ?> · <?= htmlspecialchars((string) $user['email'], ENT_QUOTES, 'UTF-8') ?><?php endif; ?>
              </div>
            </td>
            <td>
              <span class="user-role-badge <?= $user['role'] === 'admin' ? 'admin' : '' ?>"><?= htmlspecialchars($user['role'], ENT_QUOTES, 'UTF-8') ?></span>
            </td>
            <td>
              <?php if ($user['status'] === 'active'): ?>
                <span class="badge badge-published">Active</span>
              <?php else: ?>
                <span class="badge badge-draft">Inactive</span>
              <?php endif; ?>
            </td>
            <td style="font-size: 0.85rem; font-weight: 600;"><?= (int) ($user['post_count'] ?? 0) ?></td>
            <td style="font-size: 0.85rem; color: var(--text-muted);">
              <?= !empty($user['last_login_at']) ? date('M j, Y H:i', strtotime($user['last_login_at'])) : 'Never' ?>
            </td>
            <td style="text-align: right; white-space: nowrap;">
              <div style="display: inline-flex; gap: 6px; justify-content: flex-end; flex-wrap: wrap;">
                <a href="/author/<?= urlencode($uUsername) ?>" class="btn btn-secondary btn-sm" title="View User Profile">
                  Profile
                </a>
                <a href="/admin/users/<?= (int) $user['id'] ?>/view" class="btn btn-primary btn-sm" title="Full Admin User Inspector">
                  Inspect
                </a>
                <?php if ($user['role'] !== 'admin'): ?>
                  <button type="button" class="btn btn-secondary btn-sm" onclick="toggleUserStatus(<?= (int) $user['id'] ?>, '<?= $user['status'] === 'active' ? 'inactive' : 'active' ?>')">
                    <?= $user['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                  </button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal: Add Author Account -->
<div id="new-user-modal" class="admin-modal-overlay" role="dialog" aria-modal="true" style="display: none;">
  <div class="admin-modal-card">
    <h3 class="modal-title">Create Author Account</h3>
    <p class="modal-desc">Provision a new author account. Passwords must be at least 12 characters.</p>

    <div id="user-error-alert" class="alert-banner alert-error" style="display: none;"></div>

    <form id="create-user-form">
      <div class="form-group">
        <label for="u-display-name" class="form-label">Full Name / Display Name <span style="color: var(--danger-color);">*</span></label>
        <input type="text" id="u-display-name" class="form-input" placeholder="e.g. Cristine Palmer" required>
      </div>

      <div class="form-group">
        <label for="u-username" class="form-label">Username <span style="color: var(--danger-color);">*</span></label>
        <input type="text" id="u-username" class="form-input" placeholder="e.g. cristine_palmer" required>
      </div>

      <div class="form-group">
        <label for="u-password" class="form-label">Temporary Password <span style="color: var(--danger-color);">*</span></label>
        <input type="password" id="u-password" class="form-input" placeholder="At least 12 characters" required minlength="12">
      </div>

      <div class="modal-actions">
        <button type="button" class="btn btn-secondary" onclick="closeNewUserModal()">Cancel</button>
        <button type="submit" id="save-user-btn" class="btn btn-primary">Create Account</button>
      </div>
    </form>
  </div>
</div>

<script>
function openNewUserModal() {
  const m = document.getElementById('new-user-modal');
  if (!m) return;
  if (m.parentElement !== document.body) document.body.appendChild(m);
  m.style.display = 'flex';
  m.classList.add('open');
}
function closeNewUserModal() {
  const m = document.getElementById('new-user-modal');
  if (!m) return;
  m.classList.remove('open');
  m.style.display = 'none';
}

document.addEventListener('DOMContentLoaded', () => {
  const modal = document.getElementById('new-user-modal');
  modal?.addEventListener('click', (e) => {
    if (e.target === modal) closeNewUserModal();
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeNewUserModal();
  });

  const form = document.getElementById('create-user-form');
  const errorBox = document.getElementById('user-error-alert');
  const saveBtn = document.getElementById('save-user-btn');

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    errorBox.style.display = 'none';

    const username = document.getElementById('u-username').value.trim();
    const display_name = document.getElementById('u-display-name').value.trim();
    const password = document.getElementById('u-password').value;

    if (!username || !display_name || !password) {
      errorBox.textContent = 'All fields are required.';
      errorBox.style.display = 'flex';
      return;
    }

    saveBtn.disabled = true;
    saveBtn.textContent = 'Creating Account...';
    try {
      let csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || document.querySelector('input[name="csrf_token"]')?.value;
      if (!csrf && window.BlogCMS && typeof window.BlogCMS.ensureCsrfToken === 'function') {
        csrf = await window.BlogCMS.ensureCsrfToken();
      }
      const res = await fetch('/admin/users', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-Token': csrf || ''
        },
        body: JSON.stringify({ username, display_name, password })
      });
      const data = await res.json();
      if (res.ok) {
        window.location.reload();
      } else {
        errorBox.textContent = data.error?.message || 'Could not create author account.';
        errorBox.style.display = 'flex';
        saveBtn.disabled = false;
        saveBtn.textContent = 'Create Account';
      }
    } catch (err) {
      errorBox.textContent = 'Network error.';
      errorBox.style.display = 'flex';
      saveBtn.disabled = false;
      saveBtn.textContent = 'Create Account';
    }
  });

  window.toggleUserStatus = async function (id, newStatus) {
    const action = newStatus === 'active' ? 'activate' : 'deactivate';
    if (!confirm(`Are you sure you want to ${action} this account?`)) return;
    try {
      const csrf = (window.BlogCMS && typeof window.BlogCMS.ensureCsrfToken === 'function')
        ? await window.BlogCMS.ensureCsrfToken()
        : (document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '');
      const res = await fetch(`/admin/users/${id}/${action}`, {
        method: 'POST',
        headers: {
          'Accept': 'application/json',
          'X-CSRF-Token': csrf || ''
        }
      });
      if (res.ok) window.location.reload();
      else {
        const d = await res.json().catch(() => ({}));
        alert(d.error?.message || `Failed to ${action} account.`);
      }
    } catch (e) {
      alert('Network error.');
    }
  };
});
</script>
