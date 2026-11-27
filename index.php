<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require_admin();
$pdo = db();
$allowed = allowed_categories();

$cat = (string)($_GET['kategori'] ?? 'all');
if ($cat !== 'all' && !in_array($cat, $allowed, true)) $cat = 'all';
$back = 'index.php' . ($cat !== 'all' ? '?kategori=' . $cat : '');

/* Hapus dokumen */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $st = $pdo->prepare('SELECT title, category, stored_name FROM documents WHERE id = ?');
    $st->execute([$id]);
    $d = $st->fetch();
    if ($d && can_manage($d['category'])) {
        $pdo->prepare('DELETE FROM documents WHERE id = ?')->execute([$id]);
        delete_stored_file($d['stored_name']);
        log_activity('hapus dokumen', $d['title'] . ' [' . (CATEGORIES[$d['category']] ?? $d['category']) . ']');
        flash('Dokumen "' . $d['title'] . '" telah dihapus.');
    } else {
        flash('Dokumen tidak ditemukan atau Anda tidak berwenang menghapusnya.', 'err');
    }
    redirect($back);
}

$stats = [];
foreach ($pdo->query('SELECT category, COUNT(*) AS n FROM documents GROUP BY category') as $r) {
    $stats[$r['category']] = (int)$r['n'];
}
$total = 0;
foreach ($allowed as $k) $total += $stats[$k] ?? 0;

$rows = [];
if ($allowed) {
    if ($cat === 'all') {
        $in = implode(',', array_fill(0, count($allowed), '?'));
        $st = $pdo->prepare("SELECT * FROM documents WHERE category IN ($in) ORDER BY created_at DESC, id DESC");
        $st->execute($allowed);
    } else {
        $st = $pdo->prepare('SELECT * FROM documents WHERE category = ? ORDER BY created_at DESC, id DESC');
        $st->execute([$cat]);
    }
    $rows = $st->fetchAll();
}

page_head('Dokumen', 'dokumen');
?>
<div class="flex flex-wrap items-center justify-between gap-3 mb-2">
    <h1 class="text-2xl font-bold text-gray-900">Kelola Dokumen</h1>
    <?php if ($allowed): ?>
    <a href="form.php<?= $cat !== 'all' ? '?kategori=' . e($cat) : '' ?>" class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold px-4 py-2 rounded-lg">
        + Tambah dokumen<?= $cat !== 'all' ? ' ' . e(CATEGORIES[$cat]) : '' ?>
    </a>
    <?php endif; ?>
</div>
<p class="text-sm text-gray-600 mb-6">
    <?php if (is_superadmin()): ?>
        Peran: <strong>Super Admin</strong> (akses semua kategori)
    <?php else: ?>
        Peran: <strong>Editor</strong> - kategori: <?= $allowed ? e(implode(', ', array_map(fn($k) => CATEGORIES[$k], $allowed))) : 'belum ditugaskan' ?>
    <?php endif; ?>
</p>

<?php if (!$allowed): ?>
    <div class="rounded-lg bg-amber-50 text-amber-800 border border-amber-200 px-4 py-3 text-sm">Akun Anda belum ditugaskan ke kategori apa pun. Hubungi Super Admin untuk mengatur kategori Anda.</div>
<?php else: ?>
<nav class="flex flex-wrap gap-2 mb-6" aria-label="Filter kategori">
    <?php
    $tabs = ['all' => 'Semua'] + array_intersect_key(CATEGORIES, array_flip($allowed));
    foreach ($tabs as $key => $label):
        $n = $key === 'all' ? $total : ($stats[$key] ?? 0);
        $on = $key === $cat;
    ?>
        <a href="index.php<?= $key === 'all' ? '' : '?kategori=' . e($key) ?>"
           class="text-sm px-3 py-1.5 rounded-full border <?= $on ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-100' ?>"
           <?= $on ? 'aria-current="page"' : '' ?>><?= e($label) ?> (<?= $n ?>)</a>
    <?php endforeach; ?>
</nav>

<div class="bg-white border border-gray-200 rounded-xl overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 text-left text-xs text-gray-600">
            <tr>
                <th class="px-4 py-3 font-semibold">Judul</th>
                <th class="px-4 py-3 font-semibold">Kategori</th>
                <th class="px-4 py-3 font-semibold">Penulis/Tim</th>
                <th class="px-4 py-3 font-semibold">Tahun</th>
                <th class="px-4 py-3 font-semibold">Ukuran</th>
                <th class="px-4 py-3 font-semibold">Diunduh</th>
                <th class="px-4 py-3 font-semibold text-right">Aksi</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
        <?php if (!$rows): ?>
            <tr><td colspan="7" class="px-4 py-10 text-center text-gray-500">Belum ada dokumen. Klik "Tambah dokumen" untuk mengunggah PDF pertama.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td class="px-4 py-3 font-medium text-gray-900 max-w-xs"><?= e($r['title']) ?></td>
                <td class="px-4 py-3"><span class="text-xs font-semibold px-2 py-0.5 rounded-full <?= cat_badge($r['category']) ?>"><?= e(CATEGORIES[$r['category']] ?? $r['category']) ?></span></td>
                <td class="px-4 py-3 text-gray-600"><?= e($r['author']) ?></td>
                <td class="px-4 py-3 text-gray-600"><?= (int)$r['tahun'] ?></td>
                <td class="px-4 py-3 text-gray-600 whitespace-nowrap"><?= e(format_size((int)$r['file_size'])) ?></td>
                <td class="px-4 py-3 text-gray-600"><?= number_format((int)$r['downloads'], 0, ',', '.') ?>x</td>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                    <a href="form.php?id=<?= (int)$r['id'] ?>" class="text-blue-700 hover:underline mr-3">Edit</a>
                    <form method="post" action="<?= e($back) ?>" class="inline" onsubmit="return confirm('Hapus dokumen ini beserta berkas PDF-nya? Tindakan ini tidak dapat dibatalkan.')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                        <button type="submit" class="text-red-700 hover:underline">Hapus</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<?php page_foot();
