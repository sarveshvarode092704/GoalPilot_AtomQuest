<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/header.php'; // requires login

$pdo = get_db();
$u = current_user();

// Pagination
$perPage = 20;
$page = max(1, (int)($_GET['p'] ?? 1));
$offset = ($page - 1) * $perPage;

$countStmt = $pdo->prepare('SELECT COUNT(*) AS c FROM notifications WHERE user_id = ?');
$countStmt->execute([(int)$u['id']]);
$total = (int)($countStmt->fetch()['c'] ?? 0);
$pages = max(1, (int)ceil($total / $perPage));
if ($page > $pages) $page = $pages;

$stmt = $pdo->prepare(
    'SELECT id, event_type, subject, body, is_read, created_at 
     FROM notifications 
     WHERE user_id = ? 
     ORDER BY created_at DESC 
     LIMIT ' . (int)$perPage . ' OFFSET ' . (int)$offset
);
$stmt->execute([(int)$u['id']]);
$notifications = $stmt->fetchAll();

page_start('Notifications', '');

?>

<div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-6">
    <div class="text-sm text-slate-500">You have <?= h((string)$total) ?> total notifications.</div>
    <div>
        <button onclick="markAllNotificationsRead()" class="px-4 py-2 rounded-lg border text-sm font-medium hover:bg-slate-50/5 transition-colors" style="border-color:var(--color-border); color:var(--color-text-primary);">Mark all as read</button>
    </div>
</div>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden" style="background:var(--color-surface); border-color:var(--color-border);">
    <?php if (!$notifications): ?>
        <div class="px-6 py-10 text-center text-slate-500" style="color:var(--color-text-secondary)">No notifications found.</div>
    <?php else: ?>
        <div class="divide-y" style="border-color:var(--color-border);">
            <?php foreach ($notifications as $n): ?>
                <?php
                    $isUnread = ((int)$n['is_read'] === 0);
                    $bgStyle = $isUnread ? 'background:rgba(245,166,35,0.05);' : '';
                ?>
                <div class="p-6 flex flex-col md:flex-row md:items-start justify-between gap-4 transition-colors hover:bg-slate-50/5" style="<?= $bgStyle ?>">
                    <div class="flex-1">
                        <div class="flex items-center gap-2 mb-1">
                            <?php if ($isUnread): ?>
                                <div class="w-2.5 h-2.5 rounded-full shrink-0 animate-pulse" style="background:var(--color-amber)"></div>
                            <?php endif; ?>
                            <div class="font-semibold text-lg" style="color:var(--color-text-primary)"><?= h($n['subject']) ?></div>
                        </div>
                        <div class="text-sm whitespace-pre-wrap mt-2" style="color:var(--color-text-secondary)"><?= h($n['body']) ?></div>
                        <div class="text-xs mt-3 font-medium uppercase tracking-wider" style="color:var(--color-amber)"><?= h(date('F j, Y, g:i a', strtotime($n['created_at']))) ?></div>
                    </div>
                    <?php if ($isUnread): ?>
                        <div class="shrink-0">
                            <button onclick="markNotificationReadAndReload(<?= $n['id'] ?>)" class="px-3 py-1.5 rounded-lg text-sm font-medium hover:bg-slate-50/5 transition-colors" style="background:var(--color-surface-2); color:var(--color-amber); border:1px solid var(--color-border);">Mark as read</button>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Pagination -->
    <?php if ($pages > 1): ?>
        <div class="px-6 py-4 border-t flex items-center justify-between text-sm" style="border-color:var(--color-border);">
            <div style="color:var(--color-text-secondary)">Showing page <?= h((string)$page) ?> of <?= h((string)$pages) ?></div>
            <div class="flex gap-2">
                <a class="px-3 py-1.5 rounded-lg border font-medium <?= $page <= 1 ? 'opacity-50 pointer-events-none' : 'hover:bg-slate-50/5 transition-colors' ?>" style="border-color:var(--color-border); color:var(--color-text-primary);" href="?p=<?= max(1, $page - 1) ?>">Prev</a>
                <a class="px-3 py-1.5 rounded-lg border font-medium <?= $page >= $pages ? 'opacity-50 pointer-events-none' : 'hover:bg-slate-50/5 transition-colors' ?>" style="border-color:var(--color-border); color:var(--color-text-primary);" href="?p=<?= min($pages, $page + 1) ?>">Next</a>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
function markNotificationReadAndReload(id) {
    const formData = new URLSearchParams();
    formData.append("id", id);
    formData.append("csrf_token", "<?= h(csrf_token()) ?>");
    
    fetch("ajax.php?action=mark_notification_read", {
      method: "POST",
      body: formData
    }).then(() => {
      window.location.reload();
    });
}

function markAllNotificationsRead() {
    const formData = new URLSearchParams();
    formData.append("csrf_token", "<?= h(csrf_token()) ?>");
    
    fetch("ajax.php?action=mark_all_notifications_read", {
      method: "POST",
      body: formData
    }).then(() => {
      window.location.reload();
    });
}
</script>

<?php
page_end();
