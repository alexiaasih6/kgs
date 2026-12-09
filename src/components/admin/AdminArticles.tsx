import React, { useState } from 'react';
import { ArticleItem, PortfolioImageItem, ServiceCategory } from '../../data/companyData';
import {
  Plus,
  Edit3,
  Trash2,
  Search,
  CheckCircle2,
  Eye,
  Star,
  FileText,
  X,
  Upload,
  Image as ImageIcon,
  Images,
  Tag,
  Clock,
  User,
  Check,
  Layers,
  Sparkles,
  ExternalLink,
  FolderOpen,
  Link2
} from 'lucide-react';
import {
  MediaLibraryPickerModal,
  MediaLibraryItem,
  compressImageToWebPDataUrl,
  normalizeUniversalImageUrl,
  handleUniversalImgError,
  extractImageFilesFromDataTransfer,
  recordUploadedMedia
} from './MediaLibraryPickerModal';

interface AdminArticlesProps {
  articles: ArticleItem[];
  categories: ServiceCategory[];
  onUpdateArticles: (articles: ArticleItem[]) => void;
}

// Preset high quality corporate & tech cover images for 1-click selection
const PRESET_ARTICLE_IMAGES = [
  { label: 'Fiber Optic', url: 'https://images.unsplash.com/photo-1544197150-b99a580bb7a8?auto=format&fit=crop&w=1200&q=80' },
  { label: 'Data Center', url: 'https://images.unsplash.com/photo-1558494949-ef010cbdcc31?auto=format&fit=crop&w=1200&q=80' },
  { label: 'Tower Guywire', url: 'https://images.unsplash.com/photo-1541888946425-d0fbb186f5f7?auto=format&fit=crop&w=1200&q=80' },
  { label: 'Grounding & Power', url: 'https://images.unsplash.com/photo-1518770660439-4636190af475?auto=format&fit=crop&w=1200&q=80' },
  { label: 'CCTV & Surveillance', url: 'https://images.unsplash.com/photo-1557597774-9d273605dfa9?auto=format&fit=crop&w=1200&q=80' },
  { label: 'AIS & Telemetri', url: 'https://images.unsplash.com/photo-1509228468518-180dd4864904?auto=format&fit=crop&w=1200&q=80' }
];

// Suggested quick labels / tags
const SUGGESTED_LABELS = [
  'Fiber Optic',
  'ISP KGSNet',
  'Keamanan CCTV',
  'Tower & Grounding',
  'Solusi B2B',
  'Studi Kasus',
  'Panduan Teknis',
  'Regulasi APJII',
  'Infrastruktur',
  'Berita Resmi'
];

export const AdminArticles: React.FC<AdminArticlesProps> = ({
  articles,
  categories,
  onUpdateArticles
}) => {
  const [search, setSearch] = useState('');
  const [selectedCat, setSelectedCat] = useState('all');
  const [selectedStatus, setSelectedStatus] = useState<'all' | 'published' | 'draft'>('all');
  const [editingArticle, setEditingArticle] = useState<ArticleItem | null>(null);
  const [isCreating, setIsCreating] = useState(false);
  const [previewArticle, setPreviewArticle] = useState<ArticleItem | null>(null);

  // Form state
  const [formData, setFormData] = useState<Partial<ArticleItem>>({
    title: '',
    categoryId: categories[0]?.id || 'cat_comp_net',
    summary: '',
    content: '',
    author: 'Tim Teknis PT. KGS',
    readTime: '4 min baca',
    imageUrl: '',
    images: [],
    labels: ['Solusi B2B'],
    isFeatured: false,
    status: 'published',
    metaTitle: '',
    metaDescription: ''
  });

  const [newTagInput, setNewTagInput] = useState('');
  const [isMediaPickerOpen, setIsMediaPickerOpen] = useState(false);
  const [photoInputTab, setPhotoInputTab] = useState<'upload' | 'media' | 'url'>('upload');
  const [multiUrlInput, setMultiUrlInput] = useState('');
  const [isCompressingUpload, setIsCompressingUpload] = useState(false);

  const filtered = articles.filter(a => {
    const matchSearch =
      a.title.toLowerCase().includes(search.toLowerCase()) ||
      a.summary.toLowerCase().includes(search.toLowerCase()) ||
      a.author.toLowerCase().includes(search.toLowerCase()) ||
      (a.labels && a.labels.some(l => l.toLowerCase().includes(search.toLowerCase())));
    const matchCat = selectedCat === 'all' || a.categoryId === selectedCat;
    const matchStatus = selectedStatus === 'all' || a.status === selectedStatus;
    return matchSearch && matchCat && matchStatus;
  });

  const buildInitialGallery = (art?: ArticleItem | null): PortfolioImageItem[] => {
    if (!art) return [];
    if (art.images && art.images.length > 0) {
      return art.images.map((im, i) => ({
        ...im,
        imageUrl: normalizeUniversalImageUrl(im.imageUrl) || im.imageUrl,
        sortOrder: im.sortOrder || i + 1
      }));
    }
    if (art.imageUrl) {
      return [
        {
          id: `${art.id}-cover`,
          imageUrl: normalizeUniversalImageUrl(art.imageUrl) || art.imageUrl,
          caption: art.title,
          sortOrder: 1,
          isPrimary: true
        }
      ];
    }
    return [];
  };

  const syncGalleryToFormData = (nextImages: PortfolioImageItem[]) => {
    const normalized = nextImages.map((im, idx) => ({
      ...im,
      sortOrder: idx + 1
    }));
    const primary = normalized.find(im => im.isPrimary) || normalized[0];
    if (primary && !normalized.some(im => im.isPrimary)) {
      primary.isPrimary = true;
    }
    setFormData(prev => ({
      ...prev,
      images: normalized,
      imageUrl: primary?.imageUrl || ''
    }));
  };

  const appendNewPhotosToForm = (newEntries: { url: string; caption?: string }[]) => {
    if (!newEntries.length) return;
    setFormData(prev => {
      const existing = [...(prev.images || [])];
      if (existing.length === 0 && prev.imageUrl) {
        existing.push({
          id: `art-cover-${Date.now()}`,
          imageUrl: normalizeUniversalImageUrl(prev.imageUrl) || prev.imageUrl,
          caption: prev.title || 'Cover Artikel',
          sortOrder: 1,
          isPrimary: true
        });
      }
      const added: PortfolioImageItem[] = newEntries.map((entry, idx) => ({
        id: `art-img-${Date.now()}-${idx}`,
        imageUrl: normalizeUniversalImageUrl(entry.url) || entry.url,
        caption: entry.caption || prev.title || `Foto Artikel ${existing.length + idx + 1}`,
        sortOrder: existing.length + idx + 1,
        isPrimary: existing.length === 0 && idx === 0
      }));
      const merged = [...existing, ...added];
      const primary = merged.find(im => im.isPrimary) || merged[0];
      return {
        ...prev,
        images: merged,
        imageUrl: primary?.imageUrl || prev.imageUrl || ''
      };
    });
  };

  const handleOpenCreate = () => {
    const defaultImg = PRESET_ARTICLE_IMAGES[0].url;
    setFormData({
      title: '',
      categoryId: categories[0]?.id || 'cat_comp_net',
      summary: '',
      content: '',
      author: 'Tim Teknis PT. KGS',
      readTime: '5 min baca',
      imageUrl: defaultImg,
      images: [
        {
          id: `art-init-${Date.now()}`,
          imageUrl: defaultImg,
          caption: PRESET_ARTICLE_IMAGES[0].label,
          sortOrder: 1,
          isPrimary: true
        }
      ],
      labels: ['Infrastruktur', 'Solusi B2B'],
      isFeatured: false,
      status: 'published',
      metaTitle: '',
      metaDescription: ''
    });
    setNewTagInput('');
    setMultiUrlInput('');
    setPhotoInputTab('upload');
    setIsCreating(true);
    setEditingArticle(null);
  };

  const handleOpenEdit = (art: ArticleItem) => {
    const initialImgs = buildInitialGallery(art);
    setEditingArticle(art);
    setFormData({
      ...art,
      images: initialImgs,
      imageUrl: (initialImgs.find(i => i.isPrimary) || initialImgs[0])?.imageUrl || art.imageUrl,
      labels: art.labels || []
    });
    setNewTagInput('');
    setMultiUrlInput('');
    setPhotoInputTab('upload');
    setIsCreating(false);
  };

  const processArticleFiles = async (rawFiles: File[]) => {
    const imgFiles = rawFiles.filter(
      f => f.type.startsWith('image/') || /\.(jpe?g|png|webp|gif|bmp|avif)$/i.test(f.name)
    );
    if (!imgFiles.length) return;
    setIsCompressingUpload(true);
    try {
      const entries: { url: string; caption?: string }[] = [];
      for (const file of imgFiles) {
        try {
          const { dataUrl: webpDataUrl } = await compressImageToWebPDataUrl(file);
          const baseName = file.name.replace(/\.[^/.]+$/, '').replace(/[-_]+/g, ' ');
          if (webpDataUrl) {
            recordUploadedMedia(
              webpDataUrl,
              formData.title || baseName || file.name,
              'Artikel & Berita',
              file.name
            );
            entries.push({ url: webpDataUrl, caption: baseName || formData.title });
          }
        } catch {
          // Skip invalid file
        }
      }
      if (entries.length) {
        appendNewPhotosToForm(entries);
      }
    } finally {
      setIsCompressingUpload(false);
    }
  };

  const handleImageFileUpload = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const list = e.target.files;
    if (!list || list.length === 0) return;
    await processArticleFiles(Array.from(list));
    e.target.value = '';
  };

  const handleAddMultiUrlsToArticle = () => {
    const lines = multiUrlInput
      .split(/\r?\n/)
      .map(l => l.trim())
      .filter(Boolean);
    if (!lines.length) return;
    const entries = lines
      .map(line => {
        const parts = line.split('::').map(p => p.trim());
        const normUrl = normalizeUniversalImageUrl(parts[0]) || parts[0];
        return { url: normUrl, caption: parts[1] || '' };
      })
      .filter(e => Boolean(e.url));
    if (entries.length) {
      appendNewPhotosToForm(entries);
      setMultiUrlInput('');
    }
  };

  const handleAddTag = (tagToAdd?: string) => {
    const tag = (tagToAdd || newTagInput).trim();
    if (!tag) return;
    const current = formData.labels || [];
    if (!current.includes(tag)) {
      setFormData(prev => ({ ...prev, labels: [...current, tag] }));
    }
    if (!tagToAdd) setNewTagInput('');
  };

  const handleRemoveTag = (tagToRemove: string) => {
    const current = formData.labels || [];
    setFormData(prev => ({ ...prev, labels: current.filter(t => t !== tagToRemove) }));
  };

  const handleSave = (e: React.FormEvent) => {
    e.preventDefault();
    if (!formData.title || !formData.summary || !formData.content) return;

    const catObj = categories.find(c => c.id === formData.categoryId);
    const catName = catObj?.name || 'Umum';
    const slug = formData.title
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/(^-|-$)+/g, '');

    const galleryImages =
      formData.images && formData.images.length > 0
        ? formData.images
        : formData.imageUrl
          ? [
              {
                id: `art-cover-${Date.now()}`,
                imageUrl: normalizeUniversalImageUrl(formData.imageUrl) || formData.imageUrl,
                caption: formData.title,
                sortOrder: 1,
                isPrimary: true
              }
            ]
          : [];
    const primaryCover =
      (galleryImages.find(im => im.isPrimary) || galleryImages[0])?.imageUrl ||
      formData.imageUrl ||
      PRESET_ARTICLE_IMAGES[0].url;

    if (editingArticle) {
      const updated = articles.map(a =>
        a.id === editingArticle.id
          ? ({
              ...a,
              ...formData,
              imageUrl: primaryCover,
              images: galleryImages,
              categoryName: catName,
              slug,
              labels: formData.labels || [],
              metaTitle: formData.metaTitle || formData.title,
              metaDescription: formData.metaDescription || formData.summary
            } as ArticleItem)
          : a
      );
      onUpdateArticles(updated);
    } else {
      const newArt: ArticleItem = {
        id: `art-${Date.now()}`,
        title: formData.title,
        slug,
        categoryId: formData.categoryId || 'cat_comp_net',
        categoryName: catName,
        summary: formData.summary,
        content: formData.content,
        author: formData.author || 'Tim Teknis PT. KGS',
        readTime: formData.readTime || '5 min baca',
        imageUrl: primaryCover,
        images: galleryImages,
        labels: formData.labels || ['Solusi B2B'],
        isFeatured: !!formData.isFeatured,
        status: (formData.status as 'published' | 'draft') || 'published',
        views: 0,
        createdAt: new Date().toISOString().slice(0, 10),
        metaTitle: formData.metaTitle || formData.title,
        metaDescription: formData.metaDescription || formData.summary
      };
      onUpdateArticles([newArt, ...articles]);
    }

    setIsCreating(false);
    setEditingArticle(null);
  };

  const handleDelete = (id: string) => {
    if (confirm('Apakah Anda yakin ingin menghapus artikel ini?')) {
      onUpdateArticles(articles.filter(a => a.id !== id));
    }
  };

  const toggleStatus = (art: ArticleItem) => {
    const updated = articles.map(a =>
      a.id === art.id
        ? { ...a, status: a.status === 'published' ? ('draft' as const) : ('published' as const) }
        : a
    );
    onUpdateArticles(updated);
  };

  const toggleFeatured = (art: ArticleItem) => {
    const updated = articles.map(a =>
      a.id === art.id
        ? { ...a, isFeatured: !a.isFeatured }
        : a
    );
    onUpdateArticles(updated);
  };

  const publishedCount = articles.filter(a => a.status === 'published').length;
  const draftCount = articles.filter(a => a.status === 'draft').length;

  return (
    <div className="space-y-6">
      {/* Header with Title & Stats */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <div className="flex items-center gap-2">
            <h2 className="text-xl font-bold text-slate-900">Kelola Artikel, Berita & Wawasan Teknis</h2>
            <span className="px-2.5 py-0.5 bg-blue-100 text-blue-800 text-[11px] font-bold rounded-full">
              {articles.length} Total
            </span>
          </div>
          <p className="text-xs text-slate-500 mt-0.5">
            Publikasikan artikel edukasi sistem integrator, fiber optic, grounding, dan telekomunikasi lengkap dengan gambar cover dan label topik.
          </p>
        </div>

        <button
          onClick={handleOpenCreate}
          className="px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl flex items-center gap-1.5 shadow-xs transition cursor-pointer"
        >
          <Plus className="w-4 h-4" />
          <span>Tambah Artikel Baru</span>
        </button>
      </div>

      {/* Stats Summary Bar */}
      <div className="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
        <div className="bg-white p-3.5 rounded-xl border border-slate-200">
          <div className="text-slate-400 font-medium">Artikel Terbit (Live)</div>
          <div className="text-xl font-extrabold text-emerald-600 mt-1">{publishedCount} Artikel</div>
        </div>
        <div className="bg-white p-3.5 rounded-xl border border-slate-200">
          <div className="text-slate-400 font-medium">Draft Belum Terbit</div>
          <div className="text-xl font-extrabold text-slate-600 mt-1">{draftCount} Draft</div>
        </div>
        <div className="bg-white p-3.5 rounded-xl border border-slate-200">
          <div className="text-slate-400 font-medium">Artikel Unggulan</div>
          <div className="text-xl font-extrabold text-amber-500 mt-1">
            {articles.filter(a => a.isFeatured).length} Pilihan
          </div>
        </div>
        <div className="bg-white p-3.5 rounded-xl border border-slate-200">
          <div className="text-slate-400 font-medium">Total Pembaca (Views)</div>
          <div className="text-xl font-extrabold text-blue-600 mt-1 font-mono">
            {articles.reduce((acc, a) => acc + (a.views || 0), 0)}
          </div>
        </div>
      </div>

      {/* Search & Filter Toolbar */}
      <div className="bg-white p-4 rounded-xl border border-slate-200 flex flex-col md:flex-row gap-3 items-stretch md:items-center justify-between">
        <div className="relative flex-1">
          <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            value={search}
            onChange={e => setSearch(e.target.value)}
            placeholder="Cari judul, ringkasan, penulis, atau label artikel..."
            className="w-full text-xs pl-9 pr-3 py-2 border border-slate-200 rounded-lg focus:ring-2 focus:ring-blue-500"
          />
        </div>

        <div className="flex items-center gap-2">
          {/* Status Filter */}
          <div className="flex items-center p-1 bg-slate-100 rounded-lg text-xs">
            <button
              onClick={() => setSelectedStatus('all')}
              className={`px-2.5 py-1 rounded font-semibold transition cursor-pointer ${
                selectedStatus === 'all' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-900'
              }`}
            >
              Semua
            </button>
            <button
              onClick={() => setSelectedStatus('published')}
              className={`px-2.5 py-1 rounded font-semibold transition cursor-pointer ${
                selectedStatus === 'published' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-500 hover:text-slate-900'
              }`}
            >
              Terbit ({publishedCount})
            </button>
            <button
              onClick={() => setSelectedStatus('draft')}
              className={`px-2.5 py-1 rounded font-semibold transition cursor-pointer ${
                selectedStatus === 'draft' ? 'bg-slate-700 text-white shadow-xs' : 'text-slate-500 hover:text-slate-900'
              }`}
            >
              Draft ({draftCount})
            </button>
          </div>

          {/* Category Dropdown */}
          <select
            value={selectedCat}
            onChange={e => setSelectedCat(e.target.value)}
            className="text-xs px-3 py-2 border border-slate-200 rounded-lg bg-white font-medium"
          >
            <option value="all">Semua Kategori</option>
            {categories.map(c => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        </div>
      </div>

      {/* Articles Table with Thumbnails & Labels */}
      <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs text-slate-700">
            <thead className="bg-slate-50 uppercase text-[10px] text-slate-500 border-b border-slate-200">
              <tr>
                <th className="p-3.5 w-16">Cover</th>
                <th className="p-3.5">Judul & Label Topik</th>
                <th className="p-3.5">Kategori</th>
                <th className="p-3.5">Penulis & Tanggal</th>
                <th className="p-3.5 text-center">Status</th>
                <th className="p-3.5 text-center">Featured</th>
                <th className="p-3.5 text-center">Views</th>
                <th className="p-3.5 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filtered.length === 0 ? (
                <tr>
                  <td colSpan={8} className="p-10 text-center text-slate-400">
                    Tidak ada artikel yang cocok dengan filter atau kata kunci.
                  </td>
                </tr>
              ) : (
                filtered.map(art => {
                  const artGallery = buildInitialGallery(art);
                  const coverUrl =
                    (artGallery.find(i => i.isPrimary) || artGallery[0])?.imageUrl ||
                    normalizeUniversalImageUrl(art.imageUrl) ||
                    art.imageUrl;
                  return (
                  <tr key={art.id} className="hover:bg-slate-50 transition group">
                    {/* Cover Thumbnail + Photo Count */}
                    <td className="p-3.5">
                      <div className="w-16 h-12 rounded-lg overflow-hidden bg-slate-900 border border-slate-200 shrink-0 relative">
                        {coverUrl ? (
                          <img
                            src={coverUrl}
                            alt={art.title}
                            onError={handleUniversalImgError}
                            className="w-full h-full object-cover"
                          />
                        ) : (
                          <div className="w-full h-full flex items-center justify-center text-slate-400">
                            <ImageIcon className="w-4 h-4" />
                          </div>
                        )}
                        {artGallery.length > 1 && (
                          <span className="absolute bottom-0.5 right-0.5 px-1 py-0.2 rounded bg-blue-600 text-white text-[9px] font-extrabold">
                            {artGallery.length}
                          </span>
                        )}
                      </div>
                    </td>

                    {/* Title & Labels */}
                    <td className="p-3.5 max-w-sm">
                      <div className="font-bold text-slate-900 line-clamp-1 group-hover:text-blue-600 transition">
                        {art.title}
                      </div>
                      <div className="flex flex-wrap items-center gap-1 mt-1.5">
                        {artGallery.length > 0 && (
                          <span className="px-1.5 py-0.5 bg-slate-100 text-slate-700 border border-slate-200 rounded text-[10px] font-bold">
                            🖼️ {artGallery.length} Foto
                          </span>
                        )}
                        {art.labels && art.labels.length > 0 ? (
                          art.labels.map((lbl, idx) => (
                            <span
                              key={idx}
                              className="px-2 py-0.5 bg-blue-50 text-blue-700 border border-blue-200 rounded text-[10px] font-semibold"
                            >
                              #{lbl}
                            </span>
                          ))
                        ) : (
                          <span className="text-[10px] text-slate-400">Belum ada label</span>
                        )}
                        {art.readTime && (
                          <span className="text-[10px] text-slate-400 flex items-center gap-0.5 ml-1">
                            <Clock className="w-2.5 h-2.5" />
                            <span>{art.readTime}</span>
                          </span>
                        )}
                      </div>
                      {artGallery.length > 1 && (
                        <div className="flex items-center gap-1 mt-1.5">
                          {artGallery.slice(0, 5).map((th, ti) => (
                            <img
                              key={th.id || ti}
                              src={th.imageUrl}
                              alt=""
                              onError={handleUniversalImgError}
                              className="w-7 h-5 rounded object-cover border border-slate-200"
                            />
                          ))}
                        </div>
                      )}
                    </td>

                    {/* Category */}
                    <td className="p-3.5">
                      <span className="inline-block text-[10px] font-semibold text-slate-700 bg-slate-100 px-2 py-0.5 rounded">
                        {art.categoryName}
                      </span>
                    </td>

                    {/* Author & Date */}
                    <td className="p-3.5 text-slate-600 whitespace-nowrap">
                      <div className="font-medium text-slate-800 flex items-center gap-1">
                        <User className="w-3 h-3 text-slate-400" />
                        <span>{art.author}</span>
                      </div>
                      <div className="text-[10px] text-slate-400 mt-0.5">{art.createdAt}</div>
                    </td>

                    {/* Status Badge & Toggle */}
                    <td className="p-3.5 text-center">
                      <button
                        onClick={() => toggleStatus(art)}
                        className={`px-2.5 py-1 rounded-full text-[10px] font-bold transition cursor-pointer ${
                          art.status === 'published'
                            ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200'
                            : 'bg-slate-200 text-slate-700 hover:bg-slate-300'
                        }`}
                        title="Klik untuk ubah status publikasi"
                      >
                        {art.status === 'published' ? '● Terbit' : '○ Draft'}
                      </button>
                    </td>

                    {/* Featured Star Toggle */}
                    <td className="p-3.5 text-center">
                      <button
                        onClick={() => toggleFeatured(art)}
                        className="p-1 hover:bg-slate-100 rounded transition cursor-pointer"
                        title="Klik untuk tandai/hilangkan unggulan"
                      >
                        {art.isFeatured ? (
                          <Star className="w-4 h-4 text-amber-500 fill-amber-500 inline" />
                        ) : (
                          <Star className="w-4 h-4 text-slate-300 inline" />
                        )}
                      </button>
                    </td>

                    {/* Views */}
                    <td className="p-3.5 text-center font-mono text-slate-600">
                      {art.views}
                    </td>

                    {/* Actions */}
                    <td className="p-3.5 text-right space-x-1.5 whitespace-nowrap">
                      <button
                        onClick={() => setPreviewArticle(art)}
                        className="px-2.5 py-1 bg-slate-50 hover:bg-slate-100 text-slate-700 font-semibold rounded text-[11px] border border-slate-200 transition cursor-pointer"
                        title="Lihat Pratinjau Artikel"
                      >
                        <Eye className="w-3 h-3 inline mr-1" />
                        <span>Lihat</span>
                      </button>
                      <button
                        onClick={() => handleOpenEdit(art)}
                        className="px-2.5 py-1 bg-blue-50 hover:bg-blue-100 text-blue-700 font-semibold rounded text-[11px] border border-blue-200 transition cursor-pointer"
                      >
                        <Edit3 className="w-3 h-3 inline mr-1" />
                        <span>Edit</span>
                      </button>
                      <button
                        onClick={() => handleDelete(art.id)}
                        className="px-2 py-1 text-rose-600 hover:bg-rose-50 rounded text-[11px] border border-rose-200 transition cursor-pointer"
                        title="Hapus Artikel"
                      >
                        <Trash2 className="w-3 h-3 inline" />
                      </button>
                    </td>
                  </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Modal Create / Edit Artikel */}
      {(isCreating || editingArticle) && (
        <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto">
          <div className="bg-white rounded-3xl max-w-3xl w-full p-6 sm:p-8 shadow-2xl max-h-[92vh] overflow-y-auto space-y-5 text-xs animate-in zoom-in-95 duration-150">
            <div className="flex items-center justify-between border-b border-slate-100 pb-3">
              <div>
                <h3 className="text-base font-bold text-slate-900">
                  {isCreating ? 'Tambah Artikel / Berita Baru' : `Edit Artikel: ${editingArticle?.title}`}
                </h3>
                <p className="text-slate-500 text-[11px] mt-0.5">
                  Lengkapi judul, cover gambar, kategori, label topik, dan isi materi edukatif.
                </p>
              </div>
              <button
                onClick={() => {
                  setIsCreating(false);
                  setEditingArticle(null);
                }}
                className="text-slate-400 hover:text-slate-700 p-1 cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleSave} className="space-y-4">
              {/* Title */}
              <div>
                <label className="block font-bold mb-1 text-slate-800">Judul Artikel *</label>
                <input
                  type="text"
                  required
                  value={formData.title}
                  onChange={e => setFormData({ ...formData, title: e.target.value })}
                  placeholder="Contoh: Implementasi Sistem Fiber Optic Backbone di Kawasan Pabrik Kelapa Sawit"
                  className="w-full text-xs p-3 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 font-semibold text-slate-900"
                />
              </div>

              {/* Category, Author, ReadTime */}
              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                  <label className="block font-bold mb-1 text-slate-800">Kategori Segmen *</label>
                  <select
                    value={formData.categoryId}
                    onChange={e => setFormData({ ...formData, categoryId: e.target.value })}
                    className="w-full text-xs p-2.5 border border-slate-200 rounded-xl bg-white"
                  >
                    {categories.map(c => (
                      <option key={c.id} value={c.id}>
                        {c.name}
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="block font-bold mb-1 text-slate-800">Penulis (Author)</label>
                  <input
                    type="text"
                    value={formData.author}
                    onChange={e => setFormData({ ...formData, author: e.target.value })}
                    placeholder="Contoh: Tim Teknis PT. KGS"
                    className="w-full text-xs p-2.5 border border-slate-200 rounded-xl"
                  />
                </div>
                <div>
                  <label className="block font-bold mb-1 text-slate-800">Waktu Baca</label>
                  <input
                    type="text"
                    value={formData.readTime}
                    onChange={e => setFormData({ ...formData, readTime: e.target.value })}
                    placeholder="Contoh: 5 min baca"
                    className="w-full text-xs p-2.5 border border-slate-200 rounded-xl"
                  />
                </div>
              </div>

              {/* 3 ALTERNATIF MULTI-PHOTO GALLERY FOR ARTICLE */}
              <div className="p-4 bg-gradient-to-br from-blue-50 via-indigo-50/40 to-slate-50 border-2 border-blue-200 rounded-2xl space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <label className="block font-extrabold text-blue-950 text-xs">
                      🖼️ 3 Alternatif Menambahkan Banyak Foto Dokumentasi &amp; Cover Artikel ({(formData.images || []).length} Foto)
                    </label>
                    <span className="text-[11px] text-slate-600">
                      Foto pertama atau bertanda ★ Sampul akan menjadi Cover Artikel; seluruh foto tampil sebagai galeri di halaman baca.
                    </span>
                  </div>
                  <span className="px-2.5 py-0.5 rounded-full bg-blue-600 text-white text-[10px] font-bold">Auto-WebP</span>
                </div>

                {/* Tab Switcher 3 Alternatif */}
                <div className="flex flex-wrap gap-1.5 bg-white p-1 rounded-xl border border-slate-200">
                  <button
                    type="button"
                    onClick={() => setPhotoInputTab('upload')}
                    className={`flex-1 py-1.5 px-3 rounded-lg text-[11px] font-bold transition cursor-pointer flex items-center justify-center gap-1.5 ${
                      photoInputTab === 'upload' ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100'
                    }`}
                  >
                    <Upload className="w-3.5 h-3.5" />
                    <span>1. Multi-File / 1 Folder</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => setPhotoInputTab('media')}
                    className={`flex-1 py-1.5 px-3 rounded-lg text-[11px] font-bold transition cursor-pointer flex items-center justify-center gap-1.5 ${
                      photoInputTab === 'media' ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100'
                    }`}
                  >
                    <Images className="w-3.5 h-3.5" />
                    <span>2. Pustaka Media (Multi-Select)</span>
                  </button>
                  <button
                    type="button"
                    onClick={() => setPhotoInputTab('url')}
                    className={`flex-1 py-1.5 px-3 rounded-lg text-[11px] font-bold transition cursor-pointer flex items-center justify-center gap-1.5 ${
                      photoInputTab === 'url' ? 'bg-emerald-600 text-white' : 'text-slate-600 hover:bg-slate-100'
                    }`}
                  >
                    <Link2 className="w-3.5 h-3.5" />
                    <span>3. Multi-URL / Google Drive</span>
                  </button>
                </div>

                {/* Panel Alternatif 1 */}
                {photoInputTab === 'upload' && (
                  <div
                    onDragOver={e => e.preventDefault()}
                    onDrop={async e => {
                      e.preventDefault();
                      const files = await extractImageFilesFromDataTransfer(e.dataTransfer);
                      if (files.length) await processArticleFiles(files);
                    }}
                    className="p-4 bg-white border-2 border-dashed border-blue-300 rounded-xl space-y-2.5 text-center"
                  >
                    <div className="text-xs font-bold text-slate-800">
                      Drag &amp; Drop Banyak File atau 1 Folder Foto ke Sini
                    </div>
                    <p className="text-[11px] text-slate-500">
                      Otomatis dikompresi ke format WebP ringan dan tersimpan ke Pustaka Media.
                    </p>
                    <div className="flex flex-wrap items-center justify-center gap-2 pt-1">
                      <label className="px-3.5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs cursor-pointer inline-flex items-center gap-1.5 transition shadow-xs">
                        <Upload className="w-3.5 h-3.5" />
                        <span>Pilih Banyak File...</span>
                        <input
                          type="file"
                          accept="image/*"
                          multiple
                          onChange={handleImageFileUpload}
                          className="hidden"
                        />
                      </label>
                      <label className="px-3.5 py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-xl font-bold text-xs cursor-pointer inline-flex items-center gap-1.5 transition shadow-xs">
                        <FolderOpen className="w-3.5 h-3.5" />
                        <span>Upload 1 Folder Penuh</span>
                        <input
                          type="file"
                          multiple
                          {...({ webkitdirectory: '', directory: '' } as React.InputHTMLAttributes<HTMLInputElement>)}
                          onChange={handleImageFileUpload}
                          className="hidden"
                        />
                      </label>
                    </div>
                    {isCompressingUpload && (
                      <div className="text-[11px] font-bold text-blue-700 animate-pulse">
                        ⏳ Mengompresi foto ke WebP...
                      </div>
                    )}
                  </div>
                )}

                {/* Panel Alternatif 2 */}
                {photoInputTab === 'media' && (
                  <div className="p-4 bg-white border border-indigo-200 rounded-xl flex flex-wrap items-center justify-between gap-3">
                    <div>
                      <div className="font-bold text-slate-800 text-xs">Pilih Banyak Foto Sekaligus dari Pustaka Media</div>
                      <p className="text-[11px] text-slate-500">Centang beberapa gambar yang sudah tersedia atau unggah baru di dalam modal Pustaka Media.</p>
                    </div>
                    <button
                      type="button"
                      onClick={() => setIsMediaPickerOpen(true)}
                      className="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl font-bold text-xs cursor-pointer inline-flex items-center gap-1.5 transition"
                    >
                      <Images className="w-3.5 h-3.5" />
                      <span>Buka Pustaka Media</span>
                    </button>
                  </div>
                )}

                {/* Panel Alternatif 3 */}
                {photoInputTab === 'url' && (
                  <div className="p-3.5 bg-white border border-emerald-200 rounded-xl space-y-2.5">
                    <label className="block font-bold text-slate-800 text-[11px]">
                      Tempel Banyak URL Gambar atau Link Share Google Drive (1 Baris = 1 Foto, Opsional <code>:: Keterangan</code>)
                    </label>
                    <textarea
                      rows={3}
                      value={multiUrlInput}
                      onChange={e => setMultiUrlInput(e.target.value)}
                      placeholder={`https://drive.google.com/file/d/1A2B3C.../view?usp=sharing :: Ilustrasi Topologi Fiber\nhttps://images.unsplash.com/photo-1558494949-ef010cbdcc31?w=1200 :: Rak Server NOC`}
                      className="w-full border border-slate-300 rounded-xl p-2.5 text-[11px] font-mono bg-white"
                    />
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <div className="flex flex-wrap gap-1">
                        {PRESET_ARTICLE_IMAGES.map((preset, idx) => (
                          <button
                            key={idx}
                            type="button"
                            onClick={() => appendNewPhotosToForm([{ url: preset.url, caption: preset.label }])}
                            className="px-2 py-1 bg-slate-100 hover:bg-blue-50 text-slate-700 hover:text-blue-700 rounded text-[10px] font-semibold cursor-pointer"
                          >
                            + {preset.label}
                          </button>
                        ))}
                      </div>
                      <button
                        type="button"
                        onClick={handleAddMultiUrlsToArticle}
                        className="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl text-xs cursor-pointer"
                      >
                        + Tambahkan Semua URL ke Galeri
                      </button>
                    </div>
                  </div>
                )}

                {/* Grid Galeri Foto Artikel Terdaftar */}
                {formData.images && formData.images.length > 0 ? (
                  <div className="space-y-2">
                    <div className="text-[11px] font-extrabold text-slate-700 uppercase tracking-wider">
                      Daftar Foto Artikel ({formData.images.length} Gambar):
                    </div>
                    <div className="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                      {formData.images.map((im, idx) => (
                        <div key={im.id || idx} className="bg-white border border-slate-200 rounded-xl p-2 space-y-1.5">
                          <div className="relative aspect-16/10 rounded-lg overflow-hidden bg-slate-900">
                            <img
                              src={normalizeUniversalImageUrl(im.imageUrl) || im.imageUrl}
                              alt={im.caption || ''}
                              onError={handleUniversalImgError}
                              className="w-full h-full object-cover"
                            />
                            <span className="absolute top-1 left-1 px-1.5 py-0.5 rounded bg-slate-900/80 text-white text-[10px] font-bold">
                              #{idx + 1}
                            </span>
                            {im.isPrimary && (
                              <span className="absolute bottom-1 left-1 px-1.5 py-0.5 rounded bg-emerald-600 text-white text-[9px] font-bold uppercase">
                                Cover Utama
                              </span>
                            )}
                          </div>
                          <input
                            type="text"
                            value={im.caption || ''}
                            onChange={e => {
                              const next = (formData.images || []).map((item, i) =>
                                i === idx ? { ...item, caption: e.target.value } : item
                              );
                              syncGalleryToFormData(next);
                            }}
                            placeholder="Caption foto..."
                            className="w-full border border-slate-200 rounded px-2 py-1 text-[11px]"
                          />
                          <div className="flex items-center justify-between text-[10px] pt-0.5">
                            {!im.isPrimary ? (
                              <button
                                type="button"
                                onClick={() => {
                                  const next = (formData.images || []).map((item, i) => ({
                                    ...item,
                                    isPrimary: i === idx
                                  }));
                                  syncGalleryToFormData(next);
                                }}
                                className="text-blue-600 hover:underline font-bold cursor-pointer"
                              >
                                ★ Jadikan Cover
                              </button>
                            ) : (
                              <span className="text-emerald-700 font-bold">★ Cover Aktif</span>
                            )}
                            <button
                              type="button"
                              onClick={() => {
                                const next = (formData.images || []).filter((_, i) => i !== idx);
                                syncGalleryToFormData(next);
                              }}
                              className="text-rose-600 hover:underline font-bold cursor-pointer"
                            >
                              Hapus
                            </button>
                          </div>
                        </div>
                      ))}
                    </div>
                  </div>
                ) : (
                  <div className="h-24 border-2 border-dashed border-slate-300 rounded-xl flex flex-col items-center justify-center text-slate-400 bg-white">
                    <ImageIcon className="w-6 h-6 mb-1 text-slate-300" />
                    <span className="text-xs font-medium">Belum ada foto dipilih untuk artikel ini</span>
                  </div>
                )}
              </div>

              {/* LABELS / TAGS SECTION */}
              <div className="p-4 bg-slate-50 border border-slate-200 rounded-2xl space-y-3">
                <div className="flex items-center justify-between">
                  <label className="block font-bold text-slate-900 text-xs flex items-center gap-1.5">
                    <Tag className="w-3.5 h-3.5 text-blue-600" />
                    <span>Label & Tag Topik Artikel *</span>
                  </label>
                  <span className="text-[10px] text-slate-500">Membantu pembaca memfilter topik</span>
                </div>

                {/* Current Tags Chips */}
                <div className="flex flex-wrap items-center gap-1.5 min-h-[32px] p-2 bg-white border border-slate-200 rounded-xl">
                  {formData.labels && formData.labels.length > 0 ? (
                    formData.labels.map((lbl, idx) => (
                      <span
                        key={idx}
                        className="px-2.5 py-1 bg-blue-100 text-blue-800 rounded-lg font-bold text-[11px] flex items-center gap-1.5"
                      >
                        <span>#{lbl}</span>
                        <button
                          type="button"
                          onClick={() => handleRemoveTag(lbl)}
                          className="hover:text-rose-600 cursor-pointer"
                        >
                          &times;
                        </button>
                      </span>
                    ))
                  ) : (
                    <span className="text-slate-400 text-xs italic">Belum ada label ditambahkan</span>
                  )}
                </div>

                {/* Tag Input */}
                <div className="flex items-center gap-2">
                  <input
                    type="text"
                    value={newTagInput}
                    onChange={e => setNewTagInput(e.target.value)}
                    onKeyDown={e => {
                      if (e.key === 'Enter') {
                        e.preventDefault();
                        handleAddTag();
                      }
                    }}
                    placeholder="Ketik label baru (misal: Netviel, OTDR, BGP) lalu tekan Enter / Tambah..."
                    className="flex-1 border border-slate-200 rounded-lg p-2 text-xs bg-white"
                  />
                  <button
                    type="button"
                    onClick={() => handleAddTag()}
                    className="px-3.5 py-2 bg-slate-900 hover:bg-slate-800 text-white rounded-lg font-semibold text-xs cursor-pointer"
                  >
                    Tambah Label
                  </button>
                </div>

                {/* Suggested Quick Labels */}
                <div>
                  <span className="text-[11px] font-semibold text-slate-500 block mb-1.5">
                    Label Populer Tersedia:
                  </span>
                  <div className="flex flex-wrap gap-1.5">
                    {SUGGESTED_LABELS.map((sug, idx) => {
                      const isSelected = formData.labels?.includes(sug);
                      return (
                        <button
                          key={idx}
                          type="button"
                          onClick={() => isSelected ? handleRemoveTag(sug) : handleAddTag(sug)}
                          className={`px-2 py-0.5 rounded text-[10px] font-semibold transition cursor-pointer border ${
                            isSelected
                              ? 'bg-blue-600 text-white border-blue-600'
                              : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'
                          }`}
                        >
                          {isSelected ? '✓ ' : '+ '} {sug}
                        </button>
                      );
                    })}
                  </div>
                </div>
              </div>

              {/* Summary */}
              <div>
                <label className="block font-bold mb-1 text-slate-800">Ringkasan Artikel (Excerpt) *</label>
                <textarea
                  rows={2}
                  required
                  value={formData.summary}
                  onChange={e => setFormData({ ...formData, summary: e.target.value })}
                  placeholder="Tuliskan 1-2 kalimat ringkasan inti artikel untuk tampilan cuplikan kartu..."
                  className="w-full text-xs p-2.5 border border-slate-200 rounded-xl"
                />
              </div>

              {/* Content */}
              <div>
                <label className="block font-bold mb-1 text-slate-800">Konten Lengkap Artikel *</label>
                <textarea
                  rows={9}
                  required
                  value={formData.content}
                  onChange={e => setFormData({ ...formData, content: e.target.value })}
                  placeholder="Tuliskan naskah artikel lengkap di sini. Gunakan baris baru untuk paragraf..."
                  className="w-full text-xs p-3 border border-slate-200 rounded-xl font-mono leading-relaxed"
                />
              </div>

              {/* Status & Featured Options */}
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 bg-slate-50 rounded-2xl border border-slate-200">
                <div>
                  <label className="block font-bold mb-1.5 text-slate-800">Status Publikasi</label>
                  <div className="flex items-center gap-4">
                    <label className="flex items-center gap-1.5 cursor-pointer font-medium">
                      <input
                        type="radio"
                        name="pub_status"
                        checked={formData.status === 'published'}
                        onChange={() => setFormData({ ...formData, status: 'published' })}
                      />
                      <span className="text-emerald-700 font-semibold">Publikasikan (Live)</span>
                    </label>
                    <label className="flex items-center gap-1.5 cursor-pointer font-medium">
                      <input
                        type="radio"
                        name="pub_status"
                        checked={formData.status === 'draft'}
                        onChange={() => setFormData({ ...formData, status: 'draft' })}
                      />
                      <span className="text-slate-600">Simpan sebagai Draft</span>
                    </label>
                  </div>
                </div>

                <div className="flex items-center">
                  <label className="inline-flex items-center gap-2 cursor-pointer font-bold text-slate-800">
                    <input
                      type="checkbox"
                      checked={formData.isFeatured}
                      onChange={e => setFormData({ ...formData, isFeatured: e.target.checked })}
                      className="rounded text-blue-600 w-4 h-4"
                    />
                    <span>Jadikan Artikel Unggulan (Featured)</span>
                  </label>
                </div>
              </div>

              {/* Action Buttons */}
              <div className="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                <button
                  type="button"
                  onClick={() => {
                    setIsCreating(false);
                    setEditingArticle(null);
                  }}
                  className="px-4 py-2.5 border border-slate-300 rounded-xl text-slate-700 hover:bg-slate-50 cursor-pointer font-semibold"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  className="px-6 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl shadow-xs cursor-pointer flex items-center gap-1.5"
                >
                  <Check className="w-4 h-4" />
                  <span>Simpan Artikel & Gambar</span>
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Preview Modal */}
      {previewArticle && (
        <div className="fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-xs flex items-center justify-center p-4">
          <div className="bg-white rounded-3xl max-w-2xl w-full p-6 sm:p-8 shadow-2xl max-h-[90vh] overflow-y-auto space-y-4 text-xs">
            <div className="flex items-center justify-between border-b pb-3">
              <span className="text-xs font-bold text-blue-700 bg-blue-50 px-3 py-1 rounded-full">
                Pratinjau Artikel: {previewArticle.categoryName}
              </span>
              <button onClick={() => setPreviewArticle(null)} className="text-slate-400 hover:text-slate-700 cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>

            {previewArticle.imageUrl && (
              <div className="h-56 w-full rounded-2xl overflow-hidden border border-slate-200 bg-slate-900">
                <img
                  src={normalizeUniversalImageUrl(previewArticle.imageUrl) || previewArticle.imageUrl}
                  alt={previewArticle.title}
                  onError={handleUniversalImgError}
                  className="w-full h-full object-cover"
                />
              </div>
            )}

            {previewArticle.images && previewArticle.images.length > 1 && (
              <div className="grid grid-cols-4 gap-2">
                {previewArticle.images.map((im, i) => (
                  <div key={im.id || i} className="aspect-16/10 rounded-xl overflow-hidden border border-slate-200 bg-slate-100">
                    <img
                      src={normalizeUniversalImageUrl(im.imageUrl) || im.imageUrl}
                      alt={im.caption || ''}
                      onError={handleUniversalImgError}
                      className="w-full h-full object-cover"
                    />
                  </div>
                ))}
              </div>
            )}

            <h2 className="text-xl font-bold text-slate-900 leading-snug">{previewArticle.title}</h2>

            <div className="flex flex-wrap items-center gap-1.5">
              {previewArticle.labels?.map((lbl, idx) => (
                <span key={idx} className="px-2 py-0.5 bg-blue-50 text-blue-700 border border-blue-200 rounded text-[10px] font-semibold">
                  #{lbl}
                </span>
              ))}
              <span className="text-slate-400 text-[11px] ml-2">
                Oleh {previewArticle.author} · {previewArticle.createdAt}
              </span>
            </div>

            <div className="p-3 bg-slate-50 border-l-4 border-blue-600 rounded-r-lg italic text-slate-700">
              {previewArticle.summary}
            </div>

            <div className="text-slate-700 leading-relaxed whitespace-pre-line">
              {previewArticle.content}
            </div>

            <div className="pt-3 border-t flex justify-end">
              <button
                onClick={() => setPreviewArticle(null)}
                className="px-4 py-2 bg-slate-900 text-white rounded-xl font-semibold cursor-pointer"
              >
                Tutup Pratinjau
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Modal Pilih Banyak Foto dari Media & Upload Gambar */}
      <MediaLibraryPickerModal
        isOpen={isMediaPickerOpen}
        onClose={() => setIsMediaPickerOpen(false)}
        multiple
        title="Pilih Banyak Foto dari Media untuk Artikel"
        onSelect={(item: MediaLibraryItem) => {
          appendNewPhotosToForm([{ url: item.url, caption: item.title }]);
        }}
        onSelectMultiple={(items: MediaLibraryItem[]) => {
          appendNewPhotosToForm(items.map(it => ({ url: it.url, caption: it.title })));
        }}
      />
    </div>
  );
};
