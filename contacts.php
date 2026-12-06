<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

$user = requireAuth();
$userId = $user['id'];
$db = Database::getInstance();

$contextFilter = $_GET['context'] ?? 'all';
$projectFilter = trim((string)($_GET['project_id'] ?? ''));
$search = trim((string)($_GET['q'] ?? ''));

$activeNav = 'contacts';
$pageTitle = 'Contacts';

$sql = 'SELECT c.*, p.name as project_name FROM contacts c LEFT JOIN projects p ON c.project_id = p.id WHERE c.user_id = ?';
$params = [$userId];
if ($contextFilter !== 'all' && in_array($contextFilter, ['syntista', 'freelance', 'college', 'personal'], true)) {
    $sql .= ' AND c.context = ?';
    $params[] = $contextFilter;
} else {
    $contextFilter = 'all';
}
if ($projectFilter !== '') {
    $sql .= ' AND c.project_id = ?';
    $params[] = $projectFilter;
}
if ($search !== '') {
    $like = '%' . $search . '%';
    $sql .= ' AND (c.name LIKE ? OR c.role LIKE ? OR c.phone_or_handle LIKE ? OR c.notes LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
$sql .= ' ORDER BY c.name ASC';
$stmt = $db->prepare($sql);
$stmt->execute($params);
$contacts = $stmt->fetchAll();

// Context counts
$counts = ['all' => 0, 'syntista' => 0, 'freelance' => 0, 'college' => 0, 'personal' => 0];
$cStmt = $db->prepare('SELECT context, COUNT(*) as cnt FROM contacts WHERE user_id = ? GROUP BY context');
$cStmt->execute([$userId]);
foreach ($cStmt->fetchAll() as $row) {
    $cnt = (int)$row['cnt'];
    $counts['all'] += $cnt;
    if (isset($counts[$row['context']])) {
        $counts[$row['context']] = $cnt;
    }
}

$pStmt = $db->prepare('SELECT id, name FROM projects WHERE user_id = ? ORDER BY name ASC');
$pStmt->execute([$userId]);
$userProjects = $pStmt->fetchAll();

require_once __DIR__ . '/includes/layout-start.php';
?>

<div class="w-full space-y-5 min-w-0">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-baseline justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-zinc-900 dark:text-white">
                Contacts &amp; Stakeholders
            </h1>
            <p class="text-xs text-zinc-400 dark:text-zinc-500 mt-0.5">
                Co-founders, freelance clients, college contacts, and project collaborators.
            </p>
        </div>
        <button type="button" onclick="openCreateContactModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 hover:bg-zinc-600 dark:hover:bg-zinc-300 transition shadow-xs cursor-pointer self-start sm:self-auto">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
            <span>New contact</span>
        </button>
    </div>

    <!-- Filters Bar -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
        <div class="flex items-center gap-1 p-1 rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 overflow-x-auto self-start">
            <?php
                $tabs = [
                    'all' => 'All (' . $counts['all'] . ')',
                    'syntista' => 'Syntista (' . $counts['syntista'] . ')',
                    'freelance' => 'Freelance (' . $counts['freelance'] . ')',
                    'college' => 'College (' . $counts['college'] . ')',
                    'personal' => 'Personal (' . $counts['personal'] . ')',
                ];
                foreach ($tabs as $k => $lbl):
                    $active = ($contextFilter === $k);
            ?>
                <a href="contacts.php?context=<?= urlencode($k) ?><?= $projectFilter ? '&project_id=' . urlencode($projectFilter) : '' ?><?= $search ? '&q=' . urlencode($search) : '' ?>"
                   class="px-3 py-1.5 rounded-xl text-xs font-medium whitespace-nowrap transition-all <?= $active ? 'bg-zinc-700 text-white dark:bg-zinc-200 dark:text-zinc-900' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>">
                    <?= e($lbl) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <form method="GET" action="contacts.php" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="context" value="<?= e($contextFilter) ?>">
            <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search name, role, handle..." class="bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 rounded-xl px-3 py-1.5 text-xs text-zinc-900 dark:text-white focus:outline-none">
            <?php if (!empty($userProjects)): ?>
                <select name="project_id" onchange="this.form.submit()" class="bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 rounded-xl px-2.5 py-1.5 text-xs text-zinc-700 dark:text-zinc-300 focus:outline-none">
                    <option value="">All projects</option>
                    <?php foreach ($userProjects as $up): ?>
                        <option value="<?= e($up['id']) ?>" <?= $projectFilter === $up['id'] ? 'selected' : '' ?>><?= e($up['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-medium bg-zinc-100 dark:bg-[#202023] text-zinc-700 dark:text-zinc-200 cursor-pointer">Filter</button>
        </form>
    </div>

    <!-- Contacts Grid -->
    <?php if (empty($contacts)): ?>
        <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-10 text-center space-y-3">
            <div class="w-9 h-9 rounded-xl bg-zinc-100 dark:bg-zinc-800 text-zinc-400 flex items-center justify-center mx-auto">
                <i data-lucide="users" class="w-4 h-4"></i>
            </div>
            <h3 class="text-xs font-semibold text-zinc-900 dark:text-white">No contacts found</h3>
            <p class="text-xs text-zinc-400 max-w-sm mx-auto">
                Keep track of stakeholders across Syntista, freelance projects, IGNOU college, and personal connections.
            </p>
            <button type="button" onclick="openCreateContactModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                <span>Add contact</span>
            </button>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php foreach ($contacts as $c): ?>
                <?php
                    $ctxBadge = match ($c['context']) {
                        'syntista' => 'bg-zinc-800 text-white dark:bg-zinc-200 dark:text-zinc-900',
                        'freelance' => 'bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-200',
                        'college' => 'bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300',
                        default => 'bg-zinc-50 dark:bg-[#202023] text-zinc-500 dark:text-zinc-400',
                    };
                ?>
                <div class="rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 p-5 flex flex-col justify-between gap-4">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="w-8 h-8 rounded-xl bg-zinc-100 dark:bg-[#202023] text-zinc-800 dark:text-zinc-200 flex items-center justify-center text-xs font-bold font-mono shrink-0">
                                    <?= strtoupper(substr($c['name'], 0, 1)) ?>
                                </div>
                                <div class="min-w-0">
                                    <h3 class="text-sm font-semibold text-zinc-900 dark:text-white truncate"><?= e($c['name']) ?></h3>
                                    <?php if (!empty($c['role'])): ?>
                                        <p class="text-[11px] text-zinc-500 dark:text-zinc-400 truncate"><?= e($c['role']) ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-medium shrink-0 <?= $ctxBadge ?>">
                                <?= e($c['context']) ?>
                            </span>
                        </div>

                        <?php if (!empty($c['phone_or_handle'])): ?>
                            <div class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-zinc-50 dark:bg-[#202023]">
                                <span class="text-xs font-mono text-zinc-700 dark:text-zinc-200 truncate"><?= e($c['phone_or_handle']) ?></span>
                                <button type="button" onclick="navigator.clipboard.writeText(<?= e(json_encode((string)$c['phone_or_handle'])) ?>); if(window.showToast) showToast('Copied handle', 'success');" class="text-[10px] text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200 cursor-pointer shrink-0">
                                    Copy
                                </button>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($c['notes'])): ?>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400 leading-relaxed line-clamp-3"><?= nl2br(e($c['notes'])) ?></p>
                        <?php endif; ?>

                        <div class="flex flex-wrap items-center gap-2.5 text-[11px] font-mono text-zinc-400">
                            <?php if (!empty($c['project_name'])): ?>
                                <a href="project-detail.php?id=<?= urlencode($c['project_id']) ?>" class="inline-flex items-center gap-1 hover:text-zinc-900 dark:hover:text-white underline underline-offset-2">
                                    <i data-lucide="folder" class="w-3 h-3"></i>
                                    <span><?= e($c['project_name']) ?></span>
                                </a>
                            <?php endif; ?>
                            <span>
                                Last contacted: <?= !empty($c['last_contacted']) ? formatDate($c['last_contacted'], 'M j, Y') : 'Never' ?>
                            </span>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-zinc-100 dark:border-zinc-800/60 flex items-center justify-between gap-2">
                        <form action="actions.php?action=touch_contact" method="POST">
                            <?= csrfField() ?>
                            <input type="hidden" name="id" value="<?= e($c['id']) ?>">
                            <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'contacts.php') ?>">
                            <button type="submit" class="px-2.5 py-1 rounded-lg text-[11px] font-medium bg-zinc-100 dark:bg-[#202023] text-zinc-700 dark:text-zinc-200 hover:bg-zinc-200 dark:hover:bg-zinc-700 transition cursor-pointer">
                                Contacted today
                            </button>
                        </form>
                        <div class="flex items-center gap-1">
                            <button type="button"
                                    data-contact="<?= e(json_encode([
                                        'id' => $c['id'],
                                        'name' => $c['name'],
                                        'role' => $c['role'] ?? '',
                                        'context' => $c['context'],
                                        'phone_or_handle' => $c['phone_or_handle'] ?? '',
                                        'project_id' => $c['project_id'] ?? '',
                                        'last_contacted' => $c['last_contacted'] ?? '',
                                        'notes' => $c['notes'] ?? '',
                                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
                                    onclick="openEditContactModal(JSON.parse(this.dataset.contact))"
                                    class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-800 dark:hover:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 flex items-center justify-center cursor-pointer transition" title="Edit contact">
                                <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                            </button>
                            <form action="actions.php?action=delete_contact" method="POST" onsubmit="return confirm('Delete this contact?');">
                                <?= csrfField() ?>
                                <input type="hidden" name="id" value="<?= e($c['id']) ?>">
                                <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'contacts.php') ?>">
                                <button type="submit" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/30 flex items-center justify-center cursor-pointer transition" title="Delete">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Create / Edit Contact Modal -->
<div id="contact-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-zinc-950/40 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4" onclick="if (event.target === this) closeContactModal()">
    <div class="relative w-full max-w-md rounded-t-3xl sm:rounded-2xl bg-white dark:bg-[#18181b] border border-zinc-200/80 dark:border-zinc-800/80 shadow-2xl p-5 sm:p-6 pb-8 sm:pb-6 safe-bottom space-y-4 mobile-sheet max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-zinc-300 dark:bg-zinc-700 mx-auto sm:hidden"></div>
        <div class="flex items-center justify-between pb-3 border-b border-zinc-100 dark:border-zinc-800/60">
            <h3 id="contact-modal-title" class="text-sm font-semibold text-zinc-900 dark:text-white">New contact</h3>
            <button type="button" onclick="closeContactModal()" class="w-7 h-7 rounded-lg text-zinc-400 hover:text-zinc-600 flex items-center justify-center cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="contact-modal-form" action="actions.php?action=create_contact" method="POST" class="space-y-3.5">
            <?= csrfField() ?>
            <input type="hidden" name="id" id="contact-field-id" value="">
            <input type="hidden" name="redirect_to" value="<?= e($_SERVER['REQUEST_URI'] ?? 'contacts.php') ?>">

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Full name</label>
                <input type="text" name="name" id="contact-field-name" required placeholder="e.g. Arjun Nair" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Context</label>
                    <select name="context" id="contact-field-context" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="syntista">Syntista</option>
                        <option value="freelance">Freelance</option>
                        <option value="college">College</option>
                        <option value="personal" selected>Personal</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Role</label>
                    <input type="text" name="role" id="contact-field-role" placeholder="Co-founder, Client..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Phone / Handle / Email</label>
                <input type="text" name="phone_or_handle" id="contact-field-handle" placeholder="+91 98..., @github, email" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Project link</label>
                    <select name="project_id" id="contact-field-project" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                        <option value="">None</option>
                        <?php foreach ($userProjects as $up): ?>
                            <option value="<?= e($up['id']) ?>"><?= e($up['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Last contacted</label>
                    <input type="date" name="last_contacted" id="contact-field-last" class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs font-mono text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-zinc-600 dark:text-zinc-400 mb-1">Notes</label>
                <textarea name="notes" id="contact-field-notes" rows="2" placeholder="Important context, follow-ups..." class="w-full bg-zinc-100/70 dark:bg-[#202023] text-xs text-zinc-900 dark:text-white rounded-xl px-3 py-2 border-0 focus:outline-none"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-zinc-100 dark:border-zinc-800/60">
                <button type="button" onclick="closeContactModal()" class="px-3.5 py-2 rounded-xl text-xs font-medium text-zinc-600 dark:text-zinc-400 hover:bg-zinc-100 cursor-pointer">Cancel</button>
                <button type="submit" id="contact-modal-submit" class="px-4 py-2 rounded-xl text-xs font-medium bg-zinc-700 dark:bg-zinc-200 text-white dark:text-zinc-900 cursor-pointer">Save contact</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openCreateContactModal() {
        const f = document.getElementById('contact-modal-form');
        f.action = 'actions.php?action=create_contact';
        f.reset();
        document.getElementById('contact-field-id').value = '';
        document.getElementById('contact-modal-title').innerText = 'New contact';
        document.getElementById('contact-modal-submit').innerText = 'Save contact';
        document.getElementById('contact-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function openEditContactModal(c) {
        const f = document.getElementById('contact-modal-form');
        f.action = 'actions.php?action=update_contact';
        document.getElementById('contact-field-id').value = c.id || '';
        document.getElementById('contact-field-name').value = c.name || '';
        document.getElementById('contact-field-context').value = c.context || 'personal';
        document.getElementById('contact-field-role').value = c.role || '';
        document.getElementById('contact-field-handle').value = c.phone_or_handle || '';
        document.getElementById('contact-field-project').value = c.project_id || '';
        document.getElementById('contact-field-last').value = c.last_contacted || '';
        document.getElementById('contact-field-notes').value = c.notes || '';
        document.getElementById('contact-modal-title').innerText = 'Edit contact';
        document.getElementById('contact-modal-submit').innerText = 'Update contact';
        document.getElementById('contact-modal').classList.remove('hidden');
        if (window.lucide) lucide.createIcons();
    }
    function closeContactModal() {
        document.getElementById('contact-modal').classList.add('hidden');
    }
</script>

<?php require_once __DIR__ . '/includes/layout-end.php'; ?>
