<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class ReadingModel extends Model
{
    public function getCurrentBook(string $userId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM reading_items WHERE user_id = ? AND status = "reading" ORDER BY updated_at DESC LIMIT 1');
        $stmt->execute([$userId]);
        return $stmt->fetch() ?: null;
    }

    public function getActiveCandidates(string $userId, int $limit = 3): array
    {
        $stmt = $this->db->prepare("SELECT id, title, next_reading_goal, current_page, total_pages FROM reading_items WHERE user_id = ? AND status = 'reading' ORDER BY updated_at DESC LIMIT {$limit}");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function getByStatusWithCounts(string $userId, string $statusFilter = 'reading'): array
    {
        $stmt = $this->db->prepare('SELECT * FROM reading_items WHERE user_id = ? AND status = ? ORDER BY updated_at DESC');
        $stmt->execute([$userId, $statusFilter]);
        $readings = $stmt->fetchAll();

        $counts = ['reading' => 0, 'want_to_read' => 0, 'completed' => 0];
        $cStmt = $this->db->prepare('SELECT status, COUNT(*) as cnt FROM reading_items WHERE user_id = ? GROUP BY status');
        $cStmt->execute([$userId]);
        foreach ($cStmt->fetchAll() as $row) {
            if (isset($counts[$row['status']])) {
                $counts[$row['status']] = (int)$row['cnt'];
            }
        }
        return ['readings' => $readings, 'counts' => $counts];
    }
}
