<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class MaintenanceModel extends Model
{
    public function getPageData(string $userId, string $assetFilter, string $dueFilter): array
    {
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
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $logs = $stmt->fetchAll();

        $aStmt = $this->db->prepare('SELECT asset_name, COUNT(*) as cnt, COALESCE(SUM(cost_inr), 0) as spend FROM maintenance_logs WHERE user_id = ? GROUP BY asset_name ORDER BY asset_name ASC');
        $aStmt->execute([$userId]);
        $assetGroups = $aStmt->fetchAll();

        $allStmt = $this->db->prepare('SELECT next_due_date, cost_inr FROM maintenance_logs WHERE user_id = ?');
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

        return [
            'logs' => $logs,
            'assetGroups' => $assetGroups,
            'allRowsCount' => count($allRows),
            'totalSpendInr' => $totalSpendInr,
            'filteredSpendInr' => $filteredSpendInr,
            'upcomingCount' => $upcomingCount,
            'next14Date' => $next14Date,
        ];
    }
}
