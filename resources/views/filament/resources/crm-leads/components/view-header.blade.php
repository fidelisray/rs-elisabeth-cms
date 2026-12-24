@php
    use App\Filament\Resources\CrmLeads\Support\CrmLeadPresenter;
    use App\Filament\Support\SubmissionSourcePresenter;

    /** @var \App\Models\CrmLead $record */
    $status = $record->statusEnum();
    $initials = CrmLeadPresenter::initials($record);
    $arrivedAt = CrmLeadPresenter::formatDateTime($record->submitted_at ?? $record->created_at) ?? '-';
    $channel = SubmissionSourcePresenter::label(filled($record->source_channel) ? (string) $record->source_channel : 'web_public');
@endphp

<header class="rse-lead-header" data-rse-lead-header>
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
                <h1 class="rse-lead-hero-title">{{ $record->full_name }}</h1>

                <div class="rse-lead-hero-meta">
                    <span class="rse-lead-code-chip" data-rse-lead-code>{{ $record->lead_code }}</span>

                    <span class="rse-lead-status-chip rse-lead-status-chip--{{ $status->color() }}" data-rse-lead-status>
                        {{ $status->pipelineStageLabel() }}
                    </span>

                    <span class="rse-lead-arrival-text">
                        {{ __('Masuk :datetime via :channel', ['datetime' => $arrivedAt, 'channel' => $channel]) }}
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
