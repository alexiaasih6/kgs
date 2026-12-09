<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
$layanan_page = get_page_by_slug($pdo, 'layanan');
$page_title = !empty($layanan_page['meta_title']) ? $layanan_page['meta_title'] : ($layanan_page['title'] ?? "Product & Service");
$meta_description = $layanan_page['meta_description'] ?? $layanan_page['summary'] ?? '';
require_once __DIR__ . '/includes/header.php';

$cat_code = isset($_GET['cat']) ? trim($_GET['cat']) : '';

// Map friendly category slugs (security, networking, pbx, telecommunication, isp) to search terms
$cat_keyword_map = [
    'security' => 'security',
    'networking' => 'network',
    'pbx' => 'pbx',
    'telecommunication' => 'tele',
    'isp' => 'internet',
];

try {
    if (!empty($cat_code)) {
        $kw = $cat_keyword_map[strtolower($cat_code)] ?? $cat_code;
        $stmt = $pdo->prepare("
            SELECT s.*, c.name as category_name, c.code as category_code 
            FROM services s 
            JOIN service_categories c ON s.category_id = c.id 
            WHERE (c.code = ? OR LOWER(c.name) LIKE ?) AND s.is_published = 1 
            ORDER BY s.sort_order ASC
        ");
        $stmt->execute([$cat_code, '%' . strtolower($kw) . '%']);
        $services = $stmt->fetchAll();
    } else {
        $services = $pdo->query("SELECT s.*, c.name as category_name, c.code as category_code FROM services s JOIN service_categories c ON s.category_id = c.id WHERE s.is_published = 1 ORDER BY c.segment_number ASC, s.sort_order ASC")->fetchAll();
    }
    $all_categories = $pdo->query("SELECT * FROM service_categories WHERE is_active = 1 ORDER BY segment_number ASC")->fetchAll();
} catch (Throwable $e) {
    $services = [];
    $all_categories = [];
}

if (empty($services) && function_exists('get_default_services_catalog')) {
    $default_srv = get_default_services_catalog();
    if (!empty($cat_code)) {
        $kw = strtolower($cat_keyword_map[strtolower($cat_code)] ?? $cat_code);
        $services = array_values(array_filter($default_srv, function ($item) use ($kw, $cat_code) {
            return stripos((string)($item['category_name'] ?? ''), $kw) !== false
                || stripos((string)($item['name'] ?? ''), $kw) !== false
                || stripos((string)($item['category_code'] ?? ''), $cat_code) !== false;
        }));
        if (empty($services)) {
            $services = $default_srv;
        }
    } else {
        $services = $default_srv;
    }
}
?>

<?php
try {
    $all_projects_for_docs = $pdo->query("SELECT * FROM projects ORDER BY sort_order ASC, id DESC")->fetchAll();
} catch (Throwable $e) {
    $all_projects_for_docs = [];
}

$seven_bidang_layanan = [
    [
        'key' => 'data-networking',
        'code' => 'NET',
        'number' => 1,
        'title' => 'Data Networking',
        'short_title' => 'Data Networking',
        'badge_bg' => 'bg-blue-50 text-blue-700 border-blue-200',
        'summary' => 'Instalasi jaringan komputer LAN/WAN, penarikan kabel Fiber Optik backbone, terminasi OTB/ODP, konfigurasi Router MikroTik/Cisco, manajemen bandwidth, dan Wireless Point-to-Point / Point-to-Multipoint.',
        'description' => 'Bidang Data Networking PT. Kreatif Global Solusindo mencakup perancangan topologi, instalasi fisik, hingga konfigurasi jaringan data skala kantor, gedung bertingkat, rumah sakit, kampus, maupun kawasan industri dan perkebunan. Tim teknis kami menangani penarikan kabel UTP Cat6/Cat6A, kabel Fiber Optik Singlemode/Multimode, splicing & pengujian OTDR, penataan Server Rack, hingga manajemen jaringan terpusat.',
        'sub_items' => [
            'Instalasi Structured Cabling LAN (UTP Cat6 / Cat6A) & Server Rack Management',
            'Penarikan Kabel Fiber Optik Backbone, Splicing Fusion & Pengujian OTDR',
            'Konfigurasi Router MikroTik, Cisco, Ruijie, VLAN, VPN & Load Balancing',
            'Instalasi Wireless Point-to-Point (PtP), Point-to-Multipoint & Enterprise Wi-Fi',
        ],
        'docs' => [
            ['title' => 'Terminasi Server Rack & Core Switch Data Center', 'location' => 'Palembang, Sumatera Selatan', 'image' => 'assets/images/slides/networking-1.svg', 'desc' => 'Penataan patch panel Cat6, core switch gigabit, dan manajemen kabel ruang server utama.'],
            ['title' => 'Splicing & Pengujian OTDR Jaringan Fiber Optik Antar Gedung', 'location' => 'Kawasan Industri & Kampus Sumsel', 'image' => 'assets/images/slides/networking-2.svg', 'desc' => 'Penyambungan core fiber optik backbone pada OTB dan pengujian redaman sinyal menggunakan OTDR.'],
            ['title' => 'Instalasi Wireless Point-to-Point & Access Point Terpusat', 'location' => 'Sumatera Selatan & Sekitarnya', 'image' => 'assets/images/slides/networking-3.svg', 'desc' => 'Pemasangan radio wireless outdoor jarak jauh dan distribusi Wi-Fi korporasi.'],
        ],
    ],
    [
        'key' => 'radio-komunikasi',
        'code' => 'RADIO',
        'number' => 2,
        'title' => 'Radio Komunikasi (Repeater, HT, RIG)',
        'short_title' => 'Radio Komunikasi',
        'badge_bg' => 'bg-amber-50 text-amber-700 border-amber-200',
        'summary' => 'Sistem komunikasi radio dua arah VHF/UHF, instalasi Stasiun Repeater jangkauan luas, Radio RIG Base Station / Mobile, Handy Talky (HT), serta pembangunan Tower Triangle / SST dan Penangkal Petir.',
        'description' => 'Bidang Radio Komunikasi PT. KGS melayani penyediaan perangkat dan instalasi infrastruktur komunikasi radio jarak jauh untuk operasional perkebunan kelapa sawit, pertambangan, kehutanan (HTI), logistik, dan instansi keamanan. Meliputi pemasangan Repeater Motorola/Icom/Kenwood, tuning duplexer & cavity filter, instalasi antena omni/collinear di atas tower, serta proteksi petir elektrostatis & grounding.',
        'sub_items' => [
            'Instalasi & Tuning Stasiun Repeater VHF / UHF (Analog & Digital DMR)',
            'Pengadaan & Pemrograman Handy Talky (HT) dan Radio RIG Base / Mobile',
            'Pembangunan Guy Wire Tower (Triangle) & Self Supporting Tower (SST) Monopole',
            'Sistem Penangkal Petir (Lightning Protector) & Grounding System < 1 Ohm',
        ],
        'docs' => [
            ['title' => 'Instalasi Repeater VHF/UHF & Cavity Duplexer di Shelter Tower', 'location' => 'Perkebunan & Pertambangan Sumsel', 'image' => 'assets/images/slides/telecom-1.svg', 'desc' => 'Perakitan unit repeater, power supply backup, dan tuning frekuensi komunikasi lapangan.'],
            ['title' => 'Pembangunan Tower Radio Komunikasi & Antena Base Station', 'location' => 'Musi Banyuasin & OKI, Sumatera Selatan', 'image' => 'assets/images/slides/telecom-2.svg', 'desc' => 'Pendirian tower triangle guy wire beserta pemasangan antena radio RIG dan penangkal petir.'],
            ['title' => 'Pemrograman Armada Handy Talky (HT) & Radio RIG Operasional', 'location' => 'Palembang & Site Operasional', 'image' => 'assets/images/slides/telecom-3.svg', 'desc' => 'Konfigurasi channel frekuensi, tone squelch, dan uji jangkauan komunikasi antar pos.'],
        ],
    ],
    [
        'key' => 'pabx',
        'code' => 'PABX',
        'number' => 3,
        'title' => 'PABX',
        'short_title' => 'PABX',
        'badge_bg' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
        'summary' => 'Instalasi, pemrograman, dan perawatan sistem telekomunikasi telepon gedung & kantor: Analogue PBX, Hybrid PBX, dan IP-PBX (VoIP SIP Trunk) Panasonic, NEC, & Yeastar.',
        'description' => 'Bidang PABX PT. KGS menyediakan solusi komunikasi suara internal dan eksternal yang efisien bagi perkantoran, perhotelan, rumah sakit, dan perbankan. Kami menangani instalasi sentral PABX mulai dari kapasitas kecil hingga ratusan ekstensi, konfigurasi IVR (Auto Attendant / mesin penjawab otomatis), pembatasan panggilan keluar (toll restriction), billing system per ekstensi, hingga integrasi IP-PBX lintas cabang.',
        'sub_items' => [
            'Instalasi & Pemrograman Sentral Analogue PBX & Hybrid PBX (Panasonic / NEC)',
            'Implementasi IP-PBX, SIP Trunking & Integrasi Telepon Antar Cabang (VoIP)',
            'Konfigurasi Auto Attendant (IVR), Call Forwarding, Hunting Group & Voice Mail',
            'Penarikan Kabel Telepon ITC, Terminasi Box MDF/IDF & Perawatan Berkala',
        ],
        'docs' => [
            ['title' => 'Instalasi Sentral IP-PBX & Hybrid PBX Panasonic', 'location' => 'Perkantoran & Perhotelan Palembang', 'image' => 'assets/images/slides/pbx-1.svg', 'desc' => 'Pemasangan main unit PABX, expansion card ekstensi, dan terminasi MDF ruang panel.'],
            ['title' => 'Distribusi Pesawat Telepon Digital Keyphone & IP Phone', 'location' => 'Rumah Sakit & Instansi Pemerintahan', 'image' => 'assets/images/slides/pbx-2.svg', 'desc' => 'Konfigurasi operator console, penomoran ekstensi ruangan, dan fitur hunting grup.'],
            ['title' => 'Perapihan Box MDF Telepon & Pengujian Jalur Ekstensi', 'location' => 'Palembang, Sumatera Selatan', 'image' => 'assets/images/slides/pbx-3.svg', 'desc' => 'Penataan krone module pada box MDF/IDF dan pengujian kualitas suara setiap ekstensi.'],
        ],
    ],
    [
        'key' => 'cctv',
        'code' => 'CCTV',
        'number' => 4,
        'title' => 'CCTV',
        'short_title' => 'CCTV',
        'badge_bg' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'summary' => 'Pemasangan kamera pengawas IP Camera & HDTVI (Indoor, Outdoor, PTZ Speed Dome, Thermal, ANPR), NVR/DVR penyimpanan terpusat, Video Wall ruang kontrol, dan pemantauan mobile real-time.',
        'description' => 'Bidang CCTV PT. KGS menghadirkan sistem pengawasan visual beresolusi tinggi (2MP/4MP/4K) dengan dukungan fitur Night Vision ColorVu, deteksi pergerakan cerdas (AI Human/Vehicle Detection), dan perekaman 24/7. Instalasi dilakukan menggunakan pipa pelindung conduit standar industri, saklar PoE terkelola, maupun transmisi Fiber Optik untuk area luas seperti pabrik, gudang, jalan raya, dan gedung pemerintahan.',
        'sub_items' => [
            'Instalasi IP Camera PoE & Analog HD Camera (Indoor Dome, Outdoor Bullet & PTZ)',
            'Konfigurasi NVR / DVR Enterprise, Storage RAID & Cloud Remote Viewing',
            'Pembangunan Command Center / Ruang Monitoring Layar Matrix Video Wall',
            'Jaringan CCTV Jarak Jauh Berbasis Fiber Optik & Wireless Outdoor',
        ],
        'docs' => [
            ['title' => 'Instalasi Kamera CCTV Outdoor & PTZ Kawasan Operasional', 'location' => 'Palembang & Sumatera Selatan', 'image' => 'assets/images/slides/security-1.svg', 'desc' => 'Pemasangan kamera outdoor weatherproof IP67 pada tiang dan sudut strategis gedung.'],
            ['title' => 'Setup NVR Rackmount & Layar Monitoring Ruang Sekuriti', 'location' => 'Gedung Kantor & Gudang Logistik', 'image' => 'assets/images/slides/security-2.svg', 'desc' => 'Konfigurasi perekaman 24 jam, manajemen penyimpanan harddisk surveillance, dan tampilan multi-layar.'],
            ['title' => 'Penarikan Jalur Kabel PoE & Conduit Pipa Pelindung CCTV', 'location' => 'Rumah Sakit & Pusat Perbelanjaan', 'image' => 'assets/images/slides/security-3.svg', 'desc' => 'Instalasi rapi menggunakan pipa conduit high-impact dan pengujian sudut pandang kamera.'],
        ],
    ],
    [
        'key' => 'access-door',
        'code' => 'ACCESS',
        'number' => 5,
        'title' => 'Access Door',
        'short_title' => 'Access Door',
        'badge_bg' => 'bg-purple-50 text-purple-700 border-purple-200',
        'summary' => 'Sistem kendali akses pintu keamanan (Access Door Control) berbasis Biometrik Wajah (Face Recognition), Sidik Jari (Fingerprint), Kartu RFID/Mifare, PIN, Magnetic Lock, Drop Bolt, dan Tripod Turnstile.',
        'description' => 'Bidang Access Door PT. KGS memberikan perlindungan akses fisik ke ruangan sensitif seperti ruang server, ruang direksi, laboratorium, gudang penyimpanan, dan lobi gedung. Dilengkapi kunci elektrik (Electromagnetic Lock 600lbs / Electric Drop Bolt), tombol Exit No-Touch inframerah, Emergency Breakglass, backup baterai UPS, serta perangkat lunak pencatatan log keluar-masuk dan absensi karyawan.',
        'sub_items' => [
            'Instalasi Terminal Access Control Face Recognition, Fingerprint & Kartu RFID',
            'Pemasangan Electromagnetic Lock (EM Lock) & Electric Drop Bolt Pintu Kaca/Kayu/Besi',
            'Integrasi Mesin Absensi Terpusat, Software Log Akses & Video Door Phone',
            'Instalasi Tripod Turnstile, Flap Barrier Gate & Emergency Breakglass Release',
        ],
        'docs' => [
            ['title' => 'Pemasangan Access Door Biometrik Wajah & Kartu RFID Ruang Server', 'location' => 'Palembang, Sumatera Selatan', 'image' => 'assets/images/slides/security-2.svg', 'desc' => 'Instalasi reader biometrik di sisi luar dan tombol exit touchless di sisi dalam ruangan.'],
            ['title' => 'Instalasi Electromagnetic Lock & Drop Bolt pada Pintu Kaca Utama', 'location' => 'Kantor Korporasi & Perbankan Sumsel', 'image' => 'assets/images/slides/security-3.svg', 'desc' => 'Pemasangan bracket U/ZL lock presisi dilengkapi power supply access control dengan backup baterai.'],
            ['title' => 'Integrasi Sistem Absensi & Pembatasan Hak Akses Karyawan', 'location' => 'Pabrik & Instansi Pemerintah', 'image' => 'assets/images/slides/security-1.svg', 'desc' => 'Sinkronisasi data pengguna dan jadwal otorisasi pintu melalui jaringan LAN kantor.'],
        ],
    ],
    [
        'key' => 'fire-alarm-pa-nursecall',
        'code' => 'FIRE-PA',
        'number' => 6,
        'title' => 'Fire Alarm, Public Address & Nursecall',
        'short_title' => 'Fire Alarm, Public Address & Nursecall',
        'badge_bg' => 'bg-rose-50 text-rose-700 border-rose-200',
        'summary' => 'Sistem keselamatan gedung terpadu: Fire Alarm System (Detektor Asap & Panas MCFA), Tata Suara Gedung / Public Address (Ceiling Speaker, Horn, Paging), serta Nurse Call System Rumah Sakit.',
        'description' => 'Bidang Fire Alarm, Public Address & Nursecall PT. KGS mengintegrasikan tiga sistem keselamatan dan komunikasi kritikal di dalam gedung: (1) Fire Alarm System Addressable maupun Conventional untuk deteksi dini kebakaran; (2) Public Address & Voice Evacuation System untuk pengumuman informasi maupun panduan evakuasi darurat; serta (3) Nurse Call System (panggilan perawat) kabel maupun digital untuk kamar rawat inap dan IGD rumah sakit.',
        'sub_items' => [
            'Instalasi Panel MCFA Fire Alarm, Smoke Detector, Heat Detector, Bell & Manual Call Point',
            'Instalasi Public Address (Tata Suara): Power Amplifier, Zone Selector, Ceiling & Column Speaker',
            'Instalasi Nurse Call System Rumah Sakit: Master Station, Bedside Call Button, Pull Cord Toilet & Corridor Lamp',
            'Integrasi Otomatis Alarm Kebakaran dengan Pengumuman Evakuasi Suara Gedung',
        ],
        'docs' => [
            ['title' => 'Instalasi Panel MCFA Fire Alarm & Smoke/Heat Detector Gedung', 'location' => 'Gedung Bertingkat & Rumah Sakit Sumsel', 'image' => 'assets/images/slides/security-1.svg', 'desc' => 'Pemasangan detektor asap/panas, indikator lamp, manual push button, dan pengujian sirine alarm.'],
            ['title' => 'Pemasangan Sistem Tata Suara (Public Address) & Paging Microphone', 'location' => 'Perkantoran, Kampus & Fasilitas Publik', 'image' => 'assets/images/slides/pbx-2.svg', 'desc' => 'Instalasi rack amplifier multi-zona, ceiling speaker plafon, dan horn speaker area parkir.'],
            ['title' => 'Instalasi Nurse Call System Kamar Rawat Inap & Stasiun Perawat', 'location' => 'Rumah Sakit & Klinik Kesehatan', 'image' => 'assets/images/slides/pbx-1.svg', 'desc' => 'Pemasangan master unit di meja jaga perawat, tombol panggil pasien di tempat tidur, dan lampu darurat koridor.'],
        ],
    ],
    [
        'key' => 'isp',
        'code' => 'ISP',
        'number' => 7,
        'title' => 'Internet Service Provider',
        'short_title' => 'Internet Service Provider',
        'badge_bg' => 'bg-cyan-50 text-cyan-700 border-cyan-200',
        'summary' => 'Layanan koneksi internet resmi berlisensi Kominfo RI & anggota APJII (KGSNet): Internet Dedicated 1:1, Internet Bisnis, dan Home Internet melalui jaringan Fiber Optic & Wireless.',
        'description' => 'Sebagai Penyelenggara Jasa Akses Internet (ISP) resmi berizin Kominfo RI (Nomor 674/TEL.02.02/2020 & SKLO Nomor 375/TEL.04.02/2020) dengan brand KGSNet, PT. Kreatif Global Solusindo menyediakan konektivitas internet berkecepatan tinggi, latensi rendah, dan dukungan NOC 24/7. KGSNet juga membuka kerjasama kemitraan reseller layanan internet di seluruh Indonesia.',
        'sub_items' => [
            'Internet Dedicated 1:1 Simetris untuk Corporate, Pemerintahan, Rumah Sakit, Kampus & Sekolah',
            'Internet Bisnis Berkecepatan Tinggi (10 Mbps s/d 200 Mbps) untuk Kantor & UMKM',
            'Home Internet Fiber Optic untuk Kebutuhan Rumah Tangga & Keluarga',
            'KGSNet Menerima Kerjasama Kemitraan Reseller Layanan Internet di Seluruh Indonesia',
        ],
        'docs' => [
            ['title' => 'Operasional NOC 24/7 & Core Router Backbone ISP KGSNet', 'location' => 'NOC KGSNet Palembang', 'image' => 'assets/images/slides/isp-1.svg', 'desc' => 'Pemantauan trafik bandwidth real-time, manajemen BGP routing, dan dukungan teknis pelanggan.'],
            ['title' => 'Gelaran Jaringan Fiber Optic FTTH & FTTB Pelanggan KGSNet', 'location' => 'Sumatera Selatan & Sekitarnya', 'image' => 'assets/images/slides/isp-2.svg', 'desc' => 'Instalasi distribusi ODP, penarikan dropcore fiber optik, dan aktivasi ONT pelanggan.'],
            ['title' => 'Instalasi Link Backup Wireless Point-to-Point Pelanggan Dedicated', 'location' => 'Korporasi & Instansi Pemerintah', 'image' => 'assets/images/slides/isp-3.svg', 'desc' => 'Pemasangan antena radio dish PtP untuk redundansi koneksi internet dedicated SLA tinggi.'],
        ],
    ],
];

// Perkaya foto dokumentasi pada 7 Bidang Layanan dengan foto asli dari tabel services & service_images
if (!empty($services) && function_exists('get_service_images')) {
    $bidang_keyword_map = [
        'data-networking' => ['network', 'lan', 'wan', 'fiber', 'router', 'wifi', 'wireless', 'cabling'],
        'radio-komunikasi' => ['radio', 'repeater', 'ht', 'rig', 'tower', 'petir', 'telecom'],
        'pabx' => ['pabx', 'pbx', 'ip-pbx', 'telepon', 'sip'],
        'cctv' => ['cctv', 'kamera', 'camera', 'nvr', 'dvr'],
        'access-door' => ['access', 'door', 'absensi', 'biometrik', 'turnstile', 'rfid'],
        'fire-alarm-pa-nursecall' => ['fire', 'alarm', 'public address', 'tata suara', 'nursecall', 'nurse call', 'speaker'],
        'isp' => ['isp', 'internet', 'kgsnet', 'dedicated', 'broadband', 'ftth'],
    ];
    foreach ($seven_bidang_layanan as &$b_item) {
        $b_key = $b_item['key'] ?? '';
        $kws = $bidang_keyword_map[$b_key] ?? [];
        $matched_docs = [];
        $seen_paths = [];
        foreach ($services as $srv_item) {
            $haystack = strtolower(($srv_item['name'] ?? '') . ' ' . ($srv_item['category_name'] ?? '') . ' ' . ($srv_item['category_code'] ?? '') . ' ' . ($srv_item['summary'] ?? ''));
            $is_match = false;
            foreach ($kws as $kw) {
                if (strpos($haystack, $kw) !== false) {
                    $is_match = true;
                    break;
                }
            }
            if (!$is_match) continue;
            $s_imgs = get_service_images($pdo, (int)($srv_item['id'] ?? 0), $srv_item['main_image'] ?? ($srv_item['image_url'] ?? ''), (string)($srv_item['name'] ?? ''));
            foreach ($s_imgs as $im) {
                $resolved = resolve_image_src($im['image_path'] ?? '', false);
                if ($resolved === '' || isset($seen_paths[$resolved])) continue;
                $seen_paths[$resolved] = true;
                $matched_docs[] = [
                    'title' => !empty($im['caption']) ? $im['caption'] : (string)($srv_item['name'] ?? $b_item['title']),
                    'location' => 'Layanan: ' . (string)($srv_item['name'] ?? $b_item['short_title']),
                    'image' => $resolved,
                    'desc' => (string)($srv_item['summary'] ?? $b_item['summary']),
                ];
            }
        }
        if (!empty($matched_docs)) {
            $b_item['docs'] = array_slice(array_merge($matched_docs, $b_item['docs']), 0, 9);
        }
    }
    unset($b_item);
}
?>

<div class="bg-white border-b border-slate-200 py-10">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <span class="text-xs font-semibold text-blue-600 uppercase tracking-wider block mb-1" data-live-setting="layanan_kicker"><?= e(get_setting($pdo, 'layanan_kicker', '7 Bidang Pekerjaan & Dokumentasi Proyek — Produk & Layanan')) ?></span>
        <h1 class="text-3xl font-extrabold text-slate-900 tracking-tight" data-live-page-slug="layanan" data-live-page-field="title"><?= e(($layanan_page['title'] && $layanan_page['title'] !== 'Katalog Layanan & Solusi Terintegrasi' && $layanan_page['title'] !== '5 Segmen Layanan & Solusi Terintegrasi') ? $layanan_page['title'] : 'Produk & Layanan') ?></h1>
        <p class="text-xs sm:text-sm text-slate-600 mt-2 max-w-3xl" data-live-page-slug="layanan" data-live-page-field="summary">
            Klik pada salah satu dari <strong>7 Bidang Produk &amp; Layanan</strong> di bawah ini untuk melihat penjelasan lengkap jenis bidang tersebut beserta foto-foto dokumentasi pekerjaan kami.
        </p>

        <!-- 7 Bidang Produk & Layanan (Setiap Bidang Dapat Diklik untuk Membuka Penjelasan & Foto Dokumentasi) -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4 mt-8">
            <?php foreach ($seven_bidang_layanan as $b_idx => $bidang): ?>
            <div onclick="window.openKgsBidangModal(<?= (int)$b_idx ?>)" role="button" tabindex="0" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();window.openKgsBidangModal(<?= (int)$b_idx ?>);}" class="bg-slate-50 hover:bg-white rounded-2xl border border-slate-200 hover:border-blue-500 p-5 shadow-2xs hover:shadow-md transition-all cursor-pointer flex flex-col justify-between group">
                <div>
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <span class="px-2.5 py-1 rounded-lg border text-[11px] font-extrabold uppercase <?= e($bidang['badge_bg']) ?>">
                            Bidang <?= (int)$bidang['number'] ?> • <?= e($bidang['code']) ?>
                        </span>
                        <span class="text-xs font-bold text-blue-600 group-hover:translate-x-0.5 transition-transform">Klik Detail &rarr;</span>
                    </div>
                    <h3 class="text-base font-extrabold text-slate-900 group-hover:text-blue-600 transition-colors mb-2">
                        <?= e($bidang['title']) ?>
                    </h3>
                    <p class="text-xs text-slate-600 leading-relaxed mb-3 line-clamp-3">
                        <?= e($bidang['summary']) ?>
                    </p>
                    <ul class="space-y-1 text-[11px] text-slate-700 font-medium">
                        <?php foreach (array_slice($bidang['sub_items'], 0, 3) as $sub): ?>
                        <li class="flex items-start gap-1.5">
                            <span class="text-blue-600 font-bold shrink-0">✓</span>
                            <span class="line-clamp-1"><?= e($sub) ?></span>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <div class="mt-4 pt-3 border-t border-slate-200/80 flex items-center justify-between text-[11px] font-extrabold text-blue-600">
                    <span>📸 Lihat Penjelasan &amp; Foto Dokumentasi</span>
                    <span>&nearr;</span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Modal Interaktif Detail Bidang & Foto Dokumentasi Pekerjaan -->
        <div id="kgsBidangModal" class="hidden fixed inset-0 z-50 bg-slate-950/75 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto" onclick="if(event.target===this) window.closeKgsBidangModal()">
            <div class="bg-white rounded-3xl max-w-4xl w-full max-h-[90vh] overflow-y-auto shadow-2xl border border-slate-200 p-6 sm:p-8 space-y-6 my-auto">
                <div class="flex items-start justify-between gap-4 pb-4 border-b border-slate-200">
                    <div>
                        <span id="kgsBidangModalBadge" class="inline-block px-3 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-extrabold uppercase tracking-wider mb-2">Bidang Layanan</span>
                        <h2 id="kgsBidangModalTitle" class="text-2xl sm:text-3xl font-extrabold text-slate-900">Judul Bidang</h2>
                    </div>
                    <button type="button" onclick="window.closeKgsBidangModal()" class="p-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-sm cursor-pointer shrink-0">✕ Tutup</button>
                </div>

                <!-- Penjelasan Jenis Bidang -->
                <div class="bg-slate-50 rounded-2xl p-5 border border-slate-200 space-y-3">
                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-blue-700">Penjelasan Jenis Bidang &amp; Ruang Lingkup Pekerjaan</h3>
                    <p id="kgsBidangModalDesc" class="text-xs sm:text-sm text-slate-700 leading-relaxed"></p>
                    <ul id="kgsBidangModalSubItems" class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-2 text-xs font-semibold text-slate-800"></ul>
                </div>

                <!-- Foto-Foto Dokumentasi di Bidang Tersebut -->
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-extrabold uppercase tracking-wider text-slate-900">📸 Foto-Foto Dokumentasi Pekerjaan di Bidang Ini</h3>
                        <span class="text-xs font-semibold text-emerald-600">Dokumentasi Lapangan PT. KGS</span>
                    </div>
                    <div id="kgsBidangModalDocs" class="grid grid-cols-1 sm:grid-cols-3 gap-4"></div>
                </div>

                <div class="pt-4 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3">
                    <a id="kgsBidangModalQuoteBtn" href="promo.php" class="px-5 py-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-extrabold shadow-sm transition">
                        Minta Penawaran Harga Bidang Ini &rarr;
                    </a>
                    <button type="button" onclick="window.closeKgsBidangModal()" class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer">
                        Tutup Jendela
                    </button>
                </div>
            </div>
        </div>

        <script>
        (function() {
            var bidangData = <?= json_encode($seven_bidang_layanan, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
            window.openKgsBidangModal = function(idx) {
                var item = bidangData[idx];
                if (!item) return;
                var modal = document.getElementById('kgsBidangModal');
                if (!modal) return;
                document.getElementById('kgsBidangModalBadge').textContent = 'Bidang ' + item.number + ' • ' + item.code;
                document.getElementById('kgsBidangModalTitle').textContent = item.title;
                document.getElementById('kgsBidangModalDesc').textContent = item.description;

                var ul = document.getElementById('kgsBidangModalSubItems');
                ul.innerHTML = '';
                (item.sub_items || []).forEach(function(sub) {
                    var li = document.createElement('li');
                    li.className = 'flex items-start gap-2 bg-white p-2.5 rounded-xl border border-slate-200';
                    li.innerHTML = '<span class="text-blue-600 font-bold">✓</span><span></span>';
                    li.querySelector('span:last-child').textContent = sub;
                    ul.appendChild(li);
                });

                var docsContainer = document.getElementById('kgsBidangModalDocs');
                docsContainer.innerHTML = '';
                (item.docs || []).forEach(function(doc) {
                    var card = document.createElement('div');
                    card.className = 'bg-slate-50 rounded-2xl border border-slate-200 overflow-hidden flex flex-col justify-between';
                    card.innerHTML =
                        '<div>' +
                            '<div class="aspect-16/9 bg-slate-900 overflow-hidden">' +
                                '<img src="" alt="" class="w-full h-full object-cover">' +
                            '</div>' +
                            '<div class="p-4">' +
                                '<h4 class="text-xs font-extrabold text-slate-900 mb-1"></h4>' +
                                '<p class="text-[11px] text-slate-600 leading-relaxed"></p>' +
                            '</div>' +
                        '</div>' +
                        '<div class="px-4 pb-3 pt-2 border-t border-slate-200/70 text-[10px] font-bold text-blue-700"></div>';
                    var imgEl = card.querySelector('img');
                    imgEl.src = doc.image || '';
                    imgEl.alt = doc.title || '';
                    imgEl.onerror = function() {
                        if (this.src.indexOf('googleusercontent.com/d/') !== -1) {
                            var id = this.src.split('/d/')[1].split('=')[0];
                            this.src = 'https://drive.google.com/thumbnail?id=' + id + '&sz=w1200';
                        }
                    };
                    card.querySelector('h4').textContent = doc.title || '';
                    card.querySelector('p').textContent = doc.desc || '';
                    card.querySelector('div:last-child').textContent = '📍 ' + (doc.location || 'Sumatera Selatan');
                    docsContainer.appendChild(card);
                });

                var quoteBtn = document.getElementById('kgsBidangModalQuoteBtn');
                if (quoteBtn) {
                    quoteBtn.href = 'promo.php?layanan=' + encodeURIComponent(item.title);
                }
                modal.classList.remove('hidden');
            };
            window.closeKgsBidangModal = function() {
                var modal = document.getElementById('kgsBidangModal');
                if (modal) modal.classList.add('hidden');
            };
        })();
        </script>

        <!-- Internet Service Provider: Legalitas & 3 Segmen -->
        <div class="mt-6 bg-slate-900 text-white rounded-3xl p-6 sm:p-8 border border-slate-800 shadow-lg space-y-6">
            <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-6 pb-6 border-b border-slate-800">
                <div class="space-y-2 max-w-xl">
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-500/15 border border-emerald-400/30 text-emerald-300 text-xs font-bold uppercase tracking-wider">
                        <span>Internet Service Provider</span>
                    </div>
                    <h3 class="text-2xl font-extrabold tracking-tight">Layanan Internet Resmi Berlisensi Kominfo RI &amp; APJII</h3>
                    <p class="text-xs sm:text-sm text-slate-300 leading-relaxed">
                        Solusi akses internet berkecepatan tinggi melalui jaringan Fiber Optic dan Wireless Point-to-Point untuk 3 segmen utama: Internet Dedicated, Internet Bisnis, dan Home Internet.
                    </p>
                </div>

                <!-- Legalitas ISP -->
                <div class="bg-slate-800/90 border border-slate-700 rounded-2xl p-5 lg:max-w-xl w-full space-y-2.5">
                    <div class="flex items-center gap-2 text-xs font-extrabold uppercase tracking-wider text-amber-300">
                        <span>📜 Legalitas Internet Service Provider:</span>
                    </div>
                    <ul class="space-y-1.5 text-xs text-slate-200 leading-relaxed">
                        <li class="flex items-start gap-2">
                            <span class="text-emerald-400 font-bold shrink-0">–</span>
                            <span>Izin Penyelenggaraan Jasa Telekomunikasi Kominfo RI Nomor ; 674/TEL.02.02/2020 tanggal 19 Agustus 2020,</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="text-emerald-400 font-bold shrink-0">–</span>
                            <span>Surat Keterangan Laik Operasi Kominfo RI Nomor ; 375/TEL.04.02/2020 tanggal 27 Oktober 2020,</span>
                        </li>
                        <li class="flex items-start gap-2">
                            <span class="text-emerald-400 font-bold shrink-0">–</span>
                            <span>NIB (Nomor Induk Berusaha) ; 9120202100598.</span>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- 3 Segmen (Internet Dedicated, Internet Bisnis, Home Internet) -->
            <div>
                <div class="flex items-center justify-between mb-4">
                    <h4 class="text-sm font-extrabold uppercase tracking-wider text-blue-300">
                        3 Segmen Layanan (Internet Dedicated, Internet Bisnis, Home Internet)
                    </h4>
                    <a href="harga.php" class="text-xs font-bold text-emerald-400 hover:text-emerald-300">Lihat Halaman Paket Harga &rarr;</a>
                </div>
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                    <!-- Segmen 1: Internet Dedicated -->
                    <div class="bg-slate-800/75 border border-slate-700 rounded-2xl p-5 flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-2">
                                <span class="px-2.5 py-0.5 rounded-md bg-blue-500/20 text-blue-300 text-[11px] font-bold">Segmen 1</span>
                                <span class="text-[11px] text-emerald-400 font-semibold">Dedicated 1:1</span>
                            </div>
                            <h5 class="text-lg font-extrabold text-white mb-1"><a href="detail-layanan.php?slug=internet-dedicated" class="hover:text-blue-400 transition">Internet Dedicated &nearr;</a></h5>
                            <p class="text-xs text-slate-400 mb-4">Koneksi dedicated simetris untuk UMKM, Sekolah, dan Corporate.</p>
                            <div class="space-y-2">
                                <div class="bg-slate-900/90 border border-slate-700/80 rounded-xl p-3 flex items-center justify-between gap-2 text-xs">
                                    <div>
                                        <span class="font-extrabold text-white block">10 Mbps</span>
                                        <span class="text-[11px] text-emerald-300">Kebutuhan UMKM</span>
                                    </div>
                                    <div class="text-right font-bold text-blue-300">Harga Perbulan mulai 3.500.000</div>
                                </div>
                                <div class="bg-slate-900/90 border border-slate-700/80 rounded-xl p-3 flex items-center justify-between gap-2 text-xs">
                                    <div>
                                        <span class="font-extrabold text-white block">10 Mbps</span>
                                        <span class="text-[11px] text-emerald-300">Kebutuhan Sekolah</span>
                                    </div>
                                    <div class="text-right font-bold text-blue-300">Harga Perbulan mulai 1.750.000</div>
                                </div>
                                <div class="bg-slate-900/90 border border-slate-700/80 rounded-xl p-3 flex items-center justify-between gap-2 text-xs">
                                    <div>
                                        <span class="font-extrabold text-white block">10 Mbps</span>
                                        <span class="text-[11px] text-emerald-300">Kebutuhan Corporate</span>
                                    </div>
                                    <div class="text-right font-bold text-blue-300">Harga Perbulan mulai 1.750.000</div>
                                </div>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-2 mt-4">
                            <a href="detail-layanan.php?slug=internet-dedicated" class="py-2.5 bg-slate-700 hover:bg-slate-600 text-white text-xs font-bold rounded-xl transition text-center block">Detail Layanan</a>
                            <a href="kontak.php?layanan=Internet+Dedicated#konsultasi" class="py-2.5 bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold rounded-xl transition text-center block">Pesan Sekarang &rarr;</a>
                        </div>
                    </div>

                    <!-- Segmen 2: Internet Bisnis -->
                    <div class="bg-slate-800/75 border border-slate-700 rounded-2xl p-5 flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-2">
                                <span class="px-2.5 py-0.5 rounded-md bg-blue-500/20 text-blue-300 text-[11px] font-bold">Segmen 2</span>
                                <span class="text-[11px] text-emerald-400 font-semibold">10 – 200 Mbps</span>
                            </div>
                            <h5 class="text-lg font-extrabold text-white mb-1"><a href="detail-layanan.php?slug=internet-bisnis" class="hover:text-blue-400 transition">Internet Bisnis &nearr;</a></h5>
                            <p class="text-xs text-slate-400 mb-4">Koneksi internet bisnis stabil dan cepat untuk kantor &amp; tempat usaha.</p>
                            <div class="space-y-2">
                                <?php
                                $bisnis_tiers = [
                                    ['10 Mbps', 'Rp. 407.000 / bulan'],
                                    ['20 Mbps', 'Rp. 431.000 / bulan'],
                                    ['30 Mbps', 'Rp. 453.000 / bulan'],
                                    ['40 Mbps', 'Rp. 477.000 / bulan'],
                                    ['50 Mbps', 'Rp. 511.000 / bulan'],
                                    ['100 Mbps', 'Rp. 1.050.000 / bulan'],
                                    ['200 Mbps', 'Rp. 1.560.000 / bulan'],
                                ];
                                foreach ($bisnis_tiers as $bt): ?>
                                <div class="bg-slate-900/90 border border-slate-700/80 rounded-xl px-3 py-2 flex items-center justify-between gap-2 text-xs">
                                    <span class="font-extrabold text-white"><?= e($bt[0]) ?></span>
                                    <span class="font-bold text-blue-300"><?= e($bt[1]) ?></span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-2 mt-4">
                            <a href="detail-layanan.php?slug=internet-bisnis" class="py-2.5 bg-slate-700 hover:bg-slate-600 text-white text-xs font-bold rounded-xl transition text-center block">Detail Layanan</a>
                            <a href="kontak.php?layanan=Internet+Bisnis#konsultasi" class="py-2.5 bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold rounded-xl transition text-center block">Pesan Sekarang &rarr;</a>
                        </div>
                    </div>

                    <!-- Segmen 3: Home Internet -->
                    <div class="bg-slate-800/75 border border-slate-700 rounded-2xl p-5 flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-2">
                                <span class="px-2.5 py-0.5 rounded-md bg-blue-500/20 text-blue-300 text-[11px] font-bold">Segmen 3</span>
                                <span class="text-[11px] text-emerald-400 font-semibold">Home Fiber</span>
                            </div>
                            <h5 class="text-lg font-extrabold text-white mb-1"><a href="detail-layanan.php?slug=home-internet" class="hover:text-blue-400 transition">Home Internet &nearr;</a></h5>
                            <p class="text-xs text-slate-400 mb-4">Internet rumah tangga nyaman untuk keluarga dari 5 hingga 20 perangkat.</p>
                            <div class="space-y-2">
                                <?php
                                $home_tiers = [
                                    ['10 Mbps', 'Rp. 252.000 / bulan', 'Optiman di 5 Perangkat'],
                                    ['20 Mbps', 'Rp. 276.000 / bulan', 'Optiman di 7 Perangkat'],
                                    ['30 Mbps', 'Rp. 298.000 / bulan', 'Optiman di 9 Perangkat'],
                                    ['50 Mbps', 'Rp. 450.000 / bulan', 'Optiman di 12 Perangkat'],
                                    ['100 Mbps', 'Rp. 710.000 / bulan', 'Optiman di 15 Perangkat'],
                                    ['200 Mbps', 'Rp. 1.100.000 / bulan', 'Optiman di 20 Perangkat'],
                                ];
                                foreach ($home_tiers as $ht): ?>
                                <div class="bg-slate-900/90 border border-slate-700/80 rounded-xl p-2.5 flex items-center justify-between gap-2 text-xs">
                                    <div>
                                        <span class="font-extrabold text-white block"><?= e($ht[0]) ?></span>
                                        <span class="text-[11px] text-emerald-300"><?= e($ht[2]) ?></span>
                                    </div>
                                    <span class="font-bold text-blue-300"><?= e($ht[1]) ?></span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-2 mt-4">
                            <a href="detail-layanan.php?slug=home-internet" class="py-2.5 bg-slate-700 hover:bg-slate-600 text-white text-xs font-bold rounded-xl transition text-center block">Detail Layanan</a>
                            <a href="kontak.php?layanan=Home+Internet#konsultasi" class="py-2.5 bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold rounded-xl transition text-center block">Pesan Sekarang &rarr;</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Segment Filter Tabs -->
        <div id="daftar-layanan" class="flex flex-wrap items-center gap-1.5 mt-8 scroll-mt-24">
            <a href="layanan.php#daftar-layanan" class="px-3.5 py-1.5 text-xs font-semibold rounded-lg transition <?= empty($cat_code) ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
                Semua Product &amp; Service
            </a>
            <?php foreach ($all_categories as $c): ?>
            <a href="layanan.php?cat=<?= urlencode($c['code']) ?>#daftar-layanan" class="px-3.5 py-1.5 text-xs font-semibold rounded-lg transition <?= ($cat_code === $c['code']) ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
                <span data-live-record="service_categories:<?= (int)$c['id'] ?>:name"><?= e($c['name']) ?></span>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        <?php foreach ($services as $srv):
            $srv_slug = (string)($srv['slug'] ?? '');
            $srv_fallback = !empty($srv['main_image']) ? $srv['main_image'] : ($srv['image_url'] ?? '');
            $srv_images = function_exists('get_service_images')
                ? get_service_images($pdo, (int)($srv['id'] ?? 0), $srv_fallback, (string)($srv['name'] ?? ''))
                : (!empty($srv_fallback) ? [['image_path' => $srv_fallback, 'caption' => $srv['name'] ?? '']] : []);
            $srv_cover_raw = !empty($srv_images) ? $srv_images[0]['image_path'] : $srv_fallback;
            $srv_img = $srv_cover_raw !== '' ? resolve_image_src($srv_cover_raw, false) : '';
            $srv_img_count = count($srv_images);
        ?>
        <div class="bg-white rounded-xl border border-slate-200 p-6 flex flex-col justify-between hover:shadow-md hover:border-blue-300 transition group">
            <div>
                <?php if (!empty($srv_img)): ?>
                    <a href="detail-layanan.php?slug=<?= urlencode($srv_slug) ?>" class="relative block aspect-16/9 -mx-6 -mt-6 mb-4 bg-slate-900 overflow-hidden rounded-t-xl">
                        <img src="<?= e($srv_img) ?>" alt="<?= e($srv['name']) ?>" width="640" height="360" loading="lazy" decoding="async" data-live-img="service_image:<?= (int)($srv['id'] ?? 0) ?>" onerror="if(this.src.indexOf('googleusercontent.com/d/')!==-1){var id=this.src.split('/d/')[1].split('=')[0];this.src='https://drive.google.com/thumbnail?id='+id+'&sz=w1200';}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                        <?php if ($srv_img_count > 1): ?>
                            <span class="absolute top-2.5 right-2.5 px-2.5 py-1 rounded-full bg-slate-950/75 text-white text-[10px] font-bold backdrop-blur-xs border border-white/20">
                                🖼️ <?= $srv_img_count ?> Foto
                            </span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
                <div class="flex items-center justify-between text-xs text-slate-500 mb-2">
                    <span class="font-semibold text-blue-600"><?= e($srv['category_name'] ?? 'Solusi Terintegrasi') ?></span>
                    <span class="text-emerald-700 font-medium text-[11px]">✓ Standar Teruji</span>
                </div>
                <h3 class="text-base font-bold text-slate-900 mb-2 leading-snug">
                    <a href="detail-layanan.php?slug=<?= urlencode($srv_slug) ?>" class="hover:text-blue-600 transition-colors" data-live-record="services:<?= (int)($srv['id'] ?? 0) ?>:name"><?= e($srv['name']) ?></a>
                </h3>
                <p class="text-xs text-slate-600 leading-relaxed mb-4" data-live-record="services:<?= (int)($srv['id'] ?? 0) ?>:summary"><?= e($srv['summary'] ?? '') ?></p>
                <?php if ($srv_img_count > 1): ?>
                    <div class="flex items-center gap-1.5 mb-4">
                        <?php foreach (array_slice($srv_images, 0, 4) as $th):
                            $th_src = resolve_image_src($th['image_path'], false);
                        ?>
                            <a href="detail-layanan.php?slug=<?= urlencode($srv_slug) ?>" class="w-10 h-10 rounded-lg overflow-hidden border border-slate-200 hover:border-blue-500 shrink-0 bg-slate-100">
                                <img src="<?= e($th_src) ?>" alt="" loading="lazy" onerror="if(this.src.indexOf('googleusercontent.com/d/')!==-1){var id=this.src.split('/d/')[1].split('=')[0];this.src='https://drive.google.com/thumbnail?id='+id+'&sz=w400';}" class="w-full h-full object-cover">
                            </a>
                        <?php endforeach; ?>
                        <?php if ($srv_img_count > 4): ?>
                            <a href="detail-layanan.php?slug=<?= urlencode($srv_slug) ?>" class="h-10 px-2 rounded-lg bg-slate-100 hover:bg-blue-50 border border-slate-200 text-[10px] font-bold text-blue-600 flex items-center justify-center shrink-0">
                                +<?= $srv_img_count - 4 ?>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="pt-4 border-t border-slate-100 flex items-center justify-between text-xs">
                <a href="detail-layanan.php?slug=<?= urlencode($srv_slug) ?>" class="font-semibold text-blue-600 hover:underline">
                    Detail Spesifikasi<?= $srv_img_count > 1 ? ' &amp; Galeri' : '' ?> &rarr;
                </a>
                <a href="kontak.php?layanan=<?= urlencode($srv['name']) ?>#konsultasi" class="text-slate-600 hover:text-slate-900 font-medium">
                    Minta Penawaran
                </a>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
