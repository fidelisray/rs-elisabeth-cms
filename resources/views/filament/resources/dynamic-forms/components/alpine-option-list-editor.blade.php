@php
    $statePath = $getStatePath();
    $fieldId = $getId();
    $keyPrefix = (string) ($keyPrefix ?? 'opt');
    $addLabel = (string) ($addLabel ?? __('Tambah Opsi Pilihan'));
    $itemLabel = (string) ($itemLabel ?? __('Label Pilihan'));
    $itemPlaceholder = (string) ($itemPlaceholder ?? __('Tuliskan teks pilihan jawaban'));
    $scoreLabel = (string) ($scoreLabel ?? __('Skor Numerik (Opsional)'));
    $scorePlaceholder = (string) ($scorePlaceholder ?? __('Contoh: 5'));
    $withScore = (bool) ($withScore ?? false);
    $reorderable = (bool) ($reorderable ?? true);
    $minItems = max(1, (int) ($minItems ?? 1));
    $defaultItems = max($minItems, (int) ($defaultItems ?? 2));
    $moveUpLabel = __('Pindah ke atas');
    $moveDownLabel = __('Pindah ke bawah');
    $removeLabel = __('Hapus item');
    $emptyStateLabel = __('Belum ada item. Klik tombol tambah di bawah.');
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="rseOptionListEditor({
            state: $wire.$entangle(@js($statePath)),
            keyPrefix: @js($keyPrefix),
            withScore: @js($withScore),
            minItems: @js($minItems),
            defaultItems: @js($defaultItems),
        })"
        data-rse-option-list-editor="1"
        data-key-prefix="{{ $keyPrefix }}"
        class="rse-df-opt-list"
    >
        <div class="rse-df-opt-rows" role="list">
            <template x-for="(item, idx) in items" :key="item._uid">
                <div class="rse-df-opt-row" role="listitem">
                    <span class="rse-df-opt-index" x-text="idx + 1" aria-hidden="true"></span>

                    <div class="rse-df-opt-inputs" :class="{ 'has-score': withScore }">
                        <div class="rse-df-opt-input-wrap">
                            <label
                                class="fi-sr-only"
                                :for="'{{ $fieldId }}_label_' + item._uid"
                                x-text="@js($itemLabel) + ' ' + (idx + 1)"
                            ></label>
                            <input
                                type="text"
                                maxlength="255"
                                :id="'{{ $fieldId }}_label_' + item._uid"
                                :data-rse-opt-label-input="idx"
                                x-model="item.label"
                                x-on:input="onLabelInput()"
                                x-on:blur="onLabelBlur(idx)"
                                x-on:keydown.enter.prevent="addAfter(idx, $el)"
                                placeholder="{{ $itemPlaceholder }}"
                                class="rse-df-opt-input"
                                autocomplete="off"
                            />
                        </div>

                        <template x-if="withScore">
                            <div class="rse-df-opt-score-wrap">
                                <label
                                    class="fi-sr-only"
                                    :for="'{{ $fieldId }}_score_' + item._uid"
                                    x-text="@js($scoreLabel) + ' ' + (idx + 1)"
                                ></label>
                                <input
                                    type="number"
                                    step="any"
                                    :id="'{{ $fieldId }}_score_' + item._uid"
                                    x-model="item.score"
                                    x-on:input="onScoreInput()"
                                    placeholder="{{ $scorePlaceholder }}"
                                    class="rse-df-opt-input rse-df-opt-score-input"
                                    inputmode="decimal"
                                />
                            </div>
                        </template>
                    </div>

                    <div class="rse-df-opt-actions">
                        @if ($reorderable)
                            <button
                                type="button"
                                class="rse-df-opt-icon-btn"
                                :disabled="idx === 0"
                                :aria-label="@js($moveUpLabel) + ' #' + (idx + 1)"
                                title="{{ $moveUpLabel }}"
                                x-on:click="moveUp(idx)"
                            >
                                <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" width="16" height="16">
                                    <path fill-rule="evenodd" d="M10 17a.75.75 0 0 1-.75-.75V5.612L5.29 9.77a.75.75 0 0 1-1.08-1.04l5.25-5.5a.75.75 0 0 1 1.08 0l5.25 5.5a.75.75 0 1 1-1.08 1.04l-3.96-4.158V16.25A.75.75 0 0 1 10 17Z" clip-rule="evenodd" />
                                </svg>
                            </button>

                            <button
                                type="button"
                                class="rse-df-opt-icon-btn"
                                :disabled="idx === items.length - 1"
                                :aria-label="@js($moveDownLabel) + ' #' + (idx + 1)"
                                title="{{ $moveDownLabel }}"
                                x-on:click="moveDown(idx)"
                            >
                                <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" width="16" height="16">
                                    <path fill-rule="evenodd" d="M10 3a.75.75 0 0 1 .75.75v10.638l3.96-4.158a.75.75 0 1 1 1.08 1.04l-5.25 5.5a.75.75 0 0 1-1.08 0l-5.25-5.5a.75.75 0 1 1 1.08-1.04l3.96 4.158V3.75A.75.75 0 0 1 10 3Z" clip-rule="evenodd" />
                                </svg>
                            </button>
                        @endif

                        <button
                            type="button"
                            class="rse-df-opt-icon-btn is-danger"
                            :disabled="items.length <= minItems"
                            :aria-label="@js($removeLabel) + ' #' + (idx + 1)"
                            title="{{ $removeLabel }}"
                            x-on:click="removeItem(idx)"
                        >
                            <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" width="16" height="16">
                                <path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5.06l.3-7.5Z" clip-rule="evenodd" />
                            </svg>
                        </button>
                    </div>
                </div>
            </template>

            <template x-if="items.length === 0">
                <p class="rse-df-opt-empty">{{ $emptyStateLabel }}</p>
            </template>
        </div>

        <div class="rse-df-opt-footer">
            <button
                type="button"
                class="rse-df-opt-add-btn"
                data-rse-opt-add="1"
                x-on:click="addItem($el)"
            >
                <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" width="16" height="16">
                    <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                </svg>
                <span>{{ $addLabel }}</span>
            </button>
            <span class="rse-df-opt-hint">{{ __('Tekan Enter pada kolom untuk menambah cepat.') }}</span>
        </div>
    </div>
</x-dynamic-component>
