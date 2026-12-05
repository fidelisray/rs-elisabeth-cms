<?php

namespace App\Observers;

use App\Enums\DynamicFormStatus;
use App\Jobs\SendCacheInvalidationWebhookJob;
use App\Models\Article;
use App\Models\AuditLog;
use App\Models\BannerPromotion;
use App\Models\CrmLeadTopic;
use App\Models\DynamicForm;
use App\Models\FacilityService;
use App\Models\News;
use App\Models\Promotion;
use App\Models\RoomFacility;
use App\Models\SiteTheme;
use Illuminate\Database\Eloquent\Model;

class WebFrontendWebhookObserver
{
    private static int $suppressedDepth = 0;

    public static function isSuppressed(): bool
    {
        return self::$suppressedDepth > 0;
    }

    /**
     * Tahan sementara dispatch webhook per-baris untuk operasi sinkronisasi massal
     * tanpa mematikan event Eloquent lain (TracksAuditUsers / AuditLog).
     */
    public static function withoutDispatching(callable $callback): mixed
    {
        self::$suppressedDepth++;

        try {
            return $callback();
        } finally {
            self::$suppressedDepth = max(0, self::$suppressedDepth - 1);
        }
    }

    /**
     * Tentukan nama modul Web Frontend berdasarkan model terkait.
     */
    public function getModule(Model $model): ?string
    {
        if (method_exists($model, 'getWebhookModuleName')) {
            return $model->getWebhookModuleName();
        }

        return match (true) {
            $model instanceof News => 'news',
            $model instanceof Article => 'articles',
            $model instanceof Promotion => 'promotions',
            $model instanceof FacilityService => 'facilities',
            $model instanceof RoomFacility => 'room_facilities',
            $model instanceof BannerPromotion => 'banner_promotions',
            $model instanceof DynamicForm => 'dynamic_forms',
            $model instanceof SiteTheme => 'site_themes',
            $model instanceof CrmLeadTopic => 'lead_topics',
            default => null,
        };
    }

    /**
     * Handle the Model "saved" event (Create & Update).
     */
    public function saved(Model $model): void
    {
        if (self::$suppressedDepth > 0) {
            return;
        }

        if ($model instanceof DynamicForm && ! $this->dynamicFormAffectsPublicState($model)) {
            return;
        }

        $module = $this->getModule($model);
        if ($module) {
            $event = $model->wasRecentlyCreated ? 'content.created' : 'content.updated';
            $slug = $model->slug ?? null;
            SendCacheInvalidationWebhookJob::dispatchForApplication($module, $event, $slug);
        }
    }

    /**
     * Handle the Model "deleted" event (Delete & Soft Delete).
     */
    public function deleted(Model $model): void
    {
        if (self::$suppressedDepth > 0) {
            return;
        }

        if (
            $model instanceof DynamicForm
            && $model->status === DynamicFormStatus::Draft
            && $model->published_version_id === null
        ) {
            return;
        }

        $module = $this->getModule($model);
        if ($module) {
            $slug = $model->slug ?? null;
            SendCacheInvalidationWebhookJob::dispatchForApplication($module, 'content.deleted', $slug);
        }
    }

    private function dynamicFormAffectsPublicState(DynamicForm $form): bool
    {
        if ($form->status !== DynamicFormStatus::Draft || $form->published_version_id !== null) {
            return true;
        }

        $originalStatus = $form->getOriginal('status');
        if ($originalStatus instanceof DynamicFormStatus) {
            return $originalStatus !== DynamicFormStatus::Draft;
        }

        return is_string($originalStatus) && $originalStatus !== '' && $originalStatus !== DynamicFormStatus::Draft->value;
    }

    /**
     * Audit pemulihan (I18N-9.6). Webhook tidak dikirim di sini: restore() memanggil save()
     * yang sudah memicu "saved" (content.updated).
     */
    public function restored(Model $model): void
    {
        $module = $this->getModule($model);
        if ($module) {
            $hasTranslatedSlug = method_exists($model, 'isTranslatableAttribute') && $model->isTranslatableAttribute('slug');
            AuditLog::record('content.restored', $model, [
                'module' => $module,
                'slug_id' => $hasTranslatedSlug ? $model->getTranslation('slug', 'id', false) : null,
                'slug_en' => $hasTranslatedSlug ? $model->getTranslation('slug', 'en', false) : null,
                'source' => 'panel',
            ]);
        }
    }
}
