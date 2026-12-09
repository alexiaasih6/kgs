import React, { useState, useEffect, useMemo } from 'react';
import {
  INITIAL_SLIDESHOW_CATEGORIES,
  PROJECT_DOCUMENTARY,
  SlideshowCategoryItem,
  ProjectPhoto
} from '../../data/companyData';
import {
  Image as ImageIcon,
  Upload,
  Check,
  Search,
  Trash2,
  Copy,
  X,
  FolderOpen,
  Sparkles,
  Link2,
  Zap
} from 'lucide-react';

export interface MediaLibraryItem {
  id: string;
  name: string;
  title: string;
  caption?: string;
  url: string;
  category: 'uploaded' | 'slideshow' | 'portfolio';
  sourceLabel: string;
  uploadedAt: string;
  origSize?: number;
  webpSize?: number;
}

const STORAGE_KEY = 'kgs_media_library_items';

/**
 * Normalizes any image URL or path:
 * - Converts Google Drive sharing links (/file/d/ID/view, open?id=ID, uc?id=ID) into direct embeddable URLs
 * - Converts Dropbox sharing links (?dl=0 -> ?raw=1)
 * - Normalizes relative paths (../uploads/... -> /uploads/... or keeps clean)
 * - Supports any external URL (not restricted to images.unsplash.com)
 */
export function normalizeUniversalImageUrl(rawUrl?: string | null): string {
  if (!rawUrl) return '';
  let url = rawUrl.trim();
  if (!url) return '';

  if (url.startsWith('data:image/') || url.startsWith('blob:')) {
    return url;
  }

  // Google Drive: https://drive.google.com/file/d/{ID}/view...
  const driveFileMatch = url.match(/drive\.google\.com\/file\/d\/([a-zA-Z0-9_-]+)/i);
  if (driveFileMatch?.[1]) {
    return `https://lh3.googleusercontent.com/d/${driveFileMatch[1]}=w1600`;
  }

  // Google Drive: https://drive.google.com/open?id={ID} or uc?id={ID} or thumbnail?id={ID}
  const driveIdMatch = url.match(/drive\.google\.com\/(?:open|uc|thumbnail)\?(?:[^#]*&)?id=([a-zA-Z0-9_-]+)/i);
  if (driveIdMatch?.[1]) {
    return `https://lh3.googleusercontent.com/d/${driveIdMatch[1]}=w1600`;
  }

  // Google Docs / Drive direct ID pattern if user pasted drive.usercontent.google.com
  const driveUserContentMatch = url.match(/drive\.usercontent\.google\.com\/download\?(?:[^#]*&)?id=([a-zA-Z0-9_-]+)/i);
  if (driveUserContentMatch?.[1]) {
    return `https://lh3.googleusercontent.com/d/${driveUserContentMatch[1]}=w1600`;
  }

  // Dropbox: ?dl=0 -> ?raw=1
  if (/dropbox\.com\//i.test(url)) {
    url = url.replace(/\?dl=0$/i, '?raw=1').replace(/&dl=0$/i, '&raw=1');
    if (!url.includes('raw=1')) {
      url += (url.includes('?') ? '&' : '?') + 'raw=1';
    }
    return url;
  }

  // Strip leading ../ or ./ for relative uploads/ or assets/ paths
  if (/^(?:\.\.\/|\.\/)+((?:uploads|assets)\/.+)$/i.test(url)) {
    url = url.replace(/^(?:\.\.\/|\.\/)+/i, '');
  }

  return url;
}

/**
 * Fallback URL if lh3.googleusercontent.com fails for a Google Drive image
 */
export function getGoogleDriveFallbackUrl(url?: string | null): string | null {
  if (!url) return null;
  const match = url.match(/lh3\.googleusercontent\.com\/d\/([a-zA-Z0-9_-]+)/i);
  if (match?.[1]) {
    return `https://drive.google.com/thumbnail?id=${match[1]}&sz=w1600`;
  }
  return null;
}

/**
 * Helper onError handler for <img> elements to gracefully handle Google Drive fallback
 * or broken external URLs without crashing the layout.
 */
export function handleUniversalImgError(
  e: React.SyntheticEvent<HTMLImageElement, Event>,
  originalRawUrl?: string
): void {
  const img = e.currentTarget;
  const currentSrc = img.getAttribute('src') || '';
  const triedFallback = img.getAttribute('data-drive-fallback-tried');

  if (!triedFallback) {
    const fallback =
      getGoogleDriveFallbackUrl(currentSrc) ||
      getGoogleDriveFallbackUrl(normalizeUniversalImageUrl(originalRawUrl));
    if (fallback && fallback !== currentSrc) {
      img.setAttribute('data-drive-fallback-tried', '1');
      img.src = fallback;
      return;
    }
  }
}

export function formatBytes(bytes: number): string {
  if (!bytes || bytes <= 0) return '0 B';
  if (bytes >= 1048576) return `${(bytes / 1048576).toFixed(2)} MB`;
  if (bytes >= 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${bytes} B`;
}

/**
 * High-quality client-side WebP compression using HTML5 Canvas.
 * Keeps visual clarity sharp (default quality 0.88, max dimension 2400px).
 */
export function compressImageToWebPDataUrl(
  file: File,
  quality = 0.88,
  maxDim = 2400
): Promise<{
  dataUrl: string;
  origSize: number;
  webpSize: number;
  fileName: string;
  width: number;
  height: number;
}> {
  return new Promise(resolve => {
    const origSize = file.size;
    const baseName = file.name.replace(/\.[^/.]+$/, '') || 'image';
    const webpFileName = `${baseName}.webp`;

    const objectUrl = URL.createObjectURL(file);
    const img = new Image();

    img.onload = () => {
      URL.revokeObjectURL(objectUrl);
      let w = img.naturalWidth || img.width || 1280;
      let h = img.naturalHeight || img.height || 720;

      if (w > maxDim || h > maxDim) {
        const ratio = Math.min(maxDim / w, maxDim / h);
        w = Math.max(1, Math.round(w * ratio));
        h = Math.max(1, Math.round(h * ratio));
      }

      const canvas = document.createElement('canvas');
      canvas.width = w;
      canvas.height = h;
      const ctx = canvas.getContext('2d');

      if (!ctx) {
        const reader = new FileReader();
        reader.onload = ev => {
          const fallbackUrl = (ev.target?.result as string) || '';
          resolve({
            dataUrl: fallbackUrl,
            origSize,
            webpSize: origSize,
            fileName: file.name,
            width: w,
            height: h
          });
        };
        reader.readAsDataURL(file);
        return;
      }

      ctx.imageSmoothingEnabled = true;
      ctx.imageSmoothingQuality = 'high';
      ctx.drawImage(img, 0, 0, w, h);

      let dataUrl = canvas.toDataURL('image/webp', quality);
      if (!dataUrl.startsWith('data:image/webp')) {
        dataUrl = canvas.toDataURL('image/jpeg', quality);
      }

      // Estimate compressed byte size from base64 length
      const base64Length = dataUrl.split(',')[1]?.length || 0;
      const webpSize = Math.round((base64Length * 3) / 4) || origSize;

      resolve({
        dataUrl,
        origSize,
        webpSize,
        fileName: webpFileName,
        width: w,
        height: h
      });
    };

    img.onerror = () => {
      URL.revokeObjectURL(objectUrl);
      const reader = new FileReader();
      reader.onload = ev => {
        const fallbackUrl = (ev.target?.result as string) || '';
        resolve({
          dataUrl: fallbackUrl,
          origSize,
          webpSize: origSize,
          fileName: file.name,
          width: 0,
          height: 0
        });
      };
      reader.readAsDataURL(file);
    };

    img.src = objectUrl;
  });
}

/**
 * Recursively extracts all image File objects from a DragEvent's DataTransferItemList,
 * supporting both multiple files AND entire nested folders dropped onto the dropzone.
 */
export async function extractImageFilesFromDataTransfer(
  dataTransfer: DataTransfer
): Promise<File[]> {
  const collected: File[] = [];
  const isImageFile = (f: File) =>
    f.type.startsWith('image/') || /\.(jpe?g|png|webp|gif|bmp|avif)$/i.test(f.name);

  const readEntry = (entry: any): Promise<void> => {
    return new Promise(resolve => {
      if (!entry) {
        resolve();
        return;
      }
      if (entry.isFile) {
        entry.file(
          (file: File) => {
            if (isImageFile(file)) {
              collected.push(file);
            }
            resolve();
          },
          () => resolve()
        );
      } else if (entry.isDirectory) {
        const dirReader = entry.createReader();
        const readBatch = () => {
          dirReader.readEntries(
            async (entries: any[]) => {
              if (!entries || entries.length === 0) {
                resolve();
              } else {
                for (const child of entries) {
                  await readEntry(child);
                }
                readBatch();
              }
            },
            () => resolve()
          );
        };
        readBatch();
      } else {
        resolve();
      }
    });
  };

  if (dataTransfer.items && dataTransfer.items.length > 0) {
    const entries: any[] = [];
    for (let i = 0; i < dataTransfer.items.length; i++) {
      const item = dataTransfer.items[i];
      const getEntry = (item as any).webkitGetAsEntry || (item as any).getAsEntry;
      if (typeof getEntry === 'function') {
        const entry = getEntry.call(item);
        if (entry) entries.push(entry);
      }
    }

    if (entries.length > 0) {
      for (const entry of entries) {
        await readEntry(entry);
      }
      if (collected.length > 0) {
        return collected;
      }
    }
  }

  if (dataTransfer.files && dataTransfer.files.length > 0) {
    Array.from(dataTransfer.files).forEach(f => {
      if (isImageFile(f)) collected.push(f);
    });
  }

  return collected;
}

export function getStoredMediaItems(): MediaLibraryItem[] {
  try {
    const raw = localStorage.getItem(STORAGE_KEY);
    if (!raw) return [];
    const parsed = JSON.parse(raw);
    if (!Array.isArray(parsed)) return [];
    return parsed.map((item: any) => ({
      ...item,
      url: normalizeUniversalImageUrl(item.url),
      name: item.name || item.title || 'Gambar Terunggah',
      title: item.title || item.name || 'Gambar Terunggah',
      caption: item.caption || item.title || item.name || ''
    }));
  } catch {
    return [];
  }
}

export function saveStoredMediaItems(items: MediaLibraryItem[]): void {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(items));
  } catch {
    // ignore storage quota errors
  }
}

export function recordUploadedMedia(
  url: string,
  name = 'Berkas Gambar Terunggah',
  sourceLabel = 'Media & Upload Gambar (WebP)',
  _fileName?: string,
  sizes?: { origSize?: number; webpSize?: number }
): MediaLibraryItem {
  const cleanUrl = normalizeUniversalImageUrl(url);
  const existing = getStoredMediaItems();
  const found = existing.find(item => item.url === cleanUrl);
  if (found) return found;

  const cleanLabel =
    name.replace(/\.[^/.]+$/, '').replace(/[-_]+/g, ' ') || 'Gambar Terunggah';
  const newItem: MediaLibraryItem = {
    id: `media-${Date.now()}-${Math.random().toString(36).slice(2, 6)}`,
    name: cleanLabel,
    title: cleanLabel,
    caption: cleanLabel,
    url: cleanUrl,
    category: 'uploaded',
    sourceLabel,
    uploadedAt: new Date().toISOString().slice(0, 16).replace('T', ' '),
    origSize: sizes?.origSize,
    webpSize: sizes?.webpSize
  };
  const updated = [newItem, ...existing];
  saveStoredMediaItems(updated);
  return newItem;
}

export interface CollectMediaOptions {
  slideshowCategories?: SlideshowCategoryItem[];
  sliderConfig?: any;
  projects?: ProjectPhoto[];
  companyLogo?: string;
}

export function collectAllAvailableMedia(options?: CollectMediaOptions): MediaLibraryItem[] {
  const uploaded = getStoredMediaItems();
  const seenUrls = new Set<string>();
  const result: MediaLibraryItem[] = [];

  const pushUnique = (item: MediaLibraryItem) => {
    const normalizedUrl = normalizeUniversalImageUrl(item.url);
    if (!normalizedUrl || seenUrls.has(normalizedUrl)) return;
    seenUrls.add(normalizedUrl);
    result.push({
      ...item,
      url: normalizedUrl
    });
  };

  // 1. Custom uploaded items from localStorage
  uploaded.forEach(pushUnique);

  // 2. Custom company logo if uploaded
  try {
    const customLogo = options?.companyLogo || localStorage.getItem('kgs_custom_logo');
    if (customLogo && !customLogo.includes('image_8b7e60bd')) {
      pushUnique({
        id: 'media-custom-logo',
        name: 'Logo Utama PT. Kreatif Global Solusindo',
        title: 'Logo Utama PT. Kreatif Global Solusindo',
        caption: 'Logo Utama PT. Kreatif Global Solusindo',
        url: customLogo,
        category: 'uploaded',
        sourceLabel: 'Logo Perusahaan',
        uploadedAt: 'Tersimpan'
      });
    }
  } catch {
    // ignore
  }

  // 2b. Homepage slider slides if any custom uploaded
  if (options?.sliderConfig?.slides && Array.isArray(options.sliderConfig.slides)) {
    options.sliderConfig.slides.forEach((s: any, idx: number) => {
      if (s?.imageUrl) {
        const label = s.title || `Slide Beranda #${idx + 1}`;
        pushUnique({
          id: `hero-slide-${s.id || idx}`,
          name: label,
          title: label,
          caption: s.subtitle || label,
          url: s.imageUrl,
          category: 'slideshow',
          sourceLabel: s.badgeText || 'Slider Beranda',
          uploadedAt: 'Aktif'
        });
      }
    });
  }

  // 3. Slideshow categories & multi-images (from props, localStorage, or INITIAL_SLIDESHOW_CATEGORIES)
  let slideshowCats: SlideshowCategoryItem[] =
    options?.slideshowCategories && options.slideshowCategories.length > 0
      ? options.slideshowCategories
      : INITIAL_SLIDESHOW_CATEGORIES;
  if (!options?.slideshowCategories) {
    try {
      const savedCats = localStorage.getItem('kgs_slideshow_categories');
      if (savedCats) {
        const parsed = JSON.parse(savedCats);
        if (Array.isArray(parsed) && parsed.length > 0) {
          slideshowCats = parsed;
        }
      }
    } catch {
      // ignore
    }
  }

  slideshowCats.forEach(cat => {
    if (cat.coverImage) {
      const coverTitle = `${cat.title} (Sampul Utama)`;
      pushUnique({
        id: `ss-cover-${cat.id}`,
        name: coverTitle,
        title: coverTitle,
        caption: cat.description || coverTitle,
        url: cat.coverImage,
        category: 'slideshow',
        sourceLabel: `Slide Show · ${cat.title}`,
        uploadedAt: cat.updatedAt || 'Default'
      });
    }
    (cat.images || []).forEach((img, idx) => {
      const imgTitle = img.caption || `${cat.title} #${idx + 1}`;
      pushUnique({
        id: `ss-img-${cat.id}-${img.id || idx}`,
        name: imgTitle,
        title: imgTitle,
        caption: img.caption || imgTitle,
        url: img.imagePath,
        category: 'slideshow',
        sourceLabel: `Slide Show · ${cat.title}`,
        uploadedAt: cat.updatedAt || 'Default'
      });
    });
  });

  // 4. Portfolio projects (from props, localStorage, or PROJECT_DOCUMENTARY)
  let portfolioList: ProjectPhoto[] =
    options?.projects && options.projects.length > 0
      ? options.projects
      : PROJECT_DOCUMENTARY;
  if (!options?.projects) {
    try {
      const savedProj = localStorage.getItem('kgs_projects');
      if (savedProj) {
        const parsed = JSON.parse(savedProj);
        if (Array.isArray(parsed) && parsed.length > 0) {
          portfolioList = parsed;
        }
      }
    } catch {
      // ignore
    }
  }

  portfolioList.forEach(proj => {
    if (proj.imageUrl) {
      const projTitle = `${proj.title} (${proj.clientOrLocation})`;
      pushUnique({
        id: `proj-cover-${proj.id}`,
        name: projTitle,
        title: projTitle,
        caption: proj.description || projTitle,
        url: proj.imageUrl,
        category: 'portfolio',
        sourceLabel: `Portofolio · ${proj.category}`,
        uploadedAt: 'Tersimpan'
      });
    }
    (proj.images || []).forEach((img, idx) => {
      const imgUrl = img.imageUrl || (img as any).imagePath || '';
      const imgTitle = img.caption || `${proj.title} #${idx + 1}`;
      pushUnique({
        id: `proj-img-${proj.id}-${img.id || idx}`,
        name: imgTitle,
        title: imgTitle,
        caption: img.caption || imgTitle,
        url: imgUrl,
        category: 'portfolio',
        sourceLabel: `Portofolio · ${proj.category}`,
        uploadedAt: 'Tersimpan'
      });
    });
  });

  return result;
}

export interface MediaLibraryPickerModalProps {
  isOpen: boolean;
  onClose: () => void;
  onSelect: (item: MediaLibraryItem) => void;
  onSelectMultiple?: (items: MediaLibraryItem[]) => void;
  multiple?: boolean;
  multiSelect?: boolean;
  title?: string;
  slideshowCategories?: SlideshowCategoryItem[];
  sliderConfig?: any;
  projects?: ProjectPhoto[];
  companyLogo?: string;
}

export const MediaLibraryPickerModal: React.FC<MediaLibraryPickerModalProps> = ({
  isOpen,
  onClose,
  onSelect,
  onSelectMultiple,
  multiple = false,
  multiSelect = false,
  title = 'Pilih dari File yang Pernah Di-upload (🖼️ Media & Upload Gambar)',
  slideshowCategories,
  sliderConfig,
  projects,
  companyLogo
}) => {
  const isMulti = Boolean(multiple || multiSelect);
  const [filterTab, setFilterTab] = useState<'all' | 'uploaded' | 'slideshow' | 'portfolio'>('all');
  const [searchQuery, setSearchQuery] = useState('');
  const [selectedUrls, setSelectedUrls] = useState<string[]>([]);
  const [refreshTick, setRefreshTick] = useState(0);
  const [uploadNotice, setUploadNotice] = useState('');
  const [isCompressing, setIsCompressing] = useState(false);
  const [externalUrlInput, setExternalUrlInput] = useState('');

  useEffect(() => {
    if (isOpen) {
      setSelectedUrls([]);
      setRefreshTick(t => t + 1);
    }
  }, [isOpen]);

  const allItems = useMemo(
    () =>
      collectAllAvailableMedia({
        slideshowCategories,
        sliderConfig,
        projects,
        companyLogo
      }),
    [refreshTick, isOpen, slideshowCategories, sliderConfig, projects, companyLogo]
  );

  const filteredItems = useMemo(() => {
    return allItems.filter(item => {
      if (filterTab !== 'all' && item.category !== filterTab) return false;
      if (searchQuery.trim() !== '') {
        const q = searchQuery.toLowerCase();
        return (
          item.name.toLowerCase().includes(q) ||
          item.sourceLabel.toLowerCase().includes(q) ||
          item.url.toLowerCase().includes(q)
        );
      }
      return true;
    });
  }, [allItems, filterTab, searchQuery]);

  if (!isOpen) return null;

  const processFilesBatch = async (fileList: File[]) => {
    const validFiles = fileList.filter(
      f => f.type.startsWith('image/') || /\.(jpe?g|png|webp|gif|bmp|avif)$/i.test(f.name)
    );
    if (validFiles.length === 0) return;

    setIsCompressing(true);
    let totalOrig = 0;
    let totalWebp = 0;
    const newlyCreatedUrls: string[] = [];

    for (const file of validFiles) {
      const compressed = await compressImageToWebPDataUrl(file, 0.88, 2400);
      totalOrig += compressed.origSize;
      totalWebp += compressed.webpSize;
      const created = recordUploadedMedia(
        compressed.dataUrl,
        compressed.fileName,
        'Media & Upload Gambar (WebP)',
        compressed.fileName,
        { origSize: compressed.origSize, webpSize: compressed.webpSize }
      );
      newlyCreatedUrls.push(created.url);
    }

    setIsCompressing(false);
    setRefreshTick(t => t + 1);
    setFilterTab('uploaded');
    if (isMulti && newlyCreatedUrls.length > 0) {
      setSelectedUrls(prev => Array.from(new Set([...prev, ...newlyCreatedUrls])));
    }
    const savedPct =
      totalOrig > 0 ? Math.max(0, Math.round((1 - totalWebp / totalOrig) * 100)) : 0;
    setUploadNotice(
      `✅ ${validFiles.length} gambar berhasil dikompresi ke WebP kualitas tinggi (${formatBytes(
        totalOrig
      )} → ${formatBytes(totalWebp)}, hemat ${savedPct}%)!`
    );
    setTimeout(() => setUploadNotice(''), 5000);
  };

  const handleUploadNewToLibrary = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const files = e.target.files;
    if (!files || files.length === 0) return;
    await processFilesBatch(Array.from(files));
    e.target.value = '';
  };

  const handleAddExternalUrlToLibrary = (e: React.FormEvent) => {
    e.preventDefault();
    const raw = externalUrlInput.trim();
    if (!raw) return;
    const normalized = normalizeUniversalImageUrl(raw);
    const isDrive = /drive\.google\.com|googleusercontent\.com/i.test(raw);
    const created = recordUploadedMedia(
      normalized,
      isDrive ? 'Gambar Google Drive' : 'Gambar URL Eksternal',
      isDrive ? 'Google Drive' : 'URL Eksternal'
    );
    setExternalUrlInput('');
    setRefreshTick(t => t + 1);
    setFilterTab('uploaded');
    if (!isMulti) {
      onSelect(created);
      onClose();
      return;
    }
    setSelectedUrls(prev => (prev.includes(created.url) ? prev : [...prev, created.url]));
    setUploadNotice(`✅ URL gambar berhasil ditambahkan & siap digunakan!`);
    setTimeout(() => setUploadNotice(''), 4000);
  };

  const handleItemClick = (item: MediaLibraryItem) => {
    if (!isMulti) {
      onSelect(item);
      onClose();
      return;
    }
    setSelectedUrls(prev =>
      prev.includes(item.url) ? prev.filter(u => u !== item.url) : [...prev, item.url]
    );
  };

  const handleConfirmMulti = () => {
    if (selectedUrls.length === 0) return;
    const chosenItems = allItems.filter(i => selectedUrls.includes(i.url));
    if (onSelectMultiple) {
      onSelectMultiple(chosenItems);
    } else if (chosenItems[0]) {
      onSelect(chosenItems[0]);
    }
    onClose();
  };

  return (
    <div
      className="fixed inset-0 z-50 bg-slate-950/75 backdrop-blur-xs flex items-center justify-center p-4"
      onClick={e => {
        if (e.target === e.currentTarget) onClose();
      }}
    >
      <div className="bg-white rounded-3xl border border-slate-200 max-w-5xl w-full max-h-[90vh] flex flex-col shadow-2xl overflow-hidden text-xs">
        {/* Header */}
        <div className="p-5 bg-slate-900 text-white flex items-center justify-between gap-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-xl bg-blue-600 flex items-center justify-center text-white shrink-0">
              <ImageIcon className="w-5 h-5" />
            </div>
            <div>
              <div className="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-blue-500/20 text-blue-300 text-[10px] font-bold uppercase tracking-wider mb-0.5">
                <Sparkles className="w-3 h-3" />
                <span>Pustaka Media · Auto-Compress WebP &amp; Multi-Source URL</span>
              </div>
              <h3 className="text-sm sm:text-base font-extrabold text-white">{title}</h3>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="p-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white cursor-pointer"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        {/* Filter Bar + Multi-Upload / Folder Upload / URL Input */}
        <div className="p-4 bg-slate-50 border-b border-slate-200 space-y-3">
          <div className="flex flex-col md:flex-row items-stretch md:items-center justify-between gap-3">
            <div className="flex flex-wrap items-center gap-1.5">
              <button
                type="button"
                onClick={() => setFilterTab('all')}
                className={`px-3 py-1.5 rounded-xl font-bold transition cursor-pointer ${
                  filterTab === 'all'
                    ? 'bg-slate-900 text-white'
                    : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100'
                }`}
              >
                Semua ({allItems.length})
              </button>
              <button
                type="button"
                onClick={() => setFilterTab('uploaded')}
                className={`px-3 py-1.5 rounded-xl font-bold transition cursor-pointer ${
                  filterTab === 'uploaded'
                    ? 'bg-blue-600 text-white'
                    : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100'
                }`}
              >
                🖼️ Media Terunggah ({allItems.filter(i => i.category === 'uploaded').length})
              </button>
              <button
                type="button"
                onClick={() => setFilterTab('slideshow')}
                className={`px-3 py-1.5 rounded-xl font-bold transition cursor-pointer ${
                  filterTab === 'slideshow'
                    ? 'bg-indigo-600 text-white'
                    : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100'
                }`}
              >
                Slide Show ({allItems.filter(i => i.category === 'slideshow').length})
              </button>
              <button
                type="button"
                onClick={() => setFilterTab('portfolio')}
                className={`px-3 py-1.5 rounded-xl font-bold transition cursor-pointer ${
                  filterTab === 'portfolio'
                    ? 'bg-emerald-600 text-white'
                    : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100'
                }`}
              >
                Portofolio ({allItems.filter(i => i.category === 'portfolio').length})
              </button>
            </div>

            <div className="flex flex-wrap items-center gap-2">
              <div className="relative flex-1 sm:w-48">
                <Search className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                <input
                  type="text"
                  value={searchQuery}
                  onChange={e => setSearchQuery(e.target.value)}
                  placeholder="Cari nama gambar..."
                  className="w-full pl-8 pr-3 py-1.5 bg-white border border-slate-300 rounded-xl text-xs"
                />
              </div>

              <label className="px-3 py-2 bg-blue-600 hover:bg-blue-500 text-white font-bold rounded-xl cursor-pointer inline-flex items-center gap-1.5 shrink-0 shadow-2xs">
                <Upload className="w-3.5 h-3.5" />
                <span>{isCompressing ? 'Mengompres WebP...' : '+ Upload Banyak File (WebP)'}</span>
                <input
                  type="file"
                  accept="image/*"
                  multiple
                  onChange={handleUploadNewToLibrary}
                  className="hidden"
                />
              </label>

              <label className="px-3 py-2 bg-indigo-600 hover:bg-indigo-500 text-white font-bold rounded-xl cursor-pointer inline-flex items-center gap-1.5 shrink-0 shadow-2xs">
                <FolderOpen className="w-3.5 h-3.5" />
                <span>📁 Pilih 1 Folder</span>
                <input
                  type="file"
                  accept="image/*"
                  multiple
                  {...({ webkitdirectory: '', directory: '' } as any)}
                  onChange={handleUploadNewToLibrary}
                  className="hidden"
                />
              </label>
            </div>
          </div>

          {/* Direct External URL (Google Drive, Dropbox, CDN, etc.) */}
          <form onSubmit={handleAddExternalUrlToLibrary} className="flex flex-wrap items-center gap-2">
            <div className="relative flex-1 min-w-[220px]">
              <Link2 className="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={externalUrlInput}
                onChange={e => setExternalUrlInput(e.target.value)}
                placeholder="Tempel link Google Drive (drive.google.com/file/d/.../view), Dropbox, atau URL gambar lainnya..."
                className="w-full pl-8 pr-3 py-1.5 bg-white border border-slate-300 rounded-xl text-xs"
              />
            </div>
            <button
              type="submit"
              className="px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold cursor-pointer"
            >
              + Gunakan URL Ini
            </button>
          </form>
        </div>

        {uploadNotice && (
          <div className="mx-4 mt-3 px-3.5 py-2 rounded-xl bg-emerald-100 border border-emerald-300 text-emerald-900 font-bold flex items-center gap-2">
            <Check className="w-4 h-4 text-emerald-700 shrink-0" />
            <span>{uploadNotice}</span>
          </div>
        )}

        {/* Grid of Media Items */}
        <div className="p-4 overflow-y-auto flex-1">
          {filteredItems.length === 0 ? (
            <div className="py-12 text-center text-slate-400 space-y-2">
              <FolderOpen className="w-10 h-10 mx-auto text-slate-300" />
              <div className="font-bold text-slate-600">Tidak ada berkas gambar yang cocok</div>
              <p>
                Klik tombol &quot;+ Upload Banyak File (WebP)&quot;, &quot;📁 Pilih 1 Folder&quot;, atau tempel link Google Drive di atas.
              </p>
            </div>
          ) : (
            <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3.5">
              {filteredItems.map(item => {
                const isSelected = selectedUrls.includes(item.url);
                const resolvedSrc = normalizeUniversalImageUrl(item.url);
                return (
                  <div
                    key={item.id}
                    onClick={() => handleItemClick(item)}
                    className={`group rounded-2xl border-2 overflow-hidden cursor-pointer flex flex-col justify-between transition ${
                      isSelected
                        ? 'border-blue-600 bg-blue-50/40 ring-2 ring-blue-500/30'
                        : 'border-slate-200 hover:border-blue-500 bg-white'
                    }`}
                  >
                    <div className="relative h-32 bg-slate-900 overflow-hidden">
                      <img
                        src={resolvedSrc}
                        alt={item.name}
                        onError={e => handleUniversalImgError(e, item.url)}
                        className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                      />
                      <span className="absolute top-2 left-2 px-2 py-0.5 rounded bg-slate-900/85 text-white font-bold text-[9px] truncate max-w-[85%]">
                        {item.sourceLabel}
                      </span>
                      {item.url.startsWith('data:image/webp') || /\.webp($|\?)/i.test(item.url) ? (
                        <span className="absolute bottom-2 right-2 px-1.5 py-0.5 rounded bg-emerald-600 text-white font-extrabold text-[9px]">
                          WebP
                        </span>
                      ) : null}
                      {isSelected && (
                        <div className="absolute top-2 right-2 w-6 h-6 rounded-full bg-blue-600 text-white flex items-center justify-center shadow">
                          <Check className="w-3.5 h-3.5" />
                        </div>
                      )}
                    </div>

                    <div className="p-2.5 space-y-2">
                      <div className="font-bold text-slate-800 truncate" title={item.name}>
                        {item.name}
                      </div>
                      <button
                        type="button"
                        onClick={e => {
                          e.stopPropagation();
                          handleItemClick(item);
                        }}
                        className={`w-full py-1.5 rounded-lg font-bold text-[11px] flex items-center justify-center gap-1 transition cursor-pointer ${
                          isSelected
                            ? 'bg-blue-600 text-white'
                            : 'bg-blue-50 hover:bg-blue-600 text-blue-700 hover:text-white'
                        }`}
                      >
                        <Check className="w-3.5 h-3.5" />
                        <span>
                          {isMulti ? (isSelected ? 'Terpilih' : 'Pilih Gambar') : 'Gunakan Gambar Ini'}
                        </span>
                      </button>
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </div>

        {/* Footer */}
        <div className="p-4 bg-slate-50 border-t border-slate-200 flex items-center justify-between gap-3">
          <div className="text-[11px] text-slate-500">
            Menampilkan <strong>{filteredItems.length}</strong> berkas gambar dari Pustaka Media &amp; Galeri Website.
          </div>
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={onClose}
              className="px-4 py-2 rounded-xl border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 font-bold cursor-pointer"
            >
              Tutup
            </button>
            {isMulti && (
              <button
                type="button"
                disabled={selectedUrls.length === 0}
                onClick={handleConfirmMulti}
                className="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 disabled:opacity-50 text-white font-bold cursor-pointer flex items-center gap-1.5"
              >
                <Check className="w-4 h-4" />
                <span>Gunakan {selectedUrls.length} Gambar Terpilih</span>
              </button>
            )}
          </div>
        </div>
      </div>
    </div>
  );
};

export const AdminMediaManager: React.FC<CollectMediaOptions> = ({
  slideshowCategories,
  sliderConfig,
  projects,
  companyLogo
}) => {
  const [refreshKey, setRefreshKey] = useState(0);
  const [filterTab, setFilterTab] = useState<'all' | 'uploaded' | 'slideshow' | 'portfolio'>('all');
  const [notice, setNotice] = useState('');
  const [isDraggingOver, setIsDraggingOver] = useState(false);
  const [isProcessing, setIsProcessing] = useState(false);
  const [progressText, setProgressText] = useState('');
  const [externalUrl, setExternalUrl] = useState('');
  const [externalLabel, setExternalLabel] = useState('');

  const allItems = useMemo(
    () =>
      collectAllAvailableMedia({
        slideshowCategories,
        sliderConfig,
        projects,
        companyLogo
      }),
    [refreshKey, slideshowCategories, sliderConfig, projects, companyLogo]
  );
  const filtered = allItems.filter(i => filterTab === 'all' || i.category === filterTab);

  const showMsg = (m: string) => {
    setNotice(m);
    setTimeout(() => setNotice(''), 5500);
  };

  const processBatchToWebP = async (files: File[]) => {
    const validFiles = files.filter(
      f => f.type.startsWith('image/') || /\.(jpe?g|png|webp|gif|bmp|avif)$/i.test(f.name)
    );
    if (validFiles.length === 0) {
      showMsg('Tidak ada file gambar valid (JPG, PNG, WEBP, GIF) yang ditemukan.');
      return;
    }

    setIsProcessing(true);
    let totalOrig = 0;
    let totalWebp = 0;

    for (let i = 0; i < validFiles.length; i++) {
      const f = validFiles[i];
      setProgressText(
        `Mengompres ke WebP kualitas tinggi (${i + 1}/${validFiles.length}): ${f.name}...`
      );
      const res = await compressImageToWebPDataUrl(f, 0.88, 2400);
      totalOrig += res.origSize;
      totalWebp += res.webpSize;
      recordUploadedMedia(res.dataUrl, res.fileName, 'Media & Upload Gambar (WebP)', res.fileName, {
        origSize: res.origSize,
        webpSize: res.webpSize
      });
    }

    setIsProcessing(false);
    setProgressText('');
    setRefreshKey(k => k + 1);
    setFilterTab('uploaded');

    const savedPct =
      totalOrig > 0 ? Math.max(0, Math.round((1 - totalWebp / totalOrig) * 100)) : 0;
    showMsg(
      `✅ Berhasil mengunggah & mengompres ${validFiles.length} gambar ke WebP kualitas tinggi! Ukuran asli ${formatBytes(
        totalOrig
      )} → WebP ${formatBytes(totalWebp)} (Hemat ${savedPct}%).`
    );
  };

  const handleUploadFiles = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const files = e.target.files;
    if (!files || files.length === 0) return;
    await processBatchToWebP(Array.from(files));
    e.target.value = '';
  };

  const handleDropZoneDrop = async (e: React.DragEvent<HTMLDivElement>) => {
    e.preventDefault();
    e.stopPropagation();
    setIsDraggingOver(false);
    const extracted = await extractImageFilesFromDataTransfer(e.dataTransfer);
    await processBatchToWebP(extracted);
  };

  const handleAddExternalImage = (e: React.FormEvent) => {
    e.preventDefault();
    const raw = externalUrl.trim();
    if (!raw) return;
    const normalized = normalizeUniversalImageUrl(raw);
    const isDrive = /drive\.google\.com|googleusercontent\.com/i.test(raw);
    const label =
      externalLabel.trim() || (isDrive ? 'Gambar Google Drive' : 'Gambar URL Eksternal');
    recordUploadedMedia(normalized, label, isDrive ? 'Google Drive' : 'URL Eksternal');
    setExternalUrl('');
    setExternalLabel('');
    setRefreshKey(k => k + 1);
    setFilterTab('uploaded');
    showMsg(`✅ Gambar dari "${label}" berhasil disimpan ke Pustaka Media!`);
  };

  const handleDeleteUploaded = (id: string) => {
    const current = getStoredMediaItems();
    const updated = current.filter(item => item.id !== id);
    saveStoredMediaItems(updated);
    setRefreshKey(k => k + 1);
    showMsg('Berkas media berhasil dihapus dari pustaka.');
  };

  const handleCopyPath = (url: string) => {
    navigator.clipboard?.writeText(url);
    showMsg('URL / Path gambar berhasil disalin!');
  };

  const previewNormalizedExternal = normalizeUniversalImageUrl(externalUrl);

  return (
    <div className="space-y-6 text-xs">
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <div className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 text-[11px] font-extrabold mb-1.5">
            <Zap className="w-3.5 h-3.5" />
            <span>Auto-Compress WebP Kualitas Tinggi (~88%) · Multi-File &amp; Drop 1 Folder</span>
          </div>
          <h1 className="text-xl font-bold text-slate-900">
            🖼️ Media &amp; Upload Gambar (`/admin/media.php`)
          </h1>
          <p className="text-xs text-slate-500 mt-0.5">
            Unggah banyak gambar sekaligus atau tarik-dan-lepas (Drag &amp; Drop) seluruh isi folder. Semua gambar otomatis dikompres ke format <strong>WebP</strong> dengan ketajaman visual tinggi dan siap dipakai di Slide Show, Portofolio, Layanan, maupun Beranda.
          </p>
        </div>
      </div>

      {notice && (
        <div className="bg-emerald-100 border border-emerald-300 text-emerald-900 p-3.5 rounded-xl font-bold flex items-center gap-2">
          <Check className="w-4 h-4 text-emerald-700 shrink-0" />
          <span>{notice}</span>
        </div>
      )}

      {/* Drag & Drop Multi-File / Whole Folder Upload Box */}
      <div
        onDragEnter={e => {
          e.preventDefault();
          e.stopPropagation();
          setIsDraggingOver(true);
        }}
        onDragOver={e => {
          e.preventDefault();
          e.stopPropagation();
          setIsDraggingOver(true);
        }}
        onDragLeave={e => {
          e.preventDefault();
          e.stopPropagation();
          setIsDraggingOver(false);
        }}
        onDrop={handleDropZoneDrop}
        className={`rounded-2xl border-2 border-dashed p-6 sm:p-8 text-center transition ${
          isDraggingOver
            ? 'border-blue-600 bg-blue-50/80 ring-4 ring-blue-500/20'
            : 'border-blue-300 bg-white hover:border-blue-500'
        }`}
      >
        <div className="w-14 h-14 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto mb-3">
          <Upload className="w-7 h-7" />
        </div>
        <h2 className="text-sm sm:text-base font-extrabold text-slate-900">
          Tarik &amp; Lepas (Drag &amp; Drop) Banyak Gambar atau 1 Folder Penuh ke Sini
        </h2>
        <p className="text-xs text-slate-500 max-w-2xl mx-auto mt-1">
          Semua gambar JPG, PNG, dan WEBP yang Anda jatuhkan akan otomatis dikonversi &amp; dikompres ke <strong>.webp</strong> dengan kualitas visual tetap tajam (88% High Quality, maks. 2400px).
        </p>

        {isProcessing && (
          <div className="mt-4 max-w-md mx-auto bg-blue-50 border border-blue-200 text-blue-900 px-4 py-2.5 rounded-xl font-bold">
            {progressText || 'Memproses kompresi WebP...'}
          </div>
        )}

        <div className="mt-5 flex flex-wrap items-center justify-center gap-3">
          <label className="px-5 py-3 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl shadow-xs transition cursor-pointer inline-flex items-center gap-2">
            <Upload className="w-4 h-4" />
            <span>📂 Pilih Banyak Gambar Sekaligus</span>
            <input
              type="file"
              accept="image/*"
              multiple
              onChange={handleUploadFiles}
              className="hidden"
            />
          </label>

          <label className="px-5 py-3 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl shadow-xs transition cursor-pointer inline-flex items-center gap-2">
            <FolderOpen className="w-4 h-4" />
            <span>📁 Pilih &amp; Drop 1 Folder Penuh</span>
            <input
              type="file"
              accept="image/*"
              multiple
              {...({ webkitdirectory: '', directory: '' } as any)}
              onChange={handleUploadFiles}
              className="hidden"
            />
          </label>
        </div>
      </div>

      {/* Add External Image URL (Google Drive, Dropbox, Any URL) */}
      <form
        onSubmit={handleAddExternalImage}
        className="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs space-y-3"
      >
        <div className="flex items-center justify-between">
          <div>
            <h3 className="font-extrabold text-slate-900 text-sm">
              🔗 Tambahkan Gambar dari Google Drive / Sumber URL Eksternal ke Media Library
            </h3>
            <p className="text-slate-500 text-xs">
              Mendukung link sharing Google Drive (`drive.google.com/file/d/.../view`), Dropbox, maupun URL gambar dari domain mana saja (tidak harus `images.unsplash.com`).
            </p>
          </div>
        </div>
        <div className="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
          <div className="md:col-span-6">
            <input
              type="text"
              value={externalUrl}
              onChange={e => setExternalUrl(e.target.value)}
              placeholder="Tempel link Google Drive atau URL gambar (https://...)"
              className="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-xs"
            />
          </div>
          <div className="md:col-span-4">
            <input
              type="text"
              value={externalLabel}
              onChange={e => setExternalLabel(e.target.value)}
              placeholder="Nama / Judul Gambar (Opsional)"
              className="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-xs"
            />
          </div>
          <div className="md:col-span-2">
            <button
              type="submit"
              className="w-full py-2.5 px-4 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold cursor-pointer"
            >
              + Simpan ke Media
            </button>
          </div>
        </div>

        {previewNormalizedExternal && (
          <div className="p-3 rounded-xl bg-slate-50 border border-slate-200 flex items-center gap-3">
            <img
              src={previewNormalizedExternal}
              alt="Preview URL"
              onError={e => handleUniversalImgError(e, externalUrl)}
              className="w-20 h-14 object-cover rounded-lg border border-slate-300 bg-slate-900 shrink-0"
            />
            <div className="min-w-0 flex-1">
              <div className="font-bold text-slate-800">Live Preview Gambar Eksternal</div>
              <div className="text-[11px] font-mono text-blue-600 truncate">
                {previewNormalizedExternal}
              </div>
            </div>
          </div>
        )}
      </form>

      {/* Library Grid */}
      <div className="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
          <h2 className="font-extrabold text-slate-900 text-sm">
            Pustaka Berkas Terunggah ({filtered.length} File)
          </h2>
          <div className="flex flex-wrap items-center gap-1.5">
            <button
              type="button"
              onClick={() => setFilterTab('all')}
              className={`px-3 py-1.5 rounded-xl font-bold cursor-pointer ${
                filterTab === 'all' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700'
              }`}
            >
              Semua ({allItems.length})
            </button>
            <button
              type="button"
              onClick={() => setFilterTab('uploaded')}
              className={`px-3 py-1.5 rounded-xl font-bold cursor-pointer ${
                filterTab === 'uploaded' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700'
              }`}
            >
              Media Baru ({allItems.filter(i => i.category === 'uploaded').length})
            </button>
            <button
              type="button"
              onClick={() => setFilterTab('slideshow')}
              className={`px-3 py-1.5 rounded-xl font-bold cursor-pointer ${
                filterTab === 'slideshow'
                  ? 'bg-indigo-600 text-white'
                  : 'bg-slate-100 text-slate-700'
              }`}
            >
              Slide Show ({allItems.filter(i => i.category === 'slideshow').length})
            </button>
            <button
              type="button"
              onClick={() => setFilterTab('portfolio')}
              className={`px-3 py-1.5 rounded-xl font-bold cursor-pointer ${
                filterTab === 'portfolio'
                  ? 'bg-emerald-600 text-white'
                  : 'bg-slate-100 text-slate-700'
              }`}
            >
              Portofolio ({allItems.filter(i => i.category === 'portfolio').length})
            </button>
          </div>
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
          {filtered.map(item => {
            const resolvedSrc = normalizeUniversalImageUrl(item.url);
            const isWebp =
              item.url.startsWith('data:image/webp') || /\.webp($|\?)/i.test(item.url);
            return (
              <div
                key={item.id}
                className="border border-slate-200 rounded-2xl overflow-hidden bg-slate-50 flex flex-col justify-between"
              >
                <div className="h-36 bg-slate-900 relative overflow-hidden">
                  <img
                    src={resolvedSrc}
                    alt={item.name}
                    onError={e => handleUniversalImgError(e, item.url)}
                    className="w-full h-full object-cover"
                  />
                  <span className="absolute top-2 left-2 px-2 py-0.5 rounded bg-slate-900/80 text-white font-bold text-[10px]">
                    {item.sourceLabel}
                  </span>
                  {isWebp && (
                    <span className="absolute bottom-2 right-2 px-2 py-0.5 rounded bg-emerald-600 text-white font-extrabold text-[10px]">
                      WebP HQ
                    </span>
                  )}
                </div>
                <div className="p-3 space-y-2">
                  <div className="font-bold text-slate-800 truncate" title={item.name}>
                    {item.name}
                  </div>
                  {item.origSize && item.webpSize ? (
                    <div className="text-[10px] text-emerald-700 font-semibold">
                      Asli {formatBytes(item.origSize)} → WebP {formatBytes(item.webpSize)}
                    </div>
                  ) : null}
                  <input
                    type="text"
                    readOnly
                    value={item.url}
                    className="w-full bg-white border border-slate-200 rounded px-2 py-1 font-mono text-[10px] text-slate-600"
                  />
                  <div className="flex items-center justify-between gap-2 pt-1">
                    <button
                      type="button"
                      onClick={() => handleCopyPath(item.url)}
                      className="flex-1 py-1.5 bg-slate-800 hover:bg-slate-700 text-white rounded-lg font-semibold text-[11px] flex items-center justify-center gap-1 cursor-pointer"
                    >
                      <Copy className="w-3 h-3" />
                      <span>Salin Path</span>
                    </button>
                    {item.category === 'uploaded' && (
                      <button
                        type="button"
                        onClick={() => handleDeleteUploaded(item.id)}
                        className="px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg font-semibold text-[11px] cursor-pointer flex items-center gap-1"
                      >
                        <Trash2 className="w-3 h-3" />
                        <span>Hapus</span>
                      </button>
                    )}
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      </div>
    </div>
  );
};
