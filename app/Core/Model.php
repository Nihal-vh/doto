<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

abstract class Model
{
    protected PDO $db;
    protected string $table = '';

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? \Database::getInstance();
    }

    public function getDb(): PDO
    {
        return $this->db;
    }

    public function uuid(): string
    {
        return \Database::uuid();
    }

    public function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
