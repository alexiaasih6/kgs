import React, { useState, useEffect } from 'react';
import { ServiceItem, PortfolioImageItem } from '../data/companyData';
import {
  X,
  CheckCircle2,
  ShieldCheck,
  ArrowRight,
  ChevronLeft,
  ChevronRight,
  Images,
  Maximize2
} from 'lucide-react';
import {
  normalizeUniversalImageUrl,
  handleUniversalImgError
} from './admin/MediaLibraryPickerModal';

interface ServiceDetailModalProps {
  service: ServiceItem | null;
  onClose: () => void;
  onRequestQuote: (serviceId: string) => void;
}

function getServiceGallery(service: ServiceItem): PortfolioImageItem[] {
  if (service.images && service.images.length > 0) {
    return [...service.images].sort((a, b) => (a.sortOrder || 0) - (b.sortOrder || 0));
  }
  if (service.imageUrl) {
    return [
      {
        id: `${service.id}-cover`,
        imageUrl: service.imageUrl,
        caption: `${service.name} — Dokumentasi Layanan KGS`,
        sortOrder: 1,
        isPrimary: true
      }
    ];
  }
  return [];
}

export const ServiceDetailModal: React.FC<ServiceDetailModalProps> = ({
  service,
  onClose,
  onRequestQuote
}) => {
  const [activeSlideIdx, setActiveSlideIdx] = useState(0);
  const [lightboxOpen, setLightboxOpen] = useState(false);

  useEffect(() => {
    setActiveSlideIdx(0);
    setLightboxOpen(false);
  }, [service?.id]);

  if (!service) return null;

  const gallery = getServiceGallery(service);
  const currentSlide = gallery[activeSlideIdx] || gallery[0];

  const handlePrev = () => {
    if (gallery.length <= 1) return;
    setActiveSlideIdx(prev => (prev - 1 + gallery.length) % gallery.length);
  };

  const handleNext = () => {
    if (gallery.length <= 1) return;
    setActiveSlideIdx(prev => (prev + 1) % gallery.length);
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/75 backdrop-blur-xs overflow-y-auto">
      <div className="bg-white rounded-3xl max-w-3xl w-full overflow-hidden shadow-2xl border border-slate-200 my-8 max-h-[92vh] flex flex-col">
        {/* Header */}
        <div className="p-6 bg-slate-900 text-white flex items-start justify-between gap-4 shrink-0">
          <div>
            <span className="inline-block text-xs font-semibold text-blue-400 bg-blue-950/80 border border-blue-800 px-2.5 py-0.5 rounded mb-2">
              {service.categoryName}
            </span>
            <h3 className="text-xl sm:text-2xl font-bold text-white leading-snug">
              {service.name}
            </h3>
          </div>
          <button
            onClick={onClose}
            className="text-slate-400 hover:text-white p-1 rounded-lg hover:bg-slate-800 transition-colors cursor-pointer"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Body */}
        <div className="p-6 space-y-6 text-sm text-slate-600 overflow-y-auto flex-1">
          {/* Interactive Multi-Photo Gallery */}
          {gallery.length > 0 && currentSlide && (
            <div className="rounded-2xl border border-slate-200 overflow-hidden bg-slate-950 shadow-sm">
              <div className="relative aspect-16/9 bg-slate-950 overflow-hidden group">
                <img
                  src={normalizeUniversalImageUrl(currentSlide.imageUrl)}
                  alt={currentSlide.caption || service.name}
                  onError={handleUniversalImgError}
                  onClick={() => setLightboxOpen(true)}
                  className="w-full h-full object-cover cursor-zoom-in transition duration-300"
                />
                <div className="absolute inset-0 bg-gradient-to-t from-slate-950/85 via-transparent to-transparent pointer-events-none" />

                <div className="absolute top-3 left-3 flex items-center gap-2">
                  <span className="px-2.5 py-1 rounded-full bg-blue-600/95 text-white text-[11px] font-extrabold inline-flex items-center gap-1 shadow">
                    <Images className="w-3.5 h-3.5" />
                    <span>
                      Foto {activeSlideIdx + 1} / {gallery.length}
                    </span>
                  </span>
                </div>

                <button
                  type="button"
                  onClick={() => setLightboxOpen(true)}
                  className="absolute top-3 right-3 px-2.5 py-1 rounded-lg bg-slate-900/80 hover:bg-slate-800 text-white text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer border border-white/15"
                >
                  <Maximize2 className="w-3 h-3" />
                  <span>Perbesar</span>
                </button>

                {gallery.length > 1 && (
                  <>
                    <button
                      type="button"
                      onClick={handlePrev}
                      className="absolute left-3 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-slate-900/80 hover:bg-blue-600 text-white flex items-center justify-center border border-white/20 cursor-pointer transition"
                    >
                      <ChevronLeft className="w-5 h-5" />
                    </button>
                    <button
                      type="button"
                      onClick={handleNext}
                      className="absolute right-3 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-slate-900/80 hover:bg-blue-600 text-white flex items-center justify-center border border-white/20 cursor-pointer transition"
                    >
                      <ChevronRight className="w-5 h-5" />
                    </button>
                  </>
                )}

                <div className="absolute bottom-3 left-4 right-4 text-white pointer-events-none">
                  <p className="text-xs sm:text-sm font-bold drop-shadow">
                    {currentSlide.caption || service.name}
                  </p>
                </div>
              </div>

              {gallery.length > 1 && (
                <div className="p-3 bg-slate-900 border-t border-slate-800 flex items-center gap-2 overflow-x-auto">
                  {gallery.map((img, idx) => (
                    <button
                      key={img.id}
                      type="button"
                      onClick={() => setActiveSlideIdx(idx)}
                      className={`relative w-16 h-11 rounded-lg overflow-hidden border-2 shrink-0 transition cursor-pointer ${
                        idx === activeSlideIdx
                          ? 'border-blue-500 ring-2 ring-blue-400/40 opacity-100'
                          : 'border-slate-700 opacity-65 hover:opacity-100'
                      }`}
                    >
                      <img
                        src={normalizeUniversalImageUrl(img.imageUrl)}
                        alt={img.caption}
                        onError={handleUniversalImgError}
                        className="w-full h-full object-cover"
                      />
                    </button>
                  ))}
                </div>
              )}
            </div>
          )}

          {/* Description */}
          <div>
            <h4 className="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">
              Deskripsi &amp; Ruang Lingkup Teknis
            </h4>
            <p className="text-slate-700 leading-relaxed">{service.description}</p>
          </div>

          {/* Features */}
          <div>
            <h4 className="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">
              Lingkup Pekerjaan &amp; Kapabilitas
            </h4>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
              {service.features.map((feat, idx) => (
                <div
                  key={idx}
                  className="flex items-start gap-2 bg-slate-50 p-3 rounded-lg border border-slate-200/80"
                >
                  <CheckCircle2 className="w-4 h-4 text-blue-600 shrink-0 mt-0.5" />
                  <span className="text-xs font-medium text-slate-800">{feat}</span>
                </div>
              ))}
            </div>
          </div>

          {/* Brands & Target Sectors */}
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-slate-100">
            <div>
              <h4 className="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">
                Dukungan Brand / Prinsipal
              </h4>
              {service.brands.length > 0 ? (
                <div className="flex flex-wrap gap-1.5">
                  {service.brands.map((brand, i) => (
                    <span
                      key={i}
                      className="px-2.5 py-1 bg-blue-50 text-blue-800 font-semibold text-xs rounded-md border border-blue-200"
                    >
                      {brand}
                    </span>
                  ))}
                </div>
              ) : (
                <p className="text-xs text-slate-500">Multi-brand sesuai spesifikasi tender / klien</p>
              )}
            </div>

            <div>
              <h4 className="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">
                Sektor Industri Pengguna
              </h4>
              <div className="flex flex-wrap gap-1.5">
                {service.targetSectors.map((sector, i) => (
                  <span
                    key={i}
                    className="px-2.5 py-1 bg-slate-100 text-slate-700 text-xs rounded-md"
                  >
                    {sector}
                  </span>
                ))}
              </div>
            </div>
          </div>

          {/* Standard Info */}
          <div className="p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-200/80 flex items-center justify-between text-xs text-emerald-900">
            <div className="flex items-center gap-2">
              <ShieldCheck className="w-4 h-4 text-emerald-600 shrink-0" />
              <span>
                Status Layanan: <strong>Standar Resmi PT. Kreatif Global Solusindo</strong>
              </span>
            </div>
            <span className="font-mono font-semibold text-emerald-700">Terverifikasi</span>
          </div>
        </div>

        {/* Footer CTA */}
        <div className="p-6 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-3 shrink-0">
          <button
            onClick={onClose}
            className="w-full sm:w-auto px-4 py-2.5 text-xs font-semibold text-slate-600 hover:text-slate-900 cursor-pointer"
          >
            Tutup Detail
          </button>

          <button
            onClick={() => {
              onClose();
              onRequestQuote(service.name);
            }}
            className="w-full sm:w-auto px-6 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold rounded-lg shadow-sm flex items-center justify-center gap-2 transition-colors cursor-pointer"
          >
            <span>Minta Penawaran untuk Layanan Ini</span>
            <ArrowRight className="w-4 h-4" />
          </button>
        </div>
      </div>

      {/* Lightbox Modal */}
      {lightboxOpen && currentSlide && (
        <div
          className="fixed inset-0 z-50 bg-slate-950/95 flex items-center justify-center p-4"
          onClick={() => setLightboxOpen(false)}
        >
          <div
            className="relative max-w-5xl w-full flex flex-col items-center gap-3"
            onClick={e => e.stopPropagation()}
          >
            <button
              type="button"
              onClick={() => setLightboxOpen(false)}
              className="self-end px-3 py-1.5 rounded-xl bg-white/10 hover:bg-white/20 text-white text-xs font-bold cursor-pointer"
            >
              ✕ Tutup Layar Penuh
            </button>
            <img
              src={normalizeUniversalImageUrl(currentSlide.imageUrl)}
              alt={currentSlide.caption || service.name}
              onError={handleUniversalImgError}
              className="max-h-[78vh] w-auto max-w-full rounded-2xl object-contain border border-white/15 shadow-2xl"
            />
            <div className="text-white text-xs sm:text-sm font-bold text-center">
              {currentSlide.caption || service.name} ({activeSlideIdx + 1} / {gallery.length})
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
