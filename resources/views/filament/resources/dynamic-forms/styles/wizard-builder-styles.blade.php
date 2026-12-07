<style data-rse-dynamic-form-builder-styles>
    /* Direct-child selectors keep Clinical Teal (Section) and Emerald (Field) hierarchy isolated from nested blocks. */
    .rse-df-sections-repeater > .fi-fo-repeater-items > .fi-fo-repeater-item {
        border: 1.5px solid var(--rse-brand-600, #0f766e) !important;
        background-color: var(--rse-brand-50, #f0fdfa) !important;
        border-radius: 1rem;
        overflow: hidden;
    }

    .rse-df-sections-repeater > .fi-fo-repeater-items > .fi-fo-repeater-item > .fi-fo-repeater-item-header {
        background-color: var(--rse-brand-100, #ccfbf1) !important;
        border-bottom: 1px solid var(--rse-brand-200, #99f6e4);
        min-height: 44px;
    }

    .rse-df-sections-repeater > .fi-fo-repeater-items > .fi-fo-repeater-item > .fi-fo-repeater-item-header .fi-fo-repeater-item-header-label {
        color: var(--rse-brand-700, #115e59) !important;
        font-weight: 700;
    }

    .rse-df-fields-repeater > .fi-fo-repeater-items > .fi-fo-repeater-item {
        border: 1.5px solid var(--rse-secondary-500, #159e74) !important;
        background-color: var(--rse-slate-surface, #ffffff) !important;
        border-radius: 0.75rem;
        overflow: hidden;
    }

    .rse-df-fields-repeater > .fi-fo-repeater-items > .fi-fo-repeater-item > .fi-fo-repeater-item-header {
        background-color: var(--rse-secondary-100, #d1fae5) !important;
        border-bottom: 1px solid var(--rse-secondary-300, #6ee7b7);
        min-height: 44px;
    }

    .rse-df-fields-repeater > .fi-fo-repeater-items > .fi-fo-repeater-item > .fi-fo-repeater-item-header .fi-fo-repeater-item-header-label {
        color: var(--rse-secondary-800, #094d38) !important;
        font-weight: 600;
    }

    .dark .rse-df-sections-repeater > .fi-fo-repeater-items > .fi-fo-repeater-item {
        border-color: rgba(20, 184, 166, 0.45) !important;
        background-color: rgba(15, 58, 58, 0.25) !important;
    }

    .dark .rse-df-sections-repeater > .fi-fo-repeater-items > .fi-fo-repeater-item > .fi-fo-repeater-item-header {
        background-color: var(--rse-brand-900, #0f3a3a) !important;
        border-bottom-color: rgba(20, 184, 166, 0.35);
    }

    .dark .rse-df-sections-repeater > .fi-fo-repeater-items > .fi-fo-repeater-item > .fi-fo-repeater-item-header .fi-fo-repeater-item-header-label {
        color: var(--rse-brand-300, #5eead4) !important;
    }

    .dark .rse-df-fields-repeater > .fi-fo-repeater-items > .fi-fo-repeater-item {
        border-color: rgba(52, 211, 153, 0.4) !important;
        background-color: var(--rse-slate-surface, #0f1829) !important;
    }

    .dark .rse-df-fields-repeater > .fi-fo-repeater-items > .fi-fo-repeater-item > .fi-fo-repeater-item-header {
        background-color: var(--rse-success-bg, #0b1a1b) !important;
        border-bottom-color: var(--rse-success-border, #14504b);
    }

    .dark .rse-df-fields-repeater > .fi-fo-repeater-items > .fi-fo-repeater-item > .fi-fo-repeater-item-header .fi-fo-repeater-item-header-label {
        color: var(--rse-success-text, #34d399) !important;
    }

    .rse-df-sections-repeater > .fi-fo-repeater-add .fi-btn,
    .rse-df-fields-repeater > .fi-fo-repeater-add .fi-btn {
        min-height: 44px;
    }

    .rse-df-sections-repeater .fi-fo-rich-editor-toolbar {
        flex-wrap: wrap;
        max-width: 100%;
    }

    /* Alpine inline option list editor (choices, matrix rows, matrix columns) */
    .rse-df-opt-list {
        display: flex;
        flex-direction: column;
        gap: 0.625rem;
        width: 100%;
        min-width: 0;
    }

    .rse-df-opt-rows {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
        width: 100%;
    }

    .rse-df-opt-row {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.5rem;
        border: 1px solid var(--rse-slate-border, #cbd5e1);
        border-radius: 0.5rem;
        background-color: var(--rse-slate-muted, #f8fafc);
        min-width: 0;
    }

    .dark .rse-df-opt-row {
        border-color: var(--rse-slate-border, #1e2a3f);
        background-color: var(--rse-slate-muted, #0e1626);
    }

    .rse-df-opt-index {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 1.75rem;
        height: 1.75rem;
        padding: 0 0.375rem;
        border-radius: 0.375rem;
        background-color: var(--rse-brand-badge-bg, #ccfbf1);
        color: var(--rse-brand-badge-text, #0f766e);
        font-size: 0.75rem;
        font-weight: 700;
        flex-shrink: 0;
    }

    .rse-df-opt-inputs {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 0.5rem;
        flex: 1 1 auto;
        min-width: 0;
    }

    .rse-df-opt-inputs.has-score {
        grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
    }

    .rse-df-opt-input-wrap,
    .rse-df-opt-score-wrap {
        min-width: 0;
    }

    .rse-df-opt-input {
        width: 100%;
        min-height: 44px;
        padding: 0.5rem 0.75rem;
        border: 1px solid var(--rse-slate-border-strong, #64748b);
        border-radius: 0.5rem;
        background-color: var(--rse-slate-surface, #ffffff);
        color: var(--rse-slate-text, #0f172a);
        font-size: 0.875rem;
        line-height: 1.35;
        transition: border-color 120ms ease, box-shadow 120ms ease;
    }

    .rse-df-opt-input::placeholder {
        color: var(--rse-slate-text-secondary, #475569);
        opacity: 0.85;
    }

    .rse-df-opt-input:focus-visible {
        outline: 2px solid var(--rse-brand-focus, #14b8a6);
        outline-offset: 1px;
        border-color: var(--rse-brand-focus, #14b8a6);
    }

    .rse-df-opt-actions {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        flex-shrink: 0;
    }

    .rse-df-opt-icon-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 44px;
        min-height: 44px;
        padding: 0;
        border: 1px solid var(--rse-slate-border-strong, #64748b);
        border-radius: 0.5rem;
        background-color: var(--rse-slate-surface, #ffffff);
        color: var(--rse-slate-text, #0f172a);
        cursor: pointer;
        transition: background-color 120ms ease, border-color 120ms ease, color 120ms ease;
    }

    .rse-df-opt-icon-btn:hover:not(:disabled) {
        background-color: var(--rse-brand-soft-bg, #f0fdfa);
        border-color: var(--rse-brand-accent, #0f766e);
        color: var(--rse-brand-700, #115e59);
    }

    .dark .rse-df-opt-icon-btn:hover:not(:disabled) {
        color: var(--rse-brand-300, #5eead4);
    }

    .rse-df-opt-icon-btn.is-danger {
        color: #b91c1c;
    }

    .dark .rse-df-opt-icon-btn.is-danger {
        color: #fca5a5;
    }

    .rse-df-opt-icon-btn.is-danger:hover:not(:disabled) {
        background-color: #fef2f2;
        border-color: #b91c1c;
        color: #991b1b;
    }

    .dark .rse-df-opt-icon-btn.is-danger:hover:not(:disabled) {
        background-color: rgba(185, 28, 28, 0.22);
        border-color: #fca5a5;
        color: #fecaca;
    }

    .rse-df-opt-icon-btn:focus-visible,
    .rse-df-opt-add-btn:focus-visible {
        outline: 2px solid var(--rse-brand-focus, #14b8a6);
        outline-offset: 2px;
    }

    .rse-df-opt-icon-btn:disabled {
        opacity: 0.42;
        cursor: not-allowed;
    }

    .rse-df-opt-footer {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.75rem;
    }

    .rse-df-opt-add-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.375rem;
        min-height: 44px;
        padding: 0.5rem 0.875rem;
        border: 1.5px solid var(--rse-brand-accent, #0f766e);
        border-radius: 10px;
        background-color: var(--rse-brand-soft-bg, #f0fdfa);
        color: var(--rse-brand-badge-text, #0f766e);
        font-size: 0.875rem;
        font-weight: 600;
        cursor: pointer;
        transition: background-color 120ms ease, color 120ms ease;
    }

    .rse-df-opt-add-btn:hover {
        background-color: var(--rse-brand-accent, #0f766e);
        color: var(--rse-brand-accent-text, #ffffff);
    }

    .dark .rse-df-opt-add-btn {
        background-color: var(--rse-brand-badge-bg, #0f3a3a);
        color: var(--rse-brand-badge-text, #5eead4);
    }

    .rse-df-opt-hint,
    .rse-df-opt-empty {
        font-size: 0.8125rem;
        color: var(--rse-slate-text-secondary, #475569);
        margin: 0;
    }

    .rse-df-lazy-shell {
        padding: 1rem 1.25rem;
        border: 1px dashed var(--rse-slate-border-strong, #64748b);
        border-radius: 0.625rem;
        background-color: var(--rse-slate-muted, #f8fafc);
        color: var(--rse-slate-text-secondary, #475569);
        font-size: 0.875rem;
    }

    @media (max-width: 639px) {
        .rse-df-sections-repeater > .fi-fo-repeater-items > .fi-fo-repeater-item > .fi-fo-repeater-item-content,
        .rse-df-fields-repeater > .fi-fo-repeater-items > .fi-fo-repeater-item > .fi-fo-repeater-item-content {
            padding: 0.75rem;
        }

        .rse-df-opt-row {
            flex-wrap: wrap;
            align-items: stretch;
        }

        .rse-df-opt-inputs,
        .rse-df-opt-inputs.has-score {
            grid-template-columns: minmax(0, 1fr);
            flex: 1 1 calc(100% - 2.5rem);
        }

        .rse-df-opt-actions {
            width: 100%;
            justify-content: flex-end;
            padding-top: 0.25rem;
        }

        .rse-df-opt-add-btn {
            width: 100%;
        }
    }
</style>

<script data-rse-dynamic-form-builder-script>
    (function () {
        const slugifyKey = (text, maxLen = 60) => {
            const clean = String(text || '')
                .normalize('NFKD')
                .replace(/[\u0300-\u036f]/g, '')
                .toLowerCase()
                .replace(/[^a-z0-9]+/g, '_')
                .replace(/^_+|_+$/g, '');

            return clean.slice(0, maxLen);
        };

        const deduplicateKey = (baseKey, existingKeys) => {
            const used = new Set(existingKeys.map((k) => String(k || '').toLowerCase()).filter(Boolean));
            const base = String(baseKey || '').slice(0, 80);
            if (!used.has(base)) {
                return base;
            }

            let counter = 2;
            while (counter < 1000) {
                const suffix = '_' + counter;
                const candidate = base.slice(0, 80 - suffix.length) + suffix;
                if (!used.has(candidate)) {
                    return candidate;
                }
                counter++;
            }

            return base.slice(0, 74) + '_' + Math.random().toString(36).slice(2, 7);
        };

        const randomAutoKey = (prefix) => prefix + '_auto_' + Math.random().toString(36).slice(2, 7);

        const pushHiddenValueToLivewire = (hiddenInput, value) => {
            hiddenInput.value = value;
            hiddenInput.dispatchEvent(new Event('input', { bubbles: true }));
        };

        window.rseDfSyncSectionHeader = (el, fallback) => {
            const item = el?.closest('.fi-fo-repeater-item');
            const heading = item?.querySelector(':scope > .fi-fo-repeater-item-header .fi-fo-repeater-item-header-label');
            if (!heading) {
                return;
            }
            const list = item.parentElement;
            const idx = list
                ? Array.from(list.children).filter((c) => c.classList.contains('fi-fo-repeater-item')).indexOf(item) + 1
                : 0;
            const title = (el.value || '').trim() || fallback;
            heading.textContent = idx > 0 ? title + ' ' + idx : title;
        };

        window.rseDfSyncSectionKey = (el) => {
            const item = el?.closest('.fi-fo-repeater-item');
            const keyInput = item?.querySelector(':scope [data-df-section-key]');
            if (!keyInput) {
                return;
            }
            const currentKey = (keyInput.value || '').trim();
            if (currentKey !== '' && !currentKey.startsWith('sec_auto_')) {
                return;
            }
            const slug = slugifyKey(el.value, 60);
            if (!slug) {
                return;
            }
            const root = el.closest('.rse-df-sections-repeater') || document;
            const siblings = Array.from(root.querySelectorAll('[data-df-section-key]'))
                .filter((node) => node !== keyInput)
                .map((node) => node.value);
            pushHiddenValueToLivewire(keyInput, deduplicateKey(slug, siblings));
        };

        window.rseDfSyncFieldHeader = (el, fallback) => {
            const item = el?.closest('.fi-fo-repeater-item');
            const heading = item?.querySelector(':scope > .fi-fo-repeater-item-header .fi-fo-repeater-item-header-label');
            if (!heading) {
                return;
            }
            const list = item.parentElement;
            const idx = list
                ? Array.from(list.children).filter((c) => c.classList.contains('fi-fo-repeater-item')).indexOf(item) + 1
                : 0;
            const labelInput = item.querySelector('[data-df-field-label]');
            const typeSelect = item.querySelector('[data-df-field-type]');
            const label = (labelInput?.value || '').trim() || fallback;
            const typeText = typeSelect?.selectedOptions?.[0]?.text?.trim() || '';
            const base = typeText ? label + ' (' + typeText + ')' : label;
            heading.textContent = idx > 0 ? base + ' ' + idx : base;
        };

        window.rseDfSyncFieldKey = (el) => {
            const item = el?.closest('.fi-fo-repeater-item');
            const keyInput = item?.querySelector(':scope [data-df-field-key]');
            if (!keyInput) {
                return;
            }
            const currentKey = (keyInput.value || '').trim();
            if (currentKey !== '' && !currentKey.startsWith('fld_auto_')) {
                return;
            }
            const slug = slugifyKey(el.value, 60);
            if (!slug) {
                return;
            }
            const root = el.closest('.rse-df-sections-repeater') || document;
            const siblings = Array.from(root.querySelectorAll('[data-df-field-key]'))
                .filter((node) => node !== keyInput)
                .map((node) => node.value);
            pushHiddenValueToLivewire(keyInput, deduplicateKey(slug, siblings));
        };

        let uidSeed = 1;

        const registerAlpineComponent = () => {
            if (!window.Alpine || window.__rseOptionListRegistered) {
                return;
            }
            window.__rseOptionListRegistered = true;

            window.Alpine.data('rseOptionListEditor', (config) => ({
                state: config.state,
                keyPrefix: config.keyPrefix || 'opt',
                withScore: Boolean(config.withScore),
                minItems: Math.max(1, Number(config.minItems || 1)),
                defaultItems: Math.max(1, Number(config.defaultItems || 2)),
                items: [],
                _lastCommittedJson: '',

                init() {
                    this.syncFromState(this.state);
                    this.$watch('state', (value) => {
                        this.syncFromState(value);
                    });
                },

                toRawList(raw) {
                    if (Array.isArray(raw)) {
                        return raw;
                    }
                    if (raw && typeof raw === 'object') {
                        return Object.values(raw);
                    }

                    return [];
                },

                makeEmptyRow() {
                    const row = {
                        _uid: 'r' + (uidSeed++),
                        key: randomAutoKey(this.keyPrefix),
                        label: '',
                    };
                    if (this.withScore) {
                        row.score = '';
                    }

                    return row;
                },

                serializeForState(list) {
                    return list.map((item) => {
                        const out = {};
                        Object.keys(item).forEach((k) => {
                            if (k !== '_uid') {
                                out[k] = item[k];
                            }
                        });
                        out.key = String(item.key || randomAutoKey(this.keyPrefix));
                        out.label = String(item.label ?? '');
                        if (this.withScore) {
                            out.score = item.score === '' || item.score === undefined ? null : item.score;
                        }

                        return out;
                    });
                },

                syncFromState(raw) {
                    const incoming = this.toRawList(raw).filter((entry) => entry && typeof entry === 'object');
                    const normalized = incoming.map((entry) => {
                        const copy = { ...entry };
                        delete copy._uid;
                        copy.key = String(copy.key || randomAutoKey(this.keyPrefix));
                        copy.label = String(copy.label ?? '');
                        if (this.withScore) {
                            copy.score = copy.score === null || copy.score === undefined ? '' : copy.score;
                        }

                        return copy;
                    });

                    const incomingJson = JSON.stringify(this.serializeForState(normalized));
                    if (incomingJson === this._lastCommittedJson && this.items.length > 0) {
                        return;
                    }

                    if (normalized.length === 0) {
                        const starters = [];
                        for (let i = 0; i < this.defaultItems; i++) {
                            starters.push(this.makeEmptyRow());
                        }
                        this.items = starters;
                        this.commit();

                        return;
                    }

                    this.items = normalized.map((entry, idx) => ({
                        ...entry,
                        _uid: this.items[idx]?._uid || ('r' + (uidSeed++)),
                    }));
                    this._lastCommittedJson = incomingJson;
                },

                commit() {
                    const payload = this.serializeForState(this.items);
                    this._lastCommittedJson = JSON.stringify(payload);
                    this.state = payload;
                },

                syncRowKey(idx) {
                    const row = this.items[idx];
                    if (!row) {
                        return;
                    }
                    const currentKey = String(row.key || '').trim();
                    const autoPrefix = this.keyPrefix + '_auto_';
                    if (currentKey !== '' && !currentKey.startsWith(autoPrefix)) {
                        return;
                    }
                    const slug = slugifyKey(row.label, 60);
                    if (!slug) {
                        return;
                    }
                    const siblings = this.items
                        .filter((_, i) => i !== idx)
                        .map((item) => item.key);
                    row.key = deduplicateKey(slug, siblings);
                },

                onLabelInput() {
                    this.commit();
                },

                onLabelBlur(idx) {
                    this.syncRowKey(idx);
                    this.commit();
                },

                onScoreInput() {
                    this.commit();
                },

                addItem(triggerEl) {
                    this.items.push(this.makeEmptyRow());
                    this.commit();
                    const nextIdx = this.items.length - 1;
                    this.focusRow(triggerEl, nextIdx);
                },

                addAfter(idx, triggerEl) {
                    this.syncRowKey(idx);
                    this.items.splice(idx + 1, 0, this.makeEmptyRow());
                    this.commit();
                    this.focusRow(triggerEl, idx + 1);
                },

                focusRow(originEl, targetIdx) {
                    this.$nextTick(() => {
                        const root = originEl?.closest('[data-rse-option-list-editor]');
                        const input = root?.querySelector('[data-rse-opt-label-input="' + targetIdx + '"]');
                        input?.focus();
                    });
                },

                moveUp(idx) {
                    if (idx <= 0) {
                        return;
                    }
                    const moved = this.items.splice(idx, 1)[0];
                    this.items.splice(idx - 1, 0, moved);
                    this.commit();
                },

                moveDown(idx) {
                    if (idx < 0 || idx >= this.items.length - 1) {
                        return;
                    }
                    const moved = this.items.splice(idx, 1)[0];
                    this.items.splice(idx + 1, 0, moved);
                    this.commit();
                },

                removeItem(idx) {
                    if (this.items.length <= this.minItems) {
                        return;
                    }
                    this.items.splice(idx, 1);
                    this.commit();
                },
            }));
        };

        document.addEventListener('alpine:init', registerAlpineComponent);
        registerAlpineComponent();
    })();
</script>
