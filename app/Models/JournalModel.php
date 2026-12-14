<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class JournalModel extends Model
{
    public function getPageData(string $userId, string $editorDate, string $selectedDate = '', int $energyFilter = 0): array
    {
        $tStmt = $this->db->prepare('SELECT * FROM daily_logs WHERE user_id = ? AND log_date = ? LIMIT 1');
        $tStmt->execute([$userId, $editorDate]);
        $editorLog = $tStmt->fetch() ?: null;

        $sql = 'SELECT * FROM daily_logs WHERE user_id = ?';
        $params = [$userId];
        if ($selectedDate !== '') {
            $sql .= ' AND log_date = ?';
            $params[] = $selectedDate;
        }
        if ($energyFilter > 0) {
            $sql .= ' AND energy_level = ?';
            $params[] = $energyFilter;
        }
        $sql .= ' ORDER BY log_date DESC LIMIT 60';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $logs = $stmt->fetchAll();

        $fourteenDaysAgo = date('Y-m-d', strtotime('-13 days'));
        $sStmt = $this->db->prepare('SELECT energy_level, log_date FROM daily_logs WHERE user_id = ? AND log_date >= ? ORDER BY log_date DESC');
        $sStmt->execute([$userId, $fourteenDaysAgo]);
        $recentRows = $sStmt->fetchAll();
        $avgEnergy14 = 0.0;
        if (count($recentRows) > 0) {
            $sum = 0;
            foreach ($recentRows as $r) $sum += (int)$r['energy_level'];
            $avgEnergy14 = round($sum / count($recentRows), 1);
        }

        $totalStmt = $this->db->prepare('SELECT COUNT(*) FROM daily_logs WHERE user_id = ?');
        $totalStmt->execute([$userId]);
        $totalLogsCount = (int)$totalStmt->fetchColumn();

        return [
            'editorLog' => $editorLog,
            'logs' => $logs,
            'recentCount14' => count($recentRows),
            'avgEnergy14' => $avgEnergy14,
            'totalLogsCount' => $totalLogsCount,
        ];
    }
}
