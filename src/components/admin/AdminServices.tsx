import React, { useState } from 'react';
import {
  ServiceItem,
  ServiceCategory,
  PortfolioImageItem
} from '../../data/companyData';
import {
  Plus,
  Edit3,
  Trash2,
  Search,
  CheckCircle2,
  X,
  Check,
  Upload,
  Image as ImageIcon,
  FolderOpen,
  Link2,
  Star,
  Layers,
  Eye,
  EyeOff
} from 'lucide-react';
import {
  MediaLibraryPickerModal,
  recordUploadedMedia,
  compressImageToWebPDataUrl,
  normalizeUniversalImageUrl,
  handleUniversalImgError
} from './MediaLibraryPickerModal';

interface AdminServicesProps {
  services: ServiceItem[];
  categories: ServiceCategory[];
  onUpdateServices: (services: ServiceItem[]) => void;
}

export const AdminServices: React.FC<AdminServicesProps> = ({
  services,
  categories,
  onUpdateServices
}) => {
  const [search, setSearch] = useState('');
  const [selectedCat, setSelectedCat] = useState('all');
  const [editingService, setEditingService] = useState<ServiceItem | null>(null);
  const [isCreating, setIsCreating] = useState(false);
  const [toastMsg, setToastMsg] = useState('');

  // Form state for create / edit
  const [formData, setFormData] = useState<Partial<ServiceItem>>({
    name: '',
    categoryId: categories[0]?.id || 'cat_comp_net',
    summary: '',
    description: '',
    features: [''],
    brands: [],
    targetSectors: [],
    pdfPage: 4,
    verificationStatus: 'Standar Resmi KGS',
    adminNotes: '',
    isPublished: true,
    imageUrl: '',
    images: []
  });

  const [featuresText, setFeaturesText] = useState('');
  const [brandsText, setBrandsText] = useState('');
  const [sectorsText, setSectorsText] = useState('');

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

  const filtered = services.filter(s => {
    const matchSearch =
      s.name.toLowerCase().includes(search.toLowerCase()) ||
      s.summary.toLowerCase().includes(search.toLowerCase()) ||
      s.brands.some(b => b.toLowerCase().includes(search.toLowerCase()));
    const matchCat = selectedCat === 'all' || s.categoryId === selectedCat;
    return matchSearch && matchCat;
  });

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
          caption: `${srv.name} — Dokumentasi Layanan KGS`,
          sortOrder: 1,
          isPrimary: true
        }
      ];
    }
    return [];
  };

  const handleOpenEdit = (srv: ServiceItem) => {
    setEditingService(srv);
    const gallery = getInitialGallery(srv);
    setFormData({
      ...srv,
      imageUrl: srv.imageUrl || gallery[0]?.imageUrl || '',
      images: gallery
    });
    setFeaturesText(srv.features.join('\n'));
    setBrandsText(srv.brands.join(', '));
    setSectorsText(srv.targetSectors.join(', '));
    setMultiUrlsText('');
    setDefaultPhotoCaption('');
    setIsCreating(false);
  };

  const handleOpenCreate = () => {
    setFormData({
      name: '',
      categoryId: categories[0]?.id || 'cat_comp_net',
      summary: '',
      description: '',
      pdfPage: 4,
      verificationStatus: 'Tambahan Disetujui Admin',
      adminNotes: 'Ditambahkan oleh Admin CMS',
      isPublished: true,
      imageUrl: '',
      images: []
    });
    setFeaturesText('Instalasi dan Konfigurasi Standar Korporasi\nGaransi & Dukungan Teknis PT. KGS');
    setBrandsText('Panasonic, MikroTik, Netviel');
    setSectorsText('Perusahaan B2B, Pemerintahan, Rumah Sakit');
    setMultiUrlsText('');
    setDefaultPhotoCaption('');
    setIsCreating(true);
    setEditingService(null);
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
      const srvTitle = formData.name?.trim() || 'Dokumentasi Layanan KGS';
      const catObj = categories.find(c => c.id === formData.categoryId);
      const catLabel = catObj?.name || 'Produk & Layanan';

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
          id: `srv-img-${Date.now()}-${i}`,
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
      showToast(`✓ ${imageFiles.length} foto berhasil dikompresi ke WebP dan ditambahkan ke galeri layanan!`);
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
    const srvTitle = formData.name?.trim() || 'Dokumentasi Layanan KGS';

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
        id: `srv-url-${Date.now()}-${idx}`,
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
    showToast(`✓ ${lines.length} URL foto berhasil ditambahkan ke galeri layanan!`);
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
    const catObj = categories.find(c => c.id === formData.categoryId);
    const catName = catObj ? catObj.name : 'Computer & Networking';

    const parsedFeatures = featuresText
      .split('\n')
      .map(f => f.trim())
      .filter(Boolean);
    const parsedBrands = brandsText
      .split(',')
      .map(b => b.trim())
      .filter(Boolean);
    const parsedSectors = sectorsText
      .split(',')
      .map(s => s.trim())
      .filter(Boolean);

    // Also parse any pending URLs in multiUrlsText if user forgot to click "+ Tambahkan URL"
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
            id: `srv-url-save-${Date.now()}-${idx}`,
            imageUrl: normalized,
            caption:
              parts[1] ||
              defaultPhotoCaption.trim() ||
              `${formData.name || 'Layanan KGS'} — Foto ${galleryImages.length + 1}`,
            sortOrder: galleryImages.length + 1,
            isPrimary: galleryImages.length === 0
          });
        }
      });
    }

    if (galleryImages.length === 0 && formData.imageUrl?.trim()) {
      galleryImages.push({
        id: `srv-cover-${Date.now()}`,
        imageUrl: normalizeUniversalImageUrl(formData.imageUrl.trim()),
        caption: `${formData.name || 'Layanan KGS'} — Foto Utama`,
        sortOrder: 1,
        isPrimary: true
      });
    }

    const primaryImg = galleryImages.find(i => i.isPrimary) || galleryImages[0];
    const resolvedCover = primaryImg?.imageUrl || formData.imageUrl?.trim() || undefined;

    if (editingService) {
      const updated = services.map(s =>
        s.id === editingService.id
          ? ({
              ...s,
              ...formData,
              categoryName: catName,
              features: parsedFeatures,
              brands: parsedBrands,
              targetSectors: parsedSectors,
              imageUrl: resolvedCover,
              images: galleryImages
            } as ServiceItem)
          : s
      );
      onUpdateServices(updated);
      showToast(`Layanan "${formData.name}" beserta ${galleryImages.length} foto dokumentasi berhasil diperbarui!`);
    } else if (isCreating) {
      const newId = `srv_custom_${Date.now()}`;
      const newService: ServiceItem = {
        id: newId,
        categoryId: formData.categoryId || 'cat_comp_net',
        categoryName: catName,
        name: formData.name || 'Layanan Baru',
        slug: (formData.name || 'layanan-baru').toLowerCase().replace(/[^a-z0-9]+/g, '-'),
        summary: formData.summary || '',
        description: formData.description || '',
        features: parsedFeatures,
        brands: parsedBrands,
        targetSectors: parsedSectors,
        pdfPage: Number(formData.pdfPage) || 4,
        verificationStatus: (formData.verificationStatus as any) || 'Tambahan Disetujui Admin',
        adminNotes: formData.adminNotes || '',
        isPublished: formData.isPublished ?? true,
        order: services.length + 1,
        imageUrl: resolvedCover,
        images: galleryImages
      };
      onUpdateServices([newService, ...services]);
      showToast(`Layanan baru "${newService.name}" beserta ${galleryImages.length} foto berhasil ditambahkan!`);
    }

    setEditingService(null);
    setIsCreating(false);
  };

  const handleDelete = (id: string) => {
    if (confirm('Apakah Anda yakin ingin menghapus layanan ini dari katalog?')) {
      onUpdateServices(services.filter(s => s.id !== id));
    }
  };

  const togglePublish = (srv: ServiceItem) => {
    const updated = services.map(s =>
      s.id === srv.id ? { ...s, isPublished: !s.isPublished } : s
    );
    onUpdateServices(updated);
  };

  const galleryList = formData.images || [];

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-xl font-bold text-slate-900">
            Kelola Produk &amp; Layanan + Galeri Multi-Foto Dokumentasi
          </h2>
          <p className="text-xs text-slate-500">
            Tambah layanan baru, edit spesifikasi teknis, dan tambahkan banyak foto dokumentasi agar tampil interaktif di halaman website.
          </p>
        </div>

        <button
          onClick={handleOpenCreate}
          className="px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl flex items-center gap-1.5 shadow-xs transition cursor-pointer"
        >
          <Plus className="w-4 h-4" />
          <span>+ Tambah Layanan &amp; Banyak Foto</span>
        </button>
      </div>

      {toastMsg && (
        <div className="bg-emerald-50 border border-emerald-300 text-emerald-800 px-4 py-3 rounded-xl text-xs font-bold flex items-center justify-between">
          <span>{toastMsg}</span>
          <button onClick={() => setToastMsg('')} className="cursor-pointer">
            ✕
          </button>
        </div>
      )}

      {/* Search & Filter */}
      <div className="bg-white p-4 rounded-xl border border-slate-200 flex flex-col sm:flex-row gap-3 items-center justify-between">
        <div className="relative w-full sm:w-80">
          <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
          <input
            type="text"
            value={search}
            onChange={e => setSearch(e.target.value)}
            placeholder="Cari layanan atau brand..."
            className="w-full text-xs pl-9 pr-3 py-2 border border-slate-200 rounded-lg focus:ring-2 focus:ring-blue-500"
          />
        </div>

        <select
          value={selectedCat}
          onChange={e => setSelectedCat(e.target.value)}
          className="w-full sm:w-auto text-xs px-3 py-2 border border-slate-200 rounded-lg bg-white font-medium text-slate-700"
        >
          <option value="all">Semua Segmen ({services.length})</option>
          {categories.map(c => (
            <option key={c.id} value={c.id}>
              Segmen {c.segmentNumber}: {c.name}
            </option>
          ))}
        </select>
      </div>

      {/* Services Table with Multi-Photo Preview */}
      <div className="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs text-slate-700">
            <thead className="bg-slate-50 uppercase text-[10px] text-slate-500 border-b border-slate-200">
              <tr>
                <th className="p-3.5">Foto &amp; Galeri</th>
                <th className="p-3.5">Nama Layanan &amp; Ringkasan</th>
                <th className="p-3.5">Kategori Segmen</th>
                <th className="p-3.5">Brand / Prinsipal</th>
                <th className="p-3.5 text-center">Publikasi</th>
                <th className="p-3.5 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filtered.map(srv => {
                const srvGallery = getInitialGallery(srv);
                const coverUrl = srvGallery[0]?.imageUrl || srv.imageUrl;
                return (
                  <tr key={srv.id} className="hover:bg-slate-50 transition">
                    <td className="p-3.5 w-32">
                      {coverUrl ? (
                        <div className="space-y-1.5">
                          <div className="relative w-24 h-16 rounded-lg overflow-hidden bg-slate-900 border border-slate-200">
                            <img
                              src={normalizeUniversalImageUrl(coverUrl)}
                              alt={srv.name}
                              onError={handleUniversalImgError}
                              className="w-full h-full object-cover"
                            />
                            <span className="absolute bottom-1 right-1 px-1.5 py-0.5 rounded bg-blue-600/95 text-white text-[9px] font-extrabold">
                              🖼️ {srvGallery.length} Foto
                            </span>
                          </div>
                          {srvGallery.length > 1 && (
                            <div className="flex items-center gap-1">
                              {srvGallery.slice(0, 4).map(th => (
                                <img
                                  key={th.id}
                                  src={normalizeUniversalImageUrl(th.imageUrl)}
                                  alt=""
                                  onError={handleUniversalImgError}
                                  className="w-5 h-4 rounded object-cover border border-slate-200"
                                />
                              ))}
                            </div>
                          )}
                        </div>
                      ) : (
                        <button
                          type="button"
                          onClick={() => handleOpenEdit(srv)}
                          className="w-24 h-16 rounded-lg border border-dashed border-blue-300 bg-blue-50/50 hover:bg-blue-50 text-blue-600 flex flex-col items-center justify-center gap-1 text-[10px] font-bold cursor-pointer"
                        >
                          <ImageIcon className="w-4 h-4" />
                          <span>+ Tambah Foto</span>
                        </button>
                      )}
                    </td>
                    <td className="p-3.5 max-w-sm">
                      <div className="font-bold text-slate-900">{srv.name}</div>
                      <div className="text-slate-500 line-clamp-2 text-[11px] mt-0.5">
                        {srv.summary}
                      </div>
                    </td>
                    <td className="p-3.5">
                      <span className="inline-block text-[10px] font-semibold text-blue-700 bg-blue-50 px-2 py-0.5 rounded">
                        {srv.categoryName}
                      </span>
                    </td>
                    <td className="p-3.5">
                      <div className="flex flex-wrap gap-1">
                        {srv.brands.length > 0 ? (
                          srv.brands.map((b, i) => (
                            <span
                              key={i}
                              className="px-1.5 py-0.5 bg-slate-100 rounded text-[10px] font-medium"
                            >
                              {b}
                            </span>
                          ))
                        ) : (
                          <span className="text-slate-400 text-[10px]">-</span>
                        )}
                      </div>
                    </td>
                    <td className="p-3.5 text-center">
                      <button
                        onClick={() => togglePublish(srv)}
                        className={`px-2.5 py-1 rounded-full text-[10px] font-bold transition cursor-pointer ${
                          srv.isPublished
                            ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200'
                            : 'bg-slate-200 text-slate-600 hover:bg-slate-300'
                        }`}
                      >
                        {srv.isPublished ? 'Aktif' : 'Draft'}
                      </button>
                    </td>
                    <td className="p-3.5 text-right space-x-1.5 whitespace-nowrap">
                      <button
                        onClick={() => handleOpenEdit(srv)}
                        className="px-2.5 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 font-bold rounded-lg text-[11px] border border-blue-200 transition cursor-pointer inline-flex items-center gap-1"
                      >
                        <Edit3 className="w-3 h-3" />
                        <span>Edit &amp; +Foto</span>
                      </button>
                      <button
                        onClick={() => handleDelete(srv.id)}
                        className="px-2 py-1.5 text-rose-600 hover:bg-rose-50 rounded-lg text-[11px] border border-rose-200 transition cursor-pointer"
                      >
                        <Trash2 className="w-3 h-3 inline" />
                      </button>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </div>

      {/* Modal Form for Edit / Create with 3 Multi-Photo Alternatives */}
      {(editingService || isCreating) && (
        <div className="fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto">
          <div className="bg-white rounded-3xl max-w-4xl w-full p-6 sm:p-8 shadow-2xl max-h-[92vh] overflow-y-auto space-y-5 text-xs">
            <div className="flex items-center justify-between border-b pb-3">
              <div>
                <h3 className="text-base font-extrabold text-slate-900">
                  {isCreating
                    ? 'Tambah Produk / Layanan Baru + Galeri Multi-Foto'
                    : `Edit Layanan & Galeri Foto: ${editingService?.name}`}
                </h3>
                <p className="text-[11px] text-slate-500 mt-0.5">
                  Semua foto yang ditambahkan akan tampil di kartu layanan dan galeri interaktif pada modal detail layanan di website.
                </p>
              </div>
              <button
                onClick={() => {
                  setEditingService(null);
                  setIsCreating(false);
                }}
                className="text-slate-400 hover:text-slate-600 p-1 cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleSave} className="space-y-5">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label className="block font-bold mb-1 text-slate-700">Nama Layanan *</label>
                  <input
                    type="text"
                    required
                    value={formData.name}
                    onChange={e => setFormData({ ...formData, name: e.target.value })}
                    className="w-full text-xs p-2.5 border border-slate-300 rounded-xl font-bold"
                  />
                </div>
                <div>
                  <label className="block font-bold mb-1 text-slate-700">Kategori Segmen *</label>
                  <select
                    value={formData.categoryId}
                    onChange={e => setFormData({ ...formData, categoryId: e.target.value })}
                    className="w-full text-xs p-2.5 border border-slate-300 rounded-xl bg-white"
                  >
                    {categories.map(c => (
                      <option key={c.id} value={c.id}>
                        Segmen {c.segmentNumber}: {c.name}
                      </option>
                    ))}
                  </select>
                </div>
              </div>

              <div>
                <label className="block font-bold mb-1 text-slate-700">Ringkasan Singkat *</label>
                <input
                  type="text"
                  required
                  value={formData.summary}
                  onChange={e => setFormData({ ...formData, summary: e.target.value })}
                  className="w-full text-xs p-2.5 border border-slate-300 rounded-xl"
                />
              </div>

              <div>
                <label className="block font-bold mb-1 text-slate-700">Deskripsi Teknis Lengkap *</label>
                <textarea
                  rows={3}
                  required
                  value={formData.description}
                  onChange={e => setFormData({ ...formData, description: e.target.value })}
                  className="w-full text-xs p-2.5 border border-slate-300 rounded-xl"
                />
              </div>

              {/* ================================================================= */}
              {/* 3 ALTERNATIF MENAMBAHKAN BANYAK FOTO LAYANAN                      */}
              {/* ================================================================= */}
              <div className="p-5 rounded-2xl bg-gradient-to-br from-blue-50 via-indigo-50/50 to-slate-50 border-2 border-blue-200 space-y-4">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                  <div>
                    <span className="text-[10px] font-extrabold uppercase tracking-wider text-blue-600 block">
                      Galeri Multi-Foto Produk &amp; Layanan
                    </span>
                    <h4 className="text-sm font-extrabold text-slate-900">
                      🖼️ 3 Alternatif Menambahkan Banyak Foto Dokumentasi Layanan ({galleryList.length} Foto)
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

                {/* Caption Default */}
                <div>
                  <label className="block font-bold text-slate-700 mb-1 text-[11px]">
                    Keterangan / Caption Default untuk Foto Baru (Opsional)
                  </label>
                  <input
                    type="text"
                    value={defaultPhotoCaption}
                    onChange={e => setDefaultPhotoCaption(e.target.value)}
                    placeholder={`Contoh: Dokumentasi Instalasi ${formData.name || 'Layanan KGS'}`}
                    className="w-full border border-slate-300 rounded-xl p-2 bg-white text-xs"
                  />
                </div>

                {/* TAB 1: Multi-File & Folder Upload */}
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
                      Seluruh foto otomatis dikompresi ke format <strong>WebP kualitas tinggi (86%)</strong> agar halaman website cepat dimuat dan tajam.
                    </p>
                  </div>
                )}

                {/* TAB 2: Pilih Banyak dari Media Library */}
                {activePhotoTab === 'media' && (
                  <div className="p-4 bg-white rounded-xl border border-indigo-200 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                    <div>
                      <div className="font-bold text-slate-900">
                        Pilih Banyak Foto Sekaligus dari Pustaka Media &amp; Upload Gambar
                      </div>
                      <p className="text-[11px] text-slate-500 mt-0.5">
                        Gunakan foto yang sudah pernah di-upload di Media Library, Slide Show, atau Dokumentasi Proyek tanpa upload ulang.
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

                {/* TAB 3: Multi-URL / Google Drive */}
                {activePhotoTab === 'url' && (
                  <div className="p-4 bg-white rounded-xl border border-emerald-200 space-y-2.5">
                    <label className="block font-bold text-slate-800 text-[11px]">
                      Masukkan Banyak URL Gambar / Link Share Google Drive (1 Baris = 1 Foto, opsional <code>:: Caption</code>)
                    </label>
                    <textarea
                      rows={3}
                      value={multiUrlsText}
                      onChange={e => setMultiUrlsText(e.target.value)}
                      placeholder={
                        'https://drive.google.com/file/d/1A2B3C.../view?usp=sharing :: Instalasi Panel Utama\nuploads/media/foto-pekerjaan.webp :: Pengujian Lapangan'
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
                        <span>+ Tambahkan Semua URL ke Galeri Layanan</span>
                      </button>
                    </div>
                  </div>
                )}

                {/* Daftar Galeri Foto Layanan Saat Ini */}
                {galleryList.length > 0 && (
                  <div className="space-y-2 pt-2 border-t border-blue-200/70">
                    <div className="flex items-center justify-between">
                      <span className="font-extrabold text-slate-800 text-xs">
                        Daftar Foto Dokumentasi Layanan Ini ({galleryList.length} Foto — Tampil di Website)
                      </span>
                      <span className="text-[11px] text-slate-500">
                        Klik ★ untuk menjadikan Sampul Utama
                      </span>
                    </div>
                    <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                      {galleryList.map((img, idx) => (
                        <div
                          key={img.id}
                          className={`bg-white rounded-xl border-2 p-2 flex flex-col justify-between gap-2 shadow-2xs ${
                            img.isPrimary ? 'border-blue-600 ring-2 ring-blue-500/20' : 'border-slate-200'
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
                              <span className="absolute bottom-1 left-1 px-1.5 py-0.5 rounded bg-blue-600 text-white text-[9px] font-extrabold uppercase">
                                ★ Sampul Utama
                              </span>
                            )}
                          </div>

                          <input
                            type="text"
                            value={img.caption}
                            onChange={e => handleUpdatePhotoCaption(img.id, e.target.value)}
                            placeholder="Keterangan foto..."
                            className="w-full border border-slate-200 rounded-lg px-2 py-1 text-[11px]"
                          />

                          <div className="flex items-center justify-between pt-1 border-t border-slate-100 text-[11px]">
                            {!img.isPrimary ? (
                              <button
                                type="button"
                                onClick={() => handleSetPrimaryPhoto(img.id)}
                                className="text-blue-600 hover:underline font-bold cursor-pointer inline-flex items-center gap-0.5"
                              >
                                <Star className="w-3 h-3" />
                                <span>Jadikan Sampul</span>
                              </button>
                            ) : (
                              <span className="text-emerald-700 font-bold">★ Cover Aktif</span>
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

              <div>
                <label className="block font-bold mb-1 text-slate-700">
                  Fitur &amp; Lingkup Pekerjaan (Pisahkan dengan baris baru / Enter) *
                </label>
                <textarea
                  rows={4}
                  value={featuresText}
                  onChange={e => setFeaturesText(e.target.value)}
                  className="w-full text-xs p-2.5 border border-slate-300 rounded-xl font-mono"
                />
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label className="block font-bold mb-1 text-slate-700">
                    Brand / Prinsipal (Pisahkan dengan koma)
                  </label>
                  <input
                    type="text"
                    value={brandsText}
                    onChange={e => setBrandsText(e.target.value)}
                    placeholder="Panasonic, Sony, Netviel"
                    className="w-full text-xs p-2.5 border border-slate-300 rounded-xl"
                  />
                </div>
                <div>
                  <label className="block font-bold mb-1 text-slate-700">
                    Sektor Industri Target (Pisahkan dengan koma)
                  </label>
                  <input
                    type="text"
                    value={sectorsText}
                    onChange={e => setSectorsText(e.target.value)}
                    placeholder="Perhotelan, Rumah Sakit, BUMN"
                    className="w-full text-xs p-2.5 border border-slate-300 rounded-xl"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 bg-slate-50 p-3.5 rounded-xl border border-slate-200">
                <div>
                  <label className="block font-bold mb-1 text-slate-700">Status Standarisasi</label>
                  <select
                    value={formData.verificationStatus}
                    onChange={e =>
                      setFormData({ ...formData, verificationStatus: e.target.value as any })
                    }
                    className="w-full text-xs p-2 border border-slate-300 rounded-lg bg-white"
                  >
                    <option value="Standar Resmi KGS">Standar Resmi KGS</option>
                    <option value="Terverifikasi dari PDF">Terverifikasi dari PDF</option>
                    <option value="Tambahan Disetujui Admin">Tambahan Disetujui Admin</option>
                    <option value="Perlu Konfirmasi">Perlu Konfirmasi</option>
                  </select>
                </div>
                <div className="flex items-center pt-4">
                  <label className="inline-flex items-center gap-2 cursor-pointer font-bold text-slate-800">
                    <input
                      type="checkbox"
                      checked={formData.isPublished ?? true}
                      onChange={e => setFormData({ ...formData, isPublished: e.target.checked })}
                      className="rounded text-blue-600 w-4 h-4"
                    />
                    <span>Tampilkan Layanan &amp; Galeri Foto di Website Publik</span>
                  </label>
                </div>
              </div>

              <div className="flex items-center justify-end gap-2 pt-3 border-t">
                <button
                  type="button"
                  onClick={() => {
                    setEditingService(null);
                    setIsCreating(false);
                  }}
                  className="px-4 py-2.5 border border-slate-300 rounded-xl text-slate-700 hover:bg-slate-50 cursor-pointer font-semibold"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  className="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl shadow-xs cursor-pointer flex items-center gap-1.5"
                >
                  <Check className="w-4 h-4" />
                  <span>Simpan Layanan &amp; Galeri ({galleryList.length} Foto)</span>
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Modal Pilih Banyak Foto dari Media Library */}
      <MediaLibraryPickerModal
        isOpen={isMediaPickerOpen}
        onClose={() => setIsMediaPickerOpen(false)}
        multiple={true}
        title="Pilih Banyak Foto Dokumentasi Layanan dari Pustaka Media"
        onSelect={() => {}}
        onSelectMultiple={items => {
          if (!items || items.length === 0) return;
          const currentImages = [...(formData.images || [])];
          const srvTitle = formData.name?.trim() || 'Dokumentasi Layanan KGS';
          items.forEach((item, idx) => {
            currentImages.push({
              id: `srv-media-${Date.now()}-${idx}`,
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
          showToast(`✓ ${items.length} foto dari Pustaka Media berhasil ditambahkan ke layanan!`);
        }}
      />
    </div>
  );
};
