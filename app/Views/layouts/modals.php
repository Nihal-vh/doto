<?php
declare(strict_types=1);

// Pre-fetch active projects for modal dropdowns if user is available
$modalProjects = [];
if (!empty($user['id'])) {
    try {
        $db = Database::getInstance();
        $stmt = $db->prepare('SELECT id, name FROM projects WHERE user_id = ? AND status = "in_progress" ORDER BY name ASC');
        $stmt->execute([$user['id']]);
        $modalProjects = $stmt->fetchAll();
    } catch (PDOException $e) {
        // Fall back gracefully
    }
}
?>

<!-- Quick Add Task Modal -->
<div id="quick-todo-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-950/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeQuickTodoModal()">
    <div class="relative w-full max-w-lg rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/80">
            <div class="flex items-center gap-2">
                <i data-lucide="check-square" class="w-4 h-4 text-zinc-700 dark:text-zinc-300"></i>
                <h3 class="text-xs sm:text-sm font-semibold text-zinc-900 dark:text-white">Create new task</h3>
            </div>
            <button type="button" onclick="closeQuickTodoModal()" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-600 flex items-center justify-center cursor-pointer transition active:scale-95 touch-manipulation">
                <i data-lucide="x" class="w-3.5 h-3.5"></i>
            </button>
        </div>

        <form action="actions.php?action=create_todo" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'todos.php') ?>">

            <div>
                <label class="block text-[11px] font-medium text-zinc-600 dark:text-zinc-400 mb-1.5">Task title</label>
                <input type="text" name="title" required placeholder="What needs to get done next?" class="w-full rounded-xl bg-zinc-100/80 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white px-3 py-2 border-0 focus:ring-1 focus:ring-zinc-400 dark:focus:ring-zinc-600 focus:outline-none transition">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-medium text-zinc-600 dark:text-zinc-400 mb-1.5">Date</label>
                    <input type="date" name="target_date" value="<?= getTodayDate() ?>" class="w-full rounded-xl bg-zinc-100/80 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white px-3 py-2 border-0 focus:ring-1 focus:ring-zinc-400 dark:focus:ring-zinc-600 focus:outline-none transition">
                </div>

                <div>
                    <label class="block text-[11px] font-medium text-zinc-600 dark:text-zinc-400 mb-1.5">Priority</label>
                    <select name="priority" class="w-full rounded-xl bg-zinc-100/80 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white px-3 py-2 border-0 focus:ring-1 focus:ring-zinc-400 dark:focus:ring-zinc-600 focus:outline-none transition cursor-pointer">
                        <option value="medium" selected>Normal</option>
                        <option value="high">High priority</option>
                        <option value="low">Low priority</option>
                    </select>
                </div>
            </div>

            <?php if (hasFeature($user ?? null, 'projects')): ?>
                <div>
                    <label class="block text-[11px] font-medium text-zinc-600 dark:text-zinc-400 mb-1.5">Project (optional)</label>
                    <select name="project_id" class="w-full rounded-xl bg-zinc-100/80 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white px-3 py-2 border-0 focus:ring-1 focus:ring-zinc-400 dark:focus:ring-zinc-600 focus:outline-none transition cursor-pointer">
                        <option value="">No project</option>
                        <?php foreach ($modalProjects as $proj): ?>
                            <option value="<?= e($proj['id']) ?>"><?= e($proj['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div>
                <label class="block text-[11px] font-medium text-zinc-600 dark:text-zinc-400 mb-1.5">Notes (optional)</label>
                <textarea name="notes" rows="2" placeholder="Link, sub-detail, or context..." class="w-full rounded-xl bg-zinc-100/80 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white px-3 py-2 border-0 focus:ring-1 focus:ring-zinc-400 dark:focus:ring-zinc-600 focus:outline-none transition"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/80">
                <button type="button" onclick="closeQuickTodoModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-500 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100 dark:hover:bg-zinc-600 transition cursor-pointer">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-sm cursor-pointer active:scale-95">
                    Create task
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Log Project Session Modal -->
<div id="log-session-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-950/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeLogSessionModal()">
    <div class="relative w-full max-w-lg rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/80">
            <div class="flex items-center gap-2">
                <i data-lucide="history" class="w-4 h-4 text-zinc-700 dark:text-zinc-300"></i>
                <h3 class="text-xs sm:text-sm font-semibold text-zinc-900 dark:text-white">Log work session</h3>
            </div>
            <button type="button" onclick="closeLogSessionModal()" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-600 flex items-center justify-center cursor-pointer transition active:scale-95 touch-manipulation">
                <i data-lucide="x" class="w-3.5 h-3.5"></i>
            </button>
        </div>

        <form action="actions.php?action=log_session" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="redirect_to" id="log-session-redirect" value="<?= e($_SERVER['REQUEST_URI'] ?? 'projects.php') ?>">
            <input type="hidden" name="project_id" id="log-session-project-id" value="">

            <div id="log-session-project-select-container">
                <label class="block text-[11px] font-medium text-zinc-600 dark:text-zinc-400 mb-1.5">Project</label>
                <select name="select_project_id" id="log-session-project-select" class="w-full rounded-xl bg-zinc-100/80 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white px-3 py-2 border-0 focus:ring-1 focus:ring-zinc-400 dark:focus:ring-zinc-600 focus:outline-none transition cursor-pointer">
                    <?php foreach ($modalProjects as $proj): ?>
                        <option value="<?= e($proj['id']) ?>"><?= e($proj['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-medium text-zinc-600 dark:text-zinc-400 mb-1.5">What did you accomplish?</label>
                <textarea name="summary" required rows="2" placeholder="e.g. Completed feature setup and tests..." class="w-full rounded-xl bg-zinc-100/80 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white px-3 py-2 border-0 focus:ring-1 focus:ring-zinc-400 dark:focus:ring-zinc-600 focus:outline-none transition"></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-medium text-zinc-600 dark:text-zinc-400 mb-1.5">Immediate next action</label>
                    <input type="text" name="next_action" placeholder="What to pick up next session?" class="w-full rounded-xl bg-zinc-100/80 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white px-3 py-2 border-0 focus:ring-1 focus:ring-zinc-400 dark:focus:ring-zinc-600 focus:outline-none transition">
                </div>
                <div>
                    <label class="block text-[11px] font-medium text-zinc-600 dark:text-zinc-400 mb-1.5">Duration (minutes)</label>
                    <input type="number" name="duration_minutes" value="30" min="5" step="5" class="w-full rounded-xl bg-zinc-100/80 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white px-3 py-2 border-0 focus:ring-1 focus:ring-zinc-400 dark:focus:ring-zinc-600 focus:outline-none transition">
                </div>
            </div>

            <div>
                <label class="block text-[11px] font-medium text-zinc-600 dark:text-zinc-400 mb-1.5">Continuity notes</label>
                <textarea name="next_session_notes" rows="2" placeholder="File paths, branch names, mental bookmarks..." class="w-full rounded-xl bg-zinc-100/80 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white px-3 py-2 border-0 focus:ring-1 focus:ring-zinc-400 dark:focus:ring-zinc-600 focus:outline-none transition"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/80">
                <button type="button" onclick="closeLogSessionModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-500 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100 dark:hover:bg-zinc-600 transition cursor-pointer">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-sm cursor-pointer active:scale-95">
                    Save session
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function openQuickTodoModal() {
        document.getElementById('quick-todo-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }

    function closeQuickTodoModal() {
        document.getElementById('quick-todo-modal').classList.add('hidden');
    }

    function openLogSessionModal(projectId = null) {
        const modal = document.getElementById('log-session-modal');
        const hiddenId = document.getElementById('log-session-project-id');
        const selectContainer = document.getElementById('log-session-project-select-container');

        if (projectId) {
            hiddenId.value = projectId;
            selectContainer.classList.add('hidden');
        } else {
            hiddenId.value = '';
            selectContainer.classList.remove('hidden');
        }

        modal.classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }

    function closeLogSessionModal() {
        document.getElementById('log-session-modal').classList.add('hidden');
    }

    // Close modals on Escape key
    window.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeQuickTodoModal();
            closeLogSessionModal();
        }
    });
</script>
