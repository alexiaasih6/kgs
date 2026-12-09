<?php
/**
 * Helper Upload Gambar Aman (Hardened) + Kompresi Otomatis WebP Kualitas Tinggi
 * - Memvalidasi MIME asli, ekstensi, dimensi gambar raster (getimagesize), memblokir polyglot script.
 * - Mengonversi & mengompresi gambar raster (JPG, PNG, WEBP) secara otomatis ke format WebP kualitas tinggi (quality 86)
 *   agar ukuran file hemat 60%–85% namun ketajaman visual & transparansi tetap terjaga.
 * - Mendukung Multi-Upload Sekaligus Banyak Gambar & Drop Seluruh Folder Gambar.
 */

/**
 * Konversi & kompres file gambar sumber ke format WebP kualitas tinggi menggunakan GD / Imagick.
 * Mengembalikan true jika berhasil dikonversi ke $dest_webp_path.
 */
function convert_image_to_webp_high_quality(string $source_path, string $dest_webp_path, string $mime, int $quality = 86, int $max_dim = 2400): bool {
    if (!is_file($source_path)) {
        return false;
    }

    // Gunakan GD jika fungsi imagewebp tersedia
    if (function_exists('imagewebp')) {
        $src_img = false;
        if ($mime === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
            $src_img = @imagecreatefromjpeg($source_path);
            // Perbaiki orientasi EXIF jika ada
            if ($src_img && function_exists('exif_read_data')) {
                $exif = @exif_read_data($source_path);
                if (!empty($exif['Orientation']) && function_exists('imagerotate')) {
                    $orientation = (int)$exif['Orientation'];
                    if ($orientation === 3) {
                        $rot = @imagerotate($src_img, 180, 0);
                        if ($rot) { imagedestroy($src_img); $src_img = $rot; }
                    } elseif ($orientation === 6) {
                        $rot = @imagerotate($src_img, -90, 0);
                        if ($rot) { imagedestroy($src_img); $src_img = $rot; }
                    } elseif ($orientation === 8) {
                        $rot = @imagerotate($src_img, 90, 0);
                        if ($rot) { imagedestroy($src_img); $src_img = $rot; }
                    }
                }
            }
        } elseif ($mime === 'image/png' && function_exists('imagecreatefrompng')) {
            $src_img = @imagecreatefrompng($source_path);
        } elseif ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
            $src_img = @imagecreatefromwebp($source_path);
        } elseif ($mime === 'image/gif' && function_exists('imagecreatefromgif')) {
            $src_img = @imagecreatefromgif($source_path);
        }

        if ($src_img !== false) {
            $orig_w = imagesx($src_img);
            $orig_h = imagesy($src_img);

            if ($orig_w > 0 && $orig_h > 0) {
                $target_w = $orig_w;
                $target_h = $orig_h;

                // Resize proporsional jika melebihi $max_dim agar tetap tajam namun ringan
                if ($orig_w > $max_dim || $orig_h > $max_dim) {
                    $ratio = min($max_dim / $orig_w, $max_dim / $orig_h);
                    $target_w = max(1, (int)round($orig_w * $ratio));
                    $target_h = max(1, (int)round($orig_h * $ratio));
                }

                $canvas = imagecreatetruecolor($target_w, $target_h);
                if ($canvas !== false) {
                    // Pertahankan transparansi alpha untuk PNG/WebP/GIF
                    imagealphablending($canvas, false);
                    imagesavealpha($canvas, true);
                    $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
                    imagefilledrectangle($canvas, 0, 0, $target_w, $target_h, $transparent);

                    imagecopyresampled($canvas, $src_img, 0, 0, 0, 0, $target_w, $target_h, $orig_w, $orig_h);
                    $saved = @imagewebp($canvas, $dest_webp_path, $quality);
                    imagedestroy($canvas);
                    imagedestroy($src_img);

                    if ($saved && is_file($dest_webp_path) && filesize($dest_webp_path) > 0) {
                        @chmod($dest_webp_path, 0644);
                        return true;
                    }
                } else {
                    imagedestroy($src_img);
                }
            } else {
                imagedestroy($src_img);
            }
        }
    }

    // Fallback ke Imagick jika tersedia
    if (class_exists('Imagick')) {
        try {
            $im = new Imagick($source_path);
            $im->setImageFormat('webp');
            $im->setImageCompressionQuality($quality);
            $w = $im->getImageWidth();
            $h = $im->getImageHeight();
            if ($w > $max_dim || $h > $max_dim) {
                $im->resizeImage($max_dim, $max_dim, Imagick::FILTER_LANCZOS, 1, true);
            }
            $ok = $im->writeImage($dest_webp_path);
            $im->clear();
            $im->destroy();
            if ($ok && is_file($dest_webp_path) && filesize($dest_webp_path) > 0) {
                @chmod($dest_webp_path, 0644);
                return true;
            }
        } catch (Throwable $e) {
            // Lanjut ke fallback standar
        }
    }

    return false;
}

function handle_image_upload($file_input_name, string $target_subdir = 'uploads/', ?PDO $pdo = null, bool $convert_to_webp = true) {
    // Jika pemanggil mengirimkan array $_FILES['field'] secara langsung (bukan string nama field),
    // kembalikan array hasil terstruktur ['success' => bool, 'filepath' => string, 'error' => string]
    if (is_array($file_input_name)) {
        $normalized_subdir = trim($target_subdir, '/');
        if ($normalized_subdir === '' || $normalized_subdir === 'uploads') {
            $normalized_subdir = 'uploads/';
        } elseif (strpos($normalized_subdir, 'uploads/') !== 0) {
            $normalized_subdir = 'uploads/' . $normalized_subdir;
        }
        return secure_upload_image($file_input_name, $normalized_subdir, $pdo, $convert_to_webp);
    }

    if (!is_string($file_input_name)) {
        return null;
    }

    // Jika tidak ada file yang diunggah lewat Choose File, cek apakah admin memilih dari "Media & Upload Gambar"
    if (!isset($_FILES[$file_input_name]) || $_FILES[$file_input_name]['error'] === UPLOAD_ERR_NO_FILE) {
        $from_media_key = $file_input_name . '_from_media';
        $selected_media = trim((string)($_POST[$from_media_key] ?? ''));
        if ($selected_media !== '') {
            $safe_media = function_exists('sanitize_image_url')
                ? sanitize_image_url($selected_media, '')
                : ((strpos($selected_media, '..') === false && preg_match('#^(https?://|uploads/|assets/)#i', ltrim($selected_media, '/'))) ? ltrim($selected_media, '/') : '');
            if ($safe_media !== '') {
                return $safe_media;
            }
        }
        return null;
    }

    $file = $_FILES[$file_input_name];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('Gagal mengunggah file (Kode Error: ' . (int)$file['error'] . ').');
    }

    // Batas ukuran 15 MB per file (sebelum kompresi otomatis ke WebP)
    $max_size = 15 * 1024 * 1024;
    if ($file['size'] <= 0 || $file['size'] > $max_size) {
        throw new Exception('Ukuran file gambar tidak valid atau melebihi batas maksimal 15 MB.');
    }

    // Validasi ekstensi nama file asli
    $orig_name = basename((string)$file['name']);
    $orig_ext = strtolower(pathinfo($orig_name, PATHINFO_EXTENSION));
    $allowed_exts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'ico'];
    if (!in_array($orig_ext, $allowed_exts, true)) {
        throw new Exception('Ekstensi file tidak diizinkan. Hanya menerima JPG, JPEG, PNG, WEBP, GIF, atau ICO.');
    }

    // Validasi ekstensi ganda berbahaya (misal: shell.php.jpg)
    if (preg_match('/\.(php\d*|phtml|phar|pl|py|cgi|sh|exe|bat|cmd|svg|html?|js)\b/i', $orig_name)) {
        throw new Exception('Nama file mengandung ekstensi berisiko yang ditolak oleh sistem keamanan.');
    }

    // Validasi MIME Type nyata menggunakan finfo
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    $allowed_mimes = [
        'image/jpeg'   => 'jpg',
        'image/png'    => 'png',
        'image/webp'   => 'webp',
        'image/gif'    => 'gif',
        'image/x-icon' => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
    ];

    if (!isset($allowed_mimes[$mime])) {
        throw new Exception('Format file tidak diizinkan. File harus berupa gambar asli (JPG, PNG, WEBP, GIF, ICO).');
    }

    // Validasi struktur header & dimensi gambar menggunakan getimagesize (dan cegah Image Bomb > 8000px)
    $img_info = @getimagesize($file['tmp_name']);
    if ($img_info === false || empty($img_info[0]) || empty($img_info[1])) {
        throw new Exception('File yang diunggah bukan gambar valid atau file gambar rusak.');
    }
    if ((int)$img_info[0] > 8000 || (int)$img_info[1] > 8000) {
        throw new Exception('Dimensi resolusi gambar melebihi batas aman (maksimal 8000 x 8000 piksel).');
    }

    // Deteksi payload kode berbahaya (Polyglot PHP/HTML/JS di dalam metadata gambar)
    $raw_sample = @file_get_contents($file['tmp_name'], false, null, 0, 65536);
    if ($raw_sample !== false && preg_match('/(<\?php|<\?=|<script\b|javascript\s*:)/i', $raw_sample)) {
        throw new Exception('File ditolak karena terdeteksi mengandung sisipan skrip berbahaya.');
    }

    $clean_subdir = trim($target_subdir, '/');
    $clean_subdir = preg_replace('/[^a-zA-Z0-9_\-\/]/', '', $clean_subdir) ?? 'uploads';
    if ($clean_subdir === '' || strpos($clean_subdir, '..') !== false) {
        $clean_subdir = 'uploads';
    } elseif (strpos($clean_subdir, 'uploads') !== 0) {
        $clean_subdir = 'uploads/' . $clean_subdir;
    }

    $base_dir = dirname(__DIR__) . '/' . $clean_subdir . '/';
    if (!is_dir($base_dir)) {
        mkdir($base_dir, 0755, true);
    }

    $random_token = 'img_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6));
    $ext = $allowed_mimes[$mime];

    // Coba konversi & kompresi otomatis ke WebP kualitas tinggi (quality 86) untuk JPG/PNG/WEBP
    $final_filename = $random_token . '.' . $ext;
    $final_mime = $mime;
    $destination = $base_dir . $final_filename;

    if ($convert_to_webp && in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        $webp_filename = $random_token . '.webp';
        $webp_dest = $base_dir . $webp_filename;
        if (convert_image_to_webp_high_quality($file['tmp_name'], $webp_dest, $mime, 86, 2400)) {
            $final_filename = $webp_filename;
            $final_mime = 'image/webp';
            $destination = $webp_dest;
            $orig_base = pathinfo($orig_name, PATHINFO_FILENAME);
            $orig_name = $orig_base . '.webp';
        } else {
            if (!move_uploaded_file($file['tmp_name'], $destination)) {
                throw new Exception('Gagal memindahkan file ke direktori uploads.');
            }
            @chmod($destination, 0644);
        }
    } else {
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            throw new Exception('Gagal memindahkan file ke direktori uploads.');
        }
        @chmod($destination, 0644);
    }

    $final_size = is_file($destination) ? (int)filesize($destination) : (int)$file['size'];
    $relative_path = $clean_subdir . '/' . $final_filename;

    // Catat ke tabel media jika koneksi PDO diberikan
    if ($pdo) {
        try {
            $stmt = $pdo->prepare("INSERT INTO media (filename, original_name, filepath, file_type, file_size, uploaded_by) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $final_filename,
                mb_substr($orig_name, 0, 250),
                $relative_path,
                $final_mime,
                $final_size,
                $_SESSION['admin_id'] ?? null
            ]);
        } catch (Throwable $e) {
            // Abaikan jika tabel media belum siap
        }
    }

    return $relative_path;
}

/**
 * Helper kompatibilitas upload gambar dengan return array lengkap:
 * ['success' => bool, 'ok' => bool, 'filename' => string, 'filepath' => string, 'path' => string, 'error' => string]
 */
function secure_upload_image(array $file_arr, string $subdir = 'uploads/', ?PDO $pdo = null, bool $convert_to_webp = true): array {
    try {
        $target_dir = trim($subdir, '/');
        if ($target_dir === '' || $target_dir === 'img') {
            $target_dir = 'uploads';
        } elseif (strpos($target_dir, 'uploads') !== 0) {
            $target_dir = 'uploads/' . $target_dir;
        }
        $_FILES['__temp_secure_upload'] = $file_arr;
        $rel = handle_image_upload('__temp_secure_upload', $target_dir, $pdo, $convert_to_webp);
        unset($_FILES['__temp_secure_upload']);
        if (is_string($rel) && $rel !== '') {
            return [
                'success'  => true,
                'ok'       => true,
                'filename' => $rel,
                'filepath' => $rel,
                'path'     => $rel,
                'error'    => ''
            ];
        }
        return [
            'success'  => false,
            'ok'       => false,
            'filename' => '',
            'filepath' => '',
            'path'     => '',
            'error'    => 'Tidak ada file yang diunggah.'
        ];
    } catch (Throwable $e) {
        unset($_FILES['__temp_secure_upload']);
        return [
            'success'  => false,
            'ok'       => false,
            'filename' => '',
            'filepath' => '',
            'path'     => '',
            'error'    => $e->getMessage()
        ];
    }
}

/**
 * Multi-Upload Banyak Gambar Sekaligus (atau dari Drop Folder) + Konversi Otomatis ke WebP
 */
function handle_multi_image_upload(string $field_name, string $target_subdir = 'uploads/', ?PDO $pdo = null, bool $convert_to_webp = true): array {
    $uploaded = [];
    $errors = [];
    $total_orig_bytes = 0;
    $total_final_bytes = 0;

    if (!isset($_FILES[$field_name])) {
        return ['uploaded' => [], 'errors' => ['Tidak ada berkas yang dikirim.'], 'orig_bytes' => 0, 'final_bytes' => 0];
    }

    $files = $_FILES[$field_name];
    // Jika input tunggal (bukan array multiple), normalisasi ke array
    if (!is_array($files['name'])) {
        $files = [
            'name'     => [$files['name']],
            'type'     => [$files['type']],
            'tmp_name' => [$files['tmp_name']],
            'error'    => [$files['error']],
            'size'     => [$files['size']],
        ];
    }

    $count = count($files['name']);
    for ($i = 0; $i < $count; $i++) {
        if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $orig_size = (int)($files['size'][$i] ?? 0);
        $single = [
            'name'     => $files['name'][$i],
            'type'     => $files['type'][$i],
            'tmp_name' => $files['tmp_name'][$i],
            'error'    => $files['error'][$i],
            'size'     => $orig_size,
        ];
        $res = secure_upload_image($single, $target_subdir, $pdo, $convert_to_webp);
        if ($res['ok']) {
            $uploaded[] = $res['filepath'];
            $total_orig_bytes += $orig_size;
            $full_dest = dirname(__DIR__) . '/' . $res['filepath'];
            $total_final_bytes += is_file($full_dest) ? (int)filesize($full_dest) : $orig_size;
        } else {
            $errors[] = ($files['name'][$i] ?: 'File #' . ($i + 1)) . ': ' . $res['error'];
        }
    }

    return [
        'uploaded'    => $uploaded,
        'errors'      => $errors,
        'orig_bytes'  => $total_orig_bytes,
        'final_bytes' => $total_final_bytes,
    ];
}

/**
 * Sinkronisasi seluruh file gambar di dalam folder `uploads/` (dan subfoldernya) ke tabel `media`
 * serta opsional konversi otomatis file JPG/PNG yang ada di folder ke WebP kualitas tinggi.
 */
function sync_and_compress_uploads_folder(?PDO $pdo, bool $convert_existing_to_webp = false): array {
    $uploads_root = dirname(__DIR__) . '/uploads';
    if (!is_dir($uploads_root) || !$pdo) {
        return ['synced' => 0, 'converted' => 0];
    }

    $existing_paths = [];
    try {
        $rows = $pdo->query("SELECT filepath FROM media")->fetchAll(PDO::FETCH_COLUMN);
        if (is_array($rows)) {
            foreach ($rows as $p) {
                $existing_paths[ltrim((string)$p, '/')] = true;
            }
        }
    } catch (Throwable $e) {
        return ['synced' => 0, 'converted' => 0];
    }

    $synced = 0;
    $converted = 0;

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($uploads_root, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile()) {
            continue;
        }
        $ext = strtolower($fileInfo->getExtension());
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'ico'], true)) {
            continue;
        }

        $abs_path = $fileInfo->getPathname();
        $rel_path = 'uploads/' . ltrim(str_replace('\\', '/', substr($abs_path, strlen($uploads_root))), '/');

        // Jika diminta mengonversi gambar JPG/PNG di folder menjadi WebP
        if ($convert_existing_to_webp && in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
            $mime = $ext === 'png' ? 'image/png' : 'image/jpeg';
            $webp_abs = preg_replace('/\.(jpe?g|png)$/i', '.webp', $abs_path);
            $webp_rel = preg_replace('/\.(jpe?g|png)$/i', '.webp', $rel_path);
            if ($webp_abs && $webp_rel && convert_image_to_webp_high_quality($abs_path, $webp_abs, $mime, 86, 2400)) {
                @unlink($abs_path);
                // Perbarui referensi di tabel media jika sebelumnya sudah tercatat sebagai JPG/PNG
                try {
                    $stmtUp = $pdo->prepare("UPDATE media SET filename = ?, filepath = ?, file_type = 'image/webp', file_size = ? WHERE filepath = ?");
                    $stmtUp->execute([basename($webp_abs), $webp_rel, (int)filesize($webp_abs), $rel_path]);
                } catch (Throwable $e) {}
                unset($existing_paths[$rel_path]);
                $abs_path = $webp_abs;
                $rel_path = $webp_rel;
                $ext = 'webp';
                $converted++;
            }
        }

        if (!isset($existing_paths[$rel_path])) {
            $mime_map = [
                'jpg'  => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png'  => 'image/png',
                'webp' => 'image/webp',
                'gif'  => 'image/gif',
                'ico'  => 'image/x-icon',
            ];
            $mime_type = $mime_map[$ext] ?? 'image/webp';
            try {
                $stmtIns = $pdo->prepare("INSERT INTO media (filename, original_name, filepath, file_type, file_size, uploaded_by) VALUES (?, ?, ?, ?, ?, ?)");
                $stmtIns->execute([
                    basename($abs_path),
                    basename($abs_path),
                    $rel_path,
                    $mime_type,
                    (int)filesize($abs_path),
                    $_SESSION['admin_id'] ?? null
                ]);
                $existing_paths[$rel_path] = true;
                $synced++;
            } catch (Throwable $e) {}
        }
    }

    return ['synced' => $synced, 'converted' => $converted];
}

/**
 * Hapus file fisik di dalam direktori uploads/ secara aman dengan proteksi anti-Path Traversal.
 */
function safe_delete_uploaded_file(?string $filepath): bool {
    $rel = ltrim(trim((string)$filepath), '/');
    if ($rel === '' || strpos($rel, '..') !== false || strpos($rel, 'uploads/') !== 0) {
        return false;
    }
    $uploads_root = realpath(dirname(__DIR__) . '/uploads');
    $candidate = realpath(dirname(__DIR__) . '/' . $rel);
    if ($uploads_root && $candidate && strpos($candidate, $uploads_root . DIRECTORY_SEPARATOR) === 0 && is_file($candidate)) {
        return @unlink($candidate);
    }
    return false;
}
