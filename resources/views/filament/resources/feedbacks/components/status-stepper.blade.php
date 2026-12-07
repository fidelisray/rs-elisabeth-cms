@php
    use App\Filament\Resources\Feedbacks\Support\FeedbackPresenter;

    /** @var \App\Models\Feedback|null $record */
    $record = $getRecord();
    $stages = $record ? FeedbackPresenter::stepperStages($record) : [];
@endphp

<div class="rse-lead-stepper-wrap" data-rse-feedback-stepper>
    <ol class="rse-lead-stepper rse-lead-stepper--cols-3" aria-label="{{ __('Progres Penanganan') }}">
        @foreach ($stages as $stage)
            @php
                $isCompleted = $stage['state'] === 'completed';
                $isActive = $stage['state'] === 'active';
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
