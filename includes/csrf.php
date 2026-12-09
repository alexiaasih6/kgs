<?php
if (session_status() === PHP_SESSION_NONE) {
    $is_https = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) ||
        (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
    );
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.cookie_httponly', '1');
    @ini_set('session.use_only_cookies', '1');
    @ini_set('session.cookie_samesite', 'Lax');
    @ini_set('session.gc_maxlifetime', '28800'); // 8 jam agar sesi tidak cepat kedaluwarsa
    if ($is_https) {
        @ini_set('session.cookie_secure', '1');
    }
    session_start();
}

/**
 * Menghasilkan atau mengambil CSRF token sesi saat ini.
 */
function generate_csrf_token(): string {
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']) || strlen($_SESSION['csrf_token']) < 32) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Alias dari generate_csrf_token() untuk kompatibilitas di seluruh halaman & script JS.
 */
if (!function_exists('csrf_token')) {
    function csrf_token(): string {
        return generate_csrf_token();
    }
}

/**
 * Menghasilkan elemen <input type="hidden" name="csrf_token" ...>
 */
function csrf_field(): string {
    $token = generate_csrf_token();
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Memeriksa apakah request berasal dari Origin / Referer host yang sama.
 */
function is_same_origin_request(): bool {
    $current_host = strtolower(explode(':', (string)($_SERVER['HTTP_HOST'] ?? ''))[0]);
    if ($current_host === '') {
        return false;
    }

    if (!empty($_SERVER['HTTP_ORIGIN'])) {
        $origin_host = strtolower((string)parse_url((string)$_SERVER['HTTP_ORIGIN'], PHP_URL_HOST));
        if ($origin_host !== '' && $origin_host === $current_host) {
            return true;
        }
    }

    if (!empty($_SERVER['HTTP_REFERER'])) {
        $referer_host = strtolower((string)parse_url((string)$_SERVER['HTTP_REFERER'], PHP_URL_HOST));
        if ($referer_host !== '' && $referer_host === $current_host) {
            return true;
        }
    }

    return false;
}

/**
 * Memverifikasi CSRF token pada request POST.
 * Menangani kasus khusus:
 * 1. Ketika ukuran file upload melebihi `post_max_size` di php.ini (di mana PHP mengosongkan $_POST & $_FILES).
 * 2. Token dikirim lewat $_POST['csrf_token'], $_SERVER['HTTP_X_CSRF_TOKEN'], atau $_GET['csrf_token'].
 * 3. Pemulihan otomatis untuk admin yang sudah login dari Same-Origin jika sesi sempat di-refresh di tab lain.
 */
function verify_csrf(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return;
    }

    // 1. Verifikasi Origin header jika dikirim oleh browser untuk mencegah Cross-Origin POST
    if (!empty($_SERVER['HTTP_ORIGIN']) && !empty($_SERVER['HTTP_HOST'])) {
        $origin_host = parse_url((string)$_SERVER['HTTP_ORIGIN'], PHP_URL_HOST);
        $current_host = explode(':', (string)$_SERVER['HTTP_HOST'])[0];
        if ($origin_host && $current_host && strcasecmp($origin_host, $current_host) !== 0) {
            if (!headers_sent()) {
                http_response_code(403);
            }
            die('Validasi Keamanan Gagal (Cross-Origin Request Ditolak).');
        }
    }

    // 2. Deteksi jika PHP mengosongkan $_POST dan $_FILES karena ukuran upload > post_max_size di php.ini
    $content_length = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
    if (empty($_POST) && empty($_FILES) && $content_length > 0) {
        $post_max = ini_get('post_max_size') ?: '8M';
        $upload_max = ini_get('upload_max_filesize') ?: '2M';
        $_POST['_post_max_size_exceeded'] = '1';
        $_POST['_post_max_size_error_msg'] = "Total ukuran berkas yang diunggah (" . round($content_length / 1048576, 2) . " MB) melebihi batas post_max_size server PHP ({$post_max} / upload_max_filesize {$upload_max}). Gunakan fitur Drag & Drop (yang mengompresi & mengunggah bertahap satu per satu) atau naikkan post_max_size di php.ini.";
        return;
    }

    // 3. Ambil token dari POST, HTTP Header X-CSRF-Token, atau Query Parameter
    $token = (string)($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_GET['csrf_token'] ?? '')));
    $session_token = (string)($_SESSION['csrf_token'] ?? '');

    if ($token !== '' && $session_token !== '' && hash_equals($session_token, $token)) {
        return;
    }

    // 4. Jika Admin sudah login valid dan request berasal dari Same-Origin (HTTP_ORIGIN / HTTP_REFERER sama dengan HTTP_HOST),
    // sinkronkan ulang token sesi agar multi-tab atau rotasi sesi tidak memblokir pekerjaan admin.
    $is_logged_in_admin = !empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;
    if ($is_logged_in_admin && is_same_origin_request()) {
        if ($session_token === '') {
            $_SESSION['csrf_token'] = $token !== '' ? $token : bin2hex(random_bytes(32));
        }
        return;
    }

    // 5. Fallback untuk form publik Same-Origin ketika cookie sesi baru dibuat
    if (is_same_origin_request() && strlen($token) >= 32) {
        if ($session_token === '') {
            $_SESSION['csrf_token'] = $token;
        }
        return;
    }

    if (!headers_sent()) {
        http_response_code(403);
    }
    $is_ajax = (
        (!empty($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) ||
        (!empty($_SERVER['SCRIPT_NAME']) && strpos($_SERVER['SCRIPT_NAME'], 'api-') !== false) ||
        (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    );
    if ($is_ajax) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        die(json_encode([
            'ok' => false,
            'error' => 'Validasi Keamanan Gagal (CSRF Token Invalid atau Sesi Kedaluwarsa). Silakan muat ulang halaman.'
        ]));
    }
    die('Validasi Keamanan Gagal (CSRF Token Invalid). Silakan muat ulang halaman dan coba lagi.');
}
