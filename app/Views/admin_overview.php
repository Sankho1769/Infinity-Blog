<?php
declare(strict_types=1);
/**
 * Admin Command Center — Detailed Platform Analytics, Diagrams, Moderation & Official Notices
 */
$users = $overview['users'] ?? [];
$posts = $overview['posts'] ?? [];
$engagement = $overview['engagement'] ?? [];
$ebooks = $overview['ebooks'] ?? [];
$moderation = $overview['moderation'] ?? [];
$timeline = $overview['timeline'] ?? [];
$categories = $overview['categories'] ?? [];
$contentTypes = $overview['contentTypes'] ?? [];
$auditBreakdown = $overview['auditBreakdown'] ?? ['total' => 0, 'by_domain' => [], 'top_actions' => []];
$recentAuditLogs = $overview['recentAuditLogs'] ?? [];
$topPosts = $overview['topPosts'] ?? [];
$topAuthors = $overview['topAuthors'] ?? [];
$recentUsers = $overview['recentUsers'] ?? [];
$topChatRooms = $overview['topChatRooms'] ?? [];
$pendingEbooksList = $overview['pendingEbooksList'] ?? [];
$recentInquiries = $overview['recentInquiries'] ?? [];
$readerFunnel = $overview['readerFunnel'] ?? [];
$activeNoticesCount = (int) ($overview['activeNoticesCount'] ?? 0);
$noticesList = $notices ?? [];
$activeDays = (int) ($days ?? 30);
$noticeError = isset($_GET['notice_error']) && is_string($_GET['notice_error']) ? trim($_GET['notice_error']) : '';

require __DIR__ . '/partials/admin_nav.php';

// Precompute SVG Geometry for Multi-Series Timeline Chart (viewBox 760 x 250)
$svgW = 760;
$svgH = 250;
$padL = 42;
$padR = 16;
$padT = 18;
$padB = 34;
$plotW = $svgW - $padL - $padR;
$plotH = $svgH - $padT - $padB;

$maxTimelineVal = 1;
foreach ($timeline as $pt) {
    $maxTimelineVal = max($maxTimelineVal, (int) $pt['users'], (int) $pt['posts'], (int) $pt['interactions'], (int) $pt['audit']);
}
$yCeil = (int) (ceil($maxTimelineVal / 4) * 4);
if ($yCeil < 4) {
    $yCeil = 4;
}

$seriesDefs = [
    'audit' => ['label' => 'Audit Events', 'color' => '#0ea5e9', 'fill' => 'url(#grad-audit)'],
    'posts' => ['label' => 'New Posts', 'color' => '#10b981', 'fill' => 'url(#grad-posts)'],
    'interactions' => ['label' => 'Comments & AI', 'color' => '#f59e0b', 'fill' => 'url(#grad-interactions)'],
    'users' => ['label' => 'New Users', 'color' => '#6366f1', 'fill' => 'url(#grad-users)'],
];

$ptCount = max(1, count($timeline));
$buildSeriesPoints = static function (string $key) use ($timeline, $ptCount, $padL, $padT, $plotW, $plotH, $yCeil): array {
    $coords = [];
    foreach ($timeline as $idx => $row) {
        $x = $ptCount > 1 ? $padL + ($idx / ($ptCount - 1)) * $plotW : $padL + ($plotW / 2);
        $val = (int) ($row[$key] ?? 0);
        $y = $padT + $plotH - (($val / $yCeil) * $plotH);
        $coords[] = ['x' => round($x, 1), 'y' => round($y, 1), 'val' => $val, 'label' => $row['label'], 'date' => $row['date']];
    }
    return $coords;
};

$seriesCoords = [];
foreach (array_keys($seriesDefs) as $sKey) {
    $seriesCoords[$sKey] = $buildSeriesPoints($sKey);
}

// Donut Chart Geometry (Content Status Breakdown)
$totalPostsCount = max(0, (int) ($posts['total'] ?? 0));
$publishedCount = (int) ($posts['published'] ?? 0);
$scheduledCount = (int) ($posts['scheduled'] ?? 0);
$draftOnlyCount = max(0, (int) ($posts['drafts'] ?? 0) - $scheduledCount);
$otherCount = (int) ($posts['other_status'] ?? 0);

$donutSlices = [
    ['label' => 'Published', 'value' => $publishedCount, 'color' => '#10b981'],
    ['label' => 'Drafts', 'value' => $draftOnlyCount, 'color' => '#6366f1'],
    ['label' => 'Scheduled', 'value' => $scheduledCount, 'color' => '#f59e0b'],
    ['label' => 'Other', 'value' => $otherCount, 'color' => '#94a3b8'],
];
$donutCircumference = 2 * M_PI * 56;
$donutTotal = max(1, $totalPostsCount);

$summaryPct = $totalPostsCount > 0 ? round(((int) ($posts['with_summary'] ?? 0) / $totalPostsCount) * 100) : 0;
$audioPct = $totalPostsCount > 0 ? round(((int) ($posts['with_audio'] ?? 0) / $totalPostsCount) * 100) : 0;
$coverPct = $totalPostsCount > 0 ? round(((int) ($posts['with_cover'] ?? 0) / $totalPostsCount) * 100) : 0;
$readSessions = (int) ($engagement['reading_sessions'] ?? 0);
$completionPct = $readSessions > 0 ? round(((int) ($engagement['completed_reads'] ?? 0) / $readSessions) * 100) : 0;

$maxCatPosts = 1;
foreach ($categories as $c) {
    $maxCatPosts = max($maxCatPosts, (int) ($c['total_posts'] ?? 0));
}
?>

<!-- Command Center Header -->
<div class="dashboard-header dashboard-page-bg" style="margin-bottom: 20px;">
  <div>
    <div style="display: inline-flex; align-items: center; gap: 8px; font-size: 0.78rem; font-weight: 700; color: #2563eb; background: rgba(37, 99, 235, 0.1); padding: 4px 12px; border-radius: 999px; margin-bottom: 8px;">
      <span>⚡</span> ADMIN CONTROL CENTER · NOTICES-ONLY POLICY
    </div>
    <h1 class="dashboard-greeting" style="margin-bottom: 4px;">Admin Command Center</h1>
    <p class="dashboard-subhead">
      Deep editorial analytics, reader funnel diagrams, moderation queues, and official notice broadcasting.
      <span style="opacity: 0.75; font-size: 0.82rem; margin-left: 6px;">Updated <?= htmlspecialchars((string) ($overview['generatedAt'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
    </p>
  </div>

  <div class="admin-header-controls">
    <div class="admin-range-pills" role="group" aria-label="Chart Time Window">
      <?php foreach ([7, 14, 30, 90] as $dOpt): ?>
        <a href="/admin/dashboard?days=<?= $dOpt ?>"
           class="admin-range-pill <?= $activeDays === $dOpt ? 'active' : '' ?>">
          <?= $dOpt ?>D
        </a>
      <?php endforeach; ?>
    </div>
    <a href="#admin-notices" class="btn btn-primary btn-pill btn-sm">📢 Post Notice</a>
    <a href="/admin/communities-page" class="btn btn-secondary btn-pill btn-sm">🏘️ Groups</a>
    <a href="/admin/users-page" class="btn btn-secondary btn-pill btn-sm">👤 Users</a>
  </div>
</div>

<?php if (!empty($noticeOnlyBlocked)): ?>
  <div class="glass-panel admin-feedback-banner warn">
    <span>📢</span>
    <div>
      <strong>Notice-Only Policy Active:</strong> Administrators can only publish official platform notices here — article writing, quick-posting, and eBook uploads are reserved for authors.
    </div>
  </div>
<?php endif; ?>

<?php if (!empty($noticePosted)): ?>
  <div class="glass-panel admin-feedback-banner ok">
    <span>✅</span>
    <div>Official platform notice published and live for readers and authors.</div>
  </div>
<?php endif; ?>

<?php if (!empty($noticeUpdated)): ?>
  <div class="glass-panel admin-feedback-banner ok">
    <span>✅</span>
    <div>Platform notice status updated.</div>
  </div>
<?php endif; ?>

<?php if ($noticeError !== ''): ?>
  <div class="glass-panel admin-feedback-banner err">
    <span>⚠️</span>
    <div><?= htmlspecialchars($noticeError, ENT_QUOTES, 'UTF-8') ?></div>
  </div>
<?php endif; ?>

<!-- Moderation & Attention Alert Strip -->
<div class="glass-panel admin-attention-strip <?= ((int) ($moderation['total_actionable'] ?? 0)) > 0 ? 'has-alerts' : 'all-clear' ?>">
  <div class="admin-attention-title">
    <?php if (((int) ($moderation['total_actionable'] ?? 0)) > 0): ?>
      <span class="admin-pulse-dot warn" aria-hidden="true"></span>
      <span><strong><?= (int) ($moderation['total_actionable'] ?? 0) ?></strong> item(s) awaiting admin attention</span>
    <?php else: ?>
      <span class="admin-pulse-dot ok" aria-hidden="true"></span>
      <span>All moderation queues are clear</span>
    <?php endif; ?>
  </div>
  <div class="admin-attention-chips">
    <a href="/admin/ebook-moderation?status=pending" class="admin-queue-chip <?= ((int) ($moderation['pending_ebooks'] ?? 0)) > 0 ? 'warn' : '' ?>">
      <span>📖 Pending eBooks</span>
      <strong><?= (int) ($moderation['pending_ebooks'] ?? 0) ?></strong>
    </a>
    <a href="/admin/reported-posts-page" class="admin-queue-chip <?= ((int) ($moderation['pending_post_reports'] ?? 0)) > 0 ? 'danger' : '' ?>">
      <span>🚩 Post Reports</span>
      <strong><?= (int) ($moderation['pending_post_reports'] ?? 0) ?></strong>
    </a>
    <a href="/admin/reported-ebooks-page?status=pending" class="admin-queue-chip <?= ((int) ($moderation['pending_ebook_reports'] ?? 0)) > 0 ? 'danger' : '' ?>">
      <span>📚 eBook Reports</span>
      <strong><?= (int) ($moderation['pending_ebook_reports'] ?? 0) ?></strong>
    </a>
    <?php $communityReportsTotal = (int) ($moderation['pending_comment_reports'] ?? 0) + (int) ($moderation['pending_review_reports'] ?? 0) + (int) ($moderation['pending_user_reports'] ?? 0); ?>
    <a href="/admin/reported-posts-page?view=community" class="admin-queue-chip <?= $communityReportsTotal > 0 ? 'danger' : '' ?>">
      <span>💬 Community &amp; Reviews</span>
      <strong><?= $communityReportsTotal ?></strong>
    </a>
    <a href="/admin/contact-messages-page" class="admin-queue-chip <?= ((int) ($moderation['unread_contact_messages'] ?? 0)) > 0 ? 'warn' : '' ?>">
      <span>✉️ New Inquiries</span>
      <strong><?= (int) ($moderation['unread_contact_messages'] ?? 0) ?></strong>
    </a>
    <span class="admin-queue-chip <?= ((int) ($moderation['active_rate_limits'] ?? 0)) > 0 ? 'warn' : '' ?>" title="Active IP/account login lockouts">
      <span>🔒 Active Lockouts</span>
      <strong><?= (int) ($moderation['active_rate_limits'] ?? 0) ?></strong>
    </span>
    <a href="#admin-notices" class="admin-queue-chip">
      <span>📢 Live Notices</span>
      <strong><?= $activeNoticesCount ?></strong>
    </a>
  </div>
</div>

<!-- Executive KPI Cards -->
<div class="admin-kpi-grid">
  <div class="glass-panel stat-card admin-kpi-card">
    <div class="stat-icon blue">👥</div>
    <div class="admin-kpi-body">
      <div class="stat-value"><?= number_format((int) ($users['total'] ?? 0)) ?></div>
      <div class="stat-label">Total Accounts &amp; Posture</div>
      <div class="admin-kpi-meta">
        <span><?= (int) ($users['active'] ?? 0) ?> active · <?= (int) ($users['inactive'] ?? 0) ?> inactive · <?= (int) ($users['admins'] ?? 0) ?> admins</span><br>
        <span class="kpi-pos">+<?= (int) ($users['new_7d'] ?? 0) ?> (7d)</span> ·
        <span><?= (int) ($users['active_24h'] ?? 0) ?> online 24h</span> ·
        <span><?= (int) ($users['verified_mobile'] ?? 0) ?> mobile verified</span>
      </div>
    </div>
  </div>

  <div class="glass-panel stat-card admin-kpi-card">
    <div class="stat-icon green">📝</div>
    <div class="admin-kpi-body">
      <div class="stat-value"><?= number_format((int) ($posts['total'] ?? 0)) ?></div>
      <div class="stat-label">Editorial Inventory</div>
      <div class="admin-kpi-meta">
        <span><?= (int) ($posts['published'] ?? 0) ?> published · <?= (int) ($posts['drafts'] ?? 0) ?> drafts · <?= (int) ($posts['scheduled'] ?? 0) ?> scheduled</span><br>
        <span class="kpi-pos">+<?= (int) ($posts['new_7d'] ?? 0) ?> (7d)</span> ·
        <span><?= (int) ($posts['versions_total'] ?? 0) ?> revisions · <?= (int) ($posts['remixes'] ?? 0) ?> remixes</span>
      </div>
    </div>
  </div>

  <div class="glass-panel stat-card admin-kpi-card">
    <div class="stat-icon purple">👁️</div>
    <div class="admin-kpi-body">
      <div class="stat-value"><?= number_format((int) ($posts['total_views'] ?? 0)) ?></div>
      <div class="stat-label">Readership &amp; Retention</div>
      <div class="admin-kpi-meta">
        <span><?= number_format((float) ($posts['avg_views'] ?? 0), 1) ?> avg/published</span> ·
        <span><?= (int) ($engagement['reading_sessions'] ?? 0) ?> sessions</span><br>
        <span><?= (int) ($engagement['completed_reads'] ?? 0) ?> completed (<?= $completionPct ?>%)</span> ·
        <span><?= (int) ($engagement['bookmarks'] ?? 0) ?> bookmarks</span>
      </div>
    </div>
  </div>

  <div class="glass-panel stat-card admin-kpi-card">
    <div class="stat-icon amber">⭐</div>
    <div class="admin-kpi-body">
      <div class="stat-value"><?= number_format((float) ($engagement['avg_score'] ?? 0), 1) ?> ★</div>
      <div class="stat-label">Reader Score &amp; Feedback</div>
      <div class="admin-kpi-meta">
        <span><?= (int) ($engagement['scores_count'] ?? 0) ?> ratings</span> ·
        <span><?= (int) ($engagement['reviews'] ?? 0) ?> written reviews</span><br>
        <span><?= (int) ($engagement['comments'] ?? 0) ?> comments</span> ·
        <span><?= (int) ($engagement['follows'] ?? 0) ?> author follows</span>
      </div>
    </div>
  </div>

  <div class="glass-panel stat-card admin-kpi-card">
    <div class="stat-icon blue">📚</div>
    <div class="admin-kpi-body">
      <div class="stat-value"><?= number_format((int) ($ebooks['total'] ?? 0)) ?></div>
      <div class="stat-label">eBook Library &amp; Queue</div>
      <div class="admin-kpi-meta">
        <span><?= (int) ($ebooks['published'] ?? 0) ?> live · <?= (int) ($ebooks['pending'] ?? 0) ?> pending · <?= (int) ($ebooks['rejected'] ?? 0) ?> rejected</span><br>
        <span><?= (int) ($ebooks['reads_total'] ?? 0) ?> reads</span> ·
        <span><?= (int) ($ebooks['downloads_total'] ?? 0) ?> downloads</span> ·
        <span><?= (int) ($ebooks['saved_count'] ?? 0) ?> saved</span>
      </div>
    </div>
  </div>

  <div class="glass-panel stat-card admin-kpi-card">
    <div class="stat-icon green">💬</div>
    <div class="admin-kpi-body">
      <div class="stat-value"><?= number_format((int) ($engagement['chat_messages'] ?? 0) + (int) ($engagement['direct_messages'] ?? 0)) ?></div>
      <div class="stat-label">Community, AI &amp; Alerts</div>
      <div class="admin-kpi-meta">
        <span><?= (int) ($engagement['chat_rooms_active'] ?? 0) ?> active rooms</span> ·
        <span><?= (int) ($engagement['direct_messages'] ?? 0) ?> DMs</span><br>
        <span><?= (int) ($engagement['ai_assistant_chats'] ?? 0) ?> AI Q&amp;As</span> ·
        <span><?= (int) ($engagement['notifications_unread'] ?? 0) ?>/<?= (int) ($engagement['notifications_total'] ?? 0) ?> unread alerts</span>
      </div>
    </div>
  </div>
</div>

<!-- Row 1: Activity Timeline Diagram + Content Donut & Pipeline -->
<div class="admin-diagrams-row">
  <!-- Diagram 1: Platform Growth & Activity Timeline -->
  <section class="glass-panel admin-card admin-chart-wide" aria-label="Platform Activity Timeline Diagram">
    <div class="admin-card-head">
      <div>
        <h2 class="admin-card-title">Platform Growth &amp; Activity Timeline</h2>
        <p class="admin-card-subtitle">Daily trend across the last <?= $activeDays ?> days (UTC). Click legend pills to toggle series; hover chart to inspect values.</p>
      </div>
      <div class="admin-series-toggles" id="admin-series-toggles">
        <?php foreach ($seriesDefs as $sKey => $sMeta): ?>
          <button type="button" class="admin-series-pill active" data-series="<?= htmlspecialchars($sKey, ENT_QUOTES, 'UTF-8') ?>" style="--series-color: <?= htmlspecialchars($sMeta['color'], ENT_QUOTES, 'UTF-8') ?>;">
            <span class="admin-series-swatch"></span>
            <span><?= htmlspecialchars($sMeta['label'], ENT_QUOTES, 'UTF-8') ?></span>
          </button>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="admin-svg-wrap" id="admin-timeline-wrap">
      <svg class="admin-timeline-svg" id="admin-timeline-svg" viewBox="0 0 <?= $svgW ?> <?= $svgH ?>" preserveAspectRatio="none" role="img" aria-label="Daily platform activity chart">
        <defs>
          <?php foreach ($seriesDefs as $sKey => $sMeta): ?>
            <linearGradient id="grad-<?= htmlspecialchars($sKey, ENT_QUOTES, 'UTF-8') ?>" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stop-color="<?= htmlspecialchars($sMeta['color'], ENT_QUOTES, 'UTF-8') ?>" stop-opacity="0.28"/>
              <stop offset="100%" stop-color="<?= htmlspecialchars($sMeta['color'], ENT_QUOTES, 'UTF-8') ?>" stop-opacity="0.01"/>
            </linearGradient>
          <?php endforeach; ?>
        </defs>

        <?php for ($g = 0; $g <= 4; $g++): ?>
          <?php
            $gy = $padT + ($plotH * ($g / 4));
            $tickVal = (int) round($yCeil * (1 - ($g / 4)));
          ?>
          <line x1="<?= $padL ?>" y1="<?= round($gy, 1) ?>" x2="<?= $svgW - $padR ?>" y2="<?= round($gy, 1) ?>" class="admin-chart-grid"/>
          <text x="<?= $padL - 8 ?>" y="<?= round($gy + 4, 1) ?>" text-anchor="end" class="admin-chart-axis-text"><?= $tickVal ?></text>
        <?php endfor; ?>

        <?php foreach ($seriesDefs as $sKey => $sMeta): ?>
          <?php
            $pts = $seriesCoords[$sKey];
            $polyPts = implode(' ', array_map(static fn ($p) => $p['x'] . ',' . $p['y'], $pts));
            $firstX = $pts[0]['x'] ?? $padL;
            $lastX = $pts[count($pts) - 1]['x'] ?? ($svgW - $padR);
            $baseY = $padT + $plotH;
            $areaPath = 'M ' . $firstX . ' ' . $baseY . ' '
                . implode(' ', array_map(static fn ($p) => 'L ' . $p['x'] . ' ' . $p['y'], $pts))
                . ' L ' . $lastX . ' ' . $baseY . ' Z';
          ?>
          <g class="admin-chart-series" data-series-group="<?= htmlspecialchars($sKey, ENT_QUOTES, 'UTF-8') ?>">
            <path d="<?= $areaPath ?>" fill="<?= htmlspecialchars($sMeta['fill'], ENT_QUOTES, 'UTF-8') ?>" class="admin-chart-area"/>
            <polyline points="<?= $polyPts ?>" fill="none" stroke="<?= htmlspecialchars($sMeta['color'], ENT_QUOTES, 'UTF-8') ?>" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" class="admin-chart-line"/>
            <?php foreach ($pts as $pt): ?>
              <?php if ($pt['val'] > 0): ?>
                <circle cx="<?= $pt['x'] ?>" cy="<?= $pt['y'] ?>" r="3" fill="<?= htmlspecialchars($sMeta['color'], ENT_QUOTES, 'UTF-8') ?>" class="admin-chart-dot"/>
              <?php endif; ?>
            <?php endforeach; ?>
          </g>
        <?php endforeach; ?>

        <?php
          $step = max(1, (int) floor(($ptCount - 1) / 5));
          foreach ($timeline as $idx => $row):
              if ($idx === 0 || $idx === $ptCount - 1 || ($idx % $step === 0 && ($ptCount - 1 - $idx) >= max(2, (int) floor($step / 2)))):
                  $lx = $ptCount > 1 ? $padL + ($idx / ($ptCount - 1)) * $plotW : $padL + ($plotW / 2);
        ?>
          <text x="<?= round($lx, 1) ?>" y="<?= $svgH - 8 ?>" text-anchor="middle" class="admin-chart-axis-text">
            <?= htmlspecialchars($row['label'], ENT_QUOTES, 'UTF-8') ?>
          </text>
        <?php endif; endforeach; ?>

        <line id="admin-chart-crosshair" x1="0" y1="<?= $padT ?>" x2="0" y2="<?= $padT + $plotH ?>" class="admin-chart-crosshair" style="display: none;"/>
      </svg>

      <div id="admin-chart-tooltip" class="admin-chart-tooltip" style="display: none;"></div>
    </div>
  </section>

  <!-- Diagram 2: Content Status Donut & AI/Media Enrichment -->
  <section class="glass-panel admin-card" aria-label="Content Composition and Enrichment Diagram">
    <div class="admin-card-head">
      <div>
        <h2 class="admin-card-title">Content &amp; AI Pipeline</h2>
        <p class="admin-card-subtitle">Status mix, format tags &amp; media enrichment</p>
      </div>
      <a href="/posts/manage" class="section-link">Manage →</a>
    </div>

    <div class="admin-donut-layout">
      <div class="admin-donut-box">
        <svg viewBox="0 0 150 150" class="admin-donut-svg" role="img" aria-label="Post status distribution donut chart">
          <circle cx="75" cy="75" r="56" fill="none" stroke="rgba(148, 163, 184, 0.16)" stroke-width="18"/>
          <?php
            $offsetAcc = 0.0;
            foreach ($donutSlices as $slice):
                if ($slice['value'] <= 0) {
                    continue;
                }
                $len = ($slice['value'] / $donutTotal) * $donutCircumference;
                $dashArray = round($len, 2) . ' ' . round($donutCircumference, 2);
                $dashOffset = -round($offsetAcc, 2);
                $offsetAcc += $len;
          ?>
            <circle cx="75" cy="75" r="56"
                    fill="none"
                    stroke="<?= htmlspecialchars($slice['color'], ENT_QUOTES, 'UTF-8') ?>"
                    stroke-width="18"
                    stroke-dasharray="<?= $dashArray ?>"
                    stroke-dashoffset="<?= $dashOffset ?>"
                    transform="rotate(-90 75 75)"
                    class="admin-donut-seg">
              <title><?= htmlspecialchars($slice['label'] . ': ' . $slice['value'], ENT_QUOTES, 'UTF-8') ?></title>
            </circle>
          <?php endforeach; ?>
          <text x="75" y="71" text-anchor="middle" class="admin-donut-center-num"><?= $totalPostsCount ?></text>
          <text x="75" y="89" text-anchor="middle" class="admin-donut-center-lbl">POSTS</text>
        </svg>
      </div>

      <div class="admin-donut-legend">
        <?php foreach ($donutSlices as $slice): ?>
          <?php $pct = $totalPostsCount > 0 ? round(($slice['value'] / $totalPostsCount) * 100) : 0; ?>
          <div class="admin-legend-row">
            <span class="admin-legend-dot" style="background: <?= htmlspecialchars($slice['color'], ENT_QUOTES, 'UTF-8') ?>;"></span>
            <span class="admin-legend-name"><?= htmlspecialchars($slice['label'], ENT_QUOTES, 'UTF-8') ?></span>
            <strong class="admin-legend-val"><?= $slice['value'] ?> <small>(<?= $pct ?>%)</small></strong>
          </div>
        <?php endforeach; ?>
        <?php if (!empty($contentTypes)): ?>
          <div class="admin-type-chips">
            <?php foreach ($contentTypes as $ct): ?>
              <span class="admin-type-chip"><?= htmlspecialchars(strtoupper(str_replace('_', ' ', (string) $ct['type'])), ENT_QUOTES, 'UTF-8') ?>: <strong><?= (int) $ct['count'] ?></strong></span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="admin-progress-list">
      <div class="admin-progress-item">
        <div class="admin-progress-head"><span>✨ AI Summaries Coverage</span><strong><?= $summaryPct ?>% (<?= (int) ($posts['with_summary'] ?? 0) ?>/<?= $totalPostsCount ?>)</strong></div>
        <div class="admin-progress-track"><div class="admin-progress-fill" style="width: <?= $summaryPct ?>%; background: linear-gradient(90deg, #6366f1, #8b5cf6);"></div></div>
      </div>
      <div class="admin-progress-item">
        <div class="admin-progress-head"><span>🎧 TTS Audio Narration</span><strong><?= $audioPct ?>% (<?= (int) ($posts['with_audio'] ?? 0) ?>/<?= $totalPostsCount ?>)</strong></div>
        <div class="admin-progress-track"><div class="admin-progress-fill" style="width: <?= $audioPct ?>%; background: linear-gradient(90deg, #0ea5e9, #38bdf8);"></div></div>
      </div>
      <div class="admin-progress-item">
        <div class="admin-progress-head"><span>🖼️ Cover Artwork Attached</span><strong><?= $coverPct ?>% (<?= (int) ($posts['with_cover'] ?? 0) ?>/<?= $totalPostsCount ?>)</strong></div>
        <div class="admin-progress-track"><div class="admin-progress-fill" style="width: <?= $coverPct ?>%; background: linear-gradient(90deg, #10b981, #34d399);"></div></div>
      </div>
      <div class="admin-progress-item">
        <div class="admin-progress-head"><span>📖 Reader Completion Rate</span><strong><?= $completionPct ?>% (<?= (int) ($engagement['completed_reads'] ?? 0) ?>/<?= $readSessions ?>)</strong></div>
        <div class="admin-progress-track"><div class="admin-progress-fill" style="width: <?= $completionPct ?>%; background: linear-gradient(90deg, #f59e0b, #fbbf24);"></div></div>
      </div>
    </div>
  </section>
</div>

<!-- Row 2: Category Distribution Bar Chart + Audit & Security Breakdown -->
<div class="admin-two-col">
  <section class="glass-panel admin-card" aria-label="Category Distribution Diagram">
    <div class="admin-card-head">
      <div>
        <h2 class="admin-card-title">Category Distribution &amp; Reach</h2>
        <p class="admin-card-subtitle">Top categories by article volume and cumulative readership</p>
      </div>
      <a href="/admin/categories-page" class="section-link">Categories →</a>
    </div>

    <?php if (empty($categories)): ?>
      <p style="color: var(--text-muted); font-size: 0.9rem;">No categories found.</p>
    <?php else: ?>
      <div class="admin-hbar-list">
        <?php foreach ($categories as $cat): ?>
          <?php
            $cTotal = (int) ($cat['total_posts'] ?? 0);
            $cPub = (int) ($cat['published_posts'] ?? 0);
            $cViews = (int) ($cat['total_views'] ?? 0);
            $barPct = $maxCatPosts > 0 ? max($cTotal > 0 ? 6 : 0, round(($cTotal / $maxCatPosts) * 100)) : 0;
            $pubSubPct = $cTotal > 0 ? round(($cPub / $cTotal) * 100) : 0;
          ?>
          <div class="admin-hbar-item">
            <div class="admin-hbar-top">
              <span class="admin-hbar-name">
                <?= htmlspecialchars((string) ($cat['name'] ?? 'Uncategorized'), ENT_QUOTES, 'UTF-8') ?>
                <?php if ((int) ($cat['is_active'] ?? 1) === 0): ?>
                  <span class="badge badge-draft" style="font-size: 0.68rem; padding: 1px 6px;">Inactive</span>
                <?php endif; ?>
              </span>
              <span class="admin-hbar-nums">
                <strong><?= $cTotal ?></strong> posts (<?= $cPub ?> live) · <?= number_format($cViews) ?> views
              </span>
            </div>
            <div class="admin-hbar-track" title="<?= $cPub ?> published / <?= $cTotal ?> total">
              <div class="admin-hbar-fill" style="width: <?= $barPct ?>%;">
                <div class="admin-hbar-fill-pub" style="width: <?= $pubSubPct ?>%;"></div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <section class="glass-panel admin-card" aria-label="Security and Audit Telemetry Diagram">
    <div class="admin-card-head">
      <div>
        <h2 class="admin-card-title">Security &amp; Audit Event Mix (30D)</h2>
        <p class="admin-card-subtitle"><?= number_format((int) ($auditBreakdown['total'] ?? 0)) ?> logged events across platform domains</p>
      </div>
      <a href="/admin/audit-logs-page" class="section-link">Full Log →</a>
    </div>

    <?php $auditTotal = max(1, (int) ($auditBreakdown['total'] ?? 0)); ?>
    <div class="admin-stacked-bar" role="img" aria-label="Audit events stacked distribution">
      <?php foreach ($auditBreakdown['by_domain'] as $dom): ?>
        <?php if ($dom['count'] > 0): ?>
          <?php $w = round(($dom['count'] / $auditTotal) * 100, 2); ?>
          <div class="admin-stacked-seg" style="width: <?= $w ?>%; background: <?= htmlspecialchars($dom['color'], ENT_QUOTES, 'UTF-8') ?>;"
               title="<?= htmlspecialchars($dom['domain'] . ': ' . $dom['count'] . ' (' . $w . '%)', ENT_QUOTES, 'UTF-8') ?>"></div>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>

    <div class="admin-domain-grid">
      <?php foreach ($auditBreakdown['by_domain'] as $dom): ?>
        <?php $pct = round(($dom['count'] / $auditTotal) * 100, 1); ?>
        <div class="admin-domain-pill">
          <span class="admin-legend-dot" style="background: <?= htmlspecialchars($dom['color'], ENT_QUOTES, 'UTF-8') ?>;"></span>
          <span class="admin-domain-name"><?= htmlspecialchars($dom['domain'], ENT_QUOTES, 'UTF-8') ?></span>
          <strong><?= number_format($dom['count']) ?> <small>(<?= $pct ?>%)</small></strong>
        </div>
      <?php endforeach; ?>
    </div>

    <h3 class="admin-mini-heading">Top Logged Actions</h3>
    <?php if (empty($auditBreakdown['top_actions'])): ?>
      <p style="color: var(--text-muted); font-size: 0.88rem;">No audit events in the last 30 days.</p>
    <?php else: ?>
      <div class="admin-action-bars">
        <?php $maxAct = max(1, (int) ($auditBreakdown['top_actions'][0]['count'] ?? 1)); ?>
        <?php foreach ($auditBreakdown['top_actions'] as $act): ?>
          <?php $aw = max(8, round(($act['count'] / $maxAct) * 100)); ?>
          <div class="admin-action-row">
            <code><?= htmlspecialchars($act['action'], ENT_QUOTES, 'UTF-8') ?></code>
            <div class="admin-action-track">
              <div class="admin-action-fill" style="width: <?= $aw ?>%;"></div>
            </div>
            <strong><?= number_format($act['count']) ?></strong>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>

<!-- Row 3: Reader Conversion Funnel Diagram + Community Chat Rooms Activity -->
<div class="admin-two-col">
  <section class="glass-panel admin-card" aria-label="Reader Discovery and Engagement Funnel Diagram">
    <div class="admin-card-head">
      <div>
        <h2 class="admin-card-title">Reader Engagement &amp; Conversion Funnel</h2>
        <p class="admin-card-subtitle">How impressions convert into deep reading, saves, and interactions</p>
      </div>
    </div>

    <div class="admin-funnel-list">
      <?php foreach ($readerFunnel as $idx => $stage): ?>
        <?php $barW = $stage['value'] > 0 ? max(8, $stage['pct']) : 2; ?>
        <div class="admin-funnel-stage">
          <div class="admin-funnel-meta">
            <span class="admin-funnel-step"><?= ($idx + 1) ?></span>
            <div class="admin-funnel-labels">
              <strong><?= htmlspecialchars($stage['label'], ENT_QUOTES, 'UTF-8') ?></strong>
              <small><?= htmlspecialchars($stage['hint'], ENT_QUOTES, 'UTF-8') ?></small>
            </div>
            <div class="admin-funnel-stat">
              <strong><?= number_format((int) $stage['value']) ?></strong>
              <small><?= $stage['pct'] ?>%</small>
            </div>
          </div>
          <div class="admin-funnel-track">
            <div class="admin-funnel-bar" style="width: <?= $barW ?>%; background: <?= htmlspecialchars($stage['color'], ENT_QUOTES, 'UTF-8') ?>;"></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="glass-panel admin-card" aria-label="Community Chat Rooms Breakdown">
    <div class="admin-card-head">
      <div>
        <h2 class="admin-card-title">Community Rooms Activity</h2>
        <p class="admin-card-subtitle">Active community spaces ranked by message volume and membership</p>
      </div>
      <a href="/admin/communities-page" class="section-link">Manage Groups →</a>
    </div>

    <?php if (empty($topChatRooms)): ?>
      <p style="color: var(--text-muted); font-size: 0.9rem;">No community chat rooms available.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr>
              <th>Community Room</th>
              <th>Members</th>
              <th>Messages</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($topChatRooms as $rm): ?>
              <tr>
                <td>
                  <a href="/admin/communities-page?inspect=<?= urlencode((string) $rm['slug']) ?>" style="font-weight: 700; color: var(--text-dark); text-decoration: none;">
                    <?= htmlspecialchars((string) $rm['name'], ENT_QUOTES, 'UTF-8') ?>
                  </a>
                  <div style="font-size: 0.76rem; color: var(--text-muted); font-family: monospace;">
                    <a href="/chat/<?= urlencode((string) $rm['slug']) ?>" style="color: #2563eb; text-decoration: none;">Open Chat</a> ·
                    <a href="/community/<?= urlencode((string) $rm['slug']) ?>" style="color: var(--text-muted); text-decoration: none;">View Group</a>
                  </div>
                </td>
                <td><strong><?= (int) ($rm['member_count'] ?? 0) ?></strong></td>
                <td><strong><?= (int) ($rm['message_count'] ?? 0) ?></strong></td>
                <td>
                  <span class="badge <?= !empty($rm['is_active']) ? 'badge-published' : 'badge-draft' ?>">
                    <?= !empty($rm['is_active']) ? 'Active' : 'Inactive' ?>
                  </span>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>

<!-- Row 4: Moderation Queue & Support Inbox Inspector -->
<div class="admin-two-col">
  <section class="glass-panel admin-card">
    <div class="admin-card-head">
      <div>
        <h2 class="admin-card-title">Pending eBook Moderation Queue</h2>
        <p class="admin-card-subtitle">Community book submissions waiting for admin review</p>
      </div>
      <a href="/admin/ebook-moderation?status=pending" class="section-link">Open Queue →</a>
    </div>

    <?php if (empty($pendingEbooksList)): ?>
      <div class="admin-empty-mini">✅ No pending eBooks awaiting moderation.</div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr>
              <th>Book Title</th>
              <th>Submitted By</th>
              <th>Date</th>
              <th style="text-align: right;">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($pendingEbooksList as $eb): ?>
              <tr>
                <td style="font-weight: 700; color: var(--text-dark);"><?= htmlspecialchars((string) $eb['title'], ENT_QUOTES, 'UTF-8') ?></td>
                <td style="font-size: 0.84rem; color: var(--text-muted);">
                  <?= htmlspecialchars((string) ($eb['user_display_name'] ?: $eb['user_username'] ?: 'Community Submitter'), ENT_QUOTES, 'UTF-8') ?>
                </td>
                <td style="font-size: 0.8rem; color: var(--text-muted);"><?= !empty($eb['created_at']) ? date('M j, Y', strtotime((string) $eb['created_at'])) : '—' ?></td>
                <td style="text-align: right;">
                  <a href="/admin/ebook-moderation?status=pending" class="btn btn-primary btn-sm">Review</a>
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
        <h2 class="admin-card-title">Recent Contact Inquiries</h2>
        <p class="admin-card-subtitle">Latest support, feedback &amp; copyright messages from readers</p>
      </div>
      <a href="/admin/contact-messages-page" class="section-link">Open Inbox →</a>
    </div>

    <?php if (empty($recentInquiries)): ?>
      <div class="admin-empty-mini">📬 Contact inbox is empty.</div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr>
              <th>Subject / Sender</th>
              <th>Status</th>
              <th>Received</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentInquiries as $inq): ?>
              <tr>
                <td>
                  <div style="font-weight: 700; color: var(--text-dark);"><?= htmlspecialchars(mb_substr((string) $inq['subject'], 0, 42) . (mb_strlen((string) $inq['subject']) > 42 ? '...' : ''), ENT_QUOTES, 'UTF-8') ?></div>
                  <div style="font-size: 0.78rem; color: var(--text-muted);"><?= htmlspecialchars((string) $inq['name'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string) $inq['email'], ENT_QUOTES, 'UTF-8') ?>)</div>
                </td>
                <td>
                  <span class="badge <?= ($inq['status'] ?? '') === 'resolved' ? 'badge-published' : 'badge-draft' ?>">
                    <?= htmlspecialchars(ucfirst((string) ($inq['status'] ?? 'received')), ENT_QUOTES, 'UTF-8') ?>
                  </span>
                </td>
                <td style="font-size: 0.8rem; color: var(--text-muted);"><?= !empty($inq['created_at']) ? date('M j, H:i', strtotime((string) $inq['created_at'])) : '—' ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>

<!-- Row 5: Official Admin Notices Board (Admin Posting Mode: Notices Only) -->
<section class="glass-panel admin-card admin-notices-section" id="admin-notices" style="margin-bottom: 22px;" aria-label="Official Platform Notices Manager">
  <div class="admin-card-head">
    <div>
      <div style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.74rem; font-weight: 800; color: #2563eb; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 4px;">
        <span>📢</span> OFFICIAL BROADCASTS · ADMIN NOTICES ONLY
      </div>
      <h2 class="admin-card-title">Platform Notices &amp; Announcements</h2>
      <p class="admin-card-subtitle">Admins publish official notices (displayed prominently on the public home feed) rather than personal articles or posts.</p>
    </div>
    <a href="/" class="section-link">View on Home Feed →</a>
  </div>

  <div class="admin-notices-grid">
    <form method="POST" action="/admin/notices" class="admin-notice-form">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      <div class="form-group">
        <label for="notice-title" class="form-label">Notice Title <span style="color: var(--danger-color);">*</span></label>
        <input type="text" id="notice-title" name="title" class="form-input" maxlength="180" required placeholder="e.g. Scheduled Maintenance Window or Community Guidelines Update">
      </div>

      <div class="admin-notice-form-row">
        <div class="form-group">
          <label for="notice-severity" class="form-label">Priority / Severity</label>
          <select id="notice-severity" name="severity" class="form-select">
            <option value="info">ℹ️ Information</option>
            <option value="important">📢 Important Announcement</option>
            <option value="warning">⚠️ Policy Warning</option>
            <option value="maintenance">🛠️ Maintenance Notice</option>
          </select>
        </div>

        <div class="form-group">
          <label for="notice-audience" class="form-label">Target Audience</label>
          <select id="notice-audience" name="audience" class="form-select">
            <option value="all">Everyone (All Visitors)</option>
            <option value="authors">Authors &amp; Contributors</option>
            <option value="readers">Readers</option>
          </select>
        </div>

        <div class="form-group">
          <label for="notice-expires" class="form-label">Expires At (Optional)</label>
          <input type="datetime-local" id="notice-expires" name="expires_at" class="form-input">
        </div>
      </div>

      <div class="form-group">
        <label for="notice-body" class="form-label">Notice Message <span style="color: var(--danger-color);">*</span></label>
        <textarea id="notice-body" name="body" class="form-input" rows="3" maxlength="4000" required placeholder="Write the official notice message for Infinity Blog users..."></textarea>
      </div>

      <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
        <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 0.86rem; font-weight: 600; color: var(--text-dark); cursor: pointer;">
          <input type="checkbox" name="is_pinned" value="1" checked>
          Pin notice at top of home feed
        </label>
        <button type="submit" class="btn btn-primary btn-pill">📢 Publish Official Notice</button>
      </div>
    </form>

    <div class="admin-notice-history">
      <h3 class="admin-mini-heading">Published Notices (<?= count($noticesList) ?>)</h3>
      <?php if (empty($noticesList)): ?>
        <div class="admin-empty-mini">No official notices have been published yet. Use the form on the left to broadcast your first platform notice.</div>
      <?php else: ?>
        <div class="admin-notice-cards">
          <?php foreach ($noticesList as $n): ?>
            <?php $sev = (string) ($n['severity'] ?? 'info'); ?>
            <div class="admin-notice-card <?= !empty($n['is_active']) ? 'active' : 'paused' ?>">
              <div class="admin-notice-card-head">
                <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                  <span class="notice-sev-badge sev-<?= htmlspecialchars($sev, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(strtoupper($sev), ENT_QUOTES, 'UTF-8') ?></span>
                  <?php if (!empty($n['is_pinned'])): ?>
                    <span class="badge badge-category" style="font-size: 0.7rem;">📌 Pinned</span>
                  <?php endif; ?>
                  <span class="badge <?= !empty($n['is_active']) ? 'badge-published' : 'badge-draft' ?>" style="font-size: 0.7rem;">
                    <?= !empty($n['is_active']) ? 'Active' : 'Paused' ?>
                  </span>
                </div>
                <time style="font-size: 0.75rem; color: var(--text-muted);"><?= htmlspecialchars((string) ($n['created_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?></time>
              </div>

              <h4 class="admin-notice-card-title"><?= htmlspecialchars((string) $n['title'], ENT_QUOTES, 'UTF-8') ?></h4>
              <p class="admin-notice-card-body"><?= nl2br(htmlspecialchars((string) $n['body'], ENT_QUOTES, 'UTF-8')) ?></p>

              <div class="admin-notice-card-foot">
                <span style="font-size: 0.76rem; color: var(--text-muted);">
                  Audience: <strong><?= htmlspecialchars(ucfirst((string) ($n['audience'] ?? 'all')), ENT_QUOTES, 'UTF-8') ?></strong>
                  · By <?= htmlspecialchars((string) ($n['admin_display_name'] ?: $n['admin_username'] ?: 'Admin'), ENT_QUOTES, 'UTF-8') ?>
                </span>
                <div style="display: flex; gap: 6px;">
                  <form method="POST" action="/admin/notices/<?= (int) $n['id'] ?>/toggle" style="display: inline;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <button type="submit" class="btn btn-secondary btn-sm"><?= !empty($n['is_active']) ? 'Pause' : 'Activate' ?></button>
                  </form>
                  <form method="POST" action="/admin/notices/<?= (int) $n['id'] ?>/pin" style="display: inline;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <button type="submit" class="btn btn-secondary btn-sm"><?= !empty($n['is_pinned']) ? 'Unpin' : 'Pin' ?></button>
                  </form>
                  <form method="POST" action="/admin/notices/<?= (int) $n['id'] ?>/delete" style="display: inline;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string) ($csrfToken ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <button type="submit" class="btn btn-danger-subtle btn-sm">Delete</button>
                  </form>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- Row 6: Top Performing Articles & Top Authors / Newest Users -->
<div class="admin-two-col">
  <section class="glass-panel admin-card">
    <div class="admin-card-head">
      <div>
        <h2 class="admin-card-title">Top Performing Articles</h2>
        <p class="admin-card-subtitle">Ranked by total reader views, rating &amp; discussion volume</p>
      </div>
      <a href="/posts/manage" class="section-link">All Posts →</a>
    </div>

    <?php if (empty($topPosts)): ?>
      <p style="color: var(--text-muted); font-size: 0.9rem;">No articles published yet.</p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr>
              <th>Article</th>
              <th>Views</th>
              <th>Rating</th>
              <th style="text-align: right;">Open</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($topPosts as $tp): ?>
              <tr>
                <td>
                  <div style="font-weight: 700; color: var(--text-dark);">
                    <?= htmlspecialchars(mb_substr((string) $tp['title'], 0, 40) . (mb_strlen((string) $tp['title']) > 40 ? '...' : ''), ENT_QUOTES, 'UTF-8') ?>
                  </div>
                  <div style="font-size: 0.78rem; color: var(--text-muted);">
                    by <?= htmlspecialchars((string) ($tp['author_name'] ?? $tp['author_username'] ?? 'Unknown'), ENT_QUOTES, 'UTF-8') ?>
                    <?php if (!empty($tp['category_name'])): ?> · <?= htmlspecialchars((string) $tp['category_name'], ENT_QUOTES, 'UTF-8') ?><?php endif; ?>
                    · <span class="badge <?= ($tp['status'] ?? '') === 'published' ? 'badge-published' : 'badge-draft' ?>" style="font-size: 0.68rem; padding: 1px 6px;"><?= htmlspecialchars((string) $tp['status'], ENT_QUOTES, 'UTF-8') ?></span>
                  </div>
                </td>
                <td style="font-weight: 700;"><?= number_format((int) ($tp['views_count'] ?? 0)) ?></td>
                <td style="white-space: nowrap; font-size: 0.85rem;">
                  <?= ((float) ($tp['avg_score'] ?? 0)) > 0 ? number_format((float) $tp['avg_score'], 1) . ' ★' : '—' ?>
                  <span style="color: var(--text-muted); font-size: 0.75rem;">(<?= (int) ($tp['comment_count'] ?? 0) ?>c)</span>
                </td>
                <td style="text-align: right; white-space: nowrap;">
                  <?php if (($tp['status'] ?? '') === 'published'): ?>
                    <a href="/article/<?= (int) $tp['id'] ?>" class="btn btn-secondary btn-sm" style="padding: 4px 8px;" title="View Public Article">👁️</a>
                  <?php endif; ?>
                  <a href="/posts/<?= (int) $tp['id'] ?>/edit" class="btn btn-secondary btn-sm" style="padding: 4px 8px;" title="Moderate / Edit Article">✏️</a>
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
        <h2 class="admin-card-title">Authors &amp; Account Activity</h2>
        <p class="admin-card-subtitle">Top contributors by reach &amp; newest registered accounts</p>
      </div>
      <div class="admin-mini-tabs" role="tablist">
        <button type="button" class="admin-mini-tab active" data-tab-target="tab-top-authors">Top Authors</button>
        <button type="button" class="admin-mini-tab" data-tab-target="tab-recent-users">Newest Users</button>
      </div>
    </div>

    <div id="tab-top-authors" class="admin-tab-pane active">
      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr>
              <th>Author</th>
              <th>Posts</th>
              <th>Total Views</th>
              <th>Last Login</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($topAuthors as $au): ?>
              <tr>
                <td>
                  <div style="font-weight: 700; color: var(--text-dark);">
                    <a href="/admin/users/<?= (int) $au['id'] ?>/view" style="color: inherit; text-decoration: none;">
                      <?= htmlspecialchars((string) ($au['display_name'] ?: $au['username']), ENT_QUOTES, 'UTF-8') ?>
                    </a>
                    <?php if (($au['role'] ?? '') === 'admin'): ?>
                      <span class="user-role-badge admin">Admin</span>
                    <?php endif; ?>
                  </div>
                  <div style="font-size: 0.78rem; color: var(--text-muted); font-family: monospace;">
                    <a href="/author/<?= urlencode((string) $au['username']) ?>" style="color: #2563eb; text-decoration: none;">@<?= htmlspecialchars((string) $au['username'], ENT_QUOTES, 'UTF-8') ?></a>
                  </div>
                </td>
                <td><strong><?= (int) ($au['published_count'] ?? 0) ?></strong> / <?= (int) ($au['post_count'] ?? 0) ?></td>
                <td style="font-weight: 700;"><?= number_format((int) ($au['total_views'] ?? 0)) ?></td>
                <td style="font-size: 0.8rem; color: var(--text-muted);">
                  <?= !empty($au['last_login_at']) ? date('M j, H:i', strtotime((string) $au['last_login_at'])) : 'Never' ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div id="tab-recent-users" class="admin-tab-pane" style="display: none;">
      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr>
              <th>Account</th>
              <th>Role</th>
              <th>Status</th>
              <th>Joined</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentUsers as $ru): ?>
              <tr>
                <td>
                  <div style="font-weight: 700; color: var(--text-dark);">
                    <a href="/admin/users/<?= (int) $ru['id'] ?>/view" style="color: inherit; text-decoration: none;">
                      <?= htmlspecialchars((string) ($ru['display_name'] ?: $ru['username']), ENT_QUOTES, 'UTF-8') ?>
                    </a>
                  </div>
                  <div style="font-size: 0.78rem; color: var(--text-muted); font-family: monospace;">
                    <a href="/author/<?= urlencode((string) $ru['username']) ?>" style="color: #2563eb; text-decoration: none;">@<?= htmlspecialchars((string) $ru['username'], ENT_QUOTES, 'UTF-8') ?></a>
                  </div>
                </td>
                <td><span class="user-role-badge <?= ($ru['role'] ?? '') === 'admin' ? 'admin' : '' ?>"><?= htmlspecialchars((string) $ru['role'], ENT_QUOTES, 'UTF-8') ?></span></td>
                <td><span class="badge <?= ($ru['status'] ?? '') === 'active' ? 'badge-published' : 'badge-draft' ?>"><?= htmlspecialchars((string) $ru['status'], ENT_QUOTES, 'UTF-8') ?></span></td>
                <td style="font-size: 0.8rem; color: var(--text-muted);"><?= !empty($ru['created_at']) ? date('M j, Y', strtotime((string) $ru['created_at'])) : '—' ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>
</div>

<!-- Row 7: Full-Width Recent Security & Audit Log Stream -->
<section class="glass-panel admin-card" style="margin-bottom: 12px;">
  <div class="admin-card-head">
    <div>
      <h2 class="admin-card-title">Recent Security &amp; Audit Events</h2>
      <p class="admin-card-subtitle">Latest 10 recorded administrative, moderation, and authentication actions</p>
    </div>
    <a href="/admin/audit-logs-page" class="section-link">Audit Logs →</a>
  </div>

  <?php if (empty($recentAuditLogs)): ?>
    <p style="color: var(--text-muted); font-size: 0.9rem;">No audit logs available.</p>
  <?php else: ?>
    <div class="admin-audit-feed">
      <?php foreach ($recentAuditLogs as $log): ?>
        <div class="admin-audit-row">
          <div class="admin-audit-left">
            <span class="badge badge-category" style="font-family: monospace; font-size: 0.75rem;">
              <?= htmlspecialchars((string) $log['action'], ENT_QUOTES, 'UTF-8') ?>
            </span>
            <span class="admin-audit-actor">
              by <strong><?= htmlspecialchars((string) ($log['actor_display_name'] ?: $log['actor_username'] ?: ('User #' . (int) $log['actor_user_id'])), ENT_QUOTES, 'UTF-8') ?></strong>
              <?php if (!empty($log['entity_type'])): ?>
                · <?= htmlspecialchars((string) $log['entity_type'], ENT_QUOTES, 'UTF-8') ?> #<?= (int) ($log['entity_id'] ?? 0) ?>
              <?php endif; ?>
            </span>
          </div>
          <time class="admin-audit-time"><?= htmlspecialchars((string) $log['created_at'], ENT_QUOTES, 'UTF-8') ?></time>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const timelineData = <?= json_encode($timeline, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
  const seriesMeta = <?= json_encode(array_map(static fn ($m) => ['label' => $m['label'], 'color' => $m['color']], $seriesDefs), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
  const hiddenSeries = new Set();

  document.querySelectorAll('#admin-series-toggles .admin-series-pill').forEach((btn) => {
    btn.addEventListener('click', () => {
      const key = btn.dataset.series;
      const group = document.querySelector(`[data-series-group="${key}"]`);
      if (!group) return;
      if (hiddenSeries.has(key)) {
        hiddenSeries.delete(key);
        btn.classList.add('active');
        group.style.opacity = '1';
      } else {
        hiddenSeries.add(key);
        btn.classList.remove('active');
        group.style.opacity = '0.08';
      }
    });
  });

  const svg = document.getElementById('admin-timeline-svg');
  const wrap = document.getElementById('admin-timeline-wrap');
  const crosshair = document.getElementById('admin-chart-crosshair');
  const tooltip = document.getElementById('admin-chart-tooltip');

  if (svg && wrap && crosshair && tooltip && timelineData.length > 0) {
    const padL = <?= $padL ?>;
    const padR = <?= $padR ?>;
    const svgW = <?= $svgW ?>;
    const plotW = <?= $plotW ?>;

    svg.addEventListener('mousemove', (e) => {
      const rect = svg.getBoundingClientRect();
      if (rect.width <= 0) return;
      const relX = ((e.clientX - rect.left) / rect.width) * svgW;
      const clampedX = Math.max(padL, Math.min(svgW - padR, relX));
      const ratio = plotW > 0 ? (clampedX - padL) / plotW : 0;
      const idx = Math.max(0, Math.min(timelineData.length - 1, Math.round(ratio * (timelineData.length - 1))));
      const row = timelineData[idx];
      const snapX = timelineData.length > 1 ? padL + (idx / (timelineData.length - 1)) * plotW : padL + (plotW / 2);

      crosshair.setAttribute('x1', snapX.toFixed(1));
      crosshair.setAttribute('x2', snapX.toFixed(1));
      crosshair.style.display = 'block';

      let rowsHtml = `<div class="att-date">${row.label} (${row.date})</div>`;
      Object.keys(seriesMeta).forEach((key) => {
        if (hiddenSeries.has(key)) return;
        const meta = seriesMeta[key];
        rowsHtml += `<div class="att-row"><span class="att-dot" style="background:${meta.color}"></span><span>${meta.label}</span><strong>${row[key] ?? 0}</strong></div>`;
      });
      tooltip.innerHTML = rowsHtml;
      tooltip.style.display = 'block';

      const wrapRect = wrap.getBoundingClientRect();
      const tipX = Math.min(wrapRect.width - 175, Math.max(12, e.clientX - wrapRect.left + 14));
      const tipY = Math.max(8, e.clientY - wrapRect.top - 16);
      tooltip.style.left = tipX + 'px';
      tooltip.style.top = tipY + 'px';
    });

    svg.addEventListener('mouseleave', () => {
      crosshair.style.display = 'none';
      tooltip.style.display = 'none';
    });
  }

  document.querySelectorAll('.admin-mini-tab').forEach((tab) => {
    tab.addEventListener('click', () => {
      const targetId = tab.dataset.tabTarget;
      document.querySelectorAll('.admin-mini-tab').forEach((t) => t.classList.remove('active'));
      tab.classList.add('active');
      document.querySelectorAll('.admin-tab-pane').forEach((pane) => {
        pane.style.display = pane.id === targetId ? 'block' : 'none';
      });
    });
  });
});
</script>
