<?php

namespace App\Support;

use App\Jobs\SendCacheInvalidationWebhookJob;
use App\Services\DashboardKpiService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Satu pintu untuk menghapus cache API dan memberi tahu Web Frontend.
 *
 * Diperlukan di tempat yang mengubah data tanpa memicu event model, misalnya
 * drag-and-drop urutan (reorderTable memakai query massal). Tanpa ini, urutan
 * baru baru tampil di web setelah TTL cache habis (hingga 6 jam).
 */
class ApiCacheInvalidator
{
    /**
     * Peta modul (nama modul webhook) ke prefix cache API.
     * Semua key data memiliki locale. Modul berpaginasi memakai satu versi bersama
     * agar seluruh bahasa/halaman lama dapat diinvalidasi tanpa memindai cache.
     *
     * @var array<string, string>
     */
    private const KEYS = [
        'news' => 'rs_web_cms_api_news',
        'articles' => 'rs_web_cms_api_articles',
        'promotions' => 'rs_web_cms_api_promotions',
        'banner_promotions' => 'rs_web_cms_api_banner_promotions',
        'facilities' => 'rs_web_cms_api_facility_services',
        'room_facilities' => 'rs_web_cms_api_room_facilities',
        'doctors' => 'rs_web_cms_api_doctors',
        'poli_references' => 'rs_web_cms_api_poli_references',
        'online_libraries' => 'rs_web_cms_api_online_libraries',
        'dynamic_forms' => 'rs_web_cms_api_dynamic_forms',
        'site_themes' => 'rs_web_cms_api_site_themes',
        'lead_topics' => 'rs_web_cms_api_lead_topics',
        'questionnaires' => 'rs_web_cms_api_questionnaires',
    ];

    private const PAGINATED_MODULES = ['news', 'articles', 'promotions', 'online_libraries'];

    /**
     * Daftar seluruh nama modul webhook/cache yang dikenali sistem.
     *
     * @return list<string>
     */
    public static function modules(): array
    {
        return array_keys(self::KEYS);
    }

    /**
     * Hapus cache API lokal untuk seluruh modul tanpa mendispatch webhook per modul
     * (dipakai saat operator menjalankan invalidasi manual mode 'all').
     */
    public static function forgetAllModules(): void
    {
        foreach (self::modules() as $module) {
            self::forgetForModule($module);
        }
    }

    public static function keyForModule(string $module, ?string $locale = null): string
    {
        return self::baseKey($module).'_'.TranslatedContentOrder::locale($locale ?? app()->getLocale());
    }

    public static function doctorListKey(?string $locale, ?string $specialty = null): string
    {
        $version = Cache::rememberForever(self::baseKey('doctors').'_version', fn (): string => (string) Str::uuid());

        return self::keyForModule('doctors', $locale).'_v'.$version.'_'.hash('sha256', $specialty ?? '');
    }

    public static function poliReferenceListKey(bool $activeOnly = false): string
    {
        $version = Cache::rememberForever(self::baseKey('poli_references').'_version', fn (): string => (string) Str::uuid());

        return self::baseKey('poli_references').'_v'.$version.'_'.($activeOnly ? 'active' : 'all');
    }

    public static function dynamicFormListKey(?string $locale = null, ?string $mode = null, bool $includeUnlisted = false): string
    {
        $version = Cache::rememberForever(self::baseKey('dynamic_forms').'_version', fn (): string => (string) Str::uuid());
        $langSegment = in_array($locale, ['id', 'en'], true) ? $locale : 'all';
        $visibilitySegment = $includeUnlisted ? 'all_vis' : 'listed';

        return self::baseKey('dynamic_forms').'_'.$langSegment.'_v'.$version.'_'.($mode ?? 'all').'_'.$visibilitySegment;
    }

    public static function dynamicFormDetailKey(string $token): string
    {
        $version = Cache::rememberForever(self::baseKey('dynamic_forms').'_version', fn (): string => (string) Str::uuid());

        return self::baseKey('dynamic_forms').'_detail_v'.$version.'_'.hash('sha256', $token);
    }

    public static function pageKeyForModule(string $module, int $page, ?string $locale = null, ?string $date = null): string
    {
        if (! in_array($module, self::PAGINATED_MODULES, true) || $page < 1) {
            throw new InvalidArgumentException('Invalid paginated cache key.');
        }

        if ($module === 'promotions' && (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date))) {
            throw new InvalidArgumentException('Promotion cache keys require the application date.');
        }

        $version = Cache::rememberForever(self::baseKey($module).'_version', fn (): string => (string) Str::uuid());

        return self::keyForModule($module, $locale).'_v'.$version
            .($module === 'promotions' ? '_'.$date : '').'_page_'.$page;
    }

    /**
     * Model events use this without dispatching a second webhook alongside the observer.
     */
    public static function forgetForModule(string $module): void
    {
        self::invalidate($module);

        // A concurrent reader can repopulate the old committed snapshot during a write.
        if (DB::transactionLevel() > 0) {
            DB::afterCommit(fn () => self::invalidate($module));
        }
    }

    private static function invalidate(string $module): void
    {
        DashboardKpiService::invalidateCache();

        // Also expire the pre-locale key during the transition from older application versions.
        Cache::forget(self::baseKey($module));

        if ($module === 'doctors' || $module === 'poli_references' || $module === 'dynamic_forms' || in_array($module, self::PAGINATED_MODULES, true)) {
            // UUID avoids retaining a generation when two mutations happen in one second.
            Cache::forever(self::baseKey($module).'_version', (string) Str::uuid());

            return;
        }

        foreach (config('app.supported_locales', ['id', 'en']) as $locale) {
            Cache::forget(self::keyForModule($module, $locale));
        }
    }

    private static function baseKey(string $module): string
    {
        return self::KEYS[$module] ?? throw new InvalidArgumentException("Modul cache API tidak dikenal: {$module}");
    }

    /**
     * Hapus cache API modul tersebut dan kirim webhook ke Web Frontend.
     *
     * @throws InvalidArgumentException bila modul tidak dikenal, agar kesalahan
     *                                  penamaan tidak berujung pada invalidasi yang diam-diam tidak terjadi.
     */
    public static function forModule(string $module): void
    {
        self::forgetForModule($module);

        SendCacheInvalidationWebhookJob::dispatch($module, 'content.updated')->afterCommit();
    }
}
