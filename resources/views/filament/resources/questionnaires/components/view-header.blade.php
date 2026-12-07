@php
    use App\Filament\Resources\Questionnaires\Support\QuestionnaireResponsePresenter;

    /** @var \App\Models\QuestionnaireResponse $record */
    $initials = QuestionnaireResponsePresenter::serviceInitials($record);
    $title = QuestionnaireResponsePresenter::serviceLabel($record);
    $summary = QuestionnaireResponsePresenter::scoreSummary($record);
    $submittedAt = QuestionnaireResponsePresenter::formatDateTime($record->submitted_at ?? $record->created_at) ?? '-';
@endphp

<header class="rse-lead-header" data-rse-questionnaire-header>
    @if (! empty($breadcrumbs))
        <div class="rse-lead-breadcrumbs">
            <x-filament::breadcrumbs :breadcrumbs="$breadcrumbs" />
        </div>
    @endif

    <div class="rse-lead-hero">
        <div class="rse-lead-hero-identity">
            <div class="rse-lead-avatar" aria-hidden="true">
                {{ $initials }}
            </div>

            <div class="rse-lead-hero-copy">
                <h1 class="rse-lead-hero-title">{{ $title }}</h1>

                <div class="rse-lead-hero-meta">
                    <span class="rse-lead-code-chip" data-rse-questionnaire-id>
                        {{ __('Respons #:id', ['id' => $record->id]) }}
                    </span>

                    <span class="rse-lead-status-chip rse-lead-status-chip--{{ $summary['tone'] }}" data-rse-questionnaire-score>
                        {{ $summary['average_label'] }} / {{ $summary['max_label'] }} · {{ $summary['positive_percent'] }}% {{ __('Positif') }}
                    </span>

                    <span class="rse-lead-arrival-text">
                        {{ __('Dikirim :datetime', ['datetime' => $submittedAt]) }}
                    </span>
                </div>
            </div>
        </div>

        @if (! empty($actions))
            <div class="rse-lead-hero-actions">
                <x-filament::actions :actions="$actions" />
            </div>
        @endif
    </div>
</header>
