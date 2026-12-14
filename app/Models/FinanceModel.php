<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class FinanceModel extends Model
{
    public function getAccountsWithBalances(string $userId): array
    {
        $accStmt = $this->db->prepare('SELECT * FROM finance_accounts WHERE user_id = ? ORDER BY is_default DESC, name ASC');
        $accStmt->execute([$userId]);
        $accounts = $accStmt->fetchAll();

        $flowStmt = $this->db->prepare('SELECT account_id, type, status, amount_inr FROM ledger_entries WHERE user_id = ? AND account_id IS NOT NULL');
        $flowStmt->execute([$userId]);
        $flows = [];
        foreach ($flowStmt->fetchAll() as $r) {
            $aid = (string)$r['account_id'];
            if (!isset($flows[$aid])) $flows[$aid] = 0.0;
            $amt = (float)$r['amount_inr'];
            if ($r['type'] === 'income' || ($r['type'] === 'receivable' && $r['status'] === 'paid')) {
                $flows[$aid] += $amt;
            } elseif ($r['type'] === 'expense' && $r['status'] === 'paid') {
                $flows[$aid] -= $amt;
            }
        }

        $totalBalance = 0.0;
        $defaultAccountId = '';
        foreach ($accounts as &$acc) {
            $acc['opening_balance'] = round((float)$acc['opening_balance'], 2);
            $acc['current_balance'] = round($acc['opening_balance'] + ($flows[$acc['id']] ?? 0.0), 2);
            $totalBalance += $acc['current_balance'];
            if ((int)$acc['is_default'] === 1 && $defaultAccountId === '') {
                $defaultAccountId = (string)$acc['id'];
            }
        }
        unset($acc);
        if ($defaultAccountId === '' && !empty($accounts)) {
            $defaultAccountId = (string)$accounts[0]['id'];
        }

        return [
            'accounts' => $accounts,
            'totalWalletBalance' => round($totalBalance, 2),
            'defaultAccountId' => $defaultAccountId,
        ];
    }

    public function getDashboardSnapshot(string $userId, string $month): array
    {
        $snapshot = ['income' => 0.0, 'expense' => 0.0, 'net' => 0.0, 'accounts' => [], 'default_account_id' => ''];
        $fStmt = $this->db->prepare('SELECT type, status, amount_inr FROM ledger_entries WHERE user_id = ? AND substr(entry_date, 1, 7) = ?');
        $fStmt->execute([$userId, $month]);
        foreach ($fStmt->fetchAll() as $fr) {
            $amt = (float)$fr['amount_inr'];
            if ($fr['type'] === 'income' || ($fr['type'] === 'receivable' && $fr['status'] === 'paid')) {
                $snapshot['income'] += $amt;
            } elseif ($fr['type'] === 'expense') {
                $snapshot['expense'] += $amt;
            }
        }
        $snapshot['net'] = $snapshot['income'] - $snapshot['expense'];

        $faStmt = $this->db->prepare('SELECT id, name, is_default FROM finance_accounts WHERE user_id = ? ORDER BY is_default DESC, name ASC');
        $faStmt->execute([$userId]);
        $snapshot['accounts'] = $faStmt->fetchAll();
        foreach ($snapshot['accounts'] as $fa) {
            if ((int)$fa['is_default'] === 1 || $snapshot['default_account_id'] === '') {
                $snapshot['default_account_id'] = (string)$fa['id'];
                if ((int)$fa['is_default'] === 1) break;
            }
        }
        return $snapshot;
    }

    public function getFilteredEntries(string $userId, array $filters): array
    {
        $sql = 'SELECT l.*, p.name as project_name, fa.name as account_name FROM ledger_entries l LEFT JOIN projects p ON l.project_id = p.id LEFT JOIN finance_accounts fa ON l.account_id = fa.id WHERE l.user_id = ?';
        $params = [$userId];

        if (!empty($filters['date_from']) && !empty($filters['date_to'])) {
            $sql .= ' AND l.entry_date >= ? AND l.entry_date <= ?';
            $params[] = $filters['date_from'];
            $params[] = $filters['date_to'];
        } elseif (!empty($filters['exact_date'])) {
            $sql .= ' AND l.entry_date = ?';
            $params[] = $filters['exact_date'];
        } elseif (!empty($filters['month'])) {
            $sql .= ' AND substr(l.entry_date, 1, 7) = ?';
            $params[] = $filters['month'];
        }

        if (($filters['type'] ?? 'all') !== 'all') {
            $sql .= ' AND l.type = ?';
            $params[] = $filters['type'];
        }
        if (($filters['status'] ?? 'all') !== 'all') {
            $sql .= ' AND l.status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['account_id'])) {
            $sql .= ' AND l.account_id = ?';
            $params[] = $filters['account_id'];
        }
        if (!empty($filters['project_id'])) {
            $sql .= ' AND l.project_id = ?';
            $params[] = $filters['project_id'];
        }
        if (!empty($filters['category'])) {
            $sql .= ' AND l.category = ?';
            $params[] = $filters['category'];
        }
        if (!empty($filters['search'])) {
            $like = '%' . $filters['search'] . '%';
            $sql .= ' AND (l.title LIKE ? OR l.category LIKE ? OR l.notes LIKE ?)';
            array_push($params, $like, $like, $like);
        }

        $sql .= ' ORDER BY l.entry_date DESC, l.created_at DESC LIMIT 300';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function getBudgetsProgress(string $userId, string $budgetMonth): array
    {
        $bStmt = $this->db->prepare('SELECT * FROM finance_budgets WHERE user_id = ? AND month_key IN (?, "default") ORDER BY CASE WHEN month_key = ? THEN 0 ELSE 1 END, category ASC');
        $bStmt->execute([$userId, $budgetMonth, $budgetMonth]);
        $budgets = [];
        $seen = [];
        foreach ($bStmt->fetchAll() as $br) {
            if (isset($seen[$br['category']])) continue;
            $seen[$br['category']] = true;
            $budgets[] = $br;
        }

        $mStmt = $this->db->prepare('SELECT category, SUM(amount_inr) as total FROM ledger_entries WHERE user_id = ? AND type = "expense" AND substr(entry_date, 1, 7) = ? GROUP BY category');
        $mStmt->execute([$userId, $budgetMonth]);
        $spentByCat = [];
        $monthTotal = 0.0;
        foreach ($mStmt->fetchAll() as $mr) {
            $val = round((float)$mr['total'], 2);
            $spentByCat[$mr['category']] = $val;
            $monthTotal += $val;
        }

        $overallBudget = null;
        foreach ($budgets as &$bRow) {
            $bRow['limit_inr'] = round((float)$bRow['limit_inr'], 2);
            $spent = ($bRow['category'] === '_monthly_overall_') ? $monthTotal : ($spentByCat[$bRow['category']] ?? 0.0);
            $bRow['spent_inr'] = round($spent, 2);
            $bRow['pct'] = $bRow['limit_inr'] > 0 ? min(100.0, round(($spent / $bRow['limit_inr']) * 100, 1)) : 0.0;
            $bRow['raw_pct'] = $bRow['limit_inr'] > 0 ? round(($spent / $bRow['limit_inr']) * 100, 1) : 0.0;
            if ($bRow['category'] === '_monthly_overall_') {
                $overallBudget = $bRow;
            }
        }
        unset($bRow);

        return ['budgets' => $budgets, 'overallBudget' => $overallBudget];
    }

    public function getUsedCategories(string $userId): array
    {
        $stmt = $this->db->prepare('SELECT DISTINCT category FROM ledger_entries WHERE user_id = ? ORDER BY category ASC');
        $stmt->execute([$userId]);
        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }
}
