<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\ProjectModel;

class ProjectsController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $userId = (string)$user['id'];
        $statusFilter = $_GET['status'] ?? 'all';
        $scopeFilter = $_GET['scope'] ?? 'all';
        if (!in_array($scopeFilter, ['all', 'personal', 'freelance', 'company'], true)) {
            $scopeFilter = 'all';
        }
        $projects = (new ProjectModel($this->db))->getFilteredWithStats($userId, $statusFilter, $scopeFilter);

        $this->view('projects/index', [
            'statusFilter' => $statusFilter,
            'scopeFilter' => $scopeFilter,
            'projects' => $projects,
        ], [
            'activeNav' => 'projects',
            'pageTitle' => 'Projects',
        ]);
    }

    public function detail(): void
    {
        $user = $this->requireAuth();
        $userId = (string)$user['id'];
        $projectId = $_GET['id'] ?? '';
        if (empty($projectId)) {
            \redirect('projects.php');
        }

        $model = new ProjectModel($this->db);
        $project = $model->findOwned($projectId, $userId);
        if (!$project) {
            \setFlash('error', 'Project not found.');
            \redirect('projects.php');
        }

        $details = $model->getDetailData($projectId);
        $partsStats = ['needed' => 0, 'ordered' => 0, 'collected' => 0];
        foreach ($details['parts'] as $pt) {
            if (isset($partsStats[$pt['status']])) {
                $partsStats[$pt['status']]++;
            }
        }
        $isHardwareProject = (($project['project_type'] ?? 'software') === 'hardware') || !empty($details['parts']);
        $total = $details['totalTasksCount'];
        $done = $details['completedTasksCount'];
        $completionRate = ($total > 0) ? (int)round(($done / $total) * 100) : 0;

        $this->view('projects/detail', [
            'projectId' => $projectId,
            'project' => $project,
            'milestones' => $details['milestones'],
            'milestoneTasks' => $details['milestoneTasks'],
            'totalTasksCount' => $total,
            'completedTasksCount' => $done,
            'sessions' => $details['sessions'],
            'parts' => $details['parts'],
            'partsStats' => $partsStats,
            'isHardwareProject' => $isHardwareProject,
            'completionRate' => $completionRate,
        ], [
            'activeNav' => 'projects',
            'pageTitle' => $project['name'],
        ]);
    }

    public function handleAction(string $action, array $user): bool
    {
        $userId = (string)$user['id'];
        switch ($action) {
            case 'create_project': {
                $name = trim($_POST['name'] ?? '');
                if ($name === '') $this->respond(false, 'Project name is required.');
                $description = !empty($_POST['description']) ? trim($_POST['description']) : null;
                $priority = in_array($_POST['priority'] ?? '', ['low', 'medium', 'high'], true) ? $_POST['priority'] : 'medium';
                $category = !empty($_POST['category']) ? trim($_POST['category']) : null;
                $projectType = in_array($_POST['project_type'] ?? '', ['software', 'hardware', 'research', 'other'], true) ? $_POST['project_type'] : 'software';
                $projectScope = in_array($_POST['project_scope'] ?? '', ['personal', 'freelance', 'company'], true) ? $_POST['project_scope'] : 'personal';
                $clientName = !empty($_POST['client_name']) ? trim($_POST['client_name']) : null;
                $resumeNextAction = !empty($_POST['resume_next_action']) ? trim($_POST['resume_next_action']) : null;
                $newId = \Database::uuid();
                $this->db->prepare('INSERT INTO projects (id, user_id, name, description, priority, category, project_type, project_scope, client_name, status, resume_next_action) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "in_progress", ?)')
                         ->execute([$newId, $userId, $name, $description, $priority, $category, $projectType, $projectScope, $clientName, $resumeNextAction]);
                $_POST['redirect_to'] = 'project-detail.php?id=' . urlencode($newId);
                $this->respond(true, 'Project created successfully.', ['id' => $newId]);
                return true;
            }
            case 'update_project': {
                $id = $_POST['id'] ?? '';
                $name = trim($_POST['name'] ?? '');
                if ($name === '') $this->respond(false, 'Project name cannot be empty.');
                $description = !empty($_POST['description']) ? trim($_POST['description']) : null;
                $status = in_array($_POST['status'] ?? '', ['not_started', 'in_progress', 'completed', 'on_hold', 'archived'], true) ? $_POST['status'] : 'in_progress';
                $priority = in_array($_POST['priority'] ?? '', ['low', 'medium', 'high'], true) ? $_POST['priority'] : 'medium';
                $category = !empty($_POST['category']) ? trim($_POST['category']) : null;
                $projectType = in_array($_POST['project_type'] ?? '', ['software', 'hardware', 'research', 'other'], true) ? $_POST['project_type'] : 'software';
                $projectScope = in_array($_POST['project_scope'] ?? '', ['personal', 'freelance', 'company'], true) ? $_POST['project_scope'] : 'personal';
                $clientName = !empty($_POST['client_name']) ? trim($_POST['client_name']) : null;
                $resumeNextAction = !empty($_POST['resume_next_action']) ? trim($_POST['resume_next_action']) : null;
                $continuityNotes = !empty($_POST['continuity_notes']) ? trim($_POST['continuity_notes']) : null;
                $this->db->prepare('UPDATE projects SET name = ?, description = ?, status = ?, priority = ?, category = ?, project_type = ?, project_scope = ?, client_name = ?, resume_next_action = ?, continuity_notes = ? WHERE id = ? AND user_id = ?')
                         ->execute([$name, $description, $status, $priority, $category, $projectType, $projectScope, $clientName, $resumeNextAction, $continuityNotes, $id, $userId]);
                $this->respond(true, 'Project updated.');
                return true;
            }
            case 'delete_project': {
                $this->db->prepare('DELETE FROM projects WHERE id = ? AND user_id = ?')->execute([$_POST['id'] ?? '', $userId]);
                $_POST['redirect_to'] = 'projects.php';
                $this->respond(true, 'Project deleted.');
                return true;
            }
            case 'update_project_status': {
                $id = $_POST['id'] ?? '';
                $status = in_array($_POST['status'] ?? '', ['not_started', 'in_progress', 'completed', 'on_hold', 'archived'], true) ? $_POST['status'] : 'in_progress';
                $this->db->prepare('UPDATE projects SET status = ? WHERE id = ? AND user_id = ?')->execute([$status, $id, $userId]);
                $this->respond(true, 'Status updated.');
                return true;
            }
            case 'log_session': {
                $projectId = !empty($_POST['project_id']) ? $_POST['project_id'] : ($_POST['select_project_id'] ?? '');
                $summary = trim($_POST['summary'] ?? '');
                if (empty($projectId) || empty($summary)) $this->respond(false, 'Project and session summary are required.');
                $nextAction = !empty($_POST['next_action']) ? trim($_POST['next_action']) : null;
                $nextSessionNotes = !empty($_POST['next_session_notes']) ? trim($_POST['next_session_notes']) : null;
                $durationMinutes = !empty($_POST['duration_minutes']) ? (int)$_POST['duration_minutes'] : null;
                $pCheck = $this->db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ?');
                $pCheck->execute([$projectId, $userId]);
                if (!$pCheck->fetch()) $this->respond(false, 'Invalid project.');
                $this->db->prepare('INSERT INTO project_sessions (id, project_id, user_id, summary, next_action, next_session_notes, duration_minutes) VALUES (?, ?, ?, ?, ?, ?, ?)')
                         ->execute([\Database::uuid(), $projectId, $userId, $summary, $nextAction, $nextSessionNotes, $durationMinutes]);
                $this->db->prepare('UPDATE projects SET resume_next_action = ?, continuity_notes = ?, last_worked_on = ? WHERE id = ? AND user_id = ?')
                         ->execute([$nextAction, $nextSessionNotes, date('Y-m-d H:i:s'), $projectId, $userId]);
                $this->respond(true, 'Work session logged successfully!');
                return true;
            }
            case 'create_milestone': {
                $projectId = $_POST['project_id'] ?? '';
                $title = trim($_POST['title'] ?? '');
                if (empty($projectId) || empty($title)) $this->respond(false, 'Milestone title is required.');
                $description = !empty($_POST['description']) ? trim($_POST['description']) : null;
                $targetDate = !empty($_POST['target_date']) ? $_POST['target_date'] : null;
                $this->db->prepare('INSERT INTO milestones (id, project_id, title, description, target_date, status) VALUES (?, ?, ?, ?, ?, "pending")')
                         ->execute([\Database::uuid(), $projectId, $title, $description, $targetDate]);
                $this->respond(true, 'Milestone created.');
                return true;
            }
            case 'delete_milestone': {
                $this->db->prepare('DELETE FROM milestones WHERE id = ? AND project_id IN (SELECT id FROM projects WHERE user_id = ?)')
                         ->execute([$_POST['id'] ?? '', $userId]);
                $this->respond(true, 'Milestone deleted.');
                return true;
            }
            case 'create_task': {
                $milestoneId = $_POST['milestone_id'] ?? '';
                $title = trim($_POST['title'] ?? '');
                if (empty($milestoneId) || empty($title)) $this->respond(false, 'Task title is required.');
                $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;
                $this->db->prepare('INSERT INTO tasks (id, milestone_id, title, notes, completed) VALUES (?, ?, ?, ?, 0)')
                         ->execute([\Database::uuid(), $milestoneId, $title, $notes]);
                $this->respond(true, 'Task added.');
                return true;
            }
            case 'toggle_task': {
                $id = $_POST['id'] ?? '';
                $completed = !empty($_POST['completed']) ? 1 : 0;
                $completedAt = $completed ? date('Y-m-d H:i:s') : null;
                $this->db->prepare('UPDATE tasks SET completed = ?, completed_at = ? WHERE id = ? AND milestone_id IN (SELECT m.id FROM milestones m INNER JOIN projects p ON m.project_id = p.id WHERE p.user_id = ?)')
                         ->execute([$completed, $completedAt, $id, $userId]);
                $this->respond(true, 'Task status updated.', ['completed' => $completed]);
                return true;
            }
            case 'delete_task': {
                $this->db->prepare('DELETE FROM tasks WHERE id = ? AND milestone_id IN (SELECT m.id FROM milestones m INNER JOIN projects p ON m.project_id = p.id WHERE p.user_id = ?)')
                         ->execute([$_POST['id'] ?? '', $userId]);
                $this->respond(true, 'Task removed.');
                return true;
            }
            case 'create_project_part': {
                $projectId = $_POST['project_id'] ?? '';
                $name = trim($_POST['name'] ?? '');
                if (empty($projectId) || $name === '') $this->respond(false, 'Part name is required.');
                $chk = $this->db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ?');
                $chk->execute([$projectId, $userId]);
                if (!$chk->fetch()) $this->respond(false, 'Invalid project.');
                $qty = max(1, (int)($_POST['quantity'] ?? 1));
                $status = in_array($_POST['status'] ?? '', ['needed', 'ordered', 'collected'], true) ? $_POST['status'] : 'needed';
                $price = !empty($_POST['price']) ? trim($_POST['price']) : null;
                $url = !empty($_POST['url']) ? trim($_POST['url']) : null;
                $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;
                $this->db->prepare('INSERT INTO project_parts (id, project_id, name, quantity, status, price, url, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                         ->execute([\Database::uuid(), $projectId, $name, $qty, $status, $price, $url, $notes]);
                $this->respond(true, 'Part added to build list.');
                return true;
            }
            case 'update_part_status': {
                $id = $_POST['id'] ?? '';
                $status = in_array($_POST['status'] ?? '', ['needed', 'ordered', 'collected'], true) ? $_POST['status'] : 'needed';
                $this->db->prepare('UPDATE project_parts SET status = ? WHERE id = ? AND project_id IN (SELECT id FROM projects WHERE user_id = ?)')
                         ->execute([$status, $id, $userId]);
                $this->respond(true, 'Part status updated.');
                return true;
            }
            case 'delete_project_part': {
                $this->db->prepare('DELETE FROM project_parts WHERE id = ? AND project_id IN (SELECT id FROM projects WHERE user_id = ?)')
                         ->execute([$_POST['id'] ?? '', $userId]);
                $this->respond(true, 'Part removed.');
                return true;
            }
        }
        return false;
    }
}
