@php
    $isSiteTheme = ($module ?? '') === 'site_themes';
    $stateLabel = match ($publicationState) {
        'published' => $isSiteTheme
            ? __('Tayang Langsung (Pratinjau Multi-Halaman :ttl Menit)', ['ttl' => $ttlMinutes])
            : __('Tayang Langsung'),
        'scheduled' => __('Terjadwal (Token Pratinjau :ttl Menit)', ['ttl' => $ttlMinutes]),
        'ended' => __('Berakhir (Token Pratinjau :ttl Menit)', ['ttl' => $ttlMinutes]),
        default => __('Draf (Token Pratinjau :ttl Menit)', ['ttl' => $ttlMinutes]),
    };

    $localeLabels = [
        'id' => __('Bahasa Indonesia (ID)'),
        'en' => __('Bahasa Inggris (EN)'),
    ];
@endphp

<div class="rse-preview-modal">
    <style>
        .rse-preview-modal {
            --rse-pm-surface: var(--rse-slate-surface, #ffffff);
            --rse-pm-muted: var(--rse-slate-muted, #f8fafc);
            --rse-pm-border: var(--rse-slate-border, #cbd5e1);
            --rse-pm-text: var(--rse-slate-text, #0f172a);
            --rse-pm-secondary: var(--rse-slate-text-secondary, #475569);
            --rse-pm-accent: var(--rse-brand-accent, #095988);
            --rse-pm-accent-text: var(--rse-brand-accent-text, #ffffff);
            --rse-pm-badge-bg: var(--rse-brand-badge-bg, #dceff9);
            --rse-pm-badge-text: var(--rse-brand-badge-text, #07476e);
            color: var(--rse-pm-text);
            display: flex;
            flex-direction: column;
            gap: 0.875rem;
        }

        .dark .rse-preview-modal {
            --rse-pm-surface: var(--rse-slate-surface, #0f172a);
            --rse-pm-muted: var(--rse-slate-muted, #1e293b);
            --rse-pm-border: var(--rse-slate-border, #334155);
            --rse-pm-text: var(--rse-slate-text, #f8fafc);
            --rse-pm-secondary: var(--rse-slate-text-secondary, #cbd5e1);
            --rse-pm-accent: var(--rse-brand-accent, #1997e6);
            --rse-pm-accent-text: var(--rse-brand-accent-text, #0b0f19);
            --rse-pm-badge-bg: var(--rse-brand-badge-bg, #052d47);
            --rse-pm-badge-text: var(--rse-brand-badge-text, #bae0f4);
        }

        .rse-pm-status {
            display: inline-flex;
            align-items: center;
            align-self: flex-start;
            padding: 0.25rem 0.625rem;
            border-radius: 9999px;
            background-color: var(--rse-pm-badge-bg);
            color: var(--rse-pm-badge-text);
            font-size: 0.75rem;
            font-weight: 700;
        }

        .rse-pm-card {
            border: 1px solid var(--rse-pm-border);
            border-radius: 0.625rem;
            background-color: var(--rse-pm-muted);
            padding: 0.875rem 1rem;
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .rse-pm-url {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.75rem;
            color: var(--rse-pm-secondary);
            word-break: break-all;
            margin: 0;
        }

        .rse-pm-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .rse-pm-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0.5rem 0.9375rem;
            border-radius: 0.5rem;
            background-color: var(--rse-pm-accent);
            color: var(--rse-pm-accent-text);
            font-size: 0.875rem;
            font-weight: 600;
            text-decoration: none;
            border: 1px solid transparent;
        }

        .rse-pm-btn:focus-visible {
            outline: 2px solid var(--rse-pm-accent);
            outline-offset: 2px;
        }
    </style>

    <div class="rse-pm-status">{{ $stateLabel }}</div>

    @foreach (['id', 'en'] as $loc)
        @php
            $item = $links[$loc] ?? [];
            $url = $item['url'] ?? null;
            $reason = $item['reason'] ?? null;
        @endphp

        <div class="rse-pm-card" data-rse-preview-locale="{{ $loc }}">
            <div style="font-size: 0.875rem; font-weight: 700; color: var(--rse-pm-text);">
                {{ $localeLabels[$loc] }}
            </div>

            @if ($url)
                <p class="rse-pm-url">{{ $url }}</p>
                <div class="rse-pm-actions">
                    <a
                        href="{{ $url }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="rse-pm-btn"
                    >
                        {{ __('Buka Pratinjau') }}
                    </a>
                </div>
            @elseif ($reason === 'missing_public_url')
                <p style="font-size: 0.8125rem; color: var(--rse-pm-secondary); margin: 0;">
                    {{ __('URL publik website belum dikonfigurasi (WEB_FRONTEND_PUBLIC_URL). Hubungi Tim IT untuk mengaktifkan tautan pratinjau.') }}
                </p>
            @elseif ($reason === 'missing_preview_secret')
                <p style="font-size: 0.8125rem; color: var(--rse-pm-secondary); margin: 0;">
                    {{ __('Kunci tanda tangan pratinjau draf belum dikonfigurasi (WEB_FRONTEND_PREVIEW_SECRET). Hubungi Tim IT.') }}
                </p>
            @else
                <p style="font-size: 0.8125rem; color: var(--rse-pm-secondary); margin: 0;">
                    {{ __('Slug bahasa ini belum tersedia. Simpan konten terlebih dahulu sebelum membuka pratinjau.') }}
                </p>
            @endif
        </div>
    @endforeach
</div>
