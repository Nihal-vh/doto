<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class HabitModel extends Model
{
    public function getActive(string $userId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM habits WHERE user_id = ? AND is_active = 1 ORDER BY created_at ASC');
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function getLogsForRange(string $userId, string $rangeStart, string $selectedDate): array
    {
        $stmt = $this->db->prepare('SELECT * FROM habit_logs WHERE user_id = ? AND (log_date >= ? OR log_date = ?) ORDER BY log_date DESC');
        $stmt->execute([$userId, $rangeStart, $selectedDate]);
        return $stmt->fetchAll();
    }

    public function getLogsByDateMap(string $userId, string $date): array
    {
        $stmt = $this->db->prepare('SELECT habit_id, status, miss_reason FROM habit_logs WHERE user_id = ? AND log_date = ?');
        $stmt->execute([$userId, $date]);
        $map = [];
        foreach ($stmt->fetchAll() as $hl) {
            $map[$hl['habit_id']] = $hl;
        }
        return $map;
    }

    public function create(string $userId, string $title, ?string $targetTime, string $category): string
    {
        $id = $this->uuid();
        $this->db->prepare('INSERT INTO habits (id, user_id, title, target_time, category, is_active) VALUES (?, ?, ?, ?, ?, 1)')
                 ->execute([$id, $userId, $title, $targetTime, $category]);
        return $id;
    }

    public function logDay(string $habitId, string $userId, string $logDate, string $status, ?string $missReason = null): bool
    {
        $hStmt = $this->db->prepare('SELECT id FROM habits WHERE id = ? AND user_id = ? LIMIT 1');
        $hStmt->execute([$habitId, $userId]);
        if (!$hStmt->fetch()) {
            return false;
        }
        $chk = $this->db->prepare('SELECT id FROM habit_logs WHERE habit_id = ? AND log_date = ? LIMIT 1');
        $chk->execute([$habitId, $logDate]);
        $existingId = $chk->fetchColumn();
        if ($existingId) {
            $this->db->prepare('UPDATE habit_logs SET status = ?, miss_reason = ?, updated_at = ? WHERE id = ?')
                     ->execute([$status, $missReason, $this->now(), $existingId]);
        } else {
            $this->db->prepare('INSERT INTO habit_logs (id, habit_id, user_id, log_date, status, miss_reason) VALUES (?, ?, ?, ?, ?, ?)')
                     ->execute([$this->uuid(), $habitId, $userId, $logDate, $status, $missReason]);
        }
        return true;
    }

    public function update(string $id, string $userId, string $title, ?string $targetTime, string $category): void
    {
        $this->db->prepare('UPDATE habits SET title = ?, target_time = ?, category = ?, updated_at = ? WHERE id = ? AND user_id = ?')
                 ->execute([$title, $targetTime, $category, $this->now(), $id, $userId]);
    }

    public function delete(string $id, string $userId): void
    {
        $this->db->prepare('DELETE FROM habits WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
    }
}
