<?php
declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    protected \PDO $db;

    public function __construct()
    {
        $this->db = \Database::getInstance();
    }

    protected function view(string $viewPath, array $data = [], array $layout = []): void
    {
        extract($data, EXTR_SKIP);
        $activeNav = $layout['activeNav'] ?? ($data['activeNav'] ?? 'dashboard');
        $pageTitle = $layout['pageTitle'] ?? ($data['pageTitle'] ?? 'DOTO');

        require APP_ROOT . '/app/Views/layouts/app-start.php';
        require APP_ROOT . '/app/Views/' . ltrim($viewPath, '/') . '.php';
        require APP_ROOT . '/app/Views/layouts/app-end.php';
    }

    protected function renderStandalone(string $viewPath, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        require APP_ROOT . '/app/Views/' . ltrim($viewPath, '/') . '.php';
    }

    protected function requireAuth(): array
    {
        return \requireAuth();
    }

    protected function isAjaxRequest(): bool
    {
        return (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
            || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');
    }

    protected function respond(bool $success, string $message, array $extra = []): void
    {
        $redirectTo = $_POST['redirect_to'] ?? $_SERVER['HTTP_REFERER'] ?? 'index.php';
        if (empty($redirectTo) || str_contains($redirectTo, 'actions.php') || str_contains($redirectTo, '/actions')) {
            $redirectTo = 'index.php';
        }
        if ($this->isAjaxRequest()) {
            \jsonResponse(array_merge(['success' => $success, 'message' => $message, 'redirect' => $redirectTo], $extra), $success ? 200 : 400);
        }
        \setFlash($success ? 'success' : 'error', $message);
        \redirect($redirectTo);
    }

    protected function requireCsrf(): void
    {
        if (!\verifyCsrf()) {
            $this->respond(false, 'Security token expired. Please refresh the page.');
        }
    }

    protected function json(array $payload, int $status = 200): void
    {
        \jsonResponse($payload, $status);
    }

    protected function readJsonOrPostBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw !== false && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return $_POST;
    }
}
