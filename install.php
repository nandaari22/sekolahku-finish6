<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

registerSksdErrorGuards();

$status = null;
$error = null;

if (PHP_SAPI === 'cli' || ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' || isset($_GET['run'])) {
    try {
        $result = Database::installSchemaAndSeed();
        $status = "Database `{$result['database']}` berhasil disiapkan ({$result['statements_executed']} perintah SQL dijalankan).";
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

if (PHP_SAPI === 'cli') {
    echo $status ? "[OK] {$status}\n" : "[ERROR] {$error}\n";
    exit($error ? 1 : 0);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Instalasi Database — <?= htmlspecialchars(APP_NAME) ?></title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: #f1f5f9; color: #0f172a; }
  </style>
</head>
<body class="min-h-screen bg-slate-100 flex items-center justify-center p-4">
  <div class="max-w-lg w-full bg-white rounded-2xl shadow-lg border border-indigo-100 overflow-hidden">
    <div class="h-2 bg-gradient-to-r from-indigo-600 via-blue-600 to-teal-500"></div>
    <div class="p-6 space-y-5">
      <div>
        <span class="text-xs font-bold uppercase tracking-wider text-indigo-600">Setup PHP <?= PHP_VERSION ?></span>
        <h1 class="text-xl font-bold text-slate-900 mt-1"><?= htmlspecialchars(APP_NAME) ?></h1>
        <p class="text-xs text-slate-500 mt-1">
          Inisialisasi database MySQL/MariaDB <code class="font-mono bg-slate-100 px-1.5 py-0.5 rounded"><?= htmlspecialchars(DB_NAME) ?></code> beserta seluruh tabel &amp; data awal.
        </p>
      </div>

      <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 text-xs space-y-1.5 font-mono text-slate-700">
        <div>DB_HOST : <?= htmlspecialchars(DB_HOST) ?>:<?= DB_PORT ?></div>
        <div>DB_NAME : <?= htmlspecialchars(DB_NAME) ?></div>
        <div>DB_USER : <?= htmlspecialchars(DB_USER) ?></div>
        <div>PHP_VER : <?= PHP_VERSION ?></div>
      </div>

      <?php if ($status): ?>
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">
          <?= htmlspecialchars($status) ?>
        </div>
        <a href="login.php" class="block w-full text-center py-2.5 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">
          Buka Halaman Login Aplikasi →
        </a>
      <?php elseif ($error): ?>
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium">
          Gagal menghubungkan/membuat database: <?= htmlspecialchars($error) ?>
        </div>
      <?php endif; ?>

      <form method="post">
        <button type="submit" class="w-full py-2.5 px-4 rounded-xl bg-gradient-to-r from-indigo-600 to-blue-600 hover:from-indigo-700 hover:to-blue-700 text-white text-sm font-semibold cursor-pointer">
          Buat Database &amp; Pasang Data Awal
        </button>
      </form>
    </div>
  </div>
</body>
</html>
