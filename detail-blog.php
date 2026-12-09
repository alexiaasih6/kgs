<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

ensure_post_images_table($pdo);

$slug = trim($_GET['slug'] ?? '');
if ($slug === '') {
    header('Location: blog.php');
    exit;
}

$stmt = $pdo->prepare("
    SELECT p.*, c.name AS category_name, c.slug AS category_slug
    FROM posts p
    LEFT JOIN blog_categories c ON p.category_id = c.id
    WHERE p.slug = ? AND p.status = 'published'
    LIMIT 1
");
$stmt->execute([$slug]);
$post = $stmt->fetch();

if (!$post) {
    header('Location: blog.php');
    exit;
}

// Tambah jumlah tayangan secara aman menggunakan prepared statement
try {
    $updViews = $pdo->prepare("UPDATE posts SET views = COALESCE(views, 0) + 1 WHERE id = ?");
    $updViews->execute([(int)$post['id']]);
} catch (Exception $e) {}

$category_label = !empty($post['category_name']) ? $post['category_name'] : ($post['category'] ?? 'Teknologi');
$author_label   = !empty($post['author']) ? $post['author'] : ($post['author_name'] ?? 'Tim Teknis PT. KGS');
$summary_text   = !empty($post['summary']) ? $post['summary'] : ($post['excerpt'] ?? '');
$post_labels    = array_values(array_filter(array_map('trim', explode(',', (string)($post['labels'] ?? '')))));

$post_images = get_post_images($pdo, (int)$post['id'], $post['featured_image'] ?? '', (string)$post['title']);
$js_slides = [];
foreach ($post_images as $idx => $im) {
    $resolved = resolve_image_src((string)($im['image_path'] ?? ''), false);
    if ($resolved === '') {
        continue;
    }
    $js_slides[] = [
        'src' => $resolved,
        'caption' => (string)($im['caption'] ?: ($post['title'] . ' — Foto ' . ($idx + 1))),
        'alt' => (string)($im['alt_text'] ?: (!empty($post['alt_image']) ? $post['alt_image'] : $post['title'])),
    ];
}

$page_title = !empty($post['meta_title']) ? $post['meta_title'] : $post['title'];
$page_desc  = !empty($post['meta_description']) ? $post['meta_description'] : ($summary_text ?: substr(strip_tags((string)$post['content']), 0, 155));

// Artikel lainnya dari tabel `posts`
$otherStmt = $pdo->prepare("
    SELECT p.id, p.title, p.slug, p.created_at, c.name AS category_name
    FROM posts p
    LEFT JOIN blog_categories c ON p.category_id = c.id
    WHERE p.id != ? AND p.status = 'published'
    ORDER BY p.created_at DESC
    LIMIT 4
");
$otherStmt->execute([(int)$post['id']]);
$otherPosts = $otherStmt->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<!-- Header Artikel -->
<section class="bg-slate-900 text-white py-14 border-b border-slate-800">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center gap-2 text-xs text-slate-400 mb-4">
            <a href="index.php" class="hover:text-white">Beranda</a>
            <span>/</span>
            <a href="blog.php" class="hover:text-white">Artikel & Insight</a>
            <span>/</span>
            <span class="text-blue-400"><?= e($category_label) ?></span>
        </div>
        <span class="px-3 py-1 bg-blue-500/20 text-blue-300 font-bold text-xs rounded-full border border-blue-500/30">
            <?= e($category_label) ?>
        </span>
        <h1 data-live-record="posts:<?= (int)$post['id'] ?>:title" class="text-2xl sm:text-4xl font-extrabold mt-4 leading-tight"><?= e($post['title']) ?></h1>
        <div class="flex flex-wrap items-center gap-4 text-xs text-slate-400 mt-4">
            <span>Oleh: <strong class="text-slate-200" data-live-record="posts:<?= (int)$post['id'] ?>:author"><?= e($author_label) ?></strong></span>
            <span>•</span>
            <span>Diterbitkan: <?= date('d M Y', strtotime($post['created_at'])) ?></span>
            <?php if (count($js_slides) > 1): ?>
                <span>•</span>
                <span class="text-blue-300 font-semibold">🖼️ <?= count($js_slides) ?> Foto Dokumentasi</span>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Isi Artikel -->
<section class="py-14 bg-white">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10">
            <div class="lg:col-span-8 space-y-6">
                <?php if (!empty($js_slides)): ?>
                    <div class="space-y-3">
                        <div class="relative rounded-2xl overflow-hidden border border-slate-200 shadow-sm bg-slate-950 group">
                            <img id="kgsBlogMainSlideImg"
                                 src="<?= e($js_slides[0]['src']) ?>"
                                 alt="<?= e($js_slides[0]['alt']) ?>"
                                 data-live-img="post_image:<?= (int)$post['id'] ?>"
                                 onclick="window.openBlogLightbox(window.kgsBlogSlideIdx || 0)"
                                 onerror="if(this.src.indexOf('googleusercontent.com/d/')!==-1){var id=this.src.split('/d/')[1].split('=')[0];this.src='https://drive.google.com/thumbnail?id='+id+'&sz=w1600';}"
                                 class="w-full h-64 sm:h-96 object-cover cursor-zoom-in transition duration-300">

                            <?php if (count($js_slides) > 1): ?>
                                <button type="button" onclick="window.moveBlogSlide(-1)" aria-label="Foto Sebelumnya"
                                        class="absolute left-3 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-slate-900/75 hover:bg-blue-600 text-white font-bold flex items-center justify-center border border-white/20 shadow cursor-pointer transition">
                                    &larr;
                                </button>
                                <button type="button" onclick="window.moveBlogSlide(1)" aria-label="Foto Berikutnya"
                                        class="absolute right-3 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-slate-900/75 hover:bg-blue-600 text-white font-bold flex items-center justify-center border border-white/20 shadow cursor-pointer transition">
                                    &rarr;
                                </button>
                                <span id="kgsBlogSlideCounter" class="absolute top-3 left-3 px-2.5 py-1 rounded-full bg-slate-900/80 text-white text-[11px] font-bold border border-white/20">
                                    Slide 1 / <?= count($js_slides) ?>
                                </span>
                            <?php endif; ?>

                            <button type="button" onclick="window.openBlogLightbox(window.kgsBlogSlideIdx || 0)"
                                    class="absolute top-3 right-3 px-2.5 py-1 rounded-full bg-slate-900/80 hover:bg-blue-600 text-white text-[11px] font-bold border border-white/20 cursor-pointer transition">
                                🔍 Perbesar
                            </button>

                            <div id="kgsBlogMainCaption" class="px-4 py-2.5 bg-slate-900/90 text-slate-200 text-xs border-t border-slate-800">
                                <?= e($js_slides[0]['caption']) ?>
                            </div>
                        </div>

                        <?php if (count($js_slides) > 1): ?>
                            <div class="flex items-center gap-2 overflow-x-auto pb-1">
                                <?php foreach ($js_slides as $s_idx => $sl): ?>
                                    <button type="button"
                                            data-slide-idx="<?= $s_idx ?>"
                                            onclick="window.setBlogSlide(<?= $s_idx ?>)"
                                            class="kgs-blog-thumb relative w-20 h-14 rounded-xl overflow-hidden border-2 <?= $s_idx === 0 ? 'border-blue-600 ring-2 ring-blue-500/30' : 'border-slate-200 opacity-75 hover:opacity-100' ?> shrink-0 cursor-pointer transition bg-slate-900">
                                        <img src="<?= e($sl['src']) ?>" alt="<?= e($sl['alt']) ?>"
                                             onerror="if(this.src.indexOf('googleusercontent.com/d/')!==-1){var id=this.src.split('/d/')[1].split('=')[0];this.src='https://drive.google.com/thumbnail?id='+id+'&sz=w400';}"
                                             class="w-full h-full object-cover">
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($summary_text)): ?>
                    <div data-live-record="posts:<?= (int)$post['id'] ?>:summary" class="p-4 bg-blue-50/70 border-l-4 border-blue-600 rounded-r-xl text-xs sm:text-sm text-slate-700 font-medium italic leading-relaxed"><?= e($summary_text) ?></div>
                <?php endif; ?>

                <article data-live-record="posts:<?= (int)$post['id'] ?>:content" class="prose prose-slate max-w-none text-sm text-slate-700 leading-relaxed space-y-4"><?= sanitize_rich_html($post['content'] ?? '') ?></article>

                <?php if (!empty($post_labels)): ?>
                    <div class="pt-4 border-t border-slate-200 flex flex-wrap items-center gap-2">
                        <span class="text-[11px] font-bold text-slate-400 uppercase">Label Topik:</span>
                        <?php foreach ($post_labels as $lbl): ?>
                            <a href="blog.php?label=<?= urlencode($lbl) ?>" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-blue-50 text-slate-700 hover:text-blue-700 text-xs font-semibold transition">#<?= e($lbl) ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Sidebar -->
            <div class="lg:col-span-4 space-y-6">
                <?php if (!empty($otherPosts)): ?>
                    <div class="bg-slate-50 border border-slate-200 rounded-2xl p-6">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-4">Artikel Terbaru Lainnya</h3>
                        <div class="space-y-3">
                            <?php foreach ($otherPosts as $op): ?>
                                <a href="detail-blog.php?slug=<?= e($op['slug']) ?>" class="block p-3 rounded-xl bg-white border border-slate-200 hover:border-blue-400 transition">
                                    <span class="text-[10px] font-bold text-blue-600 uppercase"><?= e($op['category_name'] ?: 'Teknologi') ?></span>
                                    <div class="text-xs font-bold text-slate-800 mt-0.5 line-clamp-2"><?= e($op['title']) ?></div>
                                    <div class="text-[10px] text-slate-400 mt-1"><?= date('d M Y', strtotime($op['created_at'])) ?></div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="bg-slate-900 text-white rounded-2xl p-6 space-y-3">
                    <h4 class="text-sm font-bold" data-live-setting="detail_blog_cta_title"><?= e(get_setting($pdo, 'detail_blog_cta_title', 'Butuh Implementasi Solusi Ini?')) ?></h4>
                    <p class="text-xs text-slate-300 leading-relaxed" data-live-setting="detail_blog_cta_desc"><?= e(get_setting($pdo, 'detail_blog_cta_desc', 'Hubungi tim engineer PT. KGS untuk diskusi teknis dan survei lokasi.')) ?></p>
                    <a href="kontak.php#konsultasi" class="block w-full text-center py-2.5 bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs rounded-xl transition">
                        Hubungi Tim KGS
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Fullscreen Lightbox Modal -->
<div id="kgsBlogLightbox" class="hidden fixed inset-0 z-50 bg-slate-950/90 backdrop-blur-xs items-center justify-center p-4" onclick="if(event.target===this) window.closeBlogLightbox()">
    <div class="relative max-w-5xl w-full flex flex-col items-center gap-3">
        <div class="w-full flex items-center justify-between text-white text-xs">
            <span id="kgsBlogLightboxCounter" class="font-bold bg-white/10 px-3 py-1 rounded-full">1 / 1</span>
            <button type="button" onclick="window.closeBlogLightbox()" class="px-3.5 py-1.5 rounded-full bg-white/10 hover:bg-rose-600 font-bold cursor-pointer transition">
                ✕ Tutup (ESC)
            </button>
        </div>
        <div class="relative w-full flex items-center justify-center bg-black/50 rounded-2xl overflow-hidden border border-white/15">
            <img id="kgsBlogLightboxImg" src="" alt="" onerror="if(this.src.indexOf('googleusercontent.com/d/')!==-1){var id=this.src.split('/d/')[1].split('=')[0];this.src='https://drive.google.com/thumbnail?id='+id+'&sz=w1600';}" class="max-h-[78vh] w-auto max-w-full object-contain">
            <?php if (count($js_slides) > 1): ?>
                <button type="button" onclick="window.moveBlogLightbox(-1)" class="absolute left-3 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-slate-900/80 hover:bg-blue-600 text-white font-bold border border-white/25 cursor-pointer">&larr;</button>
                <button type="button" onclick="window.moveBlogLightbox(1)" class="absolute right-3 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-slate-900/80 hover:bg-blue-600 text-white font-bold border border-white/25 cursor-pointer">&rarr;</button>
            <?php endif; ?>
        </div>
        <div id="kgsBlogLightboxCaption" class="text-xs text-slate-200 text-center max-w-2xl"></div>
    </div>
</div>

<?php if (!empty($js_slides)): ?>
<script>
(function() {
    var slides = <?= json_encode($js_slides, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
    window.kgsBlogSlideIdx = 0;

    function updateSlideView(idx) {
        if (!slides.length) return;
        idx = ((idx % slides.length) + slides.length) % slides.length;
        window.kgsBlogSlideIdx = idx;
        var item = slides[idx];

        var mainImg = document.getElementById('kgsBlogMainSlideImg');
        var mainCap = document.getElementById('kgsBlogMainCaption');
        var counter = document.getElementById('kgsBlogSlideCounter');
        if (mainImg) {
            mainImg.src = item.src;
            mainImg.alt = item.alt || item.caption || '';
        }
        if (mainCap) mainCap.textContent = item.caption || '';
        if (counter) counter.textContent = 'Slide ' + (idx + 1) + ' / ' + slides.length;

        document.querySelectorAll('.kgs-blog-thumb').forEach(function(btn) {
            var bIdx = parseInt(btn.getAttribute('data-slide-idx') || '-1', 10);
            if (bIdx === idx) {
                btn.classList.add('border-blue-600', 'ring-2', 'ring-blue-500/30');
                btn.classList.remove('border-slate-200', 'opacity-75');
            } else {
                btn.classList.remove('border-blue-600', 'ring-2', 'ring-blue-500/30');
                btn.classList.add('border-slate-200', 'opacity-75');
            }
        });

        var lb = document.getElementById('kgsBlogLightbox');
        if (lb && !lb.classList.contains('hidden')) {
            renderLightbox(idx);
        }
    }

    function renderLightbox(idx) {
        if (!slides.length) return;
        var item = slides[idx];
        var imgEl = document.getElementById('kgsBlogLightboxImg');
        var capEl = document.getElementById('kgsBlogLightboxCaption');
        var cntEl = document.getElementById('kgsBlogLightboxCounter');
        if (imgEl) {
            imgEl.src = item.src;
            imgEl.alt = item.alt || item.caption || '';
        }
        if (capEl) capEl.textContent = item.caption || '';
        if (cntEl) cntEl.textContent = (idx + 1) + ' / ' + slides.length;
    }

    window.setBlogSlide = function(idx) {
        updateSlideView(idx);
    };

    window.moveBlogSlide = function(delta) {
        updateSlideView((window.kgsBlogSlideIdx || 0) + delta);
    };

    window.openBlogLightbox = function(idx) {
        updateSlideView(idx);
        var lb = document.getElementById('kgsBlogLightbox');
        if (lb) {
            renderLightbox(window.kgsBlogSlideIdx || 0);
            lb.classList.remove('hidden');
            lb.classList.add('flex');
        }
    };

    window.closeBlogLightbox = function() {
        var lb = document.getElementById('kgsBlogLightbox');
        if (lb) {
            lb.classList.add('hidden');
            lb.classList.remove('flex');
        }
    };

    window.moveBlogLightbox = function(delta) {
        window.moveBlogSlide(delta);
    };

    document.addEventListener('keydown', function(e) {
        var lb = document.getElementById('kgsBlogLightbox');
        if (!lb || lb.classList.contains('hidden')) return;
        if (e.key === 'Escape') window.closeBlogLightbox();
        else if (e.key === 'ArrowLeft') window.moveBlogLightbox(-1);
        else if (e.key === 'ArrowRight') window.moveBlogLightbox(1);
    });
})();
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

