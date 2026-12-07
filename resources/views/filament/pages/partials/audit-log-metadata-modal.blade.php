<div class="space-y-4 text-sm" style="color: var(--rse-slate-text, #0f172a);">
    <dl
        class="grid grid-cols-1 gap-3 sm:grid-cols-2 rounded-xl p-3.5"
        style="background-color: var(--rse-slate-muted, #f8fafc); border: 1px solid var(--rse-slate-border, #cbd5e1);"
    >
        <div>
            <dt class="text-xs font-medium" style="color: var(--rse-slate-text-secondary, #475569);">{{ __('Waktu') }}</dt>
            <dd class="mt-0.5 font-semibold" style="color: var(--rse-slate-text, #0f172a);">
                {{ optional($record->created_at)->format('d M Y, H:i:s') ?? '-' }}
            </dd>
        </div>
        <div>
            <dt class="text-xs font-medium" style="color: var(--rse-slate-text-secondary, #475569);">{{ __('Aksi') }}</dt>
            <dd class="mt-0.5 font-semibold" style="color: var(--rse-slate-text, #0f172a);">{{ $record->action }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium" style="color: var(--rse-slate-text-secondary, #475569);">{{ __('Aktor') }}</dt>
            <dd class="mt-0.5 font-semibold" style="color: var(--rse-slate-text, #0f172a);">
                {{ filled($record->actor_email) ? $record->actor_email : __('Sistem / Konsol') }}
                <span class="font-normal" style="color: var(--rse-slate-text-secondary, #475569);">({{ $actorTypeLabel }})</span>
            </dd>
        </div>
        <div>
            <dt class="text-xs font-medium" style="color: var(--rse-slate-text-secondary, #475569);">{{ __('Subjek') }}</dt>
            <dd class="mt-0.5 font-semibold" style="color: var(--rse-slate-text, #0f172a);">
                {{ $subjectLabel }}
                @if (filled($record->subject_email))
                    <span class="block font-normal text-xs" style="color: var(--rse-slate-text-secondary, #475569);">{{ $record->subject_email }}</span>
                @endif
            </dd>
        </div>
    </dl>

    <div>
        <p class="mb-1.5 text-xs font-semibold uppercase tracking-wide" style="color: var(--rse-slate-text-secondary, #475569);">
            {{ __('Metadata Tersanitasi (JSON)') }}
        </p>
        <pre
            class="max-h-80 overflow-auto rounded-xl p-3.5 text-xs leading-relaxed"
            style="background-color: #0a101c; border: 1px solid var(--rse-slate-border, #1e2a3f); color: #e8eef7;"
        >{{ $prettyMetadata }}</pre>
    </div>
</div>
