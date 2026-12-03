<?php

declare(strict_types=1);

namespace App\Filament\Resources\SiteThemes\Pages;

use App\Filament\Resources\SiteThemes\SiteThemeResource;
use App\Models\SiteTheme;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ListSiteThemes extends ListRecords
{
    protected static string $resource = SiteThemeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resetToDefault')
                ->label(__('Kembali ke Tema Default'))
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('danger')
                ->outlined()
                ->visible(fn (): bool => $this->canResetToDefault() && SiteTheme::query()->currentlyActive()->exists())
                ->authorize(fn (): bool => $this->canResetToDefault())
                ->requiresConfirmation()
                ->modalHeading(__('Kembalikan Website ke Tema Default?'))
                ->modalDescription(__('Tindakan ini akan segera menonaktifkan tema musiman yang sedang tayang sehingga website publik kembali ke tampilan standar RS Elisabeth. Jadwal kampanye mendatang tetap aman dan tidak terhapus.'))
                ->modalSubmitActionLabel(__('Ya, Kembalikan ke Default'))
                ->action(function (): void {
                    $count = SiteTheme::deactivateCurrentlyActive();

                    if ($count > 0) {
                        Notification::make()
                            ->success()
                            ->title(__('Website dikembalikan ke tema default'))
                            ->body(__(':count kampanye tema aktif telah dinonaktifkan dan cache website publik segera diperbarui.', [
                                'count' => $count,
                            ]))
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->info()
                        ->title(__('Website sudah menggunakan tema default'))
                        ->send();
                }),

            CreateAction::make(),
        ];
    }

    private function canResetToDefault(): bool
    {
        $user = Auth::user();

        return $user !== null && ($user->isSuperAdmin() || $user->can('Update:SiteTheme'));
    }
}
