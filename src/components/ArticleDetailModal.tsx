import React, { useEffect, useMemo, useState } from 'react';
import { ArticleItem, PortfolioImageItem } from '../data/companyData';
import {
  X,
  Calendar,
  User,
  Eye,
  ArrowRight,
  Clock,
  Tag,
  ChevronLeft,
  ChevronRight,
  Maximize2
} from 'lucide-react';
import { normalizeUniversalImageUrl, handleUniversalImgError } from './admin/MediaLibraryPickerModal';

interface ArticleDetailModalProps {
  article: ArticleItem | null;
  onClose: () => void;
  onRequestQuote: () => void;
}

export const ArticleDetailModal: React.FC<ArticleDetailModalProps> = ({
  article,
  onClose,
  onRequestQuote
}) => {
  const [slideIdx, setSlideIdx] = useState(0);
  const [isLightboxOpen, setIsLightboxOpen] = useState(false);

  const gallery: PortfolioImageItem[] = useMemo(() => {
    if (!article) return [];
    if (article.images && article.images.length > 0) {
      return [...article.images]
        .sort((a, b) => (a.sortOrder || 0) - (b.sortOrder || 0))
        .map(im => ({
          ...im,
          imageUrl: normalizeUniversalImageUrl(im.imageUrl) || im.imageUrl
        }));
    }
    if (article.imageUrl) {
      return [
        {
          id: `${article.id}-cover`,
          imageUrl: normalizeUniversalImageUrl(article.imageUrl) || article.imageUrl,
          caption: article.title,
          sortOrder: 1,
          isPrimary: true
        }
      ];
    }
    return [];
  }, [article]);

  useEffect(() => {
    setSlideIdx(0);
    setIsLightboxOpen(false);
  }, [article?.id]);

  if (!article) return null;

  const activeSlide = gallery[slideIdx] || gallery[0];

  const handlePrev = () => {
    if (gallery.length <= 1) return;
    setSlideIdx(prev => (prev - 1 + gallery.length) % gallery.length);
  };

  const handleNext = () => {
    if (gallery.length <= 1) return;
    setSlideIdx(prev => (prev + 1) % gallery.length);
  };

  return (
    <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto">
      <div className="bg-white rounded-3xl max-w-3xl w-full p-6 sm:p-8 shadow-2xl max-h-[92vh] overflow-y-auto space-y-6 text-xs text-slate-700 animate-in zoom-in-95 duration-150">
        {/* Top Header */}
        <div className="flex items-center justify-between border-b border-slate-100 pb-4">
          <div className="flex items-center gap-2">
            <span className="text-xs font-bold text-blue-700 bg-blue-50 px-3 py-1 rounded-full">
              {article.categoryName}
            </span>
            {gallery.length > 1 && (
              <span className="text-xs font-bold text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-full">
                🖼️ {gallery.length} Foto
              </span>
            )}
            {article.readTime && (
              <span className="text-slate-400 text-xs flex items-center gap-1">
                <Clock className="w-3.5 h-3.5" />
                <span>{article.readTime}</span>
              </span>
            )}
          </div>
          <button
            onClick={onClose}
            className="p-1 rounded-lg hover:bg-slate-100 text-slate-400 hover:text-slate-700 cursor-pointer"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Interactive Multi-Photo Slider / Cover */}
        {activeSlide && (
          <div className="space-y-3">
            <div className="relative h-64 sm:h-80 w-full rounded-2xl overflow-hidden border border-slate-200 bg-slate-950 shadow-xs group">
              <img
                src={activeSlide.imageUrl}
                alt={activeSlide.caption || article.title}
                onClick={() => setIsLightboxOpen(true)}
                onError={handleUniversalImgError}
                className="w-full h-full object-cover cursor-zoom-in"
              />
              <div className="absolute inset-0 bg-gradient-to-t from-slate-950/75 via-transparent to-transparent pointer-events-none" />

              {gallery.length > 1 && (
                <>
                  <span className="absolute top-3 left-3 px-2.5 py-1 rounded-full bg-blue-600 text-white text-[11px] font-extrabold shadow">
                    Foto {slideIdx + 1} / {gallery.length}
                  </span>
                  <button
                    type="button"
                    onClick={handlePrev}
                    className="absolute left-3 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-slate-900/80 hover:bg-blue-600 text-white border border-white/20 flex items-center justify-center cursor-pointer transition"
                  >
                    <ChevronLeft className="w-5 h-5" />
                  </button>
                  <button
                    type="button"
                    onClick={handleNext}
                    className="absolute right-3 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-slate-900/80 hover:bg-blue-600 text-white border border-white/20 flex items-center justify-center cursor-pointer transition"
                  >
                    <ChevronRight className="w-5 h-5" />
                  </button>
                </>
              )}

              <button
                type="button"
                onClick={() => setIsLightboxOpen(true)}
                className="absolute top-3 right-3 px-2.5 py-1 rounded-lg bg-slate-900/75 hover:bg-blue-600 text-white text-[11px] font-bold flex items-center gap-1 cursor-pointer transition"
              >
                <Maximize2 className="w-3 h-3" />
                <span>Perbesar</span>
              </button>

              {activeSlide.caption && (
                <div className="absolute bottom-3 left-4 right-4 text-white text-xs font-semibold drop-shadow pointer-events-none">
                  {activeSlide.caption}
                </div>
              )}
            </div>

            {gallery.length > 1 && (
              <div className="flex items-center gap-2 overflow-x-auto pb-1">
                {gallery.map((im, idx) => (
                  <button
                    key={im.id || idx}
                    type="button"
                    onClick={() => setSlideIdx(idx)}
                    className={`w-16 h-11 rounded-xl overflow-hidden border-2 shrink-0 cursor-pointer transition ${
                      idx === slideIdx
                        ? 'border-blue-600 ring-2 ring-blue-500/30 opacity-100'
                        : 'border-slate-200 opacity-70 hover:opacity-100'
                    }`}
                  >
                    <img
                      src={im.imageUrl}
                      alt={im.caption || ''}
                      onError={handleUniversalImgError}
                      className="w-full h-full object-cover"
                    />
                  </button>
                ))}
              </div>
            )}
          </div>
        )}

        {/* Title & Metadata */}
        <div className="space-y-3">
          <h2 className="text-xl sm:text-2xl font-black text-slate-900 leading-tight">
            {article.title}
          </h2>

          <div className="flex flex-wrap items-center gap-4 text-slate-500 font-medium text-[11px] pb-2 border-b border-slate-100">
            <span className="flex items-center gap-1.5">
              <User className="w-3.5 h-3.5 text-slate-400" />
              <span>{article.author}</span>
            </span>
            <span className="flex items-center gap-1.5">
              <Calendar className="w-3.5 h-3.5 text-slate-400" />
              <span>{article.createdAt}</span>
            </span>
            <span className="flex items-center gap-1.5">
              <Eye className="w-3.5 h-3.5 text-slate-400" />
              <span>{article.views + 1} Pembaca</span>
            </span>
          </div>

          {/* Tags */}
          {article.labels && article.labels.length > 0 && (
            <div className="flex flex-wrap items-center gap-1.5 pt-1">
              <Tag className="w-3 h-3 text-slate-400" />
              {article.labels.map((lbl, idx) => (
                <span
                  key={idx}
                  className="px-2.5 py-0.5 bg-blue-50 text-blue-700 border border-blue-200 rounded text-[10px] font-semibold"
                >
                  #{lbl}
                </span>
              ))}
            </div>
          )}
        </div>

        {/* Excerpt Summary */}
        <div className="p-4 bg-slate-50 border-l-4 border-blue-600 rounded-r-xl italic leading-relaxed text-slate-700 text-xs sm:text-sm">
          {article.summary}
        </div>

        {/* Full Content */}
        <div className="space-y-3 text-slate-700 leading-relaxed text-xs sm:text-sm whitespace-pre-line">
          {article.content}
        </div>

        {/* CTA Footer inside modal */}
        <div className="bg-gradient-to-r from-blue-700 to-indigo-800 text-white p-5 rounded-2xl flex flex-col sm:flex-row items-center justify-between gap-4">
          <div>
            <h4 className="font-bold text-sm">Konsultasi Solusi Terkait Topik Ini</h4>
            <p className="text-[11px] text-blue-100">Diskusikan kebutuhan teknis perusahaan Anda dengan tim engineer PT. Kreatif Global Solusindo.</p>
          </div>
          <button
            onClick={() => {
              onClose();
              onRequestQuote();
            }}
            className="px-5 py-2.5 bg-white text-blue-800 hover:bg-blue-50 font-bold rounded-xl text-xs shadow-md transition whitespace-nowrap cursor-pointer flex items-center gap-1.5"
          >
            <span>Minta Penawaran</span>
            <ArrowRight className="w-3.5 h-3.5" />
          </button>
        </div>
      </div>

      {/* Fullscreen Lightbox */}
      {isLightboxOpen && activeSlide && (
        <div
          className="fixed inset-0 z-60 bg-slate-950/95 backdrop-blur-md flex flex-col justify-between p-4 sm:p-6 select-none"
          onClick={e => {
            if (e.target === e.currentTarget) setIsLightboxOpen(false);
          }}
        >
          <div className="flex items-center justify-between text-white max-w-5xl w-full mx-auto">
            <span className="px-3 py-1 rounded-full bg-blue-600 text-xs font-extrabold">
              {slideIdx + 1} / {gallery.length}
            </span>
            <button
              type="button"
              onClick={() => setIsLightboxOpen(false)}
              className="px-3.5 py-1.5 rounded-xl bg-slate-800 hover:bg-red-600 text-white text-xs font-bold border border-slate-700 cursor-pointer"
            >
              ✕ Tutup
            </button>
          </div>

          <div className="relative flex-1 flex items-center justify-center my-4 max-w-5xl w-full mx-auto">
            {gallery.length > 1 && (
              <button
                type="button"
                onClick={handlePrev}
                className="absolute left-2 z-10 w-10 h-10 rounded-full bg-slate-900/80 hover:bg-blue-600 text-white border border-white/20 flex items-center justify-center cursor-pointer"
              >
                <ChevronLeft className="w-5 h-5" />
              </button>
            )}
            <img
              src={activeSlide.imageUrl}
              alt={activeSlide.caption || article.title}
              onError={handleUniversalImgError}
              className="max-h-[75vh] max-w-full object-contain rounded-xl shadow-2xl"
            />
            {gallery.length > 1 && (
              <button
                type="button"
                onClick={handleNext}
                className="absolute right-2 z-10 w-10 h-10 rounded-full bg-slate-900/80 hover:bg-blue-600 text-white border border-white/20 flex items-center justify-center cursor-pointer"
              >
                <ChevronRight className="w-5 h-5" />
              </button>
            )}
          </div>

          <div className="max-w-3xl w-full mx-auto text-center">
            <p className="text-sm font-semibold text-slate-200">
              {activeSlide.caption || article.title}
            </p>
          </div>
        </div>
      )}
    </div>
  );
};
