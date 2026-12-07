@php
    $isAccepting = (bool) ($availability['is_accepting_responses'] ?? false);
    $closedReason = $availability['closed_reason'] ?? null;
    $statusNote = match ($closedReason) {
        'closed' => __('Status formulir saat ini Ditutup. Responden yang membuka tautan akan melihat pesan penutupan hingga formulir dibuka kembali.'),
        'not_started' => __('Formulir dijadwalkan untuk waktu mendatang. Tautan sudah siap disebarkan, tetapi pengisian baru dibuka sesuai jadwal mulai.'),
        'ended' => __('Periode pengisian formulir telah berakhir. Responden yang membuka tautan akan melihat pesan penutupan.'),
        'quota_full' => __('Kuota respons formulir sudah penuh. Responden baru tidak dapat mengirim jawaban sebelum kuota ditambah.'),
        default => null,
    };
@endphp

<div
    class="rse-share-root"
    x-data="{
        copiedKey: null,
        errorKey: null,
        statusMessage: '',
        resetTimer: null,
        async copyLink(key, inputEl, triggerEl = null) {
            const value = inputEl ? inputEl.value : '';
            if (! value) {
                return;
            }
            let copied = false;
            if (navigator.clipboard && window.isSecureContext) {
                try {
                    await navigator.clipboard.writeText(value);
                    copied = true;
                } catch (err) {
                    copied = false;
                }
            }
            // Jalankan fallback textarea di dalam root modal agar focus-trap Alpine tidak memblokir execCommand dan fokus tidak lompat ke input readonly.
            if (! copied) {
                const tempArea = document.createElement('textarea');
                try {
                    tempArea.value = value;
                    tempArea.setAttribute('readonly', '');
                    tempArea.style.position = 'fixed';
                    tempArea.style.opacity = '0';
                    tempArea.style.pointerEvents = 'none';
                    this.$root.appendChild(tempArea);
                    tempArea.focus({ preventScroll: true });
                    tempArea.select();
                    tempArea.setSelectionRange(0, value.length);
                    copied = document.execCommand('copy');
                } catch (err) {
                    copied = false;
                } finally {
                    if (tempArea.parentNode === this.$root) {
                        this.$root.removeChild(tempArea);
                    }
                }
            }
            if (! copied && inputEl) {
                try {
                    inputEl.focus({ preventScroll: true });
                    inputEl.select();
                    inputEl.setSelectionRange(0, value.length);
                    copied = document.execCommand('copy');
                } catch (err) {
                    copied = false;
                }
            }
            if (triggerEl && typeof triggerEl.focus === 'function') {
                triggerEl.focus({ preventScroll: true });
            }
            clearTimeout(this.resetTimer);
            if (copied) {
                this.copiedKey = key;
                this.errorKey = null;
                this.statusMessage = key === 'qr'
                    ? @js(__('Link QR Code berhasil disalin ke papan klip.'))
                    : @js(__('Link Publik Umum berhasil disalin ke papan klip.'));
                this.resetTimer = setTimeout(() => {
                    this.copiedKey = null;
                }, 2500);
            } else {
                this.copiedKey = null;
                this.errorKey = key;
                this.statusMessage = @js(__('Penyalinan otomatis diblokir browser. Pilih teks tautan lalu tekan Ctrl+C atau Cmd+C.'));
            }
        }
    }"
>
    <style>
        .rse-share-root {
            --rse-s-surface: var(--rse-slate-surface, #ffffff);
            --rse-s-muted: var(--rse-slate-muted, #f8fafc);
            --rse-s-border: var(--rse-input-border, #94a3b8);
            --rse-s-divider: var(--rse-slate-border, #cbd5e1);
            --rse-s-text: var(--rse-slate-text, #0f172a);
            --rse-s-text-secondary: var(--rse-slate-text-secondary, #475569);
            --rse-s-accent: var(--rse-brand-accent, #0f766e);
            --rse-s-accent-hover: var(--rse-brand-accent-hover, #115e59);
            --rse-s-accent-text: var(--rse-brand-accent-text, #ffffff);
            --rse-s-pub-bg: var(--rse-success-bg, #ecfdf5);
            --rse-s-pub-text: var(--rse-success-text, #065f46);
            --rse-s-unlisted-bg: var(--rse-warning-bg, #fffbeb);
            --rse-s-unlisted-text: var(--rse-warning-text, #92400e);
            --rse-s-warn-bg: var(--rse-danger-bg, #fff1f2);
            --rse-s-warn-text: var(--rse-danger-text, #9f1239);
            color: var(--rse-s-text);
            font-variant-numeric: tabular-nums;
        }

        .dark .rse-share-root {
            --rse-s-surface: var(--rse-slate-surface, #0f1829);
            --rse-s-muted: var(--rse-slate-muted, #0e1626);
            --rse-s-border: var(--rse-input-border, #26344d);
            --rse-s-divider: var(--rse-slate-border, #1e2a3f);
            --rse-s-text: var(--rse-slate-text, #e8eef7);
            --rse-s-text-secondary: var(--rse-slate-text-secondary, #9aa8bd);
            --rse-s-accent: var(--rse-brand-accent, #14b8a6);
            --rse-s-accent-hover: var(--rse-brand-accent-hover, #2dd4bf);
            --rse-s-accent-text: var(--rse-brand-accent-text, #05201c);
            --rse-s-pub-bg: var(--rse-success-bg, #0b1a1b);
            --rse-s-pub-text: var(--rse-success-text, #34d399);
            --rse-s-unlisted-bg: var(--rse-warning-bg);
            --rse-s-unlisted-text: var(--rse-warning-text);
            --rse-s-warn-bg: var(--rse-danger-bg, #200d14);
            --rse-s-warn-text: var(--rse-danger-text, #fb7185);
        }

        .rse-share-status-card {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.875rem 1rem;
            border-radius: 0.625rem;
            background-color: var(--rse-s-muted);
            border: 1px solid var(--rse-s-divider);
            margin-bottom: 1rem;
        }

        .rse-share-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.25rem 0.625rem;
            border-radius: 0.375rem;
            font-size: 0.75rem;
            font-weight: 700;
            line-height: 1.25;
        }

        .rse-share-badge-public {
            background-color: var(--rse-s-pub-bg);
            color: var(--rse-s-pub-text);
        }

        .rse-share-badge-unlisted {
            background-color: var(--rse-s-unlisted-bg);
            color: var(--rse-s-unlisted-text);
        }

        .rse-share-alert {
            padding: 0.875rem 1rem;
            border-radius: 0.625rem;
            background-color: var(--rse-s-warn-bg);
            color: var(--rse-s-warn-text);
            font-size: 0.8125rem;
            line-height: 1.5;
            margin-bottom: 1rem;
        }

        .rse-share-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 1rem;
            align-items: start;
        }

        @media (min-width: 640px) {
            .rse-share-grid {
                grid-template-columns: minmax(0, 1.45fr) minmax(0, 1fr);
            }
        }

        .rse-share-stack {
            display: flex;
            flex-direction: column;
            gap: 0.875rem;
            min-width: 0;
        }

        .rse-share-card {
            padding: 1rem;
            border-radius: 0.625rem;
            background-color: var(--rse-s-muted);
            border: 1px solid var(--rse-s-divider);
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .rse-share-input {
            width: 100%;
            min-width: 0;
            min-height: 44px;
            padding: 0.5rem 0.75rem;
            border-radius: 0.5rem;
            border: 1px solid var(--rse-s-border);
            background-color: var(--rse-s-surface);
            color: var(--rse-s-text);
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.8125rem;
            line-height: 1.4;
        }

        .rse-share-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            margin-top: 0.625rem;
        }

        .rse-share-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.375rem;
            min-height: 44px;
            min-width: 44px;
            padding: 0.5rem 0.875rem;
            border-radius: 0.5rem;
            border: 1px solid var(--rse-s-border);
            background-color: var(--rse-s-surface);
            color: var(--rse-s-text);
            font-size: 0.8125rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: background-color 150ms ease, border-color 150ms ease;
        }

        .rse-share-btn:hover {
            border-color: var(--rse-s-accent);
        }

        .rse-share-btn-primary {
            background-color: var(--rse-s-accent);
            border-color: var(--rse-s-accent);
            color: var(--rse-s-accent-text);
        }

        .rse-share-btn-primary:hover {
            background-color: var(--rse-s-accent-hover);
            border-color: var(--rse-s-accent-hover);
        }

        .rse-share-input:focus-visible,
        .rse-share-btn:focus-visible {
            outline: 2px solid var(--rse-s-accent);
            outline-offset: 2px;
        }

        .rse-share-qr-panel {
            padding: 1rem;
            border-radius: 0.625rem;
            background-color: var(--rse-s-muted);
            border: 1px solid var(--rse-s-divider);
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .rse-share-qr-frame {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.75rem;
            border-radius: 0.625rem;
            background-color: #ffffff;
            border: 1px solid #cbd5e1;
            margin: 0.75rem 0;
        }
    </style>

    <div class="rse-share-status-card">
        <div style="min-width: 0; flex: 1 1 14rem;">
            <p style="font-size: 0.75rem; font-weight: 600; color: var(--rse-s-text-secondary); margin: 0 0 0.25rem;">
                {{ __('Path Web Publik') }}
            </p>
            <p style="font-size: 0.875rem; font-weight: 700; margin: 0; overflow-wrap: anywhere;">
                {{ $relativeWebPath }}
            </p>
            <p style="font-size: 0.75rem; color: var(--rse-s-text-secondary); margin: 0.25rem 0 0;">
                @if ($isPublicListed)
                    {{ __('Tampil di halaman katalog publik /formulir serta dapat dibuka via tautan langsung atau QR Code.') }}
                @else
                    {{ __('Tidak ditampilkan di katalog /formulir dan memakai meta noindex. Hanya dapat diakses lewat tautan langsung atau QR Code.') }}
                @endif
            </p>
        </div>
        <div>
            <span class="rse-share-badge {{ $isPublicListed ? 'rse-share-badge-public' : 'rse-share-badge-unlisted' }}">
                {{ $isPublicListed ? __('Katalog Publik') : __('Link / QR Saja') }}
            </span>
        </div>
    </div>

    @if ($statusNote)
        <div class="rse-share-alert" role="status">
            <strong>{{ __('Catatan Ketersediaan:') }}</strong> {{ $statusNote }}
        </div>
    @endif

    @if (! $isConfigured)
        <div class="rse-share-alert" role="alert">
            <strong>{{ __('URL Publik Web Belum Dikonfigurasi.') }}</strong>
            {!! __('Atur variabel :var1 (atau :var2) di file :env CMS agar tautan lengkap dan QR Code dapat dibuat.', ['var1' => '<code>WEB_FRONTEND_PUBLIC_URL</code>', 'var2' => '<code>WEB_FRONTEND_WEBHOOK_URL</code>', 'env' => '<code>.env</code>']) !!}
        </div>
    @elseif (! ($hasSlug ?? filled($publicUrl)))
        <div class="rse-share-alert" role="alert">
            <strong>{{ __('Slug Formulir Belum Tersedia.') }}</strong>
            {{ __('Lengkapi slug URL Web pada halaman ubah formulir terlebih dahulu agar tautan publik dan QR Code dapat dibuat.') }}
        </div>
    @else
        <div class="sr-only" aria-live="polite" x-text="statusMessage"></div>

        <div class="rse-share-grid">
            <div class="rse-share-stack">
                <div class="rse-share-card">
                    <label for="rse-share-public-url" style="display: block; font-size: 0.875rem; font-weight: 700; margin-bottom: 0.25rem;">
                        {{ __('Link Publik Umum') }}
                    </label>
                    <p style="font-size: 0.75rem; color: var(--rse-s-text-secondary); margin: 0 0 0.625rem;">
                        {!! __('Cocok dibagikan ke WhatsApp, situs web, atau pengumuman. Tercatat sebagai sumber :source.', ['source' => '<code>web_public</code>']) !!}
                    </p>
                    <input
                        id="rse-share-public-url"
                        x-ref="publicUrlInput"
                        type="text"
                        readonly
                        class="rse-share-input"
                        value="{{ $publicUrl }}"
                        aria-label="{{ __('Link Publik Umum') }}"
                        x-on:click="$el.select()"
                        x-on:focus="$el.select()"
                    />
                    <div class="rse-share-actions">
                        <button
                            type="button"
                            class="rse-share-btn rse-share-btn-primary"
                            x-on:click="copyLink('public', $refs.publicUrlInput, $el)"
                        >
                            <span x-text="copiedKey === 'public' ? @js(__('Tersalin')) : @js(__('Salin Link'))">{{ __('Salin Link') }}</span>
                        </button>
                        <a
                            href="{{ $publicUrl }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="rse-share-btn"
                        >
                            {{ __('Buka Tautan') }}
                        </a>
                    </div>
                    <p
                        x-show="errorKey === 'public'"
                        x-cloak
                        role="alert"
                        style="font-size: 0.75rem; color: var(--rse-s-warn-text); margin: 0.5rem 0 0; font-weight: 600;"
                    >
                        {{ __('Penyalinan otomatis tidak tersedia. Pilih teks pada kolom di atas lalu tekan Ctrl+C atau Cmd+C.') }}
                    </p>
                </div>

                <div class="rse-share-card">
                    <label for="rse-share-qr-url" style="display: block; font-size: 0.875rem; font-weight: 700; margin-bottom: 0.25rem;">
                        {{ __('Link QR Code') }}
                    </label>
                    <p style="font-size: 0.75rem; color: var(--rse-s-text-secondary); margin: 0 0 0.625rem;">
                        {!! __('Otomatis tersemat pada gambar QR Code untuk membedakan pemindaian cetak. Tercatat sebagai sumber :source.', ['source' => '<code>qr_barcode</code>']) !!}
                    </p>
                    <input
                        id="rse-share-qr-url"
                        x-ref="qrUrlInput"
                        type="text"
                        readonly
                        class="rse-share-input"
                        value="{{ $qrUrl }}"
                        aria-label="{{ __('Link QR Code') }}"
                        x-on:click="$el.select()"
                        x-on:focus="$el.select()"
                    />
                    <div class="rse-share-actions">
                        <button
                            type="button"
                            class="rse-share-btn rse-share-btn-primary"
                            x-on:click="copyLink('qr', $refs.qrUrlInput, $el)"
                        >
                            <span x-text="copiedKey === 'qr' ? @js(__('Tersalin')) : @js(__('Salin Link QR'))">{{ __('Salin Link QR') }}</span>
                        </button>
                        <a
                            href="{{ $qrUrl }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="rse-share-btn"
                        >
                            {{ __('Buka Tautan') }}
                        </a>
                    </div>
                    <p
                        x-show="errorKey === 'qr'"
                        x-cloak
                        role="alert"
                        style="font-size: 0.75rem; color: var(--rse-s-warn-text); margin: 0.5rem 0 0; font-weight: 600;"
                    >
                        {{ __('Penyalinan otomatis tidak tersedia. Pilih teks pada kolom di atas lalu tekan Ctrl+C atau Cmd+C.') }}
                    </p>
                </div>
            </div>

            <div class="rse-share-qr-panel">
                <p style="font-size: 0.875rem; font-weight: 700; margin: 0;">
                    {{ __('Pratinjau QR Code') }}
                </p>
                <p style="font-size: 0.75rem; color: var(--rse-s-text-secondary); margin: 0.25rem 0 0;">
                    {!! __('Mengarah ke tautan :query', ['query' => '<code>?source=qr_barcode</code>']) !!}
                </p>

                <div class="rse-share-qr-frame">
                    <img
                        src="{{ $qrPreviewDataUri }}"
                        alt="{{ __('QR Code untuk :title', ['title' => $formTitle]) }}"
                        width="192"
                        height="192"
                        style="display: block; width: 192px; max-width: 100%; height: auto;"
                    />
                </div>

                <p style="font-size: 0.75rem; color: var(--rse-s-text-secondary); margin: 0;">
                    {{ __('Koreksi kesalahan Level M, Quiet Zone 4. Gunakan tombol unduhan di bagian bawah untuk berkas cetak PNG (~1000px) atau vektor SVG.') }}
                </p>
            </div>
        </div>
    @endif
</div>
