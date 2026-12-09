import React, { useState } from 'react';
import { ClientItem, PortfolioImageItem } from '../../data/companyData';
import {
  Plus,
  Trash2,
  Search,
  Edit3,
  X,
  Upload,
  ExternalLink,
  Check,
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

interface AdminClientsProps {
  clients: ClientItem[];
  onUpdateClients: (clients: ClientItem[]) => void;
}

export const AdminClients: React.FC<AdminClientsProps> = ({ clients, onUpdateClients }) => {
  const [searchTerm, setSearchTerm] = useState('');
  const [isFormOpen, setIsFormOpen] = useState(false);
  const [editingClient, setEditingClient] = useState<ClientItem | null>(null);
  const [toast, setToast] = useState('');
  const [formData, setFormData] = useState<Partial<ClientItem>>({
    name: '',
    category: '',
    location: '',
    serviceCategory: 'PABX & Billing System',
    imageUrl: '',
    logoUrl: '',
    websiteUrl: '',
    pdfPage: 9,
    images: []
  });

  // Multi-photo alternatives state
  const [activePhotoTab, setActivePhotoTab] = useState<'upload' | 'media' | 'url'>('upload');
  const [multiUrlsText, setMultiUrlsText] = useState('');
  const [defaultPhotoCaption, setDefaultPhotoCaption] = useState('');
  const [isCompressing, setIsCompressing] = useState(false);
  const [isMediaPickerOpen, setIsMediaPickerOpen] = useState(false);

  const showToast = (msg: string) => {
    setToast(msg);
    setTimeout(() => setToast(''), 3500);
  };

  const getClientGallery = (c?: ClientItem | null): PortfolioImageItem[] => {
    if (!c) return [];
    if (c.images && c.images.length > 0) {
      return [...c.images].sort((a, b) => (a.sortOrder || 0) - (b.sortOrder || 0));
    }
    const img = c.imageUrl || c.logoUrl;
    if (img) {
      return [
        {
          id: `${c.id}-img-1`,
          imageUrl: img,
          caption: `${c.name} — ${c.serviceCategory}`,
          sortOrder: 1,
          isPrimary: true
        }
      ];
    }
    return [];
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
      const clientTitle = formData.name?.trim() || 'Dokumentasi Klien KGS';

      for (let i = 0; i < imageFiles.length; i++) {
        const file = imageFiles[i];
        const compressed = await compressImageToWebPDataUrl(file, 1600, 0.86);
        const cleanFileName = file.name.replace(/\.[^/.]+$/, '').replace(/[-_]+/g, ' ').trim();
        const caption =
          defaultPhotoCaption.trim() !== ''
            ? imageFiles.length > 1
              ? `${defaultPhotoCaption.trim()} (${i + 1})`
              : defaultPhotoCaption.trim()
            : `${clientTitle} — ${cleanFileName || `Foto ${currentImages.length + 1}`}`;

        recordUploadedMedia(
          compressed.dataUrl,
          caption,
          'Daftar Klien B2B',
          file.name.replace(/\.[^/.]+$/, '') + '.webp'
        );

        currentImages.push({
          id: `client-img-${Date.now()}-${i}`,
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
        logoUrl: primary?.imageUrl || prev.logoUrl || '',
        images: currentImages
      }));
      showToast(`✓ ${imageFiles.length} foto/logo klien berhasil dikompresi ke WebP dan ditambahkan!`);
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
    const clientTitle = formData.name?.trim() || 'Dokumentasi Klien KGS';

    lines.forEach((line, idx) => {
      const parts = line.split('::').map(s => s.trim());
      const rawUrl = parts[0];
      if (!rawUrl) return;
      const normalized = normalizeUniversalImageUrl(rawUrl);
      const caption =
        parts[1] ||
        defaultPhotoCaption.trim() ||
        `${clientTitle} — Foto ${currentImages.length + 1}`;

      currentImages.push({
        id: `client-url-${Date.now()}-${idx}`,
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
      logoUrl: primary?.imageUrl || prev.logoUrl || '',
      images: currentImages
    }));
    setMultiUrlsText('');
    showToast(`✓ ${lines.length} URL foto/logo klien berhasil ditambahkan!`);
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
      logoUrl: primary?.imageUrl || prev.logoUrl || '',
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
      logoUrl: primary?.imageUrl || '',
      images: filteredImgs
    }));
  };

  const openAddForm = () => {
    setEditingClient(null);
    setFormData({
      name: '',
      category: 'Korporasi & Instansi',
      location: 'Palembang, Sumatera Selatan',
      serviceCategory: 'Dedicated Internet KGSNet & Infrastruktur',
      imageUrl: '',
      logoUrl: '',
      websiteUrl: '',
      pdfPage: 9,
      images: []
    });
    setMultiUrlsText('');
    setDefaultPhotoCaption('');
    setIsFormOpen(true);
  };

  const openEditForm = (client: ClientItem) => {
    setEditingClient(client);
    const gallery = getClientGallery(client);
    setFormData({
      name: client.name,
      category: client.category || 'Korporasi & Instansi',
      location: client.location || 'Palembang, Sumatera Selatan',
      serviceCategory: client.serviceCategory,
      imageUrl: client.imageUrl || client.logoUrl || gallery[0]?.imageUrl || '',
      logoUrl: client.logoUrl || client.imageUrl || gallery[0]?.imageUrl || '',
      websiteUrl: client.websiteUrl || '',
      pdfPage: client.pdfPage || 9,
      images: gallery
    });
    setMultiUrlsText('');
    setDefaultPhotoCaption('');
    setIsFormOpen(true);
  };

  const handleSave = (e: React.FormEvent) => {
    e.preventDefault();
    if (!formData.name?.trim()) return;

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
            id: `client-url-save-${Date.now()}-${idx}`,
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

    if (galleryImages.length === 0 && formData.imageUrl?.trim()) {
      galleryImages.push({
        id: `client-cover-${Date.now()}`,
        imageUrl: normalizeUniversalImageUrl(formData.imageUrl.trim()),
        caption: `${formData.name} — Foto/Logo Klien`,
        sortOrder: 1,
        isPrimary: true
      });
    }

    const primaryImg = galleryImages.find(i => i.isPrimary) || galleryImages[0];
    const resolvedCover = primaryImg?.imageUrl || formData.imageUrl?.trim() || undefined;

    if (editingClient) {
      const updated = clients.map(c =>
        c.id === editingClient.id
          ? {
              ...c,
              name: formData.name!.trim(),
              category: (formData.category || 'Korporasi & Instansi').trim(),
              location: (formData.location || 'Palembang').trim(),
              serviceCategory: (formData.serviceCategory || 'Infrastruktur IT & Telekomunikasi').trim(),
              imageUrl: resolvedCover,
              logoUrl: resolvedCover,
              websiteUrl: formData.websiteUrl?.trim() || undefined,
              images: galleryImages
            }
          : c
      );
      onUpdateClients(updated);
      showToast(`Data & ${galleryImages.length} foto klien "${formData.name}" berhasil diperbarui!`);
    } else {
      const item: ClientItem = {
        id: `c-custom-${Date.now()}`,
        name: formData.name.trim(),
        category: (formData.category || 'Korporasi & Instansi').trim(),
        location: (formData.location || 'Palembang').trim(),
        serviceCategory: (formData.serviceCategory || 'Infrastruktur IT & Telekomunikasi').trim(),
        imageUrl: resolvedCover,
        logoUrl: resolvedCover,
        websiteUrl: formData.websiteUrl?.trim() || undefined,
        pdfPage: Number(formData.pdfPage) || 9,
        images: galleryImages
      };
      onUpdateClients([item, ...clients]);
      showToast(`Klien baru "${item.name}" beserta ${galleryImages.length} foto berhasil ditambahkan!`);
    }

    setIsFormOpen(false);
    setEditingClient(null);
  };

  const handleDelete = (id: string) => {
    if (confirm('Hapus klien ini dari daftar klien terverifikasi?')) {
      onUpdateClients(clients.filter(c => c.id !== id));
      showToast('Data klien berhasil dihapus.');
    }
  };

  const filtered = clients.filter(
    c =>
      c.name.toLowerCase().includes(searchTerm.toLowerCase()) ||
      c.serviceCategory.toLowerCase().includes(searchTerm.toLowerCase()) ||
      c.category.toLowerCase().includes(searchTerm.toLowerCase()) ||
      (c.location && c.location.toLowerCase().includes(searchTerm.toLowerCase()))
  );

  const galleryList = formData.images || [];

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
        <div>
          <span className="text-[11px] font-bold uppercase tracking-wider text-blue-600">
            Manajemen Direktori Klien B2B
          </span>
          <h2 className="text-lg font-extrabold text-slate-900">
            🏢 Daftar Klien &amp; Galeri Multi-Foto / Logo Mitra ({clients.length} Entitas)
          </h2>
          <p className="text-xs text-slate-500 mt-0.5">
            Unggah banyak foto dokumentasi proyek atau logo instansi klien untuk ditampilkan secara interaktif di halaman website.
          </p>
        </div>

        <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 w-full sm:w-auto">
          <div className="relative w-full sm:w-64">
            <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
            <input
              type="text"
              placeholder="Cari nama klien, sektor, solusi..."
              value={searchTerm}
              onChange={e => setSearchTerm(e.target.value)}
              className="w-full bg-slate-50 border border-slate-200 rounded-xl pl-9 pr-3 py-2 text-xs text-slate-800 focus:outline-none focus:border-blue-600"
            />
          </div>

          <button
            type="button"
            onClick={openAddForm}
            className="px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl flex items-center justify-center gap-2 cursor-pointer shrink-0 shadow-xs"
          >
            <Plus className="w-4 h-4" />
            <span>+ Tambah Klien &amp; Banyak Foto</span>
          </button>
        </div>
      </div>

      {toast && (
        <div className="bg-emerald-50 border border-emerald-300 text-emerald-800 px-4 py-3 rounded-xl text-xs font-bold flex items-center justify-between">
          <span className="flex items-center gap-2">
            <Check className="w-4 h-4 text-emerald-600" />
            {toast}
          </span>
          <button onClick={() => setToast('')} className="cursor-pointer">
            ✕
          </button>
        </div>
      )}

      {isFormOpen && (
        <form
          onSubmit={handleSave}
          className="bg-white p-6 rounded-2xl border-2 border-blue-200 shadow-sm space-y-5 text-xs"
        >
          <div className="flex items-center justify-between border-b border-slate-200 pb-3">
            <div>
              <span className="font-extrabold text-slate-900 text-sm">
                {editingClient
                  ? `Edit Data & Galeri Foto Klien: ${editingClient.name}`
                  : 'Tambah Klien B2B Baru + Galeri Multi-Foto'}
              </span>
              <p className="text-[11px] text-slate-500">
                Mendukung 3 alternatif menambahkan banyak foto/logo klien sekaligus agar tampil di halaman Client / Pelanggan website.
              </p>
            </div>
            <button
              type="button"
              onClick={() => {
                setIsFormOpen(false);
                setEditingClient(null);
              }}
              className="text-slate-400 hover:text-slate-600 cursor-pointer"
            >
              <X className="w-4 h-4" />
            </button>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
              <label className="block font-bold text-slate-700 mb-1">
                Nama Perusahaan / Instansi Klien *
              </label>
              <input
                type="text"
                required
                value={formData.name || ''}
                onChange={e => setFormData({ ...formData, name: e.target.value })}
                className="w-full border border-slate-300 rounded-xl p-2.5 font-bold"
                placeholder="Contoh: PT. Bukit Asam / RSUD"
              />
            </div>
            <div>
              <label className="block font-bold text-slate-700 mb-1">
                Bidang Industri / Sektor
              </label>
              <input
                type="text"
                value={formData.category || ''}
                onChange={e => setFormData({ ...formData, category: e.target.value })}
                className="w-full border border-slate-300 rounded-xl p-2.5"
                placeholder="Contoh: BUMN / Perbankan / Rumah Sakit"
              />
            </div>
            <div>
              <label className="block font-bold text-slate-700 mb-1">
                Solusi Pekerjaan KGS *
              </label>
              <input
                type="text"
                required
                value={formData.serviceCategory || ''}
                onChange={e => setFormData({ ...formData, serviceCategory: e.target.value })}
                className="w-full border border-slate-300 rounded-xl p-2.5"
                placeholder="Contoh: Dedicated Internet / PABX / Tower"
              />
            </div>
            <div>
              <label className="block font-bold text-slate-700 mb-1">
                Lokasi Proyek / Wilayah
              </label>
              <input
                type="text"
                value={formData.location || ''}
                onChange={e => setFormData({ ...formData, location: e.target.value })}
                className="w-full border border-slate-300 rounded-xl p-2.5"
                placeholder="Contoh: Palembang, Sumatera Selatan"
              />
            </div>
          </div>

          <div>
            <label className="block font-bold text-slate-700 mb-1">
              Link Website Klien / Referensi (Opsional)
            </label>
            <input
              type="text"
              value={formData.websiteUrl || ''}
              onChange={e => setFormData({ ...formData, websiteUrl: e.target.value })}
              className="w-full border border-slate-300 rounded-xl p-2.5 font-mono"
              placeholder="https://..."
            />
          </div>

          {/* 3 ALTERNATIF MENAMBAHKAN BANYAK FOTO / LOGO KLIEN */}
          <div className="p-5 rounded-2xl bg-gradient-to-br from-blue-50 via-indigo-50/50 to-slate-50 border-2 border-blue-200 space-y-4">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
              <div>
                <span className="text-[10px] font-extrabold uppercase tracking-wider text-blue-600 block">
                  Galeri Multi-Foto &amp; Logo Klien
                </span>
                <h4 className="text-sm font-extrabold text-slate-900">
                  🖼️ 3 Alternatif Menambahkan Banyak Foto / Logo Klien ({galleryList.length} Foto)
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
                placeholder={`Contoh: Dokumentasi Instalasi di ${formData.name || 'Klien KGS'}`}
                className="w-full border border-slate-300 rounded-xl p-2 bg-white text-xs"
              />
            </div>

            {activePhotoTab === 'upload' && (
              <div className="p-4 bg-white rounded-xl border border-blue-200 space-y-3">
                <div className="flex flex-wrap items-center gap-2.5">
                  <label className="px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl cursor-pointer inline-flex items-center gap-2 shadow-xs transition">
                    <Upload className="w-4 h-4" />
                    <span>{isCompressing ? 'Mengompresi ke WebP...' : '📂 Pilih Banyak Foto / Logo Sekaligus'}</span>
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
                  Otomatis dikompresi ke format <strong>WebP kualitas tinggi (86%)</strong> dan tampil pada direktori Client / Pelanggan di website.
                </p>
              </div>
            )}

            {activePhotoTab === 'media' && (
              <div className="p-4 bg-white rounded-xl border border-indigo-200 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                <div>
                  <div className="font-bold text-slate-900">
                    Pilih Banyak Foto / Logo Sekaligus dari Pustaka Media &amp; Upload Gambar
                  </div>
                  <p className="text-[11px] text-slate-500 mt-0.5">
                    Centang beberapa foto dokumentasi atau logo klien dari Media Library sekaligus.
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
                    'https://drive.google.com/file/d/1A2B3C.../view?usp=sharing :: Logo Resmi Klien\nuploads/portfolio/klien-proyek.webp :: Dokumentasi Pekerjaan di Lokasi Klien'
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
                    <span>+ Tambahkan Semua URL ke Galeri Klien</span>
                  </button>
                </div>
              </div>
            )}

            {galleryList.length > 0 && (
              <div className="space-y-2 pt-2 border-t border-blue-200/70">
                <span className="font-extrabold text-slate-800 text-xs block">
                  Galeri Foto / Logo Klien Ini ({galleryList.length} Foto — Tampil di Website)
                </span>
                <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                  {galleryList.map((img, idx) => (
                    <div
                      key={img.id}
                      className={`bg-white rounded-xl border-2 p-2 flex flex-col justify-between gap-2 ${
                        img.isPrimary ? 'border-blue-600' : 'border-slate-200'
                      }`}
                    >
                      <div className="relative aspect-16/10 rounded-lg overflow-hidden bg-slate-100 border border-slate-200 flex items-center justify-center">
                        <img
                          src={normalizeUniversalImageUrl(img.imageUrl)}
                          alt={img.caption}
                          onError={handleUniversalImgError}
                          className="w-full h-full object-contain p-1"
                        />
                        <span className="absolute top-1 left-1 px-1.5 py-0.5 rounded bg-slate-900/80 text-white text-[10px] font-bold">
                          #{idx + 1}
                        </span>
                        {img.isPrimary && (
                          <span className="absolute bottom-1 left-1 px-1.5 py-0.5 rounded bg-blue-600 text-white text-[9px] font-extrabold">
                            ★ Utama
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
                            <span>Utama</span>
                          </button>
                        ) : (
                          <span className="text-emerald-700 font-bold">★ Aktif</span>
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

          <div className="flex justify-end gap-2 pt-2">
            <button
              type="button"
              onClick={() => {
                setIsFormOpen(false);
                setEditingClient(null);
              }}
              className="px-4 py-2 border border-slate-300 rounded-xl font-semibold cursor-pointer"
            >
              Batal
            </button>
            <button
              type="submit"
              className="px-5 py-2 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl cursor-pointer shadow-xs"
            >
              {editingClient
                ? `Simpan Perubahan & Galeri (${galleryList.length} Foto)`
                : `Simpan Klien & Galeri (${galleryList.length} Foto)`}
            </button>
          </div>
        </form>
      )}

      <div className="bg-white border border-slate-200 rounded-2xl overflow-hidden shadow-xs">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs text-slate-700">
            <thead className="bg-slate-50 border-b border-slate-200 uppercase font-bold text-[10px] text-slate-500">
              <tr>
                <th className="p-3.5">Foto / Logo &amp; Galeri</th>
                <th className="p-3.5">Nama Klien / Instansi</th>
                <th className="p-3.5">Bidang Industri</th>
                <th className="p-3.5">Solusi Pekerjaan KGS</th>
                <th className="p-3.5">Lokasi</th>
                <th className="p-3.5 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filtered.slice(0, 40).map(c => {
                const cGallery = getClientGallery(c);
                const img = cGallery[0]?.imageUrl || c.imageUrl || c.logoUrl;
                const cleanName = c.name.replace(/^(PT\.|CV\.|RS\.|RSUD|BANK)\s*/i, '').trim();
                const initials = cleanName.slice(0, 2).toUpperCase() || 'KG';
                return (
                  <tr key={c.id} className="hover:bg-slate-50 transition">
                    <td className="p-3.5 w-28">
                      {img ? (
                        <div className="space-y-1">
                          <div className="relative w-16 h-11 rounded-lg bg-white border border-slate-200 p-1 flex items-center justify-center">
                            <img
                              src={normalizeUniversalImageUrl(img)}
                              alt={c.name}
                              onError={handleUniversalImgError}
                              className="max-w-full max-h-full object-contain"
                            />
                            {cGallery.length > 1 && (
                              <span className="absolute -top-1.5 -right-1.5 px-1.5 py-0.5 rounded-full bg-blue-600 text-white text-[9px] font-extrabold shadow">
                                +{cGallery.length}
                              </span>
                            )}
                          </div>
                        </div>
                      ) : (
                        <div className="w-12 h-10 rounded-lg bg-slate-100 border border-slate-200 text-slate-600 font-extrabold text-xs flex items-center justify-center">
                          {initials}
                        </div>
                      )}
                    </td>
                    <td className="p-3.5">
                      <div className="font-bold text-slate-900">{c.name}</div>
                      {c.websiteUrl && (
                        <a
                          href={c.websiteUrl}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="text-[11px] text-blue-600 hover:underline inline-flex items-center gap-1 mt-0.5"
                        >
                          <span>{c.websiteUrl}</span>
                          <ExternalLink className="w-3 h-3" />
                        </a>
                      )}
                    </td>
                    <td className="p-3.5 text-slate-600">{c.category}</td>
                    <td className="p-3.5 text-blue-600 font-semibold">{c.serviceCategory}</td>
                    <td className="p-3.5 text-slate-500">{c.location || 'Sumatera Selatan'}</td>
                    <td className="p-3.5 text-right whitespace-nowrap space-x-1.5">
                      <button
                        type="button"
                        onClick={() => openEditForm(c)}
                        className="px-2.5 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-lg font-bold inline-flex items-center gap-1 cursor-pointer"
                      >
                        <Edit3 className="w-3.5 h-3.5" />
                        <span>Edit &amp; +Foto ({cGallery.length})</span>
                      </button>
                      <button
                        type="button"
                        onClick={() => handleDelete(c.id)}
                        className="px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg font-bold inline-flex items-center gap-1 cursor-pointer"
                      >
                        <Trash2 className="w-3.5 h-3.5" />
                        <span>Hapus</span>
                      </button>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
        {filtered.length > 40 && (
          <div className="p-3 bg-slate-50 border-t text-center text-xs text-slate-500">
            Menampilkan 40 dari total {filtered.length} klien terverifikasi. Gunakan kolom pencarian di atas untuk memfilter klien spesifik.
          </div>
        )}
      </div>

      {/* Modal Pilih Banyak Foto dari Media Library */}
      <MediaLibraryPickerModal
        isOpen={isMediaPickerOpen}
        onClose={() => setIsMediaPickerOpen(false)}
        multiple={true}
        title="Pilih Banyak Foto / Logo Klien dari Pustaka Media"
        onSelect={() => {}}
        onSelectMultiple={items => {
          if (!items || items.length === 0) return;
          const currentImages = [...(formData.images || [])];
          const clientTitle = formData.name?.trim() || 'Dokumentasi Klien KGS';
          items.forEach((item, idx) => {
            currentImages.push({
              id: `client-media-${Date.now()}-${idx}`,
              imageUrl: item.url,
              caption:
                defaultPhotoCaption.trim() ||
                item.title ||
                `${clientTitle} — Foto ${currentImages.length + 1}`,
              sortOrder: currentImages.length + 1,
              isPrimary: currentImages.length === 0
            });
          });
          const primary = currentImages.find(i => i.isPrimary) || currentImages[0];
          setFormData(prev => ({
            ...prev,
            imageUrl: primary?.imageUrl || prev.imageUrl || '',
            logoUrl: primary?.imageUrl || prev.logoUrl || '',
            images: currentImages
          }));
          showToast(`✓ ${items.length} foto dari Pustaka Media berhasil ditambahkan ke klien!`);
        }}
      />
    </div>
  );
};
