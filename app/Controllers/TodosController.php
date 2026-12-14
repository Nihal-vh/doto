<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\LearningModel;
use App\Models\ProjectModel;
use App\Models\ReadingModel;
use App\Models\TodoModel;

class TodosController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $userId = (string)$user['id'];
        $today = \getTodayDate();
        $yesterday = \getYesterdayDate();
        $tomorrow = \getTomorrowDate();

        $filter = $_GET['filter'] ?? '';
        $selectedDate = $_GET['date'] ?? $today;
        $isOverdueFilter = ($filter === 'overdue');

        $todoModel = new TodoModel($this->db);
        $todos = $isOverdueFilter
            ? $todoModel->getOverdue($userId, $today)
            : $todoModel->getByDate($userId, $selectedDate);

        $activeProjects = (new ProjectModel($this->db))->getAllSimple($userId, true);

        $totalCount = count($todos);
        $completedCount = 0;
        foreach ($todos as $t) {
            if (!empty($t['completed'])) $completedCount++;
        }
        $completionRate = ($totalCount > 0) ? (int)round(($completedCount / $totalCount) * 100) : 0;

        $this->view('todos/index', [
            'today' => $today,
            'yesterday' => $yesterday,
            'tomorrow' => $tomorrow,
            'filter' => $filter,
            'selectedDate' => $selectedDate,
            'isOverdueFilter' => $isOverdueFilter,
            'todos' => $todos,
            'activeProjects' => $activeProjects,
            'totalCount' => $totalCount,
            'completedCount' => $completedCount,
            'completionRate' => $completionRate,
        ], [
            'activeNav' => 'todos',
            'pageTitle' => $isOverdueFilter ? 'Overdue Tasks' : 'Daily Tasks (' . \formatDate($selectedDate, 'M j') . ')',
        ]);
    }

    public function planTomorrow(): void
    {
        $user = $this->requireAuth();
        $userId = (string)$user['id'];
        $tomorrow = \getTomorrowDate();

        $tomorrowTodos = (new TodoModel($this->db))->getByDate($userId, $tomorrow);
        $projData = (new ProjectModel($this->db))->getActiveWithPendingTasks($userId);
        $candidateLearnings = (new LearningModel($this->db))->getActiveCandidates($userId, 3);
        $candidateReadings = (new ReadingModel($this->db))->getActiveCandidates($userId, 3);

        $this->view('todos/plan-tomorrow', [
            'tomorrow' => $tomorrow,
            'tomorrowTodos' => $tomorrowTodos,
            'activeProjects' => $projData['projects'],
            'projectTasks' => $projData['tasksMap'],
            'candidateLearnings' => $candidateLearnings,
            'candidateReadings' => $candidateReadings,
        ], [
            'activeNav' => 'plan',
            'pageTitle' => 'Plan Tomorrow (' . \formatDate($tomorrow, 'M j') . ')',
        ]);
    }

    public function handleAction(string $action, array $user): bool
    {
        $userId = (string)$user['id'];
        switch ($action) {
            case 'create_todo': {
                $title = trim($_POST['title'] ?? '');
                if ($title === '') $this->respond(false, 'Task title cannot be empty.');
                $targetDate = !empty($_POST['target_date']) ? $_POST['target_date'] : \getTodayDate();
                $priority = in_array($_POST['priority'] ?? '', ['low', 'medium', 'high'], true) ? $_POST['priority'] : 'medium';
                $projectId = !empty($_POST['project_id']) ? $_POST['project_id'] : null;
                $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;
                $newId = (new TodoModel($this->db))->create($userId, $title, $targetDate, $priority, $projectId, $notes);
                $this->respond(true, 'Task created successfully.', ['id' => $newId]);
                return true;
            }
            case 'toggle_todo': {
                $id = $_POST['id'] ?? '';
                $completed = !empty($_POST['completed']) ? 1 : 0;
                $completedAt = $completed ? date('Y-m-d H:i:s') : null;
                $this->db->prepare('UPDATE todos SET completed = ?, completed_at = ? WHERE id = ? AND user_id = ?')
                         ->execute([$completed, $completedAt, $id, $userId]);
                $this->respond(true, 'Task updated.', ['completed' => $completed]);
                return true;
            }
            case 'delete_todo': {
                $id = $_POST['id'] ?? '';
                (new TodoModel($this->db))->delete($id, $userId);
                $this->respond(true, 'Task removed.');
                return true;
            }
            case 'carry_forward_todos': {
                $today = \getTodayDate();
                $stmt = $this->db->prepare('UPDATE todos SET target_date = ? WHERE user_id = ? AND target_date < ? AND completed = 0');
                $stmt->execute([$today, $userId, $today]);
                $count = $stmt->rowCount();
                $this->respond(true, "$count overdue tasks carried forward to today.");
                return true;
            }
            case 'skip_todos': {
                $today = \getTodayDate();
                $stmt = $this->db->prepare('DELETE FROM todos WHERE user_id = ? AND target_date < ? AND completed = 0');
                $stmt->execute([$userId, $today]);
                $count = $stmt->rowCount();
                $this->respond(true, "$count overdue tasks removed.");
                return true;
            }
            case 'bulk_create_plan_todos': {
                $tomorrow = \getTomorrowDate();
                $items = $_POST['plan_items'] ?? [];
                if (!is_array($items) || empty($items)) $this->respond(false, 'No items selected for tomorrow.');
                $stmt = $this->db->prepare('INSERT INTO todos (id, user_id, title, target_date, priority, project_id, notes, completed) VALUES (?, ?, ?, ?, ?, ?, ?, 0)');
                $added = 0;
                foreach ($items as $item) {
                    $title = trim($item['title'] ?? '');
                    if ($title === '') continue;
                    $pId = !empty($item['project_id']) ? $item['project_id'] : null;
                    $priority = !empty($item['priority']) ? $item['priority'] : 'medium';
                    $notes = !empty($item['notes']) ? $item['notes'] : null;
                    $stmt->execute([\Database::uuid(), $userId, $title, $tomorrow, $priority, $pId, $notes]);
                    $added++;
                }
                $this->respond(true, "$added tasks scheduled for tomorrow!");
                return true;
            }
            case 'reschedule_todo_today': {
                $todoId = $_POST['todo_id'] ?? '';
                $this->db->prepare('UPDATE todos SET target_date = ? WHERE id = ? AND user_id = ?')
                         ->execute([\getTodayDate(), $todoId, $userId]);
                $this->respond(true, 'Task rescheduled to today.');
                return true;
            }
        }
        return false;
    }
}
