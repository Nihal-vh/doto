<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class AnalyticsModel extends Model
{
    public function getWorkspaceMetrics(string $userId, string $today, string $yesterday): array
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM todos WHERE user_id = ? AND completed = 1');
        $stmt->execute([$userId]);
        $totalCompletedTodos = (int)$stmt->fetchColumn();

        $stmt = $this->db->prepare('SELECT COUNT(*) as count, COALESCE(SUM(duration_minutes), 0) as total_minutes FROM project_sessions WHERE user_id = ?');
        $stmt->execute([$userId]);
        $sessStats = $stmt->fetch();

        $stmt = $this->db->prepare('SELECT COUNT(*) FROM projects WHERE user_id = ? AND status = "in_progress"');
        $stmt->execute([$userId]);
        $activeProjectsCount = (int)$stmt->fetchColumn();

        $stmt = $this->db->prepare('SELECT COALESCE(SUM(current_page), 0) FROM reading_items WHERE user_id = ?');
        $stmt->execute([$userId]);
        $totalPagesRead = (int)$stmt->fetchColumn();

        $stmt = $this->db->prepare('
            SELECT DISTINCT DATE(COALESCE(completed_at, target_date)) as act_date
            FROM todos
            WHERE user_id = ? AND completed = 1
            ORDER BY act_date DESC
            LIMIT 90
        ');
        $stmt->execute([$userId]);
        $actDates = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        $streak = 0;
        $dateSet = array_flip($actDates);
        $checkDate = isset($dateSet[$today]) ? $today : (isset($dateSet[$yesterday]) ? $yesterday : null);
        if ($checkDate !== null) {
            $cur = new \DateTime($checkDate);
            while (isset($dateSet[$cur->format('Y-m-d')])) {
                $streak++;
                $cur->modify('-1 day');
            }
        }

        $since84Days = date('Y-m-d', strtotime('-84 days'));
        $hStmt = $this->db->prepare('
            SELECT DATE(COALESCE(completed_at, target_date)) as act_date, COUNT(*) as cnt
            FROM todos
            WHERE user_id = ? AND completed = 1 AND DATE(COALESCE(completed_at, target_date)) >= ?
            GROUP BY act_date
        ');
        $hStmt->execute([$userId, $since84Days]);
        $hCounts = $hStmt->fetchAll(\PDO::FETCH_KEY_PAIR);

        $daysList = [];
        $startDay = new \DateTime();
        $startDay->modify('-83 days');
        for ($i = 0; $i < 84; $i++) {
            $dStr = $startDay->format('Y-m-d');
            $daysList[] = [
                'date' => $dStr,
                'count' => $hCounts[$dStr] ?? 0,
                'dayOfWeek' => (int)$startDay->format('w'),
            ];
            $startDay->modify('+1 day');
        }

        $last7Days = [];
        $maxVelocity = 1;
        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            $cnt = (int)($hCounts[$d] ?? 0);
            if ($cnt > $maxVelocity) $maxVelocity = $cnt;
            $last7Days[] = ['label' => date('D', strtotime($d)), 'date' => $d, 'count' => $cnt];
        }

        return [
            'totalCompletedTodos' => $totalCompletedTodos,
            'totalSessions' => (int)($sessStats['count'] ?? 0),
            'totalMinutes' => (int)($sessStats['total_minutes'] ?? 0),
            'activeProjectsCount' => $activeProjectsCount,
            'totalPagesRead' => $totalPagesRead,
            'streak' => $streak,
            'daysList' => $daysList,
            'last7Days' => $last7Days,
            'maxVelocity' => $maxVelocity,
        ];
    }
}
