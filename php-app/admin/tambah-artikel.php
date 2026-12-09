<?php
$admin_page_title = 'Tambah Artikel Baru';
require_once __DIR__ . '/layout-header.php';
require_once __DIR__ . '/../includes/upload.php';

ensure_post_images_table($pdo);

$error = '';
$categories = $pdo->query("SELECT * FROM blog_categories ORDER BY name ASC")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (!empty($_POST['_post_max_size_exceeded'])) {
        $error = (string)($_POST['_post_max_size_error_msg'] ?? 'Total ukuran berkas melebihi batas post_max_size PHP.');
    } else {
        $title = clean_plain_text(strip_tags($_POST['title'] ?? ''), 255);
        $category_id = (int)($_POST['category_id'] ?? 0);
        $summary = clean_plain_text(strip_tags($_POST['summary'] ?? ''), 1000);
        $content = sanitize_rich_html($_POST['content'] ?? '');
        $labels = clean_plain_text(strip_tags($_POST['labels'] ?? ''), 255);
        $alt_image = clean_plain_text(strip_tags($_POST['alt_image'] ?? ''), 255);
        $default_caption = clean_plain_text(strip_tags($_POST['default_caption'] ?? ''), 220);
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

                // Alternatif 1: Multi-file / Folder upload (post_images[]) -> Auto-WebP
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
                $legacy_url = trim((string)($_POST['featured_image_url'] ?? ''));
                $combined_lines = trim($media_picked_raw . "\n" . $urls_raw . "\n" . $legacy_url);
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

                $featured_image = !empty($new_items) ? $new_items[0]['path'] : null;

                $slug = create_slug($title);
                $stmt_check = $pdo->prepare("SELECT id FROM posts WHERE slug = ?");
                $stmt_check->execute([$slug]);
                if ($stmt_check->fetch()) {
                    $slug .= '-' . time();
                }

                $published_at = $status === 'published' ? date('Y-m-d H:i:s') : null;
                $stmt_insert = $pdo->prepare("INSERT INTO posts (category_id, title, slug, summary, content, featured_image, alt_image, labels, author, is_featured, status, meta_title, meta_description, published_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt_insert->execute([
                    $category_id,
                    $title,
                    $slug,
                    $summary,
                    $content,
                    $featured_image,
                    $alt_image ?: $title,
                    $labels,
                    $author,
                    $is_featured,
                    $status,
                    $meta_title ?: $title,
                    $meta_description ?: $summary,
                    $published_at
                ]);

                $new_post_id = (int)$pdo->lastInsertId();
                if ($new_post_id > 0 && !empty($new_items)) {
                    $stmt_pi = $pdo->prepare("INSERT INTO post_images (post_id, image_path, caption, alt_text, sort_order, is_primary) VALUES (?, ?, ?, ?, ?, ?)");
                    foreach ($new_items as $idx => $im) {
                        $stmt_pi->execute([
                            $new_post_id,
                            $im['path'],
                            $im['caption'],
                            $alt_image ?: $im['caption'],
                            $idx + 1,
                            $idx === 0 ? 1 : 0,
                        ]);
                    }
                }

                invalidate_live_preview_json('posts');
                log_audit($pdo, 'Tambah Artikel', "Membuat artikel baru: $title (" . count($new_items) . " foto)");
                header("Location: blog.php?msg=created");
                exit;
            } catch (Exception $e) {
                $error = $e->getMessage();
            }
        }
    }
}
?>

<div class="max-w-5xl mx-auto space-y-6">
    <div class="flex items-center justify-between border-b pb-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Tambah Artikel / Berita Baru (+ Banyak Foto)</h1>
            <p class="text-xs text-slate-500">Buat artikel wawasan teknologi dilengkapi galeri banyak foto dokumentasi (Auto-WebP), Pustaka Media, atau link Google Drive.</p>
        </div>
        <a href="blog.php" class="text-xs text-slate-500 hover:text-slate-800 font-semibold">&larr; Kembali ke Daftar</a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="bg-rose-50 border border-rose-200 text-rose-700 text-xs p-3.5 rounded-xl font-medium">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-5 text-xs">
        <?= csrf_field() ?>

        <div class="space-y-1">
            <label class="block font-bold text-slate-700">Judul Artikel *</label>
            <input type="text" name="title" value="<?= e($_POST['title'] ?? '') ?>" required placeholder="Contoh: Standar Nilai Tahanan Pembumian Grounding di Bawah 2 Ohm" class="w-full text-sm font-semibold p-3 border border-slate-300 rounded-xl focus:ring-2 focus:ring-blue-500">
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label class="block font-semibold mb-1">Kategori Artikel *</label>
                <select name="category_id" required class="w-full border border-slate-300 rounded-lg p-2.5 bg-white">
                    <option value="">-- Pilih Kategori --</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>" <?= (isset($_POST['category_id']) && $_POST['category_id'] == $cat['id']) ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block font-semibold mb-1">Penulis (Author)</label>
                <input type="text" name="author" value="<?= e($_POST['author'] ?? 'Tim Teknis PT. KGS') ?>" class="w-full border border-slate-300 rounded-lg p-2.5">
            </div>
            <div>
                <label class="block font-semibold mb-1">Status Publikasi</label>
                <select name="status" class="w-full border border-slate-300 rounded-lg p-2.5 bg-white">
                    <option value="published" <?= (($_POST['status'] ?? 'published') === 'published') ? 'selected' : '' ?>>Langsung Terbitkan (Published)</option>
                    <option value="draft" <?= (($_POST['status'] ?? '') === 'draft') ? 'selected' : '' ?>>Simpan Sebagai Draft</option>
                </select>
            </div>
        </div>

        <!-- 3 Alternatif Upload Banyak Foto Artikel -->
        <div class="p-4 rounded-2xl bg-gradient-to-br from-blue-50 via-indigo-50/50 to-slate-50 border-2 border-blue-200 space-y-3.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="font-extrabold text-blue-950 text-xs">
                    🖼️ 3 Alternatif Menambahkan Banyak Foto Dokumentasi Artikel Sekaligus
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
                    <textarea id="postUrlsTextarea" name="image_urls_text" rows="3" placeholder="https://drive.google.com/file/d/1A2B3C.../view?usp=sharing :: Foto Lapangan&#10;uploads/media/artikel-fo.webp :: Dokumentasi Instalasi" class="w-full border border-slate-300 rounded-lg p-2 bg-white font-mono text-[11px]"><?= e($_POST['image_urls_text'] ?? '') ?></textarea>
                    <p class="text-[10px] text-slate-500">Klik tombol <strong>🖼️ Pilih dari Media &amp; Upload Gambar</strong> di panel kiri untuk memilih banyak foto dari Pustaka Media, atau tempel URL (1 baris = 1 foto, format opsional <code>URL :: Caption</code>).</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 pt-1">
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Caption Default Foto Baru</label>
                    <input type="text" name="default_caption" value="<?= e($_POST['default_caption'] ?? '') ?>" placeholder="Opsional: Keterangan gambar artikel" class="w-full border border-slate-300 rounded-lg p-2 bg-white">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Teks Alternatif (Alt Image SEO)</label>
                    <input type="text" name="alt_image" value="<?= e($_POST['alt_image'] ?? '') ?>" placeholder="Kosongkan untuk memakai judul artikel" class="w-full border border-slate-300 rounded-lg p-2 bg-white">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 mb-1">Label / Tag Topik (Pisahkan koma)</label>
                    <input type="text" name="labels" value="<?= e($_POST['labels'] ?? 'Fiber Optik, Infrastruktur, KGSNet') ?>" placeholder="Contoh: Fiber Optik, Grounding, CCTV" class="w-full border border-slate-300 rounded-lg p-2 bg-white">
                </div>
            </div>
        </div>

        <div>
            <label class="block font-semibold mb-1">Ringkasan Artikel (Excerpt) *</label>
            <textarea name="summary" rows="3" required placeholder="Tuliskan 1-2 paragraf ringkasan penting untuk cuplikan kartu dan meta description..." class="w-full border border-slate-300 rounded-lg p-3"><?= e($_POST['summary'] ?? '') ?></textarea>
        </div>

        <div>
            <label class="block font-semibold mb-1">Konten Lengkap Artikel (Mendukung tag HTML &lt;p&gt;, &lt;h3&gt;, &lt;ul&gt;, &lt;li&gt;, &lt;strong&gt;) *</label>
            <textarea name="content" rows="12" required placeholder="Tulis artikel lengkap di sini..." class="w-full border border-slate-300 rounded-lg p-3 font-mono text-xs leading-relaxed"><?= e($_POST['content'] ?? '') ?></textarea>
        </div>

        <!-- SEO Metadata Card -->
        <div class="bg-slate-50 p-4 rounded-xl border border-slate-200 space-y-3">
            <div class="font-bold text-slate-800 text-xs">Optimasi Mesin Pencari (SEO)</div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-slate-600 mb-1">Custom Meta Title</label>
                    <input type="text" name="meta_title" value="<?= e($_POST['meta_title'] ?? '') ?>" placeholder="Kosongkan untuk memakai judul artikel" class="w-full border border-slate-300 rounded-lg p-2 bg-white">
                </div>
                <div>
                    <label class="block text-slate-600 mb-1">Custom Meta Description</label>
                    <input type="text" name="meta_description" value="<?= e($_POST['meta_description'] ?? '') ?>" placeholder="Kosongkan untuk memakai ringkasan artikel" class="w-full border border-slate-300 rounded-lg p-2 bg-white">
                </div>
            </div>
        </div>

        <div class="flex items-center justify-between pt-4 border-t">
            <label class="inline-flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="is_featured" value="1" <?= !empty($_POST['is_featured']) ? 'checked' : '' ?> class="rounded text-blue-600">
                <span class="font-semibold text-slate-800">Tandai sebagai Artikel Unggulan (Featured Post)</span>
            </label>

            <div class="flex gap-3">
                <a href="blog.php" class="px-4 py-2 border border-slate-300 rounded-xl text-slate-700 font-semibold hover:bg-slate-50">Batal</a>
                <button type="submit" class="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl shadow-xs cursor-pointer">
                    Simpan &amp; Publikasikan
                </button>
            </div>
        </div>
    </form>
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

