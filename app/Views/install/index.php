<!DOCTYPE html>
<html lang="en" class="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>Install DOTO (Hostinger / PHP + MySQL / SQLite)</title>
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-[#111113] text-zinc-100 min-h-screen flex items-center justify-center p-4">
  <div class="w-full max-w-md bg-[#18181b] rounded-2xl p-6 shadow-2xl space-y-5">
    <div class="text-center space-y-1">
      <div class="mx-auto flex h-10 w-10 items-center justify-center rounded-xl bg-white text-zinc-950 font-bold text-lg mb-2">
        D
      </div>
      <h1 class="text-xl font-bold text-white">DOTO Setup Wizard</h1>
      <p class="text-xs text-zinc-400">Hostinger Shared Hosting, Docker, or SQLite</p>
    </div>

    <?php if ($error): ?>
      <div class="rounded-xl bg-red-950/50 text-red-300 text-xs p-3">
        <?= htmlspecialchars($error) ?>
      </div>
    <?php endif; ?>

    <?php if ($message): ?>
      <div class="rounded-xl bg-emerald-950/50 text-emerald-300 text-xs p-3 space-y-2">
        <p><?= htmlspecialchars($message) ?></p>
        <a href="login.php" class="inline-block px-3 py-1.5 rounded-lg bg-emerald-500 text-zinc-950 font-semibold text-xs hover:bg-emerald-400">
          Go to Login &rarr;
        </a>
      </div>
    <?php else: ?>
      <form method="POST" class="space-y-3.5">
        <div>
          <label class="text-[11px] text-zinc-400 block mb-1">Database Engine</label>
          <select name="db_driver" id="db_driver" onchange="document.getElementById('mysql-fields').classList.toggle('hidden', this.value === 'sqlite')" class="w-full h-9 px-3 rounded-xl bg-[#202023] text-xs text-white focus:outline-none">
            <option value="mysql">MySQL (Hostinger hPanel / Server)</option>
            <option value="sqlite">SQLite (Zero-config local file)</option>
          </select>
        </div>

        <div id="mysql-fields" class="space-y-2 pt-1 border-t border-zinc-800/80">
          <p class="text-xs font-semibold text-zinc-300">MySQL Credentials</p>
          <div class="grid grid-cols-3 gap-2">
            <div class="col-span-2">
              <label class="text-[11px] text-zinc-400 block mb-1">Host (usually localhost)</label>
              <input type="text" name="db_host" value="<?= htmlspecialchars(DB_HOST === '127.0.0.1' ? 'localhost' : DB_HOST) ?>" class="w-full h-9 px-3 rounded-xl bg-[#202023] text-xs font-mono text-white focus:outline-none" />
            </div>
            <div>
              <label class="text-[11px] text-zinc-400 block mb-1">Port</label>
              <input type="text" name="db_port" value="<?= htmlspecialchars(DB_PORT) ?>" class="w-full h-9 px-3 rounded-xl bg-[#202023] text-xs font-mono text-white focus:outline-none" />
            </div>
          </div>
          <div>
            <label class="text-[11px] text-zinc-400 block mb-1">Database Name (e.g. u123456_doto)</label>
            <input type="text" name="db_name" value="<?= htmlspecialchars(DB_NAME) ?>" class="w-full h-9 px-3 rounded-xl bg-[#202023] text-xs font-mono text-white focus:outline-none" />
          </div>
          <div class="grid grid-cols-2 gap-2">
            <div>
              <label class="text-[11px] text-zinc-400 block mb-1">DB Username</label>
              <input type="text" name="db_user" value="<?= htmlspecialchars(DB_USER) ?>" class="w-full h-9 px-3 rounded-xl bg-[#202023] text-xs font-mono text-white focus:outline-none" />
            </div>
            <div>
              <label class="text-[11px] text-zinc-400 block mb-1">DB Password</label>
              <input type="password" name="db_pass" value="" placeholder="••••••••" class="w-full h-9 px-3 rounded-xl bg-[#202023] text-xs text-white focus:outline-none" />
            </div>
          </div>
        </div>

        <div class="pt-1 border-t border-zinc-800/80">
          <p class="text-xs font-semibold text-zinc-300 mb-2">Initial Account (Optional)</p>
          <div class="space-y-2">
            <div>
              <label class="text-[11px] text-zinc-400 block mb-1">Name</label>
              <input type="text" name="admin_name" placeholder="Nihal" class="w-full h-9 px-3 rounded-xl bg-[#202023] text-xs text-white focus:outline-none" />
            </div>
            <div>
              <label class="text-[11px] text-zinc-400 block mb-1">Email</label>
              <input type="email" name="admin_email" placeholder="you@example.com" class="w-full h-9 px-3 rounded-xl bg-[#202023] text-xs text-white focus:outline-none" />
            </div>
            <div>
              <label class="text-[11px] text-zinc-400 block mb-1">Password</label>
              <input type="password" name="admin_password" placeholder="••••••••" class="w-full h-9 px-3 rounded-xl bg-[#202023] text-xs text-white focus:outline-none" />
            </div>
          </div>
        </div>

        <button type="submit" class="w-full h-10 rounded-xl bg-white text-zinc-950 font-semibold text-xs hover:bg-zinc-200 transition-colors cursor-pointer">
          Save Config &amp; Initialize Tables
        </button>
      </form>
    <?php endif; ?>
  </div>
</body>
</html>
