<div class="w-full space-y-5 min-w-0">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Learning Roadmaps
            </h1>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-0.5">
                Step-by-step skill paths with phases, key concepts, milestones, and study bookmarks.
            </p>
        </div>
        <button type="button" onclick="openCreateRoadmapModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer self-start sm:self-auto">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
            <span>New roadmap</span>
        </button>
    </div>

    <!-- Filter Pills -->
    <div class="flex items-center gap-1.5 overflow-x-auto pb-1">
        <?php
        $filterLabels = [
            'all' => 'All',
            'in_progress' => 'In Progress',
            'not_started' => 'Not Started',
            'completed' => 'Completed',
            'paused' => 'Paused',
        ];
        foreach ($filterLabels as $key => $label):
            $active = $statusFilter === $key;
        ?>
            <a href="learning.php<?= $key === 'all' ? '' : '?status=' . urlencode($key) ?>"
               class="px-3 py-1.5 rounded-xl text-xs font-medium whitespace-nowrap transition <?= $active ? 'bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 shadow-xs' : 'bg-white dark:bg-[#18181b] text-zinc-500 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white shadow-card' ?>">
                <?= e($label) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Roadmaps List Grid -->
    <?php if (empty($roadmaps)): ?>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-10 text-center space-y-3">
            <div class="w-9 h-9 rounded-xl bg-zinc-100 dark:bg-zinc-800 text-zinc-400 flex items-center justify-center mx-auto">
                <i data-lucide="map" class="w-4 h-4"></i>
            </div>
            <h3 class="text-xs font-semibold text-zinc-900 dark:text-white">
                <?= $statusFilter === 'all' ? 'No learning roadmaps yet' : 'No roadmaps in this status' ?>
            </h3>
            <p class="text-xs text-zinc-400 max-w-sm mx-auto">
                Create a step-by-step track for a language, architecture, or hardware discipline—or ask Gemini over MCP to scaffold one for you.
            </p>
            <button type="button" onclick="openCreateRoadmapModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                <span>Create roadmap</span>
            </button>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5 w-full">
            <?php foreach ($roadmaps as $item): ?>
                <?php
                    $tot = (int)$item['total_topics'];
                    $comp = (int)$item['completed_topics'];
                    $pct = ($tot > 0) ? (int)round(($comp / $tot) * 100) : 0;
                    $totRes = (int)$item['total_resources'];
                    $compRes = (int)$item['completed_resources'];
                    $nextStepNum = $tot > 0 ? min($tot, $comp + 1) : 1;
                    $statusClasses = match ($item['status']) {
                        'completed' => 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300',
                        'in_progress' => 'bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300',
                        default => 'bg-zinc-100 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400',
                    };
                ?>
                <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 flex flex-col justify-between hover:shadow-md transition-all group">
                    <div class="space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[10px] font-mono font-medium px-2 py-0.5 rounded-full <?= $statusClasses ?>">
                                <?= str_replace('_', ' ', e($item['status'])) ?>
                            </span>
                            <?php if (!empty($item['category'])): ?>
                                <span class="text-[10px] text-zinc-400 truncate"><?= e($item['category']) ?></span>
                            <?php endif; ?>
                        </div>

                        <div>
                            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white group-hover:underline">
                                <a href="learning-detail.php?id=<?= urlencode($item['id']) ?>">
                                    <?= e($item['title']) ?>
                                </a>
                            </h3>
                            <?php if (!empty($item['description'])): ?>
                                <p class="text-xs text-zinc-400 mt-1 line-clamp-2">
                                    <?= e($item['description']) ?>
                                </p>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($item['current_topic_title'])): ?>
                            <a href="learning-detail.php?id=<?= urlencode($item['id']) ?>" class="block p-2.5 rounded-xl bg-zinc-50 dark:bg-[#202023] hover:bg-zinc-100/80 dark:hover:bg-zinc-800/70 transition space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="inline-flex items-center gap-1.5 text-[10px] font-medium text-emerald-600 dark:text-emerald-400">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Step <?= str_pad((string)$nextStepNum, 2, '0', STR_PAD_LEFT) ?> · Up next
                                    </span>
                                    <?php if (!empty($item['current_topic_est'])): ?>
                                        <span class="text-[10px] font-mono text-zinc-400"><?= e($item['current_topic_est']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-xs font-medium text-zinc-800 dark:text-zinc-200 truncate">
                                    <?= e($item['current_topic_title']) ?>
                                </div>
                                <?php if (!empty($item['current_topic_phase'])): ?>
                                    <div class="text-[10px] text-zinc-400 truncate">
                                        <?= e($item['current_topic_phase']) ?>
                                    </div>
                                <?php endif; ?>
                            </a>
                        <?php elseif ($tot > 0 && $comp === $tot): ?>
                            <div class="p-2.5 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/30 flex items-center gap-2 text-[11px] font-medium text-emerald-700 dark:text-emerald-300">
                                <i data-lucide="check-circle-2" class="w-3.5 h-3.5 shrink-0"></i>
                                <span>All <?= $tot ?> roadmap steps done</span>
                            </div>
                        <?php endif; ?>

                        <!-- Step & Resource Progress Bar -->
                        <div class="space-y-1 pt-1">
                            <div class="flex justify-between text-[11px] font-mono text-zinc-400">
                                <span><?= $comp ?> / <?= $tot ?> steps<?= $totRes > 0 ? " · {$compRes}/{$totRes} res" : '' ?></span>
                                <span class="font-semibold text-zinc-700 dark:text-zinc-300"><?= $pct ?>%</span>
                            </div>
                            <div class="w-full bg-zinc-100 dark:bg-zinc-800 h-1.5 rounded-full overflow-hidden">
                                <div class="bg-zinc-700 dark:bg-zinc-200 h-1.5 rounded-full transition-all" style="width: <?= $pct ?>%"></div>
                            </div>
                        </div>
                    </div>

                    <div class="pt-3 mt-3 border-t border-zinc-100 dark:border-zinc-800/60 flex items-center justify-between">
                        <a href="learning-detail.php?id=<?= urlencode($item['id']) ?>" class="text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white flex items-center gap-1 transition">
                            <span>Open roadmap</span>
                            <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                        </a>
                        <span class="text-[10px] font-mono text-zinc-400"><?= formatRelativeTime($item['updated_at']) ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Create Roadmap Modal -->
<div id="create-roadmap-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-900/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeCreateRoadmapModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between border-b border-zinc-100 dark:border-zinc-800/60 pb-3">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Create learning roadmap</h3>
            <button type="button" onclick="closeCreateRoadmapModal()" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="actions.php?action=create_learning" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="redirect_to" value="learning.php">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Roadmap title</label>
                <input type="text" name="title" required placeholder="e.g. Distributed Systems in Go" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Category / domain</label>
                    <input type="text" name="category" placeholder="e.g. Backend, Embedded" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Status</label>
                    <select name="status" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="in_progress">In Progress</option>
                        <option value="not_started">Not Started</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Description / goal</label>
                <textarea name="description" rows="2" placeholder="What competencies or outcome will this track build?" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Starter steps (optional, one per line)</label>
                <textarea name="starter_steps" rows="4" placeholder="Phase 1: Basics :: Memory & Ownership&#10;Phase 1: Basics :: Structs & Traits&#10;Phase 2: Async :: Tokio & Channels" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
                <p class="text-[10px] text-zinc-400 mt-1">Use <span class="font-mono">Phase :: Topic</span> or plain topic names, or leave empty to build step by step.</p>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeCreateRoadmapModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 cursor-pointer">Cancel</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 shadow-xs cursor-pointer">Create roadmap</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openCreateRoadmapModal() {
        document.getElementById('create-roadmap-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeCreateRoadmapModal() {
        document.getElementById('create-roadmap-modal').classList.add('hidden');
    }
</script>
