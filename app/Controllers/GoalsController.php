<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\GoalModel;
use App\Models\ProjectModel;

class GoalsController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $userId = (string)$user['id'];
        $filter = $_GET['filter'] ?? 'all';
        $data = (new GoalModel($this->db))->getFilteredWithItems($userId, $filter);
        $userProjects = (new ProjectModel($this->db))->getAllSimple($userId, false);

        $this->view('goals/index', [
            'filter' => $filter,
            'goals' => $data['goals'],
            'goalItemsMap' => $data['goalItemsMap'],
            'counts' => $data['counts'],
            'userProjects' => $userProjects,
        ], [
            'activeNav' => 'goals',
            'pageTitle' => 'Goals',
        ]);
    }

    public function handleAction(string $action, array $user): bool
    {
        $userId = (string)$user['id'];
        switch ($action) {
            case 'create_goal': {
                $title = trim($_POST['title'] ?? '');
                if ($title === '') $this->respond(false, 'Goal title is required.');
                $horizon = ($_POST['horizon'] ?? 'short') === 'long' ? 'long' : 'short';
                $category = in_array($_POST['category'] ?? '', ['health', 'hardware', 'career', 'finance', 'learning', 'personal', 'general'], true) ? $_POST['category'] : 'general';
                $description = !empty($_POST['description']) ? trim($_POST['description']) : null;
                $projectId = !empty($_POST['project_id']) ? $_POST['project_id'] : null;
                $startVal = isset($_POST['start_value']) && $_POST['start_value'] !== '' ? (float)$_POST['start_value'] : null;
                $currentVal = isset($_POST['current_value']) && $_POST['current_value'] !== '' ? (float)$_POST['current_value'] : $startVal;
                $targetVal = isset($_POST['target_value']) && $_POST['target_value'] !== '' ? (float)$_POST['target_value'] : null;
                $unit = !empty($_POST['unit']) ? trim($_POST['unit']) : null;
                $targetDate = !empty($_POST['target_date']) ? $_POST['target_date'] : null;
                $gId = \Database::uuid();
                $this->db->prepare('INSERT INTO goals (id, user_id, project_id, title, description, horizon, category, status, start_value, current_value, target_value, unit, target_date) VALUES (?, ?, ?, ?, ?, ?, ?, "active", ?, ?, ?, ?, ?)')
                         ->execute([$gId, $userId, $projectId, $title, $description, $horizon, $category, $startVal, $currentVal, $targetVal, $unit, $targetDate]);
                $this->respond(true, 'Goal created.', ['id' => $gId]);
                return true;
            }
            case 'update_goal': {
                $id = trim($_POST['id'] ?? '');
                $stmt = $this->db->prepare('SELECT * FROM goals WHERE id = ? AND user_id = ? LIMIT 1');
                $stmt->execute([$id, $userId]);
                $existing = $stmt->fetch();
                if (!$existing) $this->respond(false, 'Goal not found.');
                $title = trim($_POST['title'] ?? '');
                if ($title === '') $this->respond(false, 'Goal title is required.');
                $horizon = ($_POST['horizon'] ?? $existing['horizon']) === 'long' ? 'long' : 'short';
                $category = in_array($_POST['category'] ?? '', ['health', 'hardware', 'career', 'finance', 'learning', 'personal', 'general'], true) ? $_POST['category'] : $existing['category'];
                $status = in_array($_POST['status'] ?? '', ['active', 'achieved', 'paused'], true) ? $_POST['status'] : $existing['status'];
                $description = array_key_exists('description', $_POST) ? (trim((string)$_POST['description']) ?: null) : $existing['description'];
                $projectId = array_key_exists('project_id', $_POST) ? (!empty($_POST['project_id']) ? trim((string)$_POST['project_id']) : null) : $existing['project_id'];
                if ($projectId !== null) {
                    $pChk = $this->db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                    $pChk->execute([$projectId, $userId]);
                    if (!$pChk->fetch()) $projectId = null;
                }
                $startVal = isset($_POST['start_value']) && $_POST['start_value'] !== '' ? (float)$_POST['start_value'] : null;
                $currentVal = isset($_POST['current_value']) && $_POST['current_value'] !== '' ? (float)$_POST['current_value'] : null;
                $targetVal = isset($_POST['target_value']) && $_POST['target_value'] !== '' ? (float)$_POST['target_value'] : null;
                $unit = !empty($_POST['unit']) ? trim((string)$_POST['unit']) : null;
                $targetDate = !empty($_POST['target_date']) ? trim((string)$_POST['target_date']) : null;
                $this->db->prepare('UPDATE goals SET title = ?, description = ?, horizon = ?, category = ?, status = ?, project_id = ?, start_value = ?, current_value = ?, target_value = ?, unit = ?, target_date = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                         ->execute([$title, $description, $horizon, $category, $status, $projectId, $startVal, $currentVal, $targetVal, $unit, $targetDate, date('Y-m-d H:i:s'), $id, $userId]);
                $this->respond(true, 'Goal updated.');
                return true;
            }
            case 'update_goal_progress': {
                $id = $_POST['id'] ?? '';
                $stmt = $this->db->prepare('SELECT * FROM goals WHERE id = ? AND user_id = ?');
                $stmt->execute([$id, $userId]);
                $goal = $stmt->fetch();
                if (!$goal) $this->respond(false, 'Goal not found.');
                $currentVal = isset($_POST['current_value']) && $_POST['current_value'] !== '' ? (float)$_POST['current_value'] : $goal['current_value'];
                $status = $goal['status'];
                if ($goal['target_value'] !== null && $currentVal !== null) {
                    $start = $goal['start_value'] !== null ? (float)$goal['start_value'] : 0.0;
                    $target = (float)$goal['target_value'];
                    if (($target >= $start && $currentVal >= $target) || ($target < $start && $currentVal <= $target)) {
                        $status = 'achieved';
                    }
                }
                $this->db->prepare('UPDATE goals SET current_value = ?, status = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                         ->execute([$currentVal, $status, date('Y-m-d H:i:s'), $id, $userId]);
                $this->respond(true, $status === 'achieved' ? 'Goal target reached!' : 'Goal progress updated.');
                return true;
            }
            case 'toggle_goal_status': {
                $id = $_POST['id'] ?? '';
                $status = in_array($_POST['status'] ?? '', ['active', 'achieved', 'paused'], true) ? $_POST['status'] : 'achieved';
                $this->db->prepare('UPDATE goals SET status = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                         ->execute([$status, date('Y-m-d H:i:s'), $id, $userId]);
                $this->respond(true, 'Goal status updated.');
                return true;
            }
            case 'delete_goal': {
                $this->db->prepare('DELETE FROM goals WHERE id = ? AND user_id = ?')->execute([$_POST['id'] ?? '', $userId]);
                $this->respond(true, 'Goal removed.');
                return true;
            }
            case 'create_goal_item': {
                $goalId = $_POST['goal_id'] ?? '';
                $title = trim($_POST['title'] ?? '');
                if (empty($goalId) || $title === '') $this->respond(false, 'Step/part name is required.');
                $chk = $this->db->prepare('SELECT id FROM goals WHERE id = ? AND user_id = ?');
                $chk->execute([$goalId, $userId]);
                if (!$chk->fetch()) $this->respond(false, 'Invalid goal.');
                $itemType = ($_POST['item_type'] ?? 'step') === 'part' ? 'part' : 'step';
                $qty = max(1, (int)($_POST['quantity'] ?? 1));
                $this->db->prepare('INSERT INTO goal_items (id, goal_id, title, item_type, quantity, completed) VALUES (?, ?, ?, ?, ?, 0)')
                         ->execute([\Database::uuid(), $goalId, $title, $itemType, $qty]);
                $this->respond(true, $itemType === 'part' ? 'Part added to goal.' : 'Step added to goal.');
                return true;
            }
            case 'toggle_goal_item': {
                $id = $_POST['id'] ?? '';
                $completed = !empty($_POST['completed']) ? 1 : 0;
                $this->db->prepare('UPDATE goal_items SET completed = ? WHERE id = ? AND goal_id IN (SELECT id FROM goals WHERE user_id = ?)')
                         ->execute([$completed, $id, $userId]);
                $this->respond(true, 'Item updated.');
                return true;
            }
            case 'delete_goal_item': {
                $this->db->prepare('DELETE FROM goal_items WHERE id = ? AND goal_id IN (SELECT id FROM goals WHERE user_id = ?)')
                         ->execute([$_POST['id'] ?? '', $userId]);
                $this->respond(true, 'Item removed.');
                return true;
            }
        }
        return false;
    }
}
