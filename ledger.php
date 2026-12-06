<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$user = requireAuth();
$userId = $user['id'];
$db = Database::getInstance();

$typeFilter = $_GET['type'] ?? 'all';
$statusFilter = $_GET['status'] ?? 'all';
$monthFilter = trim((string)($_GET['month'] ?? ''));
$projectFilter = trim((string)($_GET['project_id'] ?? ''));

$activeNav = 'ledger';
$pageTitle = 'Finances & Ledger (INR)';

$sql = 'SELECT l.*, p.name as project_name FROM ledger_entries l LEFT JOIN projects p ON l.project_id = p.id WHERE l.user_id = ?';
$params = [$userId];
if ($typeFilter !== 'all' && in_array($typeFilter, ['income', 'expense', 'receivable'], true)) {
    $sql .= ' AND l.type = ?';
    $params[] = $typeFilter;
} else {
    $typeFilter = 'all';
}
if ($statusFilter !== 'all' && in_array($statusFilter, ['paid', 'pending'], true)) {
    $sql .= ' AND l.status = ?';
    $params[] = $statusFilter;
} else {
    $statusFilter = 'all';
}
if (preg_match('/^\d{4}-\d{2}$/', $monthFilter)) {
    $sql .= ' AND substr(l.entry_date, 1, 7) = ?';
    $params[] = $monthFilter;
} else {
    $monthFilter = '';
}
if ($projectFilter !== '') {
    $sql .= ' AND l.project_id = ?';
    $params[] = $projectFilter;
}
$sql .= ' ORDER BY l.entry_date DESC, l.created_at DESC LIMIT 200';
$stmt = $db->prepare($sql);
$stmt->execute($params);
$entries = $stmt->fetchAll();

$summary = ['income' => 0.0, 'expense' => 0.0, 'receivable' => 0.0, 'net' => 0.0];
foreach ($entries as $row) {
    $amt = (float)$row['amount_inr'];
    if ($row['type'] === 'income') {
        $summary['income'] += $amt;
    } elseif ($row['type'] === 'expense') {
        $summary['expense'] += $amt;
    } elseif ($row['type'] === 'receivable') {
        if ($row['status'] === 'paid') {
            $summary['income'] += $amt;
        } else {
            $summary['receivable'] += $amt;
        }
    }
}
$summary['net'] = $summary['income'] - $summary['expense'];

function fmtInr(float $val): string
{
    $sign = $val < 0 ? '-' : '';
    return $sign . '₹' . number_format(abs($val), 2);
}

$pStmt = $db->prepare('SELECT id, name FROM projects WHERE user_id = ? ORDER BY name ASC');
$pStmt->execute([$userId]);
$userProjects = $pStmt->fetchAll();

require_once __DIR__ . '/includes/layout-start.php';
?>

<div class="w-full space-y-5 min-w-0">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Finances &amp; Project Ledger (INR)
            </h1>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-0.5">
                Track freelance milestones, hardware BOM costs, hosting infra, and daily expenses.
            </p>
        </div>
        <button type="button" onclick="openCreateLedgerModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer self-start sm:self-auto">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
            <span>Log entry</span>
        </button>
    </div>

    <!-- Summary KPI Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-4 space-y-1">
            <div class="text-[10px] font-mono uppercase tracking-wider text-zinc-400">Income (Paid)</div>
            <div class="text-base sm:text-lg font-bold font-mono text-emerald-600 dark:text-emerald-400"><?= fmtInr($summary['income']) ?></div>
        </div>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-4 space-y-1">
            <div class="text-[10px] font-mono uppercase tracking-wider text-zinc-400">Expenses</div>
            <div class="text-base sm:text-lg font-bold font-mono text-rose-600 dark:text-rose-400"><?= fmtInr($summary['expense']) ?></div>
        </div>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-4 space-y-1">
            <div class="text-[10px] font-mono uppercase tracking-wider text-zinc-400">Pending Receivables</div>
            <div class="text-base sm:text-lg font-bold font-mono text-amber-600 dark:text-amber-400"><?= fmtInr($summary['receivable']) ?></div>
        </div>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-4 space-y-1">
            <div class="text-[10px] font-mono uppercase tracking-wider text-zinc-400">Net INR</div>
            <div class="text-base sm:text-lg font-bold font-mono text-zinc-900 dark:text-white"><?= fmtInr($summary['net']) ?></div>
        </div>
    </div>

    <!-- Filters Bar -->
    <form method="GET" action="ledger.php" class="flex flex-wrap items-center gap-2">
        <select name="type" onchange="this.form.submit()" class="bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 rounded-xl px-3 py-1.5 text-xs text-zinc-700 dark:text-zinc-200 focus:outline-none">
            <option value="all" <?= $typeFilter === 'all' ? 'selected' : '' ?>>All types</option>
            <option value="income" <?= $typeFilter === 'income' ? 'selected' : '' ?>>Income</option>
            <option value="expense" <?= $typeFilter === 'expense' ? 'selected' : '' ?>>Expense</option>
            <option value="receivable" <?= $typeFilter === 'receivable' ? 'selected' : '' ?>>Receivable</option>
        </select>
        <select name="status" onchange="this.form.submit()" class="bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 rounded-xl px-3 py-1.5 text-xs text-zinc-700 dark:text-zinc-200 focus:outline-none">
            <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All statuses</option>
            <option value="paid" <?= $statusFilter === 'paid' ? 'selected' : '' ?>>Paid</option>
            <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
        </select>
        <input type="month" name="month" value="<?= e($monthFilter) ?>" onchange="this.form.submit()" class="bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 rounded-xl px-3 py-1.5 text-xs font-mono text-zinc-700 dark:text-zinc-200 focus:outline-none">
        <?php if (!empty($userProjects)): ?>
            <select name="project_id" onchange="this.form.submit()" class="bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 rounded-xl px-3 py-1.5 text-xs text-zinc-700 dark:text-zinc-200 focus:outline-none">
                <option value="">All projects</option>
                <?php foreach ($userProjects as $up): ?>
                    <option value="<?= e($up['id']) ?>" <?= $projectFilter === $up['id'] ? 'selected' : '' ?>><?= e($up['name']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <?php if ($typeFilter !== 'all' || $statusFilter !== 'all' || $monthFilter !== '' || $projectFilter !== ''): ?>
            <a href="ledger.php" class="px-2.5 py-1.5 rounded-xl text-xs text-zinc-500 hover:text-zinc-900 dark:hover:text-white underline">Reset</a>
        <?php endif; ?>
    </form>

    <!-- Ledger Table Card -->
    <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 overflow-hidden">
        <?php if (empty($entries)): ?>
            <div class="p-10 text-center space-y-2">
                <p class="text-xs font-medium text-zinc-500">No ledger entries matching these filters.</p>
                <button type="button" onclick="openCreateLedgerModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                    <span>Add first entry</span>
                </button>
            </div>
        <?php else: ?>
            <div class="divide-y divide-zinc-100 dark:divide-zinc-800/70">
                <?php foreach ($entries as $eRow): ?>
                    <?php
                        $amtClass = $eRow['type'] === 'expense'
                            ? 'text-rose-600 dark:text-rose-400'
                            : ($eRow['type'] === 'receivable' && $eRow['status'] === 'pending'
                                ? 'text-amber-600 dark:text-amber-400'
                                : 'text-emerald-600 dark:text-emerald-400');
                        $signPrefix = $eRow['type'] === 'expense' ? '-' : '+';
                    ?>
                    <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-zinc-50/70 dark:hover:bg-[#202023]/60 transition">
                        <div class="space-y-1 min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-xs sm:text-sm font-semibold text-zinc-900 dark:text-white truncate"><?= e($eRow['title']) ?></span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300"><?= e($eRow['category']) ?></span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono <?= $eRow['status'] === 'paid' ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300' : 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300' ?>">
                                    <?= e($eRow['type']) ?> · <?= e($eRow['status']) ?>
                                </span>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-[11px] font-mono text-zinc-400">
                                <span><?= formatDate($eRow['entry_date'], 'M j, Y') ?></span>
                                <?php if (!empty($eRow['project_name'])): ?>
                                    <span>&middot;</span>
                                    <a href="project-detail.php?id=<?= urlencode($eRow['project_id']) ?>" class="hover:text-zinc-800 dark:hover:text-zinc-200 underline underline-offset-2"><?= e($eRow['project_name']) ?></a>
                                <?php endif; ?>
                                <?php if (!empty($eRow['notes'])): ?>
                                    <span>&middot;</span>
                                    <span class="font-sans text-zinc-500 dark:text-zinc-400 truncate max-w-md"><?= e($eRow['notes']) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="flex items-center justify-between sm:justify-end gap-3 shrink-0">
                            <div class="text-sm font-bold font-mono <?= $amtClass ?>">
                                <?= $signPrefix . fmtInr((float)$eRow['amount_inr']) ?>
                            </div>

                            <div class="flex items-center gap-1">
                                <?php if ($eRow['status'] === 'pending'): ?>
                                    <form action="actions.php?action=toggle_ledger_status" method="POST">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="id" value="<?= e($eRow['id']) ?>">
                                        <input type="hidden" name="status" value="paid">
                                        <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'ledger.php') ?>">
                                        <button type="submit" class="px-2.5 py-1 rounded-lg text-[11px] font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">
                                            Mark Paid
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <button type="button"
                                        data-entry="<?= e(json_encode([
                                            'id' => $eRow['id'],
                                            'type' => $eRow['type'],
                                            'amount_inr' => (float)$eRow['amount_inr'],
                                            'category' => $eRow['category'],
                                            'title' => $eRow['title'],
                                            'project_id' => $eRow['project_id'] ?? '',
                                            'status' => $eRow['status'],
                                            'entry_date' => $eRow['entry_date'],
                                            'notes' => $eRow['notes'] ?? '',
                                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
                                        onclick="openEditLedgerModal(JSON.parse(this.dataset.entry))"
                                        class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 flex items-center justify-center cursor-pointer transition" title="Edit">
                                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                                </button>
                                <form action="actions.php?action=delete_ledger_entry" method="POST" onsubmit="return confirm('Delete this ledger entry?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id" value="<?= e($eRow['id']) ?>">
                                    <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'ledger.php') ?>">
                                    <button type="submit" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/30 flex items-center justify-center cursor-pointer transition" title="Delete">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Create / Edit Ledger Modal -->
<div id="ledger-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-950/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeLedgerModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <h3 id="ledger-modal-title" class="text-sm font-semibold text-zinc-900 dark:text-white">Log ledger entry</h3>
            <button type="button" onclick="closeLedgerModal()" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="ledger-modal-form" action="actions.php?action=create_ledger_entry" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="id" id="ledger-field-id" value="">
            <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'ledger.php') ?>">

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Type</label>
                    <select name="type" id="ledger-field-type" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="expense">Expense</option>
                        <option value="income">Income</option>
                        <option value="receivable">Receivable</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Amount (INR)</label>
                    <input type="number" step="0.01" min="0" name="amount_inr" id="ledger-field-amount" required placeholder="2500.00" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Title</label>
                <input type="text" name="title" id="ledger-field-title" required placeholder="e.g. VPS Renewal or Milestone 1 Invoice" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Category</label>
                    <input type="text" name="category" id="ledger-field-category" required placeholder="Hosting/Infra, Hardware BOM..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Status</label>
                    <select name="status" id="ledger-field-status" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="paid">Paid</option>
                        <option value="pending">Pending</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Date</label>
                    <input type="date" name="entry_date" id="ledger-field-date" value="<?= e(getTodayDate()) ?>" required class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Project (optional)</label>
                    <select name="project_id" id="ledger-field-project" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="">None</option>
                        <?php foreach ($userProjects as $up): ?>
                            <option value="<?= e($up['id']) ?>"><?= e($up['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Notes</label>
                <textarea name="notes" id="ledger-field-notes" rows="2" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeLedgerModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 cursor-pointer">Cancel</button>
                <button type="submit" id="ledger-modal-submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">Save entry</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openCreateLedgerModal() {
        const f = document.getElementById('ledger-modal-form');
        f.action = 'actions.php?action=create_ledger_entry';
        f.reset();
        document.getElementById('ledger-field-id').value = '';
        document.getElementById('ledger-field-date').value = <?= json_encode(getTodayDate()) ?>;
        document.getElementById('ledger-modal-title').innerText = 'Log ledger entry';
        document.getElementById('ledger-modal-submit').innerText = 'Save entry';
        document.getElementById('ledger-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function openEditLedgerModal(row) {
        const f = document.getElementById('ledger-modal-form');
        f.action = 'actions.php?action=update_ledger_entry';
        document.getElementById('ledger-field-id').value = row.id || '';
        document.getElementById('ledger-field-type').value = row.type || 'expense';
        document.getElementById('ledger-field-amount').value = row.amount_inr ?? '';
        document.getElementById('ledger-field-title').value = row.title || '';
        document.getElementById('ledger-field-category').value = row.category || '';
        document.getElementById('ledger-field-status').value = row.status || 'paid';
        document.getElementById('ledger-field-date').value = row.entry_date || '';
        document.getElementById('ledger-field-project').value = row.project_id || '';
        document.getElementById('ledger-field-notes').value = row.notes || '';
        document.getElementById('ledger-modal-title').innerText = 'Edit ledger entry';
        document.getElementById('ledger-modal-submit').innerText = 'Update entry';
        document.getElementById('ledger-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeLedgerModal() {
        document.getElementById('ledger-modal').classList.add('hidden');
    }
</script>

<?php require_once __DIR__ . '/includes/layout-end.php'; ?>
