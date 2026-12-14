<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\FinanceModel;
use App\Models\GoalModel;
use App\Models\HabitModel;
use App\Models\IdeaModel;
use App\Models\LearningModel;
use App\Models\ProjectModel;
use App\Models\ReadingModel;
use App\Models\SleepModel;
use App\Models\TodoModel;

class DashboardController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $userId = (string)$user['id'];
        $userFeatures = \getUserFeatures($user);
        $today = \getTodayDate();
        $tomorrow = \getTomorrowDate();
        $yesterday = \getYesterdayDate();

        $todoModel = new TodoModel($this->db);
        $projectModel = new ProjectModel($this->db);
        $learningModel = new LearningModel($this->db);
        $readingModel = new ReadingModel($this->db);
        $goalModel = new GoalModel($this->db);
        $ideaModel = new IdeaModel($this->db);
        $habitModel = new HabitModel($this->db);
        $sleepModel = new SleepModel($this->db);
        $financeModel = new FinanceModel($this->db);

        $overdueTodos = $todoModel->getOverdue($userId, $today);
        $activeProjects = $projectModel->getActiveForDashboard($userId, 6);

        $selectedProjectId = $_GET['project_id'] ?? ($activeProjects[0]['id'] ?? null);
        $primaryProject = null;
        foreach ($activeProjects as $proj) {
            if ($proj['id'] === $selectedProjectId) {
                $primaryProject = $proj;
                break;
            }
        }
        if (!$primaryProject && !empty($activeProjects)) {
            $primaryProject = $activeProjects[0];
        }

        $todayTodos = $todoModel->getByDate($userId, $today);
        $tomorrowTodos = $todoModel->getByDate($userId, $tomorrow);

        $todayHabits = !empty($userFeatures['habits']) ? $habitModel->getActive($userId) : [];
        $todayHabitLogs = !empty($userFeatures['habits']) ? $habitModel->getLogsByDateMap($userId, $today) : [];

        $sleepData = $sleepModel->getTodayAndYesterday($userId, $today, $yesterday);
        $userPrefsArr = !empty($user['preferences']) ? (json_decode((string)$user['preferences'], true) ?: []) : [];
        $sleepTarget = (string)($userPrefsArr['sleep_target'] ?? '22:30');

        $dashFinance = !empty($userFeatures['ledger'])
            ? $financeModel->getDashboardSnapshot($userId, substr($today, 0, 7))
            : ['income' => 0.0, 'expense' => 0.0, 'net' => 0.0, 'accounts' => [], 'default_account_id' => ''];

        $this->view('dashboard/index', [
            'user' => $user,
            'userId' => $userId,
            'userFeatures' => $userFeatures,
            'today' => $today,
            'tomorrow' => $tomorrow,
            'yesterday' => $yesterday,
            'overdueTodos' => $overdueTodos,
            'activeProjects' => $activeProjects,
            'primaryProject' => $primaryProject,
            'activeLearning' => !empty($userFeatures['learning']) ? $learningModel->getActiveDashboardSummary($userId) : null,
            'activeReading' => !empty($userFeatures['readings']) ? $readingModel->getCurrentBook($userId) : null,
            'todayTodos' => $todayTodos,
            'tomorrowTodos' => $tomorrowTodos,
            'activeGoals' => !empty($userFeatures['goals']) ? $goalModel->getActiveDashboardSummary($userId, 3) : [],
            'topIdeas' => !empty($userFeatures['ideas']) ? $ideaModel->getTopRecent($userId, 2) : [],
            'todayHabits' => $todayHabits,
            'todayHabitLogs' => $todayHabitLogs,
            'sleepLogsByDate' => $sleepData['by_date'],
            'openSleepLog' => $sleepData['open_log'],
            'sleepTarget' => $sleepTarget,
            'dashFinance' => $dashFinance,
        ], [
            'activeNav' => 'dashboard',
            'pageTitle' => 'Focus Dashboard',
        ]);
    }
}
