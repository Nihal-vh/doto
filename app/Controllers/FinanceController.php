<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\FinanceModel;
use App\Models\ProjectModel;

class FinanceController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $userId = (string)$user['id'];

        $todayDate = \getTodayDate();
        $currentMonth = substr($todayDate, 0, 7);
        $lastMonth = date('Y-m', strtotime('first day of last month'));
        $weekStart = date('Y-m-d', strtotime('-6 days'));

        $period = (string)($_GET['period'] ?? '');
        $monthFilter = trim((string)($_GET['month'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}$/', $monthFilter)) {
            $period = 'custom_month';
        } elseif (!in_array($period, ['today', 'week', 'month', 'last_month', 'all'], true)) {
            $period = 'month';
            $monthFilter = $currentMonth;
        }

        $typeFilter = (string)($_GET['type'] ?? 'all');
        if (!in_array($typeFilter, ['all', 'expense', 'income', 'receivable'], true)) $typeFilter = 'all';
        $statusFilter = (string)($_GET['status'] ?? 'all');
        if (!in_array($statusFilter, ['all', 'paid', 'pending'], true)) $statusFilter = 'all';
        $accountFilter = trim((string)($_GET['account_id'] ?? ''));
        $projectFilter = trim((string)($_GET['project_id'] ?? ''));
        $categoryFilter = trim((string)($_GET['category'] ?? ''));
        $searchQuery = trim((string)($_GET['q'] ?? ''));

        $model = new FinanceModel($this->db);
        $accData = $model->getAccountsWithBalances($userId);

        $queryFilters = [
            'type' => $typeFilter,
            'status' => $statusFilter,
            'account_id' => $accountFilter,
            'project_id' => $projectFilter,
            'category' => $categoryFilter,
            'search' => $searchQuery,
        ];
        if ($period === 'today') {
            $queryFilters['exact_date'] = $todayDate;
        } elseif ($period === 'week') {
            $queryFilters['date_from'] = $weekStart;
            $queryFilters['date_to'] = $todayDate;
        } elseif ($period === 'month') {
            $queryFilters['month'] = $currentMonth;
            $monthFilter = $currentMonth;
        } elseif ($period === 'last_month') {
            $queryFilters['month'] = $lastMonth;
            $monthFilter = $lastMonth;
        } elseif ($period === 'custom_month' && $monthFilter !== '') {
            $queryFilters['month'] = $monthFilter;
        }

        $entries = $model->getFilteredEntries($userId, $queryFilters);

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
                if ($row['status'] === 'paid') $summary['income'] += $amt;
                else $summary['receivable'] += $amt;
            }
        }
        $summary['net'] = $summary['income'] - $summary['expense'];
        $savingsRate = $summary['income'] > 0 ? round((($summary['income'] - $summary['expense']) / $summary['income']) * 100, 1) : null;
        arsort($catBreakdown);

        $budgetMonth = preg_match('/^\d{4}-\d{2}$/', $monthFilter) ? $monthFilter : $currentMonth;
        $budgetData = $model->getBudgetsProgress($userId, $budgetMonth);
        $userProjects = (new ProjectModel($this->db))->getAllSimple($userId, false);
        $usedCategories = $model->getUsedCategories($userId);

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
                if ($v !== '' && $v !== 'all') $clean[$k] = $v;
                elseif ($k === 'period' && $v === 'all') $clean['period'] = 'all';
            }
            return 'ledger.php' . ($clean ? '?' . http_build_query($clean) : '');
        };

        $this->view('finance/index', [
            'todayDate' => $todayDate,
            'currentMonth' => $currentMonth,
            'lastMonth' => $lastMonth,
            'weekStart' => $weekStart,
            'period' => $period,
            'monthFilter' => $monthFilter,
            'typeFilter' => $typeFilter,
            'statusFilter' => $statusFilter,
            'accountFilter' => $accountFilter,
            'projectFilter' => $projectFilter,
            'categoryFilter' => $categoryFilter,
            'searchQuery' => $searchQuery,
            'accounts' => $accData['accounts'],
            'totalWalletBalance' => $accData['totalWalletBalance'],
            'defaultAccountId' => $accData['defaultAccountId'],
            'entries' => $entries,
            'summary' => $summary,
            'savingsRate' => $savingsRate,
            'catBreakdown' => $catBreakdown,
            'budgetMonth' => $budgetMonth,
            'budgets' => $budgetData['budgets'],
            'overallBudget' => $budgetData['overallBudget'],
            'userProjects' => $userProjects,
            'usedCategories' => $usedCategories,
            'expensePresets' => ['Food & Dining', 'Groceries', 'Fuel & Transport', 'Bills & Recharges', 'Subscriptions', 'Shopping', 'Health', 'Rent / Utilities', 'Hosting/Infra', 'Hardware BOM', 'Misc Expense'],
            'incomePresets' => ['Salary / Stipend', 'Freelance Milestone', 'Client Retainer', 'Reimbursement', 'Dividend / Interest', 'Refund / Cashback', 'Other Income'],
            'paymentMethodLabels' => ['upi' => 'UPI', 'bank' => 'Bank Transfer', 'cash' => 'Cash', 'card' => 'Card', 'wallet' => 'Wallet', 'other' => 'Other'],
            'accTypeLabels' => ['upi' => 'UPI', 'bank' => 'Bank', 'cash' => 'Cash', 'card' => 'Card', 'savings' => 'Savings', 'other' => 'Account'],
            'periodLabelMap' => [
                'today' => 'Today',
                'week' => 'Last 7 Days',
                'month' => date('M Y', strtotime($currentMonth . '-01')),
                'last_month' => date('M Y', strtotime($lastMonth . '-01')),
                'all' => 'All Time',
                'custom_month' => $monthFilter ? date('M Y', strtotime($monthFilter . '-01')) : 'Month',
            ],
            'buildUrl' => $buildUrl,
        ], [
            'activeNav' => 'ledger',
            'pageTitle' => 'Personal Finance & Ledger',
        ]);
    }

    public function handleAction(string $action, array $user): bool
    {
        $userId = (string)$user['id'];
        switch ($action) {
            case 'create_ledger_entry': {
                $type = in_array($_POST['type'] ?? '', ['income', 'expense', 'receivable'], true) ? $_POST['type'] : '';
                $title = trim($_POST['title'] ?? '');
                $category = trim($_POST['category'] ?? '');
                $amountRaw = $_POST['amount_inr'] ?? '';
                if ($type === '' || $title === '' || $category === '' || !is_numeric($amountRaw)) {
                    $this->respond(false, 'Type, title, category, and INR amount are required.');
                }
                $amount = round((float)$amountRaw, 2);
                $status = in_array($_POST['status'] ?? '', ['paid', 'pending'], true) ? $_POST['status'] : ($type === 'receivable' ? 'pending' : 'paid');
                $entryDate = !empty($_POST['entry_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['entry_date']) ? $_POST['entry_date'] : \getTodayDate();
                $projectId = !empty($_POST['project_id']) ? trim($_POST['project_id']) : null;
                if ($projectId !== null) {
                    $pChk = $this->db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                    $pChk->execute([$projectId, $userId]);
                    if (!$pChk->fetch()) $projectId = null;
                }
                $accountId = !empty($_POST['account_id']) ? trim($_POST['account_id']) : null;
                if ($accountId !== null) {
                    $aChk = $this->db->prepare('SELECT id FROM finance_accounts WHERE id = ? AND user_id = ? LIMIT 1');
                    $aChk->execute([$accountId, $userId]);
                    if (!$aChk->fetch()) $accountId = null;
                }
                $paymentMethod = in_array($_POST['payment_method'] ?? '', ['upi', 'bank', 'cash', 'card', 'wallet', 'other'], true) ? $_POST['payment_method'] : 'upi';
                $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;
                $this->db->prepare('INSERT INTO ledger_entries (id, user_id, type, amount_inr, category, title, project_id, account_id, payment_method, status, entry_date, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                         ->execute([\Database::uuid(), $userId, $type, $amount, $category, $title, $projectId, $accountId, $paymentMethod, $status, $entryDate, $notes]);
                $this->respond(true, ucfirst($type) . ' logged.');
                return true;
            }
            case 'update_ledger_entry': {
                $id = trim($_POST['id'] ?? '');
                $type = in_array($_POST['type'] ?? '', ['income', 'expense', 'receivable'], true) ? $_POST['type'] : 'expense';
                $title = trim($_POST['title'] ?? '');
                $category = trim($_POST['category'] ?? '');
                $amountRaw = $_POST['amount_inr'] ?? '';
                if ($id === '' || $title === '' || $category === '' || !is_numeric($amountRaw)) {
                    $this->respond(false, 'Title, category, and INR amount are required.');
                }
                $amount = round((float)$amountRaw, 2);
                $status = in_array($_POST['status'] ?? '', ['paid', 'pending'], true) ? $_POST['status'] : 'paid';
                $entryDate = !empty($_POST['entry_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['entry_date']) ? $_POST['entry_date'] : \getTodayDate();
                $projectId = !empty($_POST['project_id']) ? trim($_POST['project_id']) : null;
                if ($projectId !== null) {
                    $pChk = $this->db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                    $pChk->execute([$projectId, $userId]);
                    if (!$pChk->fetch()) $projectId = null;
                }
                $accountId = !empty($_POST['account_id']) ? trim($_POST['account_id']) : null;
                if ($accountId !== null) {
                    $aChk = $this->db->prepare('SELECT id FROM finance_accounts WHERE id = ? AND user_id = ? LIMIT 1');
                    $aChk->execute([$accountId, $userId]);
                    if (!$aChk->fetch()) $accountId = null;
                }
                $paymentMethod = in_array($_POST['payment_method'] ?? '', ['upi', 'bank', 'cash', 'card', 'wallet', 'other'], true) ? $_POST['payment_method'] : 'upi';
                $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;
                $this->db->prepare('UPDATE ledger_entries SET type = ?, amount_inr = ?, category = ?, title = ?, project_id = ?, account_id = ?, payment_method = ?, status = ?, entry_date = ?, notes = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                         ->execute([$type, $amount, $category, $title, $projectId, $accountId, $paymentMethod, $status, $entryDate, $notes, date('Y-m-d H:i:s'), $id, $userId]);
                $this->respond(true, 'Transaction updated.');
                return true;
            }
            case 'toggle_ledger_status': {
                $id = trim($_POST['id'] ?? '');
                $status = ($_POST['status'] ?? 'paid') === 'pending' ? 'pending' : 'paid';
                $this->db->prepare('UPDATE ledger_entries SET status = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                         ->execute([$status, date('Y-m-d H:i:s'), $id, $userId]);
                $this->respond(true, 'Payment status updated.');
                return true;
            }
            case 'delete_ledger_entry': {
                $this->db->prepare('DELETE FROM ledger_entries WHERE id = ? AND user_id = ?')->execute([trim($_POST['id'] ?? ''), $userId]);
                $this->respond(true, 'Transaction deleted.');
                return true;
            }
            case 'create_finance_account': {
                $name = trim($_POST['name'] ?? '');
                if ($name === '') $this->respond(false, 'Account name is required.');
                $accType = in_array($_POST['account_type'] ?? '', ['bank', 'upi', 'cash', 'card', 'savings', 'other'], true) ? $_POST['account_type'] : 'bank';
                $opening = is_numeric($_POST['opening_balance'] ?? '') ? round((float)$_POST['opening_balance'], 2) : 0.0;
                $isDefault = !empty($_POST['is_default']) ? 1 : 0;
                $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;
                if ($isDefault) $this->db->prepare('UPDATE finance_accounts SET is_default = 0 WHERE user_id = ?')->execute([$userId]);
                $this->db->prepare('INSERT INTO finance_accounts (id, user_id, name, account_type, opening_balance, is_default, notes) VALUES (?, ?, ?, ?, ?, ?, ?)')
                         ->execute([\Database::uuid(), $userId, $name, $accType, $opening, $isDefault, $notes]);
                $this->respond(true, 'Account added.');
                return true;
            }
            case 'update_finance_account': {
                $id = trim($_POST['id'] ?? '');
                $name = trim($_POST['name'] ?? '');
                if ($id === '' || $name === '') $this->respond(false, 'Account ID and name are required.');
                $accType = in_array($_POST['account_type'] ?? '', ['bank', 'upi', 'cash', 'card', 'savings', 'other'], true) ? $_POST['account_type'] : 'bank';
                $opening = is_numeric($_POST['opening_balance'] ?? '') ? round((float)$_POST['opening_balance'], 2) : 0.0;
                $isDefault = !empty($_POST['is_default']) ? 1 : 0;
                $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;
                if ($isDefault) $this->db->prepare('UPDATE finance_accounts SET is_default = 0 WHERE user_id = ?')->execute([$userId]);
                $this->db->prepare('UPDATE finance_accounts SET name = ?, account_type = ?, opening_balance = ?, is_default = ?, notes = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                         ->execute([$name, $accType, $opening, $isDefault, $notes, date('Y-m-d H:i:s'), $id, $userId]);
                $this->respond(true, 'Account updated.');
                return true;
            }
            case 'delete_finance_account': {
                $this->db->prepare('DELETE FROM finance_accounts WHERE id = ? AND user_id = ?')->execute([trim($_POST['id'] ?? ''), $userId]);
                $this->respond(true, 'Account deleted.');
                return true;
            }
            case 'upsert_finance_budget': {
                $category = trim($_POST['category'] ?? '');
                if ($category === '') $category = '_monthly_overall_';
                $monthKey = trim($_POST['month_key'] ?? 'default');
                if ($monthKey !== 'default' && !preg_match('/^\d{4}-\d{2}$/', $monthKey)) $monthKey = 'default';
                $limitRaw = $_POST['limit_inr'] ?? '';
                if (!is_numeric($limitRaw) || (float)$limitRaw <= 0) $this->respond(false, 'Budget limit in INR must be greater than 0.');
                $limit = round((float)$limitRaw, 2);
                $chk = $this->db->prepare('SELECT id FROM finance_budgets WHERE user_id = ? AND category = ? AND month_key = ? LIMIT 1');
                $chk->execute([$userId, $category, $monthKey]);
                $existingId = $chk->fetchColumn();
                if ($existingId) {
                    $this->db->prepare('UPDATE finance_budgets SET limit_inr = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                             ->execute([$limit, date('Y-m-d H:i:s'), $existingId, $userId]);
                } else {
                    $this->db->prepare('INSERT INTO finance_budgets (id, user_id, category, month_key, limit_inr) VALUES (?, ?, ?, ?, ?)')
                             ->execute([\Database::uuid(), $userId, $category, $monthKey, $limit]);
                }
                $this->respond(true, 'Budget saved.');
                return true;
            }
            case 'delete_finance_budget': {
                $this->db->prepare('DELETE FROM finance_budgets WHERE id = ? AND user_id = ?')->execute([trim($_POST['id'] ?? ''), $userId]);
                $this->respond(true, 'Budget removed.');
                return true;
            }
        }
        return false;
    }
}
