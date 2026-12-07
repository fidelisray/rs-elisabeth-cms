@php
    /** @var \App\Models\Feedback|null $record */
    $record = $getRecord();
    $categories = $record ? $record->categories : [];
    $categoryOther = $record && filled($record->category_other) ? trim((string) $record->category_other) : null;
@endphp

<div class="rse-fb-categories-wrap" data-rse-feedback-categories>
    @if ($categories === [] && $categoryOther === null)
        <p class="rse-fb-category-other">-</p>
    @else
        @if ($categories !== [])
            <ul class="rse-fb-categories-list">
                @foreach ($categories as $category)
                    <li class="rse-fb-category-chip">{{ $category }}</li>
                @endforeach
            </ul>
        @endif

        @if ($categoryOther !== null)
            <p class="rse-fb-category-other">
                {{ __('Kategori lainnya') }}: <strong>{{ $categoryOther }}</strong>
            </p>
        @endif
    @endif
</div>
