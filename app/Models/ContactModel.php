<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class ContactModel extends Model
{
    public function getFilteredWithCounts(string $userId, string $contextFilter = 'all', string $projectFilter = '', string $search = ''): array
    {
        $sql = 'SELECT c.*, p.name as project_name FROM contacts c LEFT JOIN projects p ON c.project_id = p.id WHERE c.user_id = ?';
        $params = [$userId];
        if ($contextFilter !== 'all' && in_array($contextFilter, ['syntista', 'freelance', 'college', 'personal'], true)) {
            $sql .= ' AND c.context = ?';
            $params[] = $contextFilter;
        }
        if ($projectFilter !== '') {
            $sql .= ' AND c.project_id = ?';
            $params[] = $projectFilter;
        }
        if ($search !== '') {
            $like = '%' . $search . '%';
            $sql .= ' AND (c.name LIKE ? OR c.role LIKE ? OR c.phone_or_handle LIKE ? OR c.notes LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        $sql .= ' ORDER BY c.name ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $contacts = $stmt->fetchAll();

        $counts = ['all' => 0, 'syntista' => 0, 'freelance' => 0, 'college' => 0, 'personal' => 0];
        $cStmt = $this->db->prepare('SELECT context, COUNT(*) as cnt FROM contacts WHERE user_id = ? GROUP BY context');
        $cStmt->execute([$userId]);
        foreach ($cStmt->fetchAll() as $row) {
            $cnt = (int)$row['cnt'];
            $counts['all'] += $cnt;
            if (isset($counts[$row['context']])) {
                $counts[$row['context']] = $cnt;
            }
        }
        return ['contacts' => $contacts, 'counts' => $counts];
    }
}
