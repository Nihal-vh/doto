<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class VaultModel extends Model
{
    public function searchWithCounts(string $userId, string $typeFilter = 'all', string $projectFilter = '', string $query = ''): array
    {
        $sql = 'SELECT v.*, p.name as project_name FROM vault_snippets v LEFT JOIN projects p ON v.project_id = p.id WHERE v.user_id = ?';
        $params = [$userId];
        if ($typeFilter !== 'all') {
            $sql .= ' AND v.type = ?';
            $params[] = $typeFilter;
        }
        if ($projectFilter !== '') {
            $sql .= ' AND v.project_id = ?';
            $params[] = $projectFilter;
        }
        if ($query !== '') {
            $like = '%' . $query . '%';
            $sql .= ' AND (v.title LIKE ? OR v.tags LIKE ? OR v.content LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        $sql .= ' ORDER BY v.updated_at DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
