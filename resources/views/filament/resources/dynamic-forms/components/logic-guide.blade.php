<div class="rse-lg-root" data-rse-logic-guide>
    <style>
        .rse-lg-root {
            --rse-lg-surface: var(--rse-slate-surface, #ffffff);
            --rse-lg-muted: var(--rse-slate-muted, #f8fafc);
            --rse-lg-border: var(--rse-slate-border, #cbd5e1);
            --rse-lg-text: var(--rse-slate-text, #0f172a);
            --rse-lg-text-secondary: var(--rse-slate-text-secondary, #475569);
            color: var(--rse-lg-text);
        }

        .dark .rse-lg-root {
            --rse-lg-surface: var(--rse-slate-surface, #0f1829);
            --rse-lg-muted: var(--rse-slate-muted, #0e1626);
            --rse-lg-border: var(--rse-slate-border, #1e2a3f);
            --rse-lg-text: var(--rse-slate-text, #e8eef7);
            --rse-lg-text-secondary: var(--rse-slate-text-secondary, #9aa8bd);
        }

        .rse-lg-details {
            border-radius: 0.75rem;
            border: 1px solid var(--rse-lg-border);
            background-color: var(--rse-lg-surface);
        }

        .rse-lg-summary {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            min-height: 44px;
            padding: 0.625rem 1rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--rse-lg-text);
            cursor: pointer;
            list-style: none;
            border-radius: 0.75rem;
            transition: background-color 150ms ease;
        }

        .rse-lg-summary::-webkit-details-marker {
            display: none;
        }

        .rse-lg-summary:hover {
            background-color: var(--rse-lg-muted);
        }

        .rse-lg-summary:focus-visible {
            outline: 2px solid var(--rse-brand-focus, #14b8a6);
            outline-offset: 2px;
        }

        .rse-lg-chevron {
            width: 1rem;
            height: 1rem;
            flex-shrink: 0;
            color: var(--rse-lg-text-secondary);
            transition: transform 150ms ease;
        }

        .rse-lg-details[open] .rse-lg-chevron {
            transform: rotate(180deg);
        }

        .rse-lg-body {
            padding: 0 1rem 1rem;
        }

        .rse-lg-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 0.75rem;
        }

        @media (min-width: 900px) {
            .rse-lg-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        .rse-lg-card {
            padding: 0.875rem 1rem;
            border-radius: 0.625rem;
            background-color: var(--rse-lg-muted);
            border: 1px solid var(--rse-lg-border);
            display: flex;
            flex-direction: column;
            gap: 0.375rem;
        }

        .rse-lg-title {
            font-size: 0.875rem;
            font-weight: 700;
            margin: 0;
        }

        .rse-lg-desc {
            font-size: 0.75rem;
            line-height: 1.45;
            color: var(--rse-lg-text-secondary);
            margin: 0;
        }

        .rse-lg-example {
            margin: 0.25rem 0 0;
            padding: 0.5rem 0.625rem;
            border-radius: 0.375rem;
            background-color: var(--rse-lg-surface);
            border: 1px solid var(--rse-lg-border);
            font-size: 0.75rem;
            line-height: 1.4;
            color: var(--rse-lg-text);
        }

        .rse-lg-callout {
            margin-top: 0.75rem;
            padding: 0.625rem 0.875rem;
            border-radius: 0.625rem;
            background-color: var(--rse-brand-soft-bg, #f0fdfa);
            border: 1px solid var(--rse-brand-200, #99f6e4);
            color: var(--rse-lg-text);
            font-size: 0.8125rem;
            line-height: 1.45;
        }

        .dark .rse-lg-callout {
            border-color: var(--rse-success-border, #14504b);
        }

        @media (prefers-reduced-motion: reduce) {
            .rse-lg-summary,
            .rse-lg-chevron {
                transition: none;
            }
        }
    </style>

    <details class="rse-lg-details">
        <summary class="rse-lg-summary">
            <span>{{ __('Panduan singkat percabangan (3 jenis aturan)') }}</span>
            <svg class="rse-lg-chevron" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" />
            </svg>
        </summary>

        <div class="rse-lg-body">
            <div class="rse-lg-grid">
                <div class="rse-lg-card">
                    <p class="rse-lg-title">{{ __('1. Tampil / Sembunyi Pertanyaan') }}</p>
                    <p class="rse-lg-desc">
                        {{ __('Menampilkan pertanyaan tertentu secara langsung saat jawaban sebelumnya memenuhi syarat (mendukung AND/OR).') }}
                    </p>
                    <p class="rse-lg-example">
                        <strong>{{ __('Contoh:') }}</strong> {{ __('Jika "Pakai Asuransi?" = Ya, tampilkan isian "Nama Asuransi" di bawahnya.') }}
                    </p>
                </div>

                <div class="rse-lg-card">
                    <p class="rse-lg-title">{{ __('2. Lompatan Bagian per Jawaban') }}</p>
                    <p class="rse-lg-desc">
                        {{ __('Mengalihkan responden ke Bagian tujuan atau langsung kirim berdasarkan pilihan Radio/Dropdown (maksimal 1 pemicu per Bagian).') }}
                    </p>
                    <p class="rse-lg-example">
                        <strong>{{ __('Contoh:') }}</strong> {{ __('Pilih "IGD" untuk lompat ke Bagian 2 (IGD); pilih "Rawat Jalan" untuk lompat ke Bagian 3.') }}
                    </p>
                </div>

                <div class="rse-lg-card">
                    <p class="rse-lg-title">{{ __('3. Aturan Lanjut di Akhir Bagian') }}</p>
                    <p class="rse-lg-desc">
                        {{ __('Menentukan tujuan default setelah responden menyelesaikan satu Bagian jika tidak ada lompatan dari Menu 2.') }}
                    </p>
                    <p class="rse-lg-example">
                        <strong>{{ __('Contoh:') }}</strong> {{ __('Setelah Bagian 2 (IGD), lompat ke Bagian 4 (Penutup) agar tidak masuk ke Rawat Jalan.') }}
                    </p>
                </div>
            </div>
        </div>
    </details>

    @if ($sectionCount < 2)
        <div class="rse-lg-callout" role="note">
            {{ __('Formulir ini baru memiliki :count Bagian. Menu 1 dapat langsung digunakan; tambahkan minimal 2 Bagian di Langkah 2 untuk lompatan antar-halaman.', ['count' => $sectionCount]) }}
        </div>
    @endif
</div>
