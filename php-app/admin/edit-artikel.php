<?php
$admin_page_title = 'Edit Artikel & Galeri Foto';
require_once __DIR__ . '/layout-header.php';
require_once __DIR__ . '/../includes/upload.php';

ensure_post_images_table($pdo);

function sync_post_featured_image(PDO $pdo, int $post_id): void {
    $stmt = $pdo->prepare("SELECT id, image_path FROM post_images WHERE post_id = ? ORDER BY is_primary DESC, sort_order ASC, id ASC LIMIT 1");
    $stmt->execute([$post_id]);
    $first = $stmt->fetch();
    $primary_path = $first ? (string)$first['image_path'] : null;
    if ($first) {
        $pdo->prepare("UPDATE post_images SET is_primary = 1 WHERE id = ?")->execute([(int)$first['id']]);
    }
    $pdo->prepare("UPDATE posts SET featured_image = ? WHERE id = ?")->execute([$primary_path, $post_id]);
}

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM posts WHERE id = ?");
$stmt->execute([$id]);
$post = $stmt->fetch();

if (!$post) {
    echo "<div class='bg-rose-50 border border-rose-200 text-rose-700 p-4 rounded-xl text-xs'>Artikel tidak ditemukan. <a href='blog.php' class='underline font-bold'>Kembali ke daftar</a></div>";
    require_once __DIR__ . '/layout-footer.php';
    exit;
}

$msg = '';
if (isset($_GET['msg']) && $_GET['msg'] === 'updated') {
    $msg = 'Perubahan artikel dan galeri foto berhasil disimpan!';
}
$error = '';
$categories = $pdo->query("SELECT * FROM blog_categories ORDER BY name ASC")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (!empty($_POST['_post_max_size_exceeded'])) {
        $error = (string)($_POST['_post_max_size_error_msg'] ?? 'Total ukuran berkas melebihi batas post_max_size PHP.');
    } else {
        $action = (string)($_POST['action'] ?? 'update_post');

        if ($action === 'set_primary_post_image') {
            $image_id = (int)($_POST['image_id'] ?? 0);
            if ($image_id > 0) {
                $pdo->prepare("UPDATE post_images SET is_primary = 0 WHERE post_id = ?")->execute([$id]);
                $pdo->prepare("UPDATE post_images SET is_primary = 1 WHERE id = ? AND post_id = ?")->execute([$image_id, $id]);
                sync_post_featured_image($pdo, $id);
                invalidate_live_preview_json('posts');
                $msg = 'Gambar sampul utama artikel berhasil diperbarui!';
            }
        } elseif ($action === 'update_post_image') {
            $image_id = (int)($_POST['image_id'] ?? 0);
            $caption = clean_plain_text(strip_tags($_POST['caption'] ?? ''), 220);
            if ($image_id > 0) {
                $pdo->prepare("UPDATE post_images SET caption = ?, alt_text = ? WHERE id = ? AND post_id = ?")->execute([$caption, $caption, $image_id, $id]);
                invalidate_live_preview_json('posts');
                $msg = 'Keterangan foto artikel berhasil diperbarui.';
            }
        } elseif ($action === 'delete_post_image') {
            $image_id = (int)($_POST['image_id'] ?? 0);
            if ($image_id > 0) {
                $pdo->prepare("DELETE FROM post_images WHERE id = ? AND post_id = ?")->execute([$image_id, $id]);
                sync_post_featured_image($pdo, $id);
                invalidate_live_preview_json('posts');
                $msg = 'Foto berhasil dihapus dari galeri artikel.';
            }
        } else {
            $title = clean_plain_text(strip_tags($_POST['title'] ?? ''), 255);
            $category_id = (int)($_POST['category_id'] ?? 0);
            $summary = clean_plain_text(strip_tags($_POST['summary'] ?? ''), 1000);
            $content = sanitize_rich_html($_POST['content'] ?? '');
            $labels = clean_plain_text(strip_tags($_POST['labels'] ?? ''), 255);
            $alt_image = clean_plain_text(strip_tags($_POST['alt_image'] ?? ''), 255);
            $default_caption = clean_plain_text(strip_tags($_POST['default_caption'] ?? ''), 220);
            $make_first_primary = !empty($_POST['make_first_primary']);
            $author = clean_plain_text(strip_tags($_POST['author'] ?? 'Tim Teknis PT. KGS'), 100);
            $status = ($_POST['status'] ?? 'published') === 'published' ? 'published' : 'draft';
            $is_featured = isset($_POST['is_featured']) ? 1 : 0;
            $meta_title = clean_plain_text(strip_tags($_POST['meta_title'] ?? ''), 255);
            $meta_description = clean_plain_text(strip_tags($_POST['meta_description'] ?? ''), 500);

            if (empty($title) || empty($summary) || empty($content) || $category_id === 0) {
                $error = 'Judul, kategori, ringkasan, dan isi artikel wajib diisi.';
            } else {
                try {
                    $new_items = [];

                    // Alternatif 1: Multi-file / Folder upload (post_images[])
                    if (!empty($_FILES['post_images']['name'])) {
                        $multi_res = handle_multi_image_upload('post_images', 'uploads/blog', $pdo, true);
                        foreach ($multi_res['uploaded'] as $idx => $up_path) {
                            $cap = $default_caption !== ''
                                ? (count($multi_res['uploaded']) > 1 ? $default_caption . ' (' . ($idx + 1) . ')' : $default_caption)
                                : ($title . ' — Foto ' . ($idx + 1));
                            $new_items[] = [
                                'path' => $up_path,
                                'caption' => $cap,
                            ];
                        }
                        if (!empty($multi_res['errors']) && empty($multi_res['uploaded'])) {
                            $first_err = (string)$multi_res['errors'][0];
                            if ($first_err !== 'Tidak ada berkas yang dikirim.') {
                                throw new RuntimeException($first_err);
                            }
                        }
                    }

                    // Kompatibilitas input tunggal jika masih dikirim
                    if (!empty($_FILES['featured_image_file']['name'])) {
                        $single_up = handle_image_upload('featured_image_file', 'uploads/blog', $pdo, true);
                        if (is_string($single_up) && $single_up !== '') {
                            $new_items[] = [
                                'path' => $single_up,
                                'caption' => $default_caption !== '' ? $default_caption : $title,
                            ];
                        }
                    }

                    // Alternatif 2 & 3: Pustaka Media Multi-Select & Multi-URL / Google Drive
                    $media_picked_raw = trim((string)($_POST['post_images_from_media'] ?? ''));
                    $urls_raw = trim((string)($_POST['image_urls_text'] ?? ''));
                    $combined_lines = trim($media_picked_raw . "\n" . $urls_raw);
                    if ($combined_lines !== '') {
                        $lines = preg_split('/\r\n|\r|\n/', $combined_lines) ?: [];
                        foreach ($lines as $line) {
                            $line = trim($line);
                            if ($line === '') {
                                continue;
                            }
                            $parts = explode('::', $line, 2);
                            $clean_u = sanitize_image_url(trim($parts[0]), '');
                            $custom_cap = isset($parts[1]) ? clean_plain_text(trim($parts[1]), 220) : '';
                            if ($clean_u !== '') {
                                $exists = false;
                                foreach ($new_items as $ni) {
                                    if ($ni['path'] === $clean_u) {
                                        $exists = true;
                                        break;
                                    }
                                }
                                if (!$exists) {
                                    $new_items[] = [
                                        'path' => $clean_u,
                                        'caption' => $custom_cap !== '' ? $custom_cap : ($default_caption !== '' ? $default_caption : $title),
                                    ];
                                }
                            }
                        }
                    }

                    $stmt_update = $pdo->prepare("UPDATE posts SET category_id = ?, title = ?, summary = ?, content = ?, alt_image = ?, labels = ?, author = ?, is_featured = ?, status = ?, meta_title = ?, meta_description = ? WHERE id = ?");
                    $stmt_update->execute([
                        $category_id,
                        $title,
                        $summary,
                        $content,
                        $alt_image ?: $title,
                        $labels,
                        $author,
                        $is_featured,
                        $status,
                        $meta_title ?: $title,
                        $meta_description ?: $summary,
                        $id
                    ]);

                    if (!empty($_POST['remove_image'])) {
                        $pdo->prepare("DELETE FROM post_images WHERE post_id = ?")->execute([$id]);
                        $pdo->prepare("UPDATE posts SET featured_image = NULL WHERE id = ?")->execute([$id]);
                    } elseif (!empty($post['featured_image'])) {
                        $stmt_chk_old = $pdo->prepare("SELECT COUNT(*) FROM post_images WHERE post_id = ?");
                        $stmt_chk_old->execute([$id]);
                        if ((int)$stmt_chk_old->fetchColumn() === 0) {
                            $old_clean = sanitize_image_url((string)$post['featured_image'], '');
                            if ($old_clean !== '') {
                                $pdo->prepare("INSERT INTO post_images (post_id, image_path, caption, alt_text, sort_order, is_primary) VALUES (?, ?, ?, ?, 1, 1)")
                                    ->execute([$id, $old_clean, $title, $alt_image ?: $title]);
                            }
                        }
                    }

                    if (!empty($new_items)) {
                        if ($make_first_primary) {
                            $pdo->prepare("UPDATE post_images SET is_primary = 0 WHERE post_id = ?")->execute([$id]);
                        }
                        $stmt_max = $pdo->prepare("SELECT COALESCE(MAX(sort_order), 0) FROM post_images WHERE post_id = ?");
                        $stmt_max->execute([$id]);
                        $base_sort = (int)$stmt_max->fetchColumn();

                        $stmt_cnt = $pdo->prepare("SELECT COUNT(*) FROM post_images WHERE post_id = ?");
                        $stmt_cnt->execute([$id]);
                        $existing_cnt = (int)$stmt_cnt->fetchColumn();

                        $stmt_pi = $pdo->prepare("INSERT INTO post_images (post_id, image_path, caption, alt_text, sort_order, is_primary) VALUES (?, ?, ?, ?, ?, ?)");
                        foreach ($new_items as $idx => $im) {
                            $is_prim = (($make_first_primary || $existing_cnt === 0) && $idx === 0) ? 1 : 0;
                            $stmt_pi->execute([
                                $id,
                                $im['path'],
                                $im['caption'],
                                $alt_image ?: $im['caption'],
                                $base_sort + $idx + 1,
                                $is_prim,
                            ]);
                        }
                    }

                    sync_post_featured_image($pdo, $id);
                    invalidate_live_preview_json('posts');
                    log_audit($pdo, 'Edit Artikel', "Memperbarui artikel ID $id: $title (+" . count($new_items) . " foto)");

                    if (!empty($_POST['stay_on_page'])) {
                        header("Location: edit-artikel.php?id={$id}&msg=updated");
                        exit;
                    }
                    header("Location: blog.php?msg=updated");
                    exit;
                } catch (Exception $e) {
                    $error = $e->getMessage();
                }
            }
        }
    }

    $stmt->execute([$id]);
    $post = $stmt->fetch() ?: $post;
}

$post_images = get_post_images($pdo, $id, $post['featured_image'] ?? '', (string)$post['title']);
?>

<div class="max-w-5xl mx-auto space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b pb-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Edit Artikel: <?= e($post['title']) ?></h1>
            <p class="text-xs text-slate-500">Perbarui konten artikel, kelola banyak foto galeri (Auto-WebP), label topik, dan optimasi SEO.</p>
        </div>
        <div class="flex items-center gap-2">
            <a href="../detail-blog.php?slug=<?= e($post['slug']) ?>" target="_blank" class="px-3 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-bold">
                👁️ Lihat Artikel Publik
            </a>
            <a href="blog.php" class="text-xs text-slate-500 hover:text-slate-800 font-semibold">&larr; Kembali ke Daftar</a>
        </div>
    </div>

    <?php if (!empty($msg)): ?>
        <div class="bg-emerald-50 border border-emerald-300 text-emerald-800 text-xs p-3.5 rounded-xl font-bold">
            ✓ <?= e($msg) ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($error)): ?>
        <div class="bg-rose-50 border border-rose-200 text-rose-700 text-xs p-3.5 rounded-xl font-medium">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-5 text-xs">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update_post">

        <div class="space-y-1">
            <label class="block font-bold text-slate-700">Judul Artikel *</label>
            <input type="text" name="title" value="<?= e($post['title']) ?>" required class="w-full text-sm font-semibold p-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500">
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block font-semibold mb-1">Kategori Artikel *</label>
                <select name="category_id" required class="w-full border border-slate-300 rounded-lg p-2.5 bg-white">
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>" <?= $post['category_id'] == $cat['id'] ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block font-semibold mb-1">Penulis (Author)</label>
                <input type="text" name="author" value="<?= e($post['author']) ?>" class="w-full border border-slate-300 rounded-lg p-2.5">
            </div>
            <div>
                <label class="block font-semibold mb-1">Status Publikasi</label>
                <select name="status" class="w-full border border-slate-300 rounded-lg p-2.5 bg-white">
                    <option value="published" <?= $post['status'] === 'published' ? 'selected' : '' ?>>Terbitkan (Published)</option>
                    <option value="draft" <?= $post['status'] === 'draft' ? 'selected' : '' ?>>Simpan Sebagai Draft</option>
                </select>
            </div>
        </div>

        <!-- 3 Alternatif Tambah Banyak Foto Artikel -->
        <div class="p-4 rounded-2xl bg-gradient-to-br from-blue-50 via-indigo-50/50 to-slate-50 border-2 border-blue-200 space-y-3.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="font-extrabold text-blue-950 text-xs">
                    🖼️ 3 Alternatif Menambahkan Banyak Foto Dokumentasi ke Artikel Ini
                </div>
                <span class="px-2 py-0.5 rounded-full bg-blue-600 text-white text-[10px] font-bold">Auto-WebP</span>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div class="p-3.5 bg-white rounded-xl border border-blue-200 space-y-2">
                    <label class="block font-bold text-slate-800 text-[11px]">Alternatif 1: Pilih Banyak File Sekaligus atau Upload 1 Folder Penuh (Auto-WebP)</label>
                    <input type="file" id="postMultiFileInput" name="post_images[]" multiple accept=".jpg,.jpeg,.png,.webp,.gif" onchange="window.compressAndPreviewPostFiles && window.compressAndPreviewPostFiles(this)" class="w-full border border-slate-300 rounded-lg p-1.5 bg-white text-xs">
                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <label class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold text-[11px] cursor-pointer inline-flex items-center gap-1.5">
                            <span>📁 Upload 1 Folder Foto</span>
                            <input type="file" multiple webkitdirectory directory accept="image/*" data-kgs-media-enhanced="1" onchange="window.mergeFolderToPostFiles && window.mergeFolderToPostFiles(this)" class="hidden">
                        </label>
                        <span id="postCompressStatus" class="text-[11px] text-emerald-700 font-bold"></span>
                    </div>
                    <div id="postFilesPreviewGrid" class="hidden grid grid-cols-4 gap-2 pt-2"></div>
                </div>

                <div class="p-3.5 bg-white rounded-xl border border-emerald-200 space-y-2">
                    <label class="block font-bold text-slate-800 text-[11px]">Alternatif 2 &amp; 3: Pustaka Media Multi-Select atau Tempel Banyak URL / Google Drive</label>
                    <textarea id="postUrlsTextarea" name="image_urls_text" rows="3" placeholder="https://drive.google.com/file/d/1A2B3C.../view?usp=sharing :: Foto Lapangan&#10;uploads/media/artikel-fo.webp :: Dokumentasi Instalasi" class="w-full border border-slate-300 rounded-lg p-2 bg-white font-mono text-[11px]"></textarea>
                    <p class="text-[10px] text-slate-500">Gunakan tombol <strong>🖼️ Pilih dari Media &amp; Upload Gambar</strong> di panel kiri untuk memilih banyak foto dari Pustaka Media, atau tempel URL (1 baris = 1 foto).</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Caption Default Foto Baru</label>
                    <input type="text" name="default_caption" placeholder="Opsional: Keterangan gambar baru" class="w-full border border-slate-300 rounded-lg p-2 bg-white">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Teks Alternatif (Alt Image SEO)</label>
                    <input type="text" name="alt_image" value="<?= e($post['alt_image'] ?? '') ?>" placeholder="Teks alternatif (Alt Image SEO)" class="w-full border border-slate-300 rounded-lg p-2 bg-white">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Label / Tag Topik (Pisahkan koma)</label>
                    <input type="text" name="labels" value="<?= e($post['labels'] ?? '') ?>" placeholder="Contoh: Fiber Optik, Grounding, CCTV" class="w-full border border-slate-300 rounded-lg p-2 bg-white">
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                <label class="inline-flex items-center gap-2 text-slate-700 font-semibold cursor-pointer">
                    <input type="checkbox" name="make_first_primary" value="1" class="rounded border-slate-300">
                    <span>Jadikan foto baru pertama sebagai Sampul Utama Artikel</span>
                </label>
                <label class="inline-flex items-center gap-1.5 text-[11px] text-rose-600 font-semibold cursor-pointer">
                    <input type="checkbox" name="remove_image" value="1">
                    <span>Kosongkan seluruh galeri lama sebelum menambah baru</span>
                </label>
            </div>
        </div>

        <div>
            <label class="block font-semibold mb-1">Ringkasan Artikel (Excerpt) *</label>
            <textarea name="summary" rows="3" required class="w-full border border-slate-300 rounded-lg p-3"><?= e($post['summary']) ?></textarea>
        </div>

        <div>
            <label class="block font-semibold mb-1">Konten Lengkap Artikel (Format HTML didukung) *</label>
            <textarea name="content" rows="14" required class="w-full border border-slate-300 rounded-lg p-3 font-mono text-xs leading-relaxed"><?= e($post['content']) ?></textarea>
        </div>

        <!-- SEO Metadata Card -->
        <div class="bg-slate-50 p-4 rounded-xl border border-slate-200 space-y-3">
            <div class="font-bold text-slate-800 text-xs">Optimasi Mesin Pencari (SEO)</div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-slate-600 mb-1">Custom Meta Title</label>
                    <input type="text" name="meta_title" value="<?= e($post['meta_title']) ?>" class="w-full border border-slate-300 rounded-lg p-2 bg-white">
                </div>
                <div>
                    <label class="block text-slate-600 mb-1">Custom Meta Description</label>
                    <input type="text" name="meta_description" value="<?= e($post['meta_description']) ?>" class="w-full border border-slate-300 rounded-lg p-2 bg-white">
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t">
            <label class="inline-flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="is_featured" value="1" <?= $post['is_featured'] ? 'checked' : '' ?> class="rounded text-blue-600">
                <span class="font-semibold text-slate-800">Tandai sebagai Artikel Unggulan (Featured Post)</span>
            </label>

            <div class="flex flex-wrap gap-2.5">
                <a href="blog.php" class="px-4 py-2 border border-slate-300 rounded-xl text-slate-700 font-semibold hover:bg-slate-50">Batal</a>
                <button type="submit" name="stay_on_page" value="1" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-white font-bold rounded-xl shadow-xs cursor-pointer">
                    Simpan &amp; Kelola Galeri
                </button>
                <button type="submit" class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl shadow-xs cursor-pointer">
                    Simpan Perubahan
                </button>
            </div>
        </div>
    </form>

    <!-- Galeri Foto Artikel Tersimpan (`post_images`) -->
    <div id="galeri-artikel" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-4">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <div>
                <h2 class="text-sm font-extrabold uppercase tracking-wider text-slate-900">
                    🖼️ Galeri Foto Artikel Ini (<?= count($post_images) ?> Foto)
                </h2>
                <p class="text-xs text-slate-500">Edit keterangan caption, tetapkan foto utama sebagai sampul artikel, atau hapus foto tertentu.</p>
            </div>
        </div>

        <?php if (empty($post_images)): ?>
            <div class="p-8 text-center border-2 border-dashed border-slate-200 rounded-2xl text-slate-400 text-xs">
                Belum ada foto untuk artikel ini. Gunakan kotak <strong>3 Alternatif Menambahkan Banyak Foto</strong> di atas untuk mengunggah banyak foto, memilih dari Pustaka Media, atau menempelkan link Google Drive.
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                <?php foreach ($post_images as $idx => $im):
                    $im_src = resolve_image_src((string)($im['image_path'] ?? ''), true);
                ?>
                    <div class="border border-slate-200 rounded-xl p-2.5 bg-slate-50 flex flex-col justify-between gap-2 text-xs">
                        <div class="relative aspect-16/10 rounded-lg overflow-hidden bg-slate-900 border border-slate-200">
                            <img src="<?= e($im_src) ?>" alt="<?= e($im['caption'] ?: $post['title']) ?>" onerror="if(this.src.indexOf('googleusercontent.com/d/')!==-1){var id=this.src.split('/d/')[1].split('=')[0];this.src='https://drive.google.com/thumbnail?id='+id+'&sz=w800';}" class="w-full h-full object-cover">
                            <span class="absolute top-1.5 left-1.5 px-1.5 py-0.5 rounded bg-slate-900/80 text-white text-[10px] font-bold">#<?= $idx + 1 ?></span>
                            <?php if (!empty($im['is_primary'])): ?>
                                <span class="absolute bottom-1.5 left-1.5 px-2 py-0.5 rounded bg-emerald-600 text-white text-[9px] font-bold uppercase">Sampul Utama</span>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($im['id'])): ?>
                            <form method="POST" class="flex items-center gap-1">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_post_image">
                                <input type="hidden" name="image_id" value="<?= (int)$im['id'] ?>">
                                <input type="text" name="caption" value="<?= e($im['caption'] ?? '') ?>" placeholder="Caption foto..." class="flex-1 min-w-0 border border-slate-300 rounded px-2 py-1 text-[11px] bg-white">
                                <button type="submit" class="px-2 py-1 rounded bg-slate-800 text-white text-[10px] font-bold cursor-pointer">OK</button>
                            </form>
                            <div class="flex items-center justify-between gap-1 pt-1 border-t border-slate-200 text-[11px]">
                                <?php if (empty($im['is_primary'])): ?>
                                    <form method="POST" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="set_primary_post_image">
                                        <input type="hidden" name="image_id" value="<?= (int)$im['id'] ?>">
                                        <button type="submit" class="text-blue-600 hover:underline font-bold cursor-pointer">★ Jadikan Cover</button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-emerald-700 font-bold">★ Cover Aktif</span>
                                <?php endif; ?>
                                <form method="POST" class="inline" onsubmit="return confirm('Hapus foto ini dari galeri artikel?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_post_image">
                                    <input type="hidden" name="image_id" value="<?= (int)$im['id'] ?>">
                                    <button type="submit" class="text-rose-600 hover:underline font-bold cursor-pointer">Hapus</button>
                                </form>
                            </div>
                        <?php else: ?>
                            <div class="text-[10px] text-slate-500">Sampul bawaan artikel (tambahkan foto baru untuk mengelola galeri penuh).</div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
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
                        var base = (file.name || 'artikel-foto').replace(/\.[^/.]+$/, '');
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
        var inputEl = document.getElementById('postMultiFileInput');
        var statusEl = document.getElementById('postCompressStatus');
        var gridEl = document.getElementById('postFilesPreviewGrid');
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

    window.compressAndPreviewPostFiles = function(inputEl) {
        if (isInternalSync || !inputEl || !inputEl.files || !inputEl.files.length) return;
        var statusEl = document.getElementById('postCompressStatus');
        var raw = Array.prototype.slice.call(inputEl.files).filter(isImg);
        if (statusEl) statusEl.textContent = '⏳ Mengompresi ' + raw.length + ' foto ke WebP...';
        Promise.all(raw.map(compressToWebP)).then(function(webpFiles) {
            accumulatedFiles = webpFiles;
            syncPreview(accumulatedFiles);
        });
    };

    window.mergeFolderToPostFiles = function(folderEl) {
        if (!folderEl || !folderEl.files || !folderEl.files.length) return;
        var statusEl = document.getElementById('postCompressStatus');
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

