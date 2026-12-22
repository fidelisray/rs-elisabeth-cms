@php
    use App\Filament\Resources\CrmLeads\Support\CrmLeadPresenter;

    /** @var \App\Models\CrmLead|null $record */
    $record = $getRecord();
    $groups = $record ? CrmLeadPresenter::attributionFields($record) : ['filled' => [], 'empty' => []];
    $filledRows = $groups['filled'];
    $emptyRows = $groups['empty'];
    $emptyCount = count($emptyRows);
@endphp

<div class="rse-lead-attribution-wrap" data-rse-lead-attribution>
    @if ($filledRows !== [])
        <dl class="rse-lead-attr-list">
            @foreach ($filledRows as $row)
                <div class="rse-lead-attr-row">
                    <dt class="rse-lead-attr-label">{{ $row['label'] }}</dt>
                    <dd class="rse-lead-attr-value">{{ $row['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

    @if ($emptyCount > 0)
        <div
            class="rse-lead-attr-empty-wrap"
            x-data="{ showEmpty: false }"
            data-rse-attr-empty-count="{{ $emptyCount }}"
        >
            <div class="rse-lead-attr-dashed" x-show="! showEmpty">
                @if ($filledRows === [])
                    <p class="rse-lead-attr-empty-copy">
                        {{ __('Tidak ada data topik, judul konten, atau sumber tautan.') }}
                    </p>
                @endif

                <button
                    type="button"
                    class="rse-lead-attr-toggle"
                    x-on:click="showEmpty = true"
                    x-bind:aria-expanded="showEmpty.toString()"
                    data-rse-attr-toggle-show
                >
                    {{ __('Tampilkan :count kolom kosong', ['count' => $emptyCount]) }}
                </button>
            </div>

            <div class="rse-lead-attr-revealed" x-show="showEmpty" x-cloak>
                <dl class="rse-lead-attr-list rse-lead-attr-list--empty">
                    @foreach ($emptyRows as $row)
                        <div class="rse-lead-attr-row">
                            <dt class="rse-lead-attr-label">{{ $row['label'] }}</dt>
                            <dd class="rse-lead-attr-value rse-lead-attr-value--muted">{{ $row['value'] }}</dd>
                        </div>
                    @endforeach
                </dl>

                <button
                    type="button"
                    class="rse-lead-attr-toggle rse-lead-attr-toggle--hide"
                    x-on:click="showEmpty = false"
                    x-bind:aria-expanded="showEmpty.toString()"
                    data-rse-attr-toggle-hide
                >
                    {{ __('Sembunyikan kolom kosong') }}
                </button>
            </div>
        </div>
    @endif
</div>
