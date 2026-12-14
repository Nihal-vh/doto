<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\ReadingModel;

class ReadingsController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $statusFilter = $_GET['status'] ?? 'reading';
        $data = (new ReadingModel($this->db))->getByStatusWithCounts((string)$user['id'], $statusFilter);

        $this->view('readings/index', [
            'statusFilter' => $statusFilter,
            'readings' => $data['readings'],
            'counts' => $data['counts'],
        ], [
            'activeNav' => 'readings',
            'pageTitle' => 'Readings',
        ]);
    }

    public function handleAction(string $action, array $user): bool
    {
        $userId = (string)$user['id'];
        switch ($action) {
            case 'create_reading': {
                $title = trim($_POST['title'] ?? '');
                if (empty($title)) $this->respond(false, 'Book/Article title is required.');
                $author = !empty($_POST['author']) ? trim($_POST['author']) : null;
                $coverUrl = !empty($_POST['cover_url']) ? trim($_POST['cover_url']) : null;
                if (!empty($_FILES['cover_file']['name']) && $_FILES['cover_file']['error'] === UPLOAD_ERR_OK) {
                    $ext = strtolower(pathinfo($_FILES['cover_file']['name'], PATHINFO_EXTENSION));
                    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'];
                    if (in_array($ext, $allowed, true)) {
                        $uploadDir = APP_ROOT . '/uploads/covers/';
                        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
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
                $this->db->prepare('INSERT INTO reading_items (id, user_id, title, author, cover_url, total_pages, current_page, status, format, next_reading_goal) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                         ->execute([\Database::uuid(), $userId, $title, $author, $coverUrl, $totalPages, $currentPage, $status, $format, $nextGoal]);
                $this->respond(true, 'Reading item added.');
                return true;
            }
            case 'update_reading': {
                $id = $_POST['id'] ?? '';
                $stmt = $this->db->prepare('SELECT * FROM reading_items WHERE id = ? AND user_id = ?');
                $stmt->execute([$id, $userId]);
                $existing = $stmt->fetch();
                if (!$existing) $this->respond(false, 'Reading item not found.');

                $title = !empty($_POST['title']) ? trim($_POST['title']) : $existing['title'];
                $author = array_key_exists('author', $_POST) ? (trim($_POST['author']) ?: null) : $existing['author'];
                $format = !empty($_POST['format']) ? $_POST['format'] : $existing['format'];
                $currentPage = isset($_POST['current_page']) ? (int)$_POST['current_page'] : (int)$existing['current_page'];
                $totalPages = isset($_POST['total_pages']) && $_POST['total_pages'] !== '' ? (int)$_POST['total_pages'] : $existing['total_pages'];
                $status = in_array($_POST['status'] ?? '', ['reading', 'completed', 'want_to_read'], true) ? $_POST['status'] : $existing['status'];
                $nextGoal = array_key_exists('next_reading_goal', $_POST) ? (trim($_POST['next_reading_goal']) ?: null) : $existing['next_reading_goal'];
                $coverUrl = array_key_exists('cover_url', $_POST) ? (trim($_POST['cover_url']) ?: null) : $existing['cover_url'];

                if (!empty($_FILES['cover_file']['name']) && $_FILES['cover_file']['error'] === UPLOAD_ERR_OK) {
                    $ext = strtolower(pathinfo($_FILES['cover_file']['name'], PATHINFO_EXTENSION));
                    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'];
                    if (in_array($ext, $allowed, true)) {
                        $uploadDir = APP_ROOT . '/uploads/covers/';
                        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
                        $filename = 'cover_' . bin2hex(random_bytes(8)) . '.' . $ext;
                        if (move_uploaded_file($_FILES['cover_file']['tmp_name'], $uploadDir . $filename)) {
                            $coverUrl = 'uploads/covers/' . $filename;
                        }
                    }
                }
                if ($totalPages && $currentPage >= $totalPages) {
                    $status = 'completed';
                }
                $this->db->prepare('UPDATE reading_items SET title = ?, author = ?, cover_url = ?, format = ?, current_page = ?, total_pages = ?, status = ?, next_reading_goal = ? WHERE id = ? AND user_id = ?')
                         ->execute([$title, $author, $coverUrl, $format, $currentPage, $totalPages, $status, $nextGoal, $id, $userId]);
                $this->respond(true, 'Reading progress saved.');
                return true;
            }
            case 'delete_reading': {
                $this->db->prepare('DELETE FROM reading_items WHERE id = ? AND user_id = ?')->execute([$_POST['id'] ?? '', $userId]);
                $this->respond(true, 'Reading item removed.');
                return true;
            }
        }
        return false;
    }
}
