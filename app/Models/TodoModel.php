<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class TodoModel extends Model
{
    public function getOverdue(string $userId, string $today): array
    {
        $stmt = $this->db->prepare('
            SELECT t.*, p.name as project_name
            FROM todos t
            LEFT JOIN projects p ON t.project_id = p.id
            WHERE t.user_id = ? AND t.target_date < ? AND t.completed = 0
            ORDER BY t.target_date ASC, t.priority = "high" DESC
        ');
        $stmt->execute([$userId, $today]);
        return $stmt->fetchAll();
    }

    public function getByDate(string $userId, string $date): array
    {
        $stmt = $this->db->prepare('
            SELECT t.*, p.name as project_name
            FROM todos t
            LEFT JOIN projects p ON t.project_id = p.id
            WHERE t.user_id = ? AND t.target_date = ?
            ORDER BY t.completed ASC, t.priority = "high" DESC, t.created_at ASC
        ');
        $stmt->execute([$userId, $date]);
        return $stmt->fetchAll();
    }

    public function create(string $userId, string $title, string $targetDate, string $priority = 'medium', ?string $projectId = null, ?string $notes = null): string
    {
        $id = $this->uuid();
        $stmt = $this->db->prepare('INSERT INTO todos (id, user_id, title, target_date, priority, project_id, notes) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$id, $userId, $title, $targetDate, $priority, $projectId, $notes]);
        return $id;
    }

    public function toggle(string $id, string $userId): ?int
    {
        $stmt = $this->db->prepare('SELECT completed FROM todos WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $nextState = ((int)$row['completed']) === 1 ? 0 : 1;
        $completedAt = $nextState === 1 ? $this->now() : null;
        $this->db->prepare('UPDATE todos SET completed = ?, completed_at = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                 ->execute([$nextState, $completedAt, $this->now(), $id, $userId]);
        return $nextState;
    }

    public function update(string $id, string $userId, string $title, string $targetDate, string $priority, ?string $projectId, ?string $notes): void
    {
        $this->db->prepare('UPDATE todos SET title = ?, target_date = ?, priority = ?, project_id = ?, notes = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                 ->execute([$title, $targetDate, $priority, $projectId, $notes, $this->now(), $id, $userId]);
    }

    public function carryForward(string $id, string $userId, string $newDate): void
    {
        $this->db->prepare('UPDATE todos SET target_date = ?, completed = 0, completed_at = NULL, updated_at = ? WHERE id = ? AND user_id = ?')
                 ->execute([$newDate, $this->now(), $id, $userId]);
    }

    public function moveAllOverdueToDate(string $userId, string $beforeDate, string $newDate): void
    {
        $this->db->prepare('UPDATE todos SET target_date = ?, updated_at = ? WHERE user_id = ? AND target_date < ? AND completed = 0')
                 ->execute([$newDate, $this->now(), $userId, $beforeDate]);
    }

    public function delete(string $id, string $userId): void
    {
        $this->db->prepare('DELETE FROM todos WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
    }
}
