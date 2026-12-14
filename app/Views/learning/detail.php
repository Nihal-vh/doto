<div class="w-full space-y-5 min-w-0">
    <!-- Breadcrumb & Top Bar -->
    <div class="flex flex-wrap items-center justify-between gap-2">
        <a href="learning.php" class="inline-flex items-center gap-1.5 text-xs font-medium text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white transition">
            <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>
            <span>Roadmaps</span>
        </a>
        <div class="flex items-center gap-2">
            <button type="button" onclick="openEditRoadmapModal()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-medium bg-white dark:bg-[#18181b] text-zinc-600 dark:text-zinc-300 hover:text-zinc-900 dark:hover:text-white shadow-card transition cursor-pointer">
                <i data-lucide="sliders-horizontal" class="w-3.5 h-3.5"></i>
                <span>Edit roadmap</span>
            </button>
            <button type="button" onclick="openAddTopicModal()" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                <span>Add step</span>
            </button>
        </div>
    </div>

    <!-- Header Card -->
    <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 sm:p-6 space-y-5">
        <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4">
            <div class="space-y-2 max-w-2xl">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-[10px] font-mono font-medium px-2 py-0.5 rounded-full bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300">
                        <?= e($roadmap['category'] ?: 'Roadmap') ?>
                    </span>
                    <span class="text-xs text-zinc-300 dark:text-zinc-600">&middot;</span>
                    <span class="text-xs font-medium capitalize text-zinc-500 dark:text-zinc-400">
                        <?= str_replace('_', ' ', e($roadmap['status'])) ?>
                    </span>
                    <?php if (!empty($phasesMap)): ?>
                        <span class="text-xs text-zinc-300 dark:text-zinc-600">&middot;</span>
                        <span class="text-xs font-mono text-zinc-400"><?= count($phasesMap) ?> phases</span>
                    <?php endif; ?>
                </div>
                <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                    <?= e($roadmap['title']) ?>
                </h1>
                <?php if (!empty($roadmap['description'])): ?>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400 leading-relaxed">
                        <?= e($roadmap['description']) ?>
                    </p>
                <?php endif; ?>
            </div>

            <!-- Dual Metrics & Current Step Focus -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-2 gap-3 shrink-0 lg:min-w-[340px]">
                <div class="p-3.5 rounded-xl bg-zinc-50 dark:bg-[#202023] space-y-1.5">
                    <div class="flex items-center justify-between text-[10px] text-zinc-400">
                        <span>Roadmap path</span>
                        <span class="font-mono font-semibold text-zinc-700 dark:text-zinc-200"><?= $stepCompletionRate ?>%</span>
                    </div>
                    <div class="text-base font-semibold font-mono text-zinc-900 dark:text-white">
                        <?= $completedTopics ?> / <?= $totalTopics ?> steps
                    </div>
                    <div class="w-full bg-zinc-200 dark:bg-zinc-700 h-1.5 rounded-full overflow-hidden">
                        <div class="bg-zinc-700 dark:bg-zinc-200 h-1.5 rounded-full transition-all" style="width: <?= $stepCompletionRate ?>%"></div>
                    </div>
                </div>

                <?php if ($currentTopic): ?>
                    <a href="#step-<?= ($currentStepIndex + 1) ?>" class="p-3.5 rounded-xl bg-zinc-50 dark:bg-[#202023] hover:bg-zinc-100/80 dark:hover:bg-zinc-800/70 transition space-y-1 block">
                        <div class="flex items-center justify-between gap-1 text-[10px] text-emerald-600 dark:text-emerald-400 font-medium">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                Up next · Step <?= str_pad((string)($currentStepIndex + 1), 2, '0', STR_PAD_LEFT) ?>
                            </span>
                            <i data-lucide="arrow-down-right" class="w-3 h-3"></i>
                        </div>
                        <div class="text-xs font-semibold text-zinc-900 dark:text-white truncate">
                            <?= e($currentTopic['title']) ?>
                        </div>
                        <div class="text-[10px] font-mono text-zinc-400 truncate">
                            <?php if (!empty($currentTopic['estimated_time'])): ?>
                                ~<?= e($currentTopic['estimated_time']) ?>
                            <?php else: ?>
                                <?= $completedResources ?> / <?= $totalResources ?> resources
                            <?php endif; ?>
                        </div>
                    </a>
                <?php else: ?>
                    <div class="p-3.5 rounded-xl bg-zinc-50 dark:bg-[#202023] space-y-1.5">
                        <div class="flex items-center justify-between text-[10px] text-zinc-400">
                            <span>Study resources</span>
                            <span class="font-mono font-semibold text-zinc-700 dark:text-zinc-200"><?= $resourceCompletionRate ?>%</span>
                        </div>
                        <div class="text-base font-semibold font-mono text-zinc-900 dark:text-white">
                            <?= $completedResources ?> / <?= $totalResources ?>
                        </div>
                        <div class="w-full bg-zinc-200 dark:bg-zinc-700 h-1.5 rounded-full overflow-hidden">
                            <div class="bg-zinc-700 dark:bg-zinc-200 h-1.5 rounded-full" style="width: <?= $resourceCompletionRate ?>%"></div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Phase Jump Strip (when phases are structured) -->
        <?php if (!empty($phasesMap)): ?>
            <div class="pt-3 border-t border-zinc-100 dark:border-zinc-800/60 flex items-center gap-2 overflow-x-auto pb-0.5">
                <span class="text-[10px] font-mono uppercase tracking-wider text-zinc-400 shrink-0">Phases:</span>
                <?php foreach ($phasesMap as $pm): ?>
                    <?php $phaseDoneAll = $pm['total'] > 0 && $pm['done'] === $pm['total']; ?>
                    <a href="#<?= e($pm['anchor']) ?>" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-medium whitespace-nowrap transition <?= $phaseDoneAll ? 'bg-emerald-50 dark:bg-emerald-950/30 text-emerald-700 dark:text-emerald-300' : 'bg-zinc-100/80 dark:bg-[#202023] text-zinc-600 dark:text-zinc-300 hover:text-zinc-900 dark:hover:text-white' ?>">
                        <span><?= e($pm['label']) ?></span>
                        <span class="font-mono text-[10px] opacity-70"><?= $pm['done'] ?>/<?= $pm['total'] ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Step-by-Step Roadmap Path -->
    <?php if (empty($topics)): ?>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-10 text-center space-y-3">
            <div class="w-9 h-9 rounded-xl bg-zinc-100 dark:bg-zinc-800 text-zinc-400 flex items-center justify-center mx-auto">
                <i data-lucide="route" class="w-4 h-4"></i>
            </div>
            <h3 class="text-xs font-semibold text-zinc-900 dark:text-white">No steps in this roadmap yet</h3>
            <p class="text-xs text-zinc-400 max-w-md mx-auto">
                Add sequential learning steps with phases, key concepts, and resources—or ask Gemini over MCP to populate this roadmap automatically.
            </p>
            <button type="button" onclick="openAddTopicModal()" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                <span>Add Step 01</span>
            </button>
        </div>
    <?php else: ?>
        <div class="relative pl-4 sm:pl-6 space-y-5">
            <!-- Continuous vertical spine -->
            <div class="absolute left-[27px] sm:left-[35px] top-4 bottom-8 w-px bg-zinc-200 dark:bg-zinc-800 pointer-events-none"></div>

            <?php
            $lastRenderedPhase = null;
            foreach ($topics as $index => $topic):
                $stepNumber = $index + 1;
                $stepLabel = str_pad((string)$stepNumber, 2, '0', STR_PAD_LEFT);
                $isCompleted = !empty($topic['completed']);
                $isCurrent = ($currentStepIndex === $index);
                $isMilestone = !empty($topic['is_milestone']);
                $phaseName = trim((string)($topic['phase'] ?? ''));
                $concepts = parseTopicConcepts($topic['key_concepts'] ?? null);
                $resources = $topicResources[$topic['id']] ?? [];

                $showPhaseHeader = ($phaseName !== '' && $phaseName !== $lastRenderedPhase);
                if ($phaseName !== '') {
                    $lastRenderedPhase = $phaseName;
                }
                $phaseMeta = $phaseName !== '' ? ($phasesMap[$phaseName] ?? null) : null;

                $topicPayload = [
                    'id' => $topic['id'],
                    'phase' => $topic['phase'] ?? '',
                    'title' => $topic['title'],
                    'description' => $topic['description'] ?? '',
                    'key_concepts' => $topic['key_concepts'] ?? '',
                    'estimated_time' => $topic['estimated_time'] ?? '',
                    'is_milestone' => $isMilestone ? 1 : 0,
                    'order_index' => (int)($topic['order_index'] ?? $stepNumber),
                ];
            ?>

                <?php if ($showPhaseHeader && $phaseMeta): ?>
                    <div id="<?= e($phaseMeta['anchor']) ?>" class="relative flex items-center gap-3 pt-2 scroll-mt-6">
                        <div class="relative z-10 w-6 h-6 rounded-lg bg-zinc-200 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-200 flex items-center justify-center shrink-0">
                            <i data-lucide="layers" class="w-3 h-3"></i>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-xs font-bold uppercase tracking-wider text-zinc-700 dark:text-zinc-200">
                                <?= e($phaseName) ?>
                            </h2>
                            <span class="text-[10px] font-mono px-2 py-0.5 rounded-full bg-zinc-100 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400">
                                <?= $phaseMeta['done'] ?> / <?= $phaseMeta['total'] ?> done
                            </span>
                        </div>
                    </div>
                <?php endif; ?>

                <div id="step-<?= $stepNumber ?>" class="relative flex items-start gap-3 sm:gap-4 scroll-mt-6">
                    <!-- Step Node Toggle Button on Spine -->
                    <form action="actions.php?action=toggle_topic" method="POST" class="relative z-10 shrink-0 mt-4">
                        <?= csrfField() ?>
                        <input type="hidden" name="id" value="<?= e($topic['id']) ?>">
                        <input type="hidden" name="completed" value="<?= $isCompleted ? '0' : '1' ?>">
                        <input type="hidden" name="redirect_to" value="learning-detail.php?id=<?= urlencode($learningId) ?>#step-<?= $stepNumber ?>">
                        <button type="submit"
                                title="<?= $isCompleted ? 'Mark step incomplete' : 'Mark step complete' ?>"
                                class="w-6 h-6 sm:w-7 sm:h-7 rounded-full flex items-center justify-center text-[10px] font-mono font-bold transition cursor-pointer active:scale-90 <?= $isCompleted
                                    ? 'bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 shadow-xs'
                                    : ($isCurrent
                                        ? 'bg-emerald-500 text-white ring-4 ring-emerald-500/20 shadow-xs'
                                        : 'bg-white dark:bg-[#18181b] text-zinc-600 dark:text-zinc-300 ring-2 ring-zinc-200 dark:ring-zinc-700 hover:ring-zinc-400') ?>">
                            <?php if ($isCompleted): ?>
                                <i data-lucide="check" class="w-3.5 h-3.5"></i>
                            <?php else: ?>
                                <?= $stepLabel ?>
                            <?php endif; ?>
                        </button>
                    </form>

                    <!-- Step Content Card -->
                    <div class="flex-1 min-w-0 rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-4 sm:p-5 space-y-3.5 transition <?= $isCurrent ? 'ring-1 ring-emerald-500/40 dark:ring-emerald-400/30' : '' ?> <?= $isCompleted ? 'opacity-85' : '' ?>">
                        <!-- Step Header Row -->
                        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2.5">
                            <div class="space-y-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="text-[10px] font-mono font-semibold uppercase tracking-wider text-zinc-400">
                                        Step <?= $stepLabel ?>
                                    </span>
                                    <?php if ($isCurrent): ?>
                                        <span class="inline-flex items-center gap-1 text-[10px] font-medium px-2 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            Current step
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($isMilestone): ?>
                                        <span class="inline-flex items-center gap-1 text-[10px] font-medium px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300">
                                            <i data-lucide="flag" class="w-2.5 h-2.5"></i>
                                            Milestone
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($topic['estimated_time'])): ?>
                                        <span class="inline-flex items-center gap-1 text-[10px] font-mono px-2 py-0.5 rounded-full bg-zinc-100 dark:bg-zinc-800 text-zinc-500 dark:text-zinc-400">
                                            <i data-lucide="clock" class="w-2.5 h-2.5"></i>
                                            <?= e($topic['estimated_time']) ?>
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($isCompleted && !empty($topic['completed_at'])): ?>
                                        <span class="text-[10px] font-mono text-zinc-400">
                                            Done <?= date('M j', strtotime($topic['completed_at'])) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <h3 class="text-sm sm:text-base font-semibold text-zinc-900 dark:text-white <?= $isCompleted ? 'line-through text-zinc-400 dark:text-zinc-500' : '' ?>">
                                    <?= e($topic['title']) ?>
                                </h3>

                                <?php if (!empty($topic['description'])): ?>
                                    <p class="text-xs text-zinc-500 dark:text-zinc-400 leading-relaxed">
                                        <?= nl2br(e($topic['description'])) ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <!-- Step Controls -->
                            <div class="flex items-center gap-1 shrink-0 self-start">
                                <?php if ($index > 0): ?>
                                    <form action="actions.php?action=move_topic" method="POST" class="inline">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="id" value="<?= e($topic['id']) ?>">
                                        <input type="hidden" name="direction" value="up">
                                        <input type="hidden" name="redirect_to" value="learning-detail.php?id=<?= urlencode($learningId) ?>#step-<?= max(1, $stepNumber - 1) ?>">
                                        <button type="submit" title="Move step earlier" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 flex items-center justify-center transition cursor-pointer">
                                            <i data-lucide="chevron-up" class="w-3.5 h-3.5"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($index < $totalTopics - 1): ?>
                                    <form action="actions.php?action=move_topic" method="POST" class="inline">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="id" value="<?= e($topic['id']) ?>">
                                        <input type="hidden" name="direction" value="down">
                                        <input type="hidden" name="redirect_to" value="learning-detail.php?id=<?= urlencode($learningId) ?>#step-<?= min($totalTopics, $stepNumber + 1) ?>">
                                        <button type="submit" title="Move step later" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 flex items-center justify-center transition cursor-pointer">
                                            <i data-lucide="chevron-down" class="w-3.5 h-3.5"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>

                                <button type="button"
                                        data-topic="<?= e(json_encode($topicPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
                                        onclick="openEditTopicModal(JSON.parse(this.dataset.topic))"
                                        title="Edit step"
                                        class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 flex items-center justify-center transition cursor-pointer">
                                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                                </button>

                                <button type="button"
                                        onclick="openAddResourceModal('<?= e($topic['id']) ?>')"
                                        title="Add resource to step"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-medium text-zinc-600 dark:text-zinc-300 bg-zinc-100/80 dark:bg-[#202023] hover:bg-zinc-200/70 dark:hover:bg-zinc-800 transition cursor-pointer">
                                    <i data-lucide="plus" class="w-3 h-3"></i>
                                    <span class="hidden sm:inline">Resource</span>
                                </button>

                                <form action="actions.php?action=delete_topic" method="POST" class="inline" onsubmit="return confirm('Delete this roadmap step and its resources?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id" value="<?= e($topic['id']) ?>">
                                    <input type="hidden" name="redirect_to" value="learning-detail.php?id=<?= urlencode($learningId) ?>">
                                    <button type="submit" title="Delete step" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-red-500 hover:bg-zinc-100 dark:hover:bg-zinc-800 flex items-center justify-center transition cursor-pointer">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </button>
                                </form>
                            </div>
                        </div>

                        <!-- Key Concepts / Syllabus Subtopics -->
                        <?php if (!empty($concepts)): ?>
                            <div class="pt-1">
                                <div class="text-[10px] font-mono uppercase tracking-wider text-zinc-400 mb-1.5">Key topics to cover</div>
                                <div class="flex flex-wrap gap-1.5">
                                    <?php foreach ($concepts as $concept): ?>
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] bg-zinc-50 dark:bg-[#202023] text-zinc-700 dark:text-zinc-300">
                                            <span class="w-1 h-1 rounded-full <?= $isCompleted ? 'bg-emerald-500' : 'bg-zinc-400' ?>"></span>
                                            <span><?= e($concept) ?></span>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Resources List under Step -->
                        <?php if (!empty($resources)): ?>
                            <div class="space-y-2 pt-2 border-t border-zinc-100 dark:border-zinc-800/60">
                                <div class="text-[10px] font-mono uppercase tracking-wider text-zinc-400">Study resources (<?= count($resources) ?>)</div>
                                <?php foreach ($resources as $res): ?>
                                    <?php $formattedTs = formatResourceSeconds((int)$res['last_timestamp_seconds']); ?>
                                    <div class="p-2.5 sm:p-3 rounded-xl bg-zinc-50 dark:bg-[#202023] flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                                        <div class="flex items-center gap-2.5 min-w-0 flex-1">
                                            <form action="actions.php?action=update_resource_progress" method="POST">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="id" value="<?= e($res['id']) ?>">
                                                <input type="hidden" name="completed" value="<?= $res['completed'] ? '0' : '1' ?>">
                                                <input type="hidden" name="last_timestamp_seconds" value="<?= (int)$res['last_timestamp_seconds'] ?>">
                                                <input type="hidden" name="redirect_to" value="learning-detail.php?id=<?= urlencode($learningId) ?>#step-<?= $stepNumber ?>">
                                                <button type="submit" class="w-4 h-4 rounded-md flex items-center justify-center transition cursor-pointer active:scale-90 <?= $res['completed'] ? 'bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900' : 'border border-zinc-300 dark:border-zinc-600 hover:border-zinc-500' ?>">
                                                    <?php if ($res['completed']): ?>
                                                        <i data-lucide="check" class="w-2.5 h-2.5"></i>
                                                    <?php endif; ?>
                                                </button>
                                            </form>

                                            <div class="min-w-0 flex-1">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="text-xs font-medium text-zinc-800 dark:text-zinc-200 truncate <?= $res['completed'] ? 'line-through text-zinc-400' : '' ?>">
                                                        <?= e($res['title']) ?>
                                                    </span>
                                                    <?php if (!empty($res['url'])): ?>
                                                        <a href="<?= e($res['url']) ?>" target="_blank" rel="noopener noreferrer" class="text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200 shrink-0">
                                                            <i data-lucide="external-link" class="w-3 h-3"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="flex items-center gap-2 text-[10px] font-mono text-zinc-400">
                                                    <span class="uppercase"><?= e($res['type']) ?></span>
                                                    <?php if ($formattedTs !== ''): ?>
                                                        <span>&middot;</span>
                                                        <span>Saved at <?= e($formattedTs) ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="flex items-center gap-1.5 self-end sm:self-center">
                                            <!-- Timestamp Bookmark Updater -->
                                            <form action="actions.php?action=update_resource_progress" method="POST" class="flex items-center gap-1.5">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="id" value="<?= e($res['id']) ?>">
                                                <input type="hidden" name="completed" value="<?= $res['completed'] ? '1' : '0' ?>">
                                                <input type="hidden" name="redirect_to" value="learning-detail.php?id=<?= urlencode($learningId) ?>#step-<?= $stepNumber ?>">

                                                <div class="flex items-center gap-1 text-xs text-zinc-500 bg-white dark:bg-[#18181b] px-2 py-1 rounded-lg">
                                                    <i data-lucide="clock" class="w-3 h-3 text-zinc-400"></i>
                                                    <input type="number" min="0" name="last_timestamp_seconds" value="<?= (int)$res['last_timestamp_seconds'] ?>" placeholder="Sec" class="w-12 bg-transparent text-right font-mono text-xs text-zinc-800 dark:text-zinc-200 focus:outline-none border-0">
                                                    <span class="font-mono text-[10px] text-zinc-400">s</span>
                                                </div>
                                                <button type="submit" class="px-2.5 py-1 rounded-lg text-xs font-medium bg-zinc-200/80 dark:bg-zinc-800 hover:bg-zinc-300 dark:hover:bg-zinc-700 text-zinc-700 dark:text-zinc-200 cursor-pointer">
                                                    Save
                                                </button>
                                            </form>

                                            <form action="actions.php?action=delete_resource" method="POST" onsubmit="return confirm('Remove this resource?');">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="id" value="<?= e($res['id']) ?>">
                                                <input type="hidden" name="redirect_to" value="learning-detail.php?id=<?= urlencode($learningId) ?>#step-<?= $stepNumber ?>">
                                                <button type="submit" title="Delete resource" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-red-500 flex items-center justify-center transition cursor-pointer">
                                                    <i data-lucide="x" class="w-3.5 h-3.5"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- End-of-Path Add Next Step Node -->
            <div class="relative flex items-center gap-3 sm:gap-4 pt-1">
                <div class="relative z-10 w-6 h-6 sm:w-7 sm:h-7 rounded-full bg-zinc-100 dark:bg-zinc-800 text-zinc-400 flex items-center justify-center shrink-0">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                </div>
                <button type="button" onclick="openAddTopicModal()" class="flex-1 text-left rounded-2xl bg-white/70 dark:bg-[#18181b]/70 hover:bg-white dark:hover:bg-[#18181b] shadow-card p-3.5 sm:p-4 text-xs font-medium text-zinc-500 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white transition cursor-pointer flex items-center justify-between">
                    <span>Add Step <?= str_pad((string)$nextOrderDefault, 2, '0', STR_PAD_LEFT) ?> to this roadmap</span>
                    <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                </button>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Add Step Modal -->
<div id="add-topic-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-900/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeAddTopicModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between border-b border-zinc-100 dark:border-zinc-800/60 pb-3">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Add roadmap step</h3>
            <button type="button" onclick="closeAddTopicModal()" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="actions.php?action=create_topic" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="learning_id" value="<?= e($learningId) ?>">
            <input type="hidden" name="redirect_to" value="learning-detail.php?id=<?= urlencode($learningId) ?>">

            <div class="grid grid-cols-3 gap-3">
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Phase / stage (optional)</label>
                    <input type="text" name="phase" placeholder="e.g. Phase 1: Foundations" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Step #</label>
                    <input type="number" name="order_index" value="<?= $nextOrderDefault ?>" min="1" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Step title</label>
                <input type="text" name="title" required placeholder="e.g. Raft Consensus Algorithm" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3 items-end">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Estimated time</label>
                    <input type="text" name="estimated_time" placeholder="e.g. 2h or 3 days" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <label class="flex items-center gap-2 px-3 py-2 rounded-xl bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-700 dark:text-zinc-200 cursor-pointer">
                    <input type="checkbox" name="is_milestone" value="1" class="rounded border-zinc-300">
                    <span>Milestone checkpoint</span>
                </label>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Key concepts / subtopics (one per line)</label>
                <textarea name="key_concepts" rows="3" placeholder="Leader election&#10;Log replication&#10;Safety invariants" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Notes / goal (optional)</label>
                <textarea name="description" rows="2" placeholder="Practical goal or build deliverable for this step..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeAddTopicModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-800 cursor-pointer">Cancel</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 shadow-xs cursor-pointer">Add step</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Step Modal -->
<div id="edit-topic-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-900/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeEditTopicModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between border-b border-zinc-100 dark:border-zinc-800/60 pb-3">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Edit roadmap step</h3>
            <button type="button" onclick="closeEditTopicModal()" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="actions.php?action=update_topic" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="id" id="edit-topic-id" value="">
            <input type="hidden" name="redirect_to" value="learning-detail.php?id=<?= urlencode($learningId) ?>">

            <div class="grid grid-cols-3 gap-3">
                <div class="col-span-2">
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Phase / stage</label>
                    <input type="text" name="phase" id="edit-topic-phase" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Step #</label>
                    <input type="number" name="order_index" id="edit-topic-order" min="0" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Step title</label>
                <input type="text" name="title" id="edit-topic-title" required class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3 items-end">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Estimated time</label>
                    <input type="text" name="estimated_time" id="edit-topic-est" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <label class="flex items-center gap-2 px-3 py-2 rounded-xl bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-700 dark:text-zinc-200 cursor-pointer">
                    <input type="checkbox" name="is_milestone" id="edit-topic-milestone" value="1" class="rounded border-zinc-300">
                    <span>Milestone checkpoint</span>
                </label>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Key concepts / subtopics (one per line)</label>
                <textarea name="key_concepts" id="edit-topic-concepts" rows="3" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Notes / goal</label>
                <textarea name="description" id="edit-topic-desc" rows="2" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeEditTopicModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-800 cursor-pointer">Cancel</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 shadow-xs cursor-pointer">Save step</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Roadmap Modal -->
<div id="edit-roadmap-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-900/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeEditRoadmapModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between border-b border-zinc-100 dark:border-zinc-800/60 pb-3">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Edit roadmap details</h3>
            <button type="button" onclick="closeEditRoadmapModal()" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="actions.php?action=update_learning" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="id" value="<?= e($learningId) ?>">
            <input type="hidden" name="redirect_to" value="learning-detail.php?id=<?= urlencode($learningId) ?>">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Title</label>
                <input type="text" name="title" required value="<?= e($roadmap['title']) ?>" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Category</label>
                    <input type="text" name="category" value="<?= e($roadmap['category'] ?? '') ?>" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Status</label>
                    <select name="status" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <?php foreach (['not_started' => 'Not Started', 'in_progress' => 'In Progress', 'completed' => 'Completed', 'paused' => 'Paused', 'archived' => 'Archived'] as $sv => $sl): ?>
                            <option value="<?= e($sv) ?>" <?= $roadmap['status'] === $sv ? 'selected' : '' ?>><?= e($sl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Description</label>
                <textarea name="description" rows="3" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none"><?= e($roadmap['description'] ?? '') ?></textarea>
            </div>

            <div class="flex items-center justify-between pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="if (confirm('Delete this entire roadmap and all steps?')) document.getElementById('delete-roadmap-form').submit();" class="text-xs font-medium text-red-500 hover:text-red-600 cursor-pointer">
                    Delete roadmap
                </button>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="closeEditRoadmapModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-800 cursor-pointer">Cancel</button>
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 shadow-xs cursor-pointer">Save</button>
                </div>
            </div>
        </form>

        <form id="delete-roadmap-form" action="actions.php?action=delete_learning" method="POST" class="hidden">
            <?= csrfField() ?>
            <input type="hidden" name="id" value="<?= e($learningId) ?>">
        </form>
    </div>
</div>

<!-- Add Resource Modal -->
<div id="add-resource-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-900/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeAddResourceModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between border-b border-zinc-100 dark:border-zinc-800/60 pb-3">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Add resource to step</h3>
            <button type="button" onclick="closeAddResourceModal()" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="actions.php?action=create_resource" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="topic_id" id="resource-topic-id" value="">
            <input type="hidden" name="redirect_to" value="learning-detail.php?id=<?= urlencode($learningId) ?>">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Resource title</label>
                <input type="text" name="title" required placeholder="e.g. MIT 6.824 Lecture 3" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Type</label>
                    <select name="type" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="video">Video</option>
                        <option value="article">Article</option>
                        <option value="course">Course</option>
                        <option value="documentation">Documentation</option>
                        <option value="book">Book Chapter</option>
                        <option value="project">Practice / Project</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">URL (optional)</label>
                    <input type="url" name="url" placeholder="https://..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeAddResourceModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-800 cursor-pointer">Cancel</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 shadow-xs cursor-pointer">Add resource</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openAddTopicModal() {
        document.getElementById('add-topic-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeAddTopicModal() {
        document.getElementById('add-topic-modal').classList.add('hidden');
    }
    function openEditTopicModal(topic) {
        document.getElementById('edit-topic-id').value = topic.id || '';
        document.getElementById('edit-topic-phase').value = topic.phase || '';
        document.getElementById('edit-topic-order').value = topic.order_index ?? 1;
        document.getElementById('edit-topic-title').value = topic.title || '';
        document.getElementById('edit-topic-est').value = topic.estimated_time || '';
        document.getElementById('edit-topic-milestone').checked = Boolean(Number(topic.is_milestone || 0));
        document.getElementById('edit-topic-concepts').value = topic.key_concepts || '';
        document.getElementById('edit-topic-desc').value = topic.description || '';
        document.getElementById('edit-topic-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeEditTopicModal() {
        document.getElementById('edit-topic-modal').classList.add('hidden');
    }
    function openEditRoadmapModal() {
        document.getElementById('edit-roadmap-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeEditRoadmapModal() {
        document.getElementById('edit-roadmap-modal').classList.add('hidden');
    }
    function openAddResourceModal(topicId) {
        document.getElementById('resource-topic-id').value = topicId;
        document.getElementById('add-resource-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeAddResourceModal() {
        document.getElementById('add-resource-modal').classList.add('hidden');
    }
</script>
