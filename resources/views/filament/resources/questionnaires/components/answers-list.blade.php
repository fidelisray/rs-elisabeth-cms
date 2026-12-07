@php
    use App\Filament\Resources\Questionnaires\Support\QuestionnaireResponsePresenter;

    /** @var \App\Models\QuestionnaireResponse|null $record */
    $record = $getRecord();
    $answers = $record ? QuestionnaireResponsePresenter::formattedAnswers($record) : [];
@endphp

<div data-rse-questionnaire-answers>
    @if ($answers === [])
        <div class="rse-lead-timeline-empty">
            {{ __('Belum ada rincian jawaban yang tercatat untuk kuesioner ini.') }}
        </div>
    @else
        <ol class="rse-q-answer-list">
            @foreach ($answers as $item)
                <li class="rse-q-answer-row" data-rse-question-code="{{ $item['code'] }}">
                    <div class="rse-q-answer-question">
                        <span class="rse-q-answer-num">{{ str_pad((string) $item['number'], 2, '0', STR_PAD_LEFT) }}</span>
                        <p class="rse-q-answer-text">{{ $item['question'] }}</p>
                    </div>
                    <div class="rse-q-answer-pill-wrap">
                        <span class="rse-lead-status-chip rse-lead-status-chip--{{ $item['tone'] }}">
                            {{ $item['answer'] }}
                        </span>
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
</div>
