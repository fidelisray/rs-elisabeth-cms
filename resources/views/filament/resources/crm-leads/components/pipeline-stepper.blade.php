@php
    use App\Filament\Resources\CrmLeads\Support\CrmLeadPresenter;

    /** @var \App\Models\CrmLead|null $record */
    $record = $getRecord();
    $stages = $record ? CrmLeadPresenter::stepperStages($record) : [];
@endphp

<div class="rse-lead-stepper-wrap" data-rse-lead-stepper>
    <ol class="rse-lead-stepper" aria-label="{{ __('Progres Pipeline') }}">
        @foreach ($stages as $index => $stage)
            @php
                $isCompleted = $stage['state'] === 'completed';
                $isActive = $stage['state'] === 'active';
                $isUpcoming = $stage['state'] === 'upcoming';
                $connectorFilled = $isCompleted;
            @endphp

            <li
                class="rse-lead-step rse-lead-step--{{ $stage['state'] }}"
                data-rse-step="{{ $stage['key'] }}"
                data-rse-step-state="{{ $stage['state'] }}"
                @if ($isActive) aria-current="step" @endif
            >
                <div class="rse-lead-step-track" aria-hidden="true">
                    <span class="rse-lead-step-dot"></span>
                    @if (! $loop->last)
                        <span class="rse-lead-step-line {{ $connectorFilled ? 'rse-lead-step-line--filled' : '' }}"></span>
                    @endif
                </div>

                <div class="rse-lead-step-meta">
                    <span class="rse-lead-step-label">{{ $stage['label'] }}</span>
                    <span class="rse-lead-step-time {{ $stage['has_timestamp'] ? '' : 'rse-lead-step-time--pending' }}">
                        {{ $stage['timestamp_label'] }}
                    </span>
                </div>
            </li>
        @endforeach
    </ol>
</div>
