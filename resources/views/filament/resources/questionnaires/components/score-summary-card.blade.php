@php
    use App\Filament\Resources\Questionnaires\Support\QuestionnaireResponsePresenter;

    /** @var \App\Models\QuestionnaireResponse|null $record */
    $record = $getRecord();
    $summary = $record ? QuestionnaireResponsePresenter::scoreSummary($record) : null;
    $fillModifier = match ($summary['tone'] ?? 'gray') {
        'warning' => 'rse-q-progress-fill--warning',
        'danger' => 'rse-q-progress-fill--danger',
        default => '',
    };
@endphp

@if ($summary !== null)
    <div class="rse-q-score-card" data-rse-questionnaire-summary>
        <div class="rse-q-score-hero">
            <div class="rse-q-score-value-wrap">
                <span class="rse-q-score-value">{{ $summary['average_label'] }}</span>
                <span class="rse-q-score-max">/ {{ $summary['max_label'] }}</span>
            </div>

            <span class="rse-lead-status-chip rse-lead-status-chip--{{ $summary['tone'] }}">
                {{ __(':positive dari :total positif', ['positive' => $summary['positive_count'], 'total' => $summary['answered_count']]) }}
            </span>
        </div>

        <div class="rse-q-progress-block">
            <div class="rse-q-progress-head">
                <span class="rse-q-progress-label">{{ __('Tingkat Kepuasan Positif') }}</span>
                <span class="rse-q-progress-percent">{{ $summary['positive_percent'] }}%</span>
            </div>
            <div
                class="rse-q-progress-track"
                role="progressbar"
                aria-label="{{ __('Tingkat Kepuasan Positif') }}"
                aria-valuenow="{{ $summary['positive_percent'] }}"
                aria-valuemin="0"
                aria-valuemax="100"
            >
                <div class="rse-q-progress-fill {{ $fillModifier }}" style="width: {{ $summary['positive_percent'] }}%"></div>
            </div>
        </div>

        <ul class="rse-q-dist-list" aria-label="{{ __('Distribusi Skala Penilaian') }}">
            @foreach ($summary['distribution'] as $row)
                <li class="rse-q-dist-row">
                    <span class="rse-q-dist-label">{{ $row['label'] }}</span>
                    <div class="rse-q-dist-bar" aria-hidden="true">
                        <div class="rse-q-dist-bar-fill rse-q-dist-bar-fill--{{ $row['score'] }}" style="width: {{ $row['percent'] }}%"></div>
                    </div>
                    <span class="rse-q-dist-count">{{ $row['count'] }}</span>
                </li>
            @endforeach
        </ul>
    </div>
@endif
