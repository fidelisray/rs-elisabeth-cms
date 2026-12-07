@php
    use App\Filament\Resources\DynamicForms\Support\DynamicFormPresenter;

    /** @var \App\Models\DynamicForm|null $record */
    $record = $getRecord();
    $meta = $record ? DynamicFormPresenter::availabilityMeta($record) : null;
    $quotaBarModifier = ($meta['quota_percent'] ?? 0) >= 100
        ? 'rse-q-progress-fill--danger'
        : (($meta['quota_percent'] ?? 0) >= 80 ? 'rse-q-progress-fill--warning' : '');
@endphp

@if ($meta !== null)
    <div class="rse-q-score-card" data-rse-dynamic-form-availability>
        <div class="rse-q-score-hero">
            <div class="rse-q-score-value-wrap">
                <span class="rse-q-score-value">{{ $meta['submitted_count'] }}</span>
                @if ($meta['max_responses'] !== null)
                    <span class="rse-q-score-max">/ {{ $meta['max_responses'] }}</span>
                @else
                    <span class="rse-q-score-max">{{ __('respons') }}</span>
                @endif
            </div>

            <span class="rse-lead-status-chip rse-lead-status-chip--{{ $meta['color'] }}">
                {{ $meta['label'] }}
            </span>
        </div>

        @if ($meta['quota_percent'] !== null)
            <div class="rse-q-progress-block">
                <div class="rse-q-progress-head">
                    <span class="rse-q-progress-label">{{ __('Penggunaan Kuota Respons') }}</span>
                    <span class="rse-q-progress-percent">{{ $meta['quota_percent'] }}%</span>
                </div>
                <div
                    class="rse-q-progress-track"
                    role="progressbar"
                    aria-label="{{ __('Penggunaan Kuota Respons') }}"
                    aria-valuenow="{{ $meta['quota_percent'] }}"
                    aria-valuemin="0"
                    aria-valuemax="100"
                >
                    <div class="rse-q-progress-fill {{ $quotaBarModifier }}" style="width: {{ $meta['quota_percent'] }}%"></div>
                </div>
            </div>
        @endif

        <dl class="rse-dfs-kv-list">
            <div class="rse-dfs-kv-row">
                <dt class="rse-dfs-kv-label">{{ __('Kuota Respons') }}</dt>
                <dd class="rse-dfs-kv-val">
                    {{ $meta['max_responses'] !== null ? __(':remaining tersisa', ['remaining' => $meta['remaining_quota']]) : __('Tidak dibatasi') }}
                </dd>
            </div>
            <div class="rse-dfs-kv-row">
                <dt class="rse-dfs-kv-label">{{ __('Waktu Mulai') }}</dt>
                <dd class="rse-dfs-kv-val">{{ $meta['starts_at_label'] }}</dd>
            </div>
            <div class="rse-dfs-kv-row">
                <dt class="rse-dfs-kv-label">{{ __('Waktu Berakhir') }}</dt>
                <dd class="rse-dfs-kv-val">{{ $meta['ends_at_label'] }}</dd>
            </div>
        </dl>
    </div>
@endif
