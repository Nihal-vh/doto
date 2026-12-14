<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\AnalyticsModel;

class AnalyticsController extends Controller
{
    public function index(): void
    {
        $user = $this->requireAuth();
        $today = \getTodayDate();
        $yesterday = \getYesterdayDate();
        $metrics = (new AnalyticsModel($this->db))->getWorkspaceMetrics((string)$user['id'], $today, $yesterday);

        $this->view('analytics/index', $metrics, [
            'activeNav' => 'analytics',
            'pageTitle' => 'Analytics',
        ]);
    }
}
