import React, { useState } from 'react';
import {
  ServiceItem,
  ServiceCategory,
  SERVICE_CATEGORIES,
  SERVICES_DATA,
  PortfolioImageItem
} from '../../data/companyData';
import {
  ShieldCheck,
  CheckCircle2,
  Plus,
  Edit3,
  Trash2,
  Search,
  X,
  Check,
  Eye,
  EyeOff,
  RotateCcw,
  Layers,
  Upload,
  FolderOpen,
  Link2,
  Star,
  Image as ImageIcon
} from 'lucide-react';
import {
  MediaLibraryPickerModal,
  recordUploadedMedia,
  compressImageToWebPDataUrl,
  normalizeUniversalImageUrl,
  handleUniversalImgError
} from './MediaLibraryPickerModal';

interface AdminAuditProps {
  services: ServiceItem[];
  categories?: ServiceCategory[];
  onUpdateServices?: (services: ServiceItem[]) => void;
}

export const AdminAudit: React.FC<AdminAuditProps> = ({
  services,
  categories = SERVICE_CATEGORIES,
  onUpdateServices
}) => {
  const [searchTerm, setSearchTerm] = useState('');
  const [selectedCategory, setSelectedCategory] = useState<string>('all');
  const [editingService, setEditingService] = useState<ServiceItem | null>(null);
  const [isAddingNew, setIsAddingNew] = useState(false);
  const [deleteConfirmId, setDeleteConfirmId] = useState<string | null>(null);
  const [toastMsg, setToastMsg] = useState<string>('');

  const [formData, setFormData] = useState<{
    name: string;
    categoryId: string;
    summary: string;
    description: string;
    featuresText: string;
    brandsText: string;
    verificationStatus: ServiceItem['verificationStatus'];
    isPublished: boolean;
    imageUrl: string;
    images: PortfolioImageItem[];
  }>({
    name: '',
    categoryId: categories[0]?.id || SERVICE_CATEGORIES[0].id,
    summary: '',
    description: '',
    featuresText: '',
    brandsText: '',
    verificationStatus: 'Standar Resmi KGS',
    isPublished: true,
    imageUrl: '',
    images: []
  });

  // Multi-photo alternatives state
  const [activePhotoTab, setActivePhotoTab] = useState<'upload' | 'media' | 'url'>('upload');
  const [multiUrlsText, setMultiUrlsText] = useState('');
  const [defaultPhotoCaption, setDefaultPhotoCaption] = useState('');
  const [isCompressing, setIsCompressing] = useState(false);
  const [isMediaPickerOpen, setIsMediaPickerOpen] = useState(false);

  const showToast = (msg: string) => {
    setToastMsg(msg);
    setTimeout(() => setToastMsg(''), 3500);
  };

  const getInitialGallery = (srv?: ServiceItem | null): PortfolioImageItem[] => {
    if (!srv) return [];
    if (srv.images && srv.images.length > 0) {
      return [...srv.images].sort((a, b) => (a.sortOrder || 0) - (b.sortOrder || 0));
    }
    if (srv.imageUrl) {
      return [
        {
          id: `${srv.id}-img-1`,
          imageUrl: srv.imageUrl,
          caption: `${srv.name} — Dokumentasi Standar Layanan KGS`,
          sortOrder: 1,
          isPrimary: true
        }
      ];
    }
    return [];
  };

  const verifiedCount = services.filter(
    s =>
      s.verificationStatus === 'Terverifikasi dari PDF' ||
      s.verificationStatus === 'Standar Resmi KGS' ||
      !s.verificationStatus
  ).length;
  const publishedCount = services.filter(s => s.isPublished).length;
  const customCount = services.filter(s => s.verificationStatus === 'Tambahan Disetujui Admin').length;

  const filteredServices = services.filter(s => {
    const matchCategory = selectedCategory === 'all' || s.categoryId === selectedCategory;
    const matchSearch =
      searchTerm === '' ||
      s.name.toLowerCase().includes(searchTerm.toLowerCase()) ||
      s.categoryName.toLowerCase().includes(searchTerm.toLowerCase()) ||
      s.summary.toLowerCase().includes(searchTerm.toLowerCase());
    return matchCategory && matchSearch;
  });

  const handleOpenAdd = () => {
    setEditingService(null);
    setFormData({
      name: '',
      categoryId: categories[0]?.id || SERVICE_CATEGORIES[0].id,
      summary: '',
      description: '',
      featuresText: 'Instalasi & Konfigurasi Standar Korporasi\nGaransi & Dukungan Teknis Resmi PT. KGS',
      brandsText: '',
      verificationStatus: 'Standar Resmi KGS',
      isPublished: true,
      imageUrl: '',
      images: []
    });
    setMultiUrlsText('');
    setDefaultPhotoCaption('');
    setIsAddingNew(true);
  };

  const handleOpenEdit = (srv: ServiceItem) => {
    setIsAddingNew(false);
    setEditingService(srv);
    const gallery = getInitialGallery(srv);
    setFormData({
      name: srv.name,
      categoryId: srv.categoryId,
      summary: srv.summary,
      description: srv.description || srv.summary,
      featuresText: (srv.features || []).join('\n'),
      brandsText: (srv.brands || []).join(', '),
      verificationStatus:
        srv.verificationStatus === 'Terverifikasi dari PDF'
          ? 'Standar Resmi KGS'
          : srv.verificationStatus || 'Standar Resmi KGS',
      isPublished: srv.isPublished,
      imageUrl: srv.imageUrl || gallery[0]?.imageUrl || '',
      images: gallery
    });
    setMultiUrlsText('');
    setDefaultPhotoCaption('');
  };

  // Alternative 1: Multi-File & Folder Upload with Auto WebP Compression
  const handleMultiFileUpload = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const fileList = e.target.files;
    if (!fileList || fileList.length === 0) return;

    const imageFiles = Array.from(fileList).filter(f => f.type.startsWith('image/'));
    if (imageFiles.length === 0) {
      alert('Pilih minimal 1 file gambar (JPG, PNG, WebP, GIF)!');
      return;
    }

    setIsCompressing(true);
    try {
      const currentImages = [...(formData.images || [])];
      const srvTitle = formData.name.trim() || 'Standar Layanan KGS';
      const catObj = categories.find(c => c.id === formData.categoryId);
      const catLabel = catObj?.name || 'Katalog 22 Standar';

      for (let i = 0; i < imageFiles.length; i++) {
        const file = imageFiles[i];
        const compressed = await compressImageToWebPDataUrl(file, 1600, 0.86);
        const cleanFileName = file.name.replace(/\.[^/.]+$/, '').replace(/[-_]+/g, ' ').trim();
        const caption =
          defaultPhotoCaption.trim() !== ''
            ? imageFiles.length > 1
              ? `${defaultPhotoCaption.trim()} (${i + 1})`
              : defaultPhotoCaption.trim()
            : `${srvTitle} — ${cleanFileName || `Foto ${currentImages.length + 1}`}`;

        recordUploadedMedia(
          compressed.dataUrl,
          caption,
          catLabel,
          file.name.replace(/\.[^/.]+$/, '') + '.webp'
        );

        currentImages.push({
          id: `std-img-${Date.now()}-${i}`,
          imageUrl: compressed.dataUrl,
          caption,
          sortOrder: currentImages.length + 1,
          isPrimary: currentImages.length === 0
        });
      }

      const primary = currentImages.find(img => img.isPrimary) || currentImages[0];
      setFormData(prev => ({
        ...prev,
        imageUrl: primary?.imageUrl || prev.imageUrl || '',
        images: currentImages
      }));
      showToast(`✓ ${imageFiles.length} foto berhasil dikompresi ke WebP dan ditambahkan ke katalog standar!`);
    } finally {
      setIsCompressing(false);
      e.target.value = '';
    }
  };

  // Alternative 3: Multi-URL / Google Drive Links
  const handleAddMultiUrls = () => {
    const lines = multiUrlsText
      .split(/\r?\n/)
      .map(l => l.trim())
      .filter(Boolean);
    if (lines.length === 0) return;

    const currentImages = [...(formData.images || [])];
    const srvTitle = formData.name.trim() || 'Standar Layanan KGS';

    lines.forEach((line, idx) => {
      const parts = line.split('::').map(s => s.trim());
      const rawUrl = parts[0];
      if (!rawUrl) return;
      const normalized = normalizeUniversalImageUrl(rawUrl);
      const caption =
        parts[1] ||
        defaultPhotoCaption.trim() ||
        `${srvTitle} — Foto ${currentImages.length + 1}`;

      currentImages.push({
        id: `std-url-${Date.now()}-${idx}`,
        imageUrl: normalized,
        caption,
        sortOrder: currentImages.length + 1,
        isPrimary: currentImages.length === 0
      });
    });

    const primary = currentImages.find(img => img.isPrimary) || currentImages[0];
    setFormData(prev => ({
      ...prev,
      imageUrl: primary?.imageUrl || prev.imageUrl || '',
      images: currentImages
    }));
    setMultiUrlsText('');
    showToast(`✓ ${lines.length} URL foto berhasil ditambahkan ke katalog standar!`);
  };

  const handleSetPrimaryPhoto = (imgId: string) => {
    const currentImages = (formData.images || []).map(img => ({
      ...img,
      isPrimary: img.id === imgId
    }));
    const primary = currentImages.find(img => img.isPrimary) || currentImages[0];
    setFormData(prev => ({
      ...prev,
      imageUrl: primary?.imageUrl || prev.imageUrl || '',
      images: currentImages
    }));
  };

  const handleUpdatePhotoCaption = (imgId: string, caption: string) => {
    const currentImages = (formData.images || []).map(img =>
      img.id === imgId ? { ...img, caption } : img
    );
    setFormData(prev => ({ ...prev, images: currentImages }));
  };

  const handleRemovePhoto = (imgId: string) => {
    const filteredImgs = (formData.images || [])
      .filter(img => img.id !== imgId)
      .map((img, idx) => ({ ...img, sortOrder: idx + 1 }));
    if (filteredImgs.length > 0 && !filteredImgs.some(img => img.isPrimary)) {
      filteredImgs[0].isPrimary = true;
    }
    const primary = filteredImgs.find(img => img.isPrimary) || filteredImgs[0];
    setFormData(prev => ({
      ...prev,
      imageUrl: primary?.imageUrl || '',
      images: filteredImgs
    }));
  };

  const handleSave = (e: React.FormEvent) => {
    e.preventDefault();
    if (!onUpdateServices || !formData.name.trim()) return;

    const catObj =
      categories.find(c => c.id === formData.categoryId) ||
      SERVICE_CATEGORIES.find(c => c.id === formData.categoryId) ||
      SERVICE_CATEGORIES[0];

    const parsedFeatures = formData.featuresText
      .split('\n')
      .map(f => f.trim())
      .filter(Boolean);

    const parsedBrands = formData.brandsText
      .split(',')
      .map(b => b.trim())
      .filter(Boolean);

    const galleryImages = [...(formData.images || [])];
    if (multiUrlsText.trim() !== '') {
      const lines = multiUrlsText
        .split(/\r?\n/)
        .map(l => l.trim())
        .filter(Boolean);
      lines.forEach((line, idx) => {
        const parts = line.split('::').map(s => s.trim());
        const normalized = normalizeUniversalImageUrl(parts[0]);
        if (normalized) {
          galleryImages.push({
            id: `std-url-save-${Date.now()}-${idx}`,
            imageUrl: normalized,
            caption:
              parts[1] ||
              defaultPhotoCaption.trim() ||
              `${formData.name} — Foto ${galleryImages.length + 1}`,
            sortOrder: galleryImages.length + 1,
            isPrimary: galleryImages.length === 0
          });
        }
      });
    }

    const primaryImg = galleryImages.find(i => i.isPrimary) || galleryImages[0];
    const resolvedCover = primaryImg?.imageUrl || formData.imageUrl?.trim() || undefined;

    if (isAddingNew) {
      const newItem: ServiceItem = {
        id: `srv-std-${Date.now()}`,
        categoryId: catObj.id,
        categoryName: catObj.name,
        name: formData.name.trim(),
        slug: formData.name.toLowerCase().replace(/[^a-z0-9]+/g, '-'),
        summary: formData.summary.trim() || formData.name.trim(),
        description: formData.description.trim() || formData.summary.trim(),
        features: parsedFeatures.length > 0 ? parsedFeatures : ['Layanan Terstandarisasi PT. KGS'],
        brands: parsedBrands,
        targetSectors: ['Perusahaan B2B', 'Instansi Pemerintah', 'Industri'],
        pdfPage: 4,
        verificationStatus: formData.verificationStatus,
        adminNotes: 'Standar Layanan Resmi PT. KGS',
        isPublished: formData.isPublished,
        order: services.length + 1,
        imageUrl: resolvedCover,
        images: galleryImages
      };
      onUpdateServices([...services, newItem]);
      setIsAddingNew(false);
      showToast(`Standar layanan "${newItem.name}" beserta ${galleryImages.length} foto berhasil ditambahkan.`);
    } else if (editingService) {
      const updated = services.map(s => {
        if (s.id === editingService.id) {
          return {
            ...s,
            name: formData.name.trim(),
            slug: formData.name.toLowerCase().replace(/[^a-z0-9]+/g, '-'),
            categoryId: catObj.id,
            categoryName: catObj.name,
            summary: formData.summary.trim(),
            description: formData.description.trim(),
            features: parsedFeatures.length > 0 ? parsedFeatures : s.features,
            brands: parsedBrands,
            verificationStatus: formData.verificationStatus,
            isPublished: formData.isPublished,
            imageUrl: resolvedCover,
            images: galleryImages
          };
        }
        return s;
      });
      onUpdateServices(updated);
      setEditingService(null);
      showToast(`Perubahan pada "${formData.name}" beserta ${galleryImages.length} foto berhasil disimpan.`);
    }
  };

  const handleConfirmDelete = (id: string, name: string) => {
    if (!onUpdateServices) return;
    onUpdateServices(services.filter(s => s.id !== id));
    setDeleteConfirmId(null);
    if (editingService?.id === id) {
      setEditingService(null);
    }
    showToast(`Layanan "${name}" telah dihapus dari katalog.`);
  };

  const handleTogglePublish = (srv: ServiceItem) => {
    if (!onUpdateServices) return;
    const updated = services.map(s =>
      s.id === srv.id ? { ...s, isPublished: !s.isPublished } : s
    );
    onUpdateServices(updated);
    showToast(
      `Status publikasi "${srv.name}" diubah menjadi ${!srv.isPublished ? 'Terbit' : 'Draft'}.`
    );
  };

  const handleResetDefaults = () => {
    if (!onUpdateServices) return;
    onUpdateServices(SERVICES_DATA);
    showToast('Katalog telah dikembalikan ke 22 Standar Layanan Default PT. KGS.');
  };

  const galleryList = formData.images || [];

  return (
    <div className="space-y-6">
      {/* Notification Toast */}
      {toastMsg && (
        <div className="bg-emerald-900 text-white px-4 py-3 rounded-xl shadow-lg flex items-center justify-between text-xs font-semibold animate-in fade-in duration-200">
          <div className="flex items-center gap-2">
            <Check className="w-4 h-4 text-emerald-400 shrink-0" />
            <span>{toastMsg}</span>
          </div>
          <button onClick={() => setToastMsg('')} className="text-emerald-300 hover:text-white cursor-pointer">
            <X className="w-4 h-4" />
          </button>
        </div>
      )}

      {/* Metric Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
          <div className="text-xs text-slate-500 font-semibold">Total Katalog Standar Layanan</div>
          <div className="text-3xl font-extrabold text-emerald-600 mt-1">{services.length} Layanan</div>
          <div className="text-[11px] text-slate-400 mt-1">
            {verifiedCount} Standar Resmi · {customCount} Tambahan Kustom
          </div>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
          <div className="text-xs text-slate-500 font-semibold">Status Tayang di Website</div>
          <div className="text-3xl font-extrabold text-blue-600 mt-1">{publishedCount} Aktif</div>
          <div className="text-[11px] text-slate-400 mt-1">
            {services.length - publishedCount} layanan berstatus Draft
          </div>
        </div>

        <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
          <div className="text-xs text-slate-500 font-semibold">Cakupan Segmen Solusi</div>
          <div className="text-3xl font-extrabold text-slate-900 mt-1">{categories.length} Segmen</div>
          <div className="text-[11px] text-slate-400 mt-1">
            IT, Telekomunikasi, CCTV, ISP KGSNet &amp; Infrastruktur
          </div>
        </div>
      </div>

      {/* Add / Edit Modal Form with 3 Multi-Photo Alternatives */}
      {(isAddingNew || editingService) && (
        <div className="bg-white rounded-2xl border-2 border-blue-500 p-6 shadow-xl space-y-5">
          <div className="flex items-center justify-between border-b border-slate-200 pb-3">
            <div className="flex items-center gap-2">
              <ShieldCheck className="w-5 h-5 text-blue-600" />
              <h3 className="text-sm font-bold text-slate-900">
                {isAddingNew
                  ? 'Tambah Standar Layanan Baru + Galeri Multi-Foto ke Katalog'
                  : `Edit Katalog Standar Layanan & Galeri Foto: ${editingService?.name}`}
              </h3>
            </div>
            <button
              type="button"
              onClick={() => {
                setIsAddingNew(false);
                setEditingService(null);
              }}
              className="p-1.5 text-slate-400 hover:text-slate-700 rounded-lg hover:bg-slate-100 cursor-pointer"
            >
              <X className="w-4 h-4" />
            </button>
          </div>

          <form onSubmit={handleSave} className="space-y-4 text-xs">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label className="block font-bold text-slate-700 mb-1">Nama Standar Layanan *</label>
                <input
                  type="text"
                  required
                  value={formData.name}
                  onChange={e => setFormData({ ...formData, name: e.target.value })}
                  placeholder="Contoh: Fiber Optic Installation & Splicing"
                  className="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-slate-900 focus:outline-none focus:border-blue-600 font-bold"
                />
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">Segmen Kategori Layanan *</label>
                <select
                  value={formData.categoryId}
                  onChange={e => setFormData({ ...formData, categoryId: e.target.value })}
                  className="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-slate-900 bg-white focus:outline-none focus:border-blue-600"
                >
                  {categories.map(c => (
                    <option key={c.id} value={c.id}>
                      Segmen {c.segmentNumber}: {c.name}
                    </option>
                  ))}
                </select>
              </div>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label className="block font-bold text-slate-700 mb-1">Status Standarisasi</label>
                <select
                  value={formData.verificationStatus}
                  onChange={e =>
                    setFormData({
                      ...formData,
                      verificationStatus: e.target.value as ServiceItem['verificationStatus']
                    })
                  }
                  className="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-slate-900 bg-white focus:outline-none focus:border-blue-600"
                >
                  <option value="Standar Resmi KGS">Standar Resmi KGS</option>
                  <option value="Tambahan Disetujui Admin">Tambahan Disetujui Admin</option>
                  <option value="Perlu Konfirmasi">Perlu Konfirmasi</option>
                </select>
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">Status Tayang Website Publik</label>
                <div className="flex items-center gap-4 pt-2">
                  <label className="flex items-center gap-2 cursor-pointer font-medium text-slate-700">
                    <input
                      type="radio"
                      checked={formData.isPublished === true}
                      onChange={() => setFormData({ ...formData, isPublished: true })}
                    />
                    <span>Terbitkan di Website</span>
                  </label>
                  <label className="flex items-center gap-2 cursor-pointer font-medium text-slate-700">
                    <input
                      type="radio"
                      checked={formData.isPublished === false}
                      onChange={() => setFormData({ ...formData, isPublished: false })}
                    />
                    <span>Sembunyikan (Draft)</span>
                  </label>
                </div>
              </div>
            </div>

            <div>
              <label className="block font-bold text-slate-700 mb-1">Ringkasan Singkat Layanan *</label>
              <textarea
                rows={2}
                required
                value={formData.summary}
                onChange={e => setFormData({ ...formData, summary: e.target.value })}
                placeholder="Ringkasan singkat layanan yang tampil pada kartu katalog..."
                className="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-slate-900 focus:outline-none focus:border-blue-600"
              />
            </div>

            <div>
              <label className="block font-bold text-slate-700 mb-1">Deskripsi &amp; Spesifikasi Teknis Lengkap</label>
              <textarea
                rows={3}
                value={formData.description}
                onChange={e => setFormData({ ...formData, description: e.target.value })}
                placeholder="Penjelasan ruang lingkup pekerjaan dan spesifikasi teknis..."
                className="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-slate-900 focus:outline-none focus:border-blue-600"
              />
            </div>

            {/* 3 ALTERNATIF MENAMBAHKAN BANYAK FOTO STANDAR LAYANAN */}
            <div className="p-5 rounded-2xl bg-gradient-to-br from-blue-50 via-indigo-50/50 to-slate-50 border-2 border-blue-200 space-y-4">
              <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                  <span className="text-[10px] font-extrabold uppercase tracking-wider text-blue-600 block">
                    Galeri Multi-Foto Katalog 22 Standar
                  </span>
                  <h4 className="text-sm font-extrabold text-slate-900">
                    🖼️ 3 Alternatif Menambahkan Banyak Foto ke Standar Layanan ({galleryList.length} Foto)
                  </h4>
                </div>

                <div className="flex flex-wrap gap-1.5">
                  <button
                    type="button"
                    onClick={() => setActivePhotoTab('upload')}
                    className={`px-3 py-1.5 rounded-xl font-bold text-[11px] cursor-pointer transition ${
                      activePhotoTab === 'upload'
                        ? 'bg-blue-600 text-white shadow-xs'
                        : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100'
                    }`}
                  >
                    1. Upload Banyak File / Folder (WebP)
                  </button>
                  <button
                    type="button"
                    onClick={() => setActivePhotoTab('media')}
                    className={`px-3 py-1.5 rounded-xl font-bold text-[11px] cursor-pointer transition ${
                      activePhotoTab === 'media'
                        ? 'bg-indigo-600 text-white shadow-xs'
                        : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100'
                    }`}
                  >
                    2. Pilih Banyak dari Media Library
                  </button>
                  <button
                    type="button"
                    onClick={() => setActivePhotoTab('url')}
                    className={`px-3 py-1.5 rounded-xl font-bold text-[11px] cursor-pointer transition ${
                      activePhotoTab === 'url'
                        ? 'bg-emerald-600 text-white shadow-xs'
                        : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100'
                    }`}
                  >
                    3. Tempel Banyak URL / Google Drive
                  </button>
                </div>
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1 text-[11px]">
                  Keterangan / Caption Default untuk Foto Baru (Opsional)
                </label>
                <input
                  type="text"
                  value={defaultPhotoCaption}
                  onChange={e => setDefaultPhotoCaption(e.target.value)}
                  placeholder={`Contoh: Dokumentasi ${formData.name || 'Standar Layanan KGS'}`}
                  className="w-full border border-slate-300 rounded-xl p-2 bg-white text-xs"
                />
              </div>

              {activePhotoTab === 'upload' && (
                <div className="p-4 bg-white rounded-xl border border-blue-200 space-y-3">
                  <div className="flex flex-wrap items-center gap-2.5">
                    <label className="px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl cursor-pointer inline-flex items-center gap-2 shadow-xs transition">
                      <Upload className="w-4 h-4" />
                      <span>{isCompressing ? 'Mengompresi ke WebP...' : '📂 Pilih Banyak Foto Sekaligus'}</span>
                      <input
                        type="file"
                        accept="image/*"
                        multiple
                        onChange={handleMultiFileUpload}
                        className="hidden"
                      />
                    </label>

                    <label className="px-4 py-2.5 bg-slate-900 hover:bg-slate-800 text-white font-bold rounded-xl cursor-pointer inline-flex items-center gap-2 shadow-xs transition">
                      <FolderOpen className="w-4 h-4 text-amber-400" />
                      <span>📁 Upload 1 Folder Foto Penuh</span>
                      <input
                        type="file"
                        accept="image/*"
                        multiple
                        {...({ webkitdirectory: '', directory: '' } as any)}
                        onChange={handleMultiFileUpload}
                        className="hidden"
                      />
                    </label>
                  </div>
                  <p className="text-[11px] text-slate-500">
                    Otomatis dikompresi ke format <strong>WebP kualitas tinggi (86%)</strong> dan langsung tampil di katalog layanan serta halaman website.
                  </p>
                </div>
              )}

              {activePhotoTab === 'media' && (
                <div className="p-4 bg-white rounded-xl border border-indigo-200 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                  <div>
                    <div className="font-bold text-slate-900">
                      Pilih Banyak Foto Sekaligus dari Pustaka Media &amp; Upload Gambar
                    </div>
                    <p className="text-[11px] text-slate-500 mt-0.5">
                      Klik beberapa foto dari Media Library, Slide Show, atau Dokumentasi Proyek sekaligus.
                    </p>
                  </div>
                  <button
                    type="button"
                    onClick={() => setIsMediaPickerOpen(true)}
                    className="px-4 py-2.5 bg-indigo-600 hover:bg-indigo-500 text-white font-bold rounded-xl cursor-pointer inline-flex items-center gap-2 shrink-0 shadow-xs"
                  >
                    <FolderOpen className="w-4 h-4" />
                    <span>🖼️ Buka Pustaka Media (Multi-Select)</span>
                  </button>
                </div>
              )}

              {activePhotoTab === 'url' && (
                <div className="p-4 bg-white rounded-xl border border-emerald-200 space-y-2.5">
                  <label className="block font-bold text-slate-800 text-[11px]">
                    Masukkan Banyak URL Gambar / Link Google Drive (1 Baris = 1 Foto, opsional <code>:: Caption</code>)
                  </label>
                  <textarea
                    rows={3}
                    value={multiUrlsText}
                    onChange={e => setMultiUrlsText(e.target.value)}
                    placeholder={
                      'https://drive.google.com/file/d/1A2B3C.../view?usp=sharing :: Foto Instalasi Standar\nuploads/media/foto-standar.webp :: Pengujian Lapangan'
                    }
                    className="w-full border border-slate-300 rounded-xl p-2.5 font-mono text-[11px]"
                  />
                  <div className="flex justify-end">
                    <button
                      type="button"
                      onClick={handleAddMultiUrls}
                      className="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white font-bold rounded-xl cursor-pointer inline-flex items-center gap-1.5 shadow-xs"
                    >
                      <Link2 className="w-3.5 h-3.5" />
                      <span>+ Tambahkan Semua URL ke Standar Layanan</span>
                    </button>
                  </div>
                </div>
              )}

              {galleryList.length > 0 && (
                <div className="space-y-2 pt-2 border-t border-blue-200/70">
                  <span className="font-extrabold text-slate-800 text-xs block">
                    Galeri Foto Standar Layanan Ini ({galleryList.length} Foto)
                  </span>
                  <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                    {galleryList.map((img, idx) => (
                      <div
                        key={img.id}
                        className={`bg-white rounded-xl border-2 p-2 flex flex-col justify-between gap-2 ${
                          img.isPrimary ? 'border-blue-600' : 'border-slate-200'
                        }`}
                      >
                        <div className="relative aspect-16/10 rounded-lg overflow-hidden bg-slate-900">
                          <img
                            src={normalizeUniversalImageUrl(img.imageUrl)}
                            alt={img.caption}
                            onError={handleUniversalImgError}
                            className="w-full h-full object-cover"
                          />
                          <span className="absolute top-1 left-1 px-1.5 py-0.5 rounded bg-slate-900/80 text-white text-[10px] font-bold">
                            #{idx + 1}
                          </span>
                          {img.isPrimary && (
                            <span className="absolute bottom-1 left-1 px-1.5 py-0.5 rounded bg-blue-600 text-white text-[9px] font-extrabold">
                              ★ Sampul
                            </span>
                          )}
                        </div>
                        <input
                          type="text"
                          value={img.caption}
                          onChange={e => handleUpdatePhotoCaption(img.id, e.target.value)}
                          className="w-full border border-slate-200 rounded px-2 py-1 text-[11px]"
                        />
                        <div className="flex items-center justify-between text-[11px] pt-1 border-t border-slate-100">
                          {!img.isPrimary ? (
                            <button
                              type="button"
                              onClick={() => handleSetPrimaryPhoto(img.id)}
                              className="text-blue-600 hover:underline font-bold cursor-pointer inline-flex items-center gap-0.5"
                            >
                              <Star className="w-3 h-3" />
                              <span>Sampul</span>
                            </button>
                          ) : (
                            <span className="text-emerald-700 font-bold">★ Utama</span>
                          )}
                          <button
                            type="button"
                            onClick={() => handleRemovePhoto(img.id)}
                            className="text-rose-600 hover:underline font-bold cursor-pointer"
                          >
                            Hapus
                          </button>
                        </div>
                      </div>
                    ))}
                  </div>
                </div>
              )}
            </div>

            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label className="block font-bold text-slate-700 mb-1">
                  Poin Spesifikasi / Fitur Utama (1 baris = 1 fitur)
                </label>
                <textarea
                  rows={3}
                  value={formData.featuresText}
                  onChange={e => setFormData({ ...formData, featuresText: e.target.value })}
                  placeholder="Survei & Perancangan Topologi&#10;Instalasi & Terminasi&#10;Garansi Resmi"
                  className="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-slate-900 focus:outline-none focus:border-blue-600"
                />
              </div>

              <div>
                <label className="block font-bold text-slate-700 mb-1">
                  Brand / Prinsipal Pendukung (Pisahkan dengan koma)
                </label>
                <textarea
                  rows={3}
                  value={formData.brandsText}
                  onChange={e => setFormData({ ...formData, brandsText: e.target.value })}
                  placeholder="Contoh: Panasonic, Sony, Netviel, MikroTik, Ubiquiti"
                  className="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-slate-900 focus:outline-none focus:border-blue-600"
                />
              </div>
            </div>

            <div className="flex items-center justify-end gap-2 pt-3 border-t border-slate-200">
              <button
                type="button"
                onClick={() => {
                  setIsAddingNew(false);
                  setEditingService(null);
                }}
                className="px-4 py-2 border border-slate-300 text-slate-700 font-semibold rounded-xl hover:bg-slate-100 cursor-pointer"
              >
                Batal
              </button>
              <button
                type="submit"
                className="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl shadow-xs flex items-center gap-1.5 cursor-pointer"
              >
                <Check className="w-4 h-4" />
                <span>Simpan Standar Layanan &amp; Galeri ({galleryList.length} Foto)</span>
              </button>
            </div>
          </form>
        </div>
      )}

      {/* Search, Filter & Action Toolbar */}
      <div className="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-4 text-xs">
        <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 flex-1">
          <div className="relative flex-1 max-w-md">
            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
            <input
              type="text"
              value={searchTerm}
              onChange={e => setSearchTerm(e.target.value)}
              placeholder="Cari nama standar layanan, segmen, atau ringkasan..."
              className="w-full bg-slate-50 border border-slate-200 rounded-xl pl-9 pr-3 py-2 text-xs text-slate-800 focus:outline-none focus:border-blue-600 focus:bg-white"
            />
          </div>

          <select
            value={selectedCategory}
            onChange={e => setSelectedCategory(e.target.value)}
            className="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-blue-600"
          >
            <option value="all">Semua Segmen ({services.length})</option>
            {categories.map(c => (
              <option key={c.id} value={c.id}>
                Segmen {c.segmentNumber}: {c.name}
              </option>
            ))}
          </select>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <button
            type="button"
            onClick={handleResetDefaults}
            className="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold rounded-xl transition flex items-center gap-1.5 cursor-pointer"
            title="Kembalikan ke 22 Standar Layanan Default"
          >
            <RotateCcw className="w-3.5 h-3.5" />
            <span>Reset Default (22)</span>
          </button>

          <button
            type="button"
            onClick={handleOpenAdd}
            className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl shadow-xs transition flex items-center gap-1.5 cursor-pointer"
          >
            <Plus className="w-4 h-4" />
            <span>+ Tambah Standar &amp; Banyak Foto</span>
          </button>
        </div>
      </div>

      {/* Interactive Table of Services Standar */}
      <div className="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div className="p-4 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2 bg-slate-50/60">
          <div className="flex items-center gap-2">
            <Layers className="w-4 h-4 text-blue-600" />
            <h4 className="font-bold text-slate-900 text-xs">
              Tabel Katalog Standar Layanan Terdaftar ({filteredServices.length} Layanan)
            </h4>
          </div>
          <span className="text-[11px] text-slate-500">
            Klik tombol <strong>Edit &amp; +Foto</strong> untuk menambahkan banyak foto dokumentasi ke standar layanan
          </span>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-xs text-left">
            <thead className="bg-slate-50 text-slate-600 font-bold border-b border-slate-200 uppercase text-[10px]">
              <tr>
                <th className="py-3 px-4 w-12">Kode</th>
                <th className="py-3 px-4 w-28">Galeri Foto</th>
                <th className="py-3 px-4">Nama Standar Layanan &amp; Ringkasan</th>
                <th className="py-3 px-4">Segmen Kategori</th>
                <th className="py-3 px-4">Status Standar</th>
                <th className="py-3 px-4 text-center">Tayang</th>
                <th className="py-3 px-4 text-right">Aksi (Edit / +Foto / Hapus)</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filteredServices.length === 0 ? (
                <tr>
                  <td colSpan={7} className="py-8 text-center text-slate-400">
                    Tidak ada standar layanan yang sesuai dengan pencarian Anda.
                  </td>
                </tr>
              ) : (
                filteredServices.map((s, idx) => {
                  const srvGallery = getInitialGallery(s);
                  const coverUrl = srvGallery[0]?.imageUrl || s.imageUrl;
                  return (
                    <tr key={s.id} className="hover:bg-slate-50/80 transition-colors">
                      <td className="py-3 px-4 font-mono font-bold text-slate-500">#{idx + 1}</td>
                      <td className="py-3 px-4">
                        {coverUrl ? (
                          <div className="space-y-1">
                            <div className="relative w-20 h-14 rounded-lg overflow-hidden bg-slate-900 border border-slate-200">
                              <img
                                src={normalizeUniversalImageUrl(coverUrl)}
                                alt={s.name}
                                onError={handleUniversalImgError}
                                className="w-full h-full object-cover"
                              />
                              <span className="absolute bottom-1 right-1 px-1 py-0.5 rounded bg-blue-600/95 text-white text-[9px] font-extrabold">
                                🖼️ {srvGallery.length}
                              </span>
                            </div>
                          </div>
                        ) : (
                          <button
                            type="button"
                            onClick={() => handleOpenEdit(s)}
                            className="w-20 h-14 rounded-lg border border-dashed border-blue-300 bg-blue-50/50 hover:bg-blue-50 text-blue-600 flex flex-col items-center justify-center gap-0.5 text-[9px] font-bold cursor-pointer"
                          >
                            <ImageIcon className="w-3.5 h-3.5" />
                            <span>+ Foto</span>
                          </button>
                        )}
                      </td>
                      <td className="py-3 px-4 max-w-md">
                        <div className="font-bold text-slate-900">{s.name}</div>
                        <div className="text-[11px] text-slate-500 line-clamp-1 mt-0.5">{s.summary}</div>
                        {s.brands && s.brands.length > 0 && (
                          <div className="flex flex-wrap gap-1 mt-1">
                            {s.brands.map((b, i) => (
                              <span
                                key={i}
                                className="px-1.5 py-0.5 bg-slate-100 text-slate-600 rounded text-[10px] font-medium"
                              >
                                {b}
                              </span>
                            ))}
                          </div>
                        )}
                      </td>
                      <td className="py-3 px-4 font-semibold text-slate-700">{s.categoryName}</td>
                      <td className="py-3 px-4">
                        <span className="px-2.5 py-1 bg-emerald-100 text-emerald-800 rounded-md text-[10px] font-bold inline-flex items-center gap-1">
                          <CheckCircle2 className="w-3 h-3 text-emerald-600" />
                          <span>
                            {s.verificationStatus === 'Terverifikasi dari PDF'
                              ? 'Standar Resmi KGS'
                              : s.verificationStatus || 'Standar Resmi KGS'}
                          </span>
                        </span>
                      </td>
                      <td className="py-3 px-4 text-center">
                        <button
                          type="button"
                          onClick={() => handleTogglePublish(s)}
                          className="cursor-pointer inline-flex items-center gap-1 px-2 py-1 rounded-md hover:bg-slate-100 transition"
                          title="Klik untuk mengubah status tayang"
                        >
                          {s.isPublished ? (
                            <span className="inline-flex items-center gap-1 text-emerald-600 font-bold text-[11px]">
                              <Eye className="w-3.5 h-3.5" /> Aktif
                            </span>
                          ) : (
                            <span className="inline-flex items-center gap-1 text-slate-400 font-semibold text-[11px]">
                              <EyeOff className="w-3.5 h-3.5" /> Draft
                            </span>
                          )}
                        </button>
                      </td>
                      <td className="py-3 px-4 text-right">
                        {deleteConfirmId === s.id ? (
                          <div className="inline-flex items-center justify-end gap-1.5 bg-rose-50 border border-rose-200 px-2 py-1 rounded-lg">
                            <span className="text-[10px] font-bold text-rose-800">Yakin hapus?</span>
                            <button
                              type="button"
                              onClick={() => handleConfirmDelete(s.id, s.name)}
                              className="px-2 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded text-[10px] font-bold cursor-pointer"
                            >
                              Ya, Hapus
                            </button>
                            <button
                              type="button"
                              onClick={() => setDeleteConfirmId(null)}
                              className="px-2 py-1 bg-white border border-slate-300 text-slate-600 rounded text-[10px] font-semibold cursor-pointer"
                            >
                              Batal
                            </button>
                          </div>
                        ) : (
                          <div className="inline-flex items-center justify-end gap-1.5">
                            <button
                              type="button"
                              onClick={() => handleOpenEdit(s)}
                              className="px-2.5 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-lg font-semibold text-[11px] inline-flex items-center gap-1 transition cursor-pointer"
                              title="Edit Standar Layanan & Tambah Banyak Foto"
                            >
                              <Edit3 className="w-3.5 h-3.5" />
                              <span>Edit &amp; +Foto</span>
                            </button>
                            <button
                              type="button"
                              onClick={() => setDeleteConfirmId(s.id)}
                              className="px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg font-semibold text-[11px] inline-flex items-center gap-1 transition cursor-pointer"
                              title="Hapus Standar Layanan"
                            >
                              <Trash2 className="w-3.5 h-3.5" />
                              <span>Hapus</span>
                            </button>
                          </div>
                        )}
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Modal Pilih Banyak Foto dari Media Library */}
      <MediaLibraryPickerModal
        isOpen={isMediaPickerOpen}
        onClose={() => setIsMediaPickerOpen(false)}
        multiple={true}
        title="Pilih Banyak Foto Standar Layanan dari Pustaka Media"
        onSelect={() => {}}
        onSelectMultiple={items => {
          if (!items || items.length === 0) return;
          const currentImages = [...(formData.images || [])];
          const srvTitle = formData.name.trim() || 'Standar Layanan KGS';
          items.forEach((item, idx) => {
            currentImages.push({
              id: `std-media-${Date.now()}-${idx}`,
              imageUrl: item.url,
              caption:
                defaultPhotoCaption.trim() ||
                item.title ||
                `${srvTitle} — Foto ${currentImages.length + 1}`,
              sortOrder: currentImages.length + 1,
              isPrimary: currentImages.length === 0
            });
          });
          const primary = currentImages.find(i => i.isPrimary) || currentImages[0];
          setFormData(prev => ({
            ...prev,
            imageUrl: primary?.imageUrl || prev.imageUrl || '',
            images: currentImages
          }));
          showToast(`✓ ${items.length} foto dari Pustaka Media berhasil ditambahkan ke standar layanan!`);
        }}
      />
    </div>
  );
};
