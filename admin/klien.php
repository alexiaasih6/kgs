<?php
$admin_page_title = 'Kelola Portofolio & Daftar Klien';
require_once __DIR__ . '/layout-header.php';
require_once __DIR__ . '/../includes/upload.php';

if (function_exists('ensure_clients_table')) {
    ensure_clients_table($pdo);
}
if (function_exists('ensure_client_images_table')) {
    ensure_client_images_table($pdo);
}

function sync_client_primary_image_columns(PDO $pdo, int $client_id): void {
    $stmt = $pdo->prepare("SELECT id, image_path FROM client_images WHERE client_id = ? ORDER BY is_primary DESC, sort_order ASC, id ASC LIMIT 1");
    $stmt->execute([$client_id]);
    $first = $stmt->fetch();
    $primary_path = $first ? (string)$first['image_path'] : null;
    if ($first) {
        $pdo->prepare("UPDATE client_images SET is_primary = 1 WHERE id = ?")->execute([(int)$first['id']]);
    }
    $pdo->prepare("UPDATE clients SET image_url = ?, logo_url = ? WHERE id = ?")->execute([$primary_path, $primary_path, $client_id]);
}

$msg = '';
$error = '';
$edit_id = (int)($_GET['edit_id'] ?? 0);
$edit_data = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = $_POST['action'] ?? '';
    if ($action === 'add' || $action === 'edit') {
        $id = (int)($_POST['id'] ?? 0);
        $name = clean_plain_text((string)($_POST['name'] ?? ''), 150);
        $category = clean_plain_text((string)($_POST['category'] ?? ''), 100);
        $location = clean_plain_text((string)($_POST['location'] ?? ''), 150);
        $service_category = clean_plain_text((string)($_POST['service_category'] ?? ''), 255);
        $raw_website = trim((string)($_POST['website_url'] ?? ''));
        $website_url = ($raw_website !== '' && $raw_website !== '#') ? sanitize_nav_url($raw_website) : '';
        if ($website_url === '#') {
            $website_url = '';
        }
        $single_image_url = sanitize_image_url((string)($_POST['image_url'] ?? ''), '');
        $urls_raw = trim((string)($_POST['image_urls_text'] ?? ''));
        $media_picked_raw = trim((string)($_POST['client_images_from_media'] ?? ''));
        $default_caption = clean_plain_text((string)($_POST['default_caption'] ?? ''), 200);
        $make_first_primary = !empty($_POST['make_first_primary']);
        $pdf_page = (int)($_POST['pdf_page'] ?? 8);

        $new_items = [];

        // Alternatif 1a: Multi-file / Folder upload (client_images[])
        if (!empty($_FILES['client_images']['name'])) {
            $multi_res = handle_multi_image_upload('client_images', 'uploads/clients', $pdo, true);
            foreach ($multi_res['uploaded'] as $idx => $up_path) {
                $new_items[] = [
                    'path' => $up_path,
                    'caption' => $default_caption !== ''
                        ? (count($multi_res['uploaded']) > 1 ? $default_caption . ' (' . ($idx + 1) . ')' : $default_caption)
                        : ($name !== '' ? $name . ' — Foto ' . ($idx + 1) : 'Dokumentasi Klien'),
                ];
            }
            if (!empty($multi_res['errors']) && empty($multi_res['uploaded'])) {
                $first_err = (string)$multi_res['errors'][0];
                if ($first_err !== 'Tidak ada berkas yang dikirim.') {
                    $error = $first_err;
                }
            }
        }

        // Kompatibilitas input tunggal jika masih dikirim
        if (!empty($_FILES['client_image_file']['name'])) {
            $up = secure_upload_image($_FILES['client_image_file'], 'uploads/clients', $pdo);
            if ($up['ok']) {
                $new_items[] = [
                    'path' => $up['path'],
                    'caption' => $default_caption !== '' ? $default_caption : $name,
                ];
            } else {
                $error = $up['error'];
            }
        }

        // Alternatif 2 & 3: Pustaka Media Multi-Select & Multi-URL / Google Drive
        $combined_lines_text = trim($media_picked_raw . "\n" . $urls_raw);
        if ($combined_lines_text !== '') {
            $lines = preg_split('/\r\n|\r|\n/', $combined_lines_text);
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '') continue;
                $parts = explode('::', $line, 2);
                $url_val = sanitize_image_url(trim($parts[0]), '');
                $custom_cap = isset($parts[1]) ? clean_plain_text(trim($parts[1]), 200) : '';
                if ($url_val !== '') {
                    $new_items[] = [
                        'path' => $url_val,
                        'caption' => $custom_cap !== '' ? $custom_cap : ($default_caption !== '' ? $default_caption : $name),
                    ];
                }
            }
        }

        if ($single_image_url !== '') {
            $exists_single = false;
            foreach ($new_items as $ni) {
                if ($ni['path'] === $single_image_url) {
                    $exists_single = true;
                    break;
                }
            }
            if (!$exists_single) {
                $new_items[] = [
                    'path' => $single_image_url,
                    'caption' => $default_caption !== '' ? $default_caption : $name,
                ];
            }
        }

        if ($error === '') {
            if (empty($name) || empty($service_category)) {
                $error = 'Nama perusahaan klien dan kategori solusi pekerjaan wajib diisi.';
            } else {
                try {
                    if ($action === 'add') {
                        $cover_url = !empty($new_items) ? $new_items[0]['path'] : null;
                        $stmt = $pdo->prepare("INSERT INTO clients (name, category, location, service_category, image_url, logo_url, website_url, pdf_page) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([
                            $name,
                            $category ?: 'Korporasi & Instansi',
                            $location ?: 'Palembang / Sumatera Selatan',
                            $service_category,
                            $cover_url,
                            $cover_url,
                            $website_url ?: null,
                            $pdf_page
                        ]);
                        $new_client_id = (int)$pdo->lastInsertId();
                        if ($new_client_id > 0 && !empty($new_items)) {
                            $stmt_img = $pdo->prepare("INSERT INTO client_images (client_id, image_path, caption, alt_text, sort_order, is_primary) VALUES (?, ?, ?, ?, ?, ?)");
                            foreach ($new_items as $idx => $im) {
                                $stmt_img->execute([
                                    $new_client_id,
                                    $im['path'],
                                    $im['caption'],
                                    $im['caption'],
                                    $idx + 1,
                                    $idx === 0 ? 1 : 0,
                                ]);
                            }
                        }
                        invalidate_live_preview_json('clients');
                        log_audit($pdo, 'Tambah Klien', "Menambahkan klien baru ($name) beserta " . count($new_items) . " foto.");
                        $msg = 'Data klien baru beserta ' . count($new_items) . ' foto berhasil ditambahkan!';
                    } else {
                        $stmt = $pdo->prepare("UPDATE clients SET name = ?, category = ?, location = ?, service_category = ?, website_url = ?, pdf_page = ? WHERE id = ?");
                        $stmt->execute([
                            $name,
                            $category ?: 'Korporasi & Instansi',
                            $location ?: 'Palembang / Sumatera Selatan',
                            $service_category,
                            $website_url ?: null,
                            $pdf_page,
                            $id
                        ]);

                        if (!empty($_POST['remove_image'])) {
                            $pdo->prepare("DELETE FROM client_images WHERE client_id = ?")->execute([$id]);
                            $pdo->prepare("UPDATE clients SET image_url = NULL, logo_url = NULL WHERE id = ?")->execute([$id]);
                        }

                        if (!empty($new_items)) {
                            if ($make_first_primary) {
                                $pdo->prepare("UPDATE client_images SET is_primary = 0 WHERE client_id = ?")->execute([$id]);
                            }
                            $stmt_max = $pdo->prepare("SELECT COALESCE(MAX(sort_order), 0) FROM client_images WHERE client_id = ?");
                            $stmt_max->execute([$id]);
                            $base_sort = (int)$stmt_max->fetchColumn();

                            $stmt_cnt = $pdo->prepare("SELECT COUNT(*) FROM client_images WHERE client_id = ?");
                            $stmt_cnt->execute([$id]);
                            $existing_count = (int)$stmt_cnt->fetchColumn();

                            $stmt_img = $pdo->prepare("INSERT INTO client_images (client_id, image_path, caption, alt_text, sort_order, is_primary) VALUES (?, ?, ?, ?, ?, ?)");
                            foreach ($new_items as $idx => $im) {
                                $is_prim = (($make_first_primary || $existing_count === 0) && $idx === 0) ? 1 : 0;
                                $stmt_img->execute([
                                    $id,
                                    $im['path'],
                                    $im['caption'],
                                    $im['caption'],
                                    $base_sort + $idx + 1,
                                    $is_prim,
                                ]);
                            }
                        }

                        sync_client_primary_image_columns($pdo, $id);
                        invalidate_live_preview_json('clients');
                        log_audit($pdo, 'Edit Klien', "Memperbarui data klien ID $id: $name (+" . count($new_items) . " foto)");
                        $msg = 'Data klien berhasil diperbarui' . (!empty($new_items) ? (' (+' . count($new_items) . ' foto baru ditambahkan)') : '') . '!';
                        $edit_id = $id;
                    }
                } catch (Exception $e) {
                    error_log('[KGS Clients Save Error] ' . $e->getMessage());
                    $error = 'Gagal menyimpan data klien. Silakan periksa kembali input Anda.';
                }
            }
        }
    } elseif ($action === 'set_primary_client_image') {
        $client_id = (int)($_POST['client_id'] ?? 0);
        $image_id = (int)($_POST['image_id'] ?? 0);
        if ($client_id > 0 && $image_id > 0) {
            $pdo->prepare("UPDATE client_images SET is_primary = 0 WHERE client_id = ?")->execute([$client_id]);
            $pdo->prepare("UPDATE client_images SET is_primary = 1 WHERE id = ? AND client_id = ?")->execute([$image_id, $client_id]);
            sync_client_primary_image_columns($pdo, $client_id);
            invalidate_live_preview_json('clients');
            $msg = 'Foto utama / logo klien berhasil diperbarui.';
            $edit_id = $client_id;
        }
    } elseif ($action === 'update_client_image') {
        $client_id = (int)($_POST['client_id'] ?? 0);
        $image_id = (int)($_POST['image_id'] ?? 0);
        $caption = clean_plain_text((string)($_POST['caption'] ?? ''), 200);
        if ($client_id > 0 && $image_id > 0) {
            $pdo->prepare("UPDATE client_images SET caption = ?, alt_text = ? WHERE id = ? AND client_id = ?")->execute([$caption, $caption, $image_id, $client_id]);
            invalidate_live_preview_json('clients');
            $msg = 'Keterangan foto klien diperbarui.';
            $edit_id = $client_id;
        }
    } elseif ($action === 'delete_client_image') {
        $client_id = (int)($_POST['client_id'] ?? 0);
        $image_id = (int)($_POST['image_id'] ?? 0);
        if ($client_id > 0 && $image_id > 0) {
            $pdo->prepare("DELETE FROM client_images WHERE id = ? AND client_id = ?")->execute([$image_id, $client_id]);
            sync_client_primary_image_columns($pdo, $client_id);
            invalidate_live_preview_json('clients');
            $msg = 'Foto klien berhasil dihapus dari galeri.';
            $edit_id = $client_id;
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare("DELETE FROM client_images WHERE client_id = ?")->execute([$id]);
            $stmt = $pdo->prepare("DELETE FROM clients WHERE id = ?");
            $stmt->execute([$id]);
            invalidate_live_preview_json('clients');
            log_audit($pdo, 'Hapus Klien', "Menghapus data klien ID: $id");
            $msg = 'Data klien berhasil dihapus.';
        }
    }
}

if ($edit_id > 0) {
    $stmt_edit = $pdo->prepare("SELECT * FROM clients WHERE id = ?");
    $stmt_edit->execute([$edit_id]);
    $edit_data = $stmt_edit->fetch();
    if ($edit_data) {
        $edit_data['images'] = get_client_images($pdo, (int)$edit_data['id'], $edit_data['image_url'] ?: ($edit_data['logo_url'] ?? ''), (string)$edit_data['name']);
    }
}

$clients = $pdo->query("SELECT * FROM clients ORDER BY id DESC")->fetchAll();
?>

<div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
    <div>
        <span class="text-[11px] font-bold uppercase tracking-wider text-blue-600">Manajemen Rekam Jejak B2B</span>
        <h1 class="text-xl font-extrabold text-slate-900">Daftar Klien &amp; Dokumentasi Mitra (<?= count($clients) ?> Entitas)</h1>
        <p class="text-xs text-slate-500">Kelola daftar klien korporasi, BUMN, rumah sakit, perbankan, instansi pemerintah, beserta galeri banyak foto/logo klien.</p>
    </div>
    <a href="../klien.php" target="_blank" class="px-4 py-2.5 bg-slate-900 text-white text-xs font-bold rounded-xl hover:bg-slate-800 transition shadow-xs">
        Lihat Halaman Klien Publik &nearr;
    </a>
</div>

<?php if (!empty($msg)): ?>
<div class="bg-emerald-50 border border-emerald-300 text-emerald-800 text-xs p-3.5 rounded-xl font-bold">
    ✓ <?= e($msg) ?>
</div>
<?php endif; ?>

<?php if (!empty($error)): ?>
<div class="bg-rose-50 border border-rose-300 text-rose-800 text-xs p-3.5 rounded-xl font-bold">
    ✕ <?= e($error) ?>
</div>
<?php endif; ?>

<!-- Form Tambah / Edit Klien (Mendukung 3 Alternatif Upload Banyak Foto & Galeri) -->
<div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-xs space-y-5">
    <div class="flex items-center justify-between pb-3 border-b border-slate-200">
        <div>
            <h2 class="text-sm font-extrabold text-slate-900">
                <?= $edit_data ? 'Edit Data & Galeri Foto Klien: ' . e($edit_data['name']) : 'Tambah Klien Korporasi / Instansi Baru + Banyak Foto' ?>
            </h2>
            <p class="text-[11px] text-slate-500">Unggah logo instansi serta banyak foto dokumentasi proyek klien sekaligus dengan konversi otomatis ke WebP.</p>
        </div>
        <?php if ($edit_data): ?>
            <a href="klien.php" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg text-xs">Batal Edit</a>
        <?php endif; ?>
    </div>

    <form method="POST" enctype="multipart/form-data" class="space-y-4 text-xs">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $edit_data ? 'edit' : 'add' ?>">
        <?php if ($edit_data): ?>
            <input type="hidden" name="id" value="<?= (int)$edit_data['id'] ?>">
        <?php endif; ?>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Nama Perusahaan / Instansi Klien *</label>
                <input type="text" name="name" required value="<?= e($edit_data['name'] ?? '') ?>" placeholder="Contoh: PT. Bukit Asam / RSUD" class="w-full border border-slate-300 rounded-xl p-2.5 font-semibold">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Bidang Industri / Sektor</label>
                <input type="text" name="category" value="<?= e($edit_data['category'] ?? '') ?>" placeholder="Contoh: BUMN / Perbankan / Rumah Sakit" class="w-full border border-slate-300 rounded-xl p-2.5">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Solusi Pekerjaan KGS *</label>
                <input type="text" name="service_category" required value="<?= e($edit_data['service_category'] ?? '') ?>" placeholder="Contoh: Dedicated Internet / PABX / Tower / CCTV" class="w-full border border-slate-300 rounded-xl p-2.5">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Lokasi / Wilayah Operasional</label>
                <input type="text" name="location" value="<?= e($edit_data['location'] ?? '') ?>" placeholder="Contoh: Palembang, Sumatera Selatan" class="w-full border border-slate-300 rounded-xl p-2.5">
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
            <div>
                <label class="block font-bold text-slate-700 mb-1">Link Website Klien / Referensi (Opsional)</label>
                <input type="text" name="website_url" value="<?= e($edit_data['website_url'] ?? '') ?>" placeholder="https://..." class="w-full border border-slate-300 rounded-xl p-2.5 font-mono text-[11px]">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Caption Default untuk Foto Baru (Opsional)</label>
                <input type="text" name="default_caption" placeholder="Contoh: Logo & Dokumentasi Instalasi Site" class="w-full border border-slate-300 rounded-xl p-2.5">
            </div>
        </div>

        <!-- 3 Alternatif Menambahkan Banyak Foto Klien -->
        <div class="p-4 rounded-2xl bg-gradient-to-br from-blue-50 via-indigo-50/50 to-slate-50 border-2 border-blue-200 space-y-3.5">
            <div class="flex items-center justify-between">
                <div class="font-extrabold text-blue-950 text-xs">
                    🖼️ 3 Alternatif Menambahkan Banyak Foto / Logo Klien Sekaligus
                </div>
                <span class="px-2 py-0.5 rounded-full bg-blue-600 text-white text-[10px] font-bold">Auto-WebP</span>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3.5">
                <div class="p-3 bg-white rounded-xl border border-blue-200 space-y-2">
                    <label class="block font-bold text-slate-800 text-[11px]">Alternatif 1: Pilih Banyak File Sekaligus atau Upload 1 Folder Penuh (Auto-WebP)</label>
                    <input type="file" id="clientMultiFileInput" name="client_images[]" multiple accept=".jpg,.jpeg,.png,.webp,.gif" onchange="window.compressAndPreviewClientFiles && window.compressAndPreviewClientFiles(this)" class="w-full border border-slate-300 rounded-lg p-1.5 bg-white text-xs">
                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <label class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold text-[11px] cursor-pointer inline-flex items-center gap-1.5">
                            <span>📁 Upload 1 Folder Foto</span>
                            <input type="file" multiple webkitdirectory directory accept="image/*" onchange="window.mergeFolderToClientFiles && window.mergeFolderToClientFiles(this)" class="hidden">
                        </label>
                        <span id="clientCompressStatus" class="text-[11px] text-emerald-700 font-bold"></span>
                    </div>
                    <div id="clientFilesPreviewGrid" class="hidden grid grid-cols-4 gap-2 pt-2"></div>
                </div>

                <div class="p-3 bg-white rounded-xl border border-emerald-200 space-y-2">
                    <label class="block font-bold text-slate-800 text-[11px]">Alternatif 2 &amp; 3: Pustaka Media Multi-Select atau Tempel Banyak URL / Google Drive</label>
                    <textarea id="clientUrlsTextarea" name="image_urls_text" rows="3" placeholder="https://drive.google.com/file/d/1A2B3C.../view?usp=sharing :: Logo Perusahaan&#10;uploads/media/klien-site.webp :: Dokumentasi Site" class="w-full border border-slate-300 rounded-lg p-2 bg-white font-mono text-[11px]"></textarea>
                    <p class="text-[10px] text-slate-500">Gunakan tombol <strong>🖼️ Pilih dari Media &amp; Upload Gambar</strong> di atas kotak ini untuk memilih banyak foto dari Pustaka Media, atau tempel URL (1 baris = 1 foto).</p>
                </div>
            </div>

            <?php if ($edit_data): ?>
                <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <label class="inline-flex items-center gap-2 text-slate-700 font-semibold cursor-pointer">
                        <input type="checkbox" name="make_first_primary" value="1" class="rounded border-slate-300">
                        <span>Jadikan foto baru pertama sebagai Logo / Foto Utama Klien</span>
                    </label>
                    <label class="inline-flex items-center gap-1.5 text-[11px] text-rose-600 font-semibold cursor-pointer">
                        <input type="checkbox" name="remove_image" value="1">
                        <span>Kosongkan seluruh galeri lama sebelum menambah baru</span>
                    </label>
                </div>
            <?php endif; ?>
        </div>

        <div class="flex justify-end gap-2 pt-2">
            <?php if ($edit_data): ?>
                <a href="klien.php" class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl">Batal</a>
            <?php endif; ?>
            <button type="submit" class="px-6 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl shadow-xs cursor-pointer">
                <?= $edit_data ? 'Simpan Perubahan & Tambah Foto Klien' : '+ Tambah Klien & Upload Banyak Foto' ?>
            </button>
        </div>
    </form>

    <?php if ($edit_data && !empty($edit_data['images'])): ?>
        <div id="galeri-klien" class="pt-5 border-t border-slate-200 space-y-3">
            <div class="flex items-center justify-between">
                <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-800">
                    🖼️ Galeri Foto &amp; Logo Tersimpan untuk "<?= e($edit_data['name']) ?>" (<?= count($edit_data['images']) ?> Foto)
                </h3>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                <?php foreach ($edit_data['images'] as $idx => $im):
                    $im_src = resolve_image_src((string)($im['image_path'] ?? ''), true);
                ?>
                    <div class="border border-slate-200 rounded-xl p-2.5 bg-slate-50 flex flex-col justify-between gap-2 text-xs">
                        <div class="relative aspect-16/10 rounded-lg overflow-hidden bg-white border border-slate-200">
                            <img src="<?= e($im_src) ?>" alt="" onerror="if(this.src.indexOf('googleusercontent.com/d/')!==-1){var id=this.src.split('/d/')[1].split('=')[0];this.src='https://drive.google.com/thumbnail?id='+id+'&sz=w800';}" class="w-full h-full object-contain p-1">
                            <span class="absolute top-1 left-1 px-1.5 py-0.5 rounded bg-slate-900/80 text-white text-[10px] font-bold">#<?= $idx + 1 ?></span>
                            <?php if (!empty($im['is_primary'])): ?>
                                <span class="absolute bottom-1 left-1 px-1.5 py-0.5 rounded bg-emerald-600 text-white text-[9px] font-bold uppercase">Utama</span>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($im['id'])): ?>
                            <form method="POST" class="flex items-center gap-1">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_client_image">
                                <input type="hidden" name="client_id" value="<?= (int)$edit_data['id'] ?>">
                                <input type="hidden" name="image_id" value="<?= (int)$im['id'] ?>">
                                <input type="text" name="caption" value="<?= e($im['caption'] ?? '') ?>" placeholder="Keterangan foto..." class="flex-1 min-w-0 border border-slate-300 rounded px-2 py-1 text-[11px] bg-white">
                                <button type="submit" class="px-2 py-1 rounded bg-slate-800 text-white text-[10px] font-bold cursor-pointer">OK</button>
                            </form>
                            <div class="flex items-center justify-between gap-1 pt-1 border-t border-slate-200 text-[11px]">
                                <?php if (empty($im['is_primary'])): ?>
                                    <form method="POST" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="set_primary_client_image">
                                        <input type="hidden" name="client_id" value="<?= (int)$edit_data['id'] ?>">
                                        <input type="hidden" name="image_id" value="<?= (int)$im['id'] ?>">
                                        <button type="submit" class="text-blue-600 hover:underline font-bold cursor-pointer">★ Jadikan Utama</button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-emerald-700 font-bold">★ Cover Aktif</span>
                                <?php endif; ?>
                                <form method="POST" class="inline" onsubmit="return confirm('Hapus foto klien ini?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_client_image">
                                    <input type="hidden" name="client_id" value="<?= (int)$edit_data['id'] ?>">
                                    <input type="hidden" name="image_id" value="<?= (int)$im['id'] ?>">
                                    <button type="submit" class="text-rose-600 hover:underline font-bold cursor-pointer">Hapus</button>
                                </form>
                            </div>
                        <?php else: ?>
                            <div class="text-[10px] text-slate-500">Foto bawaan kolom klien (tambahkan foto baru untuk mengelola galeri).</div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Tabel Direktori Klien -->
<div class="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
    <div class="overflow-x-auto">
        <table class="w-full text-left text-xs text-slate-700">
            <thead class="bg-slate-50 border-b uppercase font-bold text-[10px] text-slate-500">
                <tr>
                    <th class="p-3.5">Foto / Galeri</th>
                    <th class="p-3.5">Nama Klien / Instansi</th>
                    <th class="p-3.5">Bidang Industri</th>
                    <th class="p-3.5">Solusi Pekerjaan KGS</th>
                    <th class="p-3.5">Lokasi</th>
                    <th class="p-3.5 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($clients as $c):
                    $c_fallback = trim((string)($c['image_url'] ?? ($c['logo_url'] ?? '')));
                    $c_images = function_exists('get_client_images')
                        ? get_client_images($pdo, (int)$c['id'], $c_fallback, (string)$c['name'])
                        : ($c_fallback !== '' ? [['image_path' => $c_fallback, 'caption' => $c['name']]] : []);
                    $c_cover_raw = !empty($c_images) ? $c_images[0]['image_path'] : $c_fallback;
                    $c_cover_src = $c_cover_raw !== '' ? resolve_image_src($c_cover_raw, true) : '';
                    $c_img_count = count($c_images);
                    $c_web = trim((string)($c['website_url'] ?? ''));
                    $initials = strtoupper(substr(preg_replace('/^(PT\.|CV\.|RS\.|RSUD|BANK)\s*/i', '', trim((string)$c['name'])), 0, 2));
                    if ($initials === '') $initials = 'KG';
                ?>
                <tr class="hover:bg-slate-50 transition">
                    <td class="p-3.5 w-36">
                        <?php if ($c_cover_src !== ''): ?>
                            <div class="space-y-1.5">
                                <div class="relative inline-block">
                                    <img src="<?= e($c_cover_src) ?>" alt="<?= e($c['name']) ?>" onerror="if(this.src.indexOf('googleusercontent.com/d/')!==-1){var id=this.src.split('/d/')[1].split('=')[0];this.src='https://drive.google.com/thumbnail?id='+id+'&sz=w600';}" class="w-16 h-11 object-contain rounded-lg bg-white border border-slate-200 p-1 shadow-2xs">
                                    <?php if ($c_img_count > 1): ?>
                                        <span class="absolute -top-1.5 -right-1.5 px-1.5 py-0.2 rounded-full bg-blue-600 text-white text-[9px] font-extrabold border border-white">
                                            <?= $c_img_count ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($c_img_count > 1): ?>
                                    <div class="flex items-center gap-1">
                                        <?php foreach (array_slice($c_images, 0, 4) as $th):
                                            $th_src = resolve_image_src((string)$th['image_path'], true);
                                        ?>
                                            <a href="klien.php?edit_id=<?= (int)$c['id'] ?>#galeri-klien">
                                                <img src="<?= e($th_src) ?>" alt="" onerror="if(this.src.indexOf('googleusercontent.com/d/')!==-1){var id=this.src.split('/d/')[1].split('=')[0];this.src='https://drive.google.com/thumbnail?id='+id+'&sz=w300';}" class="w-6 h-6 rounded object-cover border border-slate-200 bg-white">
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="w-12 h-10 rounded-lg bg-slate-100 border border-slate-200 text-slate-600 font-extrabold text-[11px] flex items-center justify-center">
                                <?= e($initials) ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td class="p-3.5">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="font-bold text-slate-900"><?= e($c['name']) ?></span>
                            <?php if ($c_img_count > 0): ?>
                                <a href="klien.php?edit_id=<?= (int)$c['id'] ?>#galeri-klien" class="px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-bold">
                                    🖼️ <?= $c_img_count ?> Foto
                                </a>
                            <?php endif; ?>
                        </div>
                        <?php if ($c_web !== ''): ?>
                            <a href="<?= e(sanitize_nav_url($c_web)) ?>" target="_blank" rel="noopener noreferrer" class="text-[10px] text-blue-600 hover:underline font-mono"><?= e($c_web) ?> &nearr;</a>
                        <?php endif; ?>
                    </td>
                    <td class="p-3.5">
                        <span class="px-2.5 py-1 rounded-md bg-slate-100 text-slate-700 font-semibold text-[11px]"><?= e($c['category'] ?: 'Korporasi & Instansi') ?></span>
                    </td>
                    <td class="p-3.5 font-semibold text-blue-700"><?= e($c['service_category']) ?></td>
                    <td class="p-3.5 text-slate-500"><?= e($c['location'] ?: 'Sumatera Selatan') ?></td>
                    <td class="p-3.5 text-right whitespace-nowrap space-x-1.5">
                        <a href="klien.php?edit_id=<?= (int)$c['id'] ?>" class="px-3 py-1.5 bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 rounded-lg font-bold text-[11px]">
                            Edit / Galeri
                        </a>
                        <form method="POST" onsubmit="return confirm('Hapus data klien ini?');" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                            <button type="submit" class="px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg font-bold text-[11px] cursor-pointer">
                                Hapus
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
(function() {
    var accumulatedFiles = [];
    var isInternalSync = false;

    function isImg(f) {
        if (!f) return false;
        if (f.type && f.type.indexOf('image/') === 0) return true;
        return /\.(jpe?g|png|webp|gif|bmp|avif)$/i.test(f.name || '');
    }

    function compressToWebP(file) {
        return new Promise(function(resolve) {
            if (!isImg(file) || /\.gif$/i.test(file.name)) { resolve(file); return; }
            var reader = new FileReader();
            reader.onerror = function() { resolve(file); };
            reader.onload = function(ev) {
                var img = new Image();
                img.onerror = function() { resolve(file); };
                img.onload = function() {
                    var maxW = 1600;
                    var w = img.naturalWidth || img.width;
                    var h = img.naturalHeight || img.height;
                    if (w > maxW && w > 0) {
                        h = Math.round((h * maxW) / w);
                        w = maxW;
                    }
                    var canvas = document.createElement('canvas');
                    canvas.width = Math.max(1, w);
                    canvas.height = Math.max(1, h);
                    var ctx = canvas.getContext('2d');
                    if (!ctx) { resolve(file); return; }
                    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                    canvas.toBlob(function(blob) {
                        if (!blob) { resolve(file); return; }
                        var base = (file.name || 'klien-foto').replace(/\.[^/.]+$/, '');
                        try {
                            resolve(new File([blob], base + '.webp', { type: 'image/webp', lastModified: Date.now() }));
                        } catch (e) {
                            resolve(file);
                        }
                    }, 'image/webp', 0.86);
                };
                img.src = ev.target.result;
            };
            reader.readAsDataURL(file);
        });
    }

    function syncPreview(files) {
        var inputEl = document.getElementById('clientMultiFileInput');
        var statusEl = document.getElementById('clientCompressStatus');
        var gridEl = document.getElementById('clientFilesPreviewGrid');
        if (inputEl) {
            try {
                var dt = new DataTransfer();
                files.forEach(function(f) { dt.items.add(f); });
                isInternalSync = true;
                inputEl.files = dt.files;
                isInternalSync = false;
            } catch (e) {
                isInternalSync = false;
            }
        }
        if (statusEl) {
            statusEl.textContent = files.length > 0 ? ('✓ ' + files.length + ' foto siap diunggah (Auto-WebP)') : '';
        }
        if (gridEl) {
            gridEl.innerHTML = '';
            if (!files.length) {
                gridEl.classList.add('hidden');
                return;
            }
            gridEl.classList.remove('hidden');
            files.slice(0, 8).forEach(function(f) {
                var box = document.createElement('div');
                box.className = 'aspect-square rounded-lg overflow-hidden border border-slate-200 bg-slate-100';
                var img = document.createElement('img');
                img.className = 'w-full h-full object-cover';
                var reader = new FileReader();
                reader.onload = function(ev) { img.src = ev.target.result; };
                reader.readAsDataURL(f);
                box.appendChild(img);
                gridEl.appendChild(box);
            });
        }
    }

    window.compressAndPreviewClientFiles = function(inputEl) {
        if (isInternalSync || !inputEl || !inputEl.files || !inputEl.files.length) return;
        var statusEl = document.getElementById('clientCompressStatus');
        var raw = Array.prototype.slice.call(inputEl.files).filter(isImg);
        if (statusEl) statusEl.textContent = '⏳ Mengompresi ' + raw.length + ' foto ke WebP...';
        Promise.all(raw.map(compressToWebP)).then(function(webpFiles) {
            accumulatedFiles = webpFiles;
            syncPreview(accumulatedFiles);
        });
    };

    window.mergeFolderToClientFiles = function(folderEl) {
        if (!folderEl || !folderEl.files || !folderEl.files.length) return;
        var statusEl = document.getElementById('clientCompressStatus');
        var raw = Array.prototype.slice.call(folderEl.files).filter(isImg);
        if (!raw.length) {
            if (statusEl) statusEl.textContent = '⚠️ Tidak ada gambar di folder tersebut.';
            return;
        }
        if (statusEl) statusEl.textContent = '⏳ Memproses ' + raw.length + ' foto folder ke WebP...';
        Promise.all(raw.map(compressToWebP)).then(function(webpFiles) {
            accumulatedFiles = accumulatedFiles.concat(webpFiles);
            syncPreview(accumulatedFiles);
            folderEl.value = '';
        });
    };
})();
</script>

<?php require_once __DIR__ . '/layout-footer.php'; ?>
