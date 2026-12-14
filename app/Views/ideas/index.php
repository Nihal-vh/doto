<div class="w-full space-y-5 min-w-0">
    <!-- Header -->
    <div>
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
            Ideas Scratchpad
        </h1>
        <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-0.5">
            Capture rough thoughts, hardware concepts, and app sparks before they slip away. Promote any idea into a project, goal, or task.
        </p>
    </div>

    <!-- Instant Idea Capture Card -->
    <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-4 sm:p-5">
        <form action="actions.php?action=create_idea" method="POST" class="space-y-3">
            <?= csrfField() ?>
            <input type="hidden" name="redirect_to" value="ideas.php<?= $catFilter !== 'all' ? '?category=' . urlencode($catFilter) : '' ?>">

            <input type="text" name="title" required placeholder="Capture an idea headline..." class="w-full px-3.5 py-2.5 rounded-xl bg-zinc-100/70 dark:bg-[#202023] text-sm font-medium text-zinc-900 dark:text-white border-0 focus:outline-none">

            <textarea name="content" rows="2" placeholder="Notes, architecture thoughts, parts needed, or why this could work..." class="w-full px-3.5 py-2 rounded-xl bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-200 border-0 focus:outline-none"></textarea>

            <div class="flex flex-wrap items-center justify-between gap-2.5">
                <div class="flex flex-wrap items-center gap-2">
                    <select name="category" class="px-3 py-1.5 rounded-xl bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-700 dark:text-zinc-300 border-0 focus:outline-none">
                        <option value="general">General</option>
                        <option value="app">App / Software</option>
                        <option value="hardware">Hardware Build</option>
                        <option value="business">Business</option>
                        <option value="content">Content</option>
                        <option value="life">Life</option>
                    </select>

                    <select name="stage" class="px-3 py-1.5 rounded-xl bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-700 dark:text-zinc-300 border-0 focus:outline-none">
                        <option value="spark">Raw spark</option>
                        <option value="exploring">Exploring</option>
                        <option value="ready">Ready to build</option>
                    </select>

                    <label class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-600 dark:text-zinc-300 cursor-pointer select-none">
                        <input type="checkbox" name="is_pinned" value="1" class="rounded text-zinc-900 focus:ring-0">
                        <span>Pin</span>
                    </label>
                </div>

                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer">
                    Save idea
                </button>
            </div>
        </form>
    </div>

    <!-- Category Filter Pills -->
    <div class="flex items-center gap-1 p-1 rounded-2xl bg-white dark:bg-[#18181b] shadow-card overflow-x-auto self-start sm:self-auto">
        <?php
            $cats = [
                'all' => 'All',
                'app' => 'App / Dev',
                'hardware' => 'Hardware',
                'business' => 'Business',
                'content' => 'Content',
                'life' => 'Life',
                'general' => 'General',
            ];
            foreach ($cats as $k => $lbl):
                $isActive = ($catFilter === $k);
        ?>
            <a href="ideas.php?category=<?= $k ?>" class="px-3 py-1.5 rounded-xl text-xs font-medium whitespace-nowrap transition-all <?= $isActive ? 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900 shadow-2xs' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                <?= $lbl ?>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Ideas Grid -->
    <?php if (empty($ideas)): ?>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-10 text-center space-y-2.5">
            <div class="w-9 h-9 rounded-xl bg-zinc-100 dark:bg-zinc-800 text-zinc-400 flex items-center justify-center mx-auto">
                <i data-lucide="lightbulb" class="w-4 h-4"></i>
            </div>
            <h3 class="text-xs font-semibold text-zinc-900 dark:text-white">No ideas captured yet</h3>
            <p class="text-xs text-zinc-400 max-w-sm mx-auto">
                Use the scratchpad above whenever inspiration strikes.
            </p>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5 w-full">
            <?php foreach ($ideas as $idea): ?>
                <?php
                    $stageLabels = ['spark' => 'Raw spark', 'exploring' => 'Exploring', 'ready' => 'Ready to build'];
                    $ideaJson = json_encode($idea, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                ?>
                <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-5 flex flex-col justify-between space-y-4">
                    <div class="space-y-2.5">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-medium bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300">
                                    <?= e(ucfirst($idea['category'])) ?>
                                </span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-medium <?= $idea['stage'] === 'ready' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-zinc-100/70 dark:bg-[#202023] text-zinc-500 dark:text-zinc-400' ?>">
                                    <?= e($stageLabels[$idea['stage']] ?? 'Spark') ?>
                                </span>
                            </div>

                            <div class="flex items-center gap-1 shrink-0">
                                <form action="actions.php?action=toggle_pin_idea" method="POST">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id" value="<?= e($idea['id']) ?>">
                                    <input type="hidden" name="is_pinned" value="<?= $idea['is_pinned'] ? '0' : '1' ?>">
                                    <input type="hidden" name="redirect_to" value="ideas.php?category=<?= urlencode($catFilter) ?>">
                                    <button type="submit" class="w-7 h-7 rounded-lg flex items-center justify-center cursor-pointer transition <?= $idea['is_pinned'] ? 'text-amber-500 bg-amber-50 dark:bg-amber-950/40' : 'text-zinc-400 hover:text-amber-500 hover:bg-zinc-100 dark:hover:bg-zinc-600' ?>" title="<?= $idea['is_pinned'] ? 'Unpin' : 'Pin idea' ?>">
                                        <i data-lucide="pin" class="w-3.5 h-3.5"></i>
                                    </button>
                                </form>
                                <button type="button" onclick='openEditIdeaModal(<?= $ideaJson ?>)' class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100 dark:hover:bg-zinc-600 flex items-center justify-center cursor-pointer transition" title="Edit">
                                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                                </button>
                                <form action="actions.php?action=delete_idea" method="POST" onsubmit="return confirm('Delete this idea?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id" value="<?= e($idea['id']) ?>">
                                    <input type="hidden" name="redirect_to" value="ideas.php?category=<?= urlencode($catFilter) ?>">
                                    <button type="submit" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/30 flex items-center justify-center cursor-pointer transition" title="Delete">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </button>
                                </form>
                            </div>
                        </div>

                        <h3 class="text-sm font-semibold text-zinc-900 dark:text-white leading-snug">
                            <?= e($idea['title']) ?>
                        </h3>
                        <?php if (!empty($idea['content'])): ?>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400 whitespace-pre-line leading-relaxed">
                                <?= e($idea['content']) ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <!-- Promote Actions -->
                    <div class="pt-3 border-t border-zinc-100 dark:border-zinc-800/60 flex items-center justify-between gap-2 text-[11px]">
                        <span class="font-mono text-zinc-400"><?= formatRelativeTime($idea['updated_at']) ?></span>
                        <div class="flex items-center gap-1">
                            <form action="actions.php?action=promote_idea" method="POST">
                                <?= csrfField() ?>
                                <input type="hidden" name="id" value="<?= e($idea['id']) ?>">
                                <input type="hidden" name="target" value="todo">
                                <button type="submit" class="px-2 py-1 rounded-lg bg-zinc-100 dark:bg-[#202023] text-zinc-600 dark:text-zinc-300 hover:text-zinc-900 dark:hover:text-white cursor-pointer transition" title="Send to Today's Tasks">
                                    + Task
                                </button>
                            </form>
                            <form action="actions.php?action=promote_idea" method="POST">
                                <?= csrfField() ?>
                                <input type="hidden" name="id" value="<?= e($idea['id']) ?>">
                                <input type="hidden" name="target" value="goal">
                                <button type="submit" class="px-2 py-1 rounded-lg bg-zinc-100 dark:bg-[#202023] text-zinc-600 dark:text-zinc-300 hover:text-zinc-900 dark:hover:text-white cursor-pointer transition" title="Turn into Goal">
                                    + Goal
                                </button>
                            </form>
                            <form action="actions.php?action=promote_idea" method="POST">
                                <?= csrfField() ?>
                                <input type="hidden" name="id" value="<?= e($idea['id']) ?>">
                                <input type="hidden" name="target" value="project">
                                <button type="submit" class="px-2 py-1 rounded-lg bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 cursor-pointer transition" title="Promote to Project">
                                    + Project
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Modal: Edit Idea -->
<div id="edit-idea-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-950/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeEditIdeaModal()">
    <div class="relative w-full max-w-lg rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Edit idea</h3>
            <button type="button" onclick="closeEditIdeaModal()" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="actions.php?action=update_idea" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="id" id="edit-idea-id" value="">
            <input type="hidden" name="redirect_to" value="ideas.php?category=<?= urlencode($catFilter) ?>">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Title</label>
                <input type="text" name="title" id="edit-idea-title" required class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Category</label>
                    <select name="category" id="edit-idea-category" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="general">General</option>
                        <option value="app">App / Software</option>
                        <option value="hardware">Hardware Build</option>
                        <option value="business">Business</option>
                        <option value="content">Content</option>
                        <option value="life">Life</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Stage</label>
                    <select name="stage" id="edit-idea-stage" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="spark">Raw spark</option>
                        <option value="exploring">Exploring</option>
                        <option value="ready">Ready to build</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Notes</label>
                <textarea name="content" id="edit-idea-content" rows="4" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeEditIdeaModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 cursor-pointer">Cancel</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 shadow-xs cursor-pointer">Save changes</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openEditIdeaModal(item) {
        document.getElementById('edit-idea-id').value = item.id || '';
        document.getElementById('edit-idea-title').value = item.title || '';
        document.getElementById('edit-idea-category').value = item.category || 'general';
        document.getElementById('edit-idea-stage').value = item.stage || 'spark';
        document.getElementById('edit-idea-content').value = item.content || '';
        document.getElementById('edit-idea-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeEditIdeaModal() {
        document.getElementById('edit-idea-modal').classList.add('hidden');
    }
</script>
