@php
    $popoverId = 'rse-field-hint-'.substr(md5($label.'|'.$text), 0, 10);
    $ariaLabel = __('Info: :label', ['label' => $label]);
@endphp
<span
    class="rse-field-hint"
    data-rse-field-hint="1"
    data-rse-hide-delay="3000"
    x-data="{
        id: '{{ $popoverId }}',
        open: false,
        alignStart: false,
        closeTimer: null,
        lastPointerType: '',
        clearTimer() {
            if (this.closeTimer !== null) {
                clearTimeout(this.closeTimer);
                this.closeTimer = null;
            }
        },
        show() {
            this.clearTimer();
            window.dispatchEvent(new CustomEvent('rse-field-hint-open', { detail: this.id }));
            if (this.$refs.trigger) {
                this.alignStart = this.$refs.trigger.getBoundingClientRect().left < 280;
            }
            this.open = true;
        },
        hideNow() {
            this.clearTimer();
            this.open = false;
        },
        scheduleHide() {
            this.clearTimer();
            this.closeTimer = setTimeout(() => {
                this.open = false;
                this.closeTimer = null;
            }, 3000);
        },
        handleClick(event) {
            if (event.detail > 0 && this.lastPointerType === 'mouse') {
                this.show();
                return;
            }

            if (this.open) {
                this.hideNow();
            } else {
                this.show();
            }
        }
    }"
    x-on:rse-field-hint-open.window="if ($event.detail !== id) { hideNow(); }"
    x-on:pointerenter="if ($event.pointerType === 'mouse') { show(); }"
    x-on:pointerleave="if ($event.pointerType === 'mouse') { scheduleHide(); }"
    x-on:focusin="if ($event.target && $event.target.matches(':focus-visible')) { show(); }"
    x-on:focusout="if (!$el.contains($event.relatedTarget)) { hideNow(); }"
    x-on:keydown.escape.stop="hideNow()"
    x-on:click.outside="hideNow()"
><button
        type="button"
        x-ref="trigger"
        class="rse-field-hint-btn"
        x-on:pointerdown="lastPointerType = $event.pointerType || ''"
        x-on:click.prevent.stop="handleClick($event)"
        x-bind:aria-expanded="open ? 'true' : 'false'"
        aria-controls="{{ $popoverId }}"
        aria-label="{{ $ariaLabel }}"
    ><span class="rse-field-hint-circle" aria-hidden="true"><svg viewBox="0 0 20 20" fill="currentColor" width="14" height="14" aria-hidden="true"><path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-7-4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a.75.75 0 0 0 0 1.5h.253a.25.25 0 0 1 .244.304l-.459 2.066A1.75 1.75 0 0 0 10.747 15H11a.75.75 0 0 0 0-1.5h-.253a.25.25 0 0 1-.244-.304l.459-2.066A1.75 1.75 0 0 0 9.253 9H9Z" clip-rule="evenodd" /></svg></span></button><span
        id="{{ $popoverId }}"
        role="note"
        class="rse-field-hint-popover"
        x-bind:class="{ 'is-align-start': alignStart }"
        x-show="open"
        x-cloak
    >{{ $text }}</span></span>
