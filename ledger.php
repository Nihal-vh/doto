<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$user = requireAuth();
$userId = $user['id'];
$db = Database::getInstance();

$todayDate = getTodayDate();
$currentMonth = substr($todayDate, 0, 7);
$lastMonth = date('Y-m', strtotime('first day of last month'));
$weekStart = date('Y-m-d', strtotime('-6 days'));

// Period / month filters: default to current month unless period or month is explicitly provided
$period = (string)($_GET['period'] ?? '');
$monthFilter = trim((string)($_GET['month'] ?? ''));
if (preg_match('/^\d{4}-\d{2}$/', $monthFilter)) {
    $period = 'custom_month';
} elseif (!in_array($period, ['today', 'week', 'month', 'last_month', 'all'], true)) {
    $period = 'month';
    $monthFilter = $currentMonth;
}

$typeFilter = (string)($_GET['type'] ?? 'all');
if (!in_array($typeFilter, ['all', 'expense', 'income', 'receivable'], true)) {
    $typeFilter = 'all';
}
$statusFilter = (string)($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'paid', 'pending'], true)) {
    $statusFilter = 'all';
}
$accountFilter = trim((string)($_GET['account_id'] ?? ''));
$projectFilter = trim((string)($_GET['project_id'] ?? ''));
$categoryFilter = trim((string)($_GET['category'] ?? ''));
$searchQuery = trim((string)($_GET['q'] ?? ''));

$activeNav = 'ledger';
$pageTitle = 'Personal Finance & Ledger';

// 1. Fetch Accounts / Wallets & Compute Live Balances
$accStmt = $db->prepare('SELECT * FROM finance_accounts WHERE user_id = ? ORDER BY is_default DESC, name ASC');
$accStmt->execute([$userId]);
$accounts = $accStmt->fetchAll();

$flowStmt = $db->prepare('SELECT account_id, type, status, amount_inr FROM ledger_entries WHERE user_id = ? AND account_id IS NOT NULL');
$flowStmt->execute([$userId]);
$accFlows = [];
foreach ($flowStmt->fetchAll() as $r) {
    $aid = (string)$r['account_id'];
    if (!isset($accFlows[$aid])) {
        $accFlows[$aid] = 0.0;
    }
    $amt = (float)$r['amount_inr'];
    if ($r['type'] === 'income' || ($r['type'] === 'receivable' && $r['status'] === 'paid')) {
        $accFlows[$aid] += $amt;
    } elseif ($r['type'] === 'expense' && $r['status'] === 'paid') {
        $accFlows[$aid] -= $amt;
    }
}

$totalWalletBalance = 0.0;
$defaultAccountId = '';
foreach ($accounts as &$acc) {
    $acc['opening_balance'] = round((float)$acc['opening_balance'], 2);
    $acc['current_balance'] = round($acc['opening_balance'] + ($accFlows[$acc['id']] ?? 0.0), 2);
    $totalWalletBalance += $acc['current_balance'];
    if ((int)$acc['is_default'] === 1 && $defaultAccountId === '') {
        $defaultAccountId = $acc['id'];
    }
}
unset($acc);
if ($defaultAccountId === '' && !empty($accounts)) {
    $defaultAccountId = $accounts[0]['id'];
}

// 2. Build Filtered Transactions Query
$sql = 'SELECT l.*, p.name as project_name, fa.name as account_name FROM ledger_entries l LEFT JOIN projects p ON l.project_id = p.id LEFT JOIN finance_accounts fa ON l.account_id = fa.id WHERE l.user_id = ?';
$params = [$userId];

if ($period === 'today') {
    $sql .= ' AND l.entry_date = ?';
    $params[] = $todayDate;
} elseif ($period === 'week') {
    $sql .= ' AND l.entry_date >= ? AND l.entry_date <= ?';
    $params[] = $weekStart;
    $params[] = $todayDate;
} elseif ($period === 'month') {
    $sql .= ' AND substr(l.entry_date, 1, 7) = ?';
    $params[] = $currentMonth;
    $monthFilter = $currentMonth;
} elseif ($period === 'last_month') {
    $sql .= ' AND substr(l.entry_date, 1, 7) = ?';
    $params[] = $lastMonth;
    $monthFilter = $lastMonth;
} elseif ($period === 'custom_month' && $monthFilter !== '') {
    $sql .= ' AND substr(l.entry_date, 1, 7) = ?';
    $params[] = $monthFilter;
}

if ($typeFilter !== 'all') {
    $sql .= ' AND l.type = ?';
    $params[] = $typeFilter;
}
if ($statusFilter !== 'all') {
    $sql .= ' AND l.status = ?';
    $params[] = $statusFilter;
}
if ($accountFilter !== '') {
    $sql .= ' AND l.account_id = ?';
    $params[] = $accountFilter;
}
if ($projectFilter !== '') {
    $sql .= ' AND l.project_id = ?';
    $params[] = $projectFilter;
}
if ($categoryFilter !== '') {
    $sql .= ' AND l.category = ?';
    $params[] = $categoryFilter;
}
if ($searchQuery !== '') {
    $like = '%' . $searchQuery . '%';
    $sql .= ' AND (l.title LIKE ? OR l.category LIKE ? OR l.notes LIKE ?)';
    array_push($params, $like, $like, $like);
}

$sql .= ' ORDER BY l.entry_date DESC, l.created_at DESC LIMIT 300';
$stmt = $db->prepare($sql);
$stmt->execute($params);
$entries = $stmt->fetchAll();

// Export CSV when requested
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="doto-finance-' . ($monthFilter ?: $period) . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Type', 'Title', 'Category', 'Account', 'Payment Method', 'Status', 'Project', 'Amount INR', 'Notes']);
    foreach ($entries as $row) {
        fputcsv($out, [
            $row['entry_date'],
            $row['type'],
            $row['title'],
            $row['category'],
            $row['account_name'] ?? '',
            strtoupper((string)($row['payment_method'] ?? 'upi')),
            $row['status'],
            $row['project_name'] ?? '',
            number_format((float)$row['amount_inr'], 2, '.', ''),
            $row['notes'] ?? '',
        ]);
    }
    fclose($out);
    exit;
}

// 3. Compute KPI Summary for the Current Filtered Scope + Expense Category Breakdown
$summary = ['income' => 0.0, 'expense' => 0.0, 'receivable' => 0.0, 'net' => 0.0];
$catBreakdown = [];
foreach ($entries as $row) {
    $amt = (float)$row['amount_inr'];
    if ($row['type'] === 'income') {
        $summary['income'] += $amt;
    } elseif ($row['type'] === 'expense') {
        $summary['expense'] += $amt;
        $cat = (string)$row['category'];
        $catBreakdown[$cat] = ($catBreakdown[$cat] ?? 0.0) + $amt;
    } elseif ($row['type'] === 'receivable') {
        if ($row['status'] === 'paid') {
            $summary['income'] += $amt;
        } else {
            $summary['receivable'] += $amt;
        }
    }
}
$summary['net'] = $summary['income'] - $summary['expense'];
$savingsRate = $summary['income'] > 0 ? round((($summary['income'] - $summary['expense']) / $summary['income']) * 100, 1) : null;
arsort($catBreakdown);

// 4. Monthly Budgets vs Active Month Spend
$budgetMonth = preg_match('/^\d{4}-\d{2}$/', $monthFilter) ? $monthFilter : $currentMonth;
$bStmt = $db->prepare('SELECT * FROM finance_budgets WHERE user_id = ? AND month_key IN (?, "default") ORDER BY CASE WHEN month_key = ? THEN 0 ELSE 1 END, category ASC');
$bStmt->execute([$userId, $budgetMonth, $budgetMonth]);
$rawBudgets = $bStmt->fetchAll();
$budgets = [];
$seenBudgetCats = [];
foreach ($rawBudgets as $br) {
    // Month-specific overrides 'default' recurring budget for the same category
    if (isset($seenBudgetCats[$br['category']])) {
        continue;
    }
    $seenBudgetCats[$br['category']] = true;
    $budgets[] = $br;
}

$mSpendStmt = $db->prepare('SELECT category, SUM(amount_inr) as total FROM ledger_entries WHERE user_id = ? AND type = "expense" AND substr(entry_date, 1, 7) = ? GROUP BY category');
$mSpendStmt->execute([$userId, $budgetMonth]);
$monthSpentByCat = [];
$monthTotalSpent = 0.0;
foreach ($mSpendStmt->fetchAll() as $mr) {
    $val = round((float)$mr['total'], 2);
    $monthSpentByCat[$mr['category']] = $val;
    $monthTotalSpent += $val;
}

$overallBudget = null;
foreach ($budgets as &$bRow) {
    $bRow['limit_inr'] = round((float)$bRow['limit_inr'], 2);
    $spent = ($bRow['category'] === '_monthly_overall_') ? $monthTotalSpent : ($monthSpentByCat[$bRow['category']] ?? 0.0);
    $bRow['spent_inr'] = round($spent, 2);
    $bRow['pct'] = $bRow['limit_inr'] > 0 ? min(100.0, round(($spent / $bRow['limit_inr']) * 100, 1)) : 0.0;
    $bRow['raw_pct'] = $bRow['limit_inr'] > 0 ? round(($spent / $bRow['limit_inr']) * 100, 1) : 0.0;
    if ($bRow['category'] === '_monthly_overall_') {
        $overallBudget = $bRow;
    }
}
unset($bRow);

$pStmt = $db->prepare('SELECT id, name FROM projects WHERE user_id = ? ORDER BY name ASC');
$pStmt->execute([$userId]);
$userProjects = $pStmt->fetchAll();

// Distinct categories used by user for quick filter
$cStmt = $db->prepare('SELECT DISTINCT category FROM ledger_entries WHERE user_id = ? ORDER BY category ASC');
$cStmt->execute([$userId]);
$usedCategories = $cStmt->fetchAll(PDO::FETCH_COLUMN);

function fmtInr(float $val): string
{
    $sign = $val < 0 ? '-' : '';
    return $sign . '₹' . number_format(abs($val), 2);
}

$expensePresets = [
    'Food & Dining', 'Groceries', 'Fuel & Transport', 'Bills & Recharges',
    'Subscriptions', 'Shopping', 'Health', 'Rent / Utilities',
    'Hosting/Infra', 'Hardware BOM', 'Misc Expense',
];
$incomePresets = [
    'Salary / Stipend', 'Freelance Milestone', 'Client Retainer',
    'Reimbursement', 'Dividend / Interest', 'Refund / Cashback', 'Other Income',
];
$paymentMethodLabels = [
    'upi' => 'UPI',
    'bank' => 'Bank Transfer',
    'cash' => 'Cash',
    'card' => 'Card',
    'wallet' => 'Wallet',
    'other' => 'Other',
];
$accTypeLabels = [
    'upi' => 'UPI',
    'bank' => 'Bank',
    'cash' => 'Cash',
    'card' => 'Card',
    'savings' => 'Savings',
    'other' => 'Account',
];

$periodLabelMap = [
    'today' => 'Today',
    'week' => 'Last 7 Days',
    'month' => date('M Y', strtotime($currentMonth . '-01')),
    'last_month' => date('M Y', strtotime($lastMonth . '-01')),
    'all' => 'All Time',
    'custom_month' => $monthFilter ? date('M Y', strtotime($monthFilter . '-01')) : 'Month',
];

$buildUrl = static function (array $overrides = []) use ($period, $monthFilter, $typeFilter, $statusFilter, $accountFilter, $projectFilter, $categoryFilter, $searchQuery): string {
    $q = [
        'period' => $overrides['period'] ?? ($period === 'custom_month' ? '' : $period),
        'month' => $overrides['month'] ?? ($period === 'custom_month' ? $monthFilter : ''),
        'type' => $overrides['type'] ?? $typeFilter,
        'status' => $overrides['status'] ?? $statusFilter,
        'account_id' => $overrides['account_id'] ?? $accountFilter,
        'project_id' => $overrides['project_id'] ?? $projectFilter,
        'category' => $overrides['category'] ?? $categoryFilter,
        'q' => $overrides['q'] ?? $searchQuery,
    ];
    if (isset($overrides['export'])) {
        $q['export'] = $overrides['export'];
    }
    $clean = [];
    foreach ($q as $k => $v) {
        if ($v !== '' && $v !== 'all') {
            $clean[$k] = $v;
        } elseif ($k === 'period' && $v === 'all') {
            $clean['period'] = 'all';
        }
    }
    return 'ledger.php' . ($clean ? '?' . http_build_query($clean) : '');
};

require_once __DIR__ . '/includes/layout-start.php';
?>

<div class="w-full space-y-5 min-w-0">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Personal Finance
            </h1>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-0.5">
                Expenses, incomes, accounts, monthly budgets, and project cashflow in INR.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" onclick="openCreateLedgerModal('expense')" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-800 dark:bg-zinc-100 text-white dark:text-zinc-900 hover:bg-zinc-700 dark:hover:bg-zinc-200 transition shadow-xs cursor-pointer">
                <i data-lucide="minus-circle" class="w-3.5 h-3.5 text-rose-400 dark:text-rose-500"></i>
                <span>Add Expense</span>
            </button>
            <button type="button" onclick="openCreateLedgerModal('income')" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 text-zinc-800 dark:text-zinc-100 hover:bg-zinc-50 dark:hover:bg-[#202023] transition cursor-pointer">
                <i data-lucide="plus-circle" class="w-3.5 h-3.5 text-emerald-500"></i>
                <span>Add Income</span>
            </button>
            <button type="button" onclick="openAccountModal()" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-medium bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 text-zinc-600 dark:text-zinc-300 hover:text-zinc-900 dark:hover:text-white transition cursor-pointer" title="Manage Accounts / Wallets">
                <i data-lucide="landmark" class="w-3.5 h-3.5"></i>
                <span class="hidden md:inline">Account</span>
            </button>
            <button type="button" onclick="openBudgetModal()" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-medium bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 text-zinc-600 dark:text-zinc-300 hover:text-zinc-900 dark:hover:text-white transition cursor-pointer" title="Set Monthly Budget">
                <i data-lucide="piggy-bank" class="w-3.5 h-3.5"></i>
                <span class="hidden md:inline">Budget</span>
            </button>
            <a href="<?= e($buildUrl(['export' => 'csv'])) ?>" class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-medium bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 text-zinc-600 dark:text-zinc-300 hover:text-zinc-900 dark:hover:text-white transition" title="Download CSV for active filters">
                <i data-lucide="download" class="w-3.5 h-3.5"></i>
                <span class="hidden sm:inline">CSV</span>
            </a>
        </div>
    </div>

    <!-- Summary KPI Strip -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-4 space-y-1">
            <div class="flex items-center justify-between gap-1">
                <span class="text-[10px] font-mono uppercase tracking-wider text-zinc-400">Income (<?= e($periodLabelMap[$period] ?? '') ?>)</span>
            </div>
            <div class="text-base sm:text-lg font-bold font-mono text-emerald-600 dark:text-emerald-400"><?= fmtInr($summary['income']) ?></div>
            <?php if ($summary['receivable'] > 0): ?>
                <div class="text-[10px] font-mono text-amber-600 dark:text-amber-400">+ <?= fmtInr($summary['receivable']) ?> pending</div>
            <?php endif; ?>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-4 space-y-1">
            <div class="flex items-center justify-between gap-1">
                <span class="text-[10px] font-mono uppercase tracking-wider text-zinc-400">Expenses</span>
                <?php if ($overallBudget): ?>
                    <span class="text-[10px] font-mono <?= $overallBudget['raw_pct'] > 100 ? 'text-rose-500' : 'text-zinc-400' ?>">
                        <?= $overallBudget['raw_pct'] ?>% of cap
                    </span>
                <?php endif; ?>
            </div>
            <div class="text-base sm:text-lg font-bold font-mono text-rose-600 dark:text-rose-400"><?= fmtInr($summary['expense']) ?></div>
            <?php if ($overallBudget): ?>
                <?php $rem = $overallBudget['limit_inr'] - $overallBudget['spent_inr']; ?>
                <div class="text-[10px] font-mono <?= $rem < 0 ? 'text-rose-500' : 'text-zinc-400' ?>">
                    <?= $rem >= 0 ? fmtInr($rem) . ' left in ' . e(date('M', strtotime($budgetMonth . '-01'))) : fmtInr(abs($rem)) . ' over budget' ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-4 space-y-1">
            <div class="flex items-center justify-between gap-1">
                <span class="text-[10px] font-mono uppercase tracking-wider text-zinc-400">Net Cashflow</span>
                <?php if ($savingsRate !== null): ?>
                    <span class="px-1.5 py-0.5 rounded-md text-[10px] font-mono <?= $savingsRate >= 0 ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300' : 'bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-300' ?>">
                        <?= $savingsRate >= 0 ? 'Saved ' : 'Deficit ' ?><?= abs($savingsRate) ?>%
                    </span>
                <?php endif; ?>
            </div>
            <div class="text-base sm:text-lg font-bold font-mono <?= $summary['net'] >= 0 ? 'text-zinc-900 dark:text-white' : 'text-rose-600 dark:text-rose-400' ?>"><?= fmtInr($summary['net']) ?></div>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-4 space-y-1">
            <div class="text-[10px] font-mono uppercase tracking-wider text-zinc-400">
                <?= !empty($accounts) ? 'Total Wallet Balance' : 'Pending Receivables' ?>
            </div>
            <?php if (!empty($accounts)): ?>
                <div class="text-base sm:text-lg font-bold font-mono text-zinc-900 dark:text-white"><?= fmtInr($totalWalletBalance) ?></div>
                <div class="text-[10px] font-mono text-zinc-400"><?= count($accounts) ?> account<?= count($accounts) === 1 ? '' : 's' ?> tracked</div>
            <?php else: ?>
                <div class="text-base sm:text-lg font-bold font-mono text-amber-600 dark:text-amber-400"><?= fmtInr($summary['receivable']) ?></div>
                <button type="button" onclick="openAccountModal()" class="text-[10px] font-mono text-zinc-500 hover:text-zinc-900 dark:hover:text-white underline cursor-pointer">+ Add bank / UPI wallet</button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Accounts / Wallets Strip -->
    <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-4 space-y-3">
        <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <i data-lucide="wallet" class="w-4 h-4 text-zinc-500"></i>
                <h2 class="text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-300">Accounts &amp; Wallets</h2>
            </div>
            <button type="button" onclick="openAccountModal()" class="text-xs font-medium text-zinc-500 hover:text-zinc-900 dark:hover:text-white inline-flex items-center gap-1 cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                <span>Add account</span>
            </button>
        </div>

        <?php if (empty($accounts)): ?>
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 py-2 px-3 rounded-xl bg-zinc-50 dark:bg-[#202023]">
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    Add your bank account, UPI wallet, or cash wallet to track live balances automatically whenever you log expenses or incomes.
                </p>
                <button type="button" onclick="openAccountModal()" class="px-3 py-1.5 rounded-lg text-xs font-medium bg-zinc-800 dark:bg-zinc-200 text-white dark:text-zinc-900 shrink-0 self-start sm:self-auto cursor-pointer">
                    Setup Wallet
                </button>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                <?php foreach ($accounts as $acc): ?>
                    <?php $isAccActive = ($accountFilter === $acc['id']); ?>
                    <div class="rounded-xl p-3 border transition <?= $isAccActive ? 'border-zinc-900 dark:border-zinc-100 bg-zinc-50 dark:bg-[#202023]' : 'border-zinc-200/80 dark:border-zinc-800/80 bg-zinc-50/50 dark:bg-[#202023]/50' ?> flex flex-col justify-between gap-2">
                        <div class="flex items-start justify-between gap-2">
                            <a href="<?= e($buildUrl(['account_id' => $isAccActive ? '' : $acc['id']])) ?>" class="min-w-0 flex-1">
                                <div class="flex items-center gap-1.5">
                                    <span class="text-xs font-semibold text-zinc-900 dark:text-white truncate"><?= e($acc['name']) ?></span>
                                    <?php if ((int)$acc['is_default'] === 1): ?>
                                        <span class="text-[9px] font-mono uppercase px-1.5 py-0.5 rounded bg-zinc-200 dark:bg-zinc-700 text-zinc-700 dark:text-zinc-200">Default</span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-[10px] font-mono text-zinc-400 uppercase mt-0.5"><?= e($accTypeLabels[$acc['account_type']] ?? $acc['account_type']) ?></div>
                            </a>
                            <div class="flex items-center gap-0.5 shrink-0">
                                <button type="button"
                                        data-account="<?= e(json_encode([
                                            'id' => $acc['id'],
                                            'name' => $acc['name'],
                                            'account_type' => $acc['account_type'],
                                            'opening_balance' => $acc['opening_balance'],
                                            'is_default' => (int)$acc['is_default'],
                                            'notes' => $acc['notes'] ?? '',
                                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
                                        onclick="openEditAccountModal(JSON.parse(this.dataset.account))"
                                        class="w-6 h-6 rounded-md text-zinc-400 hover:text-zinc-800 dark:hover:text-white flex items-center justify-center cursor-pointer" title="Edit account">
                                    <i data-lucide="pencil" class="w-3 h-3"></i>
                                </button>
                                <form action="actions.php?action=delete_finance_account" method="POST" onsubmit="return confirm('Delete this account? Linked entries will stay unlinked.');" class="inline">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id" value="<?= e($acc['id']) ?>">
                                    <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'ledger.php') ?>">
                                    <button type="submit" class="w-6 h-6 rounded-md text-zinc-400 hover:text-rose-500 flex items-center justify-center cursor-pointer" title="Delete account">
                                        <i data-lucide="trash-2" class="w-3 h-3"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                        <div class="flex items-baseline justify-between pt-1">
                            <span class="text-sm font-bold font-mono <?= $acc['current_balance'] < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-zinc-900 dark:text-white' ?>"><?= fmtInr($acc['current_balance']) ?></span>
                            <a href="<?= e($buildUrl(['account_id' => $isAccActive ? '' : $acc['id']])) ?>" class="text-[10px] font-mono text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200">
                                <?= $isAccActive ? 'Clear filter' : 'Filter' ?>
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Spending Breakdown & Budgets -->
    <?php if (!empty($catBreakdown) || !empty($budgets)): ?>
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
            <!-- Expense Breakdown by Category -->
            <div class="lg:col-span-7 rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-300">
                        Expense Breakdown (<?= e($periodLabelMap[$period] ?? '') ?>)
                    </h2>
                    <span class="text-xs font-mono text-zinc-400"><?= fmtInr($summary['expense']) ?> total</span>
                </div>
                <?php if (empty($catBreakdown)): ?>
                    <p class="text-xs text-zinc-400 py-2">No expenses logged in this period yet.</p>
                <?php else: ?>
                    <div class="space-y-2.5">
                        <?php
                            $topCats = array_slice($catBreakdown, 0, 7, true);
                            foreach ($topCats as $catName => $catTotal):
                                $pct = $summary['expense'] > 0 ? round(($catTotal / $summary['expense']) * 100, 1) : 0;
                        ?>
                            <a href="<?= e($buildUrl(['category' => ($categoryFilter === $catName ? '' : $catName), 'type' => 'expense'])) ?>" class="block group space-y-1">
                                <div class="flex items-center justify-between text-xs">
                                    <span class="font-medium text-zinc-800 dark:text-zinc-200 group-hover:underline"><?= e($catName) ?></span>
                                    <span class="font-mono text-zinc-600 dark:text-zinc-300"><?= fmtInr($catTotal) ?> <span class="text-zinc-400 text-[10px]">(<?= $pct ?>%)</span></span>
                                </div>
                                <div class="w-full h-1.5 rounded-full bg-zinc-100 dark:bg-zinc-800 overflow-hidden">
                                    <div class="h-full rounded-full bg-zinc-800 dark:bg-zinc-200 transition-all" style="width: <?= min(100, $pct) ?>%"></div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Monthly Budgets -->
            <div class="lg:col-span-5 rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-4 space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-300">
                        Budgets (<?= e(date('M Y', strtotime($budgetMonth . '-01'))) ?>)
                    </h2>
                    <button type="button" onclick="openBudgetModal()" class="text-xs font-medium text-zinc-500 hover:text-zinc-900 dark:hover:text-white inline-flex items-center gap-1 cursor-pointer">
                        <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                        <span>Set cap</span>
                    </button>
                </div>
                <?php if (empty($budgets)): ?>
                    <div class="py-3 space-y-2">
                        <p class="text-xs text-zinc-400">Set an overall monthly spending cap or per-category budgets (e.g. Food, Transport, Bills) to stay on track.</p>
                        <button type="button" onclick="openBudgetModal()" class="px-3 py-1.5 rounded-xl text-xs font-medium bg-zinc-100 dark:bg-zinc-800 text-zinc-800 dark:text-zinc-200 cursor-pointer">Set Monthly Budget</button>
                    </div>
                <?php else: ?>
                    <div class="space-y-3">
                        <?php foreach ($budgets as $bRow): ?>
                            <?php
                                $bLabel = $bRow['category'] === '_monthly_overall_' ? 'Overall Monthly Budget' : $bRow['category'];
                                $over = $bRow['raw_pct'] > 100;
                                $warn = !$over && $bRow['raw_pct'] >= 80;
                                $barColor = $over ? 'bg-rose-500' : ($warn ? 'bg-amber-500' : 'bg-emerald-500');
                            ?>
                            <div class="space-y-1">
                                <div class="flex items-center justify-between gap-2 text-xs">
                                    <div class="flex items-center gap-1.5 min-w-0">
                                        <span class="font-medium text-zinc-900 dark:text-white truncate"><?= e($bLabel) ?></span>
                                        <span class="text-[10px] font-mono text-zinc-400"><?= $bRow['month_key'] === 'default' ? '(Monthly)' : e($bRow['month_key']) ?></span>
                                    </div>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <span class="font-mono text-[11px] <?= $over ? 'text-rose-600 dark:text-rose-400 font-semibold' : 'text-zinc-600 dark:text-zinc-300' ?>">
                                            <?= fmtInr($bRow['spent_inr']) ?> / <?= fmtInr($bRow['limit_inr']) ?>
                                        </span>
                                        <form action="actions.php?action=delete_finance_budget" method="POST" class="inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="id" value="<?= e($bRow['id']) ?>">
                                            <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'ledger.php') ?>">
                                            <button type="submit" class="text-zinc-400 hover:text-rose-500 cursor-pointer" title="Remove budget">
                                                <i data-lucide="x" class="w-3 h-3"></i>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                                <div class="w-full h-1.5 rounded-full bg-zinc-100 dark:bg-zinc-800 overflow-hidden">
                                    <div class="h-full rounded-full <?= $barColor ?> transition-all" style="width: <?= $bRow['pct'] ?>%"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Filters Bar -->
    <div class="space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-1 p-1 rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 overflow-x-auto">
                <?php
                    $periodTabs = [
                        'month' => 'This Month',
                        'today' => 'Today',
                        'week' => '7 Days',
                        'last_month' => 'Last Month',
                        'all' => 'All Time',
                    ];
                    foreach ($periodTabs as $pk => $pl):
                        $isPActive = ($period === $pk);
                ?>
                    <a href="<?= e($buildUrl(['period' => $pk, 'month' => ''])) ?>"
                       class="px-3 py-1.5 rounded-xl text-xs font-medium whitespace-nowrap transition-all <?= $isPActive ? 'bg-zinc-800 text-white dark:bg-zinc-200 dark:text-zinc-900' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                        <?= e($pl) ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <form method="GET" action="ledger.php" class="flex flex-wrap items-center gap-2">
                <?php if ($accountFilter !== ''): ?><input type="hidden" name="account_id" value="<?= e($accountFilter) ?>"><?php endif; ?>
                <?php if ($projectFilter !== ''): ?><input type="hidden" name="project_id" value="<?= e($projectFilter) ?>"><?php endif; ?>
                <input type="text" name="q" value="<?= e($searchQuery) ?>" placeholder="Search title, category, notes..." class="bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 rounded-xl px-3 py-1.5 text-xs text-zinc-900 dark:text-white focus:outline-none w-44 sm:w-52">
                <select name="type" onchange="this.form.submit()" class="bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 rounded-xl px-2.5 py-1.5 text-xs text-zinc-700 dark:text-zinc-200 focus:outline-none">
                    <option value="all" <?= $typeFilter === 'all' ? 'selected' : '' ?>>All types</option>
                    <option value="expense" <?= $typeFilter === 'expense' ? 'selected' : '' ?>>Expense</option>
                    <option value="income" <?= $typeFilter === 'income' ? 'selected' : '' ?>>Income</option>
                    <option value="receivable" <?= $typeFilter === 'receivable' ? 'selected' : '' ?>>Receivable</option>
                </select>
                <?php if (!empty($usedCategories)): ?>
                    <select name="category" onchange="this.form.submit()" class="bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 rounded-xl px-2.5 py-1.5 text-xs text-zinc-700 dark:text-zinc-200 focus:outline-none max-w-[150px]">
                        <option value="">All categories</option>
                        <?php foreach ($usedCategories as $uc): ?>
                            <option value="<?= e($uc) ?>" <?= $categoryFilter === $uc ? 'selected' : '' ?>><?= e($uc) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
                <input type="month" name="month" value="<?= e($monthFilter) ?>" onchange="this.form.submit()" class="bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 rounded-xl px-2.5 py-1.5 text-xs font-mono text-zinc-700 dark:text-zinc-200 focus:outline-none">
                <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-medium bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-200 cursor-pointer">Go</button>
                <?php if ($typeFilter !== 'all' || $statusFilter !== 'all' || $accountFilter !== '' || $projectFilter !== '' || $categoryFilter !== '' || $searchQuery !== '' || $period !== 'month'): ?>
                    <a href="ledger.php" class="text-xs text-zinc-400 hover:text-zinc-800 dark:hover:text-white underline">Reset</a>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Transactions List Card -->
    <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 overflow-hidden">
        <?php if (empty($entries)): ?>
            <div class="p-10 text-center space-y-3">
                <i data-lucide="indian-rupee" class="w-6 h-6 text-zinc-300 dark:text-zinc-600 mx-auto"></i>
                <p class="text-xs font-medium text-zinc-500">No transactions recorded for <?= e($periodLabelMap[$period] ?? 'this filter') ?>.</p>
                <div class="flex items-center justify-center gap-2">
                    <button type="button" onclick="openCreateLedgerModal('expense')" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-800 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">
                        <i data-lucide="minus-circle" class="w-3.5 h-3.5 text-rose-400 dark:text-rose-600"></i>
                        <span>Add Expense</span>
                    </button>
                    <button type="button" onclick="openCreateLedgerModal('income')" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-100 dark:bg-zinc-800 text-zinc-800 dark:text-zinc-100 cursor-pointer">
                        <i data-lucide="plus-circle" class="w-3.5 h-3.5 text-emerald-500"></i>
                        <span>Add Income</span>
                    </button>
                </div>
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
                        $pm = strtolower((string)($eRow['payment_method'] ?? 'upi'));
                    ?>
                    <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-zinc-50/70 dark:hover:bg-[#202023]/60 transition">
                        <div class="space-y-1 min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="text-xs sm:text-sm font-semibold text-zinc-900 dark:text-white truncate"><?= e($eRow['title']) ?></span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300"><?= e($eRow['category']) ?></span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono uppercase bg-zinc-50 dark:bg-zinc-900 border border-zinc-200/70 dark:border-zinc-700/70 text-zinc-500 dark:text-zinc-400"><?= e($paymentMethodLabels[$pm] ?? strtoupper($pm)) ?></span>
                                <?php if (!empty($eRow['account_name'])): ?>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-mono bg-zinc-100/80 dark:bg-zinc-800/80 text-zinc-700 dark:text-zinc-300"><?= e($eRow['account_name']) ?></span>
                                <?php endif; ?>
                                <?php if ($eRow['type'] === 'receivable' || $eRow['status'] === 'pending'): ?>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-mono <?= $eRow['status'] === 'paid' ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300' : 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300' ?>">
                                        <?= e($eRow['type']) ?> · <?= e($eRow['status']) ?>
                                    </span>
                                <?php endif; ?>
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
                                            'account_id' => $eRow['account_id'] ?? '',
                                            'payment_method' => $eRow['payment_method'] ?? 'upi',
                                            'project_id' => $eRow['project_id'] ?? '',
                                            'status' => $eRow['status'],
                                            'entry_date' => $eRow['entry_date'],
                                            'notes' => $eRow['notes'] ?? '',
                                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
                                        onclick="openEditLedgerModal(JSON.parse(this.dataset.entry))"
                                        class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 flex items-center justify-center cursor-pointer transition" title="Edit">
                                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                                </button>
                                <form action="actions.php?action=delete_ledger_entry" method="POST" onsubmit="return confirm('Delete this transaction?');">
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

<!-- Create / Edit Transaction Modal -->
<div id="ledger-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-950/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeLedgerModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <h3 id="ledger-modal-title" class="text-sm font-semibold text-zinc-900 dark:text-white">Log transaction</h3>
            <button type="button" onclick="closeLedgerModal()" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="ledger-modal-form" action="actions.php?action=create_ledger_entry" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="id" id="ledger-field-id" value="">
            <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'ledger.php') ?>">
            <input type="hidden" name="type" id="ledger-field-type" value="expense">

            <!-- Segmented Type Switch -->
            <div class="grid grid-cols-3 gap-1 p-1 rounded-xl bg-zinc-100 dark:bg-[#202023]">
                <button type="button" onclick="setLedgerType('expense')" data-type-btn="expense" class="py-1.5 rounded-lg text-xs font-medium transition cursor-pointer">Expense</button>
                <button type="button" onclick="setLedgerType('income')" data-type-btn="income" class="py-1.5 rounded-lg text-xs font-medium transition cursor-pointer">Income</button>
                <button type="button" onclick="setLedgerType('receivable')" data-type-btn="receivable" class="py-1.5 rounded-lg text-xs font-medium transition cursor-pointer">Receivable</button>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Amount (INR)</label>
                    <input type="number" step="0.01" min="0" name="amount_inr" id="ledger-field-amount" required placeholder="0.00" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-sm font-mono font-semibold text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Date</label>
                    <input type="date" name="entry_date" id="ledger-field-date" value="<?= e($todayDate) ?>" required class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Title / Description</label>
                <input type="text" name="title" id="ledger-field-title" required placeholder="e.g. Lunch, Petrol, Freelance Milestone..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Category</label>
                <input type="text" name="category" id="ledger-field-category" required placeholder="Pick below or type custom..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                <div id="ledger-category-chips" class="flex flex-wrap gap-1.5 mt-2"></div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Payment Method</label>
                    <select name="payment_method" id="ledger-field-method" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <?php foreach ($paymentMethodLabels as $mk => $ml): ?>
                            <option value="<?= e($mk) ?>"><?= e($ml) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Account / Wallet</label>
                    <select name="account_id" id="ledger-field-account" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="">None / Unassigned</option>
                        <?php foreach ($accounts as $acc): ?>
                            <option value="<?= e($acc['id']) ?>" <?= $acc['id'] === $defaultAccountId ? 'selected' : '' ?>><?= e($acc['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Status</label>
                    <select name="status" id="ledger-field-status" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="paid">Paid / Settled</option>
                        <option value="pending">Pending</option>
                    </select>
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
                <textarea name="notes" id="ledger-field-notes" rows="2" placeholder="Optional merchant, invoice #, or split details..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeLedgerModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 cursor-pointer">Cancel</button>
                <button type="submit" id="ledger-modal-submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-800 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">Save</button>
            </div>
        </form>
    </div>
</div>

<!-- Account / Wallet Modal -->
<div id="account-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-950/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeAccountModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <h3 id="account-modal-title" class="text-sm font-semibold text-zinc-900 dark:text-white">Add account / wallet</h3>
            <button type="button" onclick="closeAccountModal()" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="account-modal-form" action="actions.php?action=create_finance_account" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="id" id="acc-field-id" value="">
            <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'ledger.php') ?>">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Account Name</label>
                <input type="text" name="name" id="acc-field-name" required placeholder="e.g. HDFC Bank, GPay UPI, Cash Wallet" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Type</label>
                    <select name="account_type" id="acc-field-type" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="bank">Bank Account</option>
                        <option value="upi">UPI Wallet</option>
                        <option value="cash">Cash</option>
                        <option value="card">Credit / Debit Card</option>
                        <option value="savings">Savings</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Opening Balance (INR)</label>
                    <input type="number" step="0.01" name="opening_balance" id="acc-field-opening" value="0.00" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <label class="flex items-center gap-2 text-xs text-zinc-600 dark:text-zinc-300 cursor-pointer">
                <input type="checkbox" name="is_default" id="acc-field-default" value="1" class="rounded border-zinc-300 dark:border-zinc-700">
                <span>Use as default account for new entries</span>
            </label>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Notes</label>
                <input type="text" name="notes" id="acc-field-notes" placeholder="Optional last 4 digits or notes..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeAccountModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 cursor-pointer">Cancel</button>
                <button type="submit" id="account-modal-submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-800 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">Save account</button>
            </div>
        </form>
    </div>
</div>

<!-- Monthly Budget Modal -->
<div id="budget-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-950/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeBudgetModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Set monthly spending budget</h3>
            <button type="button" onclick="closeBudgetModal()" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="actions.php?action=upsert_finance_budget" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'ledger.php') ?>">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Category or Overall Cap</label>
                <select name="category" id="budget-field-category" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                    <option value="_monthly_overall_">Overall Monthly Spending Cap</option>
                    <?php foreach (array_unique(array_merge($expensePresets, $usedCategories)) as $bc): ?>
                        <option value="<?= e($bc) ?>"><?= e($bc) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Limit (INR)</label>
                    <input type="number" step="0.01" min="1" name="limit_inr" required placeholder="15000.00" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Applies To</label>
                    <select name="month_key" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="default">Every Month (Recurring)</option>
                        <option value="<?= e($budgetMonth) ?>"><?= e($budgetMonth) ?> only</option>
                    </select>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeBudgetModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 cursor-pointer">Cancel</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-800 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">Save budget</button>
            </div>
        </form>
    </div>
</div>

<script>
    const EXPENSE_CATS = <?= json_encode($expensePresets, JSON_UNESCAPED_UNICODE) ?>;
    const INCOME_CATS = <?= json_encode($incomePresets, JSON_UNESCAPED_UNICODE) ?>;
    const DEFAULT_ACCOUNT_ID = <?= json_encode($defaultAccountId) ?>;

    function renderCategoryChips(type) {
        const container = document.getElementById('ledger-category-chips');
        const list = (type === 'income' || type === 'receivable') ? INCOME_CATS : EXPENSE_CATS;
        container.innerHTML = '';
        list.forEach((cat) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'px-2 py-1 rounded-lg text-[11px] bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 hover:bg-zinc-200 dark:hover:bg-zinc-700 transition cursor-pointer';
            btn.textContent = cat;
            btn.onclick = () => {
                document.getElementById('ledger-field-category').value = cat;
            };
            container.appendChild(btn);
        });
    }

    function setLedgerType(type) {
        document.getElementById('ledger-field-type').value = type;
        document.querySelectorAll('[data-type-btn]').forEach((btn) => {
            const active = btn.getAttribute('data-type-btn') === type;
            btn.className = active
                ? 'py-1.5 rounded-lg text-xs font-semibold bg-white dark:bg-[#18181b] text-zinc-900 dark:text-white shadow-2xs transition cursor-pointer'
                : 'py-1.5 rounded-lg text-xs font-medium text-zinc-500 dark:text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200 transition cursor-pointer';
        });
        if (!document.getElementById('ledger-field-id').value) {
            document.getElementById('ledger-field-status').value = (type === 'receivable') ? 'pending' : 'paid';
        }
        renderCategoryChips(type);
    }

    function openCreateLedgerModal(defaultType = 'expense') {
        const f = document.getElementById('ledger-modal-form');
        f.action = 'actions.php?action=create_ledger_entry';
        f.reset();
        document.getElementById('ledger-field-id').value = '';
        document.getElementById('ledger-field-date').value = <?= json_encode($todayDate) ?>;
        document.getElementById('ledger-field-account').value = DEFAULT_ACCOUNT_ID || '';
        document.getElementById('ledger-field-method').value = 'upi';
        setLedgerType(defaultType);
        document.getElementById('ledger-modal-title').innerText = defaultType === 'income' ? 'Add Income' : (defaultType === 'receivable' ? 'Add Receivable' : 'Add Expense');
        document.getElementById('ledger-modal-submit').innerText = 'Save transaction';
        document.getElementById('ledger-modal').classList.remove('hidden');
        setTimeout(() => document.getElementById('ledger-field-amount').focus(), 50);
        if (window.lucide) lucide.createIcons();
    }

    function openEditLedgerModal(row) {
        const f = document.getElementById('ledger-modal-form');
        f.action = 'actions.php?action=update_ledger_entry';
        document.getElementById('ledger-field-id').value = row.id || '';
        setLedgerType(row.type || 'expense');
        document.getElementById('ledger-field-amount').value = row.amount_inr ?? '';
        document.getElementById('ledger-field-title').value = row.title || '';
        document.getElementById('ledger-field-category').value = row.category || '';
        document.getElementById('ledger-field-method').value = row.payment_method || 'upi';
        document.getElementById('ledger-field-account').value = row.account_id || '';
        document.getElementById('ledger-field-status').value = row.status || 'paid';
        document.getElementById('ledger-field-date').value = row.entry_date || '';
        document.getElementById('ledger-field-project').value = row.project_id || '';
        document.getElementById('ledger-field-notes').value = row.notes || '';
        document.getElementById('ledger-modal-title').innerText = 'Edit transaction';
        document.getElementById('ledger-modal-submit').innerText = 'Update transaction';
        document.getElementById('ledger-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }

    function closeLedgerModal() {
        document.getElementById('ledger-modal').classList.add('hidden');
    }

    function openAccountModal() {
        const f = document.getElementById('account-modal-form');
        f.action = 'actions.php?action=create_finance_account';
        f.reset();
        document.getElementById('acc-field-id').value = '';
        document.getElementById('acc-field-opening').value = '0.00';
        document.getElementById('acc-field-default').checked = false;
        document.getElementById('account-modal-title').innerText = 'Add account / wallet';
        document.getElementById('account-modal-submit').innerText = 'Save account';
        document.getElementById('account-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }

    function openEditAccountModal(acc) {
        const f = document.getElementById('account-modal-form');
        f.action = 'actions.php?action=update_finance_account';
        document.getElementById('acc-field-id').value = acc.id || '';
        document.getElementById('acc-field-name').value = acc.name || '';
        document.getElementById('acc-field-type').value = acc.account_type || 'bank';
        document.getElementById('acc-field-opening').value = acc.opening_balance ?? 0;
        document.getElementById('acc-field-default').checked = Boolean(acc.is_default);
        document.getElementById('acc-field-notes').value = acc.notes || '';
        document.getElementById('account-modal-title').innerText = 'Edit account / wallet';
        document.getElementById('account-modal-submit').innerText = 'Update account';
        document.getElementById('account-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }

    function closeAccountModal() {
        document.getElementById('account-modal').classList.add('hidden');
    }

    function openBudgetModal() {
        document.getElementById('budget-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }

    function closeBudgetModal() {
        document.getElementById('budget-modal').classList.add('hidden');
    }
</script>

<?php require_once __DIR__ . '/includes/layout-end.php'; ?>
