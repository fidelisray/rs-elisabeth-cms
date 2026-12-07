@php
    use App\Enums\DynamicFormMode;
    use App\Filament\Resources\DynamicFormSubmissions\Support\DynamicFormSubmissionPresenter;

    /** @var \App\Models\DynamicFormSubmission $record */
    $initials = DynamicFormSubmissionPresenter::initials($record);
    $title = filled($record->form?->title)
        ? (string) $record->form->title
        : __('Respons #:id', ['id' => $record->id]);
    $mode = $record->form?->mode;
    $modeColor = $mode === DynamicFormMode::Feedback ? 'primary' : 'info';
    $versionNumber = $record->version?->version_number;
    $submittedAt = DynamicFormSubmissionPresenter::formatDateTime($record->submitted_at ?? $record->created_at) ?? '-';
@endphp

<header class="rse-lead-header" data-rse-submission-header>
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
                    <span class="rse-lead-code-chip" data-rse-submission-id>
                        {{ __('Respons #:id', ['id' => $record->id]) }}
                    </span>

                    @if (filled($record->ticket_number))
                        <span class="rse-lead-code-chip" data-rse-submission-ticket>
                            {{ $record->ticket_number }}
                        </span>
                    @endif

                    @if ($mode !== null)
                        <span class="rse-lead-status-chip rse-lead-status-chip--{{ $modeColor }}" data-rse-submission-mode>
                            {{ $mode->label() }}
                        </span>
                    @endif

                    @if ($versionNumber !== null)
                        <span class="rse-lead-status-chip rse-lead-status-chip--gray">
                            v{{ $versionNumber }}
                        </span>
                    @endif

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
