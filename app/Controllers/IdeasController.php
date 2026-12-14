<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\IdeaModel;

class IdeasController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $catFilter = $_GET['category'] ?? 'all';
        $ideas = (new IdeaModel($this->db))->getFiltered((string)$user['id'], $catFilter);

        $this->view('ideas/index', [
            'catFilter' => $catFilter,
            'ideas' => $ideas,
        ], [
            'activeNav' => 'ideas',
            'pageTitle' => 'Ideas',
        ]);
    }

    public function handleAction(string $action, array $user): bool
    {
        $userId = (string)$user['id'];
        switch ($action) {
            case 'create_idea': {
                $title = trim($_POST['title'] ?? '');
                if ($title === '') $this->respond(false, 'Idea title is required.');
                $content = !empty($_POST['content']) ? trim($_POST['content']) : null;
                $category = in_array($_POST['category'] ?? '', ['app', 'hardware', 'content', 'business', 'life', 'general'], true) ? $_POST['category'] : 'general';
                $stage = in_array($_POST['stage'] ?? '', ['spark', 'exploring', 'ready'], true) ? $_POST['stage'] : 'spark';
                $isPinned = !empty($_POST['is_pinned']) ? 1 : 0;
                $ideaId = \Database::uuid();
                $this->db->prepare('INSERT INTO ideas (id, user_id, title, content, category, stage, is_pinned) VALUES (?, ?, ?, ?, ?, ?, ?)')
                         ->execute([$ideaId, $userId, $title, $content, $category, $stage, $isPinned]);
                $this->respond(true, 'Idea captured!', ['id' => $ideaId]);
                return true;
            }
            case 'update_idea': {
                $id = $_POST['id'] ?? '';
                $title = trim($_POST['title'] ?? '');
                if ($title === '') $this->respond(false, 'Idea title cannot be empty.');
                $content = !empty($_POST['content']) ? trim($_POST['content']) : null;
                $category = in_array($_POST['category'] ?? '', ['app', 'hardware', 'content', 'business', 'life', 'general'], true) ? $_POST['category'] : 'general';
                $stage = in_array($_POST['stage'] ?? '', ['spark', 'exploring', 'ready'], true) ? $_POST['stage'] : 'spark';
                $this->db->prepare('UPDATE ideas SET title = ?, content = ?, category = ?, stage = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                         ->execute([$title, $content, $category, $stage, date('Y-m-d H:i:s'), $id, $userId]);
                $this->respond(true, 'Idea updated.');
                return true;
            }
            case 'toggle_pin_idea': {
                $id = $_POST['id'] ?? '';
                $pinned = !empty($_POST['is_pinned']) ? 1 : 0;
                $this->db->prepare('UPDATE ideas SET is_pinned = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                         ->execute([$pinned, date('Y-m-d H:i:s'), $id, $userId]);
                $this->respond(true, $pinned ? 'Idea pinned.' : 'Idea unpinned.');
                return true;
            }
            case 'delete_idea': {
                $this->db->prepare('DELETE FROM ideas WHERE id = ? AND user_id = ?')->execute([$_POST['id'] ?? '', $userId]);
                $this->respond(true, 'Idea deleted.');
                return true;
            }
            case 'promote_idea': {
                $id = $_POST['id'] ?? '';
                $target = $_POST['target'] ?? 'todo';
                $stmt = $this->db->prepare('SELECT * FROM ideas WHERE id = ? AND user_id = ?');
                $stmt->execute([$id, $userId]);
                $idea = $stmt->fetch();
                if (!$idea) $this->respond(false, 'Idea not found.');
                if ($target === 'project') {
                    $newId = \Database::uuid();
                    $pType = $idea['category'] === 'hardware' ? 'hardware' : 'software';
                    $this->db->prepare('INSERT INTO projects (id, user_id, name, description, priority, category, project_type, status) VALUES (?, ?, ?, ?, "medium", ?, ?, "in_progress")')
                             ->execute([$newId, $userId, $idea['title'], $idea['content'], ucfirst($idea['category']), $pType]);
                    $_POST['redirect_to'] = 'project-detail.php?id=' . urlencode($newId);
                    $this->respond(true, 'Promoted to Project!');
                } elseif ($target === 'goal') {
                    $newId = \Database::uuid();
                    $catMap = ['hardware' => 'hardware', 'life' => 'personal', 'business' => 'career'];
                    $gCat = $catMap[$idea['category']] ?? 'general';
                    $this->db->prepare('INSERT INTO goals (id, user_id, title, description, horizon, category, status) VALUES (?, ?, ?, ?, "short", ?, "active")')
                             ->execute([$newId, $userId, $idea['title'], $idea['content'], $gCat]);
                    $_POST['redirect_to'] = 'goals.php';
                    $this->respond(true, 'Promoted to Short-Shot Goal!');
                } else {
                    $newId = \Database::uuid();
                    $this->db->prepare('INSERT INTO todos (id, user_id, title, notes, target_date, priority, completed) VALUES (?, ?, ?, ?, ?, "medium", 0)')
                             ->execute([$newId, $userId, $idea['title'], $idea['content'], \getTodayDate()]);
                    $_POST['redirect_to'] = 'todos.php';
                    $this->respond(true, 'Added to Today\'s Tasks!');
                }
                return true;
            }
        }
        return false;
    }
}
