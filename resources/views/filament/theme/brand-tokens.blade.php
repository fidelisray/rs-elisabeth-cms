<style data-rse-brand-tokens>
    :root {
        /* Clinical Teal (Primary) */
        --rse-brand-50: #f0fdfa;
        --rse-brand-100: #ccfbf1;
        --rse-brand-200: #99f6e4;
        --rse-brand-300: #5eead4;
        --rse-brand-400: #2dd4bf;
        --rse-brand-500: #14b8a6;
        --rse-brand-600: #0f766e;
        --rse-brand-700: #115e59;
        --rse-brand-800: #134e4a;
        --rse-brand-900: #0f3a3a;
        --rse-brand-950: #05201c;

        /* Clinical Emerald (Success) */
        --rse-secondary-50: #ecfdf5;
        --rse-secondary-100: #d1fae5;
        --rse-secondary-200: #a7f3d0;
        --rse-secondary-300: #6ee7b7;
        --rse-secondary-400: #34d399;
        --rse-secondary-500: #159e74;
        --rse-secondary-600: #0f7a59;
        --rse-secondary-800: #094d38;
        --rse-secondary-950: #052e21;

        /* Interactive & Semantic Surfaces (Light) */
        --rse-page-bg: #f8fafc;
        --rse-sidebar-bg: #ffffff;
        --rse-sidebar-active-bg: #ccfbf1;
        --rse-sidebar-active-text: #0f766e;
        --rse-input-border: #94a3b8;

        --rse-brand-accent: #0f766e;
        --rse-brand-accent-hover: #115e59;
        --rse-brand-accent-text: #ffffff;
        --rse-brand-link: #1d4ed8;
        --rse-brand-link-teal: #0f766e;
        --rse-brand-focus: #0f766e;
        --rse-brand-soft-bg: #f0fdfa;
        --rse-brand-badge-bg: #ccfbf1;
        --rse-brand-badge-text: #0f766e;
        --rse-brand-secondary: #0f7a59;

        /* Semantic Callout / Status Tokens (Light) */
        --rse-warning-text: #92400e;
        --rse-warning-bg: #fffbeb;
        --rse-warning-border: #f59e0b;
        --rse-info-text: #1d4ed8;
        --rse-info-bg: #eff6ff;
        --rse-info-border: #3b82f6;
        --rse-success-text: #065f46;
        --rse-success-bg: #ecfdf5;
        --rse-success-border: #10b981;
        --rse-danger-text: #9f1239;
        --rse-danger-bg: #fff1f2;
        --rse-danger-border: #f43f5e;

        /* Neutrals (Light) */
        --rse-slate-surface: #ffffff;
        --rse-slate-muted: #f8fafc;
        --rse-slate-border: #cbd5e1;
        --rse-slate-border-strong: #64748b;
        --rse-slate-divider: #e2e8f0;
        --rse-slate-text: #0f172a;
        --rse-slate-text-secondary: #475569;
        --rse-slate-text-muted: #64748b;
        --rse-slate-track: #e2e8f0;
    }

    .dark {
        /* Interactive & Semantic Surfaces (Dark Default) */
        --rse-page-bg: #0a101c;
        --rse-sidebar-bg: #0e1626;
        --rse-sidebar-active-bg: #0f3a3a;
        --rse-sidebar-active-text: #5eead4;
        --rse-input-border: #26344d;

        --rse-brand-accent: #14b8a6;
        --rse-brand-accent-hover: #2dd4bf;
        --rse-brand-accent-text: #05201c;
        --rse-brand-link: #7db7ff;
        --rse-brand-link-teal: #5eead4;
        --rse-brand-focus: #14b8a6;
        --rse-brand-soft-bg: rgba(20, 184, 166, 0.14);
        --rse-brand-badge-bg: #0f3a3a;
        --rse-brand-badge-text: #5eead4;
        --rse-brand-secondary: #34d399;

        /* Semantic Callout / Status Tokens (Dark) */
        --rse-warning-text: #fbbf24;
        --rse-warning-bg: #171409;
        --rse-warning-border: #4a3512;
        --rse-info-text: #7db7ff;
        --rse-info-bg: #0d172a;
        --rse-info-border: #1d3b6b;
        --rse-success-text: #34d399;
        --rse-success-bg: #0b1a1b;
        --rse-success-border: #14504b;
        --rse-danger-text: #fb7185;
        --rse-danger-bg: #200d14;
        --rse-danger-border: #5c1d2e;

        /* Neutrals (Dark) */
        --rse-slate-surface: #0f1829;
        --rse-slate-muted: #0e1626;
        --rse-slate-border: #1e2a3f;
        --rse-slate-border-strong: #26344d;
        --rse-slate-divider: #1e2a3f;
        --rse-slate-text: #e8eef7;
        --rse-slate-text-secondary: #9aa8bd;
        --rse-slate-text-muted: #8494ad;
        --rse-slate-track: #1e2a3f;
    }

    /* Brand Logo Lockup (Sidebar, Topbar, Auth Pages) */
    .rse-brand-lockup {
        display: inline-flex;
        align-items: center;
        gap: 0.625rem;
        max-width: 100%;
    }

    .rse-brand-icon-wrap {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 2.25rem;
        height: 2.25rem;
        flex-shrink: 0;
        border-radius: 10px;
        background-color: var(--rse-brand-soft-bg);
        border: 1px solid var(--rse-slate-border);
        overflow: hidden;
        padding: 3px;
    }

    .rse-brand-icon {
        width: 100%;
        height: 100%;
        object-fit: contain;
        border-radius: 7px;
    }

    .rse-brand-text {
        display: flex;
        flex-direction: column;
        line-height: 1.15;
        text-align: left;
    }

    .rse-brand-title {
        font-size: 0.9375rem;
        font-weight: 700;
        letter-spacing: -0.01em;
        color: var(--rse-slate-text);
        white-space: nowrap;
    }

    .rse-brand-subtitle {
        font-size: 0.625rem;
        font-weight: 700;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: var(--rse-slate-text-secondary);
        white-space: nowrap;
        margin-top: 2px;
    }

    /* Segmented Language Switcher (ID | EN) */
    .rse-locale-switcher {
        display: inline-flex;
        align-items: center;
        gap: 2px;
        padding: 3px;
        border-radius: 10px;
        background-color: var(--rse-slate-muted);
        border: 1px solid var(--rse-input-border);
        flex-shrink: 0;
    }

    .rse-locale-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 2.25rem;
        height: 2rem;
        padding: 0 0.5rem;
        border: 0;
        border-radius: 7px;
        background: transparent;
        color: var(--rse-slate-text-secondary);
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.03em;
        line-height: 1;
        cursor: pointer;
        transition: background-color 150ms ease, color 150ms ease;
    }

    .rse-locale-btn:hover:not(.is-active) {
        background-color: var(--rse-brand-soft-bg);
        color: var(--rse-slate-text);
    }

    .rse-locale-btn:focus-visible {
        outline: 2px solid var(--rse-brand-focus);
        outline-offset: 2px;
    }

    .rse-locale-btn.is-active {
        background-color: var(--rse-brand-accent);
        color: var(--rse-brand-accent-text);
    }

    @media (max-width: 1023px) {
        .rse-locale-btn {
            min-width: 44px;
            min-height: 44px;
            height: 44px;
        }
    }

    .rse-login-help-note {
        margin-top: 1.25rem;
        text-align: center;
        font-size: 0.8125rem;
        line-height: 1.4;
        color: var(--rse-slate-text-secondary);
    }

    /* WCAG AA contrast for Filament table and infolist empty placeholders */
    .fi-ta-placeholder,
    .dark .fi-ta-placeholder,
    .fi-in-placeholder,
    .dark .fi-in-placeholder {
        color: var(--rse-slate-text-secondary);
    }

    /* Keep FieldInfoHint tight next to field label while preserving right-aligned counters (0/5000). */
    .fi-fo-field-label-ctn:has([data-rse-field-hint='1']) {
        align-items: center;
        gap: 6px;
    }

    .fi-fo-field-label-ctn:has([data-rse-field-hint='1']) > .fi-fo-field-label {
        min-width: 0;
    }

    .fi-fo-field-label-ctn > .fi-sc:has([data-rse-field-hint='1']) {
        flex: 0 0 auto;
        justify-content: flex-start;
    }

    /* Accessible on-demand field info hint (keyboard, responsive 28px desktop / 44px touch, smart fixed popover) */
    .rse-field-hint {
        position: relative;
        display: inline-flex;
        align-items: center;
        flex-shrink: 0;
        vertical-align: middle;
    }

    .rse-field-hint-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 28px;
        min-height: 28px;
        margin: -3px -2px;
        padding: 0;
        border: 0;
        border-radius: 9999px;
        background: transparent;
        color: var(--rse-brand-600);
        cursor: pointer;
    }

    @media (max-width: 1023px), (pointer: coarse) {
        .rse-field-hint-btn {
            min-width: 44px;
            min-height: 44px;
            margin: -11px -10px;
        }
    }

    .dark .rse-field-hint-btn {
        color: var(--rse-brand-300);
    }

    .rse-field-hint-circle {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 20px;
        height: 20px;
        border-radius: 9999px;
        border: 1px solid var(--rse-input-border);
        background-color: var(--rse-slate-surface);
        transition: background-color 120ms ease, border-color 120ms ease, color 120ms ease;
    }

    .rse-field-hint-btn:hover .rse-field-hint-circle {
        background-color: var(--rse-brand-soft-bg);
        border-color: var(--rse-brand-accent);
    }

    .rse-field-hint-btn:active .rse-field-hint-circle {
        background-color: var(--rse-brand-badge-bg);
        border-color: var(--rse-brand-accent);
    }

    .rse-field-hint-btn:focus-visible {
        outline: none;
    }

    .rse-field-hint-btn:focus-visible .rse-field-hint-circle {
        outline: 2px solid var(--rse-brand-focus);
        outline-offset: 2px;
        border-color: var(--rse-brand-focus);
    }

    .rse-field-hint-popover {
        position: fixed;
        z-index: 60;
        width: min(19rem, calc(100vw - 1.5rem));
        max-width: calc(100vw - 1.5rem);
        padding: 0.625rem 0.75rem;
        border: 1px solid var(--rse-brand-600);
        border-radius: 0.625rem;
        background-color: var(--rse-slate-surface);
        color: var(--rse-slate-text);
        font-size: 0.8125rem;
        font-weight: 400;
        line-height: 1.45;
        text-align: left;
        white-space: normal;
        box-shadow: 0 10px 24px rgba(10, 16, 28, 0.16);
    }

    /* Invisible hover bridge so moving mouse between icon and popover never drops out */
    .rse-field-hint-popover::before {
        content: '';
        position: absolute;
        left: 0;
        right: 0;
        height: 14px;
    }

    .rse-field-hint-popover.is-top::before {
        bottom: -14px;
    }

    .rse-field-hint-popover.is-bottom::before {
        top: -14px;
    }

    /* Directional caret pointing directly at the center of the (i) circle */
    .rse-field-hint-popover::after {
        content: '';
        position: absolute;
        left: var(--rse-hint-arrow-left, 50%);
        width: 10px;
        height: 10px;
        margin-left: -5px;
        background-color: var(--rse-slate-surface);
        transform: rotate(45deg);
        pointer-events: none;
    }

    .rse-field-hint-popover.is-top::after {
        bottom: -6px;
        border-right: 1px solid var(--rse-brand-600);
        border-bottom: 1px solid var(--rse-brand-600);
    }

    .rse-field-hint-popover.is-bottom::after {
        top: -6px;
        border-left: 1px solid var(--rse-brand-600);
        border-top: 1px solid var(--rse-brand-600);
    }

    .dark .rse-field-hint-popover {
        border-color: var(--rse-brand-500);
        box-shadow: 0 12px 28px rgba(0, 0, 0, 0.5);
    }

    .dark .rse-field-hint-popover.is-top::after {
        border-right-color: var(--rse-brand-500);
        border-bottom-color: var(--rse-brand-500);
    }

    .dark .rse-field-hint-popover.is-bottom::after {
        border-left-color: var(--rse-brand-500);
        border-top-color: var(--rse-brand-500);
    }

    @media (prefers-reduced-motion: reduce) {
        .rse-field-hint-circle,
        .rse-locale-btn {
            transition: none;
        }
    }

    @media (max-width: 639px) {
        .rse-field-hint-popover {
            width: min(17.5rem, calc(100vw - 1.5rem));
        }
    }
</style>
