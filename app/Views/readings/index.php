<div class="w-full space-y-5 min-w-0">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Technical Readings
            </h1>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-0.5">
                Track books, whitepapers, and articles with exact page bookmarks and next reading goals.
            </p>
        </div>
        <button type="button" onclick="document.getElementById('new-reading-modal').classList.remove('hidden')" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
            <span>Add reading</span>
        </button>
    </div>

    <!-- Status Filter Pills (Borderless) -->
    <div class="flex items-center gap-1 p-1 rounded-2xl bg-white dark:bg-[#18181b] shadow-card overflow-x-auto self-start sm:self-auto">
        <?php
            $tabs = [
                'reading' => 'Currently reading (' . $counts['reading'] . ')',
                'want_to_read' => 'Want to read (' . $counts['want_to_read'] . ')',
                'completed' => 'Finished (' . $counts['completed'] . ')',
            ];
            foreach ($tabs as $k => $lbl):
                $isActive = ($statusFilter === $k);
        ?>
            <a href="readings.php?status=<?= $k ?>" class="px-3 py-1.5 rounded-xl text-xs font-medium whitespace-nowrap transition-all <?= $isActive ? 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900 shadow-2xs' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                <?= $lbl ?>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Readings Shelf (Minimal Book Cover Grid) -->
    <?php if (empty($readings)): ?>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] shadow-card p-10 text-center space-y-3">
            <div class="w-8 h-8 rounded-xl bg-zinc-100 dark:bg-zinc-800 text-zinc-400 flex items-center justify-center mx-auto">
                <i data-lucide="book-open" class="w-4 h-4"></i>
            </div>
            <h3 class="text-xs font-semibold text-zinc-900 dark:text-white">No items found</h3>
            <p class="text-xs text-zinc-400 max-w-sm mx-auto">
                Add a book or paper to track your reading progress and set targets.
            </p>
            <button type="button" onclick="document.getElementById('new-reading-modal').classList.remove('hidden')" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                <span>Add reading</span>
            </button>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-x-5 gap-y-7 w-full">
            <?php foreach ($readings as $r): ?>
                <?php
                    $cur = (int)$r['current_page'];
                    $tot = (int)$r['total_pages'];
                    $pct = ($tot > 0) ? min(100, (int)round(($cur / $tot) * 100)) : 0;
                    $pieDash = round(($pct / 100) * 18.85, 2);
                    $bookJson = json_encode($r, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
                ?>
                <div class="flex flex-col group">
                    <!-- Pure Book Cover -->
                    <div onclick='openBookInfoModal(<?= $bookJson ?>)'
                         title="<?= e($r['title']) ?><?= !empty($r['author']) ? ' — ' . e($r['author']) : '' ?>"
                         class="relative aspect-[2/3] w-full rounded-lg overflow-hidden shadow-md hover:shadow-xl hover:-translate-y-1 transition-all duration-200 cursor-pointer bg-zinc-200 dark:bg-zinc-800">
                        <?php if (!empty($r['cover_url'])): ?>
                            <img src="<?= e($r['cover_url']) ?>" alt="<?= e($r['title']) ?>" class="w-full h-full object-cover">
                        <?php else: ?>
                            <div class="w-full h-full bg-gradient-to-br from-zinc-700 via-zinc-800 to-zinc-950 text-white p-3.5 flex flex-col justify-between select-none">
                                <span class="text-[9px] font-mono uppercase tracking-wider text-zinc-400">
                                    <?= e($r['format'] ?? 'Book') ?>
                                </span>
                                <div class="space-y-1.5 my-auto">
                                    <div class="text-xs sm:text-sm font-bold leading-snug line-clamp-3">
                                        <?= e($r['title']) ?>
                                    </div>
                                    <?php if (!empty($r['author'])): ?>
                                        <div class="text-[10px] text-zinc-400 line-clamp-1">
                                            <?= e($r['author']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="w-6 h-0.5 bg-zinc-600 rounded-full"></div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Minimal Footer Under Cover (Progress Pie + Info Icon) -->
                    <div class="mt-2 flex items-center justify-between px-0.5 text-[11px] text-zinc-500 dark:text-zinc-400">
                        <button type="button" onclick='openBookInfoModal(<?= $bookJson ?>)' class="flex items-center gap-1.5 hover:text-zinc-900 dark:hover:text-white transition-colors cursor-pointer" title="Progress & info">
                            <?php if ($pct > 0): ?>
                                <svg class="w-3 h-3 shrink-0" viewBox="0 0 16 16" aria-hidden="true">
                                    <circle cx="8" cy="8" r="6" class="fill-zinc-300 dark:fill-zinc-700" />
                                    <circle cx="8" cy="8" r="3" fill="none" class="stroke-zinc-600 dark:stroke-zinc-300" stroke-width="6" stroke-dasharray="<?= $pieDash ?> 18.85" transform="rotate(-90 8 8)" />
                                </svg>
                                <span class="font-medium leading-none"><?= $pct ?>%</span>
                            <?php else: ?>
                                <span class="w-2.5 h-2.5 rounded-full bg-zinc-300 dark:bg-zinc-700 inline-block shrink-0"></span>
                            <?php endif; ?>
                        </button>

                        <button type="button" onclick='openBookInfoModal(<?= $bookJson ?>)' class="p-0.5 rounded text-zinc-400 hover:text-zinc-900 dark:hover:text-white transition-colors cursor-pointer" title="Book info &amp; update">
                            <i data-lucide="info" class="w-3.5 h-3.5"></i>
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Modal: Book Info & Quick Update -->
<div id="book-info-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-900/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeBookInfoModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-start gap-3.5 min-w-0">
                <div id="info-book-cover-wrap" class="w-16 h-24 shrink-0 rounded-lg overflow-hidden shadow-md bg-zinc-200 dark:bg-zinc-800 flex items-center justify-center"></div>
                <div class="min-w-0 space-y-1">
                    <span id="info-book-format" class="inline-block text-[10px] font-mono font-medium px-2 py-0.5 rounded-full bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-400"></span>
                    <h3 id="info-book-title" class="text-sm font-semibold text-zinc-900 dark:text-white leading-snug"></h3>
                    <p id="info-book-author" class="text-xs text-zinc-500 dark:text-zinc-400"></p>
                </div>
            </div>
            <button type="button" onclick="closeBookInfoModal()" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200 flex items-center justify-center cursor-pointer shrink-0">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <!-- Progress -->
        <div class="space-y-1.5">
            <div class="flex justify-between text-[11px] font-mono text-zinc-400">
                <span id="info-book-pages"></span>
                <span id="info-book-pct" class="font-semibold text-zinc-700 dark:text-zinc-300"></span>
            </div>
            <div class="w-full bg-zinc-100 dark:bg-zinc-800 h-1.5 rounded-full overflow-hidden">
                <div id="info-book-bar" class="bg-zinc-700 dark:bg-zinc-200 h-1.5 rounded-full transition-all duration-300" style="width: 0%"></div>
            </div>
        </div>

        <!-- Goal -->
        <div id="info-book-goal-wrap" class="hidden p-2.5 rounded-xl bg-zinc-50 dark:bg-[#202023] text-xs text-zinc-600 dark:text-zinc-400 flex items-start gap-2">
            <i data-lucide="target" class="w-3.5 h-3.5 text-zinc-400 mt-0.5 shrink-0"></i>
            <div>
                <span class="font-medium text-zinc-700 dark:text-zinc-300">Goal:</span>
                <span id="info-book-goal"></span>
            </div>
        </div>

        <!-- Update Page & Actions -->
        <div class="pt-3 border-t border-zinc-100 dark:border-zinc-800/60 flex items-center justify-between gap-2">
            <form action="actions.php?action=update_reading" method="POST" class="flex items-center gap-2">
                <?= csrfField() ?>
                <input type="hidden" name="id" id="info-update-id" value="">
                <input type="hidden" name="total_pages" id="info-update-total" value="">
                <input type="hidden" name="status" id="info-update-status" value="">
                <input type="hidden" name="redirect_to" value="readings.php?status=<?= urlencode($statusFilter) ?>">

                <label for="info-update-page" class="text-xs text-zinc-400">Page:</label>
                <input type="number" name="current_page" id="info-update-page" min="0" class="w-20 px-2.5 py-1.5 rounded-xl border-0 bg-zinc-100/70 dark:bg-[#202023] font-mono text-xs text-center text-zinc-900 dark:text-white focus:outline-none">
                <button type="submit" class="px-3.5 py-1.5 rounded-xl font-medium text-xs bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 shadow-xs cursor-pointer">
                    Update
                </button>
            </form>

            <div class="flex items-center gap-1">
                <button type="button" id="info-edit-btn" class="w-8 h-8 rounded-xl text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100 dark:hover:bg-zinc-600 flex items-center justify-center cursor-pointer transition" title="Edit details">
                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                </button>
                <form action="actions.php?action=delete_reading" method="POST" onsubmit="return confirm('Remove this reading item?');" class="inline">
                    <?= csrfField() ?>
                    <input type="hidden" name="id" id="info-delete-id" value="">
                    <input type="hidden" name="redirect_to" value="readings.php?status=<?= urlencode($statusFilter) ?>">
                    <button type="submit" class="w-8 h-8 rounded-xl text-zinc-400 hover:text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/30 flex items-center justify-center cursor-pointer transition" title="Delete">
                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal: New Reading Item (Borderless Dialog) -->
<div id="new-reading-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-900/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) this.classList.add('hidden')">
    <div class="relative w-full max-w-lg rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between border-b border-zinc-100 dark:border-zinc-800/60 pb-3">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Add reading item</h3>
            <button type="button" onclick="document.getElementById('new-reading-modal').classList.add('hidden')" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="actions.php?action=create_reading" method="POST" enctype="multipart/form-data" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="redirect_to" value="readings.php">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Title</label>
                    <input type="text" name="title" required placeholder="e.g. Designing Data-Intensive Applications" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Author</label>
                    <input type="text" name="author" placeholder="e.g. Martin Kleppmann" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Format</label>
                    <select name="format" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="book" selected>Book</option>
                        <option value="article">Article</option>
                        <option value="paper">Whitepaper</option>
                        <option value="newsletter">Newsletter</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Status</label>
                    <select name="status" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="reading" selected>Currently reading</option>
                        <option value="want_to_read">Want to read</option>
                        <option value="completed">Completed</option>
                    </select>
                </div>
            </div>

            <!-- Cover Image Options -->
            <div class="space-y-2 p-3 rounded-xl bg-zinc-50 dark:bg-[#202023]">
                <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Book Cover Page</label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div>
                        <span class="block text-[11px] text-zinc-400 mb-1">Option A: Image URL</span>
                        <input type="url" name="cover_url" placeholder="https://.../cover.jpg" class="w-full bg-white dark:bg-[#18181b] text-xs text-zinc-800 dark:text-zinc-100 rounded-lg px-2.5 py-1.5 border-0 focus:outline-none">
                    </div>
                    <div>
                        <span class="block text-[11px] text-zinc-400 mb-1">Option B: Upload file</span>
                        <input type="file" name="cover_file" accept="image/*" class="w-full text-xs text-zinc-500 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-medium file:bg-zinc-200 dark:file:bg-zinc-800 file:text-zinc-700 dark:file:text-zinc-200 hover:file:bg-zinc-300">
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Total pages</label>
                    <input type="number" name="total_pages" placeholder="560" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Current page</label>
                    <input type="number" name="current_page" value="0" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Next reading goal</label>
                <input type="text" name="next_reading_goal" placeholder="e.g. Finish Chapter 3 by Friday" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="document.getElementById('new-reading-modal').classList.add('hidden')" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 cursor-pointer">Cancel</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 shadow-xs cursor-pointer">Add book</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Edit Reading Item (Borderless Dialog) -->
<div id="edit-reading-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-900/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeEditReadingModal()">
    <div class="relative w-full max-w-lg rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between border-b border-zinc-100 dark:border-zinc-800/60 pb-3">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">Edit reading item</h3>
            <button type="button" onclick="closeEditReadingModal()" class="w-6 h-6 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="actions.php?action=update_reading" method="POST" enctype="multipart/form-data" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="id" id="edit-reading-id" value="">
            <input type="hidden" name="redirect_to" value="readings.php?status=<?= urlencode($statusFilter) ?>">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Title</label>
                    <input type="text" name="title" id="edit-reading-title" required class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Author</label>
                    <input type="text" name="author" id="edit-reading-author" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Format</label>
                    <select name="format" id="edit-reading-format" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="book">Book</option>
                        <option value="article">Article</option>
                        <option value="paper">Whitepaper</option>
                        <option value="newsletter">Newsletter</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Status</label>
                    <select name="status" id="edit-reading-status" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="reading">Currently reading</option>
                        <option value="want_to_read">Want to read</option>
                        <option value="completed">Completed</option>
                    </select>
                </div>
            </div>

            <!-- Cover Image Options -->
            <div class="space-y-2 p-3 rounded-xl bg-zinc-50 dark:bg-[#202023]">
                <label class="block text-xs font-medium text-zinc-700 dark:text-zinc-300">Book Cover Page</label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div>
                        <span class="block text-[11px] text-zinc-400 mb-1">Cover Image URL</span>
                        <input type="url" name="cover_url" id="edit-reading-cover-url" placeholder="https://.../cover.jpg" class="w-full bg-white dark:bg-[#18181b] text-xs text-zinc-800 dark:text-zinc-100 rounded-lg px-2.5 py-1.5 border-0 focus:outline-none">
                    </div>
                    <div>
                        <span class="block text-[11px] text-zinc-400 mb-1">Or upload new file</span>
                        <input type="file" name="cover_file" accept="image/*" class="w-full text-xs text-zinc-500 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-medium file:bg-zinc-200 dark:file:bg-zinc-800 file:text-zinc-700 dark:file:text-zinc-200 hover:file:bg-zinc-300">
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Total pages</label>
                    <input type="number" name="total_pages" id="edit-reading-total-pages" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Current page</label>
                    <input type="number" name="current_page" id="edit-reading-current-page" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Next reading goal</label>
                <input type="text" name="next_reading_goal" id="edit-reading-goal" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-800 dark:text-zinc-100 rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeEditReadingModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 cursor-pointer">Cancel</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 shadow-xs cursor-pointer">Save changes</button>
            </div>
        </form>
    </div>
</div>

<script>
    let currentBookInfoItem = null;

    function openBookInfoModal(item) {
        currentBookInfoItem = item;
        const cur = parseInt(item.current_page || 0, 10);
        const tot = parseInt(item.total_pages || 0, 10);
        const pct = tot > 0 ? Math.min(100, Math.round((cur / tot) * 100)) : 0;

        const coverWrap = document.getElementById('info-book-cover-wrap');
        coverWrap.innerHTML = '';
        if (item.cover_url) {
            const img = document.createElement('img');
            img.src = item.cover_url;
            img.alt = item.title || '';
            img.className = 'w-full h-full object-cover';
            coverWrap.appendChild(img);
        } else {
            const fallback = document.createElement('div');
            fallback.className = 'w-full h-full bg-gradient-to-br from-zinc-700 via-zinc-800 to-zinc-950 text-white p-2 flex items-center justify-center text-center';
            const icon = document.createElement('i');
            icon.setAttribute('data-lucide', 'book-open');
            icon.className = 'w-5 h-5 opacity-50';
            fallback.appendChild(icon);
            coverWrap.appendChild(fallback);
        }

        const fmt = item.format ? (item.format.charAt(0).toUpperCase() + item.format.slice(1)) : 'Book';
        document.getElementById('info-book-format').textContent = fmt;
        document.getElementById('info-book-title').textContent = item.title || '';
        const authorEl = document.getElementById('info-book-author');
        if (item.author) {
            authorEl.textContent = 'by ' + item.author;
            authorEl.classList.remove('hidden');
        } else {
            authorEl.textContent = '';
            authorEl.classList.add('hidden');
        }

        document.getElementById('info-book-pages').textContent = 'p. ' + cur + ' / ' + (tot > 0 ? tot : '?');
        document.getElementById('info-book-pct').textContent = pct + '%';
        document.getElementById('info-book-bar').style.width = pct + '%';

        const goalWrap = document.getElementById('info-book-goal-wrap');
        if (item.next_reading_goal) {
            document.getElementById('info-book-goal').textContent = item.next_reading_goal;
            goalWrap.classList.remove('hidden');
        } else {
            goalWrap.classList.add('hidden');
        }

        document.getElementById('info-update-id').value = item.id || '';
        document.getElementById('info-update-total').value = tot > 0 ? tot : '';
        document.getElementById('info-update-status').value = item.status || 'reading';
        const pageInput = document.getElementById('info-update-page');
        pageInput.value = cur;
        pageInput.max = tot > 0 ? tot : 99999;

        document.getElementById('info-delete-id').value = item.id || '';
        document.getElementById('info-edit-btn').onclick = function() {
            closeBookInfoModal();
            openEditReadingModal(currentBookInfoItem);
        };

        document.getElementById('book-info-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }

    function closeBookInfoModal() {
        document.getElementById('book-info-modal').classList.add('hidden');
    }

    function openEditReadingModal(item) {
        document.getElementById('edit-reading-id').value = item.id || '';
        document.getElementById('edit-reading-title').value = item.title || '';
        document.getElementById('edit-reading-author').value = item.author || '';
        document.getElementById('edit-reading-format').value = item.format || 'book';
        document.getElementById('edit-reading-status').value = item.status || 'reading';
        document.getElementById('edit-reading-cover-url').value = item.cover_url || '';
        document.getElementById('edit-reading-total-pages').value = item.total_pages || '';
        document.getElementById('edit-reading-current-page').value = item.current_page || '0';
        document.getElementById('edit-reading-goal').value = item.next_reading_goal || '';

        document.getElementById('edit-reading-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }

    function closeEditReadingModal() {
        document.getElementById('edit-reading-modal').classList.add('hidden');
    }
</script>
