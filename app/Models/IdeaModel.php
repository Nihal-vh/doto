<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class IdeaModel extends Model
{
    public function getTopRecent(string $userId, int $limit = 2): array
    {
        $stmt = $this->db->prepare("SELECT id, title, category, stage, is_pinned FROM ideas WHERE user_id = ? ORDER BY is_pinned DESC, updated_at DESC LIMIT {$limit}");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function getFiltered(string $userId, string $categoryFilter = 'all'): array
    {
        $sql = 'SELECT * FROM ideas WHERE user_id = ?';
        $params = [$userId];
        if ($categoryFilter !== 'all') {
            $sql .= ' AND category = ?';
            $params[] = $categoryFilter;
        }
        $sql .= ' ORDER BY is_pinned DESC, updated_at DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
