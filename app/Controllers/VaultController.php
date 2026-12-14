<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\ProjectModel;
use App\Models\VaultModel;

class VaultController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $userId = (string)$user['id'];
        $typeFilter = $_GET['type'] ?? 'all';
        if (!in_array($typeFilter, ['all', 'env_var', 'ssh_command', 'sql_snippet', 'credential_ref', 'architecture_note'], true)) {
            $typeFilter = 'all';
        }
        $projectFilter = trim((string)($_GET['project_id'] ?? ''));
        $search = trim((string)($_GET['q'] ?? ''));

        $snippets = (new VaultModel($this->db))->searchWithCounts($userId, $typeFilter, $projectFilter, $search);
        $userProjects = (new ProjectModel($this->db))->getAllSimple($userId, false);

        $this->view('vault/index', [
            'typeFilter' => $typeFilter,
            'projectFilter' => $projectFilter,
            'search' => $search,
            'snippets' => $snippets,
            'userProjects' => $userProjects,
            'typeLabels' => [
                'env_var' => 'Env Var',
                'ssh_command' => 'SSH / Shell',
                'sql_snippet' => 'SQL',
                'credential_ref' => 'Credential Ref',
                'architecture_note' => 'Arch Note',
            ],
        ], [
            'activeNav' => 'vault',
            'pageTitle' => 'Vault & Snippets',
        ]);
    }

    public function handleAction(string $action, array $user): bool
    {
        $userId = (string)$user['id'];
        switch ($action) {
            case 'create_vault_snippet': {
                $title = trim($_POST['title'] ?? '');
                $type = in_array($_POST['type'] ?? '', ['env_var', 'ssh_command', 'sql_snippet', 'credential_ref', 'architecture_note'], true) ? $_POST['type'] : 'architecture_note';
                $content = (string)($_POST['content'] ?? '');
                if ($title === '' || trim($content) === '') $this->respond(false, 'Title and content are required.');
                $projectId = !empty($_POST['project_id']) ? trim($_POST['project_id']) : null;
                if ($projectId !== null) {
                    $pChk = $this->db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                    $pChk->execute([$projectId, $userId]);
                    if (!$pChk->fetch()) $projectId = null;
                }
                $tags = !empty($_POST['tags']) ? trim($_POST['tags']) : null;
                $this->db->prepare('INSERT INTO vault_snippets (id, user_id, title, type, project_id, content, tags) VALUES (?, ?, ?, ?, ?, ?, ?)')
                         ->execute([\Database::uuid(), $userId, $title, $type, $projectId, $content, $tags]);
                $this->respond(true, 'Snippet saved to Vault.');
                return true;
            }
            case 'update_vault_snippet': {
                $id = trim($_POST['id'] ?? '');
                $title = trim($_POST['title'] ?? '');
                $type = in_array($_POST['type'] ?? '', ['env_var', 'ssh_command', 'sql_snippet', 'credential_ref', 'architecture_note'], true) ? $_POST['type'] : 'architecture_note';
                $content = (string)($_POST['content'] ?? '');
                if ($id === '' || $title === '' || trim($content) === '') $this->respond(false, 'Title and content are required.');
                $projectId = !empty($_POST['project_id']) ? trim($_POST['project_id']) : null;
                if ($projectId !== null) {
                    $pChk = $this->db->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
                    $pChk->execute([$projectId, $userId]);
                    if (!$pChk->fetch()) $projectId = null;
                }
                $tags = !empty($_POST['tags']) ? trim($_POST['tags']) : null;
                $this->db->prepare('UPDATE vault_snippets SET title = ?, type = ?, project_id = ?, content = ?, tags = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                         ->execute([$title, $type, $projectId, $content, $tags, date('Y-m-d H:i:s'), $id, $userId]);
                $this->respond(true, 'Vault snippet updated.');
                return true;
            }
            case 'delete_vault_snippet': {
                $this->db->prepare('DELETE FROM vault_snippets WHERE id = ? AND user_id = ?')->execute([trim($_POST['id'] ?? ''), $userId]);
                $this->respond(true, 'Snippet deleted.');
                return true;
            }
        }
        return false;
    }
}
