<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$user = requireAuth();
$userId = $user['id'];
$db = Database::getInstance();

$semesterFilter = isset($_GET['semester']) && $_GET['semester'] !== '' ? (int)$_GET['semester'] : 0;
if ($semesterFilter < 1 || $semesterFilter > 12) {
    $semesterFilter = 0;
}
$typeFilter = $_GET['item_type'] ?? 'all';
if (!in_array($typeFilter, ['all', 'assignment', 'lab', 'exam', 're_registration'], true)) {
    $typeFilter = 'all';
}
$statusFilter = $_GET['status'] ?? 'all';
if (!in_array($statusFilter, ['all', 'pending', 'in_progress', 'submitted', 'completed', 'graded'], true)) {
    $statusFilter = 'all';
}

$activeNav = 'academics';
$pageTitle = 'Academic Tracker (IGNOU BCA)';

$sql = 'SELECT * FROM academic_tracker WHERE user_id = ?';
$params = [$userId];
if ($semesterFilter > 0) {
    $sql .= ' AND semester = ?';
    $params[] = $semesterFilter;
}
if ($typeFilter !== 'all') {
    $sql .= ' AND item_type = ?';
    $params[] = $typeFilter;
}
if ($statusFilter !== 'all') {
    $sql .= ' AND status = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY semester ASC, CASE WHEN due_date IS NULL THEN 1 ELSE 0 END ASC, due_date ASC, course_code ASC';
$stmt = $db->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll();

// Summary counts across all items for user
$semStmt = $db->prepare('SELECT DISTINCT semester FROM academic_tracker WHERE user_id = ? ORDER BY semester ASC');
$semStmt->execute([$userId]);
$semestersPresent = array_map('intval', $semStmt->fetchAll(PDO::FETCH_COLUMN));

$allStmt = $db->prepare('SELECT status, due_date FROM academic_tracker WHERE user_id = ?');
$allStmt->execute([$userId]);
$allRows = $allStmt->fetchAll();
$todayDate = getTodayDate();
$next7Date = date('Y-m-d', strtotime('+7 days'));
$counts = [
    'total' => count($allRows),
    'open' => 0,
    'due_soon' => 0,
    'done' => 0,
];
foreach ($allRows as $r) {
    $isOpen = in_array($r['status'], ['pending', 'in_progress'], true);
    if ($isOpen) {
        $counts['open']++;
        if (!empty($r['due_date']) && $r['due_date'] <= $next7Date) {
            $counts['due_soon']++;
        }
    } else {
        $counts['done']++;
    }
}

$typeLabels = [
    'assignment' => 'Assignment',
    'lab' => 'Lab',
    'exam' => 'TEE / Exam',
    're_registration' => 'Re-registration',
];

$statusLabels = [
    'pending' => 'Pending',
    'in_progress' => 'In Progress',
    'submitted' => 'Submitted',
    'completed' => 'Completed',
    'graded' => 'Graded',
];

$buildUrl = static function (array $overrides) use ($semesterFilter, $typeFilter, $statusFilter): string {
    $q = [
        'semester' => $overrides['semester'] ?? ($semesterFilter > 0 ? (string)$semesterFilter : ''),
        'item_type' => $overrides['item_type'] ?? $typeFilter,
        'status' => $overrides['status'] ?? $statusFilter,
    ];
    $parts = [];
    if ($q['semester'] !== '' && (int)$q['semester'] > 0) {
        $parts['semester'] = $q['semester'];
    }
    if ($q['item_type'] !== 'all') {
        $parts['item_type'] = $q['item_type'];
    }
    if ($q['status'] !== 'all') {
        $parts['status'] = $q['status'];
    }
    return 'academics.php' . ($parts ? '?' . http_build_query($parts) : '');
};

require_once __DIR__ . '/includes/layout-start.php';
?>

<div class="w-full space-y-5 min-w-0">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                IGNOU BCA Academics
            </h1>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-0.5">
                Assignments, practical labs, term-end exams, grades, and semester re-registration.
            </p>
        </div>
        <button type="button" onclick="openCreateAcademicModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer self-start sm:self-auto">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
            <span>Add coursework</span>
        </button>
    </div>

    <!-- Summary Strip -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-3.5">
            <div class="text-[11px] uppercase tracking-wider text-zinc-400 dark:text-zinc-500 font-medium">Total Items</div>
            <div class="mt-1 text-lg sm:text-xl font-bold font-mono text-zinc-900 dark:text-white"><?= $counts['total'] ?></div>
        </div>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-3.5">
            <div class="text-[11px] uppercase tracking-wider text-zinc-400 dark:text-zinc-500 font-medium">Open / Active</div>
            <div class="mt-1 text-lg sm:text-xl font-bold font-mono text-zinc-900 dark:text-white"><?= $counts['open'] ?></div>
        </div>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-3.5">
            <div class="text-[11px] uppercase tracking-wider text-zinc-400 dark:text-zinc-500 font-medium">Due &le; 7 Days</div>
            <div class="mt-1 text-lg sm:text-xl font-bold font-mono <?= $counts['due_soon'] > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-zinc-900 dark:text-white' ?>"><?= $counts['due_soon'] ?></div>
        </div>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-3.5">
            <div class="text-[11px] uppercase tracking-wider text-zinc-400 dark:text-zinc-500 font-medium">Submitted / Done</div>
            <div class="mt-1 text-lg sm:text-xl font-bold font-mono text-zinc-900 dark:text-white"><?= $counts['done'] ?></div>
        </div>
    </div>

    <!-- Filters Bar -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
        <div class="flex items-center gap-1 p-1 rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 overflow-x-auto self-start">
            <a href="<?= e($buildUrl(['item_type' => 'all'])) ?>"
               class="px-3 py-1.5 rounded-xl text-xs font-medium whitespace-nowrap transition-all <?= $typeFilter === 'all' ? 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                All types
            </a>
            <?php foreach ($typeLabels as $k => $lbl): ?>
                <a href="<?= e($buildUrl(['item_type' => $k])) ?>"
                   class="px-3 py-1.5 rounded-xl text-xs font-medium whitespace-nowrap transition-all <?= $typeFilter === $k ? 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                    <?= e($lbl) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <form method="GET" action="academics.php" class="flex flex-wrap items-center gap-2">
            <?php if ($typeFilter !== 'all'): ?>
                <input type="hidden" name="item_type" value="<?= e($typeFilter) ?>">
            <?php endif; ?>
            <select name="semester" onchange="this.form.submit()" class="bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 rounded-xl px-3 py-1.5 text-xs text-zinc-700 dark:text-zinc-300 focus:outline-none">
                <option value="">All semesters</option>
                <?php
                    $semOptions = !empty($semestersPresent) ? array_unique(array_merge(range(1, 6), $semestersPresent)) : range(1, 6);
                    sort($semOptions);
                    foreach ($semOptions as $s):
                ?>
                    <option value="<?= $s ?>" <?= $semesterFilter === $s ? 'selected' : '' ?>>Semester <?= $s ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status" onchange="this.form.submit()" class="bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 rounded-xl px-3 py-1.5 text-xs text-zinc-700 dark:text-zinc-300 focus:outline-none">
                <option value="all">All statuses</option>
                <?php foreach ($statusLabels as $sk => $sl): ?>
                    <option value="<?= e($sk) ?>" <?= $statusFilter === $sk ? 'selected' : '' ?>><?= e($sl) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($semesterFilter > 0 || $typeFilter !== 'all' || $statusFilter !== 'all'): ?>
                <a href="academics.php" class="text-xs text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200">Reset</a>
            <?php endif; ?>
        </form>
    </div>

    <!-- Coursework Table / Cards -->
    <?php if (empty($items)): ?>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-10 text-center">
            <i data-lucide="graduation-cap" class="w-6 h-6 text-zinc-300 dark:text-zinc-600 mx-auto mb-2"></i>
            <p class="text-sm font-medium text-zinc-700 dark:text-zinc-300">No academic items yet</p>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-1">Track IGNOU BCA course codes like BCS-012, BCS-111, BCSL-013, BEGLA-136, and BEVAE-181.</p>
        </div>
    <?php else: ?>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 divide-y divide-zinc-100 dark:divide-zinc-800/60 overflow-hidden">
            <?php foreach ($items as $item): ?>
                <?php
                    $isOpen = in_array($item['status'], ['pending', 'in_progress'], true);
                    $isOverdue = $isOpen && !empty($item['due_date']) && $item['due_date'] < $todayDate;
                    $isDueSoon = $isOpen && !$isOverdue && !empty($item['due_date']) && $item['due_date'] <= $next7Date;
                ?>
                <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-zinc-50/70 dark:hover:bg-zinc-900/40 transition">
                    <div class="min-w-0 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-mono font-semibold px-2 py-0.5 rounded-md bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900"><?= e($item['course_code']) ?></span>
                            <span class="text-[11px] font-mono px-2 py-0.5 rounded-md bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300">Sem <?= (int)$item['semester'] ?></span>
                            <span class="text-[11px] px-2 py-0.5 rounded-md border border-zinc-200/80 dark:border-zinc-700/80 text-zinc-500 dark:text-zinc-400"><?= e($typeLabels[$item['item_type']] ?? $item['item_type']) ?></span>
                            <?php if ($isOverdue): ?>
                                <span class="text-[10px] font-mono uppercase px-2 py-0.5 rounded-md bg-red-50 dark:bg-red-950/50 text-red-600 dark:text-red-400">Overdue</span>
                            <?php elseif ($isDueSoon): ?>
                                <span class="text-[10px] font-mono uppercase px-2 py-0.5 rounded-md bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300">Due soon</span>
                            <?php endif; ?>
                            <?php if (!empty($item['score'])): ?>
                                <span class="text-[11px] font-mono px-2 py-0.5 rounded-md bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300">Score: <?= e($item['score']) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="text-sm font-medium text-zinc-900 dark:text-white">
                            <?= e($item['course_title'] ?: 'Coursework item') ?>
                        </div>
                        <div class="flex flex-wrap items-center gap-3 text-[11px] text-zinc-400 dark:text-zinc-500">
                            <?php if (!empty($item['due_date'])): ?>
                                <span class="font-mono">Due: <?= e(formatDate($item['due_date'])) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($item['notes'])): ?>
                                <span class="truncate max-w-md"><?= e($item['notes']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <form action="actions.php?action=quick_academic_status" method="POST" class="inline">
                            <?= csrfField() ?>
                            <input type="hidden" name="id" value="<?= e($item['id']) ?>">
                            <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'academics.php') ?>">
                            <select name="status" onchange="this.form.submit()" class="bg-zinc-100/80 dark:bg-[#202023] text-xs font-medium text-zinc-700 dark:text-zinc-200 rounded-xl px-2.5 py-1.5 border-0 focus:outline-none cursor-pointer">
                                <?php foreach ($statusLabels as $sk => $sl): ?>
                                    <option value="<?= e($sk) ?>" <?= $item['status'] === $sk ? 'selected' : '' ?>><?= e($sl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </form>

                        <button type="button" onclick='openEditAcademicModal(<?= json_encode([
                            "id" => $item["id"],
                            "course_code" => $item["course_code"],
                            "course_title" => $item["course_title"] ?? "",
                            "semester" => (int)$item["semester"],
                            "item_type" => $item["item_type"],
                            "due_date" => $item["due_date"] ?? "",
                            "status" => $item["status"],
                            "score" => $item["score"] ?? "",
                            "notes" => $item["notes"] ?? "",
                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' class="p-1.5 rounded-lg text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100 dark:hover:bg-zinc-800 cursor-pointer" title="Edit item">
                            <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                        </button>

                        <form action="actions.php?action=delete_academic_item" method="POST" onsubmit="return confirm('Delete this academic item?')" class="inline">
                            <?= csrfField() ?>
                            <input type="hidden" name="id" value="<?= e($item['id']) ?>">
                            <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'academics.php') ?>">
                            <button type="submit" class="p-1.5 rounded-lg text-zinc-400 hover:text-red-500 hover:bg-zinc-100 dark:hover:bg-zinc-800 cursor-pointer" title="Delete item">
                                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Create / Edit Academic Item Modal -->
<div id="academic-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-950/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeAcademicModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <h3 id="academic-modal-title" class="text-sm font-semibold text-zinc-900 dark:text-white">New coursework item</h3>
            <button type="button" onclick="closeAcademicModal()" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="academic-modal-form" action="actions.php?action=create_academic_item" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="id" id="academic-field-id" value="">
            <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'academics.php') ?>">

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Course code</label>
                    <input type="text" name="course_code" id="academic-field-code" required placeholder="e.g. BCS-012" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono uppercase text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Semester</label>
                    <input type="number" name="semester" id="academic-field-sem" min="1" max="12" value="1" required class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Course title</label>
                <input type="text" name="course_title" id="academic-field-title" placeholder="Mathematics, C Programming Lab..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Item type</label>
                    <select name="item_type" id="academic-field-type" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <?php foreach ($typeLabels as $k => $lbl): ?>
                            <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Status</label>
                    <select name="status" id="academic-field-status" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <?php foreach ($statusLabels as $sk => $sl): ?>
                            <option value="<?= e($sk) ?>"><?= e($sl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Due / exam date</label>
                    <input type="date" name="due_date" id="academic-field-due" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Score / grade</label>
                    <input type="text" name="score" id="academic-field-score" placeholder="e.g. 84/100 or Pass" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Notes</label>
                <textarea name="notes" id="academic-field-notes" rows="2" placeholder="Study centre instructions, syllabus blocks, submission link..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeAcademicModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 cursor-pointer">Cancel</button>
                <button type="submit" id="academic-modal-submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">Save item</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openCreateAcademicModal() {
        const f = document.getElementById('academic-modal-form');
        f.action = 'actions.php?action=create_academic_item';
        f.reset();
        document.getElementById('academic-field-id').value = '';
        document.getElementById('academic-field-sem').value = '<?= $semesterFilter > 0 ? $semesterFilter : 1 ?>';
        document.getElementById('academic-modal-title').innerText = 'New coursework item';
        document.getElementById('academic-modal-submit').innerText = 'Save item';
        document.getElementById('academic-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function openEditAcademicModal(item) {
        const f = document.getElementById('academic-modal-form');
        f.action = 'actions.php?action=update_academic_item';
        document.getElementById('academic-field-id').value = item.id || '';
        document.getElementById('academic-field-code').value = item.course_code || '';
        document.getElementById('academic-field-title').value = item.course_title || '';
        document.getElementById('academic-field-sem').value = String(item.semester || 1);
        document.getElementById('academic-field-type').value = item.item_type || 'assignment';
        document.getElementById('academic-field-status').value = item.status || 'pending';
        document.getElementById('academic-field-due').value = item.due_date || '';
        document.getElementById('academic-field-score').value = item.score || '';
        document.getElementById('academic-field-notes').value = item.notes || '';
        document.getElementById('academic-modal-title').innerText = 'Edit coursework item';
        document.getElementById('academic-modal-submit').innerText = 'Update item';
        document.getElementById('academic-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeAcademicModal() {
        document.getElementById('academic-modal').classList.add('hidden');
    }
</script>

<?php require_once __DIR__ . '/includes/layout-end.php'; ?>
