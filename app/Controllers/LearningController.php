<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\LearningModel;

class LearningController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $statusFilter = $_GET['status'] ?? 'all';
        $allowedFilters = ['all', 'in_progress', 'not_started', 'completed', 'paused'];
        if (!in_array($statusFilter, $allowedFilters, true)) {
            $statusFilter = 'all';
        }
        $roadmaps = (new LearningModel($this->db))->getAllRoadmaps((string)$user['id'], $statusFilter);

        $this->view('learning/index', [
            'statusFilter' => $statusFilter,
            'roadmaps' => $roadmaps,
        ], [
            'activeNav' => 'learning',
            'pageTitle' => 'Learning Roadmaps',
        ]);
    }

    public function detail(): void
    {
        $user = $this->requireAuth();
        $learningId = $_GET['id'] ?? '';
        if (empty($learningId)) {
            \redirect('learning.php');
        }
        $detail = (new LearningModel($this->db))->getRoadmapDetail($learningId, (string)$user['id']);
        if (!$detail) {
            \setFlash('error', 'Learning roadmap not found.');
            \redirect('learning.php');
        }

        $totalTopics = $detail['totalTopics'];
        $completedTopics = $detail['completedTopics'];
        $totalResources = $detail['totalResources'];
        $completedResources = $detail['completedResources'];
        $currentStepIndex = $detail['currentStepIndex'];
        $topics = $detail['topics'];

        $stepCompletionRate = ($totalTopics > 0) ? (int)round(($completedTopics / $totalTopics) * 100) : 0;
        $resourceCompletionRate = ($totalResources > 0) ? (int)round(($completedResources / $totalResources) * 100) : 0;
        $currentTopic = ($currentStepIndex !== null && isset($topics[$currentStepIndex])) ? $topics[$currentStepIndex] : null;
        $nextOrderDefault = $totalTopics + 1;

        $this->view('learning/detail', [
            'learningId' => $learningId,
            'roadmap' => $detail['roadmap'],
            'topics' => $topics,
            'topicResources' => $detail['topicResources'],
            'totalTopics' => $totalTopics,
            'completedTopics' => $completedTopics,
            'totalResources' => $totalResources,
            'completedResources' => $completedResources,
            'currentStepIndex' => $currentStepIndex,
            'phasesMap' => $detail['phasesMap'],
            'stepCompletionRate' => $stepCompletionRate,
            'resourceCompletionRate' => $resourceCompletionRate,
            'currentTopic' => $currentTopic,
            'nextOrderDefault' => $nextOrderDefault,
        ], [
            'activeNav' => 'learning',
            'pageTitle' => $detail['roadmap']['title'],
        ]);
    }

    public function handleAction(string $action, array $user): bool
    {
        $userId = (string)$user['id'];
        switch ($action) {
            case 'create_learning': {
                $title = trim($_POST['title'] ?? '');
                if (empty($title)) $this->respond(false, 'Roadmap title is required.');
                $description = !empty($_POST['description']) ? trim($_POST['description']) : null;
                $category = !empty($_POST['category']) ? trim($_POST['category']) : null;
                $status = in_array($_POST['status'] ?? '', ['not_started', 'in_progress', 'completed', 'paused', 'archived'], true) ? $_POST['status'] : 'in_progress';
                $lId = \Database::uuid();
                $this->db->prepare('INSERT INTO learning_items (id, user_id, title, description, category, status) VALUES (?, ?, ?, ?, ?, ?)')
                         ->execute([$lId, $userId, $title, $description, $category, $status]);

                $starterStepsRaw = trim($_POST['starter_steps'] ?? '');
                if ($starterStepsRaw !== '') {
                    $lines = preg_split('/\r\n|\r|\n/', $starterStepsRaw) ?: [];
                    $insTopic = $this->db->prepare('INSERT INTO learning_topics (id, learning_id, phase, title, completed, order_index) VALUES (?, ?, ?, ?, 0, ?)');
                    $idx = 1;
                    foreach ($lines as $line) {
                        $line = trim(ltrim($line, "-*0123456789.) \t"));
                        if ($line === '') continue;
                        $stepPhase = null;
                        $stepTitle = $line;
                        if (str_contains($line, '::')) {
                            [$pPart, $tPart] = explode('::', $line, 2);
                            if (trim($pPart) !== '' && trim($tPart) !== '') {
                                $stepPhase = trim($pPart);
                                $stepTitle = trim($tPart);
                            }
                        }
                        $insTopic->execute([\Database::uuid(), $lId, $stepPhase, $stepTitle, $idx++]);
                    }
                }
                $_POST['redirect_to'] = 'learning-detail.php?id=' . urlencode($lId);
                $this->respond(true, 'Learning roadmap created.');
                return true;
            }
            case 'update_learning': {
                $id = $_POST['id'] ?? '';
                $title = trim($_POST['title'] ?? '');
                if (empty($title)) $this->respond(false, 'Title cannot be empty.');
                $description = !empty($_POST['description']) ? trim($_POST['description']) : null;
                $category = array_key_exists('category', $_POST) ? (trim($_POST['category']) ?: null) : null;
                $status = in_array($_POST['status'] ?? '', ['not_started', 'in_progress', 'completed', 'paused', 'archived'], true) ? $_POST['status'] : 'in_progress';
                if (array_key_exists('category', $_POST)) {
                    $this->db->prepare('UPDATE learning_items SET title = ?, description = ?, category = ?, status = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                             ->execute([$title, $description, $category, $status, date('Y-m-d H:i:s'), $id, $userId]);
                } else {
                    $this->db->prepare('UPDATE learning_items SET title = ?, description = ?, status = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                             ->execute([$title, $description, $status, date('Y-m-d H:i:s'), $id, $userId]);
                }
                $this->respond(true, 'Roadmap updated.');
                return true;
            }
            case 'delete_learning': {
                $this->db->prepare('DELETE FROM learning_items WHERE id = ? AND user_id = ?')->execute([$_POST['id'] ?? '', $userId]);
                $_POST['redirect_to'] = 'learning.php';
                $this->respond(true, 'Roadmap deleted.');
                return true;
            }
            case 'create_topic': {
                $learningId = $_POST['learning_id'] ?? '';
                $title = trim($_POST['title'] ?? '');
                if (empty($learningId) || empty($title)) $this->respond(false, 'Topic title is required.');
                $own = $this->db->prepare('SELECT id FROM learning_items WHERE id = ? AND user_id = ? LIMIT 1');
                $own->execute([$learningId, $userId]);
                if (!$own->fetch()) $this->respond(false, 'Learning roadmap not found.');
                $phase = !empty($_POST['phase']) ? trim($_POST['phase']) : null;
                $description = !empty($_POST['description']) ? trim($_POST['description']) : null;
                $keyConcepts = !empty($_POST['key_concepts']) ? trim($_POST['key_concepts']) : null;
                $estimatedTime = !empty($_POST['estimated_time']) ? trim($_POST['estimated_time']) : null;
                $isMilestone = !empty($_POST['is_milestone']) ? 1 : 0;
                if (isset($_POST['order_index']) && $_POST['order_index'] !== '') {
                    $orderIndex = (int)$_POST['order_index'];
                } else {
                    $maxStmt = $this->db->prepare('SELECT COALESCE(MAX(order_index), 0) FROM learning_topics WHERE learning_id = ?');
                    $maxStmt->execute([$learningId]);
                    $orderIndex = ((int)$maxStmt->fetchColumn()) + 1;
                }
                $this->db->prepare('INSERT INTO learning_topics (id, learning_id, phase, title, description, key_concepts, estimated_time, is_milestone, completed, order_index) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?)')
                         ->execute([\Database::uuid(), $learningId, $phase, $title, $description, $keyConcepts, $estimatedTime, $isMilestone, $orderIndex]);
                $this->db->prepare('UPDATE learning_items SET updated_at = ? WHERE id = ? AND user_id = ?')->execute([date('Y-m-d H:i:s'), $learningId, $userId]);
                $this->respond(true, 'Step topic added.');
                return true;
            }
            case 'update_topic': {
                $id = $_POST['id'] ?? '';
                $title = trim($_POST['title'] ?? '');
                if (empty($id) || empty($title)) $this->respond(false, 'Topic title is required.');
                $own = $this->db->prepare('SELECT lt.id, lt.learning_id FROM learning_topics lt INNER JOIN learning_items li ON lt.learning_id = li.id WHERE lt.id = ? AND li.user_id = ? LIMIT 1');
                $own->execute([$id, $userId]);
                $topicRow = $own->fetch();
                if (!$topicRow) $this->respond(false, 'Topic not found.');
                $phase = !empty($_POST['phase']) ? trim($_POST['phase']) : null;
                $description = !empty($_POST['description']) ? trim($_POST['description']) : null;
                $keyConcepts = !empty($_POST['key_concepts']) ? trim($_POST['key_concepts']) : null;
                $estimatedTime = !empty($_POST['estimated_time']) ? trim($_POST['estimated_time']) : null;
                $isMilestone = !empty($_POST['is_milestone']) ? 1 : 0;
                $orderIndex = isset($_POST['order_index']) && $_POST['order_index'] !== '' ? (int)$_POST['order_index'] : 0;
                $this->db->prepare('UPDATE learning_topics SET phase = ?, title = ?, description = ?, key_concepts = ?, estimated_time = ?, is_milestone = ?, order_index = ?, updated_at = ? WHERE id = ?')
                         ->execute([$phase, $title, $description, $keyConcepts, $estimatedTime, $isMilestone, $orderIndex, date('Y-m-d H:i:s'), $id]);
                $this->db->prepare('UPDATE learning_items SET updated_at = ? WHERE id = ? AND user_id = ?')->execute([date('Y-m-d H:i:s'), $topicRow['learning_id'], $userId]);
                $this->respond(true, 'Step topic updated.');
                return true;
            }
            case 'move_topic': {
                $id = $_POST['id'] ?? '';
                $direction = ($_POST['direction'] ?? 'up') === 'down' ? 'down' : 'up';
                $own = $this->db->prepare('SELECT lt.id, lt.learning_id FROM learning_topics lt INNER JOIN learning_items li ON lt.learning_id = li.id WHERE lt.id = ? AND li.user_id = ? LIMIT 1');
                $own->execute([$id, $userId]);
                $topicRow = $own->fetch();
                if (!$topicRow) $this->respond(false, 'Topic not found.');
                $allStmt = $this->db->prepare('SELECT id FROM learning_topics WHERE learning_id = ? ORDER BY order_index ASC, created_at ASC');
                $allStmt->execute([$topicRow['learning_id']]);
                $ids = $allStmt->fetchAll(\PDO::FETCH_COLUMN);
                $pos = array_search($id, $ids, true);
                if ($pos !== false) {
                    $swapWith = $direction === 'up' ? $pos - 1 : $pos + 1;
                    if ($swapWith >= 0 && $swapWith < count($ids)) {
                        $tmp = $ids[$pos];
                        $ids[$pos] = $ids[$swapWith];
                        $ids[$swapWith] = $tmp;
                        $upd = $this->db->prepare('UPDATE learning_topics SET order_index = ?, updated_at = ? WHERE id = ?');
                        $tsNow = date('Y-m-d H:i:s');
                        foreach ($ids as $idx => $tidItem) {
                            $upd->execute([$idx + 1, $tsNow, $tidItem]);
                        }
                        $this->db->prepare('UPDATE learning_items SET updated_at = ? WHERE id = ?')->execute([$tsNow, $topicRow['learning_id']]);
                    }
                }
                $this->respond(true, 'Roadmap order updated.');
                return true;
            }
            case 'delete_topic': {
                $id = $_POST['id'] ?? '';
                $own = $this->db->prepare('SELECT lt.id, lt.learning_id FROM learning_topics lt INNER JOIN learning_items li ON lt.learning_id = li.id WHERE lt.id = ? AND li.user_id = ? LIMIT 1');
                $own->execute([$id, $userId]);
                $topicRow = $own->fetch();
                if (!$topicRow) $this->respond(false, 'Topic not found.');
                $this->db->prepare('DELETE FROM learning_topics WHERE id = ?')->execute([$id]);
                $this->db->prepare('UPDATE learning_items SET updated_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $topicRow['learning_id']]);
                $this->respond(true, 'Topic deleted.');
                return true;
            }
            case 'toggle_topic': {
                $id = $_POST['id'] ?? '';
                $completed = !empty($_POST['completed']) ? 1 : 0;
                $completedAt = $completed ? date('Y-m-d H:i:s') : null;
                $this->db->prepare('UPDATE learning_topics SET completed = ?, completed_at = ?, updated_at = ? WHERE id = ? AND learning_id IN (SELECT id FROM learning_items WHERE user_id = ?)')
                         ->execute([$completed, $completedAt, date('Y-m-d H:i:s'), $id, $userId]);
                $this->respond(true, 'Topic updated.');
                return true;
            }
            case 'create_resource': {
                $topicId = $_POST['topic_id'] ?? '';
                $title = trim($_POST['title'] ?? '');
                if (empty($topicId) || empty($title)) $this->respond(false, 'Resource title is required.');
                $own = $this->db->prepare('SELECT lt.id, lt.learning_id FROM learning_topics lt INNER JOIN learning_items li ON lt.learning_id = li.id WHERE lt.id = ? AND li.user_id = ? LIMIT 1');
                $own->execute([$topicId, $userId]);
                $topicRow = $own->fetch();
                if (!$topicRow) $this->respond(false, 'Topic not found.');
                $type = in_array($_POST['type'] ?? '', ['video', 'article', 'book', 'course', 'documentation', 'project'], true) ? $_POST['type'] : 'video';
                $url = !empty($_POST['url']) ? trim($_POST['url']) : null;
                $maxStmt = $this->db->prepare('SELECT COALESCE(MAX(order_index), 0) FROM learning_resources WHERE topic_id = ?');
                $maxStmt->execute([$topicId]);
                $orderIndex = ((int)$maxStmt->fetchColumn()) + 1;
                $this->db->prepare('INSERT INTO learning_resources (id, topic_id, title, type, url, completed, order_index) VALUES (?, ?, ?, ?, ?, 0, ?)')
                         ->execute([\Database::uuid(), $topicId, $title, $type, $url, $orderIndex]);
                $this->db->prepare('UPDATE learning_items SET updated_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $topicRow['learning_id']]);
                $this->respond(true, 'Resource added.');
                return true;
            }
            case 'update_resource_progress': {
                $id = $_POST['id'] ?? '';
                $timestamp = !empty($_POST['last_timestamp_seconds']) ? max(0, (int)$_POST['last_timestamp_seconds']) : 0;
                $completed = !empty($_POST['completed']) ? 1 : 0;
                $this->db->prepare('UPDATE learning_resources SET last_timestamp_seconds = ?, completed = ?, updated_at = ? WHERE id = ? AND topic_id IN (SELECT t.id FROM learning_topics t INNER JOIN learning_items l ON t.learning_id = l.id WHERE l.user_id = ?)')
                         ->execute([$timestamp, $completed, date('Y-m-d H:i:s'), $id, $userId]);
                $this->respond(true, 'Resource progress saved.');
                return true;
            }
            case 'delete_resource': {
                $this->db->prepare('DELETE FROM learning_resources WHERE id = ? AND topic_id IN (SELECT t.id FROM learning_topics t INNER JOIN learning_items l ON t.learning_id = l.id WHERE l.user_id = ?)')
                         ->execute([$_POST['id'] ?? '', $userId]);
                $this->respond(true, 'Resource deleted.');
                return true;
            }
        }
        return false;
    }
}
