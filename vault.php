<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$user = requireAuth();
$userId = $user['id'];
$db = Database::getInstance();

$typeFilter = $_GET['type'] ?? 'all';
$projectFilter = trim((string)($_GET['project_id'] ?? ''));
$query = trim((string)($_GET['q'] ?? ''));

$activeNav = 'vault';
$pageTitle = 'Vault & Snippets';

$sql = 'SELECT v.*, p.name as project_name FROM vault_snippets v LEFT JOIN projects p ON v.project_id = p.id WHERE v.user_id = ?';
$params = [$userId];
if ($typeFilter !== 'all' && in_array($typeFilter, ['env_var', 'ssh_command', 'sql_snippet', 'credential_ref', 'architecture_note'], true)) {
    $sql .= ' AND v.type = ?';
    $params[] = $typeFilter;
} else {
    $typeFilter = 'all';
}
if ($projectFilter !== '') {
    $sql .= ' AND v.project_id = ?';
    $params[] = $projectFilter;
}
if ($query !== '') {
    $like = '%' . $query . '%';
    $sql .= ' AND (v.title LIKE ? OR v.tags LIKE ? OR v.content LIKE ?)';
    array_push($params, $like, $like, $like);
}
$sql .= ' ORDER BY v.updated_at DESC';
$stmt = $db->prepare($sql);
$stmt->execute($params);
$snippets = $stmt->fetchAll();

$pStmt = $db->prepare('SELECT id, name FROM projects WHERE user_id = ? ORDER BY name ASC');
$pStmt->execute([$userId]);
$userProjects = $pStmt->fetchAll();

$typeLabels = [
    'env_var' => 'Env Var',
    'ssh_command' => 'SSH / Deploy',
    'sql_snippet' => 'SQL Snippet',
    'credential_ref' => 'Credential Ref',
    'architecture_note' => 'Architecture',
];

require_once __DIR__ . '/includes/layout-start.php';
?>

<div class="w-full space-y-5 min-w-0">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Vault &amp; Snippets
            </h1>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-0.5">
                Deploy commands, SQL queries, env variable references, and architecture notes.
            </p>
        </div>
        <button type="button" onclick="openCreateVaultModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer self-start sm:self-auto">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
            <span>New snippet</span>
        </button>
    </div>

    <!-- Search & Filter Bar -->
    <form method="GET" action="vault.php" class="flex flex-wrap items-center gap-2">
        <input type="text" name="q" value="<?= e($query) ?>" placeholder="Search title, tags (hostinger, nginx, r2), or code..." class="flex-1 min-w-[200px] bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 rounded-xl px-3.5 py-2 text-xs text-zinc-900 dark:text-white focus:outline-none">
        <select name="type" onchange="this.form.submit()" class="bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 rounded-xl px-3 py-2 text-xs text-zinc-700 dark:text-zinc-200 focus:outline-none">
            <option value="all" <?= $typeFilter === 'all' ? 'selected' : '' ?>>All types</option>
            <?php foreach ($typeLabels as $k => $lbl): ?>
                <option value="<?= e($k) ?>" <?= $typeFilter === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if (!empty($userProjects)): ?>
            <select name="project_id" onchange="this.form.submit()" class="bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 rounded-xl px-3 py-2 text-xs text-zinc-700 dark:text-zinc-200 focus:outline-none">
                <option value="">All projects</option>
                <?php foreach ($userProjects as $up): ?>
                    <option value="<?= e($up['id']) ?>" <?= $projectFilter === $up['id'] ? 'selected' : '' ?>><?= e($up['name']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <button type="submit" class="px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">Search</button>
    </form>

    <!-- Snippets List -->
    <?php if (empty($snippets)): ?>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-10 text-center space-y-3">
            <div class="w-9 h-9 rounded-xl bg-zinc-100 dark:bg-zinc-800 text-zinc-400 flex items-center justify-center mx-auto">
                <i data-lucide="terminal" class="w-4 h-4"></i>
            </div>
            <h3 class="text-xs font-semibold text-zinc-900 dark:text-white">No snippets saved yet</h3>
            <p class="text-xs text-zinc-400 max-w-sm mx-auto">
                Store SSH deploy commands, Nginx blocks, SQL snippets, or credential references cleanly.
            </p>
            <button type="button" onclick="openCreateVaultModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                <span>Add snippet</span>
            </button>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <?php foreach ($snippets as $s): ?>
                <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-5 space-y-3 flex flex-col justify-between">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="space-y-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-medium bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300">
                                        <?= e($typeLabels[$s['type']] ?? $s['type']) ?>
                                    </span>
                                    <?php if (!empty($s['project_name'])): ?>
                                        <a href="project-detail.php?id=<?= urlencode($s['project_id']) ?>" class="text-[10px] font-mono text-zinc-400 hover:text-zinc-900 dark:hover:text-white underline">
                                            <?= e($s['project_name']) ?>
                                        </a>
                                    <?php endif; ?>
                                </div>
                                <h3 class="text-sm font-semibold text-zinc-900 dark:text-white"><?= e($s['title']) ?></h3>
                            </div>

                            <div class="flex items-center gap-1 shrink-0">
                                <button type="button" onclick="navigator.clipboard.writeText(<?= e(json_encode((string)$s['content'])) ?>); if(window.showToast) showToast('Snippet copied', 'success');" class="px-2.5 py-1 rounded-lg text-[11px] font-medium bg-zinc-100 dark:bg-[#202023] text-zinc-700 dark:text-zinc-200 hover:bg-zinc-200 dark:hover:bg-zinc-700 cursor-pointer">
                                    Copy
                                </button>
                                <button type="button"
                                        data-snippet="<?= e(json_encode([
                                            'id' => $s['id'],
                                            'title' => $s['title'],
                                            'type' => $s['type'],
                                            'project_id' => $s['project_id'] ?? '',
                                            'tags' => $s['tags'] ?? '',
                                            'content' => $s['content'],
                                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
                                        onclick="openEditVaultModal(JSON.parse(this.dataset.snippet))"
                                        class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 flex items-center justify-center cursor-pointer transition" title="Edit">
                                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                                </button>
                                <form action="actions.php?action=delete_vault_snippet" method="POST" onsubmit="return confirm('Delete this snippet?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id" value="<?= e($s['id']) ?>">
                                    <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'vault.php') ?>">
                                    <button type="submit" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/30 flex items-center justify-center cursor-pointer transition" title="Delete">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </button>
                                </form>
                            </div>
                        </div>

                        <pre class="p-3.5 rounded-xl bg-zinc-50 dark:bg-[#111113] border border-zinc-200/70 dark:border-zinc-800/70 text-[11px] font-mono text-zinc-800 dark:text-zinc-200 overflow-x-auto whitespace-pre-wrap break-all max-h-56 overflow-y-auto"><?= e($s['content']) ?></pre>
                    </div>

                    <div class="flex items-center justify-between gap-2 pt-1 text-[10px] font-mono text-zinc-400">
                        <div class="flex flex-wrap gap-1">
                            <?php if (!empty($s['tags'])): ?>
                                <?php foreach (array_filter(array_map('trim', explode(',', (string)$s['tags']))) as $tag): ?>
                                    <a href="vault.php?q=<?= urlencode($tag) ?>" class="px-2 py-0.5 rounded bg-zinc-100 dark:bg-[#202023] text-zinc-500 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white">#<?= e($tag) ?></a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        <span class="shrink-0"><?= formatRelativeTime($s['updated_at']) ?></span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Create / Edit Vault Snippet Modal -->
<div id="vault-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-950/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeVaultModal()">
    <div class="relative w-full max-w-lg rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <h3 id="vault-modal-title" class="text-sm font-semibold text-zinc-900 dark:text-white">New vault snippet</h3>
            <button type="button" onclick="closeVaultModal()" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="vault-modal-form" action="actions.php?action=create_vault_snippet" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="id" id="vault-field-id" value="">
            <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'vault.php') ?>">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Title</label>
                <input type="text" name="title" id="vault-field-title" required placeholder="e.g. Hostinger Nginx Reverse Proxy" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Type</label>
                    <select name="type" id="vault-field-type" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <?php foreach ($typeLabels as $k => $lbl): ?>
                            <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Project (optional)</label>
                    <select name="project_id" id="vault-field-project" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="">None</option>
                        <?php foreach ($userProjects as $up): ?>
                            <option value="<?= e($up['id']) ?>"><?= e($up['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Tags (comma-separated)</label>
                <input type="text" name="tags" id="vault-field-tags" placeholder="hostinger, nginx, vps, r2" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Content / Command / Note</label>
                <textarea name="content" id="vault-field-content" rows="6" required placeholder="Paste command, config, SQL, or note..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeVaultModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 cursor-pointer">Cancel</button>
                <button type="submit" id="vault-modal-submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">Save snippet</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openCreateVaultModal() {
        const f = document.getElementById('vault-modal-form');
        f.action = 'actions.php?action=create_vault_snippet';
        f.reset();
        document.getElementById('vault-field-id').value = '';
        document.getElementById('vault-modal-title').innerText = 'New vault snippet';
        document.getElementById('vault-modal-submit').innerText = 'Save snippet';
        document.getElementById('vault-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function openEditVaultModal(s) {
        const f = document.getElementById('vault-modal-form');
        f.action = 'actions.php?action=update_vault_snippet';
        document.getElementById('vault-field-id').value = s.id || '';
        document.getElementById('vault-field-title').value = s.title || '';
        document.getElementById('vault-field-type').value = s.type || 'architecture_note';
        document.getElementById('vault-field-project').value = s.project_id || '';
        document.getElementById('vault-field-tags').value = s.tags || '';
        document.getElementById('vault-field-content').value = s.content || '';
        document.getElementById('vault-modal-title').innerText = 'Edit vault snippet';
        document.getElementById('vault-modal-submit').innerText = 'Update snippet';
        document.getElementById('vault-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeVaultModal() {
        document.getElementById('vault-modal').classList.add('hidden');
    }
</script>

<?php require_once __DIR__ . '/includes/layout-end.php'; ?>
