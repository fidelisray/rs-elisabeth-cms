@php
    use App\Enums\FeedbackPriority;
    use App\Filament\Resources\Feedbacks\FeedbackResource;
    use Illuminate\Support\Facades\Auth;

    $record = $getRecord();
    $followups = $record ? $record->followups()->get() : collect();
    $isSuperAdmin = Auth::user()?->isSuperAdmin() === true;
@endphp

<style>
    .rse-timeline-root {
        --rse-tl-surface: var(--rse-slate-surface, #ffffff);
        --rse-tl-muted: var(--rse-slate-muted, #f8fafc);
        --rse-tl-border: var(--rse-slate-border, #cbd5e1);
        --rse-tl-divider: var(--rse-slate-divider, #e2e8f0);
        --rse-tl-text: var(--rse-slate-text, #0f172a);
        --rse-tl-secondary: var(--rse-slate-text-secondary, #475569);
        --rse-tl-accent: var(--rse-brand-600, #0f766e);

        display: flex;
        flex-direction: column;
        gap: 0.75rem;
        font-variant-numeric: tabular-nums;
    }

    .dark .rse-timeline-root {
        --rse-tl-surface: var(--rse-slate-surface, #0f1829);
        --rse-tl-muted: var(--rse-slate-muted, #0e1626);
        --rse-tl-border: var(--rse-slate-border, #1e2a3f);
        --rse-tl-divider: var(--rse-slate-divider, #1e2a3f);
        --rse-tl-text: var(--rse-slate-text, #e8eef7);
        --rse-tl-secondary: var(--rse-slate-text-secondary, #9aa8bd);
        --rse-tl-accent: var(--rse-brand-300, #5eead4);
    }

    .rse-timeline-empty {
        padding: 1rem 1.125rem;
        border: 1px dashed var(--rse-tl-border);
        border-radius: 0.5rem;
        background-color: var(--rse-tl-muted);
        color: var(--rse-tl-secondary);
        font-size: 0.84375rem;
    }

    .rse-timeline-list {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
    }

    .rse-timeline-item {
        border: 1px solid var(--rse-tl-divider);
        border-radius: 0.5rem;
        background-color: var(--rse-tl-muted);
        padding: 0.875rem 1rem;
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .rse-timeline-head {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.375rem 1rem;
    }

    .rse-timeline-actor {
        font-size: 0.84375rem;
        font-weight: 700;
        color: var(--rse-tl-text);
    }

    .rse-timeline-time {
        font-size: 0.75rem;
        color: var(--rse-tl-secondary);
    }

    .rse-timeline-changes {
        display: flex;
        flex-wrap: wrap;
        gap: 0.375rem 0.625rem;
        font-size: 0.78125rem;
    }

    .rse-timeline-chip {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        padding: 0.1875rem 0.5rem;
        border-radius: 0.375rem;
        border: 1px solid var(--rse-tl-border);
        background-color: var(--rse-tl-surface);
        color: var(--rse-tl-text);
        font-weight: 500;
    }

    .rse-timeline-chip strong {
        font-weight: 700;
        color: var(--rse-tl-accent);
    }

    .rse-timeline-note {
        margin: 0;
        padding: 0.625rem 0.75rem;
        border-radius: 0.375rem;
        border: 1px solid var(--rse-tl-divider);
        background-color: var(--rse-tl-surface);
        color: var(--rse-tl-text);
        font-size: 0.84375rem;
        line-height: 1.5;
        white-space: pre-line;
    }

    .rse-timeline-note--restricted {
        color: var(--rse-tl-secondary);
        font-style: italic;
        font-size: 0.78125rem;
        margin: 0;
    }
</style>

<div class="rse-timeline-root" data-rse-feedback-timeline>
    @if ($followups->isEmpty())
        <div class="rse-timeline-empty">
            {{ __('Belum ada riwayat tindak lanjut yang tercatat untuk tiket ini.') }}
        </div>
    @else
        <ol class="rse-timeline-list">
            @foreach ($followups as $entry)
                @php
                    $statusFromLabel = filled($entry->status_from) ? FeedbackResource::statusLabel($entry->status_from) : '-';
                    $statusToLabel = FeedbackResource::statusLabel($entry->status_to);
                    $priorityFrom = FeedbackPriority::tryFrom((string) ($entry->priority_from ?? ''));
                    $priorityTo = FeedbackPriority::tryFrom((string) ($entry->priority_to ?? ''));
                    $slaChanged = $entry->sla_due_at_from?->format('Y-m-d H:i') !== $entry->sla_due_at_to?->format('Y-m-d H:i');
                    $unitChanged = $entry->assigned_unit_from !== $entry->assigned_unit_to;
                    $hasNote = filled($entry->note);
                @endphp
                <li class="rse-timeline-item" data-rse-followup-entry="{{ $entry->id }}">
                    <div class="rse-timeline-head">
                        <span class="rse-timeline-actor">{{ $entry->actor_name ?: __('Sistem') }}</span>
                        <time class="rse-timeline-time">
                            {{ $entry->created_at ? $entry->created_at->format('d M Y, H:i') . ' WIB' : '-' }}
                        </time>
                    </div>

                    <div class="rse-timeline-changes">
                        <span class="rse-timeline-chip">
                            {{ __('Status') }}:
                            @if ($entry->status_from !== $entry->status_to)
                                {{ $statusFromLabel }} -&gt; <strong>{{ $statusToLabel }}</strong>
                            @else
                                <strong>{{ $statusToLabel }}</strong>
                            @endif
                        </span>

                        @if ($priorityTo !== null)
                            <span class="rse-timeline-chip">
                                {{ __('Prioritas') }}:
                                @if ($priorityFrom !== null && $priorityFrom !== $priorityTo)
                                    {{ $priorityFrom->label() }} -&gt; <strong>{{ $priorityTo->label() }}</strong>
                                @else
                                    <strong>{{ $priorityTo->label() }}</strong>
                                @endif
                            </span>
                        @endif

                        @if ($unitChanged || filled($entry->assigned_unit_to))
                            <span class="rse-timeline-chip">
                                {{ __('Unit Tujuan') }}:
                                <strong>{{ $entry->assigned_unit_to ?: __('Belum ditetapkan') }}</strong>
                            </span>
                        @endif

                        @if ($slaChanged && $entry->sla_due_at_to)
                            <span class="rse-timeline-chip">
                                {{ __('Target SLA') }}:
                                <strong>{{ $entry->sla_due_at_to->format('d M Y H:i') }} WIB</strong>
                            </span>
                        @endif
                    </div>

                    @if ($hasNote)
                        @if ($isSuperAdmin)
                            <p class="rse-timeline-note">{{ $entry->note }}</p>
                        @else
                            <p class="rse-timeline-note--restricted">
                                {{ __('Catatan internal eksklusif Super Admin.') }}
                            </p>
                        @endif
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</div>
