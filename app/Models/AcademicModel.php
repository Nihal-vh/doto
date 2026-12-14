<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class AcademicModel extends Model
{
    public function getPageData(string $userId, int $semesterFilter, string $typeFilter, string $statusFilter, string $todayDate): array
    {
        $sql = 'SELECT * FROM academic_tracker WHERE user_id = ?';
        $params = [$userId];
        if ($semesterFilter > 0) {
            $sql .= ' AND semester = ?';
            $params[] = $semesterFilter;
        }
        if ($typeFilter !== 'all') {
            $sql .= ' AND item_type = ?';
            $params[] = $typeFilter;
        }
        if ($statusFilter !== 'all') {
            $sql .= ' AND status = ?';
            $params[] = $statusFilter;
        }
        $sql .= ' ORDER BY semester ASC, CASE WHEN due_date IS NULL THEN 1 ELSE 0 END ASC, due_date ASC, course_code ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $items = $stmt->fetchAll();

        $semStmt = $this->db->prepare('SELECT DISTINCT semester FROM academic_tracker WHERE user_id = ? ORDER BY semester ASC');
        $semStmt->execute([$userId]);
        $semestersPresent = array_map('intval', $semStmt->fetchAll(\PDO::FETCH_COLUMN));

        $allStmt = $this->db->prepare('SELECT status, due_date FROM academic_tracker WHERE user_id = ?');
        $allStmt->execute([$userId]);
        $allRows = $allStmt->fetchAll();
        $next7Date = date('Y-m-d', strtotime('+7 days'));
        $counts = ['total' => count($allRows), 'open' => 0, 'due_soon' => 0, 'done' => 0];
        foreach ($allRows as $r) {
            if (in_array($r['status'], ['pending', 'in_progress'], true)) {
                $counts['open']++;
                if (!empty($r['due_date']) && $r['due_date'] <= $next7Date) {
                    $counts['due_soon']++;
                }
            } else {
                $counts['done']++;
            }
        }

        return [
            'items' => $items,
            'semestersPresent' => $semestersPresent,
            'counts' => $counts,
            'next7Date' => $next7Date,
        ];
    }
}
