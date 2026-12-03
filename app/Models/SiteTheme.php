<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SiteThemePreset;
use App\Models\Concerns\GuardsHardDelete;
use App\Models\Concerns\TracksAuditUsers;
use App\Observers\WebFrontendWebhookObserver;
use App\Support\ApiCacheInvalidator;
use App\Traits\ConvertsImagesToWebp;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

#[ObservedBy([WebFrontendWebhookObserver::class])]
class SiteTheme extends Model
{
    use ConvertsImagesToWebp;
    use GuardsHardDelete {
        GuardsHardDelete::forceDelete insteadof SoftDeletes;
        GuardsHardDelete::forceDeleteQuietly insteadof SoftDeletes;
    }
    use HasFactory;
    use SoftDeletes;
    use TracksAuditUsers;

    public const LOCALIZED_FIELDS = [
        'greeting_badge',
        'greeting_title',
        'greeting_message',
        'greeting_cta_label',
        'greeting_artwork_alt',
    ];

    protected $fillable = [
        'name',
        'theme_key',
        'campaign_version',
        'is_active',
        'starts_at',
        'ends_at',
        'snow_enabled',
        'ornaments_enabled',
        'greeting_modal_enabled',
        'greeting_badge',
        'greeting_title',
        'greeting_message',
        'greeting_cta_label',
        'greeting_cta_url',
        'greeting_artwork_path',
        'greeting_artwork_alt',
        'greeting_frequency_hours',
        'start_notified_at',
        'end_notified_at',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected $attributes = [
        'is_active' => false,
        'snow_enabled' => true,
        'ornaments_enabled' => true,
        'greeting_modal_enabled' => true,
        'greeting_frequency_hours' => 24,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'snow_enabled' => 'boolean',
            'ornaments_enabled' => 'boolean',
            'greeting_modal_enabled' => 'boolean',
            'greeting_badge' => 'array',
            'greeting_title' => 'array',
            'greeting_message' => 'array',
            'greeting_cta_label' => 'array',
            'greeting_artwork_alt' => 'array',
            'greeting_frequency_hours' => 'integer',
            'start_notified_at' => 'datetime',
            'end_notified_at' => 'datetime',
        ];
    }

    public function getWebhookModuleName(): string
    {
        return 'site_themes';
    }

    /**
     * @return array<int, string>
     */
    protected function getWebpFields(): array
    {
        return ['greeting_artwork_path'];
    }

    public function preset(): ?SiteThemePreset
    {
        return SiteThemePreset::tryFrom((string) $this->theme_key);
    }

    public static function appTimezone(): string
    {
        return (string) config('app.timezone', 'Asia/Jakarta');
    }

    /**
     * Kampanye tema yang sedang aktif dan berada dalam jendela jadwal saat ini.
     *
     * @param  Builder<SiteTheme>  $query
     * @return Builder<SiteTheme>
     */
    public function scopeCurrentlyActive(Builder $query, ?Carbon $now = null): Builder
    {
        $reference = ($now ? $now->copy() : now(self::appTimezone()))->setTimezone(self::appTimezone());

        return $query
            ->where('is_active', true)
            ->where(static fn (Builder $q): Builder => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $reference))
            ->where(static fn (Builder $q): Builder => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $reference));
    }

    /**
     * Cari kampanye aktif lain yang jadwalnya beririsan dengan rentang kandidat.
     */
    public static function findConflictingActiveCampaign(
        ?Carbon $startsAt,
        ?Carbon $endsAt,
        ?int $ignoreId = null
    ): ?self {
        $query = static::query()->where('is_active', true);

        if ($ignoreId !== null) {
            $query->whereKeyNot($ignoreId);
        }

        if ($startsAt !== null) {
            $query->where(static function (Builder $q) use ($startsAt): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $startsAt);
            });
        }

        if ($endsAt !== null) {
            $query->where(static function (Builder $q) use ($endsAt): void {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $endsAt);
            });
        }

        return $query
            ->orderBy('starts_at')
            ->orderBy('id')
            ->first();
    }

    /**
     * Tentukan tema yang sedang tayang saat ini serta timestamp transisi jadwal berikutnya.
     *
     * @return array{theme: ?SiteTheme, next_transition_at: ?Carbon}
     */
    public static function resolveCurrentAndNextTransition(?Carbon $now = null): array
    {
        $timezone = self::appTimezone();
        $reference = ($now ? $now->copy() : now($timezone))->setTimezone($timezone);

        $current = static::query()
            ->currentlyActive($reference)
            ->orderByRaw('CASE WHEN starts_at IS NULL THEN 1 ELSE 0 END ASC')
            ->orderByDesc('starts_at')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();

        $candidates = [];

        if ($current !== null && $current->ends_at !== null) {
            $currentEnds = $current->ends_at->copy()->setTimezone($timezone);
            if ($currentEnds->gt($reference)) {
                $candidates[] = $currentEnds;
            }
        }

        $nextUpcomingStart = static::query()
            ->where('is_active', true)
            ->whereNotNull('starts_at')
            ->where('starts_at', '>', $reference)
            ->where(static fn (Builder $q): Builder => $q->whereNull('ends_at')->orWhereColumn('ends_at', '>=', 'starts_at'))
            ->orderBy('starts_at')
            ->value('starts_at');

        if ($nextUpcomingStart !== null) {
            $upcomingCarbon = Carbon::parse($nextUpcomingStart, $timezone)->setTimezone($timezone);
            if ($upcomingCarbon->gt($reference)) {
                $candidates[] = $upcomingCarbon;
            }
        }

        $nextTransition = null;
        foreach ($candidates as $candidate) {
            if ($nextTransition === null || $candidate->lt($nextTransition)) {
                $nextTransition = $candidate;
            }
        }

        return [
            'theme' => $current,
            'next_transition_at' => $nextTransition,
        ];
    }

    public function publicationState(?Carbon $now = null): string
    {
        if (! (bool) $this->is_active) {
            return 'draft';
        }

        $timezone = self::appTimezone();
        $reference = ($now ? $now->copy() : now($timezone))->setTimezone($timezone);

        if ($this->starts_at !== null && $this->starts_at->copy()->setTimezone($timezone)->gt($reference)) {
            return 'scheduled';
        }

        if ($this->ends_at !== null && $this->ends_at->copy()->setTimezone($timezone)->lt($reference)) {
            return 'ended';
        }

        return 'published';
    }

    /**
     * Menaikkan versi kampanye secara deterministik untuk memicu tampilan ulang modal ucapan di pengunjung.
     */
    public function bumpCampaignVersion(): string
    {
        $previous = trim((string) $this->campaign_version);
        $base = $previous !== ''
            ? $previous
            : ($this->preset()?->defaultCampaignVersion() ?? "{$this->theme_key}-v1");

        if (preg_match('/^(.*?-v)(\d+)$/i', $base, $matches) === 1) {
            $nextNumber = ((int) $matches[2]) + 1;
            $next = $matches[1].$nextNumber;
        } else {
            $next = mb_substr($base, 0, 76).'-v2';
        }

        if (strlen($next) > 80) {
            $suffix = '-v'.((int) ($matches[2] ?? 1) + 1);
            $next = substr($base, 0, max(1, 80 - strlen($suffix))).$suffix;
        }

        DB::transaction(function () use ($previous, $next): void {
            $this->campaign_version = $next;
            $this->save();

            AuditLog::record('site_theme.campaign_version_bumped', $this, [
                'theme_key' => $this->theme_key,
                'previous_version' => $previous,
                'new_version' => $next,
                'source' => 'panel',
            ]);
        });

        return $next;
    }

    /**
     * Kill-switch operasional: menonaktifkan kampanye yang sedang tayang saat ini agar website
     * kembali ke tema standar RS Elisabeth tanpa mengganggu jadwal kampanye masa depan.
     */
    public static function deactivateCurrentlyActive(?Carbon $now = null): int
    {
        $timezone = self::appTimezone();
        $reference = ($now ? $now->copy() : now($timezone))->setTimezone($timezone);

        $deactivatedCount = DB::transaction(function () use ($reference): int {
            $activeRecords = static::query()
                ->currentlyActive($reference)
                ->get();

            if ($activeRecords->isEmpty()) {
                return 0;
            }

            $actor = Auth::user();
            $isUser = $actor instanceof User;
            $ids = [];
            $themeKeys = [];

            foreach ($activeRecords as $record) {
                $record->is_active = false;
                $record->updated_by = $isUser ? $actor->email : 'system';
                $record->updated_by_user_id = $isUser ? $actor->getKey() : null;
                $record->saveQuietly();

                $ids[] = (int) $record->getKey();
                $themeKeys[] = (string) $record->theme_key;
            }

            AuditLog::record('site_theme.reset_to_default', null, [
                'deactivated_count' => count($ids),
                'theme_ids' => $ids,
                'theme_keys' => array_values(array_unique($themeKeys)),
                'source' => 'panel',
            ]);

            return count($ids);
        });

        if ($deactivatedCount > 0) {
            ApiCacheInvalidator::forModule('site_themes');
        }

        return $deactivatedCount;
    }

    /**
     * Format deskripsi ringkas rentang jadwal untuk pesan konflik validasi.
     */
    public function scheduleSummary(): string
    {
        $timezone = self::appTimezone();
        $startLabel = $this->starts_at !== null
            ? $this->starts_at->copy()->setTimezone($timezone)->translatedFormat('d M Y, H:i').' WIB'
            : __('Langsung mulai');
        $endLabel = $this->ends_at !== null
            ? $this->ends_at->copy()->setTimezone($timezone)->translatedFormat('d M Y, H:i').' WIB'
            : __('Tanpa batas akhir');

        return "{$startLabel} s.d. {$endLabel}";
    }

    /**
     * Normalisasi pasangan teks bilingual untuk respons API.
     *
     * @return array{id: ?string, en: ?string}
     */
    public function localizedPair(string $field): array
    {
        $raw = $this->getAttribute($field);

        return self::normalizeLocalizedPairValue($raw);
    }

    /**
     * @return array{id: ?string, en: ?string}
     */
    public static function normalizeLocalizedPairValue(mixed $raw): array
    {
        if (! is_array($raw)) {
            return ['id' => null, 'en' => null];
        }

        $id = is_string($raw['id'] ?? null) ? trim($raw['id']) : '';
        $en = is_string($raw['en'] ?? null) ? trim($raw['en']) : '';

        return [
            'id' => $id !== '' ? $id : null,
            'en' => $en !== '' ? $en : null,
        ];
    }

    public static function isValidCtaUrl(?string $value): bool
    {
        if ($value === null || trim($value) === '') {
            return true;
        }

        $trimmed = trim($value);

        if (str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//')) {
            return true;
        }

        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) && filter_var($trimmed, FILTER_VALIDATE_URL) !== false;
    }

    protected static function booted(): void
    {
        static::saving(function (self $model): void {
            $model->name = trim((string) $model->name);
            $model->theme_key = strtolower(trim((string) $model->theme_key));

            $preset = SiteThemePreset::tryFrom($model->theme_key);
            if ($preset === null || ! $preset->isImplemented()) {
                throw ValidationException::withMessages([
                    'theme_key' => __('Preset tema yang dipilih belum tersedia untuk diaktifkan.'),
                ]);
            }

            $version = trim((string) $model->campaign_version);
            if ($version === '') {
                $version = $preset->defaultCampaignVersion();
            }
            $sanitizedVersion = preg_replace('/[^a-zA-Z0-9._-]/', '-', $version) ?: $preset->defaultCampaignVersion();
            $model->campaign_version = substr($sanitizedVersion, 0, 80);

            $model->greeting_frequency_hours = max(1, min(720, (int) ($model->greeting_frequency_hours ?: 24)));

            $ctaUrl = is_string($model->greeting_cta_url) ? trim($model->greeting_cta_url) : null;
            $model->greeting_cta_url = $ctaUrl !== '' ? $ctaUrl : null;
            if (! self::isValidCtaUrl($model->greeting_cta_url)) {
                throw ValidationException::withMessages([
                    'greeting_cta_url' => __('URL CTA harus berupa path internal (diawali /) atau tautan http/https yang valid.'),
                ]);
            }

            foreach (self::LOCALIZED_FIELDS as $field) {
                $pair = self::normalizeLocalizedPairValue($model->getAttribute($field));
                $model->setAttribute(
                    $field,
                    ($pair['id'] === null && $pair['en'] === null) ? null : $pair
                );
            }

            if ($model->starts_at !== null && $model->ends_at !== null && $model->ends_at->lte($model->starts_at)) {
                throw ValidationException::withMessages([
                    'ends_at' => __('Waktu berakhir harus lebih lambat dari waktu mulai.'),
                ]);
            }

            $now = now(self::appTimezone());
            if ($model->isDirty('starts_at')) {
                if ($model->starts_at === null || $model->starts_at->gt($now)) {
                    $model->start_notified_at = null;
                }
            }
            if ($model->isDirty('ends_at')) {
                if ($model->ends_at === null || $model->ends_at->gt($now)) {
                    $model->end_notified_at = null;
                }
            }

            if ((bool) $model->is_active) {
                $conflict = self::findConflictingActiveCampaign(
                    $model->starts_at,
                    $model->ends_at,
                    $model->exists ? (int) $model->getKey() : null
                );

                if ($conflict !== null) {
                    throw ValidationException::withMessages([
                        'is_active' => __('Jadwal aktif bentrok dengan kampanye ":name" (:schedule). Sesuaikan jadwal atau nonaktifkan salah satu kampanye.', [
                            'name' => $conflict->name,
                            'schedule' => $conflict->scheduleSummary(),
                        ]),
                    ]);
                }
            }
        });

        static::saved(function (): void {
            ApiCacheInvalidator::forgetForModule('site_themes');
        });

        static::deleted(function (): void {
            ApiCacheInvalidator::forgetForModule('site_themes');
        });
    }
}
