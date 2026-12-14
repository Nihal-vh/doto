<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class SleepModel extends Model
{
    public function getRecent(string $userId, int $limit = 14): array
    {
        $limit = max(1, min(60, $limit));
        $stmt = $this->db->prepare("SELECT * FROM sleep_logs WHERE user_id = ? ORDER BY sleep_date DESC LIMIT {$limit}");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function getTodayAndYesterday(string $userId, string $today, string $yesterday): array
    {
        $stmt = $this->db->prepare('SELECT sleep_date, bedtime, wake_time, note FROM sleep_logs WHERE user_id = ? AND sleep_date IN (?, ?) ORDER BY sleep_date DESC');
        $stmt->execute([$userId, $today, $yesterday]);
        $byDate = [];
        $openLog = null;
        foreach ($stmt->fetchAll() as $sl) {
            $byDate[$sl['sleep_date']] = $sl;
            if ($openLog === null && empty($sl['wake_time'])) {
                $openLog = $sl;
            }
        }
        return ['by_date' => $byDate, 'open_log' => $openLog];
    }

    public function saveSleep(string $userId, string $sleepDate, string $bedtime, ?string $wakeTime, ?string $note): void
    {
        $now = $this->now();
        $chk = $this->db->prepare('SELECT id, wake_time FROM sleep_logs WHERE user_id = ? AND sleep_date = ? LIMIT 1');
        $chk->execute([$userId, $sleepDate]);
        $existing = $chk->fetch();
        if ($existing) {
            $finalWake = ($wakeTime !== null) ? ($wakeTime !== '' ? $wakeTime : null) : ($existing['wake_time'] ?? null);
            $this->db->prepare('UPDATE sleep_logs SET bedtime = ?, wake_time = ?, note = ?, logged_at = ?, updated_at = ? WHERE id = ?')
                     ->execute([$bedtime, $finalWake, $note, $now, $now, $existing['id']]);
        } else {
            $this->db->prepare('INSERT INTO sleep_logs (id, user_id, sleep_date, bedtime, wake_time, note, logged_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                     ->execute([$this->uuid(), $userId, $sleepDate, $bedtime, ($wakeTime ?: null), $note, $now]);
        }
    }

    public function logWakeup(string $userId, string $wakeTime, ?string $targetDate, ?string $note): string
    {
        $now = $this->now();
        $row = null;
        if ($targetDate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetDate)) {
            $chk = $this->db->prepare('SELECT * FROM sleep_logs WHERE user_id = ? AND sleep_date = ? LIMIT 1');
            $chk->execute([$userId, $targetDate]);
            $row = $chk->fetch();
        } else {
            $chk = $this->db->prepare('SELECT * FROM sleep_logs WHERE user_id = ? ORDER BY sleep_date DESC LIMIT 1');
            $chk->execute([$userId]);
            $row = $chk->fetch();
        }
        if ($row) {
            $mergedNote = $note !== null && $note !== '' ? $note : ($row['note'] ?? null);
            $this->db->prepare('UPDATE sleep_logs SET wake_time = ?, note = ?, updated_at = ? WHERE id = ?')
                     ->execute([$wakeTime, $mergedNote, $now, $row['id']]);
            return (string)$row['sleep_date'];
        }
        $fallbackDate = $targetDate ?: date('Y-m-d', strtotime('-1 day'));
        $this->db->prepare('INSERT INTO sleep_logs (id, user_id, sleep_date, bedtime, wake_time, note, logged_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                 ->execute([$this->uuid(), $userId, $fallbackDate, '--:--', $wakeTime, $note, $now]);
        return $fallbackDate;
    }

    public function delete(string $id, string $userId): void
    {
        $this->db->prepare('DELETE FROM sleep_logs WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
    }
}
