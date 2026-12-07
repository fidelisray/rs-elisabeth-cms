@php
    use App\Enums\FeedbackPriority;
    use App\Filament\Resources\Feedbacks\FeedbackResource;
    use App\Filament\Resources\Feedbacks\Support\FeedbackPresenter;
    use Illuminate\Support\Facades\Auth;

    /** @var \App\Models\Feedback|null $record */
    $record = $getRecord();
    $followups = $record
        ? ($record->relationLoaded('followups') ? $record->followups : $record->followups()->get())
        : collect();
    $isSuperAdmin = Auth::user()?->isSuperAdmin() === true;
@endphp

<div class="rse-lead-timeline-wrap" data-rse-feedback-timeline>
    @if ($followups->isEmpty())
        <div class="rse-lead-timeline-empty">
            {{ __('Belum ada riwayat tindak lanjut yang tercatat untuk tiket ini.') }}
        </div>
    @else
        <ol class="rse-lead-timeline">
            @foreach ($followups as $entry)
                @php
                    $title = FeedbackPresenter::followupTitle($entry);
                    $timeText = FeedbackPresenter::formatDateTime($entry->created_at);
                    $timeDisplay = $timeText ? $timeText.' WIB' : '-';
                    $actorName = $entry->actor_name ?: __('Sistem');
                    $metaLine = $timeDisplay.' · '.$actorName;

                    $statusFromLabel = filled($entry->status_from) ? FeedbackResource::statusLabel($entry->status_from) : '-';
                    $statusToLabel = FeedbackResource::statusLabel($entry->status_to);
                    $priorityFrom = FeedbackPriority::tryFrom((string) ($entry->priority_from ?? ''));
                    $priorityTo = FeedbackPriority::tryFrom((string) ($entry->priority_to ?? ''));
                    $slaChanged = $entry->sla_due_at_from?->format('Y-m-d H:i') !== $entry->sla_due_at_to?->format('Y-m-d H:i');
                    $unitChanged = $entry->assigned_unit_from !== $entry->assigned_unit_to;
                    $hasNote = filled($entry->note);
                @endphp

                <li class="rse-lead-timeline-item" data-rse-followup-entry="{{ $entry->id }}">
                    <div class="rse-lead-timeline-rail" aria-hidden="true">
                        <span class="rse-lead-timeline-dot"></span>
                        @if (! $loop->last)
                            <span class="rse-lead-timeline-connector"></span>
                        @endif
                    </div>

                    <div class="rse-lead-timeline-body">
                        <p class="rse-lead-timeline-title">{{ $title }}</p>
                        <p class="rse-lead-timeline-meta">{{ $metaLine }}</p>

                        <div class="rse-fb-timeline-changes">
                            <span class="rse-fb-timeline-chip">
                                {{ __('Status') }}:
                                @if ($entry->status_from !== $entry->status_to)
                                    {{ $statusFromLabel }} -&gt; <strong>{{ $statusToLabel }}</strong>
                                @else
                                    <strong>{{ $statusToLabel }}</strong>
                                @endif
                            </span>

                            @if ($priorityTo !== null)
                                <span class="rse-fb-timeline-chip">
                                    {{ __('Prioritas') }}:
                                    @if ($priorityFrom !== null && $priorityFrom !== $priorityTo)
                                        {{ $priorityFrom->label() }} -&gt; <strong>{{ $priorityTo->label() }}</strong>
                                    @else
                                        <strong>{{ $priorityTo->label() }}</strong>
                                    @endif
                                </span>
                            @endif

                            @if ($unitChanged || filled($entry->assigned_unit_to))
                                <span class="rse-fb-timeline-chip">
                                    {{ __('Unit Tujuan') }}:
                                    <strong>{{ $entry->assigned_unit_to ?: __('Belum ditetapkan') }}</strong>
                                </span>
                            @endif

                            @if ($slaChanged && $entry->sla_due_at_to)
                                <span class="rse-fb-timeline-chip">
                                    {{ __('Target SLA') }}:
                                    <strong>{{ FeedbackPresenter::formatDateTime($entry->sla_due_at_to) }} WIB</strong>
                                </span>
                            @endif
                        </div>

                        @if ($hasNote)
                            @if ($isSuperAdmin)
                                <p class="rse-lead-timeline-note">{{ $entry->note }}</p>
                            @else
                                <p class="rse-fb-note-restricted">
                                    {{ __('Catatan internal eksklusif Super Admin.') }}
                                </p>
                            @endif
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
</div>
