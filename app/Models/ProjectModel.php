<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class ProjectModel extends Model
{
    public function getAllSimple(string $userId, bool $onlyInProgress = false): array
    {
        $sql = 'SELECT id, name FROM projects WHERE user_id = ?' . ($onlyInProgress ? ' AND status = "in_progress"' : '') . ' ORDER BY name ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function getActiveForDashboard(string $userId, int $limit = 6): array
    {
        $stmt = $this->db->prepare("
            SELECT p.*,
                   (SELECT s.summary FROM project_sessions s WHERE s.project_id = p.id ORDER BY s.created_at DESC LIMIT 1) as last_session_summary,
                   (SELECT s.next_action FROM project_sessions s WHERE s.project_id = p.id ORDER BY s.created_at DESC LIMIT 1) as last_session_next_action,
                   (SELECT s.created_at FROM project_sessions s WHERE s.project_id = p.id ORDER BY s.created_at DESC LIMIT 1) as last_session_date
            FROM projects p
            WHERE p.user_id = ? AND p.status = 'in_progress'
            ORDER BY COALESCE(p.last_worked_on, p.updated_at) DESC
            LIMIT {$limit}
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function getFilteredWithStats(string $userId, string $statusFilter = 'all', string $scopeFilter = 'all'): array
    {
        $sql = '
            SELECT p.*,
                   (SELECT COUNT(*) FROM milestones m JOIN tasks t ON t.milestone_id = m.id WHERE m.project_id = p.id) as total_tasks,
                   (SELECT COUNT(*) FROM milestones m JOIN tasks t ON t.milestone_id = m.id WHERE m.project_id = p.id AND t.completed = 1) as completed_tasks,
                   (SELECT COUNT(*) FROM project_parts pp WHERE pp.project_id = p.id) as total_parts,
                   (SELECT COUNT(*) FROM project_parts pp WHERE pp.project_id = p.id AND pp.status = "collected") as collected_parts,
                   (SELECT s.summary FROM project_sessions s WHERE s.project_id = p.id ORDER BY s.created_at DESC LIMIT 1) as latest_session_summary,
                   (SELECT s.created_at FROM project_sessions s WHERE s.project_id = p.id ORDER BY s.created_at DESC LIMIT 1) as latest_session_date
            FROM projects p
            WHERE p.user_id = ?
        ';
        $params = [$userId];
        if ($statusFilter !== 'all') {
            $sql .= ' AND p.status = ?';
            $params[] = $statusFilter;
        }
        if ($scopeFilter !== 'all') {
            $sql .= ' AND p.project_scope = ?';
            $params[] = $scopeFilter;
        }
        $sql .= ' ORDER BY CASE WHEN p.status = "in_progress" THEN 0 ELSE 1 END, COALESCE(p.last_worked_on, p.updated_at) DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findOwned(string $projectId, string $userId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$projectId, $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function getDetailData(string $projectId): array
    {
        $mStmt = $this->db->prepare('SELECT * FROM milestones WHERE project_id = ? ORDER BY order_index ASC, created_at ASC');
        $mStmt->execute([$projectId]);
        $milestones = $mStmt->fetchAll();

        $milestoneTasks = [];
        $totalTasks = 0;
        $completedTasks = 0;
        foreach ($milestones as $m) {
            $tStmt = $this->db->prepare('SELECT * FROM tasks WHERE milestone_id = ? ORDER BY completed ASC, created_at ASC');
            $tStmt->execute([$m['id']]);
            $tasks = $tStmt->fetchAll();
            $milestoneTasks[$m['id']] = $tasks;
            foreach ($tasks as $t) {
                $totalTasks++;
                if (!empty($t['completed'])) {
                    $completedTasks++;
                }
            }
        }

        $sStmt = $this->db->prepare('SELECT * FROM project_sessions WHERE project_id = ? ORDER BY created_at DESC');
        $sStmt->execute([$projectId]);
        $sessions = $sStmt->fetchAll();

        $partsStmt = $this->db->prepare('SELECT * FROM project_parts WHERE project_id = ? ORDER BY CASE status WHEN "needed" THEN 0 WHEN "ordered" THEN 1 ELSE 2 END, created_at ASC');
        $partsStmt->execute([$projectId]);
        $parts = $partsStmt->fetchAll();

        return [
            'milestones' => $milestones,
            'milestoneTasks' => $milestoneTasks,
            'totalTasksCount' => $totalTasks,
            'completedTasksCount' => $completedTasks,
            'sessions' => $sessions,
            'parts' => $parts,
        ];
    }

    public function getActiveWithPendingTasks(string $userId): array
    {
        $stmt = $this->db->prepare('SELECT id, name, resume_next_action, description FROM projects WHERE user_id = ? AND status = "in_progress" ORDER BY COALESCE(last_worked_on, updated_at) DESC');
        $stmt->execute([$userId]);
        $projects = $stmt->fetchAll();
        $tasksMap = [];
        foreach ($projects as $p) {
            $tStmt = $this->db->prepare('SELECT t.id, t.title, m.title as milestone_title FROM tasks t JOIN milestones m ON t.milestone_id = m.id WHERE m.project_id = ? AND t.completed = 0 LIMIT 4');
            $tStmt->execute([$p['id']]);
            $tasksMap[$p['id']] = $tStmt->fetchAll();
        }
        return ['projects' => $projects, 'tasksMap' => $tasksMap];
    }
}
