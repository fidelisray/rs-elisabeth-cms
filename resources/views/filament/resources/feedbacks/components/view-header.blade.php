@php
    use App\Filament\Resources\Feedbacks\FeedbackResource;
    use App\Filament\Resources\Feedbacks\Support\FeedbackPresenter;

    /** @var \App\Models\Feedback $record */
    $initials = FeedbackPresenter::initials($record);
    $statusLabel = FeedbackResource::statusLabel($record->status);
    $statusColor = FeedbackResource::statusColor($record->status);
    $priority = $record->priorityEnum();
    $slaStatus = $record->slaStatus();
    $submittedAt = FeedbackPresenter::formatDateTime($record->submitted_at ?? $record->created_at) ?? '-';
    $title = trim((string) $record->reporter_name) !== '' ? (string) $record->reporter_name : (string) $record->ticket_number;
@endphp

<header class="rse-lead-header" data-rse-feedback-header>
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
                    <span class="rse-lead-code-chip" data-rse-feedback-ticket>{{ $record->ticket_number }}</span>

                    <span class="rse-lead-status-chip rse-lead-status-chip--{{ $statusColor }}" data-rse-feedback-status>
                        {{ $statusLabel }}
                    </span>

                    <span class="rse-lead-status-chip rse-lead-status-chip--{{ $priority->color() }}" data-rse-feedback-priority>
                        {{ $priority->label() }}
                    </span>

                    <span class="rse-lead-status-chip rse-lead-status-chip--{{ $slaStatus->color() }}" data-rse-feedback-sla>
                        {{ $slaStatus->label() }}
                    </span>

                    <span class="rse-lead-arrival-text">
                        {{ __('Masuk :datetime', ['datetime' => $submittedAt]) }}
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

@include('filament.components.copy-to-clipboard-script')
