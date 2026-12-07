<x-filament-panels::page>
    <div class="rse-dfs-root">
        <style>
            .rse-dfs-root {
                --rse-s-surface: var(--rse-slate-surface, #ffffff);
                --rse-s-muted: var(--rse-slate-muted, #f8fafc);
                --rse-s-border: var(--rse-input-border, #94a3b8);
                --rse-s-divider: var(--rse-slate-border, #cbd5e1);
                --rse-s-text: var(--rse-slate-text, #0f172a);
                --rse-s-text-secondary: var(--rse-slate-text-secondary, #475569);
                --rse-s-accent: var(--rse-brand-link-teal, #0f766e);
                --rse-s-accent-soft: var(--rse-brand-soft-bg, #f0fdfa);
                --rse-s-amber-bg: var(--rse-warning-bg, #fffbeb);
                --rse-s-amber-text: var(--rse-warning-text, #92400e);
                --rse-s-sky-bg: var(--rse-info-bg, #eff6ff);
                --rse-s-sky-text: var(--rse-info-text, #1d4ed8);
                --rse-s-ok-bg: var(--rse-success-bg, #ecfdf5);
                --rse-s-ok-text: var(--rse-success-text, #065f46);
                color: var(--rse-s-text);
                font-variant-numeric: tabular-nums;
            }

            .dark .rse-dfs-root {
                --rse-s-surface: var(--rse-slate-surface, #0f1829);
                --rse-s-muted: var(--rse-slate-muted, #0e1626);
                --rse-s-border: var(--rse-input-border, #26344d);
                --rse-s-divider: var(--rse-slate-border, #1e2a3f);
                --rse-s-text: var(--rse-slate-text, #e8eef7);
                --rse-s-text-secondary: var(--rse-slate-text-secondary, #9aa8bd);
                --rse-s-accent: var(--rse-brand-link-teal, #5eead4);
                --rse-s-accent-soft: var(--rse-brand-soft-bg, rgba(20, 184, 166, 0.14));
                --rse-s-amber-bg: var(--rse-warning-bg);
                --rse-s-amber-text: var(--rse-warning-text);
                --rse-s-sky-bg: var(--rse-info-bg, #0d172a);
                --rse-s-sky-text: var(--rse-info-text, #7db7ff);
                --rse-s-ok-bg: var(--rse-success-bg, #0b1a1b);
                --rse-s-ok-text: var(--rse-success-text, #34d399);
            }

            .rse-dfs-card {
                padding: 1.25rem;
                border-radius: 16px;
                background-color: var(--rse-s-surface);
                border: 1px solid var(--rse-s-divider);
                margin-bottom: 1.25rem;
            }

            .rse-dfs-meta-grid {
                display: grid;
                grid-template-columns: 1fr;
                gap: 0.875rem;
            }

            @media (min-width: 640px) {
                .rse-dfs-meta-grid {
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                }
            }

            @media (min-width: 1024px) {
                .rse-dfs-meta-grid {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                }
            }

            .rse-dfs-item {
                padding: 0.875rem 1rem;
                border-radius: 0.5rem;
                background-color: var(--rse-s-muted);
                border: 1px solid var(--rse-s-divider);
                margin-bottom: 0.75rem;
            }

            .rse-dfs-table-wrap {
                overflow-x: auto;
                border: 1px solid var(--rse-s-divider);
                border-radius: 0.5rem;
                background-color: var(--rse-s-surface);
            }

            .rse-dfs-table {
                width: 100%;
                border-collapse: collapse;
                font-size: 0.875rem;
            }

            .rse-dfs-table th,
            .rse-dfs-table td {
                padding: 0.625rem 0.875rem;
                border-bottom: 1px solid var(--rse-s-divider);
                text-align: left;
            }

            .rse-dfs-download-btn {
                display: inline-flex;
                align-items: center;
                min-height: 44px;
                padding: 0.375rem 0.875rem;
                border-radius: 0.5rem;
                border: 1px solid var(--rse-s-border);
                background-color: var(--rse-s-surface);
                color: var(--rse-s-accent);
                font-size: 0.8125rem;
                font-weight: 700;
                text-decoration: none;
                transition: background-color 150ms ease, border-color 150ms ease;
            }

            .rse-dfs-download-btn:hover {
                border-color: var(--rse-s-accent);
                background-color: var(--rse-s-accent-soft);
            }

            .rse-dfs-download-btn:focus-visible {
                outline: 2px solid var(--rse-s-accent);
                outline-offset: 2px;
            }
        </style>

        <div class="rse-dfs-card">
            <h2 style="font-size: 1rem; font-weight: 700; margin: 0 0 1rem;">{{ __('Metadata Pengisian') }}</h2>
            <div class="rse-dfs-meta-grid">
                <div>
                    <p style="font-size: 0.75rem; color: var(--rse-s-text-secondary); margin: 0;">{{ __('Formulir') }}</p>
                    <p style="font-size: 0.875rem; font-weight: 700; margin: 0.125rem 0 0;">
                        {{ $submission->form?->title ?? '-' }}
                    </p>
                </div>
                <div>
                    <p style="font-size: 0.75rem; color: var(--rse-s-text-secondary); margin: 0;">{{ __('Mode & Versi') }}</p>
                    <p style="font-size: 0.875rem; font-weight: 700; margin: 0.125rem 0 0;">
                        {{ $submission->form?->mode?->label() ?? '-' }} · v{{ $submission->version?->version_number ?? '?' }}
                    </p>
                </div>
                <div>
                    <p style="font-size: 0.75rem; color: var(--rse-s-text-secondary); margin: 0;">{{ __('Waktu Dikirim') }}</p>
                    <p style="font-size: 0.875rem; font-weight: 700; margin: 0.125rem 0 0;">
                        {{ optional($submission->submitted_at)->format('d M Y, H:i') ?? '-' }}
                    </p>
                </div>
                <div>
                    <p style="font-size: 0.75rem; color: var(--rse-s-text-secondary); margin: 0;">{{ __('Bahasa / Sumber') }}</p>
                    <p style="font-size: 0.875rem; font-weight: 700; margin: 0.125rem 0 0;">
                        {{ strtoupper((string) $submission->locale) }} · {{ $submission->source }}
                    </p>
                </div>
            </div>
        </div>

        @if ($renderedSections === [] && $orphanItems === [])
            <div class="rse-dfs-card" style="text-align: center; padding: 2rem;">
                <p style="font-weight: 700; margin: 0 0 0.25rem;">{{ __('Tidak ada jawaban tersimpan pada pengisian ini.') }}</p>
                <p style="font-size: 0.875rem; color: var(--rse-s-text-secondary); margin: 0;">
                    {{ __('Data jawaban responden bersifat permanen dan tidak dapat diubah manual oleh staf.') }}
                </p>
            </div>
        @else
            @foreach ($renderedSections as $sec)
                <div class="rse-dfs-card">
                    <h2 style="font-size: 1rem; font-weight: 700; margin: 0 0 1rem;">{{ $sec['title'] }}</h2>

                    @foreach ($sec['items'] as $item)
                        <div class="rse-dfs-item">
                            <p style="font-size: 0.875rem; font-weight: 700; margin: 0 0 0.375rem;">
                                {{ $item['label'] }}
                            </p>

                            @if (! empty($item['display_list']))
                                <ul style="margin: 0; padding-left: 1.25rem; font-size: 0.875rem;">
                                    @foreach ($item['display_list'] as $optLabel)
                                        <li>{{ $optLabel }}</li>
                                    @endforeach
                                </ul>
                            @elseif (! empty($item['matrix_rows']))
                                <div class="rse-dfs-table-wrap">
                                    <table class="rse-dfs-table">
                                        <thead>
                                            <tr>
                                                <th>{{ __('Butir') }}</th>
                                                <th>{{ __('Jawaban') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($item['matrix_rows'] as $mRow)
                                                <tr>
                                                    <td style="font-weight: 600;">{{ $mRow['row_label'] }}</td>
                                                    <td>{{ $mRow['answer_label'] }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @elseif (! empty($item['files']))
                                <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                                    @foreach ($item['files'] as $fileItem)
                                        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.5rem; padding: 0.5rem 0.75rem; border-radius: 0.375rem; background-color: var(--rse-s-surface); border: 1px solid var(--rse-s-divider);">
                                            <div>
                                                <p style="font-size: 0.875rem; font-weight: 600; margin: 0;">{{ $fileItem['original_name'] }}</p>
                                                <p style="font-size: 0.75rem; color: var(--rse-s-text-secondary); margin: 0;">
                                                    {{ $fileItem['mime_type'] }} · {{ number_format(((int) $fileItem['size_bytes']) / 1024, 1) }} KB
                                                </p>
                                            </div>
                                            @if (! empty($fileItem['download_url']))
                                                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem;">
                                                    @if (! empty($fileItem['preview_url']))
                                                        <a class="rse-dfs-download-btn" href="{{ $fileItem['preview_url'] }}" target="_blank" rel="noopener noreferrer">
                                                            {{ __('Lihat') }}
                                                        </a>
                                                    @endif
                                                    <a class="rse-dfs-download-btn" href="{{ $fileItem['download_url'] }}">
                                                        {{ __('Unduh Lampiran') }}
                                                    </a>
                                                </div>
                                            @else
                                                <span style="font-size: 0.75rem; color: var(--rse-s-text-secondary); font-weight: 600;">
                                                    {{ $canDownload ? __('Berkas tidak tersedia') : __('Akses unduh terbatas') }}
                                                </span>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <p style="font-size: 0.875rem; margin: 0; color: {{ ! empty($item['is_answered']) ? 'var(--rse-s-text)' : 'var(--rse-s-text-secondary)' }};">
                                    {{ $item['display_text'] ?? '-' }}
                                </p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach

            @if ($orphanItems !== [])
                <div class="rse-dfs-card">
                    <h2 style="font-size: 1rem; font-weight: 700; margin: 0 0 1rem;">{{ __('Jawaban Tambahan (Kunci Arsip)') }}</h2>
                    @foreach ($orphanItems as $item)
                        <div class="rse-dfs-item">
                            <p style="font-size: 0.875rem; font-weight: 700; margin: 0 0 0.375rem;">
                                {{ $item['label'] }}
                            </p>
                            <p style="font-size: 0.875rem; margin: 0;">
                                {{ $item['display_text'] ?? '-' }}
                            </p>
                        </div>
                    @endforeach
                </div>
            @endif
        @endif
    </div>
</x-filament-panels::page>
