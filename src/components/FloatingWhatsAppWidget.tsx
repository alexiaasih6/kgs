import React, { useState } from 'react';
import {
  MessageCircle,
  X,
  HelpCircle,
  Handshake,
  Wifi,
  AlertTriangle,
  ChevronRight,
} from 'lucide-react';
import {
  CompanySettings,
  DEFAULT_COMPANY_SETTINGS,
  formatWhatsAppNumber,
} from '../data/companyData';

interface FloatingWhatsAppWidgetProps {
  companySettings?: CompanySettings;
}

interface SupportOption {
  id: string;
  title: string;
  subtitle: string;
  message: string;
  icon: React.ReactNode;
  iconBg: string;
}

export const FloatingWhatsAppWidget: React.FC<FloatingWhatsAppWidgetProps> = ({
  companySettings = DEFAULT_COMPANY_SETTINGS,
}) => {
  const [isOpen, setIsOpen] = useState(false);

  const waNumber = formatWhatsAppNumber(
    companySettings.whatsapp || DEFAULT_COMPANY_SETTINGS.whatsapp || '0811-782119'
  );

  const supportOptions: SupportOption[] = [
    {
      id: 'pertanyaan-umum',
      title: 'Pertanyaan Umum',
      subtitle: 'Tanyakan apa saja',
      message:
        'Halo KGS Support (Creative.co.id), saya ingin menanyakan Pertanyaan Umum mengenai produk dan layanan PT. Kreatif Global Solusindo.',
      icon: <HelpCircle className="w-5 h-5 text-emerald-600 dark:text-emerald-400" />,
      iconBg: 'bg-emerald-50 dark:bg-emerald-950/60 border-emerald-200 dark:border-emerald-800/60',
    },
    {
      id: 'informasi-kemitraan',
      title: 'Informasi Kemitraan',
      subtitle: 'Tanyakan apa saja',
      message:
        'Halo KGS Support (Creative.co.id), saya ingin menanyakan Informasi Kemitraan / kerjasama reseller layanan internet KGSNet.',
      icon: <Handshake className="w-5 h-5 text-blue-600 dark:text-blue-400" />,
      iconBg: 'bg-blue-50 dark:bg-blue-950/60 border-blue-200 dark:border-blue-800/60',
    },
    {
      id: 'pendaftaran-baru',
      title: 'Pendaftaran Baru',
      subtitle: 'Pasang internet baru',
      message:
        'Halo KGS Support (Creative.co.id), saya ingin melakukan Pendaftaran Baru / pasang internet baru KGSNet.',
      icon: <Wifi className="w-5 h-5 text-indigo-600 dark:text-indigo-400" />,
      iconBg: 'bg-indigo-50 dark:bg-indigo-950/60 border-indigo-200 dark:border-indigo-800/60',
    },
    {
      id: 'laporan-gangguan',
      title: 'Laporan Gangguan',
      subtitle: 'Laporkan kendala',
      message:
        'Halo KGS Support (Creative.co.id), saya ingin menyampaikan Laporan Gangguan / kendala layanan.',
      icon: <AlertTriangle className="w-5 h-5 text-amber-600 dark:text-amber-400" />,
      iconBg: 'bg-amber-50 dark:bg-amber-950/60 border-amber-200 dark:border-amber-800/60',
    },
  ];

  const buildWaUrl = (message: string) =>
    `https://wa.me/${waNumber}?text=${encodeURIComponent(message)}`;

  return (
    <div className="fixed bottom-5 right-5 z-50 flex flex-col items-end">
      {/* Popup Card Pilihan Sebelum Direct ke WhatsApp */}
      {isOpen && (
        <div className="mb-3 w-[340px] sm:w-[370px] max-w-[calc(100vw-2.5rem)] rounded-3xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden animate-in fade-in slide-in-from-bottom-4 duration-200">
          {/* Header KGS Support */}
          <div className="bg-gradient-to-r from-emerald-600 to-teal-600 text-white px-5 py-4 flex items-center justify-between gap-3">
            <div className="flex items-center gap-3 min-w-0">
              <div className="relative shrink-0">
                <div className="w-11 h-11 rounded-full bg-white/15 border border-white/30 flex items-center justify-center font-black text-sm tracking-tight text-white shadow-inner">
                  KGS
                </div>
                <span className="w-3 h-3 rounded-full bg-emerald-300 ring-2 ring-emerald-700 absolute bottom-0 right-0" />
              </div>
              <div className="min-w-0">
                <h3 className="font-extrabold text-base leading-tight text-white truncate">
                  KGS Support
                </h3>
                <p className="text-[11px] text-emerald-50/90 leading-snug mt-0.5">
                  Biasanya membalas dalam beberapa menit
                </p>
              </div>
            </div>
            <button
              type="button"
              onClick={() => setIsOpen(false)}
              className="w-8 h-8 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center transition cursor-pointer shrink-0"
              aria-label="Tutup chat"
            >
              <X className="w-4 h-4" />
            </button>
          </div>

          {/* Chat Body */}
          <div className="p-4 sm:p-5 bg-slate-50/80 dark:bg-slate-950/60 space-y-4 max-h-[70vh] overflow-y-auto">
            {/* Greeting Chat Bubble */}
            <div className="bg-white dark:bg-slate-900 rounded-2xl rounded-tl-sm p-3.5 shadow-xs border border-slate-200/80 dark:border-slate-800">
              <div className="text-[11px] font-extrabold text-emerald-600 dark:text-emerald-400 mb-1">
                KGS Support
              </div>
              <p className="text-xs sm:text-[13px] text-slate-700 dark:text-slate-200 leading-relaxed">
                Halo! Selamat datang di <strong>Creative.co.id</strong>. Ada yang bisa kami bantu hari ini?
              </p>
            </div>

            {/* Options List */}
            <div className="space-y-2">
              <div className="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400 px-1">
                Pilih layanan:
              </div>

              <div className="space-y-2">
                {supportOptions.map(opt => (
                  <a
                    key={opt.id}
                    href={buildWaUrl(opt.message)}
                    target="_blank"
                    rel="noopener noreferrer"
                    onClick={() => setIsOpen(false)}
                    className="w-full p-3 rounded-2xl bg-white dark:bg-slate-900 hover:bg-emerald-50/60 dark:hover:bg-slate-800/90 border border-slate-200/90 dark:border-slate-800 hover:border-emerald-500 dark:hover:border-emerald-500 transition-all flex items-center justify-between gap-3 group shadow-2xs"
                  >
                    <div className="flex items-center gap-3 min-w-0">
                      <div
                        className={`w-10 h-10 rounded-xl border flex items-center justify-center shrink-0 ${opt.iconBg}`}
                      >
                        {opt.icon}
                      </div>
                      <div className="min-w-0 text-left">
                        <div className="text-xs sm:text-sm font-extrabold text-slate-900 dark:text-white group-hover:text-emerald-600 dark:group-hover:text-emerald-400 transition-colors">
                          {opt.title}
                        </div>
                        <div className="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                          {opt.subtitle}
                        </div>
                      </div>
                    </div>
                    <ChevronRight className="w-4 h-4 text-slate-400 group-hover:text-emerald-600 group-hover:translate-x-0.5 transition-all shrink-0" />
                  </a>
                ))}
              </div>
            </div>
          </div>

          {/* Footer */}
          <div className="px-4 py-2.5 bg-white dark:bg-slate-900 border-t border-slate-200/80 dark:border-slate-800 text-center">
            <span className="text-[11px] font-medium text-slate-500 dark:text-slate-400">
              Powered by <strong className="text-slate-700 dark:text-slate-200">KGS</strong> · Semua pesan dikirim via WhatsApp
            </span>
          </div>
        </div>
      )}

      {/* Floating Toggle Button */}
      <button
        type="button"
        onClick={() => setIsOpen(prev => !prev)}
        className="bg-emerald-600 hover:bg-emerald-500 text-white px-4 py-3 rounded-full shadow-xl flex items-center gap-2 text-xs sm:text-sm font-extrabold transition transform hover:scale-105 cursor-pointer border border-emerald-400/30"
        aria-expanded={isOpen}
      >
        {isOpen ? (
          <>
            <X className="w-4 h-4" />
            <span>Tutup CS KGS</span>
          </>
        ) : (
          <>
            <MessageCircle className="w-4 h-4 fill-white/20" />
            <span>💬 Hubungi CS KGS</span>
          </>
        )}
      </button>
    </div>
  );
};
