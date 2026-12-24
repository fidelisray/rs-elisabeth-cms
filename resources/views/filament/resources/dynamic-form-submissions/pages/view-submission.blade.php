<x-filament-panels::page>
    <div class="rse-dfs-root" data-rse-submission-view>
        <div class="rse-dfs-layout">
            <div class="rse-dfs-col rse-dfs-col--main">
                @if ($renderedSections === [] && $orphanItems === [])
                    <section class="rse-dfs-card rse-dfs-empty" data-rse-submission-empty>
                        <p class="rse-dfs-empty-title">{{ __('Tidak ada jawaban tersimpan pada pengisian ini.') }}</p>
                        <p class="rse-dfs-empty-sub">
                            {{ __('Data jawaban responden bersifat permanen dan tidak dapat diubah manual oleh staf.') }}
                        </p>
                    </section>
                @else
                    @foreach ($renderedSections as $sec)
                        <section class="rse-dfs-card" data-rse-submission-section>
                            <div class="rse-dfs-card-head">
                                <h2 class="rse-dfs-card-title">{{ $sec['title'] }}</h2>
                                <span class="rse-lead-status-chip rse-lead-status-chip--gray">
                                    {{ __(':answered/:total terjawab', ['answered' => $sec['answered_count'], 'total' => $sec['total_count']]) }}
                                </span>
                            </div>

                            <div class="rse-dfs-items">
                                @foreach ($sec['items'] as $item)
                                    <div class="rse-dfs-item" data-rse-submission-field="{{ $item['field_key'] }}">
                                        <div class="rse-dfs-item-head">
                                            <p class="rse-dfs-item-label">{{ $item['label'] }}</p>
                                            <span class="rse-dfs-item-type">{{ $item['type_label'] }}</span>
                                        </div>

                                        @if (! empty($item['rating_meta']))
                                            <div class="rse-dfs-meter">
                                                <div class="rse-dfs-meter-head">
                                                    <span class="rse-dfs-meter-score">
                                                        {{ $item['rating_meta']['value_label'] }} / {{ $item['rating_meta']['max'] }}
                                                    </span>
                                                    @if ($item['rating_meta']['min_label'] || $item['rating_meta']['max_label'])
                                                        <span class="rse-dfs-meter-scale">
                                                            {{ $item['rating_meta']['min_label'] ?? $item['rating_meta']['min'] }} - {{ $item['rating_meta']['max_label'] ?? $item['rating_meta']['max'] }}
                                                        </span>
                                                    @endif
                                                </div>
                                                <div
                                                    class="rse-q-progress-track"
                                                    role="progressbar"
                                                    aria-label="{{ $item['label'] }}"
                                                    aria-valuenow="{{ $item['rating_meta']['percent'] }}"
                                                    aria-valuemin="0"
                                                    aria-valuemax="100"
                                                >
                                                    <div class="rse-q-progress-fill" style="width: {{ $item['rating_meta']['percent'] }}%"></div>
                                                </div>
                                            </div>
                                        @elseif (! empty($item['display_list']))
                                            <ul class="rse-dfs-chips">
                                                @foreach ($item['display_list'] as $optLabel)
                                                    <li class="rse-dfs-chip">{{ $optLabel }}</li>
                                                @endforeach
                                            </ul>
                                        @elseif (! empty($item['is_choice_single']) && ! empty($item['is_answered']))
                                            <ul class="rse-dfs-chips">
                                                <li class="rse-dfs-chip">{{ $item['display_text'] }}</li>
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
                                                                <td><strong>{{ $mRow['row_label'] }}</strong></td>
                                                                <td>{{ $mRow['answer_label'] }}</td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        @elseif (! empty($item['files']))
                                            <div class="rse-dfs-files">
                                                @foreach ($item['files'] as $fileItem)
                                                    <div class="rse-dfs-file-card">
                                                        <div class="rse-dfs-file-meta">
                                                            <p class="rse-dfs-file-name">{{ $fileItem['original_name'] }}</p>
                                                            <p class="rse-dfs-file-sub">
                                                                {{ $fileItem['mime_type'] }} · {{ number_format(((int) $fileItem['size_bytes']) / 1024, 1) }} KB
                                                            </p>
                                                        </div>
                                                        @if (! empty($fileItem['download_url']))
                                                            <div class="rse-dfs-file-actions">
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
                                                            <span class="rse-dfs-restricted">
                                                                {{ $canDownload ? __('Berkas tidak tersedia') : __('Akses unduh terbatas') }}
                                                            </span>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>
                                        @else
                                            <p class="rse-dfs-text {{ ! empty($item['is_long_text']) ? 'rse-dfs-text--long' : '' }} {{ empty($item['is_answered']) ? 'rse-dfs-text--muted' : '' }}">
                                                {{ $item['display_text'] ?? '-' }}
                                            </p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endforeach

                    @if ($orphanItems !== [])
                        <section class="rse-dfs-card" data-rse-submission-orphans>
                            <div class="rse-dfs-card-head">
                                <h2 class="rse-dfs-card-title">{{ __('Jawaban Tambahan (Versi Sebelumnya)') }}</h2>
                            </div>
                            <div class="rse-dfs-items">
                                @foreach ($orphanItems as $item)
                                    <div class="rse-dfs-item">
                                        <div class="rse-dfs-item-head">
                                            <p class="rse-dfs-item-label">{{ $item['label'] }}</p>
                                            <span class="rse-dfs-item-type">{{ $item['type_label'] }}</span>
                                        </div>
                                        <p class="rse-dfs-text">{{ $item['display_text'] ?? '-' }}</p>
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endif
                @endif
            </div>

            <aside class="rse-dfs-col rse-dfs-col--rail" aria-label="{{ __('Ringkasan Pengisian') }}">
                <section class="rse-dfs-card" data-rse-submission-summary>
                    <div class="rse-dfs-card-head">
                        <h2 class="rse-dfs-card-title">{{ __('Ringkasan Pengisian') }}</h2>
                    </div>

                    <div class="rse-q-score-card">
                        <div class="rse-q-score-hero">
                            <div class="rse-q-score-value-wrap">
                                <span class="rse-q-score-value">{{ $summary['answered_fields'] }}</span>
                                <span class="rse-q-score-max">/ {{ $summary['total_fields'] }}</span>
                            </div>

                            <span class="rse-lead-status-chip rse-lead-status-chip--primary">
                                {{ $summary['completion_percent'] }}% {{ __('Terisi') }}
                            </span>
                        </div>

                        <div class="rse-q-progress-block">
                            <div class="rse-q-progress-head">
                                <span class="rse-q-progress-label">{{ __('Kelengkapan Jawaban') }}</span>
                                <span class="rse-q-progress-percent">{{ $summary['completion_percent'] }}%</span>
                            </div>
                            <div
                                class="rse-q-progress-track"
                                role="progressbar"
                                aria-label="{{ __('Kelengkapan Jawaban') }}"
                                aria-valuenow="{{ $summary['completion_percent'] }}"
                                aria-valuemin="0"
                                aria-valuemax="100"
                            >
                                <div class="rse-q-progress-fill" style="width: {{ $summary['completion_percent'] }}%"></div>
                            </div>
                        </div>

                        <div class="rse-dfs-summary-grid">
                            <div class="rse-dfs-stat-box">
                                <p class="rse-dfs-stat-label">{{ __('Bagian') }}</p>
                                <p class="rse-dfs-stat-val">{{ $summary['sections_count'] }}</p>
                            </div>
                            <div class="rse-dfs-stat-box">
                                <p class="rse-dfs-stat-label">{{ __('Lampiran') }}</p>
                                <p class="rse-dfs-stat-val">{{ $summary['attachments_count'] }}</p>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="rse-dfs-card" data-rse-submission-metadata>
                    <div class="rse-dfs-card-head">
                        <h2 class="rse-dfs-card-title">{{ __('Informasi Pengisian') }}</h2>
                    </div>

                    <dl class="rse-dfs-kv-list">
                        <div class="rse-dfs-kv-row">
                            <dt class="rse-dfs-kv-label">{{ __('Formulir') }}</dt>
                            <dd class="rse-dfs-kv-val">{{ $submission->form?->title ?? '-' }}</dd>
                        </div>

                        @if (filled($submission->ticket_number))
                            <div class="rse-dfs-kv-row">
                                <dt class="rse-dfs-kv-label">{{ __('Tiket') }}</dt>
                                <dd class="rse-dfs-kv-val">{{ $submission->ticket_number }}</dd>
                            </div>
                        @endif

                        <div class="rse-dfs-kv-row">
                            <dt class="rse-dfs-kv-label">{{ __('Mode') }}</dt>
                            <dd class="rse-dfs-kv-val">{{ $submission->form?->mode?->label() ?? '-' }}</dd>
                        </div>

                        <div class="rse-dfs-kv-row">
                            <dt class="rse-dfs-kv-label">{{ __('Versi') }}</dt>
                            <dd class="rse-dfs-kv-val">v{{ $submission->version?->version_number ?? '?' }}</dd>
                        </div>

                        <div class="rse-dfs-kv-row">
                            <dt class="rse-dfs-kv-label">{{ __('Bahasa') }}</dt>
                            <dd class="rse-dfs-kv-val">{{ filled($submission->locale) ? strtoupper((string) $submission->locale) : '-' }}</dd>
                        </div>

                        <div class="rse-dfs-kv-row">
                            <dt class="rse-dfs-kv-label">{{ __('Sumber') }}</dt>
                            <dd class="rse-dfs-kv-val">{{ \App\Filament\Support\SubmissionSourcePresenter::label($submission->source) }}</dd>
                        </div>

                        <div class="rse-dfs-kv-row">
                            <dt class="rse-dfs-kv-label">{{ __('Waktu Dikirim') }}</dt>
                            <dd class="rse-dfs-kv-val">{{ $submittedAtFormatted }}</dd>
                        </div>
                    </dl>

                    <p class="rse-dfs-immutable-note">
                        {{ __('Data jawaban responden bersifat permanen dan tidak dapat diubah manual oleh staf.') }}
                    </p>
                </section>
            </aside>
        </div>
    </div>
</x-filament-panels::page>
