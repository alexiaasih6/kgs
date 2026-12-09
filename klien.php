<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

if (function_exists('ensure_clients_table')) {
    ensure_clients_table($pdo);
}
if (function_exists('ensure_client_images_table')) {
    ensure_client_images_table($pdo);
}

$klien_page = get_page_by_slug($pdo, 'klien');
$page_title = (!empty($klien_page['meta_title']) ? $klien_page['meta_title'] : ($klien_page['title'] ?: 'Klien & Sektor Industri Mitra')) . ' - PT. Kreatif Global Solusindo';
$page_description = !empty($klien_page['meta_description']) ? $klien_page['meta_description'] : ($klien_page['summary'] ?: 'Daftar klien dan mitra industri PT. Kreatif Global Solusindo (KGS) dari sektor BUMN, perbankan, rumah sakit, perhotelan, pendidikan, pertambangan, dan maritim.');

$sectors = get_client_sectors($pdo);
$clients_db = [];
try {
    $clients_db = $pdo->query("SELECT * FROM clients ORDER BY id DESC")->fetchAll();
} catch (Exception $e) {
    $clients_db = [];
}

$solution_categories = [];
foreach ($clients_db as $row) {
    $sc = trim((string)($row['service_category'] ?? ''));
    if ($sc !== '' && !in_array($sc, $solution_categories, true)) {
        $solution_categories[] = $sc;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- Page Header -->
<section class="bg-slate-900 text-white py-16 border-b border-slate-800 relative overflow-hidden">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-3 py-1 rounded-full bg-blue-500/15 border border-blue-400/30 text-blue-300 font-bold text-xs uppercase tracking-widest inline-block" data-live-setting="klien_badge"><?= e(get_setting($pdo, 'klien_badge', 'CLIENT Portofolio & Pengalaman Lapangan')) ?></span>
                    <span class="text-slate-500">·</span>
                    <span class="text-xs font-semibold text-emerald-300">Rekam Jejak Nyata &amp; Klien Terdaftar</span>
                </div>
                <h1 data-live-page-slug="klien" data-live-page-field="title" class="text-3xl sm:text-4xl font-extrabold mt-3 tracking-tight"><?= e($klien_page['title'] ?: 'Portofolio Proyek & Klien Korporasi') ?></h1>
            </div>
            <?php if (!empty($_SESSION['admin_logged_in'])): ?>
                <div class="flex flex-wrap gap-2">
                    <a href="admin/klien.php" class="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs shadow transition">+ Kelola Klien &amp; Upload Foto</a>
                    <a href="admin/bagian-halaman.php?tab=klien_sektor" class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow transition">+ Kelola 6 Sektor Industri</a>
                </div>
            <?php endif; ?>
        </div>
        <div class="space-y-3 text-slate-300 text-sm sm:text-base mt-4 max-w-4xl leading-relaxed">
            <p data-live-page-slug="klien" data-live-page-field="summary">
                <?= e($klien_page['summary'] ?: 'Sejak 1997, banyak pekerjaan yang telah dilakukan, baik terhadap konsumen perorangan, badan usaha, instansi pemerintah maupun BUMN. Ruang layanan pun tidak terbatas di kota Palembang, melainkan juga sampai seluruh kabupaten/kota di provinsi Sumatera Selatan hingga keprovinsi lain seperti Bangka Belitung, Jambi, Riau, Sumatera Barat, Sumatera Utara, Lampung, Bengkulu, Kalimantan Barat, Kalimantan Timur, Bekasi dan Jakarta.') ?>
            </p>
            <p>
                Polahubungan yang sehat tidak saja dikembangkan dalam lingkungan internal, namun juga terhadap lingkungan eksternal. Pesaing tidak dianggap sebagai pesaing, melainkan sebagai mitra atau partner. Client atau konsumen tidak dianggap sebagai objek, melainkan sebagai Stakeholders. Karena dengan dukungan dari rekan konsumenlah, perusahaan dapat bertahan dan berkembang hingga saat ini. Halaman berikut, adalah beberapa client dan pekerjaan sesuai keahlian yang telah dikerjakan ;
            </p>
        </div>

        <!-- Executive B2B Metrics Strip -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mt-10 pt-8 border-t border-slate-800/90">
            <div class="p-4 rounded-2xl bg-slate-800/60 border border-slate-700/70">
                <div class="text-2xl font-extrabold text-white"><?= count($clients_db) > 0 ? count($clients_db) . '+' : '100+' ?></div>
                <div class="text-xs text-slate-400 mt-0.5">Entitas Klien BUMN, Swasta &amp; Instansi</div>
            </div>
            <div class="p-4 rounded-2xl bg-slate-800/60 border border-slate-700/70">
                <div class="text-2xl font-extrabold text-blue-400"><?= count($sectors) ?: 6 ?> Sektor</div>
                <div class="text-xs text-slate-400 mt-0.5">Industri Strategis Terlayani</div>
            </div>
            <div class="p-4 rounded-2xl bg-slate-800/60 border border-slate-700/70">
                <div class="text-2xl font-extrabold text-emerald-400">Sejak 1997</div>
                <div class="text-xs text-slate-400 mt-0.5">Rekam Jejak &amp; Dedikasi Teknis</div>
            </div>
            <div class="p-4 rounded-2xl bg-slate-800/60 border border-slate-700/70">
                <div class="text-2xl font-extrabold text-amber-400">SLA 99.5%</div>
                <div class="text-xs text-slate-400 mt-0.5">Dukungan NOC &amp; Teknisi Bersertifikasi</div>
            </div>
        </div>
    </div>
</section>

<!-- Direktori Klien B2B Profesional dengan Foto/Logo & Filter Interaktif -->
<section class="py-16 bg-slate-50">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-14">

        <?php if (!empty($clients_db)): ?>
        <div class="space-y-6">
            <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4">
                <div>
                    <span class="text-xs font-extrabold uppercase tracking-wider text-blue-600">Portofolio Klien Terverifikasi</span>
                    <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 mt-1">Daftar Klien &amp; Dokumentasi Mitra B2B</h2>
                    <p class="text-xs sm:text-sm text-slate-600 mt-1">Filter berdasarkan solusi teknis atau cari nama perusahaan/instansi yang telah bekerja sama dengan PT. KGS.</p>
                </div>

                <!-- Pencarian Cepat Klien -->
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 w-full lg:w-auto">
                    <div class="relative w-full sm:w-72">
                        <input type="search" id="clientSearchInput" placeholder="Cari nama klien, sektor, lokasi..." class="w-full pl-9 pr-4 py-2.5 rounded-xl border border-slate-300 bg-white text-xs text-slate-800 focus:outline-none focus:border-blue-600 shadow-2xs">
                        <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 103.5 10.5a7.5 7.5 0 0013.15 6.15z"/></svg>
                    </div>
                </div>
            </div>

            <!-- Filter Kategori Solusi -->
            <div class="flex flex-wrap items-center gap-2" id="clientCategoryFilters">
                <button type="button" data-filter-cat="all" class="client-filter-btn px-3.5 py-2 rounded-xl text-xs font-bold bg-blue-600 text-white shadow-xs transition cursor-pointer">
                    Semua Klien (<?= count($clients_db) ?>)
                </button>
                <?php foreach ($solution_categories as $sol_cat): ?>
                    <button type="button" data-filter-cat="<?= e($sol_cat) ?>" class="client-filter-btn px-3.5 py-2 rounded-xl text-xs font-semibold bg-white border border-slate-200 text-slate-700 hover:border-blue-400 transition cursor-pointer">
                        <?= e($sol_cat) ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <!-- Grid Kartu Klien Profesional -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5" id="clientCardsGrid">
                <?php foreach ($clients_db as $cl):
                    $cl_fallback = trim((string)($cl['image_url'] ?? ($cl['logo_url'] ?? '')));
                    $cl_images = function_exists('get_client_images')
                        ? get_client_images($pdo, (int)$cl['id'], $cl_fallback, (string)$cl['name'])
                        : ($cl_fallback !== '' ? [['image_path' => $cl_fallback, 'caption' => $cl['name']]] : []);
                    $cl_gallery_js = [];
                    foreach ($cl_images as $gi => $im) {
                        $r_src = resolve_image_src((string)($im['image_path'] ?? ''), false);
                        if ($r_src !== '') {
                            $cl_gallery_js[] = [
                                'src' => $r_src,
                                'caption' => (string)($im['caption'] ?: ($cl['name'] . ' — Dokumentasi ' . ($gi + 1))),
                            ];
                        }
                    }
                    $cl_img = !empty($cl_gallery_js) ? $cl_gallery_js[0]['src'] : '';
                    $cl_img_count = count($cl_gallery_js);
                    $cl_gallery_json = htmlspecialchars((string)json_encode($cl_gallery_js, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    $cl_web = trim((string)($cl['website_url'] ?? ''));
                    $cl_cat = trim((string)($cl['category'] ?: 'Korporasi & Instansi'));
                    $cl_sol = trim((string)($cl['service_category'] ?: 'Infrastruktur IT & Telekomunikasi'));
                    $cl_loc = trim((string)($cl['location'] ?: 'Sumatera Selatan'));
                    $clean_title = preg_replace('/^(PT\.|CV\.|RS\.|RSUD|BANK|PERUMDA)\s*/i', '', trim((string)$cl['name']));
                    $words = preg_split('/\s+/', trim((string)$clean_title));
                    $monogram = strtoupper(substr($words[0] ?? 'K', 0, 1) . substr($words[1] ?? ($words[0] ?? 'G'), isset($words[1]) ? 0 : 1, 1));
                ?>
                <div class="client-card-item group bg-white rounded-2xl border border-slate-200 hover:border-blue-400 hover:shadow-md transition-all duration-200 overflow-hidden flex flex-col justify-between"
                     data-client-cat="<?= e($cl_sol) ?>"
                     data-client-search="<?= e(strtolower($cl['name'] . ' ' . $cl_cat . ' ' . $cl_sol . ' ' . $cl_loc)) ?>">

                    <?php if ($cl_img !== ''): ?>
                        <div onclick="window.openKgsClientGallery(this, 0)" data-client-name="<?= e($cl['name']) ?>" data-client-gallery="<?= $cl_gallery_json ?>" class="relative h-44 w-full bg-slate-100 border-b border-slate-100 flex items-center justify-center p-4 overflow-hidden cursor-zoom-in">
                            <img src="<?= e($cl_img) ?>" alt="<?= e($cl['name']) ?>" onerror="if(this.src.indexOf('googleusercontent.com/d/')!==-1){var id=this.src.split('/d/')[1].split('=')[0];this.src='https://drive.google.com/thumbnail?id='+id+'&sz=w1000';}" class="max-h-full max-w-full object-contain group-hover:scale-105 transition-transform duration-300">
                            <span class="absolute top-3 right-3 px-2.5 py-1 rounded-full bg-emerald-500/95 text-slate-950 font-extrabold text-[10px] shadow-xs">
                                ✓ Mitra Terverifikasi
                            </span>
                            <?php if ($cl_img_count > 1): ?>
                                <span class="absolute bottom-2.5 right-2.5 px-2.5 py-1 rounded-full bg-slate-900/85 text-white text-[10px] font-bold">
                                    🖼️ <?= $cl_img_count ?> Foto
                                </span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div class="p-5 flex-1 flex flex-col justify-between space-y-4">
                        <div class="space-y-3">
                            <div class="flex items-start gap-3.5">
                                <?php if ($cl_img === ''): ?>
                                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-blue-600 to-slate-900 text-white font-extrabold text-sm flex items-center justify-center shrink-0 shadow-xs">
                                        <?= e($monogram) ?>
                                    </div>
                                <?php endif; ?>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-2 mb-1">
                                        <span class="px-2.5 py-0.5 rounded-md bg-blue-50 text-blue-700 font-bold text-[11px] truncate" data-live-record="clients:<?= (int)$cl['id'] ?>:category">
                                            <?= e($cl_cat) ?>
                                        </span>
                                        <?php if ($cl_img === ''): ?>
                                            <span class="text-[11px] font-bold text-emerald-600 shrink-0">✓ Terverifikasi</span>
                                        <?php endif; ?>
                                    </div>
                                    <h3 class="text-base font-extrabold text-slate-900 leading-snug group-hover:text-blue-600 transition-colors" data-live-record="clients:<?= (int)$cl['id'] ?>:name">
                                        <?= e($cl['name']) ?>
                                    </h3>
                                    <div class="flex items-center gap-1.5 text-xs text-slate-500 mt-1">
                                        <span>📍</span>
                                        <span data-live-record="clients:<?= (int)$cl['id'] ?>:location"><?= e($cl_loc) ?></span>
                                    </div>
                                </div>
                            </div>

                            <?php if ($cl_img_count > 1): ?>
                                <div class="flex items-center gap-1.5 pt-1">
                                    <?php foreach (array_slice($cl_gallery_js, 0, 4) as $g_idx => $g_item): ?>
                                        <button type="button" onclick="window.openKgsClientGallery(this, <?= $g_idx ?>)" data-client-name="<?= e($cl['name']) ?>" data-client-gallery="<?= $cl_gallery_json ?>" title="<?= e($g_item['caption']) ?>" class="w-10 h-10 rounded-lg overflow-hidden border border-slate-200 hover:border-blue-500 bg-slate-50 shrink-0 cursor-pointer">
                                            <img src="<?= e($g_item['src']) ?>" alt="<?= e($g_item['caption']) ?>" loading="lazy" onerror="if(this.src.indexOf('googleusercontent.com/d/')!==-1){var id=this.src.split('/d/')[1].split('=')[0];this.src='https://drive.google.com/thumbnail?id='+id+'&sz=w400';}" class="w-full h-full object-cover">
                                        </button>
                                    <?php endforeach; ?>
                                    <?php if ($cl_img_count > 4): ?>
                                        <button type="button" onclick="window.openKgsClientGallery(this, 4)" data-client-name="<?= e($cl['name']) ?>" data-client-gallery="<?= $cl_gallery_json ?>" class="h-10 px-2 rounded-lg bg-slate-100 hover:bg-blue-50 border border-slate-200 text-[10px] font-bold text-blue-600 cursor-pointer">
                                            +<?= $cl_img_count - 4 ?>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="pt-3.5 border-t border-slate-100 flex items-center justify-between gap-2 text-xs">
                            <div class="min-w-0">
                                <span class="text-[10px] uppercase tracking-wider font-bold text-slate-400 block">Implementasi Solusi KGS</span>
                                <span class="font-bold text-slate-800 truncate block" data-live-record="clients:<?= (int)$cl['id'] ?>:service_category"><?= e($cl_sol) ?></span>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <?php if ($cl_img_count > 0): ?>
                                    <button type="button" onclick="window.openKgsClientGallery(this, 0)" data-client-name="<?= e($cl['name']) ?>" data-client-gallery="<?= $cl_gallery_json ?>" class="px-2.5 py-1.5 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 font-bold text-[11px] cursor-pointer transition">
                                        Galeri (<?= $cl_img_count ?>)
                                    </button>
                                <?php endif; ?>
                                <?php if ($cl_web !== ''): ?>
                                    <a href="<?= e(sanitize_nav_url($cl_web)) ?>" target="_blank" rel="noopener noreferrer" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-blue-50 text-blue-600 font-bold text-[11px] transition">
                                        Detail &nearr;
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <div id="clientEmptyState" class="hidden p-10 text-center bg-white rounded-2xl border border-dashed border-slate-300 text-sm text-slate-500">
                Tidak ditemukan data klien yang cocok dengan kata kunci pencarian Anda.
            </div>
        </div>
        <?php endif; ?>

        <!-- Daftar Klien Berdasarkan 6 Sektor Industri (Dinamis dari Tabel `client_sectors`) -->
        <div class="space-y-6 pt-6 border-t border-slate-200">
            <div>
                <span class="text-xs font-extrabold uppercase tracking-wider text-blue-600">Cakupan Lintas Sektor</span>
                <h2 class="text-2xl font-extrabold text-slate-900 mt-1">Pengelompokan Klien Berdasarkan 6 Sektor Industri Utama</h2>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <?php foreach ($sectors as $sec): 
                    $badge_bg = 'bg-blue-50 text-blue-700';
                    if ($sec['badge_color'] === 'emerald') $badge_bg = 'bg-emerald-50 text-emerald-700';
                    elseif ($sec['badge_color'] === 'amber') $badge_bg = 'bg-amber-50 text-amber-700';
                    elseif ($sec['badge_color'] === 'purple') $badge_bg = 'bg-purple-50 text-purple-700';
                    elseif ($sec['badge_color'] === 'cyan') $badge_bg = 'bg-cyan-50 text-cyan-700';
                    elseif ($sec['badge_color'] === 'rose') $badge_bg = 'bg-rose-50 text-rose-700';

                    $sector_clients = array_filter(array_map('trim', explode("\n", (string)$sec['client_list'])));
                ?>
                    <div class="bg-white rounded-2xl p-7 border border-slate-200 shadow-xs">
                        <span class="px-3 py-1 <?= $badge_bg ?> font-bold text-xs rounded-md" data-live-record="client_sectors:<?= (int)$sec['id'] ?>:badge_label"><?= e($sec['badge_label']) ?></span>
                        <h3 class="text-lg font-extrabold text-slate-900 mt-3 mb-3" data-live-record="client_sectors:<?= (int)$sec['id'] ?>:sector_title"><?= e($sec['sector_title']) ?></h3>
                        <div class="text-xs text-slate-600 leading-relaxed whitespace-pre-line" data-live-record="client_sectors:<?= (int)$sec['id'] ?>:client_list"><?= e(implode("\n", array_map(function($cl) { return '• ' . ltrim($cl, '•- '); }, $sector_clients))) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Ringkasan Portofolio Terkait -->
        <div class="bg-slate-900 text-white rounded-2xl p-8 flex flex-col md:flex-row items-center justify-between gap-6">
            <div>
                <h3 class="text-xl font-extrabold" data-live-setting="klien_cta_title"><?= e(get_setting($pdo, 'klien_cta_title', 'Ingin Melihat Bukti Dokumentasi Pekerjaan Lapangan Kami?')) ?></h3>
                <p class="text-xs text-slate-300 mt-1" data-live-setting="klien_cta_desc"><?= e(get_setting($pdo, 'klien_cta_desc', 'Lihat foto fabrikasi tower guywire, hasil uji Digital Earth Tester grounding < 2 Ohm, dan instalasi perangkat di halaman Portofolio.')) ?></p>
            </div>
            <a href="portofolio.php" class="px-6 py-3 bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs rounded-xl shrink-0 transition">Buka Halaman Portofolio &rarr;</a>
        </div>
    </div>
</section>

<!-- Lightbox Galeri Multi-Foto Klien -->
<div id="kgsClientGalleryModal" class="fixed inset-0 z-50 hidden bg-slate-950/90 backdrop-blur-md flex-col justify-between p-4 sm:p-6 select-none" onclick="if(event.target===this) window.closeKgsClientGallery()">
    <div class="flex items-center justify-between gap-4 text-white max-w-5xl w-full mx-auto">
        <div class="flex items-center gap-3">
            <span id="kgsClientGalCounter" class="px-3 py-1 rounded-full bg-blue-600 text-xs font-extrabold">1 / 1</span>
            <span id="kgsClientGalTitle" class="text-sm font-bold text-slate-100 truncate">Galeri Klien</span>
        </div>
        <button type="button" onclick="window.closeKgsClientGallery()" class="px-3.5 py-1.5 rounded-xl bg-slate-800 hover:bg-red-600 text-white text-xs font-bold border border-slate-700 cursor-pointer">
            ✕ Tutup
        </button>
    </div>

    <div class="relative flex-1 flex items-center justify-center my-4 max-w-5xl w-full mx-auto">
        <button type="button" id="kgsClientGalPrev" onclick="window.stepKgsClientGallery(-1)" class="absolute left-2 z-10 w-10 h-10 rounded-full bg-slate-900/80 hover:bg-blue-600 text-white border border-white/20 flex items-center justify-center cursor-pointer">❮</button>
        <img id="kgsClientGalImg" src="" alt="" onerror="if(this.src.indexOf('googleusercontent.com/d/')!==-1){var id=this.src.split('/d/')[1].split('=')[0];this.src='https://drive.google.com/thumbnail?id='+id+'&sz=w1600';}" class="max-h-[70vh] max-w-full object-contain rounded-xl shadow-2xl">
        <button type="button" id="kgsClientGalNext" onclick="window.stepKgsClientGallery(1)" class="absolute right-2 z-10 w-10 h-10 rounded-full bg-slate-900/80 hover:bg-blue-600 text-white border border-white/20 flex items-center justify-center cursor-pointer">❯</button>
    </div>

    <div class="max-w-3xl w-full mx-auto text-center space-y-3">
        <p id="kgsClientGalCaption" class="text-sm font-semibold text-slate-200"></p>
        <div id="kgsClientGalThumbs" class="flex items-center justify-center gap-2 overflow-x-auto pb-1"></div>
    </div>
</div>

<script>
(function() {
    var searchInp = document.getElementById('clientSearchInput');
    var filterBtns = document.querySelectorAll('.client-filter-btn');
    var cards = document.querySelectorAll('.client-card-item');
    var emptyState = document.getElementById('clientEmptyState');
    var activeCat = 'all';

    function filterClients() {
        var q = searchInp ? searchInp.value.trim().toLowerCase() : '';
        var visibleCount = 0;
        cards.forEach(function(card) {
            var cat = card.getAttribute('data-client-cat') || '';
            var hay = card.getAttribute('data-client-search') || '';
            var matchCat = (activeCat === 'all' || cat === activeCat);
            var matchQ = (q === '' || hay.indexOf(q) !== -1);
            if (matchCat && matchQ) {
                card.classList.remove('hidden');
                visibleCount++;
            } else {
                card.classList.add('hidden');
            }
        });
        if (emptyState) {
            emptyState.classList.toggle('hidden', visibleCount > 0);
        }
    }

    if (searchInp) {
        searchInp.addEventListener('input', filterClients);
    }

    filterBtns.forEach(function(btn) {
        btn.addEventListener('click', function() {
            activeCat = btn.getAttribute('data-filter-cat') || 'all';
            filterBtns.forEach(function(b) {
                var isAct = (b === btn);
                b.className = isAct
                    ? 'client-filter-btn px-3.5 py-2 rounded-xl text-xs font-bold bg-blue-600 text-white shadow-xs transition cursor-pointer'
                    : 'client-filter-btn px-3.5 py-2 rounded-xl text-xs font-semibold bg-white border border-slate-200 text-slate-700 hover:border-blue-400 transition cursor-pointer';
            });
            filterClients();
        });
    });

    // Client Gallery Lightbox
    var currentGallery = [];
    var currentGalIdx = 0;
    var modal = document.getElementById('kgsClientGalleryModal');

    function renderClientGallery() {
        if (!currentGallery.length) return;
        if (currentGalIdx < 0) currentGalIdx = currentGallery.length - 1;
        if (currentGalIdx >= currentGallery.length) currentGalIdx = 0;
        var item = currentGallery[currentGalIdx];
        document.getElementById('kgsClientGalCounter').textContent = (currentGalIdx + 1) + ' / ' + currentGallery.length;
        var imgEl = document.getElementById('kgsClientGalImg');
        imgEl.src = item.src;
        imgEl.alt = item.caption || '';
        document.getElementById('kgsClientGalCaption').textContent = item.caption || '';
        document.getElementById('kgsClientGalPrev').classList.toggle('hidden', currentGallery.length <= 1);
        document.getElementById('kgsClientGalNext').classList.toggle('hidden', currentGallery.length <= 1);

        var thumbsEl = document.getElementById('kgsClientGalThumbs');
        thumbsEl.innerHTML = '';
        if (currentGallery.length > 1) {
            currentGallery.forEach(function(im, idx) {
                var b = document.createElement('button');
                b.type = 'button';
                b.className = 'w-14 h-10 rounded-lg overflow-hidden border-2 shrink-0 cursor-pointer ' + (idx === currentGalIdx ? 'border-blue-500 opacity-100' : 'border-slate-700 opacity-60 hover:opacity-100');
                var ti = document.createElement('img');
                ti.src = im.src;
                ti.className = 'w-full h-full object-cover';
                ti.onerror = function() {
                    if (this.src.indexOf('googleusercontent.com/d/') !== -1) {
                        var id = this.src.split('/d/')[1].split('=')[0];
                        this.src = 'https://drive.google.com/thumbnail?id=' + id + '&sz=w400';
                    }
                };
                b.appendChild(ti);
                b.onclick = function() {
                    currentGalIdx = idx;
                    renderClientGallery();
                };
                thumbsEl.appendChild(b);
            });
        }
    }

    window.openKgsClientGallery = function(triggerEl, startIdx) {
        try {
            var raw = triggerEl.getAttribute('data-client-gallery') || '[]';
            currentGallery = JSON.parse(raw);
            if (!currentGallery.length) return;
            document.getElementById('kgsClientGalTitle').textContent = triggerEl.getAttribute('data-client-name') || 'Galeri Klien';
            currentGalIdx = startIdx || 0;
            renderClientGallery();
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        } catch (e) {}
    };

    window.stepKgsClientGallery = function(delta) {
        currentGalIdx += delta;
        renderClientGallery();
    };

    window.closeKgsClientGallery = function() {
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    };

    document.addEventListener('keydown', function(e) {
        if (!modal || modal.classList.contains('hidden')) return;
        if (e.key === 'Escape') window.closeKgsClientGallery();
        if (e.key === 'ArrowLeft') window.stepKgsClientGallery(-1);
        if (e.key === 'ArrowRight') window.stepKgsClientGallery(1);
    });
})();
</script>

<?php if (!empty($klien_page['content'])): ?>
<section class="py-12 bg-white border-t border-slate-200/80">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div data-live-page-slug="klien" data-live-page-field="content" class="prose prose-slate max-w-none text-sm text-slate-600 leading-relaxed"><?= sanitize_rich_html($klien_page['content']) ?></div>
    </div>
</section>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
