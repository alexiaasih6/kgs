<?php
/**
 * Admin CMS: Edit Layanan & Kelola Banyak Foto Dokumentasi Layanan (`admin/edit-layanan.php`)
 * Menyediakan 3 Alternatif Menambahkan Banyak Foto ke Layanan:
 * 1. Upload Banyak File Sekaligus / Drop 1 Folder Penuh (Auto-Compress ke WebP Kualitas Tinggi ~88%)
 * 2. Pilih Banyak Foto Sekaligus dari Pustaka Media (`admin/media.php`)
 * 3. Tempel Banyak URL Gambar Sekaligus (Google Drive, Dropbox, CDN, atau URL gambar bebas)
 */
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/upload.php';

ensure_service_images_table($pdo);
sync_and_compress_uploads_folder($pdo, false);

$admin_page_title = 'Edit Layanan & Galeri Banyak Foto';
$id = (int)($_GET['id'] ?? ($_POST['service_id'] ?? 0));

$stmt = $pdo->prepare("SELECT * FROM services WHERE id = ?");
$stmt->execute([$id]);
$service = $stmt->fetch();

if (!$service) {
    require_once __DIR__ . '/layout-header.php';
    echo "<div class='bg-rose-50 border border-rose-200 text-rose-700 p-4 rounded-xl text-xs'>Layanan tidak ditemukan. <a href='layanan.php' class='underline font-bold'>Kembali ke daftar layanan</a></div>";
    require_once __DIR__ . '/layout-footer.php';
    exit;
}

$error = '';
$success_msg = '';
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'photos_added') {
        $success_msg = '✅ Foto-foto baru berhasil ditambahkan ke galeri layanan ini!';
    } elseif ($_GET['msg'] === 'updated') {
        $success_msg = '✅ Perubahan data layanan dan galeri foto berhasil disimpan!';
    }
}

$categories = $pdo->query("SELECT * FROM service_categories ORDER BY segment_number ASC")->fetchAll();

/**
 * Helper internal: memproses penambahan banyak foto dari 3 alternatif (Multi-Upload WebP, Media Library, dan Multi-URL)
 */
function process_service_multi_photos_submission(PDO $pdo, int $service_id, string $service_name, string $default_caption = ''): array {
    $added_paths = [];
    $errors = [];

    // Alternatif 1: Multi-File Upload (`gallery_files[]`) -> Otomatis Kompres ke WebP Kualitas Tinggi
    if (!empty($_FILES['gallery_files']['name']) && is_array($_FILES['gallery_files']['name'])) {
        $batch = handle_multi_image_upload('gallery_files', 'uploads/services', $pdo, true);
        if (!empty($batch['uploaded'])) {
            foreach ($batch['uploaded'] as $up_path) {
                $added_paths[] = $up_path;
            }
        }
        if (!empty($batch['errors'])) {
            $errors = array_merge($errors, $batch['errors']);
        }
    }

    // Alternatif 2: Pilih Banyak Foto dari Pustaka Media (`selected_media_paths[]`)
    if (!empty($_POST['selected_media_paths']) && is_array($_POST['selected_media_paths'])) {
        foreach ($_POST['selected_media_paths'] as $mp) {
            $clean_mp = sanitize_image_url((string)$mp, '');
            if ($clean_mp !== '' && !in_array($clean_mp, $added_paths, true)) {
                $added_paths[] = $clean_mp;
            }
        }
    }

    // Alternatif 3: Tempel Banyak URL Gambar (Google Drive, Dropbox, CDN, dll.) dipisahkan baris baru atau koma
    $raw_urls = trim((string)($_POST['gallery_urls_input'] ?? ''));
    if ($raw_urls !== '') {
        $lines = preg_split('/[\r\n,]+/', $raw_urls) ?: [$raw_urls];
        foreach ($lines as $line) {
            $clean_url = sanitize_image_url(trim($line), '');
            if ($clean_url !== '' && !in_array($clean_url, $added_paths, true)) {
                $added_paths[] = $clean_url;
            }
        }
    }

    if (empty($added_paths)) {
        return ['count' => 0, 'paths' => [], 'errors' => $errors];
    }

    // Cek urutan terakhir di service_images
    $stmt_max = $pdo->prepare("SELECT COALESCE(MAX(sort_order), 0) FROM service_images WHERE service_id = ?");
    $stmt_max->execute([$service_id]);
    $next_sort = (int)$stmt_max->fetchColumn() + 1;

    $stmt_ins = $pdo->prepare("INSERT INTO service_images (service_id, image_path, caption, alt_text, sort_order, is_primary) VALUES (?, ?, ?, ?, ?, ?)");
    $inserted = 0;

    foreach ($added_paths as $idx => $path) {
        $cap = $default_caption !== '' ? $default_caption : ('Dokumentasi ' . $service_name . ' #' . ($next_sort + $idx));
        $alt = $service_name;
        $stmt_ins->execute([$service_id, $path, $cap, $alt, $next_sort + $idx, 0]);
        $inserted++;
    }

    // Jika layanan belum memiliki main_image, gunakan foto pertama yang baru ditambahkan sebagai main_image
    $stmt_srv = $pdo->prepare("SELECT main_image FROM services WHERE id = ?");
    $stmt_srv->execute([$service_id]);
    $curr_main = trim((string)$stmt_srv->fetchColumn());
    if ($curr_main === '' && !empty($added_paths[0])) {
        $pdo->prepare("UPDATE services SET main_image = ? WHERE id = ?")->execute([$added_paths[0], $service_id]);
    }

    return ['count' => $inserted, 'paths' => $added_paths, 'errors' => $errors];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (!empty($_POST['_post_max_size_exceeded'])) {
        $error = (string)($_POST['_post_max_size_error_msg'] ?? 'Total ukuran berkas melebihi batas post_max_size PHP.');
    } else {
        $action = $_POST['action'] ?? 'update_service';

        try {
            // A. AKSI TAMBAH BANYAK FOTO SAJA (TANPA KELUAR DARI HALAMAN EDIT)
            if ($action === 'add_gallery_photos') {
                $custom_caption = clean_plain_text((string)($_POST['photo_caption'] ?? ''), 250);
                $res = process_service_multi_photos_submission($pdo, $id, (string)$service['name'], $custom_caption);
                if ($res['count'] > 0) {
                    invalidate_live_preview_json('services');
                    log_audit($pdo, 'Tambah Banyak Foto Layanan', "Menambahkan {$res['count']} foto ke layanan ID $id ({$service['name']})");
                    $success_msg = "✅ Berhasil menambahkan {$res['count']} foto baru ke galeri layanan \"{$service['name']}\".";
                    if (!empty($res['errors'])) {
                        $error = implode(' | ', $res['errors']);
                    }
                } else {
                    $error = !empty($res['errors'])
                        ? implode(' | ', $res['errors'])
                        : 'Pilih minimal 1 file foto, pilih dari Pustaka Media, atau tempel URL gambar (Google Drive / URL lainnya).';
                }
            }

            // B. AKSI JADIKAN FOTO SEBAGAI GAMBAR UTAMA (MAIN IMAGE)
            elseif ($action === 'set_primary_photo') {
                $photo_id = (int)($_POST['photo_id'] ?? 0);
                $photo_path = sanitize_image_url((string)($_POST['photo_path'] ?? ''), '');
                if ($photo_id > 0) {
                    $stmt_p = $pdo->prepare("SELECT image_path FROM service_images WHERE id = ? AND service_id = ?");
                    $stmt_p->execute([$photo_id, $id]);
                    $found_path = $stmt_p->fetchColumn();
                    if ($found_path) {
                        $photo_path = (string)$found_path;
                    }
                }
                if ($photo_path !== '') {
                    $pdo->prepare("UPDATE services SET main_image = ? WHERE id = ?")->execute([$photo_path, $id]);
                    $pdo->prepare("UPDATE service_images SET is_primary = 0 WHERE service_id = ?")->execute([$id]);
                    if ($photo_id > 0) {
                        $pdo->prepare("UPDATE service_images SET is_primary = 1 WHERE id = ? AND service_id = ?")->execute([$photo_id, $id]);
                    }
                    invalidate_live_preview_json('services');
                    $success_msg = '⭐ Gambar utama (Sampul Layanan) berhasil diperbarui!';
                }
            }

            // C. AKSI UPDATE CAPTION & URUTAN FOTO GALERI
            elseif ($action === 'update_photo_meta') {
                $photo_id = (int)($_POST['photo_id'] ?? 0);
                $caption  = clean_plain_text((string)($_POST['caption'] ?? ''), 250);
                $sort_ord = (int)($_POST['sort_order'] ?? 1);
                $new_path = sanitize_image_url((string)($_POST['image_path'] ?? ''), '');

                // Cek apakah user mengganti file foto satuan
                $rep_up = handle_image_upload('replace_photo_file', 'uploads/services', $pdo, true);
                if (is_string($rep_up) && $rep_up !== '') {
                    $new_path = $rep_up;
                }

                if ($photo_id > 0) {
                    if ($new_path !== '') {
                        $pdo->prepare("UPDATE service_images SET image_path = ?, caption = ?, sort_order = ? WHERE id = ? AND service_id = ?")
                            ->execute([$new_path, $caption, $sort_ord, $photo_id, $id]);
                    } else {
                        $pdo->prepare("UPDATE service_images SET caption = ?, sort_order = ? WHERE id = ? AND service_id = ?")
                            ->execute([$caption, $sort_ord, $photo_id, $id]);
                    }
                    invalidate_live_preview_json('services');
                    $success_msg = '✅ Keterangan dan urutan foto berhasil diperbarui.';
                }
            }

            // D. AKSI HAPUS 1 FOTO DARI GALERI LAYANAN
            elseif ($action === 'delete_photo') {
                $photo_id = (int)($_POST['photo_id'] ?? 0);
                if ($photo_id > 0) {
                    $pdo->prepare("DELETE FROM service_images WHERE id = ? AND service_id = ?")->execute([$photo_id, $id]);
                    invalidate_live_preview_json('services');
                    $success_msg = '🗑️ Foto berhasil dihapus dari galeri layanan.';
                }
            }

            // E. AKSI HAPUS BANYAK FOTO TERPILIH SEKALIGUS
            elseif ($action === 'bulk_delete_photos') {
                $ids = $_POST['selected_photo_ids'] ?? [];
                if (is_array($ids) && !empty($ids)) {
                    $del_stmt = $pdo->prepare("DELETE FROM service_images WHERE id = ? AND service_id = ?");
                    $del_cnt = 0;
                    foreach ($ids as $raw_pid) {
                        $pid = (int)$raw_pid;
                        if ($pid > 0) {
                            $del_stmt->execute([$pid, $id]);
                            $del_cnt++;
                        }
                    }
                    if ($del_cnt > 0) {
                        invalidate_live_preview_json('services');
                        $success_msg = "🗑️ {$del_cnt} foto terpilih berhasil dihapus dari galeri layanan.";
                    }
                }
            }

            // F. AKSI SIMPAN PERUBAHAN DATA UTAMA LAYANAN (+ TAMBAH BANYAK FOTO JIKA DIISI)
            elseif ($action === 'update_service') {
                $name = clean_plain_text((string)($_POST['name'] ?? ''), 180);
                $category_id = (int)($_POST['category_id'] ?? 0);
                $summary = clean_plain_text((string)($_POST['summary'] ?? ''), 1000);
                $description = clean_plain_text((string)($_POST['description'] ?? ''), 4000);
                $pdf_page = (int)($_POST['pdf_page'] ?? ($service['pdf_page'] ?? 4));
                $verification_status = clean_plain_text((string)($_POST['verification_status'] ?? 'Standar Resmi KGS'), 100);
                $admin_notes = clean_plain_text((string)($_POST['admin_notes'] ?? ''), 500);
                $is_published = isset($_POST['is_published']) ? 1 : 0;
                $sort_order = (int)($_POST['sort_order'] ?? 0);

                if (empty($name) || empty($summary) || $category_id === 0) {
                    throw new RuntimeException('Nama layanan, kategori segmen, dan ringkasan wajib diisi.');
                }

                $main_image = (string)($service['main_image'] ?? '');

                // Cek alternatif ganti gambar utama: 1) Upload file, 2) Pilih dari Media / URL
                $uploaded_main = handle_image_upload('main_image_file', 'uploads/services', $pdo, true);
                if (is_string($uploaded_main) && $uploaded_main !== '') {
                    $main_image = $uploaded_main;
                } elseif (!empty($_POST['main_image_url_or_media'])) {
                    $candidate_main = sanitize_image_url((string)$_POST['main_image_url_or_media'], '');
                    if ($candidate_main !== '') {
                        $main_image = $candidate_main;
                    }
                }

                $stmt_update = $pdo->prepare("UPDATE services SET category_id = ?, name = ?, summary = ?, description = ?, main_image = ?, pdf_page = ?, verification_status = ?, admin_notes = ?, is_published = ?, sort_order = ? WHERE id = ?");
                $stmt_update->execute([$category_id, $name, $summary, $description, $main_image, $pdf_page, $verification_status, $admin_notes, $is_published, $sort_order, $id]);

                // Jika gambar utama baru belum ada di service_images, tambahkan juga ke service_images sebagai primary
                if ($main_image !== '') {
                    $stmt_chk = $pdo->prepare("SELECT id FROM service_images WHERE service_id = ? AND image_path = ? LIMIT 1");
                    $stmt_chk->execute([$id, $main_image]);
                    if (!$stmt_chk->fetchColumn()) {
                        $pdo->prepare("INSERT INTO service_images (service_id, image_path, caption, alt_text, sort_order, is_primary) VALUES (?, ?, ?, ?, 1, 1)")
                            ->execute([$id, $main_image, $name, $name]);
                    }
                }

                // Proses juga apabila admin sekaligus menambahkan banyak foto pada form utama
                $custom_caption = clean_plain_text((string)($_POST['photo_caption'] ?? ''), 250);
                $multi_res = process_service_multi_photos_submission($pdo, $id, $name, $custom_caption);

                invalidate_live_preview_json('services');
                log_audit($pdo, 'Edit Layanan', "Memperbarui layanan ID $id: $name" . ($multi_res['count'] > 0 ? " (+{$multi_res['count']} foto)" : ""));

                if (!empty($_POST['stay_on_page'])) {
                    header("Location: edit-layanan.php?id={$id}&msg=updated");
                    exit;
                }
                header("Location: layanan.php?msg=updated");
                exit;
            }
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }

    // Muat ulang data layanan terbaru setelah POST
    $stmt->execute([$id]);
    $service = $stmt->fetch() ?: $service;
}

$service_gallery = get_service_images($pdo, $id, $service['main_image'] ?? null, (string)$service['name']);
$all_media_items = collect_all_media_library_items($pdo);

require_once __DIR__ . '/layout-header.php';
?>

<div class="max-w-5xl mx-auto space-y-6">
    <!-- Top Header -->
    <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 pb-4">
        <div>
            <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-blue-50 text-blue-700 text-[11px] font-extrabold uppercase tracking-wider mb-1">
                <span>⚡ Multi-Photo Service Gallery · Auto WebP &amp; Media Library</span>
            </div>
            <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900">
                Edit Layanan: <?= e($service['name']) ?>
            </h1>
            <p class="text-xs text-slate-500">
                Perbarui spesifikasi layanan dan tambahkan banyak foto dokumentasi melalui <strong>Multi-Upload WebP</strong>, <strong>Pustaka Media</strong>, atau <strong>URL Gambar (Google Drive / Lainnya)</strong>.
            </p>
        </div>
        <div class="flex items-center gap-2">
            <a href="../detail-layanan.php?slug=<?= e($service['slug']) ?>" target="_blank" class="px-3.5 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-bold transition">
                👁️ Lihat Halaman Publik
            </a>
            <a href="layanan.php" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition">
                &larr; Kembali ke Daftar Layanan
            </a>
        </div>
    </div>

    <?php if (!empty($success_msg)): ?>
        <div class="bg-emerald-50 border border-emerald-300 text-emerald-900 text-xs sm:text-sm p-4 rounded-xl font-bold flex items-center justify-between">
            <span><?= e($success_msg) ?></span>
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="bg-rose-50 border border-rose-300 text-rose-800 text-xs sm:text-sm p-4 rounded-xl font-bold">
            ⚠️ <?= e($error) ?>
        </div>
    <?php endif; ?>

    <!-- FORM UTAMA EDIT LAYANAN + ALTERNATIF TAMBAH BANYAK FOTO -->
    <form method="POST" enctype="multipart/form-data" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-5 text-xs">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_service">
        <input type="hidden" name="service_id" value="<?= (int)$id ?>">

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Nama Layanan *</label>
                <input type="text" name="name" value="<?= e($service['name']) ?>" required class="w-full border border-slate-300 rounded-xl p-2.5">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Kategori Segmen Resmi *</label>
                <select name="category_id" required class="w-full border border-slate-300 rounded-xl p-2.5 bg-white">
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $c['id'] == $service['category_id'] ? 'selected' : '' ?>>
                            Segmen <?= (int)$c['segment_number'] ?>: <?= e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Status Katalog *</label>
                <select name="verification_status" class="w-full border border-slate-300 rounded-xl p-2.5 bg-white">
                    <option value="Standar Resmi KGS" <?= ($service['verification_status'] === 'Standar Resmi KGS' || $service['verification_status'] === 'Terverifikasi dari PDF') ? 'selected' : '' ?>>Standar Resmi KGS</option>
                    <option value="Tambahan Disetujui Admin" <?= $service['verification_status'] === 'Tambahan Disetujui Admin' ? 'selected' : '' ?>>Tambahan Disetujui Admin</option>
                </select>
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Urutan Tampil (`sort_order`)</label>
                <input type="number" name="sort_order" value="<?= (int)$service['sort_order'] ?>" class="w-full border border-slate-300 rounded-xl p-2.5">
            </div>
            <div class="flex items-end pb-2">
                <label class="inline-flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="is_published" value="1" <?= $service['is_published'] ? 'checked' : '' ?> class="w-4 h-4 rounded border-slate-300 text-blue-600">
                    <span class="font-bold text-slate-800">Terbitkan ke website publik</span>
                </label>
            </div>
        </div>

        <!-- GAMBAR UTAMA (SAMPUL LAYANAN) -->
        <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <label class="block font-extrabold text-slate-900 text-xs sm:text-sm">
                        🖼️ Gambar Utama / Sampul Layanan (`main_image`)
                    </label>
                    <p class="text-[11px] text-slate-500">
                        Bisa upload file baru (otomatis dikompres ke WebP), pilih dari Pustaka Media, atau tempel link Google Drive / URL gambar.
                    </p>
                </div>
                <button type="button" onclick="window.openServiceMediaModal('main')" class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-xs cursor-pointer inline-flex items-center gap-1.5">
                    <span>🖼️ Pilih Sampul dari Media Library</span>
                </button>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-center">
                <div class="md:col-span-3">
                    <?php
                    $main_preview_src = !empty($service['main_image'])
                        ? resolve_image_src((string)$service['main_image'], true)
                        : '';
                    ?>
                    <div id="kgsMainImagePreviewWrap" class="<?= $main_preview_src !== '' ? '' : 'hidden' ?> rounded-xl overflow-hidden border border-slate-300 bg-slate-900 aspect-16/9">
                        <img id="kgsMainImagePreviewEl"
                             src="<?= e($main_preview_src) ?>"
                             alt="<?= e($service['name']) ?>"
                             onerror="if(this.src.indexOf('googleusercontent.com/d/')!==-1){var id=this.src.split('/d/')[1].split('=')[0];this.src='https://drive.google.com/thumbnail?id='+id+'&sz=w1200';}"
                             class="w-full h-full object-cover">
                    </div>
                </div>
                <div class="md:col-span-9 space-y-2.5">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Upload File Gambar Utama Baru (Opsional — Auto WebP)</label>
                        <input type="file" name="main_image_file" accept="image/*"
                               onchange="window.previewSingleMainFile(this)"
                               class="w-full border border-slate-300 rounded-xl p-2 bg-white">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Atau Gunakan Path Media Library / Link Google Drive / URL Gambar</label>
                        <input type="text" name="main_image_url_or_media" id="kgsMainImageUrlInput"
                               value="<?= e($service['main_image'] ?? '') ?>"
                               oninput="window.previewMainImageUrl(this.value)"
                               placeholder="uploads/... atau https://drive.google.com/file/d/.../view atau URL gambar lainnya"
                               class="w-full border border-slate-300 rounded-xl p-2 bg-white font-mono text-[11px]">
                    </div>
                </div>
            </div>
        </div>

        <!-- =========================================================================
             3 ALTERNATIF MENAMBAHKAN BANYAK FOTO SEKALIGUS KE LAYANAN INI
             ========================================================================= -->
        <div class="p-5 rounded-2xl bg-blue-50/60 border-2 border-blue-200 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <span class="px-2 py-0.5 rounded bg-blue-600 text-white text-[10px] font-extrabold uppercase">
                        Fitur Multi-Foto Layanan
                    </span>
                    <h3 class="text-sm sm:text-base font-extrabold text-slate-900 mt-1">
                        📸 Tambahkan Banyak Foto Dokumentasi ke Layanan Ini (3 Alternatif)
                    </h3>
                    <p class="text-xs text-slate-600">
                        Anda dapat memilih salah satu atau menggabungkan ke-3 cara di bawah ini untuk menambahkan banyak foto sekaligus:
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <!-- Alternatif 1: Upload Banyak File / Drop Folder (Auto WebP) -->
                <div class="bg-white rounded-xl border border-blue-200 p-4 space-y-2.5 flex flex-col justify-between">
                    <div class="space-y-1">
                        <div class="font-extrabold text-slate-900 text-xs flex items-center gap-1.5">
                            <span class="w-5 h-5 rounded-full bg-blue-600 text-white inline-flex items-center justify-center text-[10px]">1</span>
                            <span>Upload Banyak File / Folder (WebP)</span>
                        </div>
                        <p class="text-[11px] text-slate-500">
                            Pilih banyak foto sekaligus atau 1 folder penuh dari komputer. Otomatis dikompres ke <strong>WebP kualitas tinggi (88%)</strong>.
                        </p>
                    </div>
                    <div class="space-y-2 pt-1">
                        <label class="w-full py-2.5 px-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs cursor-pointer flex items-center justify-center gap-1.5 shadow-2xs transition">
                            <span>📂 Pilih Banyak Foto Sekaligus</span>
                            <input type="file" name="gallery_files[]" id="kgsServiceMultiFileInput" multiple accept="image/*"
                                   onchange="window.handleServiceMultiFilesSelected(this)" class="hidden">
                        </label>
                        <label class="w-full py-2 px-3 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 font-bold text-[11px] cursor-pointer flex items-center justify-center gap-1.5 transition">
                            <span>📁 Atau Pilih 1 Folder Penuh</span>
                            <input type="file" id="kgsServiceFolderInput" webkitdirectory directory multiple accept="image/*"
                                   onchange="window.handleServiceFolderSelected(this)" class="hidden">
                        </label>
                    </div>
                </div>

                <!-- Alternatif 2: Pilih Banyak Foto dari Pustaka Media -->
                <div class="bg-white rounded-xl border border-indigo-200 p-4 space-y-2.5 flex flex-col justify-between">
                    <div class="space-y-1">
                        <div class="font-extrabold text-slate-900 text-xs flex items-center gap-1.5">
                            <span class="w-5 h-5 rounded-full bg-indigo-600 text-white inline-flex items-center justify-center text-[10px]">2</span>
                            <span>Pilih Banyak dari Pustaka Media</span>
                        </div>
                        <p class="text-[11px] text-slate-500">
                            Ambil banyak foto sekaligus dari berkas yang sudah pernah diunggah di <code>admin/media.php</code> atau galeri Slide Show.
                        </p>
                    </div>
                    <div class="space-y-2 pt-1">
                        <button type="button" onclick="window.openServiceMediaModal('gallery')"
                                class="w-full py-2.5 px-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs cursor-pointer flex items-center justify-center gap-1.5 shadow-2xs transition">
                            <span>🖼️ Pilih Banyak Foto dari Media Library</span>
                        </button>
                        <div id="kgsSelectedMediaHiddenContainer"></div>
                        <div id="kgsSelectedMediaSummary" class="text-[11px] text-indigo-700 font-bold text-center"></div>
                    </div>
                </div>

                <!-- Alternatif 3: Tempel Banyak URL Gambar (Google Drive, Dropbox, CDN, dll.) -->
                <div class="bg-white rounded-xl border border-emerald-200 p-4 space-y-2 flex flex-col justify-between">
                    <div class="space-y-1">
                        <div class="font-extrabold text-slate-900 text-xs flex items-center gap-1.5">
                            <span class="w-5 h-5 rounded-full bg-emerald-600 text-white inline-flex items-center justify-center text-[10px]">3</span>
                            <span>Tempel Banyak URL / Google Drive</span>
                        </div>
                        <p class="text-[11px] text-slate-500">
                            Tempel 1 atau banyak link gambar (pisahkan dengan baris baru). Mendukung penuh link <strong>Google Drive</strong>, Dropbox &amp; URL bebas.
                        </p>
                    </div>
                    <textarea name="gallery_urls_input" id="kgsServiceGalleryUrls" rows="3"
                              oninput="window.refreshServiceNewPhotosPreview()"
                              placeholder="https://drive.google.com/file/d/.../view&#10;uploads/slideshow/contoh.webp"
                              class="w-full border border-slate-300 rounded-xl p-2 font-mono text-[11px] bg-slate-50"></textarea>
                </div>
            </div>

            <!-- Keterangan / Caption Default untuk Foto-Foto Baru -->
            <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-center pt-1">
                <div class="sm:col-span-8">
                    <input type="text" name="photo_caption" placeholder="Caption / Keterangan untuk foto-foto yang baru ditambahkan (Opsional, contoh: Instalasi Rak Server & Terminasi FO)"
                           class="w-full border border-slate-300 rounded-xl p-2.5 bg-white text-xs">
                </div>
                <div class="sm:col-span-4 flex justify-end">
                    <button type="submit" name="stay_on_page" value="1"
                            class="w-full py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs cursor-pointer shadow-xs transition">
                        + Simpan &amp; Tambahkan Foto Sekarang
                    </button>
                </div>
            </div>

            <!-- Live Preview Foto-Foto Baru yang Akan Ditambahkan -->
            <div id="kgsNewPhotosPreviewWrap" class="hidden pt-3 border-t border-blue-200 space-y-2">
                <div class="flex items-center justify-between">
                    <span id="kgsNewPhotosPreviewCount" class="text-xs font-extrabold text-blue-900">Pratinjau Foto Baru</span>
                    <button type="button" onclick="window.clearServiceNewPhotosSelection()" class="text-[11px] text-rose-600 font-bold hover:underline cursor-pointer">
                        Bersihkan Pilihan Baru
                    </button>
                </div>
                <div id="kgsNewPhotosPreviewGrid" class="grid grid-cols-2 sm:grid-cols-4 md:grid-cols-6 gap-2.5"></div>
            </div>
        </div>

        <div>
            <label class="block font-bold text-slate-700 mb-1">Ringkasan Layanan *</label>
            <textarea name="summary" rows="2" required class="w-full border border-slate-300 rounded-xl p-2.5"><?= e($service['summary']) ?></textarea>
        </div>

        <div>
            <label class="block font-bold text-slate-700 mb-1">Deskripsi Lengkap &amp; Spesifikasi Teknis</label>
            <textarea name="description" rows="5" class="w-full border border-slate-300 rounded-xl p-2.5"><?= e($service['description']) ?></textarea>
        </div>

        <div>
            <label class="block font-bold text-slate-700 mb-1">Catatan Katalog</label>
            <input type="text" name="admin_notes" value="<?= e($service['admin_notes']) ?>" class="w-full border border-slate-300 rounded-xl p-2.5">
        </div>

        <div class="pt-4 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <a href="layanan.php" class="px-4 py-2.5 border border-slate-300 rounded-xl text-slate-700 font-bold">
                Batal
            </a>
            <div class="flex flex-wrap items-center gap-2.5">
                <button type="submit" name="stay_on_page" value="1" class="px-4 py-2.5 bg-slate-800 hover:bg-slate-700 text-white font-bold rounded-xl cursor-pointer">
                    Simpan &amp; Tetap di Halaman Ini
                </button>
                <button type="submit" class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-extrabold rounded-xl cursor-pointer shadow-xs">
                    Simpan Perubahan &amp; Kembali ke Daftar
                </button>
            </div>
        </div>
    </form>

    <!-- =========================================================================
         DAFTAR GALERI FOTO DOKUMENTASI PADA LAYANAN INI (`service_images`)
         ========================================================================= -->
    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
            <div>
                <h2 class="text-base font-extrabold text-slate-900">
                    🖼️ Galeri Foto Dokumentasi Layanan Ini (<?= count($service_gallery) ?> Foto)
                </h2>
                <p class="text-xs text-slate-500">
                    Kelola urutan tampil, caption/keterangan foto, tetapkan gambar sampul utama, atau hapus foto dari layanan <strong><?= e($service['name']) ?></strong>.
                </p>
            </div>
            <?php if (count($service_gallery) > 1): ?>
                <div class="flex items-center gap-2 text-xs">
                    <form id="kgsBulkDeleteServicePhotosForm" method="POST" onsubmit="return confirm('Hapus semua foto yang dicentang dari layanan ini?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="bulk_delete_photos">
                        <button type="submit" class="px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold cursor-pointer">
                            🗑️ Hapus Foto Tercentang
                        </button>
                    </form>
                </div>
            <?php endif; ?>
        </div>

        <?php if (empty($service_gallery)): ?>
            <div class="p-8 text-center border-2 border-dashed border-slate-200 rounded-2xl text-slate-400 text-xs">
                Belum ada foto dokumentasi pada layanan ini. Gunakan kotak <strong>"Tambahkan Banyak Foto Dokumentasi"</strong> di atas untuk mengunggah banyak foto, memilih dari Media Library, atau menempelkan link Google Drive.
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <?php foreach ($service_gallery as $idx => $img):
                    $img_id = (int)($img['id'] ?? 0);
                    $raw_path = (string)($img['image_path'] ?? '');
                    $preview_url = resolve_image_src($raw_path, true);
                    $is_main = ($raw_path !== '' && $raw_path === (string)($service['main_image'] ?? '')) || !empty($img['is_primary']);
                ?>
                    <div class="rounded-2xl border <?= $is_main ? 'border-blue-500 bg-blue-50/20' : 'border-slate-200 bg-slate-50/60' ?> overflow-hidden flex flex-col justify-between">
                        <div class="relative aspect-16/9 bg-slate-900 overflow-hidden border-b border-slate-200">
                            <img src="<?= e($preview_url) ?>"
                                 alt="<?= e($img['caption'] ?: $service['name']) ?>"
                                 loading="lazy"
                                 onerror="if(this.src.indexOf('googleusercontent.com/d/')!==-1){var id=this.src.split('/d/')[1].split('=')[0];this.src='https://drive.google.com/thumbnail?id='+id+'&sz=w1200';}"
                                 class="w-full h-full object-cover">
                            <div class="absolute top-2 left-2 flex items-center gap-1.5">
                                <?php if ($img_id > 0): ?>
                                    <input type="checkbox" name="selected_photo_ids[]" value="<?= $img_id ?>" form="kgsBulkDeleteServicePhotosForm" class="w-4 h-4 rounded text-blue-600 bg-white">
                                <?php endif; ?>
                                <span class="px-2 py-0.5 rounded bg-slate-900/80 text-white text-[10px] font-extrabold">
                                    #<?= $idx + 1 ?>
                                </span>
                            </div>
                            <?php if ($is_main): ?>
                                <span class="absolute bottom-2 left-2 px-2.5 py-0.5 rounded bg-blue-600 text-white text-[10px] font-extrabold uppercase shadow">
                                    ⭐ Sampul Utama
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="p-3.5 space-y-2.5 text-xs">
                            <?php if ($img_id > 0): ?>
                                <form method="POST" enctype="multipart/form-data" class="space-y-2">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_photo_meta">
                                    <input type="hidden" name="photo_id" value="<?= $img_id ?>">
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Caption / Keterangan Foto</label>
                                        <input type="text" name="caption" value="<?= e($img['caption'] ?? '') ?>"
                                               placeholder="Keterangan foto..."
                                               class="w-full px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs">
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <div class="flex-1">
                                            <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Path / URL Gambar</label>
                                            <input type="text" name="image_path" value="<?= e($raw_path) ?>"
                                                   class="w-full px-2 py-1 rounded-lg border border-slate-200 bg-white font-mono text-[10px] text-slate-600">
                                        </div>
                                        <div class="w-16">
                                            <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Urutan</label>
                                            <input type="number" name="sort_order" value="<?= (int)($img['sort_order'] ?? ($idx + 1)) ?>"
                                                   class="w-full px-2 py-1 rounded-lg border border-slate-300 bg-white text-xs">
                                        </div>
                                    </div>
                                    <div class="flex items-center justify-between gap-1.5 pt-1">
                                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold text-[11px] cursor-pointer">
                                            Simpan Caption
                                        </button>
                                        <?php if (!$is_main): ?>
                                            <button type="submit" formaction="edit-layanan.php?id=<?= (int)$id ?>" name="action" value="set_primary_photo"
                                                    class="px-2.5 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 font-bold text-[11px] cursor-pointer">
                                                ⭐ Set Sampul
                                            </button>
                                        <?php endif; ?>
                                        <button type="submit" name="action" value="delete_photo"
                                                onclick="return confirm('Hapus foto ini dari galeri layanan?');"
                                                class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px] cursor-pointer">
                                            Hapus
                                        </button>
                                    </div>
                                </form>
                            <?php else: ?>
                                <div class="text-slate-600 text-[11px]">
                                    <div class="font-bold text-slate-800"><?= e($img['caption'] ?: $service['name']) ?></div>
                                    <div class="font-mono text-[10px] text-slate-400 truncate mt-0.5"><?= e($raw_path) ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- =========================================================================
     MODAL PEMILIH PUSTAKA MEDIA (SINGLE UNTUK SAMPUL / MULTI UNTUK GALERI)
     ========================================================================= -->
<div id="kgsServiceMediaModal" class="hidden fixed inset-0 z-50 bg-slate-950/75 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl border border-slate-200 max-w-4xl w-full max-h-[88vh] flex flex-col shadow-2xl overflow-hidden text-xs">
        <div class="p-4 sm:p-5 bg-slate-900 text-white flex items-center justify-between gap-4">
            <div>
                <span class="px-2 py-0.5 rounded bg-blue-500/20 text-blue-300 text-[10px] font-bold uppercase">
                    Pustaka Media PT. KGS
                </span>
                <h3 id="kgsServiceMediaModalTitle" class="text-sm sm:text-base font-extrabold mt-0.5">
                    Pilih Foto dari Pustaka Media
                </h3>
            </div>
            <button type="button" onclick="window.closeServiceMediaModal()" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold cursor-pointer">
                ✕ Tutup
            </button>
        </div>

        <div class="p-3.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <input type="text" id="kgsServiceMediaSearch" oninput="window.filterServiceMediaModal(this.value)"
                   placeholder="Cari nama gambar atau kategori..."
                   class="w-full sm:w-72 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-xs">
            <div class="flex items-center gap-2">
                <span id="kgsServiceMediaSelectedInfo" class="font-bold text-blue-700">0 foto dipilih</span>
                <a href="media.php" target="_blank" class="px-3 py-2 rounded-xl bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 font-bold">
                    + Buka Media Manager Baru &nearr;
                </a>
            </div>
        </div>

        <div class="p-4 overflow-y-auto flex-1">
            <?php if (empty($all_media_items)): ?>
                <div class="py-12 text-center text-slate-400">
                    Belum ada berkas gambar di Pustaka Media. Silakan unggah terlebih dahulu.
                </div>
            <?php else: ?>
                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                    <?php foreach ($all_media_items as $m_item):
                        $m_path = (string)($m_item['path'] ?? '');
                        $m_prev = resolve_image_src($m_path, true);
                        $m_title = (string)($m_item['title'] ?? basename($m_path));
                        $m_source = (string)($m_item['source'] ?? 'Media');
                    ?>
                        <div onclick="window.toggleServiceMediaCard(this)"
                             data-path="<?= e($m_path) ?>"
                             data-preview="<?= e($m_prev) ?>"
                             data-title="<?= e(strtolower($m_title . ' ' . $m_source . ' ' . $m_path)) ?>"
                             class="kgs-srv-media-card group border-2 border-slate-200 hover:border-blue-500 rounded-2xl overflow-hidden cursor-pointer bg-white flex flex-col justify-between transition">
                            <div class="relative h-28 bg-slate-900 overflow-hidden">
                                <img src="<?= e($m_prev) ?>" alt="<?= e($m_title) ?>" loading="lazy"
                                     onerror="if(this.src.indexOf('googleusercontent.com/d/')!==-1){var id=this.src.split('/d/')[1].split('=')[0];this.src='https://drive.google.com/thumbnail?id='+id+'&sz=w800';}"
                                     class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                                <span class="absolute top-1.5 left-1.5 px-1.5 py-0.5 rounded bg-slate-900/80 text-white text-[9px] font-bold truncate max-w-[80%]">
                                    <?= e($m_source) ?>
                                </span>
                                <span class="kgs-srv-media-check hidden absolute top-1.5 right-1.5 w-6 h-6 rounded-full bg-blue-600 text-white font-extrabold flex items-center justify-center shadow">
                                    ✓
                                </span>
                            </div>
                            <div class="p-2">
                                <div class="font-bold text-slate-800 truncate text-[11px]" title="<?= e($m_title) ?>">
                                    <?= e($m_title) ?>
                                </div>
                                <div class="font-mono text-[9px] text-slate-400 truncate"><?= e($m_path) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="p-4 bg-slate-50 border-t border-slate-200 flex items-center justify-between gap-3">
            <span class="text-[11px] text-slate-500">Klik kartu gambar untuk memilih (bisa pilih banyak foto sekaligus untuk galeri).</span>
            <div class="flex items-center gap-2">
                <button type="button" onclick="window.closeServiceMediaModal()" class="px-4 py-2 rounded-xl border border-slate-300 bg-white font-bold text-slate-700 cursor-pointer">
                    Batal
                </button>
                <button type="button" onclick="window.confirmServiceMediaModal()" class="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-extrabold cursor-pointer">
                    ✓ Gunakan Foto Terpilih
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    var modalMode = 'gallery'; // 'main' atau 'gallery'
    var selectedMediaList = []; // [{path, preview}]
    var selectedLocalFilesPreview = []; // [{preview, label}]

    window.normalizeServiceImgUrl = function(raw) {
        var u = (raw || '').trim();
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
        if (!/^https?:\/\//i.test(u) && !u.startsWith('blob:') && !u.startsWith('data:')) {
            return '../' + u.replace(/^(?:\.\.\/|\.\/|\/)+/, '');
        }
        return u;
    };

    function compressFileToWebP(file) {
        return new Promise(function(resolve) {
            if (!file || !file.type || !file.type.startsWith('image/') || file.type === 'image/gif') {
                resolve(file);
                return;
            }
            var img = new Image();
            var objUrl = URL.createObjectURL(file);
            img.onload = function() {
                URL.revokeObjectURL(objUrl);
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
                    var base = file.name.replace(/\.[^/.]+$/, '');
                    resolve(new File([blob], base + '.webp', { type: 'image/webp', lastModified: Date.now() }));
                }, 'image/webp', 0.88);
            };
            img.onerror = function() {
                URL.revokeObjectURL(objUrl);
                resolve(file);
            };
            img.src = objUrl;
        });
    }

    window.previewSingleMainFile = async function(input) {
        if (!input.files || !input.files[0]) return;
        var f = input.files[0];
        var wrap = document.getElementById('kgsMainImagePreviewWrap');
        var img = document.getElementById('kgsMainImagePreviewEl');
        if (wrap && img) {
            img.src = URL.createObjectURL(f);
            wrap.classList.remove('hidden');
        }
        if (window.DataTransfer) {
            try {
                var dt = new DataTransfer();
                var comp = await compressFileToWebP(f);
                dt.items.add(comp);
                input.files = dt.files;
            } catch (e) {}
        }
    };

    window.previewMainImageUrl = function(val) {
        var wrap = document.getElementById('kgsMainImagePreviewWrap');
        var img = document.getElementById('kgsMainImagePreviewEl');
        if (!wrap || !img) return;
        var norm = window.normalizeServiceImgUrl(val);
        if (!norm) {
            wrap.classList.add('hidden');
            return;
        }
        img.src = norm;
        wrap.classList.remove('hidden');
    };

    window.handleServiceMultiFilesSelected = async function(input) {
        if (!input.files || input.files.length === 0) return;
        var rawFiles = Array.from(input.files).filter(function(f) {
            return f.type.startsWith('image/') || /\.(jpe?g|png|webp|gif)$/i.test(f.name);
        });
        selectedLocalFilesPreview = rawFiles.map(function(f) {
            return { preview: URL.createObjectURL(f), label: f.name + ' (WebP)' };
        });
        window.refreshServiceNewPhotosPreview();

        if (window.DataTransfer && rawFiles.length > 0) {
            try {
                var dt = new DataTransfer();
                for (var i = 0; i < rawFiles.length; i++) {
                    var compressed = await compressFileToWebP(rawFiles[i]);
                    dt.items.add(compressed);
                }
                input.files = dt.files;
            } catch (e) {}
        }
    };

    window.handleServiceFolderSelected = async function(folderInput) {
        if (!folderInput.files || folderInput.files.length === 0) return;
        var mainMultiInput = document.getElementById('kgsServiceMultiFileInput');
        var rawFiles = Array.from(folderInput.files).filter(function(f) {
            return f.type.startsWith('image/') || /\.(jpe?g|png|webp|gif)$/i.test(f.name);
        });
        if (rawFiles.length === 0) {
            alert('Tidak ditemukan file gambar di dalam folder tersebut.');
            return;
        }
        selectedLocalFilesPreview = rawFiles.map(function(f) {
            return { preview: URL.createObjectURL(f), label: f.name + ' (WebP)' };
        });
        window.refreshServiceNewPhotosPreview();

        if (window.DataTransfer && mainMultiInput) {
            try {
                var dt = new DataTransfer();
                for (var i = 0; i < rawFiles.length; i++) {
                    var compressed = await compressFileToWebP(rawFiles[i]);
                    dt.items.add(compressed);
                }
                mainMultiInput.files = dt.files;
            } catch (e) {}
        }
    };

    window.refreshServiceNewPhotosPreview = function() {
        var wrap = document.getElementById('kgsNewPhotosPreviewWrap');
        var grid = document.getElementById('kgsNewPhotosPreviewGrid');
        var countEl = document.getElementById('kgsNewPhotosPreviewCount');
        if (!wrap || !grid) return;

        var combined = [];
        selectedLocalFilesPreview.forEach(function(item) { combined.push(item); });
        selectedMediaList.forEach(function(item) {
            combined.push({ preview: item.preview, label: 'Media: ' + item.path });
        });

        var urlBox = document.getElementById('kgsServiceGalleryUrls');
        if (urlBox && urlBox.value.trim() !== '') {
            var lines = urlBox.value.split(/[\r\n,]+/).map(function(s) { return s.trim(); }).filter(Boolean);
            lines.forEach(function(line) {
                combined.push({ preview: window.normalizeServiceImgUrl(line), label: line });
            });
        }

        grid.innerHTML = '';
        if (combined.length === 0) {
            wrap.classList.add('hidden');
            return;
        }

        if (countEl) {
            countEl.textContent = 'Pratinjau ' + combined.length + ' Foto Baru Siap Ditambahkan ke Layanan Ini:';
        }

        combined.forEach(function(item) {
            var card = document.createElement('div');
            card.className = 'rounded-xl overflow-hidden border border-blue-300 bg-slate-900 relative aspect-16/9';
            var img = document.createElement('img');
            img.src = item.preview;
            img.className = 'w-full h-full object-cover';
            img.onerror = function() {
                if (this.src.indexOf('googleusercontent.com/d/') !== -1) {
                    var id = this.src.split('/d/')[1].split('=')[0];
                    this.src = 'https://drive.google.com/thumbnail?id=' + id + '&sz=w800';
                }
            };
            var lbl = document.createElement('div');
            lbl.className = 'absolute bottom-0 inset-x-0 bg-slate-950/80 text-white text-[9px] px-1.5 py-0.5 truncate';
            lbl.textContent = item.label;
            card.appendChild(img);
            card.appendChild(lbl);
            grid.appendChild(card);
        });
        wrap.classList.remove('hidden');
    };

    window.clearServiceNewPhotosSelection = function() {
        selectedLocalFilesPreview = [];
        selectedMediaList = [];
        var multiInp = document.getElementById('kgsServiceMultiFileInput');
        if (multiInp) multiInp.value = '';
        var folderInp = document.getElementById('kgsServiceFolderInput');
        if (folderInp) folderInp.value = '';
        var hiddenCont = document.getElementById('kgsSelectedMediaHiddenContainer');
        if (hiddenCont) hiddenCont.innerHTML = '';
        var sumEl = document.getElementById('kgsSelectedMediaSummary');
        if (sumEl) sumEl.textContent = '';
        var urlBox = document.getElementById('kgsServiceGalleryUrls');
        if (urlBox) urlBox.value = '';
        window.refreshServiceNewPhotosPreview();
    };

    window.openServiceMediaModal = function(mode) {
        modalMode = mode || 'gallery';
        var modal = document.getElementById('kgsServiceMediaModal');
        var title = document.getElementById('kgsServiceMediaModalTitle');
        if (title) {
            title.textContent = modalMode === 'main'
                ? 'Pilih Gambar Sampul Utama Layanan dari Pustaka Media'
                : 'Pilih Banyak Foto Sekaligus dari Pustaka Media untuk Galeri Layanan';
        }
        document.querySelectorAll('.kgs-srv-media-card').forEach(function(card) {
            var p = card.getAttribute('data-path') || '';
            var isSel = modalMode === 'gallery' && selectedMediaList.some(function(x) { return x.path === p; });
            card.classList.toggle('border-blue-600', isSel);
            card.classList.toggle('ring-2', isSel);
            var chk = card.querySelector('.kgs-srv-media-check');
            if (chk) chk.classList.toggle('hidden', !isSel);
        });
        var info = document.getElementById('kgsServiceMediaSelectedInfo');
        if (info) {
            info.textContent = (modalMode === 'gallery' ? selectedMediaList.length : 0) + ' foto dipilih';
        }
        if (modal) modal.classList.remove('hidden');
    };

    window.closeServiceMediaModal = function() {
        var modal = document.getElementById('kgsServiceMediaModal');
        if (modal) modal.classList.add('hidden');
    };

    window.filterServiceMediaModal = function(q) {
        var term = (q || '').toLowerCase().trim();
        document.querySelectorAll('.kgs-srv-media-card').forEach(function(card) {
            var t = card.getAttribute('data-title') || '';
            card.style.display = (!term || t.indexOf(term) !== -1) ? '' : 'none';
        });
    };

    window.toggleServiceMediaCard = function(card) {
        var path = card.getAttribute('data-path') || '';
        var preview = card.getAttribute('data-preview') || '';
        if (!path) return;

        if (modalMode === 'main') {
            var mainInp = document.getElementById('kgsMainImageUrlInput');
            if (mainInp) {
                mainInp.value = path;
                window.previewMainImageUrl(path);
            }
            window.closeServiceMediaModal();
            return;
        }

        var idx = selectedMediaList.findIndex(function(x) { return x.path === path; });
        var chk = card.querySelector('.kgs-srv-media-check');
        if (idx !== -1) {
            selectedMediaList.splice(idx, 1);
            card.classList.remove('border-blue-600', 'ring-2');
            if (chk) chk.classList.add('hidden');
        } else {
            selectedMediaList.push({ path: path, preview: preview });
            card.classList.add('border-blue-600', 'ring-2');
            if (chk) chk.classList.remove('hidden');
        }
        var info = document.getElementById('kgsServiceMediaSelectedInfo');
        if (info) info.textContent = selectedMediaList.length + ' foto dipilih';
    };

    window.confirmServiceMediaModal = function() {
        if (modalMode === 'gallery') {
            var container = document.getElementById('kgsSelectedMediaHiddenContainer');
            var sumEl = document.getElementById('kgsSelectedMediaSummary');
            if (container) {
                container.innerHTML = '';
                selectedMediaList.forEach(function(item) {
                    var inp = document.createElement('input');
                    inp.type = 'hidden';
                    inp.name = 'selected_media_paths[]';
                    inp.value = item.path;
                    container.appendChild(inp);
                });
            }
            if (sumEl) {
                sumEl.textContent = selectedMediaList.length > 0
                    ? '✓ ' + selectedMediaList.length + ' foto dari Pustaka Media siap ditambahkan'
                    : '';
            }
            window.refreshServiceNewPhotosPreview();
        }
        window.closeServiceMediaModal();
    };
})();
</script>

<?php require_once __DIR__ . '/layout-footer.php'; ?>
