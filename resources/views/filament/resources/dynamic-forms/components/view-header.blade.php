@php
    use App\Enums\DynamicFormMode;
    use App\Enums\DynamicFormStatus;
    use App\Filament\Resources\DynamicForms\Support\DynamicFormPresenter;

    /** @var \App\Models\DynamicForm $record */
    $initials = DynamicFormPresenter::initials($record);
    $status = $record->status instanceof DynamicFormStatus ? $record->status : DynamicFormStatus::tryFrom((string) $record->status);
    $mode = $record->mode instanceof DynamicFormMode ? $record->mode : DynamicFormMode::tryFrom((string) $record->mode);
    $statusColor = DynamicFormPresenter::statusColor($status);
    $modeColor = DynamicFormPresenter::modeColor($mode);
    $relativePath = DynamicFormPresenter::relativePath($record);
    $copyableUrl = DynamicFormPresenter::copyableUrl($record);
    $isListed = (bool) $record->is_public_listed;
@endphp

<header class="rse-lead-header" data-rse-dynamic-form-header>
    @if (! empty($breadcrumbs))
        <div class="rse-lead-breadcrumbs">
            <x-filament::breadcrumbs :breadcrumbs="$breadcrumbs" />
        </div>
    @endif

    <div class="rse-lead-hero">
        <div class="rse-lead-hero-identity">
            <div class="rse-lead-avatar" aria-hidden="true">
                {{ $initials }}
            </div>

            <div class="rse-lead-hero-copy">
                <h1 class="rse-lead-hero-title">{{ $record->title }}</h1>

                <div class="rse-lead-hero-meta">
                    <span class="rse-dfv-url-chip">
                        <span class="rse-lead-code-chip" data-rse-dynamic-form-path>{{ $relativePath }}</span>
                        <button
                            type="button"
                            class="rse-dfv-copy-inline"
                            data-copy-value="{{ $copyableUrl }}"
                            data-copy-message="{{ __('Tautan formulir disalin') }}"
                            aria-label="{{ __('Salin tautan formulir') }}"
                            onclick="window.rseCopyToClipboard(this.dataset.copyValue, this.dataset.copyMessage)"
                        >
                            {{ __('Salin') }}
                        </button>
                    </span>

                    @if ($status !== null)
                        <span class="rse-lead-status-chip rse-lead-status-chip--{{ $statusColor }}" data-rse-dynamic-form-status>
                            {{ $status->label() }}
                        </span>
                    @endif

                    @if ($mode !== null)
                        <span class="rse-lead-status-chip rse-lead-status-chip--{{ $modeColor }}" data-rse-dynamic-form-mode>
                            {{ $mode->label() }}
                        </span>
                    @endif

                    <span class="rse-lead-status-chip rse-lead-status-chip--{{ $isListed ? 'success' : 'gray' }}">
                        {{ $isListed ? __('Katalog Publik') : __('Link / QR Saja') }}
                    </span>
                </div>
            </div>
        </div>

        @if (! empty($actions))
            <div class="rse-lead-hero-actions">
                <x-filament::actions :actions="$actions" />
            </div>
        @endif
    </div>
</header>

@include('filament.components.copy-to-clipboard-script')
