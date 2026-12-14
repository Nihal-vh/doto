<?php
declare(strict_types=1);

namespace App\Core;

use App\Controllers\AcademicsController;
use App\Controllers\AnalyticsController;
use App\Controllers\ApiController;
use App\Controllers\AuthController;
use App\Controllers\BackupsController;
use App\Controllers\ContactsController;
use App\Controllers\DashboardController;
use App\Controllers\FinanceController;
use App\Controllers\GoalsController;
use App\Controllers\HabitsController;
use App\Controllers\IdeasController;
use App\Controllers\JournalController;
use App\Controllers\LearningController;
use App\Controllers\MaintenanceController;
use App\Controllers\McpController;
use App\Controllers\OAuthController;
use App\Controllers\ProfileController;
use App\Controllers\ProjectsController;
use App\Controllers\ReadingsController;
use App\Controllers\SystemController;
use App\Controllers\TodosController;
use App\Controllers\VaultController;

class Router
{
    public static function resolveRouteName(): string
    {
        if (!empty($_GET['__route'])) {
            $r = trim((string)$_GET['__route'], '/');
        } else {
            $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
            $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
            if ($scriptDir !== '' && $scriptDir !== '/' && str_starts_with($path, $scriptDir)) {
                $path = substr($path, strlen($scriptDir));
            }
            $r = trim($path, '/');
        }
        if (str_ends_with($r, '.php')) {
            $r = substr($r, 0, -4);
        }
        return $r === '' ? 'index' : $r;
    }

    public static function dispatch(string $route): void
    {
        if (str_starts_with($route, '.well-known/oauth-') || str_starts_with($route, '.well-known/openid-') || str_starts_with($route, 'oauth')) {
            (new OAuthController())->handle();
            return;
        }

        switch ($route) {
            case 'index':
            case 'dashboard':
                (new DashboardController())->index();
                return;
            case 'todos':
                (new TodosController())->index();
                return;
            case 'plan-tomorrow':
                (new TodosController())->planTomorrow();
                return;
            case 'habits':
                (new HabitsController())->index();
                return;
            case 'projects':
                (new ProjectsController())->index();
                return;
            case 'project-detail':
                (new ProjectsController())->detail();
                return;
            case 'goals':
                (new GoalsController())->index();
                return;
            case 'ideas':
                (new IdeasController())->index();
                return;
            case 'readings':
                (new ReadingsController())->index();
                return;
            case 'learning':
                (new LearningController())->index();
                return;
            case 'learning-detail':
                (new LearningController())->detail();
                return;
            case 'analytics':
                (new AnalyticsController())->index();
                return;
            case 'ledger':
            case 'finance':
                (new FinanceController())->index();
                return;
            case 'contacts':
                (new ContactsController())->index();
                return;
            case 'vault':
                (new VaultController())->index();
                return;
            case 'journal':
                (new JournalController())->index();
                return;
            case 'academics':
                (new AcademicsController())->index();
                return;
            case 'maintenance':
                (new MaintenanceController())->index();
                return;
            case 'backups':
                (new BackupsController())->handle();
                return;
            case 'profile':
                (new ProfileController())->index();
                return;
            case 'login':
                (new AuthController())->showLogin();
                return;
            case 'register':
                (new AuthController())->showRegister();
                return;
            case 'logout':
                (new AuthController())->logout();
                return;
            case 'actions':
                self::dispatchAction();
                return;
            case 'api':
                (new ApiController())->handle();
                return;
            case 'mcp':
                (new McpController())->handle();
                return;
            case 'notify-cron':
                (new SystemController())->notifyCron();
                return;
            case 'install':
                (new SystemController())->install();
                return;
            case 'download-apk':
            case 'doto':
            case 'doto.apk':
                (new SystemController())->downloadApk();
                return;
            default:
                http_response_code(404);
                echo '404 Not Found';
        }
    }

    private static function dispatchAction(): void
    {
        $action = (string)($_GET['action'] ?? $_POST['action'] ?? '');
        $authCtrl = new AuthController();

        if ($action === 'login') {
            $authCtrl->login();
            return;
        }
        if ($action === 'register') {
            $authCtrl->register();
            return;
        }
        if ($action === 'logout') {
            $authCtrl->logout();
            return;
        }
        if ($action === 'csrf_token') {
            $authCtrl->csrfToken();
            return;
        }

        $user = \requireAuth();
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !\verifyCsrf()) {
            $isAjax = (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))
                || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest');
            $redirectTo = $_POST['redirect_to'] ?? $_SERVER['HTTP_REFERER'] ?? 'index.php';
            if ($isAjax) {
                \jsonResponse(['success' => false, 'message' => 'Invalid security token. Please refresh and try again.', 'redirect' => $redirectTo], 400);
            }
            \setFlash('error', 'Invalid security token. Please refresh and try again.');
            \redirect($redirectTo);
        }

        $controllers = [
            new TodosController(),
            new ProjectsController(),
            new LearningController(),
            new ReadingsController(),
            new ProfileController(),
            new GoalsController(),
            new IdeasController(),
            new HabitsController(),
            new ContactsController(),
            new FinanceController(),
            new VaultController(),
            new JournalController(),
            new AcademicsController(),
            new MaintenanceController(),
        ];

        try {
            foreach ($controllers as $ctrl) {
                if ($ctrl->handleAction($action, $user)) {
                    return;
                }
            }
            \setFlash('error', 'Unknown action: ' . $action);
            \redirect($_POST['redirect_to'] ?? 'index.php');
        } catch (\PDOException $e) {
            error_log('Database action error: ' . $e->getMessage());
            \setFlash('error', 'A database error occurred while processing your request.');
            \redirect($_POST['redirect_to'] ?? 'index.php');
        }
    }
}
