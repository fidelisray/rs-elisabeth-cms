@php
    $popoverId = $ssrId ?? ('rse-field-hint-'.substr(md5($label.'|'.$text), 0, 8).'-'.substr(uniqid('', true), -4));
    $ariaLabel = __('Info: :label', ['label' => $label]);
@endphp
<span
    class="rse-field-hint"
    data-rse-field-hint="1"
    data-rse-hide-delay="3000"
    x-id="['rse-field-hint']"
    x-data="{
        open: false,
        placement: 'top',
        popoverStyle: 'visibility:hidden;top:-9999px;left:-9999px;',
        closeTimer: null,
        lastPointerType: '',
        hintId() {
            return this.$id('rse-field-hint');
        },
        clearTimer() {
            if (this.closeTimer !== null) {
                clearTimeout(this.closeTimer);
                this.closeTimer = null;
            }
        },
        positionPopover() {
            const anchor = this.$refs.circle || this.$refs.trigger;
            const popover = this.$refs.popover;
            if (!anchor || !popover) {
                return;
            }

            const viewportW = document.documentElement.clientWidth || window.innerWidth;
            const viewportH = window.innerHeight;
            const rect = anchor.getBoundingClientRect();

            if (rect.width === 0 && rect.height === 0) {
                this.hideNow();
                return;
            }

            if (rect.bottom < 0 || rect.top > viewportH) {
                this.hideNow();
                return;
            }

            const popRect = popover.getBoundingClientRect();
            const popW = popRect.width || Math.min(304, viewportW - 24);
            const popH = popRect.height || 64;
            const gap = 10;

            let minTop = 12;
            const topbar = document.querySelector('.fi-topbar');
            if (topbar) {
                const tb = topbar.getBoundingClientRect();
                if (tb.height > 0 && tb.bottom > 0 && tb.top <= 4) {
                    minTop = Math.max(12, tb.bottom + 8);
                }
            }

            let minLeft = 12;
            if (viewportW >= 1024) {
                const sidebar = document.querySelector('.fi-sidebar');
                if (sidebar) {
                    const sb = sidebar.getBoundingClientRect();
                    const cs = getComputedStyle(sidebar);
                    if (cs.display !== 'none' && cs.visibility !== 'hidden' && sb.width > 0 && sb.right > 0 && sb.right < viewportW * 0.5) {
                        minLeft = Math.max(12, sb.right + 12);
                    }
                }
            }

            const topAbove = rect.top - gap - popH;
            const topBelow = rect.bottom + gap;
            let place = 'top';
            let top = topAbove;

            if (topAbove < minTop) {
                if (topBelow + popH <= viewportH - 12 || (viewportH - topBelow) >= (rect.top - minTop)) {
                    place = 'bottom';
                    top = Math.min(topBelow, Math.max(minTop, viewportH - 12 - popH));
                } else {
                    place = 'top';
                    top = Math.max(minTop, topAbove);
                }
            }

            const maxLeft = Math.max(minLeft, viewportW - 12 - popW);
            const anchorCenterX = rect.left + (rect.width / 2);
            let left = anchorCenterX - (popW / 2);
            left = Math.min(Math.max(left, minLeft), maxLeft);

            const arrowLeft = Math.min(Math.max(anchorCenterX - left, 14), Math.max(14, popW - 14));

            this.placement = place;
            this.popoverStyle = `top:${Math.round(top)}px;left:${Math.round(left)}px;--rse-hint-arrow-left:${Math.round(arrowLeft)}px;visibility:visible;`;
        },
        show() {
            this.clearTimer();
            window.dispatchEvent(new CustomEvent('rse-field-hint-open', { detail: this.hintId() }));
            if (!this.open) {
                this.popoverStyle = 'visibility:hidden;top:-9999px;left:-9999px;';
            }
            this.open = true;
            this.$nextTick(() => this.positionPopover());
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
    x-on:rse-field-hint-open.window="if ($event.detail !== hintId()) { hideNow(); }"
    x-on:scroll.window.passive="if (open) { positionPopover(); }"
    x-on:resize.window.passive="if (open) { positionPopover(); }"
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
        x-bind:aria-controls="hintId()"
        aria-label="{{ $ariaLabel }}"
    ><span x-ref="circle" class="rse-field-hint-circle" aria-hidden="true"><svg viewBox="0 0 20 20" fill="currentColor" width="14" height="14" aria-hidden="true"><path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-7-4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a.75.75 0 0 0 0 1.5h.253a.25.25 0 0 1 .244.304l-.459 2.066A1.75 1.75 0 0 0 10.747 15H11a.75.75 0 0 0 0-1.5h-.253a.25.25 0 0 1-.244-.304l.459-2.066A1.75 1.75 0 0 0 9.253 9H9Z" clip-rule="evenodd" /></svg></span></button><span
        id="{{ $popoverId }}"
        x-ref="popover"
        x-bind:id="hintId()"
        role="note"
        class="rse-field-hint-popover"
        x-bind:class="placement === 'bottom' ? 'is-bottom' : 'is-top'"
        x-bind:data-placement="placement"
        x-bind:style="popoverStyle"
        x-on:pointerenter="if ($event.pointerType === 'mouse') { clearTimer(); }"
        x-show="open"
        x-cloak
    >{{ $text }}</span></span>
