<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\MaintenanceModel;

class MaintenanceController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $todayDate = \getTodayDate();
        $assetFilter = trim((string)($_GET['asset'] ?? ''));
        $dueFilter = $_GET['due'] ?? 'all';
        if (!in_array($dueFilter, ['all', 'upcoming'], true)) $dueFilter = 'all';

        $data = (new MaintenanceModel($this->db))->getPageData((string)$user['id'], $assetFilter, $dueFilter);

        $formatInr = static function (float $amount): string {
            return '₹' . number_format($amount, 2);
        };

        $this->view('maintenance/index', [
            'todayDate' => $todayDate,
            'next14Date' => $data['next14Date'],
            'assetFilter' => $assetFilter,
            'dueFilter' => $dueFilter,
            'logs' => $data['logs'],
            'assetGroups' => $data['assetGroups'],
            'allRows' => array_fill(0, $data['allRowsCount'], true),
            'totalSpendInr' => $data['totalSpendInr'],
            'filteredSpendInr' => $data['filteredSpendInr'],
            'upcomingCount' => $data['upcomingCount'],
            'formatInr' => $formatInr,
        ], [
            'activeNav' => 'maintenance',
            'pageTitle' => 'Asset & Vehicle Maintenance',
        ]);
    }

    public function handleAction(string $action, array $user): bool
    {
        $userId = (string)$user['id'];
        switch ($action) {
            case 'create_maintenance_log': {
                $assetName = trim($_POST['asset_name'] ?? '');
                $serviceType = trim($_POST['service_type'] ?? '');
                if ($assetName === '' || $serviceType === '') $this->respond(false, 'Asset name and service type are required.');
                $metric = !empty($_POST['odometer_or_metric']) ? trim($_POST['odometer_or_metric']) : null;
                $performed = !empty($_POST['performed_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['performed_date']) ? $_POST['performed_date'] : \getTodayDate();
                $nextDue = !empty($_POST['next_due_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['next_due_date']) ? $_POST['next_due_date'] : null;
                $cost = isset($_POST['cost_inr']) && $_POST['cost_inr'] !== '' && is_numeric($_POST['cost_inr']) ? round((float)$_POST['cost_inr'], 2) : null;
                $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;
                $this->db->prepare('INSERT INTO maintenance_logs (id, user_id, asset_name, service_type, odometer_or_metric, performed_date, next_due_date, cost_inr, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                         ->execute([\Database::uuid(), $userId, $assetName, $serviceType, $metric, $performed, $nextDue, $cost, $notes]);
                $this->respond(true, 'Maintenance log added.');
                return true;
            }
            case 'update_maintenance_log': {
                $id = trim($_POST['id'] ?? '');
                $assetName = trim($_POST['asset_name'] ?? '');
                $serviceType = trim($_POST['service_type'] ?? '');
                if ($id === '' || $assetName === '' || $serviceType === '') $this->respond(false, 'Asset name and service type are required.');
                $metric = !empty($_POST['odometer_or_metric']) ? trim($_POST['odometer_or_metric']) : null;
                $performed = !empty($_POST['performed_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['performed_date']) ? $_POST['performed_date'] : \getTodayDate();
                $nextDue = !empty($_POST['next_due_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['next_due_date']) ? $_POST['next_due_date'] : null;
                $cost = isset($_POST['cost_inr']) && $_POST['cost_inr'] !== '' && is_numeric($_POST['cost_inr']) ? round((float)$_POST['cost_inr'], 2) : null;
                $notes = !empty($_POST['notes']) ? trim($_POST['notes']) : null;
                $this->db->prepare('UPDATE maintenance_logs SET asset_name = ?, service_type = ?, odometer_or_metric = ?, performed_date = ?, next_due_date = ?, cost_inr = ?, notes = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                         ->execute([$assetName, $serviceType, $metric, $performed, $nextDue, $cost, $notes, date('Y-m-d H:i:s'), $id, $userId]);
                $this->respond(true, 'Maintenance log updated.');
                return true;
            }
            case 'delete_maintenance_log': {
                $this->db->prepare('DELETE FROM maintenance_logs WHERE id = ? AND user_id = ?')->execute([trim($_POST['id'] ?? ''), $userId]);
                $this->respond(true, 'Maintenance log deleted.');
                return true;
            }
        }
        return false;
    }
}
