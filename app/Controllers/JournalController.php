<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\JournalModel;

class JournalController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $todayDate = \getTodayDate();
        $selectedDate = trim((string)($_GET['date'] ?? ''));
        if ($selectedDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
            $selectedDate = '';
        }
        $energyFilter = isset($_GET['energy']) && $_GET['energy'] !== '' ? (int)$_GET['energy'] : 0;
        if ($energyFilter < 1 || $energyFilter > 5) {
            $energyFilter = 0;
        }
        $editorDate = $selectedDate !== '' ? $selectedDate : $todayDate;

        $data = (new JournalModel($this->db))->getPageData((string)$user['id'], $editorDate, $selectedDate, $energyFilter);

        $energyDots = static function (int $level): string {
            $out = '';
            for ($i = 1; $i <= 5; $i++) {
                $filled = $i <= $level ? 'bg-zinc-900 dark:bg-white' : 'bg-zinc-200 dark:bg-zinc-800';
                $out .= '<span class="inline-block w-2 h-2 rounded-full ' . $filled . '"></span>';
            }
            return $out;
        };

        $this->view('journal/index', [
            'todayDate' => $todayDate,
            'selectedDate' => $selectedDate,
            'energyFilter' => $energyFilter,
            'editorDate' => $editorDate,
            'editorLog' => $data['editorLog'],
            'logs' => $data['logs'],
            'recentRows' => array_fill(0, $data['recentCount14'], true),
            'avgEnergy14' => $data['avgEnergy14'],
            'totalLogsCount' => $data['totalLogsCount'],
            'energyLabels' => [1 => 'Drained (1/5)', 2 => 'Low (2/5)', 3 => 'Steady (3/5)', 4 => 'High (4/5)', 5 => 'Peak (5/5)'],
            'energyDots' => $energyDots,
        ], [
            'activeNav' => 'journal',
            'pageTitle' => 'Daily Journal & Energy',
        ]);
    }

    public function handleAction(string $action, array $user): bool
    {
        $userId = (string)$user['id'];
        switch ($action) {
            case 'upsert_daily_log': {
                $logDate = !empty($_POST['log_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['log_date']) ? $_POST['log_date'] : \getTodayDate();
                $energy = (int)($_POST['energy_level'] ?? 3);
                if ($energy < 1 || $energy > 5) $this->respond(false, 'Energy level must be between 1 and 5.');
                $win = !empty($_POST['win_of_the_day']) ? trim($_POST['win_of_the_day']) : null;
                $blocker = !empty($_POST['blocker']) ? trim($_POST['blocker']) : null;
                $reflection = !empty($_POST['reflection']) ? trim($_POST['reflection']) : null;
                $now = date('Y-m-d H:i:s');
                $chk = $this->db->prepare('SELECT id FROM daily_logs WHERE user_id = ? AND log_date = ? LIMIT 1');
                $chk->execute([$userId, $logDate]);
                $eid = $chk->fetchColumn();
                if ($eid) {
                    $this->db->prepare('UPDATE daily_logs SET energy_level = ?, win_of_the_day = ?, blocker = ?, reflection = ?, updated_at = ? WHERE id = ?')
                             ->execute([$energy, $win, $blocker, $reflection, $now, $eid]);
                } else {
                    $this->db->prepare('INSERT INTO daily_logs (id, user_id, log_date, energy_level, win_of_the_day, blocker, reflection, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                             ->execute([\Database::uuid(), $userId, $logDate, $energy, $win, $blocker, $reflection, $now, $now]);
                }
                $this->respond(true, 'Daily log saved.');
                return true;
            }
            case 'delete_daily_log': {
                $this->db->prepare('DELETE FROM daily_logs WHERE id = ? AND user_id = ?')->execute([trim($_POST['id'] ?? ''), $userId]);
                $this->respond(true, 'Daily log deleted.');
                return true;
            }
        }
        return false;
    }
}
