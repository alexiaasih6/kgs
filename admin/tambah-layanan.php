<?php
/**
 * Admin CMS: Tambah Layanan Baru + Alternatif Tambah Banyak Foto (`admin/tambah-layanan.php`)
 */
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/upload.php';

ensure_service_images_table($pdo);

$admin_page_title = 'Tambah Layanan Baru';
$error = '';
$categories = $pdo->query("SELECT * FROM service_categories ORDER BY segment_number ASC")->fetchAll();
$all_media_items = collect_all_media_library_items($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (!empty($_POST['_post_max_size_exceeded'])) {
        $error = (string)($_POST['_post_max_size_error_msg'] ?? 'Total ukuran berkas melebihi batas post_max_size PHP.');
    } else {
        $name = clean_plain_text((string)($_POST['name'] ?? ''), 180);
        $category_id = (int)($_POST['category_id'] ?? 0);
        $summary = clean_plain_text((string)($_POST['summary'] ?? ''), 1000);
        $description = clean_plain_text((string)($_POST['description'] ?? ''), 4000);
        $pdf_page = (int)($_POST['pdf_page'] ?? 4);
        $verification_status = clean_plain_text((string)($_POST['verification_status'] ?? 'Standar Resmi KGS'), 100);
        $admin_notes = clean_plain_text((string)($_POST['admin_notes'] ?? 'Standar Layanan Resmi PT. KGS'), 500);
        $is_published = isset($_POST['is_published']) ? 1 : 0;
        $sort_order = (int)($_POST['sort_order'] ?? 1);

        if (empty($name) || empty($summary) || $category_id === 0) {
            $error = 'Nama layanan, kategori segmen, dan ringkasan wajib diisi.';
        } else {
            try {
                $main_image = '';
                $up_main = handle_image_upload('main_image_file', 'uploads/services', $pdo, true);
                if (is_string($up_main) && $up_main !== '') {
                    $main_image = $up_main;
                } elseif (!empty($_POST['main_image_url_or_media'])) {
                    $main_image = sanitize_image_url((string)$_POST['main_image_url_or_media'], '');
                }

                // Kumpulkan foto-foto tambahan dari 3 alternatif (Multi-Upload, Media Library, URL)
                $gallery_paths = [];
                if (!empty($_FILES['gallery_files']['name']) && is_array($_FILES['gallery_files']['name'])) {
                    $batch = handle_multi_image_upload('gallery_files', 'uploads/services', $pdo, true);
                    foreach ($batch['uploaded'] ?? [] as $p) {
                        $gallery_paths[] = $p;
                    }
                }
                if (!empty($_POST['selected_media_paths']) && is_array($_POST['selected_media_paths'])) {
                    foreach ($_POST['selected_media_paths'] as $mp) {
                        $clean_mp = sanitize_image_url((string)$mp, '');
                        if ($clean_mp !== '' && !in_array($clean_mp, $gallery_paths, true)) {
                            $gallery_paths[] = $clean_mp;
                        }
                    }
                }
                $raw_urls = trim((string)($_POST['gallery_urls_input'] ?? ''));
                if ($raw_urls !== '') {
                    $lines = preg_split('/[\r\n,]+/', $raw_urls) ?: [$raw_urls];
                    foreach ($lines as $line) {
                        $clean_u = sanitize_image_url(trim($line), '');
                        if ($clean_u !== '' && !in_array($clean_u, $gallery_paths, true)) {
                            $gallery_paths[] = $clean_u;
                        }
                    }
                }

                if ($main_image === '' && !empty($gallery_paths[0])) {
                    $main_image = $gallery_paths[0];
                }

                $slug = create_slug($name);
                $stmt_check = $pdo->prepare("SELECT id FROM services WHERE slug = ?");
                $stmt_check->execute([$slug]);
                if ($stmt_check->fetch()) {
                    $slug .= '-' . time();
                }

                $stmt = $pdo->prepare("INSERT INTO services (category_id, name, slug, summary, description, main_image, pdf_page, verification_status, admin_notes, is_published, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$category_id, $name, $slug, $summary, $description ?: $summary, $main_image, $pdf_page, $verification_status, $admin_notes, $is_published, $sort_order]);
                $new_service_id = (int)$pdo->lastInsertId();

                if ($new_service_id > 0) {
                    $all_photos = $gallery_paths;
                    if ($main_image !== '' && !in_array($main_image, $all_photos, true)) {
                        array_unshift($all_photos, $main_image);
                    }
                    $stmt_ins = $pdo->prepare("INSERT INTO service_images (service_id, image_path, caption, alt_text, sort_order, is_primary) VALUES (?, ?, ?, ?, ?, ?)");
                    foreach ($all_photos as $idx => $p_path) {
                        $stmt_ins->execute([$new_service_id, $p_path, $name . ' #' . ($idx + 1), $name, $idx + 1, $idx === 0 ? 1 : 0]);
                    }
                }

                invalidate_live_preview_json('services');
                log_audit($pdo, 'Tambah Layanan', "Menambahkan layanan baru: $name");
                header("Location: layanan.php?msg=added");
                exit;
            } catch (Exception $e) {
                $error = $e->getMessage();
            }
        }
    }
}

require_once __DIR__ . '/layout-header.php';
?>

<div class="max-w-4xl mx-auto space-y-6">
    <div class="flex items-center justify-between border-b pb-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Tambah Layanan Baru (+ Dukungan Banyak Foto)</h1>
            <p class="text-xs text-slate-500">Tambahkan solusi layanan baru beserta banyak foto dokumentasi ke katalog website PT. KGS.</p>
        </div>
        <a href="layanan.php" class="text-xs text-slate-500 hover:text-slate-800 font-semibold">&larr; Kembali ke Daftar</a>
    </div>

    <?php if (!empty($error)): ?>
    <div class="bg-rose-50 border border-rose-200 text-rose-700 text-xs p-3.5 rounded-xl font-medium">
        <?= e($error) ?>
    </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-4 text-xs">
        <?= csrf_field() ?>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block font-semibold mb-1">Nama Layanan *</label>
                <input type="text" name="name" required value="<?= e($_POST['name'] ?? '') ?>" placeholder="Contoh: Instalasi Fiber Optic Backbone" class="w-full border border-slate-300 rounded-lg p-2.5">
            </div>
            <div>
                <label class="block font-semibold mb-1">Kategori Segmen Resmi *</label>
                <select name="category_id" required class="w-full border border-slate-300 rounded-lg p-2.5 bg-white">
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int)$c['id'] ?>">Segmen <?= (int)$c['segment_number'] ?>: <?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block font-semibold mb-1">Status Katalog *</label>
                <select name="verification_status" class="w-full border border-slate-300 rounded-lg p-2.5 bg-white">
                    <option value="Standar Resmi KGS">Standar Resmi KGS</option>
                    <option value="Tambahan Disetujui Admin">Tambahan Disetujui Admin</option>
                </select>
            </div>
            <div>
                <label class="block font-semibold mb-1">Urutan Tampil</label>
                <input type="number" name="sort_order" value="1" class="w-full border border-slate-300 rounded-lg p-2.5">
            </div>
            <div>
                <label class="block font-semibold mb-1">Gambar Sampul Utama (Opsional)</label>
                <input type="file" name="main_image_file" accept="image/*" class="w-full border border-slate-300 rounded-lg p-2 bg-slate-50">
            </div>
        </div>

        <!-- 3 Alternatif Tambah Banyak Foto -->
        <div class="p-4 rounded-2xl bg-blue-50/60 border border-blue-200 space-y-3">
            <div class="font-extrabold text-slate-900">📸 Alternatif Tambahkan Banyak Foto Dokumentasi Sekaligus (Opsional)</div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">1. Upload Banyak File Gambar Sekaligus (Auto WebP)</label>
                    <input type="file" name="gallery_files[]" multiple accept="image/*" class="w-full border border-slate-300 rounded-xl p-2 bg-white">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">2. Atau Tempel Banyak URL Gambar (Google Drive / URL Lainnya)</label>
                    <textarea name="gallery_urls_input" rows="2" placeholder="https://drive.google.com/file/d/.../view (1 URL per baris)" class="w-full border border-slate-300 rounded-xl p-2 bg-white font-mono text-[11px]"></textarea>
                </div>
            </div>
        </div>

        <div>
            <label class="block font-semibold mb-1">Ringkasan Layanan *</label>
            <textarea name="summary" rows="2" required class="w-full border border-slate-300 rounded-lg p-2.5"><?= e($_POST['summary'] ?? '') ?></textarea>
        </div>

        <div>
            <label class="block font-semibold mb-1">Deskripsi Lengkap &amp; Spesifikasi Teknis</label>
            <textarea name="description" rows="4" class="w-full border border-slate-300 rounded-lg p-2.5"><?= e($_POST['description'] ?? '') ?></textarea>
        </div>

        <div>
            <label class="block font-semibold mb-1">Catatan Katalog</label>
            <input type="text" name="admin_notes" value="Standar Layanan Resmi PT. KGS" class="w-full border border-slate-300 rounded-lg p-2.5">
        </div>

        <div class="pt-2">
            <label class="inline-flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="is_published" value="1" checked class="rounded border-slate-300">
                <span class="font-semibold">Terbitkan langsung ke website publik</span>
            </label>
        </div>

        <div class="pt-4 border-t flex justify-end gap-3">
            <a href="layanan.php" class="px-4 py-2 border border-slate-300 rounded-xl text-slate-700 font-semibold">Batal</a>
            <button type="submit" class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl cursor-pointer">
                Simpan Layanan
            </button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/layout-footer.php'; ?>
