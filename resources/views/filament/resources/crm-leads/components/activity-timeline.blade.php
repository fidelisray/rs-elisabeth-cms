@php
    use App\Filament\Resources\CrmLeads\Support\CrmLeadPresenter;

    /** @var \App\Models\CrmLead|null $record */
    $record = $getRecord();
    $activities = $record
        ? ($record->relationLoaded('activities')
            ? $record->activities
            : $record->activities()->with('user:id,name')->get())
        : collect();
@endphp

<div class="rse-lead-timeline-wrap" data-rse-lead-timeline>
    @if ($activities->isEmpty())
        <div class="rse-lead-timeline-empty">
            {{ __('Belum ada riwayat aktivitas untuk prospek ini.') }}
        </div>
    @else
        <ol class="rse-lead-timeline">
            @foreach ($activities as $activity)
                @php
                    $title = CrmLeadPresenter::activityTitle($activity);
                    $timeText = CrmLeadPresenter::formatDateTime($activity->created_at) ?? '-';
                    $actorName = $activity->user?->name;
                    $metaLine = filled($actorName)
                        ? $timeText.' · '.$actorName
                        : $timeText;
                    $hasNote = filled($activity->note);
                @endphp

                <li class="rse-lead-timeline-item" data-rse-activity-type="{{ $activity->type }}">
                    <div class="rse-lead-timeline-rail" aria-hidden="true">
                        <span class="rse-lead-timeline-dot"></span>
                        @if (! $loop->last)
                            <span class="rse-lead-timeline-connector"></span>
                        @endif
                    </div>

                    <div class="rse-lead-timeline-body">
                        <p class="rse-lead-timeline-title">{{ $title }}</p>
                        <p class="rse-lead-timeline-meta">{{ $metaLine }}</p>
                        @if ($hasNote)
                            <p class="rse-lead-timeline-note">{{ $activity->note }}</p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
</div>
