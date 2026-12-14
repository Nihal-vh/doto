<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class UserModel extends Model
{
    public function findById(string $id): ?array
    {
        $stmt = $this->db->prepare('SELECT id, email, name, avatar_url, preferences, password_hash, created_at FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare('SELECT id, email, name, avatar_url, preferences, password_hash, created_at FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([strtolower(trim($email))]);
        return $stmt->fetch() ?: null;
    }

    public function getOAuthClients(string $userId): array
    {
        $stmt = $this->db->prepare('SELECT id, client_id, client_name, redirect_uris, created_at FROM oauth_clients WHERE user_id = ? ORDER BY created_at DESC');
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function updatePreferences(string $userId, array $prefs): void
    {
        $this->db->prepare('UPDATE users SET preferences = ?, updated_at = ? WHERE id = ?')
                 ->execute([json_encode($prefs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $this->now(), $userId]);
    }
}
