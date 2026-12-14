<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/push_service.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$isAjax = (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) 
          || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');

$redirectTo = $_POST['redirect_to'] ?? $_SERVER['HTTP_REFERER'] ?? 'index.php';

// Helper for responses
function respond(bool $success, string $message, array $extra = []): void
{
    global $isAjax, $redirectTo;
    if ($isAjax) {
        jsonResponse(array_merge(['success' => $success, 'message' => $message, 'redirect' => $redirectTo], $extra), $success ? 200 : 400);
    }
    setFlash($success ? 'success' : 'error', $message);
    redirect($redirectTo);
}

// -----------------------------------------------------------------------------
// Public Actions (No Auth Required)
// -----------------------------------------------------------------------------

if ($action === 'login') {
    if (!verifyCsrf()) {
        respond(false, 'Invalid session or CSRF token. Please refresh and try again.');
    }
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    if (loginUser($email, $password)) {
        setFlash('success', 'Welcome back!');
        $target = $_POST['redirect'] ?? 'index.php';
        redirect($target);
    } else {
        respond(false, 'Invalid email or password.');
    }
}

if ($action === 'register') {
    if (!verifyCsrf()) {
        respond(false, 'Invalid session or CSRF token. Please refresh and try again.');
    }
    $name = $_POST['name'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $res = registerUser($name, $email, $password);
    if ($res['success']) {
        setFlash('success', 'Account created! Welcome to DOTO.');
        redirect('index.php');
    } else {
        respond(false, $res['message']);
    }
}

if ($action === 'logout') {
    logoutUser();
    redirect('login.php');
}

if ($action === 'csrf_token') {
    jsonResponse(['success' => true, 'csrf_token' => csrfToken()]);
}

// -----------------------------------------------------------------------------
// Authenticated Actions
// -----------------------------------------------------------------------------

$user = requireAuth();
$userId = $user['id'];
$db = Database::getInstance();

if (!verifyCsrf() && $_SERVER['REQUEST_METHOD'] === 'POST') {
    respond(false, 'Invalid security token. Please refresh and try again.');
}

try {
    switch ($action) {
        // --- TODOS / DAILY TASKS ---
        case 'create_todo': {
            $title = trim($_POST['title'] ?? '');
            if ($title === '') {
                respond(false, 'Task title cannot be empty.');
            }
            $targetDate = !empty($_POST['target_date']) ? $_POST['target_date'] : getTodayDate();
            $priority = in_array($_POST['priority'] ?? '', ['low', 'medium', 'high'], true) ? $_POST['priority'] : 'medium';
            $projectId = !empty($_POST['project_id']) ? $_POST['project_id'] : null;
            $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;

            $stmt = $db->prepare('INSERT INTO todos (id, user_id, title, target_date, priority, project_id, notes, completed) VALUES (?, ?, ?, ?, ?, ?, ?, 0)');
            $newId = Database::uuid();
            $stmt->execute([$newId, $userId, $title, $targetDate, $priority, $projectId, $notes]);

            respond(true, 'Task created successfully.', ['id' => $newId]);
            break;
        }

        case 'toggle_todo': {
            $id = $_POST['id'] ?? '';
            $completed = !empty($_POST['completed']) ? 1 : 0;
            $completedAt = $completed ? date('Y-m-d H:i:s') : null;

            $stmt = $db->prepare('UPDATE todos SET completed = ?, completed_at = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$completed, $completedAt, $id, $userId]);

            respond(true, 'Task updated.', ['completed' => $completed]);
            break;
        }

        case 'delete_todo': {
            $id = $_POST['id'] ?? '';
            $stmt = $db->prepare('DELETE FROM todos WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            respond(true, 'Task removed.');
            break;
        }

        case 'carry_forward_todos': {
            $today = getTodayDate();
            $stmt = $db->prepare('UPDATE todos SET target_date = ? WHERE user_id = ? AND target_date < ? AND completed = 0');
            $stmt->execute([$today, $userId, $today]);
            $count = $stmt->rowCount();
            respond(true, "$count overdue tasks carried forward to today.");
            break;
        }

        case 'skip_todos': {
            $today = getTodayDate();
            $stmt = $db->prepare('DELETE FROM todos WHERE user_id = ? AND target_date < ? AND completed = 0');
            $stmt->execute([$userId, $today]);
            $count = $stmt->rowCount();
            respond(true, "$count overdue tasks removed.");
            break;
        }

        case 'bulk_create_plan_todos': {
            $tomorrow = getTomorrowDate();
            $items = $_POST['plan_items'] ?? [];
            if (!is_array($items) || empty($items)) {
                respond(false, 'No items selected for tomorrow.');
            }
            $stmt = $db->prepare('INSERT INTO todos (id, user_id, title, target_date, priority, project_id, notes, completed) VALUES (?, ?, ?, ?, ?, ?, ?, 0)');
            $added = 0;
            foreach ($items as $item) {
                $title = trim($item['title'] ?? '');
                if ($title === '') continue;
                $pId = !empty($item['project_id']) ? $item['project_id'] : null;
                $priority = !empty($item['priority']) ? $item['priority'] : 'medium';
                $notes = !empty($item['notes']) ? $item['notes'] : null;
                $stmt->execute([Database::uuid(), $userId, $title, $tomorrow, $priority, $pId, $notes]);
                $added++;
            }
            respond(true, "$added tasks scheduled for tomorrow!");
            break;
        }

        // --- PROJECTS ---
        case 'create_project': {
            $name = trim($_POST['name'] ?? '');
            if ($name === '') {
                respond(false, 'Project name is required.');
            }
            $description = !empty($_POST['description']) ? trim($_POST['description']) : null;
            $priority = in_array($_POST['priority'] ?? '', ['low', 'medium', 'high'], true) ? $_POST['priority'] : 'medium';
            $category = !empty($_POST['category']) ? trim($_POST['category']) : null;
            $projectType = in_array($_POST['project_type'] ?? '', ['software', 'hardware', 'research', 'other'], true) ? $_POST['project_type'] : 'software';
            $projectScope = in_array($_POST['project_scope'] ?? '', ['personal', 'freelance', 'company'], true) ? $_POST['project_scope'] : 'personal';
            $clientName = !empty($_POST['client_name']) ? trim($_POST['client_name']) : null;
            $resumeNextAction = !empty($_POST['resume_next_action']) ? trim($_POST['resume_next_action']) : null;

            $newId = Database::uuid();
            $stmt = $db->prepare('INSERT INTO projects (id, user_id, name, description, priority, category, project_type, project_scope, client_name, status, resume_next_action) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "in_progress", ?)');
            $stmt->execute([$newId, $userId, $name, $description, $priority, $category, $projectType, $projectScope, $clientName, $resumeNextAction]);

            $redirectTo = "project-detail.php?id=" . urlencode($newId);
            respond(true, 'Project created successfully.', ['id' => $newId]);
            break;
        }

        case 'update_project': {
            $id = $_POST['id'] ?? '';
            $name = trim($_POST['name'] ?? '');
            if ($name === '') {
                respond(false, 'Project name cannot be empty.');
            }
            $description = !empty($_POST['description']) ? trim($_POST['description']) : null;
            $status = in_array($_POST['status'] ?? '', ['not_started', 'in_progress', 'completed', 'on_hold', 'archived'], true) ? $_POST['status'] : 'in_progress';
            $priority = in_array($_POST['priority'] ?? '', ['low', 'medium', 'high'], true) ? $_POST['priority'] : 'medium';
            $category = !empty($_POST['category']) ? trim($_POST['category']) : null;
            $projectType = in_array($_POST['project_type'] ?? '', ['software', 'hardware', 'research', 'other'], true) ? $_POST['project_type'] : 'software';
            $projectScope = in_array($_POST['project_scope'] ?? '', ['personal', 'freelance', 'company'], true) ? $_POST['project_scope'] : 'personal';
            $clientName = !empty($_POST['client_name']) ? trim($_POST['client_name']) : null;
            $resumeNextAction = !empty($_POST['resume_next_action']) ? trim($_POST['resume_next_action']) : null;
            $continuityNotes = !empty($_POST['continuity_notes']) ? trim($_POST['continuity_notes']) : null;

            $stmt = $db->prepare('UPDATE projects SET name = ?, description = ?, status = ?, priority = ?, category = ?, project_type = ?, project_scope = ?, client_name = ?, resume_next_action = ?, continuity_notes = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$name, $description, $status, $priority, $category, $projectType, $projectScope, $clientName, $resumeNextAction, $continuityNotes, $id, $userId]);

            respond(true, 'Project updated.');
            break;
        }

        case 'delete_project': {
            $id = $_POST['id'] ?? '';
            $stmt = $db->prepare('DELETE FROM projects WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            $redirectTo = 'projects.php';
            respond(true, 'Project deleted.');
            break;
        }

        case 'update_project_status': {
            $id = $_POST['id'] ?? '';
            $status = in_array($_POST['status'] ?? '', ['not_started', 'in_progress', 'completed', 'on_hold', 'archived'], true) ? $_POST['status'] : 'in_progress';
            $stmt = $db->prepare('UPDATE projects SET status = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$status, $id, $userId]);
            respond(true, 'Status updated.');
            break;
        }

        // --- SESSIONS ---
        case 'log_session': {
            $projectId = !empty($_POST['project_id']) ? $_POST['project_id'] : ($_POST['select_project_id'] ?? '');
            $summary = trim($_POST['summary'] ?? '');
            if (empty($projectId) || empty($summary)) {
                respond(false, 'Project and session summary are required.');
            }
            $nextAction = !empty($_POST['next_action']) ? trim($_POST['next_action']) : null;
            $nextSessionNotes = !empty($_POST['next_session_notes']) ? trim($_POST['next_session_notes']) : null;
            $durationMinutes = !empty($_POST['duration_minutes']) ? (int)$_POST['duration_minutes'] : null;

            // Verify project belongs to user
            $pCheck = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ?');
            $pCheck->execute([$projectId, $userId]);
            if (!$pCheck->fetch()) {
                respond(false, 'Invalid project.');
            }

            // Insert session
            $sessId = Database::uuid();
            $stmt = $db->prepare('INSERT INTO project_sessions (id, project_id, user_id, summary, next_action, next_session_notes, duration_minutes) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$sessId, $projectId, $userId, $summary, $nextAction, $nextSessionNotes, $durationMinutes]);

            // Update project next action and last worked on
            $pUpdate = $db->prepare('UPDATE projects SET resume_next_action = ?, continuity_notes = ?, last_worked_on = ? WHERE id = ? AND user_id = ?');
            $pUpdate->execute([$nextAction, $nextSessionNotes, date('Y-m-d H:i:s'), $projectId, $userId]);

            respond(true, 'Work session logged successfully!');
            break;
        }

        // --- MILESTONES & TASKS ---
        case 'create_milestone': {
            $projectId = $_POST['project_id'] ?? '';
            $title = trim($_POST['title'] ?? '');
            if (empty($projectId) || empty($title)) {
                respond(false, 'Milestone title is required.');
            }
            $description = !empty($_POST['description']) ? trim($_POST['description']) : null;
            $targetDate = !empty($_POST['target_date']) ? $_POST['target_date'] : null;

            $mId = Database::uuid();
            $stmt = $db->prepare('INSERT INTO milestones (id, project_id, title, description, target_date, status) VALUES (?, ?, ?, ?, ?, "pending")');
            $stmt->execute([$mId, $projectId, $title, $description, $targetDate]);

            respond(true, 'Milestone created.');
            break;
        }

        case 'delete_milestone': {
            $id = $_POST['id'] ?? '';
            $stmt = $db->prepare('DELETE FROM milestones WHERE id = ? AND project_id IN (SELECT id FROM projects WHERE user_id = ?)');
            $stmt->execute([$id, $userId]);
            respond(true, 'Milestone deleted.');
            break;
        }

        case 'create_task': {
            $milestoneId = $_POST['milestone_id'] ?? '';
            $title = trim($_POST['title'] ?? '');
            if (empty($milestoneId) || empty($title)) {
                respond(false, 'Task title is required.');
            }
            $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;

            $taskId = Database::uuid();
            $stmt = $db->prepare('INSERT INTO tasks (id, milestone_id, title, notes, completed) VALUES (?, ?, ?, ?, 0)');
            $stmt->execute([$taskId, $milestoneId, $title, $notes]);

            respond(true, 'Task added.');
            break;
        }

        case 'toggle_task': {
            $id = $_POST['id'] ?? '';
            $completed = !empty($_POST['completed']) ? 1 : 0;
            $completedAt = $completed ? date('Y-m-d H:i:s') : null;

            $stmt = $db->prepare('UPDATE tasks SET completed = ?, completed_at = ? WHERE id = ? AND milestone_id IN (SELECT m.id FROM milestones m INNER JOIN projects p ON m.project_id = p.id WHERE p.user_id = ?)');
            $stmt->execute([$completed, $completedAt, $id, $userId]);

            respond(true, 'Task status updated.', ['completed' => $completed]);
            break;
        }

        case 'delete_task': {
            $id = $_POST['id'] ?? '';
            $stmt = $db->prepare('DELETE FROM tasks WHERE id = ? AND milestone_id IN (SELECT m.id FROM milestones m INNER JOIN projects p ON m.project_id = p.id WHERE p.user_id = ?)');
            $stmt->execute([$id, $userId]);
            respond(true, 'Task removed.');
            break;
        }

        // --- LEARNING ROADMAPS ---
        case 'create_learning': {
            $title = trim($_POST['title'] ?? '');
            if (empty($title)) {
                respond(false, 'Roadmap title is required.');
            }
            $description = !empty($_POST['description']) ? trim($_POST['description']) : null;
            $category = !empty($_POST['category']) ? trim($_POST['category']) : null;
            $status = in_array($_POST['status'] ?? '', ['not_started', 'in_progress', 'completed', 'paused', 'archived'], true) ? $_POST['status'] : 'in_progress';

            $lId = Database::uuid();
            $stmt = $db->prepare('INSERT INTO learning_items (id, user_id, title, description, category, status) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->execute([$lId, $userId, $title, $description, $category, $status]);

            // Optional quick multi-line starter steps ("Phase :: Topic" or plain "Topic title")
            $starterStepsRaw = trim($_POST['starter_steps'] ?? '');
            if ($starterStepsRaw !== '') {
                $lines = preg_split('/\r\n|\r|\n/', $starterStepsRaw) ?: [];
                $insTopic = $db->prepare('INSERT INTO learning_topics (id, learning_id, phase, title, completed, order_index) VALUES (?, ?, ?, ?, 0, ?)');
                $idx = 1;
                foreach ($lines as $line) {
                    $line = trim(ltrim($line, "-*0123456789.) \t"));
                    if ($line === '') {
                        continue;
                    }
                    $stepPhase = null;
                    $stepTitle = $line;
                    if (str_contains($line, '::')) {
                        [$pPart, $tPart] = explode('::', $line, 2);
                        if (trim($pPart) !== '' && trim($tPart) !== '') {
                            $stepPhase = trim($pPart);
                            $stepTitle = trim($tPart);
                        }
                    }
                    $insTopic->execute([Database::uuid(), $lId, $stepPhase, $stepTitle, $idx++]);
                }
            }

            $redirectTo = "learning-detail.php?id=" . urlencode($lId);
            respond(true, 'Learning roadmap created.');
            break;
        }

        case 'update_learning': {
            $id = $_POST['id'] ?? '';
            $title = trim($_POST['title'] ?? '');
            if (empty($title)) {
                respond(false, 'Title cannot be empty.');
            }
            $description = !empty($_POST['description']) ? trim($_POST['description']) : null;
            $category = array_key_exists('category', $_POST) ? (trim($_POST['category']) ?: null) : null;
            $status = in_array($_POST['status'] ?? '', ['not_started', 'in_progress', 'completed', 'paused', 'archived'], true) ? $_POST['status'] : 'in_progress';

            if (array_key_exists('category', $_POST)) {
                $stmt = $db->prepare('UPDATE learning_items SET title = ?, description = ?, category = ?, status = ?, updated_at = ? WHERE id = ? AND user_id = ?');
                $stmt->execute([$title, $description, $category, $status, date('Y-m-d H:i:s'), $id, $userId]);
            } else {
                $stmt = $db->prepare('UPDATE learning_items SET title = ?, description = ?, status = ?, updated_at = ? WHERE id = ? AND user_id = ?');
                $stmt->execute([$title, $description, $status, date('Y-m-d H:i:s'), $id, $userId]);
            }
            respond(true, 'Roadmap updated.');
            break;
        }

        case 'delete_learning': {
            $id = $_POST['id'] ?? '';
            $stmt = $db->prepare('DELETE FROM learning_items WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            $redirectTo = 'learning.php';
            respond(true, 'Roadmap deleted.');
            break;
        }

        case 'create_topic': {
            $learningId = $_POST['learning_id'] ?? '';
            $title = trim($_POST['title'] ?? '');
            if (empty($learningId) || empty($title)) {
                respond(false, 'Topic title is required.');
            }
            $own = $db->prepare('SELECT id FROM learning_items WHERE id = ? AND user_id = ? LIMIT 1');
            $own->execute([$learningId, $userId]);
            if (!$own->fetch()) {
                respond(false, 'Learning roadmap not found.');
            }

            $phase = !empty($_POST['phase']) ? trim($_POST['phase']) : null;
            $description = !empty($_POST['description']) ? trim($_POST['description']) : null;
            $keyConcepts = !empty($_POST['key_concepts']) ? trim($_POST['key_concepts']) : null;
            $estimatedTime = !empty($_POST['estimated_time']) ? trim($_POST['estimated_time']) : null;
            $isMilestone = !empty($_POST['is_milestone']) ? 1 : 0;

            if (isset($_POST['order_index']) && $_POST['order_index'] !== '') {
                $orderIndex = (int)$_POST['order_index'];
            } else {
                $maxStmt = $db->prepare('SELECT COALESCE(MAX(order_index), 0) FROM learning_topics WHERE learning_id = ?');
                $maxStmt->execute([$learningId]);
                $orderIndex = ((int)$maxStmt->fetchColumn()) + 1;
            }

            $tId = Database::uuid();
            $stmt = $db->prepare('INSERT INTO learning_topics (id, learning_id, phase, title, description, key_concepts, estimated_time, is_milestone, completed, order_index) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?)');
            $stmt->execute([$tId, $learningId, $phase, $title, $description, $keyConcepts, $estimatedTime, $isMilestone, $orderIndex]);
            $db->prepare('UPDATE learning_items SET updated_at = ? WHERE id = ? AND user_id = ?')->execute([date('Y-m-d H:i:s'), $learningId, $userId]);

            respond(true, 'Step topic added.');
            break;
        }

        case 'update_topic': {
            $id = $_POST['id'] ?? '';
            $title = trim($_POST['title'] ?? '');
            if (empty($id) || empty($title)) {
                respond(false, 'Topic title is required.');
            }
            $own = $db->prepare('SELECT lt.id, lt.learning_id FROM learning_topics lt INNER JOIN learning_items li ON lt.learning_id = li.id WHERE lt.id = ? AND li.user_id = ? LIMIT 1');
            $own->execute([$id, $userId]);
            $topicRow = $own->fetch();
            if (!$topicRow) {
                respond(false, 'Topic not found.');
            }

            $phase = !empty($_POST['phase']) ? trim($_POST['phase']) : null;
            $description = !empty($_POST['description']) ? trim($_POST['description']) : null;
            $keyConcepts = !empty($_POST['key_concepts']) ? trim($_POST['key_concepts']) : null;
            $estimatedTime = !empty($_POST['estimated_time']) ? trim($_POST['estimated_time']) : null;
            $isMilestone = !empty($_POST['is_milestone']) ? 1 : 0;
            $orderIndex = isset($_POST['order_index']) && $_POST['order_index'] !== '' ? (int)$_POST['order_index'] : 0;

            $stmt = $db->prepare('UPDATE learning_topics SET phase = ?, title = ?, description = ?, key_concepts = ?, estimated_time = ?, is_milestone = ?, order_index = ?, updated_at = ? WHERE id = ?');
            $stmt->execute([$phase, $title, $description, $keyConcepts, $estimatedTime, $isMilestone, $orderIndex, date('Y-m-d H:i:s'), $id]);
            $db->prepare('UPDATE learning_items SET updated_at = ? WHERE id = ? AND user_id = ?')->execute([date('Y-m-d H:i:s'), $topicRow['learning_id'], $userId]);

            respond(true, 'Step topic updated.');
            break;
        }

        case 'move_topic': {
            $id = $_POST['id'] ?? '';
            $direction = ($_POST['direction'] ?? 'up') === 'down' ? 'down' : 'up';
            $own = $db->prepare('SELECT lt.id, lt.learning_id FROM learning_topics lt INNER JOIN learning_items li ON lt.learning_id = li.id WHERE lt.id = ? AND li.user_id = ? LIMIT 1');
            $own->execute([$id, $userId]);
            $topicRow = $own->fetch();
            if (!$topicRow) {
                respond(false, 'Topic not found.');
            }

            $allStmt = $db->prepare('SELECT id FROM learning_topics WHERE learning_id = ? ORDER BY order_index ASC, created_at ASC');
            $allStmt->execute([$topicRow['learning_id']]);
            $ids = $allStmt->fetchAll(PDO::FETCH_COLUMN);

            $pos = array_search($id, $ids, true);
            if ($pos !== false) {
                $swapWith = $direction === 'up' ? $pos - 1 : $pos + 1;
                if ($swapWith >= 0 && $swapWith < count($ids)) {
                    $tmp = $ids[$pos];
                    $ids[$pos] = $ids[$swapWith];
                    $ids[$swapWith] = $tmp;
                    $upd = $db->prepare('UPDATE learning_topics SET order_index = ?, updated_at = ? WHERE id = ?');
                    $tsNow = date('Y-m-d H:i:s');
                    foreach ($ids as $idx => $tidItem) {
                        $upd->execute([$idx + 1, $tsNow, $tidItem]);
                    }
                    $db->prepare('UPDATE learning_items SET updated_at = ? WHERE id = ?')->execute([$tsNow, $topicRow['learning_id']]);
                }
            }
            respond(true, 'Roadmap order updated.');
            break;
        }

        case 'delete_topic': {
            $id = $_POST['id'] ?? '';
            $own = $db->prepare('SELECT lt.id, lt.learning_id FROM learning_topics lt INNER JOIN learning_items li ON lt.learning_id = li.id WHERE lt.id = ? AND li.user_id = ? LIMIT 1');
            $own->execute([$id, $userId]);
            $topicRow = $own->fetch();
            if (!$topicRow) {
                respond(false, 'Topic not found.');
            }
            $db->prepare('DELETE FROM learning_topics WHERE id = ?')->execute([$id]);
            $db->prepare('UPDATE learning_items SET updated_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $topicRow['learning_id']]);
            respond(true, 'Topic deleted.');
            break;
        }

        case 'toggle_topic': {
            $id = $_POST['id'] ?? '';
            $completed = !empty($_POST['completed']) ? 1 : 0;
            $completedAt = $completed ? date('Y-m-d H:i:s') : null;

            $stmt = $db->prepare('UPDATE learning_topics SET completed = ?, completed_at = ?, updated_at = ? WHERE id = ? AND learning_id IN (SELECT id FROM learning_items WHERE user_id = ?)');
            $stmt->execute([$completed, $completedAt, date('Y-m-d H:i:s'), $id, $userId]);

            respond(true, 'Topic updated.');
            break;
        }

        case 'create_resource': {
            $topicId = $_POST['topic_id'] ?? '';
            $title = trim($_POST['title'] ?? '');
            if (empty($topicId) || empty($title)) {
                respond(false, 'Resource title is required.');
            }
            $own = $db->prepare('SELECT lt.id, lt.learning_id FROM learning_topics lt INNER JOIN learning_items li ON lt.learning_id = li.id WHERE lt.id = ? AND li.user_id = ? LIMIT 1');
            $own->execute([$topicId, $userId]);
            $topicRow = $own->fetch();
            if (!$topicRow) {
                respond(false, 'Topic not found.');
            }

            $type = in_array($_POST['type'] ?? '', ['video', 'article', 'book', 'course', 'documentation', 'project'], true) ? $_POST['type'] : 'video';
            $url = !empty($_POST['url']) ? trim($_POST['url']) : null;
            $maxStmt = $db->prepare('SELECT COALESCE(MAX(order_index), 0) FROM learning_resources WHERE topic_id = ?');
            $maxStmt->execute([$topicId]);
            $orderIndex = ((int)$maxStmt->fetchColumn()) + 1;

            $rId = Database::uuid();
            $stmt = $db->prepare('INSERT INTO learning_resources (id, topic_id, title, type, url, completed, order_index) VALUES (?, ?, ?, ?, ?, 0, ?)');
            $stmt->execute([$rId, $topicId, $title, $type, $url, $orderIndex]);
            $db->prepare('UPDATE learning_items SET updated_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $topicRow['learning_id']]);

            respond(true, 'Resource added.');
            break;
        }

        case 'update_resource_progress': {
            $id = $_POST['id'] ?? '';
            $timestamp = !empty($_POST['last_timestamp_seconds']) ? max(0, (int)$_POST['last_timestamp_seconds']) : 0;
            $completed = !empty($_POST['completed']) ? 1 : 0;

            $stmt = $db->prepare('UPDATE learning_resources SET last_timestamp_seconds = ?, completed = ?, updated_at = ? WHERE id = ? AND topic_id IN (SELECT t.id FROM learning_topics t INNER JOIN learning_items l ON t.learning_id = l.id WHERE l.user_id = ?)');
            $stmt->execute([$timestamp, $completed, date('Y-m-d H:i:s'), $id, $userId]);

            respond(true, 'Resource progress saved.');
            break;
        }

        case 'delete_resource': {
            $id = $_POST['id'] ?? '';
            $db->prepare('DELETE FROM learning_resources WHERE id = ? AND topic_id IN (SELECT t.id FROM learning_topics t INNER JOIN learning_items l ON t.learning_id = l.id WHERE l.user_id = ?)')->execute([$id, $userId]);
            respond(true, 'Resource deleted.');
            break;
        }

        // --- READINGS ---
        case 'create_reading': {
            $title = trim($_POST['title'] ?? '');
            if (empty($title)) {
                respond(false, 'Book/Article title is required.');
            }
            $author = !empty($_POST['author']) ? trim($_POST['author']) : null;
            $coverUrl = !empty($_POST['cover_url']) ? trim($_POST['cover_url']) : null;

            // Handle cover file upload if provided
            if (!empty($_FILES['cover_file']['name']) && $_FILES['cover_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['cover_file']['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'];
                if (in_array($ext, $allowed, true)) {
                    $uploadDir = __DIR__ . '/uploads/covers/';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0777, true);
                    }
                    $filename = 'cover_' . bin2hex(random_bytes(8)) . '.' . $ext;
                    if (move_uploaded_file($_FILES['cover_file']['tmp_name'], $uploadDir . $filename)) {
                        $coverUrl = 'uploads/covers/' . $filename;
                    }
                }
            }

            $totalPages = !empty($_POST['total_pages']) ? (int)$_POST['total_pages'] : null;
            $currentPage = !empty($_POST['current_page']) ? (int)$_POST['current_page'] : 0;
            $status = in_array($_POST['status'] ?? '', ['reading', 'completed', 'want_to_read'], true) ? $_POST['status'] : 'reading';
            $format = in_array($_POST['format'] ?? '', ['book', 'article', 'paper', 'newsletter'], true) ? $_POST['format'] : 'book';
            $nextGoal = !empty($_POST['next_reading_goal']) ? trim($_POST['next_reading_goal']) : null;

            $rdId = Database::uuid();
            $stmt = $db->prepare('INSERT INTO reading_items (id, user_id, title, author, cover_url, total_pages, current_page, status, format, next_reading_goal) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$rdId, $userId, $title, $author, $coverUrl, $totalPages, $currentPage, $status, $format, $nextGoal]);

            respond(true, 'Reading item added.');
            break;
        }

        case 'update_reading': {
            $id = $_POST['id'] ?? '';
            $stmt = $db->prepare('SELECT * FROM reading_items WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) {
                respond(false, 'Reading item not found.');
            }

            $title = !empty($_POST['title']) ? trim($_POST['title']) : $existing['title'];
            $author = array_key_exists('author', $_POST) ? (trim($_POST['author']) ?: null) : $existing['author'];
            $format = !empty($_POST['format']) ? $_POST['format'] : $existing['format'];
            $currentPage = isset($_POST['current_page']) ? (int)$_POST['current_page'] : (int)$existing['current_page'];
            $totalPages = isset($_POST['total_pages']) && $_POST['total_pages'] !== '' ? (int)$_POST['total_pages'] : $existing['total_pages'];
            $status = in_array($_POST['status'] ?? '', ['reading', 'completed', 'want_to_read'], true) ? $_POST['status'] : $existing['status'];
            $nextGoal = array_key_exists('next_reading_goal', $_POST) ? (trim($_POST['next_reading_goal']) ?: null) : $existing['next_reading_goal'];
            $coverUrl = array_key_exists('cover_url', $_POST) ? (trim($_POST['cover_url']) ?: null) : $existing['cover_url'];

            // Handle cover file upload if provided
            if (!empty($_FILES['cover_file']['name']) && $_FILES['cover_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['cover_file']['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'];
                if (in_array($ext, $allowed, true)) {
                    $uploadDir = __DIR__ . '/uploads/covers/';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0777, true);
                    }
                    $filename = 'cover_' . bin2hex(random_bytes(8)) . '.' . $ext;
                    if (move_uploaded_file($_FILES['cover_file']['tmp_name'], $uploadDir . $filename)) {
                        $coverUrl = 'uploads/covers/' . $filename;
                    }
                }
            }

            if ($totalPages && $currentPage >= $totalPages) {
                $status = 'completed';
            }

            $stmt = $db->prepare('UPDATE reading_items SET title = ?, author = ?, cover_url = ?, format = ?, current_page = ?, total_pages = ?, status = ?, next_reading_goal = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$title, $author, $coverUrl, $format, $currentPage, $totalPages, $status, $nextGoal, $id, $userId]);

            respond(true, 'Reading progress saved.');
            break;
        }

        case 'delete_reading': {
            $id = $_POST['id'] ?? '';
            $stmt = $db->prepare('DELETE FROM reading_items WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            respond(true, 'Reading item removed.');
            break;
        }

        // --- REMINDERS & NOTIFICATIONS ---
        case 'mark_reminder_read': {
            $id = $_POST['id'] ?? '';
            $stmt = $db->prepare('UPDATE reminders SET is_read = 1 WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            respond(true, 'Reminder marked as read.');
            break;
        }

        case 'dismiss_notification': {
            $notifId = trim((string)($_POST['id'] ?? ''));
            if ($notifId === '') {
                respond(false, 'Notification ID is required.');
            }

            if (str_starts_with($notifId, 'reminder_')) {
                $remId = substr($notifId, 9);
                $db->prepare('UPDATE reminders SET is_read = 1 WHERE id = ? AND user_id = ?')->execute([$remId, $userId]);
                respond(true, 'Reminder dismissed.');
            }

            $uStmt = $db->prepare('SELECT preferences FROM users WHERE id = ? LIMIT 1');
            $uStmt->execute([$userId]);
            $raw = $uStmt->fetchColumn();
            $prefs = $raw ? json_decode((string)$raw, true) : [];
            if (!is_array($prefs)) $prefs = [];
            $dismissed = is_array($prefs['dismissed_notifications'] ?? null) ? $prefs['dismissed_notifications'] : [];

            $localNow = getUserLocalNow($prefs);
            $todayLocal = $localNow->format('Y-m-d');
            $tomorrow = $localNow->modify('+1 day')->format('Y-m-d');
            // Prune stale entries cleanly
            foreach ($dismissed as $k => $v) {
                $ks = (string)$k;
                if (str_starts_with($ks, 'plan_') && $ks !== 'plan_' . $tomorrow) {
                    unset($dismissed[$k]);
                } elseif (str_starts_with($ks, 'proj_') && (int)$v <= time()) {
                    unset($dismissed[$k]);
                } elseif ((str_starts_with($ks, 'habits_') || str_starts_with($ks, 'empty_today_') || str_starts_with($ks, 'bedtime_')) && !str_ends_with($ks, '_' . $todayLocal)) {
                    unset($dismissed[$k]);
                }
            }

            if ($notifId === 'plan_tomorrow' || str_starts_with($notifId, 'plan_')) {
                $dismissed['plan_' . $tomorrow] = true;
            } elseif (str_starts_with($notifId, 'proj_') || str_starts_with($notifId, 'acad_') || str_starts_with($notifId, 'maint_')) {
                $dismissed[$notifId] = time() + 86400; // Suppress nudge for 24h
            } elseif (
                str_starts_with($notifId, 'habits_') ||
                str_starts_with($notifId, 'empty_today_') ||
                str_starts_with($notifId, 'wakeup_') ||
                str_starts_with($notifId, 'bedtime_')
            ) {
                $dismissed[$notifId] = true;
            }

            $prefs['dismissed_notifications'] = $dismissed;
            $db->prepare('UPDATE users SET preferences = ?, updated_at = ? WHERE id = ?')
               ->execute([json_encode($prefs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), date('Y-m-d H:i:s'), $userId]);

            respond(true, 'Notification dismissed.');
            break;
        }

        case 'dismiss_all_reminders': {
            $stmt = $db->prepare('UPDATE reminders SET is_read = 1 WHERE user_id = ?');
            $stmt->execute([$userId]);
            respond(true, 'All reminders cleared.');
            break;
        }

        case 'reschedule_todo_today': {
            $todoId = $_POST['todo_id'] ?? '';
            $stmt = $db->prepare('UPDATE todos SET target_date = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([getTodayDate(), $todoId, $userId]);
            respond(true, 'Task rescheduled to today.');
            break;
        }

        case 'create_reminder': {
            $title = trim($_POST['title'] ?? '');
            $remindAt = $_POST['remind_at'] ?? '';
            $todoId = !empty($_POST['todo_id']) ? $_POST['todo_id'] : null;
            if (empty($title) || empty($remindAt)) {
                respond(false, 'Title and reminder time are required.');
            }
            $remId = Database::uuid();
            $stmt = $db->prepare('INSERT INTO reminders (id, user_id, todo_id, type, title, remind_at, is_read) VALUES (?, ?, ?, "custom", ?, ?, 0)');
            $stmt->execute([$remId, $userId, $todoId, $title, $remindAt]);
            respond(true, 'Reminder scheduled.');
            break;
        }

        case 'get_notifications': {
            $features = getUserFeatures($user);
            $data = getPendingNotifications($userId, $features);
            $uPrefs = !empty($user['preferences']) ? (json_decode((string)$user['preferences'], true) ?: []) : [];
            $notifCfg = normalizeNotificationPrefs($uPrefs);
            $data['cadence_minutes'] = $notifCfg['cadence_minutes'];
            $data['notifications_enabled'] = $notifCfg['enabled'];
            jsonResponse(['success' => true, 'data' => $data]);
            break;
        }

        case 'get_vapid_public_key': {
            $keys = getOrCreateVapidKeys();
            jsonResponse(['success' => true, 'publicKey' => $keys['publicKey']]);
            break;
        }

        case 'save_push_subscription': {
            $rawJson = (string)file_get_contents('php://input');
            $body = json_decode($rawJson, true);
            if (!is_array($body)) {
                $body = $_POST;
            }
            $subPayload = is_array($body['subscription'] ?? null) ? $body['subscription'] : $body;
            $deviceLabel = isset($body['device_label']) ? trim((string)$body['device_label']) : null;
            $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');

            try {
                $saved = savePushSubscription($db, $userId, $subPayload, $ua, $deviceLabel);

                // Save detected browser timezone automatically if user hasn't set one yet
                $tz = trim((string)($body['timezone'] ?? ''));
                if ($tz !== '' && in_array($tz, timezone_identifiers_list(), true)) {
                    $uStmt = $db->prepare('SELECT preferences FROM users WHERE id = ? LIMIT 1');
                    $uStmt->execute([$userId]);
                    $raw = $uStmt->fetchColumn();
                    $prefs = $raw ? (json_decode((string)$raw, true) ?: []) : [];
                    if (empty($prefs['notifications']['timezone'])) {
                        if (!is_array($prefs['notifications'] ?? null)) {
                            $prefs['notifications'] = [];
                        }
                        $prefs['notifications']['timezone'] = $tz;
                        $db->prepare('UPDATE users SET preferences = ?, updated_at = ? WHERE id = ?')
                           ->execute([json_encode($prefs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), date('Y-m-d H:i:s'), $userId]);
                    }
                }

                if ($isAjax || $rawJson !== '') {
                    jsonResponse(['success' => true, 'device' => $saved]);
                }
                respond(true, 'Device registered for push notifications.');
            } catch (Throwable $e) {
                if ($isAjax || $rawJson !== '') {
                    jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
                }
                respond(false, $e->getMessage());
            }
            break;
        }

        case 'remove_push_subscription': {
            $rawJson = (string)file_get_contents('php://input');
            $body = json_decode($rawJson, true);
            $id = trim((string)($_POST['id'] ?? $body['id'] ?? ''));
            $endpoint = trim((string)($_POST['endpoint'] ?? $body['endpoint'] ?? ''));
            removePushSubscription($db, $userId, $id ?: null, $endpoint ?: null);
            if ($isAjax || $rawJson !== '') {
                jsonResponse(['success' => true, 'message' => 'Device removed.']);
            }
            respond(true, 'Push device removed.');
            break;
        }

        case 'send_test_push': {
            $res = broadcastPushToUserDevices($db, $userId, [
                'title' => 'DOTO Push Active',
                'body' => 'Mobile & laptop alerts are working! Reminders will fire across the day for pending tasks and daily routines.',
                'url' => 'index.php',
                'tag' => 'doto-test-push-' . time(),
            ]);
            if (($res['devices'] ?? 0) === 0) {
                respond(false, 'No registered push devices yet. Click "Enable on This Device" on your phone/laptop first.');
            }
            if (($res['sent'] ?? 0) > 0) {
                respond(true, "Test push sent to {$res['sent']} of {$res['devices']} device(s)!", $res);
            }
            respond(false, 'Push delivery failed: ' . implode('; ', $res['errors'] ?? ['Unknown error']), $res);
            break;
        }

        case 'trigger_allday_push_now': {
            $uStmt = $db->prepare('SELECT id, name, email, preferences FROM users WHERE id = ? LIMIT 1');
            $uStmt->execute([$userId]);
            $uRow = $uStmt->fetch();
            $res = $uRow ? dispatchAllDayNotificationsForUser($db, $uRow, true) : ['sent' => 0];
            if (($res['sent'] ?? 0) > 0) {
                respond(true, "Dispatched {$res['sent']} device push notification(s) based on your active tasks and daily habits.", $res);
            }
            respond(false, 'Nothing dispatched (' . ($res['skipped'] ?? 'no active devices or all caught up') . ').', $res);
            break;
        }

        case 'update_notification_settings': {
            $uStmt = $db->prepare('SELECT preferences FROM users WHERE id = ? LIMIT 1');
            $uStmt->execute([$userId]);
            $raw = $uStmt->fetchColumn();
            $prefs = $raw ? (json_decode((string)$raw, true) ?: []) : [];
            $existing = normalizeNotificationPrefs($prefs);
            $op = trim((string)($_POST['op'] ?? 'save'));

            if ($op === 'generate_cron_key') {
                $existing['push_cron_key'] = bin2hex(random_bytes(24));
                $prefs['notifications'] = $existing;
                $db->prepare('UPDATE users SET preferences = ?, updated_at = ? WHERE id = ?')
                   ->execute([json_encode($prefs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), date('Y-m-d H:i:s'), $userId]);
                respond(true, 'Background push cron URL generated.');
            } elseif ($op === 'revoke_cron_key') {
                $existing['push_cron_key'] = '';
                $prefs['notifications'] = $existing;
                $db->prepare('UPDATE users SET preferences = ?, updated_at = ? WHERE id = ?')
                   ->execute([json_encode($prefs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), date('Y-m-d H:i:s'), $userId]);
                respond(true, 'Background push cron URL revoked.');
            }

            $cadence = (int)($_POST['cadence_minutes'] ?? $existing['cadence_minutes']);
            if (!in_array($cadence, [30, 60, 90, 120, 180], true)) {
                $cadence = 90;
            }
            $quietStart = preg_match('/^\d{2}:\d{2}$/', (string)($_POST['quiet_start'] ?? '')) ? (string)$_POST['quiet_start'] : $existing['quiet_start'];
            $quietEnd = preg_match('/^\d{2}:\d{2}$/', (string)($_POST['quiet_end'] ?? '')) ? (string)$_POST['quiet_end'] : $existing['quiet_end'];
            $tz = trim((string)($_POST['timezone'] ?? $existing['timezone']));
            if ($tz !== '' && !in_array($tz, timezone_identifiers_list(), true)) {
                $tz = $existing['timezone'];
            }

            $prefs['notifications'] = [
                'enabled' => !empty($_POST['notif_enabled']),
                'cadence_minutes' => $cadence,
                'quiet_start' => $quietStart,
                'quiet_end' => $quietEnd,
                'timezone' => $tz,
                'remind_todos' => !empty($_POST['remind_todos']),
                'remind_habits' => !empty($_POST['remind_habits']),
                'remind_sleep' => !empty($_POST['remind_sleep']),
                'remind_plan' => !empty($_POST['remind_plan']),
                'remind_projects' => !empty($_POST['remind_projects']),
                'push_cron_key' => $existing['push_cron_key'],
            ];

            $db->prepare('UPDATE users SET preferences = ?, updated_at = ? WHERE id = ?')
               ->execute([json_encode($prefs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), date('Y-m-d H:i:s'), $userId]);
            respond(true, 'Notification schedule & rules saved.');
            break;
        }

        // --- PROFILE & PREFERENCES ---
        case 'update_profile': {
            $name = trim($_POST['name'] ?? '');
            $email = trim(strtolower($_POST['email'] ?? ''));

            if ($name === '') {
                respond(false, 'Name cannot be empty.');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                respond(false, 'Please provide a valid email address.');
            }

            // Ensure email isn't already taken by another user
            $chk = $db->prepare('SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1');
            $chk->execute([$email, $userId]);
            if ($chk->fetch()) {
                respond(false, 'That email address is already in use.');
            }

            $stmt = $db->prepare('UPDATE users SET name = ?, email = ?, updated_at = ? WHERE id = ?');
            $stmt->execute([$name, $email, date('Y-m-d H:i:s'), $userId]);

            $_SESSION['user_name'] = $name;
            $_SESSION['user_email'] = $email;
            $pwStmt = $db->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
            $pwStmt->execute([$userId]);
            $pwHash = (string)($pwStmt->fetchColumn() ?: '');
            if ($pwHash !== '') {
                issueAuthCookie($userId, $email, $name, $pwHash);
            }

            respond(true, 'Profile details updated.');
            break;
        }

        case 'change_password': {
            $currentPassword = $_POST['current_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            if ($currentPassword === '' || $newPassword === '') {
                respond(false, 'Please enter both current and new passwords.');
            }
            if (strlen($newPassword) < 6) {
                respond(false, 'New password must be at least 6 characters.');
            }
            if ($newPassword !== $confirmPassword) {
                respond(false, 'New passwords do not match.');
            }

            $uStmt = $db->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
            $uStmt->execute([$userId]);
            $uRow = $uStmt->fetch();

            if (!$uRow || !password_verify($currentPassword, $uRow['password_hash'])) {
                respond(false, 'Current password is incorrect.');
            }

            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmt = $db->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?');
            $stmt->execute([$newHash, date('Y-m-d H:i:s'), $userId]);
            issueAuthCookie($userId, $user['email'], $user['name'], $newHash);

            respond(true, 'Password changed successfully.');
            break;
        }

        case 'update_preferences': {
            $existing = !empty($user['preferences']) ? json_decode((string)$user['preferences'], true) : [];
            if (!is_array($existing)) {
                $existing = [];
            }

            $features = [
                'projects' => !empty($_POST['feat_projects']),
                'habits' => !empty($_POST['feat_habits']),
                'goals' => !empty($_POST['feat_goals']),
                'ideas' => !empty($_POST['feat_ideas']),
                'plan' => !empty($_POST['feat_plan']),
                'learning' => !empty($_POST['feat_learning']),
                'readings' => !empty($_POST['feat_readings']),
                'analytics' => !empty($_POST['feat_analytics']),
                'contacts' => !empty($_POST['feat_contacts']),
                'ledger' => !empty($_POST['feat_ledger']),
                'vault' => !empty($_POST['feat_vault']),
                'journal' => !empty($_POST['feat_journal']),
                'academics' => !empty($_POST['feat_academics']),
                'maintenance' => !empty($_POST['feat_maintenance']),
            ];

            $existing['features'] = $features;
            $json = json_encode($existing, JSON_UNESCAPED_UNICODE);

            $stmt = $db->prepare('UPDATE users SET preferences = ?, updated_at = ? WHERE id = ?');
            $stmt->execute([$json, date('Y-m-d H:i:s'), $userId]);

            respond(true, 'Workspace modules updated.');
            break;
        }

        case 'generate_mcp_token': {
            $token = generateUserMcpToken($db, $userId);
            $_SESSION['new_mcp_token'] = $token;
            respond(true, 'New Gemini MCP token generated. Copy it below!');
            break;
        }

        case 'revoke_mcp_token': {
            unset($_SESSION['new_mcp_token']);
            revokeUserMcpToken($db, $userId);
            respond(true, 'MCP access token revoked.');
            break;
        }

        case 'create_oauth_client': {
            $clientName = trim((string)($_POST['client_name'] ?? 'Gemini Connected App'));
            if ($clientName === '') {
                $clientName = 'Gemini Connected App';
            }
            $redirectInput = trim((string)($_POST['redirect_uri'] ?? ''));
            $uris = $redirectInput !== '' ? [$redirectInput] : ['*'];

            $clientId = 'doto_client_' . bin2hex(random_bytes(12));
            $clientSecret = 'doto_secret_' . bin2hex(random_bytes(20));
            $secretHash = password_hash($clientSecret, PASSWORD_DEFAULT);

            $db->prepare('INSERT INTO oauth_clients (id, user_id, client_id, client_secret_hash, client_name, redirect_uris, is_dynamic) VALUES (?, ?, ?, ?, ?, ?, 0)')
               ->execute([Database::uuid(), $userId, $clientId, $secretHash, substr($clientName, 0, 190), json_encode($uris)]);

            $_SESSION['new_oauth_client'] = [
                'client_name' => $clientName,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'redirect_uris' => $uris,
            ];
            respond(true, 'OAuth Client created for Gemini Connected Apps. Copy Client ID & Secret below!');
            break;
        }

        case 'delete_oauth_client': {
            $id = trim((string)($_POST['id'] ?? ''));
            $db->prepare('DELETE FROM oauth_clients WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
            respond(true, 'OAuth client removed.');
            break;
        }

        // --- HARDWARE PROJECT PARTS (BOM COLLECTOR) ---
        case 'create_project_part': {
            $projectId = $_POST['project_id'] ?? '';
            $name = trim($_POST['name'] ?? '');
            if (empty($projectId) || $name === '') {
                respond(false, 'Part name is required.');
            }
            $chk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ?');
            $chk->execute([$projectId, $userId]);
            if (!$chk->fetch()) {
                respond(false, 'Invalid project.');
            }
            $qty = max(1, (int)($_POST['quantity'] ?? 1));
            $status = in_array($_POST['status'] ?? '', ['needed', 'ordered', 'collected'], true) ? $_POST['status'] : 'needed';
            $price = !empty($_POST['price']) ? trim($_POST['price']) : null;
            $url = !empty($_POST['url']) ? trim($_POST['url']) : null;
            $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;

            $partId = Database::uuid();
            $stmt = $db->prepare('INSERT INTO project_parts (id, project_id, name, quantity, status, price, url, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$partId, $projectId, $name, $qty, $status, $price, $url, $notes]);

            respond(true, 'Part added to build list.');
            break;
        }

        case 'update_part_status': {
            $id = $_POST['id'] ?? '';
            $status = in_array($_POST['status'] ?? '', ['needed', 'ordered', 'collected'], true) ? $_POST['status'] : 'needed';
            $stmt = $db->prepare('UPDATE project_parts SET status = ? WHERE id = ? AND project_id IN (SELECT id FROM projects WHERE user_id = ?)');
            $stmt->execute([$status, $id, $userId]);
            respond(true, 'Part status updated.');
            break;
        }

        case 'delete_project_part': {
            $id = $_POST['id'] ?? '';
            $stmt = $db->prepare('DELETE FROM project_parts WHERE id = ? AND project_id IN (SELECT id FROM projects WHERE user_id = ?)');
            $stmt->execute([$id, $userId]);
            respond(true, 'Part removed.');
            break;
        }

        // --- GOALS (SHORT-SHOT & LONG-SHOT + METRICS & STEPS) ---
        case 'create_goal': {
            $title = trim($_POST['title'] ?? '');
            if ($title === '') {
                respond(false, 'Goal title is required.');
            }
            $horizon = ($_POST['horizon'] ?? 'short') === 'long' ? 'long' : 'short';
            $category = in_array($_POST['category'] ?? '', ['health', 'hardware', 'career', 'finance', 'learning', 'personal', 'general'], true) ? $_POST['category'] : 'general';
            $description = !empty($_POST['description']) ? trim($_POST['description']) : null;
            $projectId = !empty($_POST['project_id']) ? $_POST['project_id'] : null;
            $startVal = isset($_POST['start_value']) && $_POST['start_value'] !== '' ? (float)$_POST['start_value'] : null;
            $currentVal = isset($_POST['current_value']) && $_POST['current_value'] !== '' ? (float)$_POST['current_value'] : $startVal;
            $targetVal = isset($_POST['target_value']) && $_POST['target_value'] !== '' ? (float)$_POST['target_value'] : null;
            $unit = !empty($_POST['unit']) ? trim($_POST['unit']) : null;
            $targetDate = !empty($_POST['target_date']) ? $_POST['target_date'] : null;

            $gId = Database::uuid();
            $stmt = $db->prepare('INSERT INTO goals (id, user_id, project_id, title, description, horizon, category, status, start_value, current_value, target_value, unit, target_date) VALUES (?, ?, ?, ?, ?, ?, ?, "active", ?, ?, ?, ?, ?)');
            $stmt->execute([$gId, $userId, $projectId, $title, $description, $horizon, $category, $startVal, $currentVal, $targetVal, $unit, $targetDate]);

            respond(true, 'Goal created.', ['id' => $gId]);
            break;
        }

        case 'update_goal': {
            $id = trim($_POST['id'] ?? '');
            $stmt = $db->prepare('SELECT * FROM goals WHERE id = ? AND user_id = ? LIMIT 1');
            $stmt->execute([$id, $userId]);
            $existing = $stmt->fetch();
            if (!$existing) {
                respond(false, 'Goal not found.');
            }

            $title = trim($_POST['title'] ?? '');
            if ($title === '') {
                respond(false, 'Goal title is required.');
            }
            $horizon = ($_POST['horizon'] ?? $existing['horizon']) === 'long' ? 'long' : 'short';
            $category = in_array($_POST['category'] ?? '', ['health', 'hardware', 'career', 'finance', 'learning', 'personal', 'general'], true) ? $_POST['category'] : $existing['category'];
            $status = in_array($_POST['status'] ?? '', ['active', 'achieved', 'paused'], true) ? $_POST['status'] : $existing['status'];
            $description = array_key_exists('description', $_POST) ? (trim((string)$_POST['description']) ?: null) : $existing['description'];
            $projectId = array_key_exists('project_id', $_POST) ? (!empty($_POST['project_id']) ? trim((string)$_POST['project_id']) : null) : $existing['project_id'];
            if ($projectId !== null) {
                $pChk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                $pChk->execute([$projectId, $userId]);
                if (!$pChk->fetch()) {
                    $projectId = null;
                }
            }

            $startVal = isset($_POST['start_value']) && $_POST['start_value'] !== '' ? (float)$_POST['start_value'] : null;
            $currentVal = isset($_POST['current_value']) && $_POST['current_value'] !== '' ? (float)$_POST['current_value'] : null;
            $targetVal = isset($_POST['target_value']) && $_POST['target_value'] !== '' ? (float)$_POST['target_value'] : null;
            $unit = !empty($_POST['unit']) ? trim((string)$_POST['unit']) : null;
            $targetDate = !empty($_POST['target_date']) ? trim((string)$_POST['target_date']) : null;

            $uStmt = $db->prepare('UPDATE goals SET title = ?, description = ?, horizon = ?, category = ?, status = ?, project_id = ?, start_value = ?, current_value = ?, target_value = ?, unit = ?, target_date = ?, updated_at = ? WHERE id = ? AND user_id = ?');
            $uStmt->execute([$title, $description, $horizon, $category, $status, $projectId, $startVal, $currentVal, $targetVal, $unit, $targetDate, date('Y-m-d H:i:s'), $id, $userId]);

            respond(true, 'Goal updated.');
            break;
        }

        case 'update_goal_progress': {
            $id = $_POST['id'] ?? '';
            $stmt = $db->prepare('SELECT * FROM goals WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            $goal = $stmt->fetch();
            if (!$goal) {
                respond(false, 'Goal not found.');
            }

            $currentVal = isset($_POST['current_value']) && $_POST['current_value'] !== '' ? (float)$_POST['current_value'] : $goal['current_value'];
            $status = $goal['status'];
            if ($goal['target_value'] !== null && $currentVal !== null) {
                $start = $goal['start_value'] !== null ? (float)$goal['start_value'] : 0.0;
                $target = (float)$goal['target_value'];
                if ($target >= $start && $currentVal >= $target) {
                    $status = 'achieved';
                } elseif ($target < $start && $currentVal <= $target) {
                    $status = 'achieved';
                }
            }

            $uStmt = $db->prepare('UPDATE goals SET current_value = ?, status = ?, updated_at = ? WHERE id = ? AND user_id = ?');
            $uStmt->execute([$currentVal, $status, date('Y-m-d H:i:s'), $id, $userId]);
            respond(true, $status === 'achieved' ? 'Goal target reached!' : 'Goal progress updated.');
            break;
        }

        case 'toggle_goal_status': {
            $id = $_POST['id'] ?? '';
            $status = in_array($_POST['status'] ?? '', ['active', 'achieved', 'paused'], true) ? $_POST['status'] : 'achieved';
            $stmt = $db->prepare('UPDATE goals SET status = ?, updated_at = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$status, date('Y-m-d H:i:s'), $id, $userId]);
            respond(true, 'Goal status updated.');
            break;
        }

        case 'delete_goal': {
            $id = $_POST['id'] ?? '';
            $stmt = $db->prepare('DELETE FROM goals WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            respond(true, 'Goal removed.');
            break;
        }

        case 'create_goal_item': {
            $goalId = $_POST['goal_id'] ?? '';
            $title = trim($_POST['title'] ?? '');
            if (empty($goalId) || $title === '') {
                respond(false, 'Step/part name is required.');
            }
            $chk = $db->prepare('SELECT id FROM goals WHERE id = ? AND user_id = ?');
            $chk->execute([$goalId, $userId]);
            if (!$chk->fetch()) {
                respond(false, 'Invalid goal.');
            }
            $itemType = ($_POST['item_type'] ?? 'step') === 'part' ? 'part' : 'step';
            $qty = max(1, (int)($_POST['quantity'] ?? 1));

            $giId = Database::uuid();
            $stmt = $db->prepare('INSERT INTO goal_items (id, goal_id, title, item_type, quantity, completed) VALUES (?, ?, ?, ?, ?, 0)');
            $stmt->execute([$giId, $goalId, $title, $itemType, $qty]);
            respond(true, $itemType === 'part' ? 'Part added to goal.' : 'Step added to goal.');
            break;
        }

        case 'toggle_goal_item': {
            $id = $_POST['id'] ?? '';
            $completed = !empty($_POST['completed']) ? 1 : 0;
            $stmt = $db->prepare('UPDATE goal_items SET completed = ? WHERE id = ? AND goal_id IN (SELECT id FROM goals WHERE user_id = ?)');
            $stmt->execute([$completed, $id, $userId]);
            respond(true, 'Item updated.');
            break;
        }

        case 'delete_goal_item': {
            $id = $_POST['id'] ?? '';
            $stmt = $db->prepare('DELETE FROM goal_items WHERE id = ? AND goal_id IN (SELECT id FROM goals WHERE user_id = ?)');
            $stmt->execute([$id, $userId]);
            respond(true, 'Item removed.');
            break;
        }

        // --- IDEAS SCRATCHPAD ---
        case 'create_idea': {
            $title = trim($_POST['title'] ?? '');
            if ($title === '') {
                respond(false, 'Idea title is required.');
            }
            $content = !empty($_POST['content']) ? trim($_POST['content']) : null;
            $category = in_array($_POST['category'] ?? '', ['app', 'hardware', 'content', 'business', 'life', 'general'], true) ? $_POST['category'] : 'general';
            $stage = in_array($_POST['stage'] ?? '', ['spark', 'exploring', 'ready'], true) ? $_POST['stage'] : 'spark';
            $isPinned = !empty($_POST['is_pinned']) ? 1 : 0;

            $ideaId = Database::uuid();
            $stmt = $db->prepare('INSERT INTO ideas (id, user_id, title, content, category, stage, is_pinned) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$ideaId, $userId, $title, $content, $category, $stage, $isPinned]);
            respond(true, 'Idea captured!', ['id' => $ideaId]);
            break;
        }

        case 'update_idea': {
            $id = $_POST['id'] ?? '';
            $title = trim($_POST['title'] ?? '');
            if ($title === '') {
                respond(false, 'Idea title cannot be empty.');
            }
            $content = !empty($_POST['content']) ? trim($_POST['content']) : null;
            $category = in_array($_POST['category'] ?? '', ['app', 'hardware', 'content', 'business', 'life', 'general'], true) ? $_POST['category'] : 'general';
            $stage = in_array($_POST['stage'] ?? '', ['spark', 'exploring', 'ready'], true) ? $_POST['stage'] : 'spark';

            $stmt = $db->prepare('UPDATE ideas SET title = ?, content = ?, category = ?, stage = ?, updated_at = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$title, $content, $category, $stage, date('Y-m-d H:i:s'), $id, $userId]);
            respond(true, 'Idea updated.');
            break;
        }

        case 'toggle_pin_idea': {
            $id = $_POST['id'] ?? '';
            $pinned = !empty($_POST['is_pinned']) ? 1 : 0;
            $stmt = $db->prepare('UPDATE ideas SET is_pinned = ?, updated_at = ? WHERE id = ? AND user_id = ?');
            $stmt->execute([$pinned, date('Y-m-d H:i:s'), $id, $userId]);
            respond(true, $pinned ? 'Idea pinned.' : 'Idea unpinned.');
            break;
        }

        case 'delete_idea': {
            $id = $_POST['id'] ?? '';
            $stmt = $db->prepare('DELETE FROM ideas WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            respond(true, 'Idea deleted.');
            break;
        }

        case 'promote_idea': {
            $id = $_POST['id'] ?? '';
            $target = $_POST['target'] ?? 'todo';
            $stmt = $db->prepare('SELECT * FROM ideas WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            $idea = $stmt->fetch();
            if (!$idea) {
                respond(false, 'Idea not found.');
            }

            if ($target === 'project') {
                $newId = Database::uuid();
                $pType = $idea['category'] === 'hardware' ? 'hardware' : 'software';
                $pStmt = $db->prepare('INSERT INTO projects (id, user_id, name, description, priority, category, project_type, status) VALUES (?, ?, ?, ?, "medium", ?, ?, "in_progress")');
                $pStmt->execute([$newId, $userId, $idea['title'], $idea['content'], ucfirst($idea['category']), $pType]);
                $redirectTo = 'project-detail.php?id=' . urlencode($newId);
                respond(true, 'Promoted to Project!');
            } elseif ($target === 'goal') {
                $newId = Database::uuid();
                $catMap = ['hardware' => 'hardware', 'life' => 'personal', 'business' => 'career'];
                $gCat = $catMap[$idea['category']] ?? 'general';
                $gStmt = $db->prepare('INSERT INTO goals (id, user_id, title, description, horizon, category, status) VALUES (?, ?, ?, ?, "short", ?, "active")');
                $gStmt->execute([$newId, $userId, $idea['title'], $idea['content'], $gCat]);
                $redirectTo = 'goals.php';
                respond(true, 'Promoted to Short-Shot Goal!');
            } else {
                $newId = Database::uuid();
                $tStmt = $db->prepare('INSERT INTO todos (id, user_id, title, notes, target_date, priority, completed) VALUES (?, ?, ?, ?, ?, "medium", 0)');
                $tStmt->execute([$newId, $userId, $idea['title'], $idea['content'], getTodayDate()]);
                $redirectTo = 'todos.php';
                respond(true, 'Added to Today\'s Tasks!');
            }
            break;
        }

        // --- DAILY HABITS & MISS REASONS ---
        case 'create_habit': {
            $title = trim($_POST['title'] ?? '');
            if ($title === '') {
                respond(false, 'Habit name is required.');
            }
            $targetTime = !empty($_POST['target_time']) ? trim($_POST['target_time']) : null;
            $category = in_array($_POST['category'] ?? '', ['morning', 'health', 'focus', 'learning', 'routine'], true) ? $_POST['category'] : 'routine';

            $hid = Database::uuid();
            $db->prepare('INSERT INTO habits (id, user_id, title, target_time, category, is_active) VALUES (?, ?, ?, ?, ?, 1)')
               ->execute([$hid, $userId, $title, $targetTime, $category]);
            respond(true, 'Daily habit added.', ['id' => $hid]);
            break;
        }

        case 'update_habit': {
            $id = $_POST['id'] ?? '';
            $title = trim($_POST['title'] ?? '');
            if ($title === '') {
                respond(false, 'Habit name cannot be empty.');
            }
            $targetTime = !empty($_POST['target_time']) ? trim($_POST['target_time']) : null;
            $category = in_array($_POST['category'] ?? '', ['morning', 'health', 'focus', 'learning', 'routine'], true) ? $_POST['category'] : 'routine';
            $isActive = array_key_exists('is_active', $_POST) ? (!empty($_POST['is_active']) ? 1 : 0) : 1;

            $db->prepare('UPDATE habits SET title = ?, target_time = ?, category = ?, is_active = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$title, $targetTime, $category, $isActive, date('Y-m-d H:i:s'), $id, $userId]);
            respond(true, 'Habit updated.');
            break;
        }

        case 'delete_habit': {
            $id = $_POST['id'] ?? '';
            $db->prepare('DELETE FROM habits WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
            respond(true, 'Habit removed.');
            break;
        }

        case 'log_habit': {
            $habitId = trim($_POST['habit_id'] ?? '');
            $logDate = trim($_POST['log_date'] ?? getTodayDate());
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $logDate)) {
                $logDate = getTodayDate();
            }
            $status = ($_POST['status'] ?? 'done') === 'missed' ? 'missed' : 'done';
            $missReason = trim($_POST['miss_reason'] ?? '');

            $chk = $db->prepare('SELECT id FROM habits WHERE id = ? AND user_id = ? LIMIT 1');
            $chk->execute([$habitId, $userId]);
            if (!$chk->fetch()) {
                respond(false, 'Invalid habit.');
            }

            if ($status === 'missed' && $missReason === '') {
                respond(false, 'Please add a short reason for missing this habit.');
            }
            $storedReason = $status === 'missed' ? $missReason : null;
            $now = date('Y-m-d H:i:s');

            $existing = $db->prepare('SELECT id FROM habit_logs WHERE habit_id = ? AND log_date = ? LIMIT 1');
            $existing->execute([$habitId, $logDate]);
            $existingId = $existing->fetchColumn();

            if ($existingId) {
                $db->prepare('UPDATE habit_logs SET status = ?, miss_reason = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                   ->execute([$status, $storedReason, $now, $existingId, $userId]);
            } else {
                $db->prepare('INSERT INTO habit_logs (id, habit_id, user_id, log_date, status, miss_reason, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                   ->execute([Database::uuid(), $habitId, $userId, $logDate, $status, $storedReason, $now, $now]);
            }

            respond(true, $status === 'done' ? 'Checked in for the day!' : 'Logged as missed with reason.');
            break;
        }

        case 'clear_habit_log': {
            $habitId = trim($_POST['habit_id'] ?? '');
            $logDate = trim($_POST['log_date'] ?? getTodayDate());
            $db->prepare('DELETE FROM habit_logs WHERE habit_id = ? AND log_date = ? AND user_id = ?')
               ->execute([$habitId, $logDate, $userId]);
            respond(true, 'Check-in cleared.');
            break;
        }

        // --- NIGHT SLEEP & WAKE-UP LOGGING ---
        case 'log_sleep': {
            $sleepDate = trim($_POST['sleep_date'] ?? '');
            $bedtime = trim($_POST['bedtime'] ?? '');
            $wakeTime = trim($_POST['wake_time'] ?? '');
            $note = !empty($_POST['note']) ? trim($_POST['note']) : null;

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sleepDate)) {
                $hr = (int)date('G');
                $sleepDate = $hr < 5 ? getYesterdayDate() : getTodayDate();
            }
            if (!preg_match('/^\d{2}:\d{2}$/', $bedtime)) {
                respond(false, 'Please provide a valid bedtime (HH:MM).');
            }
            $validWake = preg_match('/^\d{2}:\d{2}$/', $wakeTime) ? $wakeTime : null;

            $now = date('Y-m-d H:i:s');
            $chk = $db->prepare('SELECT id, wake_time FROM sleep_logs WHERE user_id = ? AND sleep_date = ? LIMIT 1');
            $chk->execute([$userId, $sleepDate]);
            $existing = $chk->fetch();

            if ($existing) {
                $finalWake = $validWake ?? ($existing['wake_time'] ?: null);
                $db->prepare('UPDATE sleep_logs SET bedtime = ?, wake_time = ?, note = ?, logged_at = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                   ->execute([$bedtime, $finalWake, $note, $now, $now, $existing['id'], $userId]);
            } else {
                $db->prepare('INSERT INTO sleep_logs (id, user_id, sleep_date, bedtime, wake_time, note, logged_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                   ->execute([Database::uuid(), $userId, $sleepDate, $bedtime, $validWake, $note, $now, $now, $now]);
            }

            $pretty = date('g:i A', strtotime($sleepDate . ' ' . $bedtime));
            respond(true, 'Sleep started at ' . $pretty . '. Wake-up check-in is queued!');
            break;
        }

        case 'log_wakeup': {
            $sleepDate = trim($_POST['sleep_date'] ?? '');
            $wakeTime = trim($_POST['wake_time'] ?? '');
            if (!preg_match('/^\d{2}:\d{2}$/', $wakeTime)) {
                respond(false, 'Please provide a valid wake-up time (HH:MM).');
            }

            $row = null;
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $sleepDate)) {
                $s = $db->prepare('SELECT * FROM sleep_logs WHERE user_id = ? AND sleep_date = ? LIMIT 1');
                $s->execute([$userId, $sleepDate]);
                $row = $s->fetch() ?: null;
            }
            if (!$row) {
                $s = $db->prepare('SELECT * FROM sleep_logs WHERE user_id = ? AND wake_time IS NULL ORDER BY sleep_date DESC LIMIT 1');
                $s->execute([$userId]);
                $row = $s->fetch() ?: null;
            }

            $now = date('Y-m-d H:i:s');
            if ($row) {
                $db->prepare('UPDATE sleep_logs SET wake_time = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                   ->execute([$wakeTime, $now, $row['id'], $userId]);

                [$bh, $bm] = array_map('intval', explode(':', $row['bedtime']));
                [$wh, $wm] = array_map('intval', explode(':', $wakeTime));
                $bMin = $bh * 60 + $bm;
                $wMin = $wh * 60 + $wm;
                if ($wMin <= $bMin) {
                    $wMin += 1440;
                }
                $dur = $wMin - $bMin;
                $durStr = intdiv($dur, 60) . 'h ' . ($dur % 60) . 'm';
                $prettyWake = date('g:i A', strtotime('2026-01-01 ' . $wakeTime));
                respond(true, "Good morning! Woke up at {$prettyWake} ({$durStr} sleep).");
            } else {
                $targetDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $sleepDate) ? $sleepDate : getYesterdayDate();
                $db->prepare('INSERT INTO sleep_logs (id, user_id, sleep_date, bedtime, wake_time, logged_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                   ->execute([Database::uuid(), $userId, $targetDate, '23:00', $wakeTime, $now, $now, $now]);
                $prettyWake = date('g:i A', strtotime('2026-01-01 ' . $wakeTime));
                respond(true, "Good morning! Wake-up logged at {$prettyWake}.");
            }
            break;
        }

        case 'set_sleep_target': {
            $target = trim($_POST['sleep_target'] ?? '22:30');
            if (!preg_match('/^\d{2}:\d{2}$/', $target)) {
                respond(false, 'Please select a valid target bedtime.');
            }
            $uStmt = $db->prepare('SELECT preferences FROM users WHERE id = ? LIMIT 1');
            $uStmt->execute([$userId]);
            $raw = $uStmt->fetchColumn();
            $prefs = $raw ? json_decode((string)$raw, true) : [];
            if (!is_array($prefs)) $prefs = [];
            $prefs['sleep_target'] = $target;

            $db->prepare('UPDATE users SET preferences = ?, updated_at = ? WHERE id = ?')
               ->execute([json_encode($prefs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), date('Y-m-d H:i:s'), $userId]);
            respond(true, 'Target bedtime saved.');
            break;
        }

        case 'delete_sleep_log': {
            $id = trim($_POST['id'] ?? '');
            $db->prepare('DELETE FROM sleep_logs WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
            respond(true, 'Sleep log removed.');
            break;
        }

        // --- CONTACTS (STAKEHOLDERS & COLLABORATORS) ---
        case 'create_contact': {
            $cName = trim($_POST['name'] ?? '');
            if ($cName === '') respond(false, 'Contact name is required.');
            $role = !empty($_POST['role']) ? trim($_POST['role']) : null;
            $context = in_array($_POST['context'] ?? '', ['syntista', 'freelance', 'college', 'personal'], true) ? $_POST['context'] : 'personal';
            $handle = !empty($_POST['phone_or_handle']) ? trim($_POST['phone_or_handle']) : null;
            $projectId = !empty($_POST['project_id']) ? trim($_POST['project_id']) : null;
            if ($projectId !== null) {
                $pChk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                $pChk->execute([$projectId, $userId]);
                if (!$pChk->fetch()) $projectId = null;
            }
            $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;
            $lastContacted = !empty($_POST['last_contacted']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['last_contacted']) ? $_POST['last_contacted'] : null;

            $cid = Database::uuid();
            $db->prepare('INSERT INTO contacts (id, user_id, name, role, context, phone_or_handle, project_id, notes, last_contacted) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
               ->execute([$cid, $userId, $cName, $role, $context, $handle, $projectId, $notes, $lastContacted]);
            respond(true, 'Contact added.');
            break;
        }

        case 'update_contact': {
            $id = trim($_POST['id'] ?? '');
            $cName = trim($_POST['name'] ?? '');
            if ($id === '' || $cName === '') respond(false, 'Contact name is required.');
            $role = !empty($_POST['role']) ? trim($_POST['role']) : null;
            $context = in_array($_POST['context'] ?? '', ['syntista', 'freelance', 'college', 'personal'], true) ? $_POST['context'] : 'personal';
            $handle = !empty($_POST['phone_or_handle']) ? trim($_POST['phone_or_handle']) : null;
            $projectId = !empty($_POST['project_id']) ? trim($_POST['project_id']) : null;
            if ($projectId !== null) {
                $pChk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                $pChk->execute([$projectId, $userId]);
                if (!$pChk->fetch()) $projectId = null;
            }
            $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;
            $lastContacted = !empty($_POST['last_contacted']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['last_contacted']) ? $_POST['last_contacted'] : null;

            $db->prepare('UPDATE contacts SET name = ?, role = ?, context = ?, phone_or_handle = ?, project_id = ?, notes = ?, last_contacted = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$cName, $role, $context, $handle, $projectId, $notes, $lastContacted, date('Y-m-d H:i:s'), $id, $userId]);
            respond(true, 'Contact updated.');
            break;
        }

        case 'touch_contact': {
            $id = trim($_POST['id'] ?? '');
            $db->prepare('UPDATE contacts SET last_contacted = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([getTodayDate(), date('Y-m-d H:i:s'), $id, $userId]);
            respond(true, 'Marked contacted today.');
            break;
        }

        case 'delete_contact': {
            $id = trim($_POST['id'] ?? '');
            $db->prepare('DELETE FROM contacts WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
            respond(true, 'Contact removed.');
            break;
        }

        // --- PERSONAL FINANCES / LEDGER (INR), ACCOUNTS & BUDGETS ---
        case 'create_ledger_entry': {
            $type = in_array($_POST['type'] ?? '', ['income', 'expense', 'receivable'], true) ? $_POST['type'] : '';
            $title = trim($_POST['title'] ?? '');
            $category = trim($_POST['category'] ?? '');
            $amountRaw = $_POST['amount_inr'] ?? '';
            if ($type === '' || $title === '' || $category === '' || !is_numeric($amountRaw)) {
                respond(false, 'Type, title, category, and INR amount are required.');
            }
            $amount = round((float)$amountRaw, 2);
            $status = in_array($_POST['status'] ?? '', ['paid', 'pending'], true) ? $_POST['status'] : ($type === 'receivable' ? 'pending' : 'paid');
            $entryDate = !empty($_POST['entry_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['entry_date']) ? $_POST['entry_date'] : getTodayDate();
            $projectId = !empty($_POST['project_id']) ? trim($_POST['project_id']) : null;
            if ($projectId !== null) {
                $pChk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                $pChk->execute([$projectId, $userId]);
                if (!$pChk->fetch()) $projectId = null;
            }
            $accountId = !empty($_POST['account_id']) ? trim($_POST['account_id']) : null;
            if ($accountId !== null) {
                $aChk = $db->prepare('SELECT id FROM finance_accounts WHERE id = ? AND user_id = ? LIMIT 1');
                $aChk->execute([$accountId, $userId]);
                if (!$aChk->fetch()) $accountId = null;
            }
            $paymentMethod = in_array($_POST['payment_method'] ?? '', ['upi', 'bank', 'cash', 'card', 'wallet', 'other'], true) ? $_POST['payment_method'] : 'upi';
            $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;

            $lid = Database::uuid();
            $db->prepare('INSERT INTO ledger_entries (id, user_id, type, amount_inr, category, title, project_id, account_id, payment_method, status, entry_date, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
               ->execute([$lid, $userId, $type, $amount, $category, $title, $projectId, $accountId, $paymentMethod, $status, $entryDate, $notes]);
            respond(true, ucfirst($type) . ' logged.');
            break;
        }

        case 'update_ledger_entry': {
            $id = trim($_POST['id'] ?? '');
            $type = in_array($_POST['type'] ?? '', ['income', 'expense', 'receivable'], true) ? $_POST['type'] : 'expense';
            $title = trim($_POST['title'] ?? '');
            $category = trim($_POST['category'] ?? '');
            $amountRaw = $_POST['amount_inr'] ?? '';
            if ($id === '' || $title === '' || $category === '' || !is_numeric($amountRaw)) {
                respond(false, 'Title, category, and INR amount are required.');
            }
            $amount = round((float)$amountRaw, 2);
            $status = in_array($_POST['status'] ?? '', ['paid', 'pending'], true) ? $_POST['status'] : 'paid';
            $entryDate = !empty($_POST['entry_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['entry_date']) ? $_POST['entry_date'] : getTodayDate();
            $projectId = !empty($_POST['project_id']) ? trim($_POST['project_id']) : null;
            if ($projectId !== null) {
                $pChk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                $pChk->execute([$projectId, $userId]);
                if (!$pChk->fetch()) $projectId = null;
            }
            $accountId = !empty($_POST['account_id']) ? trim($_POST['account_id']) : null;
            if ($accountId !== null) {
                $aChk = $db->prepare('SELECT id FROM finance_accounts WHERE id = ? AND user_id = ? LIMIT 1');
                $aChk->execute([$accountId, $userId]);
                if (!$aChk->fetch()) $accountId = null;
            }
            $paymentMethod = in_array($_POST['payment_method'] ?? '', ['upi', 'bank', 'cash', 'card', 'wallet', 'other'], true) ? $_POST['payment_method'] : 'upi';
            $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;

            $db->prepare('UPDATE ledger_entries SET type = ?, amount_inr = ?, category = ?, title = ?, project_id = ?, account_id = ?, payment_method = ?, status = ?, entry_date = ?, notes = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$type, $amount, $category, $title, $projectId, $accountId, $paymentMethod, $status, $entryDate, $notes, date('Y-m-d H:i:s'), $id, $userId]);
            respond(true, 'Transaction updated.');
            break;
        }

        case 'toggle_ledger_status': {
            $id = trim($_POST['id'] ?? '');
            $status = ($_POST['status'] ?? 'paid') === 'pending' ? 'pending' : 'paid';
            $db->prepare('UPDATE ledger_entries SET status = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$status, date('Y-m-d H:i:s'), $id, $userId]);
            respond(true, 'Payment status updated.');
            break;
        }

        case 'delete_ledger_entry': {
            $id = trim($_POST['id'] ?? '');
            $db->prepare('DELETE FROM ledger_entries WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
            respond(true, 'Transaction deleted.');
            break;
        }

        case 'create_finance_account': {
            $name = trim($_POST['name'] ?? '');
            if ($name === '') {
                respond(false, 'Account name is required.');
            }
            $accType = in_array($_POST['account_type'] ?? '', ['bank', 'upi', 'cash', 'card', 'savings', 'other'], true) ? $_POST['account_type'] : 'bank';
            $opening = is_numeric($_POST['opening_balance'] ?? '') ? round((float)$_POST['opening_balance'], 2) : 0.0;
            $isDefault = !empty($_POST['is_default']) ? 1 : 0;
            $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;
            if ($isDefault) {
                $db->prepare('UPDATE finance_accounts SET is_default = 0 WHERE user_id = ?')->execute([$userId]);
            }
            $aid = Database::uuid();
            $db->prepare('INSERT INTO finance_accounts (id, user_id, name, account_type, opening_balance, is_default, notes) VALUES (?, ?, ?, ?, ?, ?, ?)')
               ->execute([$aid, $userId, $name, $accType, $opening, $isDefault, $notes]);
            respond(true, 'Account added.');
            break;
        }

        case 'update_finance_account': {
            $id = trim($_POST['id'] ?? '');
            $name = trim($_POST['name'] ?? '');
            if ($id === '' || $name === '') {
                respond(false, 'Account ID and name are required.');
            }
            $accType = in_array($_POST['account_type'] ?? '', ['bank', 'upi', 'cash', 'card', 'savings', 'other'], true) ? $_POST['account_type'] : 'bank';
            $opening = is_numeric($_POST['opening_balance'] ?? '') ? round((float)$_POST['opening_balance'], 2) : 0.0;
            $isDefault = !empty($_POST['is_default']) ? 1 : 0;
            $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;
            if ($isDefault) {
                $db->prepare('UPDATE finance_accounts SET is_default = 0 WHERE user_id = ?')->execute([$userId]);
            }
            $db->prepare('UPDATE finance_accounts SET name = ?, account_type = ?, opening_balance = ?, is_default = ?, notes = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$name, $accType, $opening, $isDefault, $notes, date('Y-m-d H:i:s'), $id, $userId]);
            respond(true, 'Account updated.');
            break;
        }

        case 'delete_finance_account': {
            $id = trim($_POST['id'] ?? '');
            $db->prepare('DELETE FROM finance_accounts WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
            respond(true, 'Account deleted.');
            break;
        }

        case 'upsert_finance_budget': {
            $category = trim($_POST['category'] ?? '');
            if ($category === '') {
                $category = '_monthly_overall_';
            }
            $monthKey = trim($_POST['month_key'] ?? 'default');
            if ($monthKey !== 'default' && !preg_match('/^\d{4}-\d{2}$/', $monthKey)) {
                $monthKey = 'default';
            }
            $limitRaw = $_POST['limit_inr'] ?? '';
            if (!is_numeric($limitRaw) || (float)$limitRaw <= 0) {
                respond(false, 'Budget limit in INR must be greater than 0.');
            }
            $limit = round((float)$limitRaw, 2);

            $chk = $db->prepare('SELECT id FROM finance_budgets WHERE user_id = ? AND category = ? AND month_key = ? LIMIT 1');
            $chk->execute([$userId, $category, $monthKey]);
            $existingId = $chk->fetchColumn();
            if ($existingId) {
                $db->prepare('UPDATE finance_budgets SET limit_inr = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                   ->execute([$limit, date('Y-m-d H:i:s'), $existingId, $userId]);
            } else {
                $bid = Database::uuid();
                $db->prepare('INSERT INTO finance_budgets (id, user_id, category, month_key, limit_inr) VALUES (?, ?, ?, ?, ?)')
                   ->execute([$bid, $userId, $category, $monthKey, $limit]);
            }
            respond(true, 'Budget saved.');
            break;
        }

        case 'delete_finance_budget': {
            $id = trim($_POST['id'] ?? '');
            $db->prepare('DELETE FROM finance_budgets WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
            respond(true, 'Budget removed.');
            break;
        }

        // --- VAULT SNIPPETS ---
        case 'create_vault_snippet': {
            $title = trim($_POST['title'] ?? '');
            $type = in_array($_POST['type'] ?? '', ['env_var', 'ssh_command', 'sql_snippet', 'credential_ref', 'architecture_note'], true) ? $_POST['type'] : 'architecture_note';
            $content = (string)($_POST['content'] ?? '');
            if ($title === '' || trim($content) === '') respond(false, 'Title and content are required.');
            $projectId = !empty($_POST['project_id']) ? trim($_POST['project_id']) : null;
            if ($projectId !== null) {
                $pChk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                $pChk->execute([$projectId, $userId]);
                if (!$pChk->fetch()) $projectId = null;
            }
            $tags = !empty($_POST['tags']) ? trim($_POST['tags']) : null;

            $vid = Database::uuid();
            $db->prepare('INSERT INTO vault_snippets (id, user_id, title, type, project_id, content, tags) VALUES (?, ?, ?, ?, ?, ?, ?)')
               ->execute([$vid, $userId, $title, $type, $projectId, $content, $tags]);
            respond(true, 'Snippet saved to Vault.');
            break;
        }

        case 'update_vault_snippet': {
            $id = trim($_POST['id'] ?? '');
            $title = trim($_POST['title'] ?? '');
            $type = in_array($_POST['type'] ?? '', ['env_var', 'ssh_command', 'sql_snippet', 'credential_ref', 'architecture_note'], true) ? $_POST['type'] : 'architecture_note';
            $content = (string)($_POST['content'] ?? '');
            if ($id === '' || $title === '' || trim($content) === '') respond(false, 'Title and content are required.');
            $projectId = !empty($_POST['project_id']) ? trim($_POST['project_id']) : null;
            if ($projectId !== null) {
                $pChk = $db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                $pChk->execute([$projectId, $userId]);
                if (!$pChk->fetch()) $projectId = null;
            }
            $tags = !empty($_POST['tags']) ? trim($_POST['tags']) : null;

            $db->prepare('UPDATE vault_snippets SET title = ?, type = ?, project_id = ?, content = ?, tags = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$title, $type, $projectId, $content, $tags, date('Y-m-d H:i:s'), $id, $userId]);
            respond(true, 'Vault snippet updated.');
            break;
        }

        case 'delete_vault_snippet': {
            $id = trim($_POST['id'] ?? '');
            $db->prepare('DELETE FROM vault_snippets WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
            respond(true, 'Snippet deleted.');
            break;
        }

        // --- DAILY JOURNAL LOGS ---
        case 'upsert_daily_log': {
            $logDate = !empty($_POST['log_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['log_date']) ? $_POST['log_date'] : getTodayDate();
            $energy = (int)($_POST['energy_level'] ?? 3);
            if ($energy < 1 || $energy > 5) respond(false, 'Energy level must be between 1 and 5.');
            $win = !empty($_POST['win_of_the_day']) ? trim($_POST['win_of_the_day']) : null;
            $blocker = !empty($_POST['blocker']) ? trim($_POST['blocker']) : null;
            $reflection = !empty($_POST['reflection']) ? trim($_POST['reflection']) : null;
            $now = date('Y-m-d H:i:s');

            $chk = $db->prepare('SELECT id FROM daily_logs WHERE user_id = ? AND log_date = ? LIMIT 1');
            $chk->execute([$userId, $logDate]);
            $eid = $chk->fetchColumn();
            if ($eid) {
                $db->prepare('UPDATE daily_logs SET energy_level = ?, win_of_the_day = ?, blocker = ?, reflection = ?, updated_at = ? WHERE id = ?')
                   ->execute([$energy, $win, $blocker, $reflection, $now, $eid]);
            } else {
                $db->prepare('INSERT INTO daily_logs (id, user_id, log_date, energy_level, win_of_the_day, blocker, reflection, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                   ->execute([Database::uuid(), $userId, $logDate, $energy, $win, $blocker, $reflection, $now, $now]);
            }
            respond(true, 'Daily log saved.');
            break;
        }

        case 'delete_daily_log': {
            $id = trim($_POST['id'] ?? '');
            $db->prepare('DELETE FROM daily_logs WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
            respond(true, 'Daily log deleted.');
            break;
        }

        // --- ACADEMIC TRACKER (IGNOU BCA) ---
        case 'create_academic_item': {
            $code = strtoupper(trim($_POST['course_code'] ?? ''));
            $itemType = in_array($_POST['item_type'] ?? '', ['assignment', 'lab', 'exam', 're_registration'], true) ? $_POST['item_type'] : 'assignment';
            if ($code === '') respond(false, 'Course code is required.');
            $title = !empty($_POST['course_title']) ? trim($_POST['course_title']) : null;
            $semester = max(1, min(12, (int)($_POST['semester'] ?? 1)));
            $dueDate = !empty($_POST['due_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['due_date']) ? $_POST['due_date'] : null;
            $status = in_array($_POST['status'] ?? '', ['pending', 'in_progress', 'submitted', 'completed', 'graded'], true) ? $_POST['status'] : 'pending';
            $score = !empty($_POST['score']) ? trim($_POST['score']) : null;
            $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;

            $aid = Database::uuid();
            $db->prepare('INSERT INTO academic_tracker (id, user_id, course_code, course_title, semester, item_type, due_date, status, score, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
               ->execute([$aid, $userId, $code, $title, $semester, $itemType, $dueDate, $status, $score, $notes]);
            respond(true, 'Academic item added.');
            break;
        }

        case 'update_academic_item': {
            $id = trim($_POST['id'] ?? '');
            $code = strtoupper(trim($_POST['course_code'] ?? ''));
            if ($id === '' || $code === '') respond(false, 'Course code is required.');
            $title = !empty($_POST['course_title']) ? trim($_POST['course_title']) : null;
            $semester = max(1, min(12, (int)($_POST['semester'] ?? 1)));
            $itemType = in_array($_POST['item_type'] ?? '', ['assignment', 'lab', 'exam', 're_registration'], true) ? $_POST['item_type'] : 'assignment';
            $dueDate = !empty($_POST['due_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['due_date']) ? $_POST['due_date'] : null;
            $status = in_array($_POST['status'] ?? '', ['pending', 'in_progress', 'submitted', 'completed', 'graded'], true) ? $_POST['status'] : 'pending';
            $score = !empty($_POST['score']) ? trim($_POST['score']) : null;
            $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;

            $db->prepare('UPDATE academic_tracker SET course_code = ?, course_title = ?, semester = ?, item_type = ?, due_date = ?, status = ?, score = ?, notes = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$code, $title, $semester, $itemType, $dueDate, $status, $score, $notes, date('Y-m-d H:i:s'), $id, $userId]);
            respond(true, 'Academic item updated.');
            break;
        }

        case 'quick_academic_status': {
            $id = trim($_POST['id'] ?? '');
            $status = in_array($_POST['status'] ?? '', ['pending', 'in_progress', 'submitted', 'completed', 'graded'], true) ? $_POST['status'] : 'completed';
            $db->prepare('UPDATE academic_tracker SET status = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$status, date('Y-m-d H:i:s'), $id, $userId]);
            respond(true, 'Status updated.');
            break;
        }

        case 'delete_academic_item': {
            $id = trim($_POST['id'] ?? '');
            $db->prepare('DELETE FROM academic_tracker WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
            respond(true, 'Academic item deleted.');
            break;
        }

        // --- MAINTENANCE LOGS (ASSETS & VEHICLES) ---
        case 'create_maintenance_log': {
            $assetName = trim($_POST['asset_name'] ?? '');
            $serviceType = trim($_POST['service_type'] ?? '');
            if ($assetName === '' || $serviceType === '') respond(false, 'Asset name and service type are required.');
            $metric = !empty($_POST['odometer_or_metric']) ? trim($_POST['odometer_or_metric']) : null;
            $performed = !empty($_POST['performed_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['performed_date']) ? $_POST['performed_date'] : getTodayDate();
            $nextDue = !empty($_POST['next_due_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['next_due_date']) ? $_POST['next_due_date'] : null;
            $cost = isset($_POST['cost_inr']) && $_POST['cost_inr'] !== '' && is_numeric($_POST['cost_inr']) ? round((float)$_POST['cost_inr'], 2) : null;
            $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;

            $mid = Database::uuid();
            $db->prepare('INSERT INTO maintenance_logs (id, user_id, asset_name, service_type, odometer_or_metric, performed_date, next_due_date, cost_inr, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
               ->execute([$mid, $userId, $assetName, $serviceType, $metric, $performed, $nextDue, $cost, $notes]);
            respond(true, 'Maintenance log added.');
            break;
        }

        case 'update_maintenance_log': {
            $id = trim($_POST['id'] ?? '');
            $assetName = trim($_POST['asset_name'] ?? '');
            $serviceType = trim($_POST['service_type'] ?? '');
            if ($id === '' || $assetName === '' || $serviceType === '') respond(false, 'Asset name and service type are required.');
            $metric = !empty($_POST['odometer_or_metric']) ? trim($_POST['odometer_or_metric']) : null;
            $performed = !empty($_POST['performed_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['performed_date']) ? $_POST['performed_date'] : getTodayDate();
            $nextDue = !empty($_POST['next_due_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['next_due_date']) ? $_POST['next_due_date'] : null;
            $cost = isset($_POST['cost_inr']) && $_POST['cost_inr'] !== '' && is_numeric($_POST['cost_inr']) ? round((float)$_POST['cost_inr'], 2) : null;
            $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;

            $db->prepare('UPDATE maintenance_logs SET asset_name = ?, service_type = ?, odometer_or_metric = ?, performed_date = ?, next_due_date = ?, cost_inr = ?, notes = ?, updated_at = ? WHERE id = ? AND user_id = ?')
               ->execute([$assetName, $serviceType, $metric, $performed, $nextDue, $cost, $notes, date('Y-m-d H:i:s'), $id, $userId]);
            respond(true, 'Maintenance log updated.');
            break;
        }

        case 'delete_maintenance_log': {
            $id = trim($_POST['id'] ?? '');
            $db->prepare('DELETE FROM maintenance_logs WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
            respond(true, 'Maintenance log deleted.');
            break;
        }

        default:
            respond(false, 'Unknown action: ' . e($action));
    }
} catch (PDOException $e) {
    error_log('Database action error: ' . $e->getMessage());
    respond(false, 'A database error occurred while processing your request.');
}
