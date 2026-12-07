@php
    $homeUrl = filament()->getHomeUrl() ?? url('/admin');
    $currentLabel = __('Dasbor');

    if (! request()->routeIs('filament.admin.pages.dashboard')) {
        foreach (filament()->getNavigation() as $group) {
            foreach ($group->getItems() as $item) {
                if ($item->isActive()) {
                    $currentLabel = (string) $item->getLabel();
                    break 2;
                }
            }
        }
    }
@endphp

<nav
    class="rse-topbar-breadcrumb"
    aria-label="{{ __('Jalur halaman') }}"
    data-rse-topbar-breadcrumb
>
    <a href="{{ $homeUrl }}" class="rse-topbar-breadcrumb-link">
        {{ __('Beranda') }}
    </a>
    <span class="rse-topbar-breadcrumb-sep" aria-hidden="true">/</span>
    <span class="rse-topbar-breadcrumb-current" aria-current="page">
        {{ $currentLabel }}
    </span>
</nav>
