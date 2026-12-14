<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class GoalModel extends Model
{
    public function getActiveDashboardSummary(string $userId, int $limit = 3): array
    {
        $stmt = $this->db->prepare("SELECT id, title, horizon, category, start_value, current_value, target_value, unit FROM goals WHERE user_id = ? AND status = 'active' ORDER BY CASE WHEN horizon = 'short' THEN 0 ELSE 1 END, updated_at DESC LIMIT {$limit}");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function getFilteredWithItems(string $userId, string $filter = 'all'): array
    {
        $sql = 'SELECT g.*, p.name as project_name FROM goals g LEFT JOIN projects p ON g.project_id = p.id WHERE g.user_id = ?';
        $params = [$userId];
        if ($filter === 'short' || $filter === 'long') {
            $sql .= ' AND g.horizon = ? AND g.status != "achieved"';
            $params[] = $filter;
        } elseif ($filter === 'achieved') {
            $sql .= ' AND g.status = "achieved"';
        } else {
            $sql .= ' AND g.status != "achieved"';
        }
        $sql .= ' ORDER BY CASE WHEN g.horizon = "short" THEN 0 ELSE 1 END, g.updated_at DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $goals = $stmt->fetchAll();

        $goalItemsMap = [];
        if (!empty($goals)) {
            $gIds = array_column($goals, 'id');
            $placeholders = implode(',', array_fill(0, count($gIds), '?'));
            $iStmt = $this->db->prepare("SELECT * FROM goal_items WHERE goal_id IN ($placeholders) ORDER BY completed ASC, created_at ASC");
            $iStmt->execute($gIds);
            foreach ($iStmt->fetchAll() as $gi) {
                $goalItemsMap[$gi['goal_id']][] = $gi;
            }
        }

        $counts = ['all' => 0, 'short' => 0, 'long' => 0, 'achieved' => 0];
        $cStmt = $this->db->prepare('SELECT horizon, status, COUNT(*) as cnt FROM goals WHERE user_id = ? GROUP BY horizon, status');
        $cStmt->execute([$userId]);
        foreach ($cStmt->fetchAll() as $row) {
            $c = (int)$row['cnt'];
            if ($row['status'] === 'achieved') {
                $counts['achieved'] += $c;
            } else {
                $counts['all'] += $c;
                if ($row['horizon'] === 'short') $counts['short'] += $c;
                if ($row['horizon'] === 'long') $counts['long'] += $c;
            }
        }

        return ['goals' => $goals, 'goalItemsMap' => $goalItemsMap, 'counts' => $counts];
    }
}
