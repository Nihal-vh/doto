<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\ContactModel;
use App\Models\ProjectModel;

class ContactsController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $userId = (string)$user['id'];
        $contextFilter = $_GET['context'] ?? 'all';
        if (!in_array($contextFilter, ['all', 'syntista', 'freelance', 'college', 'personal'], true)) {
            $contextFilter = 'all';
        }
        $projectFilter = trim((string)($_GET['project_id'] ?? ''));
        $search = trim((string)($_GET['q'] ?? ''));

        $data = (new ContactModel($this->db))->getFilteredWithCounts($userId, $contextFilter, $projectFilter, $search);
        $userProjects = (new ProjectModel($this->db))->getAllSimple($userId, false);

        $this->view('contacts/index', [
            'contextFilter' => $contextFilter,
            'projectFilter' => $projectFilter,
            'search' => $search,
            'contacts' => $data['contacts'],
            'counts' => $data['counts'],
            'userProjects' => $userProjects,
        ], [
            'activeNav' => 'contacts',
            'pageTitle' => 'Contacts',
        ]);
    }

    public function handleAction(string $action, array $user): bool
    {
        $userId = (string)$user['id'];
        switch ($action) {
            case 'create_contact': {
                $cName = trim($_POST['name'] ?? '');
                if ($cName === '') $this->respond(false, 'Contact name is required.');
                $role = !empty($_POST['role']) ? trim($_POST['role']) : null;
                $context = in_array($_POST['context'] ?? '', ['syntista', 'freelance', 'college', 'personal'], true) ? $_POST['context'] : 'personal';
                $handle = !empty($_POST['phone_or_handle']) ? trim($_POST['phone_or_handle']) : null;
                $projectId = !empty($_POST['project_id']) ? trim($_POST['project_id']) : null;
                if ($projectId !== null) {
                    $pChk = $this->db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                    $pChk->execute([$projectId, $userId]);
                    if (!$pChk->fetch()) $projectId = null;
                }
                $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;
                $lastContacted = !empty($_POST['last_contacted']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['last_contacted']) ? $_POST['last_contacted'] : null;
                $this->db->prepare('INSERT INTO contacts (id, user_id, name, role, context, phone_or_handle, project_id, notes, last_contacted) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                         ->execute([\Database::uuid(), $userId, $cName, $role, $context, $handle, $projectId, $notes, $lastContacted]);
                $this->respond(true, 'Contact added.');
                return true;
            }
            case 'update_contact': {
                $id = trim($_POST['id'] ?? '');
                $cName = trim($_POST['name'] ?? '');
                if ($id === '' || $cName === '') $this->respond(false, 'Contact name is required.');
                $role = !empty($_POST['role']) ? trim($_POST['role']) : null;
                $context = in_array($_POST['context'] ?? '', ['syntista', 'freelance', 'college', 'personal'], true) ? $_POST['context'] : 'personal';
                $handle = !empty($_POST['phone_or_handle']) ? trim($_POST['phone_or_handle']) : null;
                $projectId = !empty($_POST['project_id']) ? trim($_POST['project_id']) : null;
                if ($projectId !== null) {
                    $pChk = $this->db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                    $pChk->execute([$projectId, $userId]);
                    if (!$pChk->fetch()) $projectId = null;
                }
                $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;
                $lastContacted = !empty($_POST['last_contacted']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['last_contacted']) ? $_POST['last_contacted'] : null;
                $this->db->prepare('UPDATE contacts SET name = ?, role = ?, context = ?, phone_or_handle = ?, project_id = ?, notes = ?, last_contacted = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                         ->execute([$cName, $role, $context, $handle, $projectId, $notes, $lastContacted, date('Y-m-d H:i:s'), $id, $userId]);
                $this->respond(true, 'Contact updated.');
                return true;
            }
            case 'touch_contact': {
                $this->db->prepare('UPDATE contacts SET last_contacted = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                         ->execute([\getTodayDate(), date('Y-m-d H:i:s'), trim($_POST['id'] ?? ''), $userId]);
                $this->respond(true, 'Marked contacted today.');
                return true;
            }
            case 'delete_contact': {
                $this->db->prepare('DELETE FROM contacts WHERE id = ? AND user_id = ?')->execute([trim($_POST['id'] ?? ''), $userId]);
                $this->respond(true, 'Contact removed.');
                return true;
            }
        }
        return false;
    }
}
