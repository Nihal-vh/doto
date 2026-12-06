<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$user = requireAuth();
$userId = $user['id'];
$db = Database::getInstance();

$assetFilter = trim((string)($_GET['asset'] ?? ''));
$dueFilter = $_GET['due'] ?? 'all';
if (!in_array($dueFilter, ['all', 'upcoming'], true)) {
    $dueFilter = 'all';
}

$activeNav = 'maintenance';
$pageTitle = 'Asset & Vehicle Maintenance';

$sql = 'SELECT * FROM maintenance_logs WHERE user_id = ?';
$params = [$userId];
if ($assetFilter !== '') {
    $sql .= ' AND asset_name = ?';
    $params[] = $assetFilter;
}
$next14Date = date('Y-m-d', strtotime('+14 days'));
if ($dueFilter === 'upcoming') {
    $sql .= ' AND next_due_date IS NOT NULL AND next_due_date <= ?';
    $params[] = $next14Date;
}
$sql .= ' ORDER BY performed_date DESC, created_at DESC';
$stmt = $db->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

// Asset pills & totals
$aStmt = $db->prepare('SELECT asset_name, COUNT(*) as cnt, COALESCE(SUM(cost_inr), 0) as spend FROM maintenance_logs WHERE user_id = ? GROUP BY asset_name ORDER BY asset_name ASC');
$aStmt->execute([$userId]);
$assetGroups = $aStmt->fetchAll();

$todayDate = getTodayDate();
$allStmt = $db->prepare('SELECT next_due_date, cost_inr FROM maintenance_logs WHERE user_id = ?');
$allStmt->execute([$userId]);
$allRows = $allStmt->fetchAll();

$totalSpendInr = 0.0;
$filteredSpendInr = 0.0;
$upcomingCount = 0;
foreach ($allRows as $r) {
    $totalSpendInr += (float)($r['cost_inr'] ?? 0);
    if (!empty($r['next_due_date']) && $r['next_due_date'] <= $next14Date) {
        $upcomingCount++;
    }
}
foreach ($logs as $l) {
    $filteredSpendInr += (float)($l['cost_inr'] ?? 0);
}

$formatInr = static function (float $amount): string {
    return '₹' . number_format($amount, 2);
};

require_once __DIR__ . '/includes/layout-start.php';
?>

<div class="w-full space-y-5 min-w-0">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Asset &amp; Vehicle Maintenance
            </h1>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-0.5">
                Service history, odometer/battery metrics, upcoming reminders, and upkeep spend in INR.
            </p>
        </div>
        <button type="button" onclick="openCreateMaintenanceModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer self-start sm:self-auto">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
            <span>Log service</span>
        </button>
    </div>

    <!-- Summary Strip -->
    <div class="grid grid-cols-3 gap-3">
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-3.5">
            <div class="text-[11px] uppercase tracking-wider text-zinc-400 dark:text-zinc-500 font-medium">Records Shown</div>
            <div class="mt-1 text-lg sm:text-xl font-bold font-mono text-zinc-900 dark:text-white"><?= count($logs) ?></div>
        </div>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-3.5">
            <div class="text-[11px] uppercase tracking-wider text-zinc-400 dark:text-zinc-500 font-medium">Due &le; 14 Days</div>
            <div class="mt-1 text-lg sm:text-xl font-bold font-mono <?= $upcomingCount > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-zinc-900 dark:text-white' ?>"><?= $upcomingCount ?></div>
        </div>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-3.5">
            <div class="text-[11px] uppercase tracking-wider text-zinc-400 dark:text-zinc-500 font-medium"><?= $assetFilter !== '' ? 'Asset Spend' : 'Total Upkeep' ?></div>
            <div class="mt-1 text-lg sm:text-xl font-bold font-mono text-zinc-900 dark:text-white"><?= e($formatInr($assetFilter !== '' || $dueFilter !== 'all' ? $filteredSpendInr : $totalSpendInr)) ?></div>
        </div>
    </div>

    <!-- Filters Bar -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
        <div class="flex items-center gap-1 p-1 rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 overflow-x-auto self-start">
            <a href="maintenance.php<?= $dueFilter === 'upcoming' ? '?due=upcoming' : '' ?>"
               class="px-3 py-1.5 rounded-xl text-xs font-medium whitespace-nowrap transition-all <?= $assetFilter === '' ? 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                All assets (<?= count($allRows) ?>)
            </a>
            <?php foreach ($assetGroups as $ag): ?>
                <a href="maintenance.php?asset=<?= urlencode($ag['asset_name']) ?><?= $dueFilter === 'upcoming' ? '&due=upcoming' : '' ?>"
                   class="px-3 py-1.5 rounded-xl text-xs font-medium whitespace-nowrap transition-all <?= $assetFilter === $ag['asset_name'] ? 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                    <?= e($ag['asset_name']) ?> (<?= (int)$ag['cnt'] ?>)
                </a>
            <?php endforeach; ?>
        </div>

        <div class="flex items-center gap-2">
            <a href="maintenance.php?due=<?= $dueFilter === 'upcoming' ? 'all' : 'upcoming' ?><?= $assetFilter !== '' ? '&asset=' . urlencode($assetFilter) : '' ?>"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-medium border transition <?= $dueFilter === 'upcoming' ? 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900 border-zinc-700 dark:border-zinc-200' : 'bg-white dark:bg-[#18181b] border-zinc-200/80 dark:border-zinc-800/80 text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                <i data-lucide="calendar-clock" class="w-3.5 h-3.5"></i>
                <span>Due within 14d</span>
            </a>
            <?php if ($assetFilter !== '' || $dueFilter !== 'all'): ?>
                <a href="maintenance.php" class="text-xs text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200">Reset</a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Maintenance Logs List -->
    <?php if (empty($logs)): ?>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-10 text-center">
            <i data-lucide="wrench" class="w-6 h-6 text-zinc-300 dark:text-zinc-600 mx-auto mb-2"></i>
            <p class="text-sm font-medium text-zinc-700 dark:text-zinc-300">No maintenance logs recorded</p>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-1">Track services for Honda Dio, Ather 450X, MacBook Pro M1 Pro, HP Pavilion 15, and other gear.</p>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
            <?php foreach ($logs as $log): ?>
                <?php
                    $nextDue = $log['next_due_date'] ?? '';
                    $isOverdue = $nextDue !== '' && $nextDue < $todayDate;
                    $isDueSoon = $nextDue !== '' && !$isOverdue && $nextDue <= $next14Date;
                ?>
                <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-4 flex flex-col justify-between gap-3">
                    <div class="space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-[11px] font-mono font-semibold px-2 py-0.5 rounded-md bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900"><?= e($log['asset_name']) ?></span>
                                    <?php if ($isOverdue): ?>
                                        <span class="text-[10px] font-mono uppercase px-2 py-0.5 rounded-md bg-red-50 dark:bg-red-950/50 text-red-600 dark:text-red-400">Next due overdue</span>
                                    <?php elseif ($isDueSoon): ?>
                                        <span class="text-[10px] font-mono uppercase px-2 py-0.5 rounded-md bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300">Due soon</span>
                                    <?php endif; ?>
                                </div>
                                <h3 class="mt-1.5 text-sm font-semibold text-zinc-900 dark:text-white"><?= e($log['service_type']) ?></h3>
                            </div>

                            <?php if ($log['cost_inr'] !== null && $log['cost_inr'] !== ''): ?>
                                <span class="text-xs font-mono font-semibold text-zinc-900 dark:text-white shrink-0"><?= e($formatInr((float)$log['cost_inr'])) ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] font-mono text-zinc-500 dark:text-zinc-400">
                            <span>Done: <?= e(formatDate($log['performed_date'])) ?></span>
                            <?php if ($nextDue !== ''): ?>
                                <span>Next: <?= e(formatDate($nextDue)) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($log['odometer_or_metric'])): ?>
                                <span class="px-1.5 py-0.5 rounded bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300"><?= e($log['odometer_or_metric']) ?></span>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($log['notes'])): ?>
                            <p class="text-xs text-zinc-600 dark:text-zinc-300 leading-relaxed whitespace-pre-line"><?= e($log['notes']) ?></p>
                        <?php endif; ?>
                    </div>

                    <div class="flex items-center justify-end gap-1 pt-2 border-t border-zinc-100 dark:border-zinc-800/60">
                        <button type="button" onclick='openEditMaintenanceModal(<?= json_encode([
                            "id" => $log["id"],
                            "asset_name" => $log["asset_name"],
                            "service_type" => $log["service_type"],
                            "odometer_or_metric" => $log["odometer_or_metric"] ?? "",
                            "performed_date" => $log["performed_date"],
                            "next_due_date" => $log["next_due_date"] ?? "",
                            "cost_inr" => $log["cost_inr"] !== null ? (string)$log["cost_inr"] : "",
                            "notes" => $log["notes"] ?? "",
                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' class="p-1.5 rounded-lg text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100 dark:hover:bg-zinc-800 cursor-pointer" title="Edit record">
                            <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                        </button>
                        <form action="actions.php?action=delete_maintenance_log" method="POST" onsubmit="return confirm('Delete this maintenance log?')" class="inline">
                            <?= csrfField() ?>
                            <input type="hidden" name="id" value="<?= e($log['id']) ?>">
                            <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'maintenance.php') ?>">
                            <button type="submit" class="p-1.5 rounded-lg text-zinc-400 hover:text-red-500 hover:bg-zinc-100 dark:hover:bg-zinc-800 cursor-pointer" title="Delete record">
                                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Create / Edit Maintenance Log Modal -->
<div id="maintenance-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-950/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeMaintenanceModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <h3 id="maintenance-modal-title" class="text-sm font-semibold text-zinc-900 dark:text-white">Log maintenance service</h3>
            <button type="button" onclick="closeMaintenanceModal()" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="maintenance-modal-form" action="actions.php?action=create_maintenance_log" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="id" id="maint-field-id" value="">
            <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'maintenance.php') ?>">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Asset / vehicle name</label>
                <input type="text" name="asset_name" id="maint-field-asset" required list="known-assets-list" placeholder="e.g. Honda Dio, Ather 450X, MacBook Pro M1 Pro" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                <datalist id="known-assets-list">
                    <option value="Honda Dio">
                    <option value="Ather 450X">
                    <option value="MacBook Pro M1 Pro">
                    <option value="HP Pavilion 15">
                    <?php foreach ($assetGroups as $ag): ?>
                        <option value="<?= e($ag['asset_name']) ?>">
                    <?php endforeach; ?>
                </datalist>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Service type</label>
                <input type="text" name="service_type" id="maint-field-service" required placeholder="Engine Oil & Filter Change, Battery Health Check..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Odometer / metric</label>
                    <input type="text" name="odometer_or_metric" id="maint-field-metric" placeholder="14,250 km / 88% health" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Cost (INR)</label>
                    <input type="number" step="0.01" min="0" name="cost_inr" id="maint-field-cost" placeholder="0.00" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Performed date</label>
                    <input type="date" name="performed_date" id="maint-field-performed" required value="<?= e($todayDate) ?>" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Next due date</label>
                    <input type="date" name="next_due_date" id="maint-field-next" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Notes</label>
                <textarea name="notes" id="maint-field-notes" rows="2" placeholder="Service center, replaced parts, warranty info..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeMaintenanceModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 cursor-pointer">Cancel</button>
                <button type="submit" id="maintenance-modal-submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">Save log</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openCreateMaintenanceModal() {
        const f = document.getElementById('maintenance-modal-form');
        f.action = 'actions.php?action=create_maintenance_log';
        f.reset();
        document.getElementById('maint-field-id').value = '';
        document.getElementById('maint-field-performed').value = '<?= e($todayDate) ?>';
        document.getElementById('maint-field-asset').value = '<?= e($assetFilter) ?>';
        document.getElementById('maintenance-modal-title').innerText = 'Log maintenance service';
        document.getElementById('maintenance-modal-submit').innerText = 'Save log';
        document.getElementById('maintenance-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function openEditMaintenanceModal(log) {
        const f = document.getElementById('maintenance-modal-form');
        f.action = 'actions.php?action=update_maintenance_log';
        document.getElementById('maint-field-id').value = log.id || '';
        document.getElementById('maint-field-asset').value = log.asset_name || '';
        document.getElementById('maint-field-service').value = log.service_type || '';
        document.getElementById('maint-field-metric').value = log.odometer_or_metric || '';
        document.getElementById('maint-field-cost').value = log.cost_inr || '';
        document.getElementById('maint-field-performed').value = log.performed_date || '<?= e($todayDate) ?>';
        document.getElementById('maint-field-next').value = log.next_due_date || '';
        document.getElementById('maint-field-notes').value = log.notes || '';
        document.getElementById('maintenance-modal-title').innerText = 'Edit maintenance log';
        document.getElementById('maintenance-modal-submit').innerText = 'Update log';
        document.getElementById('maintenance-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeMaintenanceModal() {
        document.getElementById('maintenance-modal').classList.add('hidden');
    }
</script>

<?php require_once __DIR__ . '/includes/layout-end.php'; ?>
