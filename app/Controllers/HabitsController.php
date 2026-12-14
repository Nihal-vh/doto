<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\HabitModel;
use App\Models\SleepModel;

class HabitsController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $userId = (string)$user['id'];
        $today = \getTodayDate();
        $yesterday = \getYesterdayDate();
        $selectedDate = trim((string)($_GET['date'] ?? $today));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate)) {
            $selectedDate = $today;
        }

        $habitModel = new HabitModel($this->db);
        $habits = $habitModel->getActive($userId);
        $rangeStart = date('Y-m-d', strtotime($today . ' -30 days'));
        $allLogs = $habitModel->getLogsForRange($userId, $rangeStart, $selectedDate);

        $logsByHabitDate = [];
        $missedTimeline = [];
        foreach ($allLogs as $log) {
            $logsByHabitDate[$log['habit_id']][$log['log_date']] = $log;
            if ($log['status'] === 'missed') {
                $missedTimeline[] = $log;
            }
        }
        $habitNameMap = [];
        foreach ($habits as $h) {
            $habitNameMap[$h['id']] = $h['title'];
        }
        $last14Days = [];
        for ($i = 13; $i >= 0; $i--) {
            $last14Days[] = date('Y-m-d', strtotime($today . " -{$i} days"));
        }
        $doneSelected = 0;
        $missedSelected = 0;
        foreach ($habits as $h) {
            $st = $logsByHabitDate[$h['id']][$selectedDate]['status'] ?? '';
            if ($st === 'done') $doneSelected++;
            elseif ($st === 'missed') $missedSelected++;
        }

        $sleepLogs = (new SleepModel($this->db))->getRecent($userId, 14);
        $userPrefs = !empty($user['preferences']) ? (json_decode((string)$user['preferences'], true) ?: []) : [];
        $sleepTarget = (string)($userPrefs['sleep_target'] ?? '22:30');
        $todaySleepLog = null;
        foreach ($sleepLogs as $sl) {
            if ($sl['sleep_date'] === $selectedDate) {
                $todaySleepLog = $sl;
                break;
            }
        }

        $this->view('habits/index', [
            'today' => $today,
            'yesterday' => $yesterday,
            'selectedDate' => $selectedDate,
            'habits' => $habits,
            'logsByHabitDate' => $logsByHabitDate,
            'missedTimeline' => $missedTimeline,
            'habitNameMap' => $habitNameMap,
            'last14Days' => $last14Days,
            'doneSelected' => $doneSelected,
            'missedSelected' => $missedSelected,
            'sleepLogs' => $sleepLogs,
            'sleepTarget' => $sleepTarget,
            'todaySleepLog' => $todaySleepLog,
        ], [
            'activeNav' => 'habits',
            'pageTitle' => 'Daily Habits',
        ]);
    }

    public function handleAction(string $action, array $user): bool
    {
        $userId = (string)$user['id'];
        switch ($action) {
            case 'create_habit': {
                $title = trim($_POST['title'] ?? '');
                if ($title === '') $this->respond(false, 'Habit name is required.');
                $targetTime = !empty($_POST['target_time']) ? trim($_POST['target_time']) : null;
                $category = in_array($_POST['category'] ?? '', ['morning', 'health', 'focus', 'learning', 'routine'], true) ? $_POST['category'] : 'routine';
                $hid = (new HabitModel($this->db))->create($userId, $title, $targetTime, $category);
                $this->respond(true, 'Daily habit added.', ['id' => $hid]);
                return true;
            }
            case 'update_habit': {
                $id = $_POST['id'] ?? '';
                $title = trim($_POST['title'] ?? '');
                if ($title === '') $this->respond(false, 'Habit name cannot be empty.');
                $targetTime = !empty($_POST['target_time']) ? trim($_POST['target_time']) : null;
                $category = in_array($_POST['category'] ?? '', ['morning', 'health', 'focus', 'learning', 'routine'], true) ? $_POST['category'] : 'routine';
                $isActive = array_key_exists('is_active', $_POST) ? (!empty($_POST['is_active']) ? 1 : 0) : 1;
                $this->db->prepare('UPDATE habits SET title = ?, target_time = ?, category = ?, is_active = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                         ->execute([$title, $targetTime, $category, $isActive, date('Y-m-d H:i:s'), $id, $userId]);
                $this->respond(true, 'Habit updated.');
                return true;
            }
            case 'delete_habit': {
                (new HabitModel($this->db))->delete($_POST['id'] ?? '', $userId);
                $this->respond(true, 'Habit removed.');
                return true;
            }
            case 'log_habit': {
                $habitId = trim($_POST['habit_id'] ?? '');
                $logDate = trim($_POST['log_date'] ?? \getTodayDate());
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $logDate)) $logDate = \getTodayDate();
                $status = ($_POST['status'] ?? 'done') === 'missed' ? 'missed' : 'done';
                $missReason = trim($_POST['miss_reason'] ?? '');
                if ($status === 'missed' && $missReason === '') {
                    $this->respond(false, 'Please add a short reason for missing this habit.');
                }
                $ok = (new HabitModel($this->db))->logDay($habitId, $userId, $logDate, $status, $status === 'missed' ? $missReason : null);
                if (!$ok) $this->respond(false, 'Invalid habit.');
                $this->respond(true, $status === 'done' ? 'Checked in for the day!' : 'Logged as missed with reason.');
                return true;
            }
            case 'clear_habit_log': {
                $habitId = trim($_POST['habit_id'] ?? '');
                $logDate = trim($_POST['log_date'] ?? \getTodayDate());
                $this->db->prepare('DELETE FROM habit_logs WHERE habit_id = ? AND log_date = ? AND user_id = ?')
                         ->execute([$habitId, $logDate, $userId]);
                $this->respond(true, 'Check-in cleared.');
                return true;
            }
            case 'log_sleep': {
                $sleepDate = trim($_POST['sleep_date'] ?? '');
                $bedtime = trim($_POST['bedtime'] ?? '');
                $wakeTime = trim($_POST['wake_time'] ?? '');
                $note = !empty($_POST['note']) ? trim($_POST['note']) : null;
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sleepDate)) {
                    $hr = (int)date('G');
                    $sleepDate = $hr < 5 ? \getYesterdayDate() : \getTodayDate();
                }
                if (!preg_match('/^\d{2}:\d{2}$/', $bedtime)) {
                    $this->respond(false, 'Please provide a valid bedtime (HH:MM).');
                }
                $validWake = preg_match('/^\d{2}:\d{2}$/', $wakeTime) ? $wakeTime : null;
                (new SleepModel($this->db))->saveSleep($userId, $sleepDate, $bedtime, $validWake, $note);
                $pretty = date('g:i A', strtotime($sleepDate . ' ' . $bedtime));
                $this->respond(true, 'Sleep started at ' . $pretty . '. Wake-up check-in is queued!');
                return true;
            }
            case 'log_wakeup': {
                $sleepDate = trim($_POST['sleep_date'] ?? '');
                $wakeTime = trim($_POST['wake_time'] ?? '');
                if (!preg_match('/^\d{2}:\d{2}$/', $wakeTime)) {
                    $this->respond(false, 'Please provide a valid wake-up time (HH:MM).');
                }
                $row = null;
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $sleepDate)) {
                    $s = $this->db->prepare('SELECT * FROM sleep_logs WHERE user_id = ? AND sleep_date = ? LIMIT 1');
                    $s->execute([$userId, $sleepDate]);
                    $row = $s->fetch() ?: null;
                }
                if (!$row) {
                    $s = $this->db->prepare('SELECT * FROM sleep_logs WHERE user_id = ? AND wake_time IS NULL ORDER BY sleep_date DESC LIMIT 1');
                    $s->execute([$userId]);
                    $row = $s->fetch() ?: null;
                }
                $now = date('Y-m-d H:i:s');
                $prettyWake = date('g:i A', strtotime('2026-01-01 ' . $wakeTime));
                if ($row) {
                    $this->db->prepare('UPDATE sleep_logs SET wake_time = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                             ->execute([$wakeTime, $now, $row['id'], $userId]);
                    [$bh, $bm] = array_map('intval', explode(':', $row['bedtime']));
                    [$wh, $wm] = array_map('intval', explode(':', $wakeTime));
                    $bMin = $bh * 60 + $bm;
                    $wMin = $wh * 60 + $wm;
                    if ($wMin <= $bMin) $wMin += 1440;
                    $dur = $wMin - $bMin;
                    $durStr = intdiv($dur, 60) . 'h ' . ($dur % 60) . 'm';
                    $this->respond(true, "Good morning! Woke up at {$prettyWake} ({$durStr} sleep).");
                } else {
                    $targetDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $sleepDate) ? $sleepDate : \getYesterdayDate();
                    $this->db->prepare('INSERT INTO sleep_logs (id, user_id, sleep_date, bedtime, wake_time, logged_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                             ->execute([\Database::uuid(), $userId, $targetDate, '23:00', $wakeTime, $now, $now, $now]);
                    $this->respond(true, "Good morning! Wake-up logged at {$prettyWake}.");
                }
                return true;
            }
            case 'set_sleep_target': {
                $target = trim($_POST['sleep_target'] ?? '22:30');
                if (!preg_match('/^\d{2}:\d{2}$/', $target)) $this->respond(false, 'Please select a valid target bedtime.');
                $uStmt = $this->db->prepare('SELECT preferences FROM users WHERE id = ? LIMIT 1');
                $uStmt->execute([$userId]);
                $raw = $uStmt->fetchColumn();
                $prefs = $raw ? json_decode((string)$raw, true) : [];
                if (!is_array($prefs)) $prefs = [];
                $prefs['sleep_target'] = $target;
                $this->db->prepare('UPDATE users SET preferences = ?, updated_at = ? WHERE id = ?')
                         ->execute([json_encode($prefs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), date('Y-m-d H:i:s'), $userId]);
                $this->respond(true, 'Target bedtime saved.');
                return true;
            }
            case 'delete_sleep_log': {
                (new SleepModel($this->db))->delete(trim($_POST['id'] ?? ''), $userId);
                $this->respond(true, 'Sleep log removed.');
                return true;
            }
        }
        return false;
    }
}
