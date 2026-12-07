@php
    use App\Filament\Resources\DynamicForms\Support\DynamicFormPresenter;

    /** @var \App\Models\DynamicForm|null $record */
    $record = $getRecord();
    $structure = $record ? DynamicFormPresenter::structureOverview($record) : null;
@endphp

<div class="rse-dfv-structure" data-rse-dynamic-form-structure>
    @if ($structure === null || $structure['sections'] === [])
        <div class="rse-lead-timeline-empty">
            {{ __('Belum ada bagian atau pertanyaan yang tersusun pada formulir ini.') }}
        </div>
    @else
        <div class="rse-lead-hero-meta">
            @if ($structure['version_number'] !== null)
                <span class="rse-lead-code-chip">
                    v{{ $structure['version_number'] }}{{ $structure['is_draft_preview'] ? ' ('.__('Draf').')' : '' }}
                </span>
            @endif
            <span class="rse-lead-arrival-text">
                {{ __(':sections bagian · :fields pertanyaan', ['sections' => $structure['sections_count'], 'fields' => $structure['total_input_fields']]) }}
            </span>
        </div>

        @foreach ($structure['sections'] as $section)
            <div class="rse-dfv-section-box" data-rse-structure-section="{{ $section['number'] }}">
                <div class="rse-dfv-section-head">
                    <h3 class="rse-dfv-section-title">
                        {{ $section['number'] }}. {{ $section['title'] }}
                    </h3>
                    <span class="rse-lead-status-chip rse-lead-status-chip--gray">
                        {{ __(':count pertanyaan', ['count' => $section['input_count']]) }}
                    </span>
                </div>

                @if ($section['fields'] === [])
                    <p class="rse-dfs-text rse-dfs-text--muted">{{ __('Belum ada pertanyaan pada bagian ini.') }}</p>
                @else
                    <ol class="rse-dfv-field-list">
                        @foreach ($section['fields'] as $field)
                            <li class="rse-dfv-field-row">
                                <div class="rse-dfv-field-main">
                                    <span class="rse-dfv-field-num">{{ str_pad((string) $field['number'], 2, '0', STR_PAD_LEFT) }}</span>
                                    <span class="rse-dfv-field-label">{{ $field['label'] }}</span>
                                </div>

                                <div class="rse-dfv-field-badges">
                                    <span class="rse-dfs-item-type">{{ $field['type_label'] }}</span>
                                    @if ($field['is_required'])
                                        <span class="rse-dfv-required-pill">{{ __('Wajib') }}</span>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>
        @endforeach
    @endif
</div>
