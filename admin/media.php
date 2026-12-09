<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/upload.php';

$admin_page_title = 'Media Manager & Bulk Upload WebP';
$msg = '';
$error = '';

// Pastikan tabel media tersedia
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `media` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `filename` VARCHAR(255) NOT NULL,
            `original_name` VARCHAR(255) NOT NULL,
            `filepath` VARCHAR(500) NOT NULL,
            `file_type` VARCHAR(100) DEFAULT 'image/webp',
            `file_size` INT DEFAULT 0,
            `uploaded_by` INT DEFAULT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
} catch (Throwable $e) {}

// Sinkronisasi otomatis gambar baru yang di-drop langsung ke folder uploads/ di server
sync_and_compress_uploads_folder($pdo, false);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $is_ajax = !empty($_POST['ajax']) || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

    if (!empty($_POST['_post_max_size_exceeded'])) {
        $error = (string)($_POST['_post_max_size_error_msg'] ?? 'Ukuran total file melebihi batas post_max_size PHP.');
        if ($is_ajax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => $error, 'errors' => [$error]]);
            exit;
        }
    }
    // 1. UPLOAD BANYAK GAMBAR SEKALIGUS ATAU DROP FOLDER (OTOMATIS KOMPRES KE WEBP)
    elseif ($action === 'upload' || $action === 'multi_upload') {
        try {
            $convert_webp = !isset($_POST['convert_webp']) || $_POST['convert_webp'] === '1';
            $target_sub = trim((string)($_POST['target_folder'] ?? 'uploads/'));
            if ($target_sub === '' || strpos($target_sub, 'uploads') !== 0) {
                $target_sub = 'uploads/';
            }

            $batch = ['uploaded' => [], 'errors' => [], 'orig_bytes' => 0, 'final_bytes' => 0];
            if (!empty($_FILES['media_files'])) {
                $batch = handle_multi_image_upload('media_files', $target_sub, $pdo, $convert_webp);
            } elseif (!empty($_FILES['media_file'])) {
                $batch = handle_multi_image_upload('media_file', $target_sub, $pdo, $convert_webp);
            }

            $up_count = count($batch['uploaded']);
            if ($up_count > 0) {
                $saved_kb = max(0, round(($batch['orig_bytes'] - $batch['final_bytes']) / 1024, 1));
                log_audit($pdo, 'Bulk Upload Media WebP', "Mengunggah {$up_count} berkas gambar (WebP) ke Pustaka Media.");
                $msg = "✅ Berhasil mengunggah & mengompresi {$up_count} gambar ke format WebP kualitas tinggi" . ($saved_kb > 0 ? " (Hemat {$saved_kb} KB)" : "") . ".";
                if (!empty($batch['errors'])) {
                    $error = implode(' | ', $batch['errors']);
                }
            } else {
                $error = !empty($batch['errors']) ? implode(' | ', $batch['errors']) : 'Pilih minimal 1 berkas gambar atau drop folder berisi gambar.';
            }

            if ($is_ajax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'ok'          => $up_count > 0,
                    'uploaded'    => $batch['uploaded'],
                    'count'       => $up_count,
                    'orig_bytes'  => $batch['orig_bytes'],
                    'final_bytes' => $batch['final_bytes'],
                    'message'     => $msg ?: $error,
                    'errors'      => $batch['errors'],
                ]);
                exit;
            }
        } catch (Exception $e) {
            $error = $e->getMessage();
            if ($is_ajax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'message' => $error, 'errors' => [$error]]);
                exit;
            }
        }
    }
    // 2. SIMPAN URL GAMBAR EKSTERNAL (GOOGLE DRIVE, DROPBOX, CDN, DLL) KE PUSTAKA MEDIA
    elseif ($action === 'add_external_url') {
        $raw_url = trim((string)($_POST['external_url'] ?? ''));
        $custom_title = clean_plain_text((string)($_POST['external_title'] ?? ''), 200);
        $safe_url = sanitize_image_url($raw_url, '');
        if ($safe_url === '') {
            $error = 'URL gambar tidak valid. Gunakan link Google Drive, Dropbox, atau URL gambar https:// yang valid.';
        } else {
            $label = $custom_title !== '' ? $custom_title : ('Gambar Eksternal (' . parse_url($safe_url, PHP_URL_HOST) . ')');
            $stmt = $pdo->prepare("INSERT INTO media (filename, original_name, filepath, file_type, file_size, uploaded_by) VALUES (?, ?, ?, 'image/external-url', 0, ?)");
            $stmt->execute([basename(parse_url($safe_url, PHP_URL_PATH) ?: 'external-image'), $label, $safe_url, $_SESSION['admin_id'] ?? null]);
            log_audit($pdo, 'Tambah URL Media', "Menambahkan URL gambar eksternal ke Media: $safe_url");
            $msg = '✅ URL Gambar eksternal berhasil disimpan ke Pustaka Media dan siap digunakan di Slide Show / Halaman.';
        }
    }
    // 3. SCAN & KOMPRES SEMUA GAMBAR DI FOLDER UPLOADS/ KE WEBP
    elseif ($action === 'sync_and_compress_folder') {
        $res = sync_and_compress_uploads_folder($pdo, true);
        log_audit($pdo, 'Kompres Folder Uploads ke WebP', "Sinkronisasi {$res['synced']} file baru & konversi {$res['converted']} file ke WebP.");
        $msg = "⚡ Selesai memindai folder uploads/: {$res['synced']} gambar baru ditambahkan ke pustaka & {$res['converted']} gambar JPG/PNG dikonversi ke WebP kualitas tinggi.";
    }
    // 4. HAPUS 1 FILE MEDIA
    elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare("SELECT * FROM media WHERE id = ?");
            $stmt->execute([$id]);
            $media_row = $stmt->fetch();
            if ($media_row) {
                safe_delete_uploaded_file((string)$media_row['filepath']);
                $del = $pdo->prepare("DELETE FROM media WHERE id = ?");
                $del->execute([$id]);
                log_audit($pdo, 'Hapus Media', "Menghapus berkas media: " . $media_row['filepath']);
                $msg = 'Berkas media berhasil dihapus.';
            }
        }
    }
    // 5. HAPUS BANYAK FILE MEDIA SEKALIGUS (BULK DELETE)
    elseif ($action === 'bulk_delete') {
        $ids = $_POST['selected_ids'] ?? [];
        if (is_array($ids) && !empty($ids)) {
            $deleted_count = 0;
            $stmt_sel = $pdo->prepare("SELECT * FROM media WHERE id = ?");
            $stmt_del = $pdo->prepare("DELETE FROM media WHERE id = ?");
            foreach ($ids as $raw_id) {
                $mid = (int)$raw_id;
                if ($mid <= 0) continue;
                $stmt_sel->execute([$mid]);
                $mrow = $stmt_sel->fetch();
                if ($mrow) {
                    safe_delete_uploaded_file((string)$mrow['filepath']);
                    $stmt_del->execute([$mid]);
                    $deleted_count++;
                }
            }
            if ($deleted_count > 0) {
                log_audit($pdo, 'Bulk Hapus Media', "Menghapus {$deleted_count} berkas media sekaligus.");
                $msg = "🗑️ {$deleted_count} berkas media berhasil dihapus.";
            }
        }
    }
}

$media_list = [];
try {
    $media_list = $pdo->query("SELECT * FROM media ORDER BY id DESC")->fetchAll();
} catch (Exception $e) {
    $media_list = [];
}

require_once __DIR__ . '/layout-header.php';
?>

<div class="space-y-6">
    <!-- Header Banner -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded-md bg-blue-50 dark:bg-blue-950/70 text-blue-700 dark:text-blue-300 text-[11px] font-extrabold uppercase tracking-wider mb-2">
                ⚡ Multi-Upload, Drop Folder &amp; Auto WebP High-Quality Compression
            </div>
            <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white">
                Media Manager &amp; Pustaka Gambar WebP
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                Unggah banyak gambar sekaligus atau <strong>tarik &amp; lepas (drop) seluruh folder gambar</strong>. Semua gambar otomatis dikompresi ke format <strong>WebP kualitas tinggi (88%)</strong> agar hemat penyimpanan &amp; cepat dimuat tanpa mengurangi ketajaman visual.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <form method="POST" class="inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="sync_and_compress_folder">
                <button type="submit" class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold shadow-xs transition cursor-pointer flex items-center gap-1.5">
                    <span>⚡ Scan Folder &amp; Kompres Semua ke WebP</span>
                </button>
            </form>
            <a href="slideshow.php" class="px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">
                Ke Kelola Slide Show &rarr;
            </a>
        </div>
    </div>

    <?php if (!empty($msg)): ?>
        <div class="bg-emerald-50 border border-emerald-300 text-emerald-900 text-xs sm:text-sm p-4 rounded-xl font-bold flex items-center justify-between">
            <span><?= e($msg) ?></span>
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="bg-rose-50 border border-rose-300 text-rose-800 text-xs sm:text-sm p-4 rounded-xl font-bold flex items-center justify-between">
            <span>⚠️ <?= e($error) ?></span>
        </div>
    <?php endif; ?>

    <!-- Area Drag & Drop Banyak Gambar / Drop 1 Folder Penuh + Auto Kompresi WebP -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <div class="lg:col-span-8 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900 dark:text-white">
                        📤 Upload Banyak Gambar Sekaligus / Drop Folder Gambar
                    </h2>
                    <p class="text-xs text-slate-500">
                        Tarik file gambar atau tarik 1 folder penuh dari komputer Anda ke kotak di bawah ini. Otomatis dikonversi ke <strong>.webp</strong> kualitas tinggi.
                    </p>
                </div>
                <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 text-[11px] font-extrabold">
                    ✓ Kualitas WebP 88% (Tajam &amp; Ringan)
                </span>
            </div>

            <!-- Interactive Dropzone -->
            <div id="kgsMediaDropzone"
                 class="border-2 border-dashed border-blue-300 dark:border-blue-700 hover:border-blue-600 bg-blue-50/40 dark:bg-slate-800/50 rounded-2xl p-8 text-center transition-all cursor-pointer">
                <div class="max-w-md mx-auto space-y-3">
                    <div class="w-14 h-14 rounded-2xl bg-blue-600 text-white flex items-center justify-center mx-auto text-2xl shadow-md">
                        🖼️
                    </div>
                    <h3 class="text-sm sm:text-base font-extrabold text-slate-900 dark:text-white">
                        Tarik &amp; Lepas (Drop) Banyak Gambar atau Seluruh Folder di Sini
                    </h3>
                    <p class="text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
                        Mendukung JPG, JPEG, PNG, WEBP, GIF (Maks. 15 MB per gambar). Seluruh gambar di dalam folder yang Anda drop akan otomatis diekstrak dan dikompresi ke <strong>WebP kualitas tinggi</strong>.
                    </p>

                    <div class="flex flex-wrap items-center justify-center gap-2.5 pt-2">
                        <label class="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-extrabold shadow-xs transition cursor-pointer inline-flex items-center gap-1.5">
                            <span>📂 Pilih Banyak Gambar</span>
                            <input type="file" id="kgsMultiFileInput" multiple accept="image/*" class="hidden">
                        </label>

                        <label class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-extrabold shadow-xs transition cursor-pointer inline-flex items-center gap-1.5">
                            <span>📁 Pilih 1 Folder Penuh</span>
                            <input type="file" id="kgsFolderInput" webkitdirectory directory multiple accept="image/*" class="hidden">
                        </label>
                    </div>
                </div>
            </div>

            <!-- Live Compression & Upload Progress Box -->
            <div id="kgsUploadProgressBox" class="hidden rounded-2xl bg-slate-900 text-white p-5 space-y-3">
                <div class="flex items-center justify-between text-xs font-bold">
                    <span id="kgsUploadStatusText" class="text-blue-300">Mengompresi gambar ke WebP kualitas tinggi...</span>
                    <span id="kgsUploadCounter" class="text-emerald-400">0 / 0</span>
                </div>
                <div class="w-full h-2.5 bg-slate-800 rounded-full overflow-hidden">
                    <div id="kgsUploadProgressBar" class="h-full bg-emerald-500 transition-all duration-200" style="width: 0%"></div>
                </div>
                <div id="kgsUploadSavingsInfo" class="text-[11px] text-slate-300 font-mono"></div>
            </div>

            <!-- Fallback Standard Multipart Form -->
            <form method="POST" enctype="multipart/form-data" class="pt-3 border-t border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row items-start sm:items-end justify-between gap-3 text-xs">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="multi_upload">
                <div class="flex-1 w-full">
                    <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">
                        Mode Upload Formulir Standar (Bisa Pilih Banyak File Sekaligus)
                    </label>
                    <input type="file" name="media_files[]" multiple required accept=".jpg,.jpeg,.png,.webp,.gif,.ico"
                           class="w-full border border-slate-300 dark:border-slate-700 rounded-xl p-2 bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-200">
                </div>
                <label class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-700 dark:text-slate-300 py-2">
                    <input type="checkbox" name="convert_webp" value="1" checked class="rounded text-blue-600">
                    <span>Auto WebP (Kualitas Tinggi)</span>
                </label>
                <button type="submit" class="px-5 py-2.5 bg-slate-900 hover:bg-slate-800 text-white font-bold rounded-xl shadow-xs transition cursor-pointer shrink-0">
                    Unggah Sekarang
                </button>
            </form>
        </div>

        <!-- Kolom Kanan: Simpan URL Gambar Eksternal (Google Drive, Dropbox, CDN, dll) ke Pustaka Media -->
        <div class="lg:col-span-4 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs space-y-4">
            <div>
                <span class="px-2.5 py-0.5 rounded bg-indigo-50 text-indigo-700 text-[10px] font-extrabold uppercase tracking-wider">
                    Multi-Source URL Support
                </span>
                <h2 class="text-base font-extrabold text-slate-900 dark:text-white mt-1">
                    🌐 Tambah Gambar dari Google Drive / URL Lainnya
                </h2>
                <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                    Tempel link berbagi <strong>Google Drive</strong> (<code>drive.google.com/file/d/.../view</code>), Dropbox, Imgur, atau URL gambar dari website manapun. Sistem otomatis mengubahnya menjadi link gambar langsung.
                </p>
            </div>

            <form method="POST" class="space-y-3 text-xs">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_external_url">
                <div>
                    <label class="block font-bold text-slate-700 dark:text-slate-200 mb-1">Judul / Nama Gambar</label>
                    <input type="text" name="external_title" placeholder="Contoh: Dokumentasi Tower Muba"
                           class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 dark:text-slate-200 mb-1">URL Gambar (Google Drive, Dropbox, CDN, dll.) *</label>
                    <input type="text" name="external_url" id="kgsExtUrlInput" required
                           placeholder="https://drive.google.com/file/d/.../view?usp=sharing"
                           oninput="window.previewKgsExternalMediaUrl(this.value)"
                           class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-white font-mono text-[11px]">
                </div>

                <!-- Live Preview Box untuk URL Eksternal -->
                <div id="kgsExtUrlPreviewWrap" class="hidden rounded-xl border border-slate-200 overflow-hidden bg-slate-950">
                    <div class="aspect-16/9 w-full overflow-hidden flex items-center justify-center">
                        <img id="kgsExtUrlPreviewImg" src="" alt="Preview URL" class="w-full h-full object-contain">
                    </div>
                    <div id="kgsExtUrlPreviewStatus" class="px-3 py-1.5 bg-slate-900 text-emerald-400 text-[10px] font-bold">
                        ✓ Pratinjau Gambar Siap Digunakan
                    </div>
                </div>

                <button type="submit" class="w-full py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold rounded-xl shadow-xs transition cursor-pointer">
                    + Simpan URL ke Pustaka Media
                </button>
            </form>
        </div>
    </div>

    <!-- Daftar Gambar Terunggah di Pustaka Media -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-6 shadow-xs space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-slate-200 dark:border-slate-800">
            <div>
                <h2 class="font-extrabold text-slate-900 dark:text-white text-sm sm:text-base">
                    Pustaka Berkas Terunggah (<?= count($media_list) ?> File)
                </h2>
                <p class="text-xs text-slate-500">
                    Seluruh gambar di bawah ini otomatis muncul dan bisa langsung dipilih di halaman <strong>admin/slideshow.php</strong> maupun halaman lainnya.
                </p>
            </div>
            <?php if (!empty($media_list)): ?>
                <div class="flex items-center gap-2 text-xs">
                    <label class="inline-flex items-center gap-1.5 font-bold text-slate-700 dark:text-slate-300 cursor-pointer">
                        <input type="checkbox" id="kgsSelectAllMedia" onchange="window.toggleSelectAllMedia(this.checked)" class="rounded text-blue-600">
                        <span>Pilih Semua</span>
                    </label>
                    <button type="button" onclick="window.submitBulkDeleteMedia()" class="px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold cursor-pointer">
                        🗑️ Hapus Terpilih
                    </button>
                </div>
            <?php endif; ?>
        </div>

        <?php if (empty($media_list)): ?>
            <div class="py-12 text-center text-xs text-slate-400">
                Belum ada berkas gambar yang diunggah melalui Media Manager. Tarik gambar atau folder ke kotak di atas untuk mulai mengunggah.
            </div>
        <?php else: ?>
            <form id="kgsBulkDeleteForm" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="bulk_delete">
            </form>

            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                <?php foreach ($media_list as $m):
                    $preview_src = resolve_image_src((string)$m['filepath'], true);
                    $size_kb = (int)($m['file_size'] ?? 0) > 0 ? round(((int)$m['file_size']) / 1024, 1) . ' KB' : 'URL Eksternal';
                    $is_webp = stripos((string)$m['filepath'], '.webp') !== false || stripos((string)($m['file_type'] ?? ''), 'webp') !== false;
                ?>
                    <div class="border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden bg-slate-50 dark:bg-slate-800/50 flex flex-col justify-between group">
                        <div class="relative h-40 bg-slate-900 flex items-center justify-center overflow-hidden border-b border-slate-200 dark:border-slate-800">
                            <img src="<?= e($preview_src) ?>"
                                 alt="<?= e($m['original_name']) ?>"
                                 loading="lazy"
                                 onerror="if(this.src.indexOf('googleusercontent.com/d/')!==-1){var id=this.src.split('/d/')[1].split('=')[0];this.src='https://drive.google.com/thumbnail?id='+id+'&sz=w1200';}"
                                 class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                            <div class="absolute top-2 left-2 flex items-center gap-1.5">
                                <input type="checkbox" name="selected_ids[]" form="kgsBulkDeleteForm" value="<?= (int)$m['id'] ?>" class="kgs-media-checkbox w-4 h-4 rounded text-blue-600 bg-white border-slate-300">
                                <?php if ($is_webp): ?>
                                    <span class="px-2 py-0.5 rounded bg-emerald-600/90 text-white text-[10px] font-extrabold uppercase">WebP</span>
                                <?php endif; ?>
                            </div>
                            <span class="absolute bottom-2 right-2 px-2 py-0.5 rounded bg-slate-900/80 text-white text-[10px] font-mono">
                                <?= e($size_kb) ?>
                            </span>
                        </div>
                        <div class="p-3.5 space-y-2 text-xs">
                            <div class="font-bold text-slate-800 dark:text-slate-100 truncate" title="<?= e($m['original_name']) ?>">
                                <?= e($m['original_name']) ?>
                            </div>
                            <input type="text" readonly value="<?= e($m['filepath']) ?>" class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg px-2.5 py-1 font-mono text-[10px] text-slate-600 dark:text-slate-300">
                            <div class="flex items-center justify-between gap-2 pt-1">
                                <button type="button" data-copy-text="<?= e($m['filepath']) ?>" class="flex-1 py-1.5 bg-slate-900 hover:bg-slate-700 text-white rounded-lg font-semibold text-[11px] cursor-pointer">
                                    Salin Path / URL
                                </button>
                                <form method="POST" onsubmit="return confirm('Hapus berkas gambar ini dari server?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                                    <button type="submit" class="px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg font-semibold text-[11px] cursor-pointer">
                                        Hapus
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
(function() {
    var csrfToken = <?= json_encode(csrf_token()) ?>;

    // Normalisasi URL Google Drive / Dropbox untuk Live Preview
    window.normalizeKgsImageUrl = function(rawUrl) {
        var u = (rawUrl || '').trim();
        if (!u) return '';
        if (/^https?:\/\/(?:drive|docs)\.google\.com\//i.test(u)) {
            var m = u.match(/\/file\/d\/([a-zA-Z0-9_-]{10,})/) || u.match(/[?&]id=([a-zA-Z0-9_-]{10,})/) || u.match(/\/d\/([a-zA-Z0-9_-]{10,})/);
            if (m && m[1]) {
                return 'https://lh3.googleusercontent.com/d/' + m[1] + '=w1600';
            }
        }
        if (/^https?:\/\/(?:www\.)?dropbox\.com\//i.test(u)) {
            return u.replace(/([?&])dl=0\b/, '$1raw=1');
        }
        if (!/^https?:\/\//i.test(u)) {
            return '../' + u.replace(/^(?:\.\.\/|\.\/|\/)+/, '');
        }
        return u;
    };

    window.previewKgsExternalMediaUrl = function(val) {
        var wrap = document.getElementById('kgsExtUrlPreviewWrap');
        var img = document.getElementById('kgsExtUrlPreviewImg');
        if (!wrap || !img) return;
        var norm = window.normalizeKgsImageUrl(val);
        if (!norm) {
            wrap.classList.add('hidden');
            img.src = '';
            return;
        }
        img.src = norm;
        wrap.classList.remove('hidden');
    };

    window.toggleSelectAllMedia = function(checked) {
        document.querySelectorAll('.kgs-media-checkbox').forEach(function(cb) {
            cb.checked = checked;
        });
    };

    window.submitBulkDeleteMedia = function() {
        var checked = document.querySelectorAll('.kgs-media-checkbox:checked');
        if (checked.length === 0) {
            alert('Pilih minimal 1 gambar yang ingin dihapus.');
            return;
        }
        if (confirm('Hapus ' + checked.length + ' berkas gambar terpilih dari server?')) {
            document.getElementById('kgsBulkDeleteForm').submit();
        }
    };

    // Kompresi gambar ke WebP kualitas tinggi (0.88, maks 2400px) di sisi browser sebelum diunggah
    function compressFileToWebP(file) {
        return new Promise(function(resolve) {
            if (!file || !file.type || !file.type.startsWith('image/') || file.type === 'image/gif') {
                resolve(file);
                return;
            }
            var img = new Image();
            var objectUrl = URL.createObjectURL(file);
            img.onload = function() {
                URL.revokeObjectURL(objectUrl);
                var maxDim = 2400;
                var w = img.naturalWidth || img.width;
                var h = img.naturalHeight || img.height;
                if (w <= 0 || h <= 0) {
                    resolve(file);
                    return;
                }
                if (w > maxDim || h > maxDim) {
                    var ratio = Math.min(maxDim / w, maxDim / h);
                    w = Math.max(1, Math.round(w * ratio));
                    h = Math.max(1, Math.round(h * ratio));
                }
                var canvas = document.createElement('canvas');
                canvas.width = w;
                canvas.height = h;
                var ctx = canvas.getContext('2d');
                if (!ctx) {
                    resolve(file);
                    return;
                }
                ctx.drawImage(img, 0, 0, w, h);
                canvas.toBlob(function(blob) {
                    if (!blob) {
                        resolve(file);
                        return;
                    }
                    var baseName = file.name.replace(/\.[^/.]+$/, '');
                    var webpFile = new File([blob], baseName + '.webp', {
                        type: 'image/webp',
                        lastModified: Date.now()
                    });
                    resolve(webpFile);
                }, 'image/webp', 0.88);
            };
            img.onerror = function() {
                URL.revokeObjectURL(objectUrl);
                resolve(file);
            };
            img.src = objectUrl;
        });
    }

    // Ekstrak seluruh file gambar secara rekursif saat pengguna men-drop folder
    function traverseFileTree(item) {
        return new Promise(function(resolve) {
            if (!item) {
                resolve([]);
                return;
            }
            if (item.isFile) {
                item.file(function(f) {
                    if (f && (f.type.startsWith('image/') || /\.(jpe?g|png|webp|gif|ico)$/i.test(f.name))) {
                        resolve([f]);
                    } else {
                        resolve([]);
                    }
                }, function() { resolve([]); });
            } else if (item.isDirectory) {
                var dirReader = item.createReader();
                var allEntries = [];
                function readBatch() {
                    dirReader.readEntries(function(entries) {
                        if (!entries || entries.length === 0) {
                            Promise.all(allEntries.map(traverseFileTree)).then(function(nested) {
                                var flat = [];
                                nested.forEach(function(arr) { flat = flat.concat(arr); });
                                resolve(flat);
                            });
                        } else {
                            allEntries = allEntries.concat(Array.from(entries));
                            readBatch();
                        }
                    }, function() { resolve([]); });
                }
                readBatch();
            } else {
                resolve([]);
            }
        });
    }

    async function processAndUploadFiles(fileList) {
        var files = Array.from(fileList || []).filter(function(f) {
            return f && (f.type.startsWith('image/') || /\.(jpe?g|png|webp|gif|ico)$/i.test(f.name));
        });
        if (files.length === 0) {
            alert('Tidak ditemukan berkas gambar (JPG, PNG, WEBP, GIF) di dalam pilihan Anda.');
            return;
        }

        var progBox = document.getElementById('kgsUploadProgressBox');
        var statusText = document.getElementById('kgsUploadStatusText');
        var counterEl = document.getElementById('kgsUploadCounter');
        var barEl = document.getElementById('kgsUploadProgressBar');
        var savingsEl = document.getElementById('kgsUploadSavingsInfo');

        if (progBox) progBox.classList.remove('hidden');

        var totalOrigBytes = 0;
        var totalWebpBytes = 0;
        var uploadedCount = 0;

        for (var i = 0; i < files.length; i++) {
            var rawFile = files[i];
            totalOrigBytes += rawFile.size;
            if (statusText) statusText.textContent = 'Mengompresi ke WebP kualitas tinggi: ' + rawFile.name + '...';
            if (counterEl) counterEl.textContent = (i + 1) + ' / ' + files.length;

            var webpFile = await compressFileToWebP(rawFile);
            totalWebpBytes += webpFile.size;

            var formData = new FormData();
            formData.append('csrf_token', csrfToken);
            formData.append('action', 'multi_upload');
            formData.append('ajax', '1');
            formData.append('convert_webp', '1');
            formData.append('media_files[]', webpFile, webpFile.name);

            try {
                var resp = await fetch('media.php', {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': csrfToken
                    }
                });
                var json = await resp.json();
                if (json && json.ok) {
                    uploadedCount += (json.count || 1);
                }
            } catch (err) {
                console.error('Upload error:', err);
            }

            var pct = Math.round(((i + 1) / files.length) * 100);
            if (barEl) barEl.style.width = pct + '%';
            var savedKb = Math.max(0, ((totalOrigBytes - totalWebpBytes) / 1024)).toFixed(1);
            if (savingsEl) {
                savingsEl.textContent = 'Ukuran Asli: ' + (totalOrigBytes / 1024).toFixed(1) + ' KB → Ukuran WebP: ' + (totalWebpBytes / 1024).toFixed(1) + ' KB (Hemat ' + savedKb + ' KB)';
            }
        }

        if (statusText) {
            statusText.textContent = '✅ Selesai! ' + uploadedCount + ' gambar berhasil dikompresi ke WebP & diunggah. Memuat ulang pustaka...';
        }
        setTimeout(function() {
            window.location.reload();
        }, 700);
    }

    var dropzone = document.getElementById('kgsMediaDropzone');
    var multiInput = document.getElementById('kgsMultiFileInput');
    var folderInput = document.getElementById('kgsFolderInput');

    if (multiInput) {
        multiInput.addEventListener('change', function(e) {
            if (e.target.files && e.target.files.length > 0) {
                processAndUploadFiles(e.target.files);
            }
        });
    }
    if (folderInput) {
        folderInput.addEventListener('change', function(e) {
            if (e.target.files && e.target.files.length > 0) {
                processAndUploadFiles(e.target.files);
            }
        });
    }

    // Intercept form upload standar jika memilih banyak file agar tetap dikompres ke WebP satu per satu dan tidak terkena batas post_max_size PHP
    var stdFileInputs = document.querySelectorAll('input[name="media_files[]"]');
    stdFileInputs.forEach(function(inp) {
        if (inp.form) {
            inp.form.addEventListener('submit', function(e) {
                if (inp.files && inp.files.length > 0 && window.fetch && window.FormData) {
                    e.preventDefault();
                    processAndUploadFiles(inp.files);
                }
            });
        }
    });

    if (dropzone) {
        ['dragenter', 'dragover'].forEach(function(evt) {
            dropzone.addEventListener(evt, function(e) {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.add('ring-4', 'ring-blue-500/30', 'bg-blue-100/60');
            });
        });
        ['dragleave', 'drop'].forEach(function(evt) {
            dropzone.addEventListener(evt, function(e) {
                e.preventDefault();
                e.stopPropagation();
                dropzone.classList.remove('ring-4', 'ring-blue-500/30', 'bg-blue-100/60');
            });
        });
        dropzone.addEventListener('drop', function(e) {
            var dt = e.dataTransfer;
            if (!dt) return;
            if (dt.items && dt.items.length > 0 && dt.items[0].webkitGetAsEntry) {
                var entries = [];
                for (var i = 0; i < dt.items.length; i++) {
                    var entry = dt.items[i].webkitGetAsEntry();
                    if (entry) entries.push(entry);
                }
                Promise.all(entries.map(traverseFileTree)).then(function(nested) {
                    var allFiles = [];
                    nested.forEach(function(arr) { allFiles = allFiles.concat(arr); });
                    processAndUploadFiles(allFiles);
                });
            } else if (dt.files && dt.files.length > 0) {
                processAndUploadFiles(dt.files);
            }
        });
    }
})();
</script>

<?php require_once __DIR__ . '/layout-footer.php'; ?>
