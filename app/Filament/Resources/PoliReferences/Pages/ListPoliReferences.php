<?php

declare(strict_types=1);

namespace App\Filament\Resources\PoliReferences\Pages;

use App\Filament\Resources\PoliReferences\PoliReferenceResource;
use App\Models\PoliReference;
use App\Services\PoliReferenceSyncService;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use JsonException;

class ListPoliReferences extends ListRecords
{
    protected static string $resource = PoliReferenceResource::class;

    public static function makeSyncAction(string $name = 'syncPoliReferences'): Action
    {
        return Action::make($name)
            ->label(__('Sinkronisasi Sekarang'))
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('primary')
            ->visible(static fn (): bool => Auth::user()?->can('sync', PoliReference::class) ?? false)
            ->authorize(static fn (): bool => Auth::user()?->can('sync', PoliReference::class) ?? false)
            ->requiresConfirmation()
            ->modalHeading(__('Sinkronisasi Referensi Poli Online'))
            ->modalDescription(__('Sistem akan membaca data terbaru dari tabel sumber RegOnline secara read-only dan memperbarui mirror lokal. Website publik akan diperbarui otomatis bila terdapat perubahan.'))
            ->modalSubmitActionLabel(__('Mulai Sinkronisasi'))
            ->action(static function (PoliReferenceSyncService $syncService): void {
                $result = $syncService->syncFromSqlServer('manual');
                $status = $result['status'] ?? 'failed';

                if ($status === 'success') {
                    Notification::make()
                        ->success()
                        ->title(__('Sinkronisasi referensi poli selesai'))
                        ->body(__(':total poli diproses (:active aktif, :created baru, :updated diubah, :removed dihapus).', [
                            'total' => $result['total'],
                            'active' => $result['active'],
                            'created' => $result['created'],
                            'updated' => $result['updated'],
                            'removed' => $result['removed'],
                        ]))
                        ->send();

                    return;
                }

                if ($status === 'unconfigured' || $status === 'disabled') {
                    Notification::make()
                        ->warning()
                        ->title(__('Sinkronisasi belum dikonfigurasi'))
                        ->body(__('Koneksi sumber RegOnline belum aktif atau belum lengkap. Anda masih dapat memakai tombol Impor Snapshot JSON.'))
                        ->send();

                    return;
                }

                Notification::make()
                    ->danger()
                    ->title(__('Sinkronisasi referensi poli gagal'))
                    ->body(__('Mirror lokal sebelumnya tetap dipertahankan. Ringkasan: :error', [
                        'error' => $result['error_summary'] ?? '-',
                    ]))
                    ->send();
            });
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            static::makeSyncAction(),

            Action::make('importJsonSnapshot')
                ->label(__('Impor Snapshot JSON'))
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->outlined()
                ->visible(static fn (): bool => Auth::user()?->can('sync', PoliReference::class) ?? false)
                ->authorize(static fn (): bool => Auth::user()?->can('sync', PoliReference::class) ?? false)
                ->modalHeading(__('Impor Snapshot JSON Referensi Poli'))
                ->modalDescription(__('Gunakan berkas JSON cadangan (poli_references.json) bila koneksi langsung ke sumber RegOnline sedang terganggu.'))
                ->modalSubmitActionLabel(__('Impor Sekarang'))
                ->schema([
                    FileUpload::make('snapshot_file')
                        ->label(__('Berkas Snapshot JSON'))
                        ->disk('local')
                        ->directory('tmp/poli-reference-imports')
                        ->visibility('private')
                        ->acceptedFileTypes(['application/json', 'text/plain'])
                        ->maxSize(2048)
                        ->required(),
                    Toggle::make('force')
                        ->label(__('Tetap impor walau banyak poli hilang atau nonaktif'))
                        ->helperText(__('Aktifkan hanya bila impor sebelumnya ditolak safety guard dan isi berkas sudah dipastikan benar.'))
                        ->default(false),
                ])
                ->action(static function (array $data, PoliReferenceSyncService $syncService): void {
                    $relativePath = (string) ($data['snapshot_file'] ?? '');
                    $disk = Storage::disk('local');

                    if ($relativePath === '' || ! $disk->exists($relativePath)) {
                        Notification::make()
                            ->danger()
                            ->title(__('Berkas snapshot tidak ditemukan'))
                            ->send();

                        return;
                    }

                    try {
                        $raw = (string) $disk->get($relativePath);
                        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

                        if (! is_array($decoded)) {
                            throw new InvalidArgumentException(__('Format JSON snapshot harus berupa daftar poliklinik atau objek dengan kunci "items".'));
                        }

                        $result = $syncService->importFromJson($decoded, 'manual_json_import', force: (bool) ($data['force'] ?? false));

                        Notification::make()
                            ->success()
                            ->title(__('Impor snapshot referensi poli selesai'))
                            ->body(__(':total poli diproses (:active aktif, :created baru, :updated diubah, :removed dihapus).', [
                                'total' => $result['total'],
                                'active' => $result['active'],
                                'created' => $result['created'],
                                'updated' => $result['updated'],
                                'removed' => $result['removed'],
                            ]))
                            ->send();
                    } catch (JsonException|InvalidArgumentException $e) {
                        Notification::make()
                            ->danger()
                            ->title(__('Impor snapshot JSON gagal'))
                            ->body($e->getMessage())
                            ->send();
                    } finally {
                        $disk->delete($relativePath);
                    }
                }),
        ];
    }
}
