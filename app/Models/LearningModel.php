<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class LearningModel extends Model
{
    public function getActiveDashboardSummary(string $userId): ?array
    {
        $stmt = $this->db->prepare('
            SELECT l.id, l.title, l.category,
                   (SELECT COUNT(*) FROM learning_topics lt WHERE lt.learning_id = l.id) as total_topics,
                   (SELECT COUNT(*) FROM learning_topics lt WHERE lt.learning_id = l.id AND lt.completed = 1) as completed_topics,
                   (SELECT lt.title FROM learning_topics lt WHERE lt.learning_id = l.id AND lt.completed = 0 ORDER BY lt.order_index ASC, lt.created_at ASC LIMIT 1) as current_topic_title,
                   (SELECT lt.phase FROM learning_topics lt WHERE lt.learning_id = l.id AND lt.completed = 0 ORDER BY lt.order_index ASC, lt.created_at ASC LIMIT 1) as current_topic_phase
            FROM learning_items l
            WHERE l.user_id = ? AND l.status = "in_progress"
            ORDER BY l.updated_at DESC
            LIMIT 1
        ');
        $stmt->execute([$userId]);
        return $stmt->fetch() ?: null;
    }

    public function getActiveCandidates(string $userId, int $limit = 3): array
    {
        $stmt = $this->db->prepare("
            SELECT l.id, l.title, t.title as current_topic, r.title as current_resource
            FROM learning_items l
            LEFT JOIN learning_topics t ON t.learning_id = l.id AND t.completed = 0
            LEFT JOIN learning_resources r ON r.topic_id = t.id AND r.completed = 0
            WHERE l.user_id = ? AND l.status = 'in_progress'
            ORDER BY l.updated_at DESC
            LIMIT {$limit}
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public function getAllRoadmaps(string $userId, string $statusFilter = 'all'): array
    {
        $sql = '
            SELECT l.*,
                   (SELECT COUNT(*) FROM learning_topics t WHERE t.learning_id = l.id) as total_topics,
                   (SELECT COUNT(*) FROM learning_topics t WHERE t.learning_id = l.id AND t.completed = 1) as completed_topics,
                   (SELECT t.title FROM learning_topics t WHERE t.learning_id = l.id AND t.completed = 0 ORDER BY t.order_index ASC, t.created_at ASC LIMIT 1) as current_topic_title,
                   (SELECT t.phase FROM learning_topics t WHERE t.learning_id = l.id AND t.completed = 0 ORDER BY t.order_index ASC, t.created_at ASC LIMIT 1) as current_topic_phase,
                   (SELECT t.estimated_time FROM learning_topics t WHERE t.learning_id = l.id AND t.completed = 0 ORDER BY t.order_index ASC, t.created_at ASC LIMIT 1) as current_topic_est,
                   (SELECT COUNT(*) FROM learning_resources r INNER JOIN learning_topics t2 ON r.topic_id = t2.id WHERE t2.learning_id = l.id) as total_resources,
                   (SELECT COUNT(*) FROM learning_resources r INNER JOIN learning_topics t2 ON r.topic_id = t2.id WHERE t2.learning_id = l.id AND r.completed = 1) as completed_resources
            FROM learning_items l
            WHERE l.user_id = ?
        ';
        $params = [$userId];
        if ($statusFilter !== 'all') {
            $sql .= ' AND l.status = ?';
            $params[] = $statusFilter;
        }
        $sql .= ' ORDER BY CASE WHEN l.status = "in_progress" THEN 0 WHEN l.status = "not_started" THEN 1 WHEN l.status = "paused" THEN 2 ELSE 3 END, l.updated_at DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function getRoadmapDetail(string $learningId, string $userId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM learning_items WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$learningId, $userId]);
        $roadmap = $stmt->fetch();
        if (!$roadmap) {
            return null;
        }

        $tStmt = $this->db->prepare('SELECT * FROM learning_topics WHERE learning_id = ? ORDER BY order_index ASC, created_at ASC');
        $tStmt->execute([$learningId]);
        $topics = $tStmt->fetchAll();

        $topicResources = [];
        $totalTopics = count($topics);
        $completedTopics = 0;
        $totalResources = 0;
        $completedResources = 0;
        $currentStepIndex = null;
        $phasesMap = [];

        foreach ($topics as $idx => $t) {
            if (!empty($t['completed'])) {
                $completedTopics++;
            } elseif ($currentStepIndex === null) {
                $currentStepIndex = $idx;
            }
            $phaseLabel = trim((string)($t['phase'] ?? ''));
            if ($phaseLabel !== '') {
                if (!isset($phasesMap[$phaseLabel])) {
                    $phasesMap[$phaseLabel] = ['label' => $phaseLabel, 'total' => 0, 'done' => 0, 'anchor' => 'phase-' . (count($phasesMap) + 1)];
                }
                $phasesMap[$phaseLabel]['total']++;
                if (!empty($t['completed'])) {
                    $phasesMap[$phaseLabel]['done']++;
                }
            }
            $rStmt = $this->db->prepare('SELECT * FROM learning_resources WHERE topic_id = ? ORDER BY order_index ASC, created_at ASC');
            $rStmt->execute([$t['id']]);
            $resources = $rStmt->fetchAll();
            $topicResources[$t['id']] = $resources;
            foreach ($resources as $r) {
                $totalResources++;
                if (!empty($r['completed'])) {
                    $completedResources++;
                }
            }
        }

        return [
            'roadmap' => $roadmap,
            'topics' => $topics,
            'topicResources' => $topicResources,
            'totalTopics' => $totalTopics,
            'completedTopics' => $completedTopics,
            'totalResources' => $totalResources,
            'completedResources' => $completedResources,
            'currentStepIndex' => $currentStepIndex,
            'phasesMap' => $phasesMap,
        ];
    }
}
