import React, { useState } from 'react';
import { ProjectPhoto, PortfolioImageItem } from '../../data/companyData';
import {
  Camera,
  Plus,
  Trash2,
  MapPin,
  Search,
  X,
  Edit3,
  Check,
  ShieldCheck,
  Upload,
  Image as ImageIcon,
  FolderOpen,
  Link2,
  Star
} from 'lucide-react';
import {
  MediaLibraryPickerModal,
  recordUploadedMedia,
  compressImageToWebPDataUrl,
  normalizeUniversalImageUrl,
  handleUniversalImgError
} from './MediaLibraryPickerModal';

interface AdminPortfolioProps {
  projects: ProjectPhoto[];
  onUpdateProjects: (projects: ProjectPhoto[]) => void;
}

const DEFAULT_PROJECT_CATEGORIES = [
  'Data Networking',
  'Radio Komunikasi (Repeater, HT, RIG)',
  'PABX',
  'CCTV',
  'Access Door',
  'Fire Alarm, Public Address',
  'Internet Service Provider',
  'Fabrikasi Tower',
  'Sistem Grounding',
  'Surveillance & CCTV',
  'Solar Cell & Power',
  'Sistem Maritim / AIS',
  'Networking & Fiber Optic'
];

export const AdminPortfolio: React.FC<AdminPortfolioProps> = ({
  projects,
  onUpdateProjects
}) => {
  const [search, setSearch] = useState('');
  const [isCreating, setIsCreating] = useState(false);
  const [editingProject, setEditingProject] = useState<ProjectPhoto | null>(null);
  const [toastMsg, setToastMsg] = useState('');

  // Form state for create / edit
  const [formTitle, setFormTitle] = useState('');
  const [formClient, setFormClient] = useState('');
  const [formCategory, setFormCategory] = useState('Data Networking');
  const [formDesc, setFormDesc] = useState('');
  const [formGallery, setFormGallery] = useState<PortfolioImageItem[]>([]);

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

  const getProjectGallery = (p: ProjectPhoto): PortfolioImageItem[] => {
    if (p.images && p.images.length > 0) {
      return [...p.images].sort((a, b) => (a.sortOrder || 0) - (b.sortOrder || 0));
    }
    if (p.imageUrl) {
      return [
        {
          id: `${p.id}-img-1`,
          imageUrl: p.imageUrl,
          caption: `${p.title} — ${p.clientOrLocation}`,
          sortOrder: 1,
          isPrimary: true
        }
      ];
    }
    return [];
  };

  const filtered = projects.filter(
    p =>
      p.title.toLowerCase().includes(search.toLowerCase()) ||
      p.clientOrLocation.toLowerCase().includes(search.toLowerCase()) ||
      p.category.toLowerCase().includes(search.toLowerCase())
  );

  const handleOpenCreate = () => {
    setEditingProject(null);
    setFormTitle('');
    setFormClient('');
    setFormCategory('Data Networking');
    setFormDesc('');
    setFormGallery([]);
    setMultiUrlsText('');
    setDefaultPhotoCaption('');
    setIsCreating(true);
  };

  const handleOpenEdit = (p: ProjectPhoto) => {
    setIsCreating(false);
    setEditingProject(p);
    setFormTitle(p.title);
    setFormClient(p.clientOrLocation);
    setFormCategory(p.category || 'Data Networking');
    setFormDesc(p.description);
    setFormGallery(getProjectGallery(p));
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
      const currentImages = [...formGallery];
      const projTitle = formTitle.trim() || 'Dokumentasi Proyek KGS';
      const catLabel = formCategory || 'Portofolio Proyek';

      for (let i = 0; i < imageFiles.length; i++) {
        const file = imageFiles[i];
        const compressed = await compressImageToWebPDataUrl(file, 1600, 0.86);
        const cleanFileName = file.name.replace(/\.[^/.]+$/, '').replace(/[-_]+/g, ' ').trim();
        const caption =
          defaultPhotoCaption.trim() !== ''
            ? imageFiles.length > 1
              ? `${defaultPhotoCaption.trim()} (${i + 1})`
              : defaultPhotoCaption.trim()
            : `${projTitle} — ${cleanFileName || `Foto ${currentImages.length + 1}`}`;

        recordUploadedMedia(
          compressed.dataUrl,
          caption,
          catLabel,
          file.name.replace(/\.[^/.]+$/, '') + '.webp'
        );

        currentImages.push({
          id: `proj-img-${Date.now()}-${i}`,
          imageUrl: compressed.dataUrl,
          caption,
          sortOrder: currentImages.length + 1,
          isPrimary: currentImages.length === 0
        });
      }

      setFormGallery(currentImages);
      showToast(`✓ ${imageFiles.length} foto dokumentasi proyek berhasil dikompresi ke WebP dan ditambahkan!`);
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

    const currentImages = [...formGallery];
    const projTitle = formTitle.trim() || 'Dokumentasi Proyek KGS';

    lines.forEach((line, idx) => {
      const parts = line.split('::').map(s => s.trim());
      const rawUrl = parts[0];
      if (!rawUrl) return;
      const normalized = normalizeUniversalImageUrl(rawUrl);
      const caption =
        parts[1] ||
        defaultPhotoCaption.trim() ||
        `${projTitle} — Foto ${currentImages.length + 1}`;

      currentImages.push({
        id: `proj-url-${Date.now()}-${idx}`,
        imageUrl: normalized,
        caption,
        sortOrder: currentImages.length + 1,
        isPrimary: currentImages.length === 0
      });
    });

    setFormGallery(currentImages);
    setMultiUrlsText('');
    showToast(`✓ ${lines.length} URL foto berhasil ditambahkan ke proyek!`);
  };

  const handleSetPrimaryPhoto = (imgId: string) => {
    setFormGallery(prev =>
      prev.map(img => ({
        ...img,
        isPrimary: img.id === imgId
      }))
    );
  };

  const handleUpdatePhotoCaption = (imgId: string, caption: string) => {
    setFormGallery(prev =>
      prev.map(img => (img.id === imgId ? { ...img, caption } : img))
    );
  };

  const handleRemovePhoto = (imgId: string) => {
    setFormGallery(prev => {
      const filteredImgs = prev
        .filter(img => img.id !== imgId)
        .map((img, idx) => ({ ...img, sortOrder: idx + 1 }));
      if (filteredImgs.length > 0 && !filteredImgs.some(img => img.isPrimary)) {
        filteredImgs[0].isPrimary = true;
      }
      return filteredImgs;
    });
  };

  const handleSave = (e: React.FormEvent) => {
    e.preventDefault();
    if (!formTitle.trim() || !formClient.trim()) return;

    const galleryImages = [...formGallery];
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
            id: `proj-url-save-${Date.now()}-${idx}`,
            imageUrl: normalized,
            caption:
              parts[1] ||
              defaultPhotoCaption.trim() ||
              `${formTitle} — Foto ${galleryImages.length + 1}`,
            sortOrder: galleryImages.length + 1,
            isPrimary: galleryImages.length === 0
          });
        }
      });
    }

    const primaryImg = galleryImages.find(i => i.isPrimary) || galleryImages[0];
    const resolvedCover = primaryImg?.imageUrl || undefined;

    if (editingProject) {
      const updatedProjects = projects.map(p => {
        if (p.id === editingProject.id) {
          return {
            ...p,
            title: formTitle.trim(),
            clientOrLocation: formClient.trim(),
            category: formCategory,
            description: formDesc.trim(),
            imageUrl: resolvedCover,
            images: galleryImages
          };
        }
        return p;
      });
      onUpdateProjects(updatedProjects);
      setEditingProject(null);
      showToast(`Proyek "${formTitle}" beserta ${galleryImages.length} foto dokumentasi berhasil diperbarui!`);
    } else if (isCreating) {
      const newProj: ProjectPhoto = {
        id: `proj-${Date.now()}`,
        title: formTitle.trim(),
        clientOrLocation: formClient.trim(),
        category: formCategory,
        description: formDesc.trim(),
        imageUrl: resolvedCover,
        images: galleryImages
      };
      onUpdateProjects([newProj, ...projects]);
      setIsCreating(false);
      showToast(`Proyek baru "${newProj.title}" beserta ${galleryImages.length} foto berhasil ditambahkan!`);
    }
  };

  const handleDelete = (id: string) => {
    if (confirm('Apakah Anda yakin ingin menghapus dokumentasi proyek ini beserta galerinya?')) {
      onUpdateProjects(projects.filter(p => p.id !== id));
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-xl font-bold text-slate-900">
            🏗️ Kelola Dokumentasi Proyek &amp; Galeri Multi-Foto Lapangan
          </h2>
          <p className="text-xs text-slate-500">
            Kelola, tambah baru, dan tambahkan banyak foto dokumentasi pekerjaan teknis lapangan sekaligus agar tampil di halaman website.
          </p>
        </div>
        <button
          onClick={handleOpenCreate}
          className="px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-xl flex items-center gap-1.5 shadow-xs transition cursor-pointer"
        >
          <Plus className="w-4 h-4" />
          <span>+ Tambah Proyek &amp; Banyak Foto</span>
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

      <div className="bg-white p-4 rounded-xl border border-slate-200">
        <div className="relative">
          <Search className="w-4 h-4 text-slate-400 absolute left-3 top-3" />
          <input
            type="text"
            value={search}
            onChange={e => setSearch(e.target.value)}
            placeholder="Cari judul pekerjaan, lokasi proyek, atau kategori..."
            className="w-full text-xs pl-9 pr-3 py-2 border border-slate-200 rounded-lg focus:ring-2 focus:ring-blue-500"
          />
        </div>
      </div>

      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        {filtered.map(p => {
          const pGallery = getProjectGallery(p);
          const coverUrl = pGallery[0]?.imageUrl || p.imageUrl;
          return (
            <div
              key={p.id}
              className="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs flex flex-col justify-between hover:border-slate-300 hover:shadow-md transition-all group"
            >
              <div>
                {coverUrl ? (
                  <div className="h-44 w-full bg-slate-900 overflow-hidden relative">
                    <img
                      src={normalizeUniversalImageUrl(coverUrl)}
                      alt={p.title}
                      onError={handleUniversalImgError}
                      className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                    />
                    <span className="absolute top-3 left-3 text-[10px] font-bold uppercase text-white bg-blue-600/90 px-2 py-0.5 rounded shadow">
                      {p.category}
                    </span>
                    <span className="absolute top-3 right-3 text-[10px] font-extrabold text-white bg-slate-900/85 px-2.5 py-0.5 rounded-full shadow">
                      🖼️ {pGallery.length} Foto
                    </span>
                  </div>
                ) : (
                  <div className="p-4 bg-gradient-to-r from-slate-900 to-blue-950 text-white">
                    <div className="flex items-center justify-between">
                      <span className="text-[10px] font-bold uppercase text-blue-300 bg-blue-900/60 px-2 py-0.5 rounded border border-blue-800">
                        {p.category}
                      </span>
                      <span className="text-[10px] text-emerald-400 font-semibold flex items-center gap-1">
                        <ShieldCheck className="w-3.5 h-3.5" />
                        <span>Aktif</span>
                      </span>
                    </div>
                  </div>
                )}

                <div className="p-5">
                  <h3 className="font-extrabold text-slate-900 text-sm leading-snug">{p.title}</h3>
                  <p className="text-xs text-slate-500 mt-1.5 flex items-center gap-1">
                    <MapPin className="w-3.5 h-3.5 text-blue-500 shrink-0" />
                    <span>{p.clientOrLocation}</span>
                  </p>
                  <p className="text-xs text-slate-600 mt-3 leading-relaxed line-clamp-3">
                    {p.description}
                  </p>

                  {pGallery.length > 1 && (
                    <div className="mt-3 pt-3 border-t border-slate-100 flex items-center gap-1.5">
                      {pGallery.slice(0, 5).map(th => (
                        <img
                          key={th.id}
                          src={normalizeUniversalImageUrl(th.imageUrl)}
                          alt=""
                          onError={handleUniversalImgError}
                          className="w-10 h-7 rounded object-cover border border-slate-200"
                        />
                      ))}
                      {pGallery.length > 5 && (
                        <span className="text-[10px] font-bold text-blue-600 px-1.5">
                          +{pGallery.length - 5}
                        </span>
                      )}
                    </div>
                  )}
                </div>
              </div>

              <div className="p-4 border-t border-slate-100 flex items-center justify-between text-xs bg-slate-50/50">
                <button
                  onClick={() => handleOpenEdit(p)}
                  className="px-3.5 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 rounded-lg font-bold text-xs flex items-center gap-1.5 transition cursor-pointer"
                >
                  <Edit3 className="w-3.5 h-3.5" />
                  <span>Edit &amp; +Banyak Foto ({pGallery.length})</span>
                </button>

                <button
                  onClick={() => handleDelete(p.id)}
                  className="text-rose-600 hover:text-rose-800 text-xs font-semibold flex items-center gap-1 cursor-pointer p-1"
                >
                  <Trash2 className="w-3.5 h-3.5" />
                  <span>Hapus</span>
                </button>
              </div>
            </div>
          );
        })}
      </div>

      {filtered.length === 0 && (
        <div className="p-12 text-center text-slate-500 text-xs bg-white rounded-2xl border border-dashed border-slate-200">
          Tidak ada data dokumentasi proyek yang sesuai dengan kata kunci pencarian.
        </div>
      )}

      {/* Modal Tambah / Edit Proyek dengan 3 Alternatif Multi-Foto */}
      {(editingProject || isCreating) && (
        <div className="fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto">
          <div className="bg-white rounded-3xl max-w-4xl w-full p-6 sm:p-8 shadow-2xl space-y-5 text-xs max-h-[92vh] overflow-y-auto">
            <div className="flex items-center justify-between border-b pb-3">
              <div>
                <h3 className="text-base font-extrabold text-slate-900">
                  {isCreating
                    ? 'Tambah Dokumentasi Proyek Baru + Galeri Multi-Foto'
                    : `Edit Dokumentasi Proyek & Galeri Foto: ${editingProject?.title}`}
                </h3>
                <p className="text-slate-500 text-[11px]">
                  Semua foto yang ditambahkan akan tampil pada halaman Produk &amp; Layanan serta halaman Dokumentasi Proyek di website.
                </p>
              </div>
              <button
                onClick={() => {
                  setEditingProject(null);
                  setIsCreating(false);
                }}
                className="text-slate-400 hover:text-slate-700 cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <form onSubmit={handleSave} className="space-y-4">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label className="block font-bold mb-1 text-slate-700">
                    Judul Pekerjaan / Proyek *
                  </label>
                  <input
                    type="text"
                    required
                    value={formTitle}
                    onChange={e => setFormTitle(e.target.value)}
                    placeholder="Contoh: Instalasi Tower Guywire 42m & Solar Cell"
                    className="w-full border border-slate-300 rounded-xl p-2.5 font-bold text-slate-900"
                  />
                </div>

                <div>
                  <label className="block font-bold mb-1 text-slate-700">
                    Klien / Lokasi Proyek *
                  </label>
                  <input
                    type="text"
                    required
                    value={formClient}
                    onChange={e => setFormClient(e.target.value)}
                    placeholder="Contoh: PT. Semen Tonasa / Pangkep"
                    className="w-full border border-slate-300 rounded-xl p-2.5"
                  />
                </div>
              </div>

              <div>
                <label className="block font-bold mb-1 text-slate-700">
                  Kategori Bidang Pekerjaan *
                </label>
                <select
                  value={formCategory}
                  onChange={e => setFormCategory(e.target.value)}
                  className="w-full border border-slate-300 rounded-xl p-2.5 bg-white font-semibold"
                >
                  {DEFAULT_PROJECT_CATEGORIES.map(cat => (
                    <option key={cat} value={cat}>
                      {cat}
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label className="block font-bold mb-1 text-slate-700">
                  Deskripsi Teknis Pekerjaan *
                </label>
                <textarea
                  rows={3}
                  required
                  value={formDesc}
                  onChange={e => setFormDesc(e.target.value)}
                  placeholder="Jelaskan spesifikasi teknis, standar pengerjaan, atau alat uji kalibrasi..."
                  className="w-full border border-slate-300 rounded-xl p-2.5 leading-relaxed"
                />
              </div>

              {/* 3 ALTERNATIF MENAMBAHKAN BANYAK FOTO PROYEK */}
              <div className="p-5 rounded-2xl bg-gradient-to-br from-blue-50 via-indigo-50/50 to-slate-50 border-2 border-blue-200 space-y-4">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                  <div>
                    <span className="text-[10px] font-extrabold uppercase tracking-wider text-blue-600 block">
                      Galeri Multi-Foto Dokumentasi Proyek
                    </span>
                    <h4 className="text-sm font-extrabold text-slate-900">
                      🖼️ 3 Alternatif Menambahkan Banyak Foto Dokumentasi ({formGallery.length} Foto)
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
                    placeholder={`Contoh: Dokumentasi ${formTitle || 'Proyek Lapangan KGS'}`}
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
                      Seluruh foto otomatis dikompresi ke format <strong>WebP kualitas tinggi (86%)</strong> agar cepat dimuat di website.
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
                        Klik beberapa foto dari Media Library, Slide Show, atau Portofolio lainnya sekaligus.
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
                        'https://drive.google.com/file/d/1A2B3C.../view?usp=sharing :: Foto Instalasi Lapangan 1\nuploads/portfolio/proyek-2.webp :: Pengujian Commisioning'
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
                        <span>+ Tambahkan Semua URL ke Galeri Proyek</span>
                      </button>
                    </div>
                  </div>
                )}

                {formGallery.length > 0 && (
                  <div className="space-y-2 pt-2 border-t border-blue-200/70">
                    <span className="font-extrabold text-slate-800 text-xs block">
                      Galeri Foto Proyek Ini ({formGallery.length} Foto — Tampil di Website)
                    </span>
                    <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                      {formGallery.map((img, idx) => (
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

              <div className="pt-3 border-t flex justify-end gap-2">
                <button
                  type="button"
                  onClick={() => {
                    setEditingProject(null);
                    setIsCreating(false);
                  }}
                  className="px-4 py-2.5 border border-slate-300 rounded-xl text-slate-600 hover:bg-slate-50 cursor-pointer font-semibold"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  className="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl shadow-sm cursor-pointer flex items-center gap-1.5"
                >
                  <Check className="w-4 h-4" />
                  <span>Simpan Proyek &amp; Galeri ({formGallery.length} Foto)</span>
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Modal Pilih Banyak Foto dari Media & Upload Gambar */}
      <MediaLibraryPickerModal
        isOpen={isMediaPickerOpen}
        onClose={() => setIsMediaPickerOpen(false)}
        projects={projects}
        multiple={true}
        title="Pilih Banyak Foto Dokumentasi Proyek dari Media & Upload Gambar"
        onSelect={() => {}}
        onSelectMultiple={items => {
          if (!items || items.length === 0) return;
          const currentImages = [...formGallery];
          const projTitle = formTitle.trim() || 'Dokumentasi Proyek KGS';
          items.forEach((item, idx) => {
            currentImages.push({
              id: `proj-media-${Date.now()}-${idx}`,
              imageUrl: item.url,
              caption:
                defaultPhotoCaption.trim() ||
                item.title ||
                `${projTitle} — Foto ${currentImages.length + 1}`,
              sortOrder: currentImages.length + 1,
              isPrimary: currentImages.length === 0
            });
          });
          setFormGallery(currentImages);
          showToast(`✓ ${items.length} foto dari Pustaka Media berhasil ditambahkan ke proyek!`);
        }}
      />
    </div>
  );
};
