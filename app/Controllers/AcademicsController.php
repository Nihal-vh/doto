<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\AcademicModel;

class AcademicsController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $todayDate = \getTodayDate();
        $semesterFilter = isset($_GET['semester']) && $_GET['semester'] !== '' ? (int)$_GET['semester'] : 0;
        if ($semesterFilter < 1 || $semesterFilter > 12) $semesterFilter = 0;
        $typeFilter = $_GET['item_type'] ?? 'all';
        if (!in_array($typeFilter, ['all', 'assignment', 'lab', 'exam', 're_registration'], true)) $typeFilter = 'all';
        $statusFilter = $_GET['status'] ?? 'all';
        if (!in_array($statusFilter, ['all', 'pending', 'in_progress', 'submitted', 'completed', 'graded'], true)) $statusFilter = 'all';

        $data = (new AcademicModel($this->db))->getPageData((string)$user['id'], $semesterFilter, $typeFilter, $statusFilter, $todayDate);

        $buildUrl = static function (array $overrides) use ($semesterFilter, $typeFilter, $statusFilter): string {
            $q = [
                'semester' => $overrides['semester'] ?? ($semesterFilter > 0 ? (string)$semesterFilter : ''),
                'item_type' => $overrides['item_type'] ?? $typeFilter,
                'status' => $overrides['status'] ?? $statusFilter,
            ];
            $parts = [];
            if ($q['semester'] !== '' && (int)$q['semester'] > 0) $parts['semester'] = $q['semester'];
            if ($q['item_type'] !== 'all') $parts['item_type'] = $q['item_type'];
            if ($q['status'] !== 'all') $parts['status'] = $q['status'];
            return 'academics.php' . ($parts ? '?' . http_build_query($parts) : '');
        };

        $this->view('academics/index', [
            'todayDate' => $todayDate,
            'next7Date' => $data['next7Date'],
            'semesterFilter' => $semesterFilter,
            'typeFilter' => $typeFilter,
            'statusFilter' => $statusFilter,
            'items' => $data['items'],
            'semestersPresent' => $data['semestersPresent'],
            'counts' => $data['counts'],
            'typeLabels' => ['assignment' => 'Assignment', 'lab' => 'Lab', 'exam' => 'TEE / Exam', 're_registration' => 'Re-registration'],
            'statusLabels' => ['pending' => 'Pending', 'in_progress' => 'In Progress', 'submitted' => 'Submitted', 'completed' => 'Completed', 'graded' => 'Graded'],
            'buildUrl' => $buildUrl,
        ], [
            'activeNav' => 'academics',
            'pageTitle' => 'Academic Tracker (IGNOU BCA)',
        ]);
    }

    public function handleAction(string $action, array $user): bool
    {
        $userId = (string)$user['id'];
        switch ($action) {
            case 'create_academic_item': {
                $code = strtoupper(trim($_POST['course_code'] ?? ''));
                $itemType = in_array($_POST['item_type'] ?? '', ['assignment', 'lab', 'exam', 're_registration'], true) ? $_POST['item_type'] : 'assignment';
                if ($code === '') $this->respond(false, 'Course code is required.');
                $title = !empty($_POST['course_title']) ? trim($_POST['course_title']) : null;
                $semester = max(1, min(12, (int)($_POST['semester'] ?? 1)));
                $dueDate = !empty($_POST['due_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['due_date']) ? $_POST['due_date'] : null;
                $status = in_array($_POST['status'] ?? '', ['pending', 'in_progress', 'submitted', 'completed', 'graded'], true) ? $_POST['status'] : 'pending';
                $score = !empty($_POST['score']) ? trim($_POST['score']) : null;
                $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;
                $this->db->prepare('INSERT INTO academic_tracker (id, user_id, course_code, course_title, semester, item_type, due_date, status, score, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                         ->execute([\Database::uuid(), $userId, $code, $title, $semester, $itemType, $dueDate, $status, $score, $notes]);
                $this->respond(true, 'Academic item added.');
                return true;
            }
            case 'update_academic_item': {
                $id = trim($_POST['id'] ?? '');
                $code = strtoupper(trim($_POST['course_code'] ?? ''));
                if ($id === '' || $code === '') $this->respond(false, 'Course code is required.');
                $title = !empty($_POST['course_title']) ? trim($_POST['course_title']) : null;
                $semester = max(1, min(12, (int)($_POST['semester'] ?? 1)));
                $itemType = in_array($_POST['item_type'] ?? '', ['assignment', 'lab', 'exam', 're_registration'], true) ? $_POST['item_type'] : 'assignment';
                $dueDate = !empty($_POST['due_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['due_date']) ? $_POST['due_date'] : null;
                $status = in_array($_POST['status'] ?? '', ['pending', 'in_progress', 'submitted', 'completed', 'graded'], true) ? $_POST['status'] : 'pending';
                $score = !empty($_POST['score']) ? trim($_POST['score']) : null;
                $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;
                $this->db->prepare('UPDATE academic_tracker SET course_code = ?, course_title = ?, semester = ?, item_type = ?, due_date = ?, status = ?, score = ?, notes = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                         ->execute([$code, $title, $semester, $itemType, $dueDate, $status, $score, $notes, date('Y-m-d H:i:s'), $id, $userId]);
                $this->respond(true, 'Academic item updated.');
                return true;
            }
            case 'quick_academic_status': {
                $id = trim($_POST['id'] ?? '');
                $status = in_array($_POST['status'] ?? '', ['pending', 'in_progress', 'submitted', 'completed', 'graded'], true) ? $_POST['status'] : 'completed';
                $this->db->prepare('UPDATE academic_tracker SET status = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                         ->execute([$status, date('Y-m-d H:i:s'), $id, $userId]);
                $this->respond(true, 'Status updated.');
                return true;
            }
            case 'delete_academic_item': {
                $this->db->prepare('DELETE FROM academic_tracker WHERE id = ? AND user_id = ?')->execute([trim($_POST['id'] ?? ''), $userId]);
                $this->respond(true, 'Academic item deleted.');
                return true;
            }
        }
        return false;
    }
}
