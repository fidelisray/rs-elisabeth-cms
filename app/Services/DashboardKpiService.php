<?php

declare(strict_types=1);

namespace App\Services;

use App\Filament\Pages\SystemMonitorPage;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\BannerPromotions\BannerPromotionResource;
use App\Filament\Resources\Doctors\DoctorResource;
use App\Filament\Resources\FacilityServices\FacilityServiceResource;
use App\Filament\Resources\News\NewsResource;
use App\Filament\Resources\OnlineLibraries\OnlineLibraryResource;
use App\Filament\Resources\Promotions\PromotionResource;
use App\Filament\Resources\RoomFacilities\RoomFacilityResource;
use App\Models\Article;
use App\Models\BannerPromotion;
use App\Models\Doctor;
use App\Models\FacilityService;
use App\Models\News;
use App\Models\OnlineLibrary;
use App\Models\Promotion;
use App\Models\RoomFacility;
use App\Models\User;
use Filament\Resources\Resource;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Menyusun data strip operasional dan ringkasan editorial Dasbor berbasis policy
 * lintas SQLite dan PostgreSQL 15 tanpa mengekspos PII maupun data IT ke non-IT.
 */
class DashboardKpiService
{
    /**
     * Cache intra-request untuk hitungan agregat modul agar buildForUser() dan
     * buildEditorialWorkspaceForUser() tidak menjalankan ulang query COUNT yang sama.
     *
     * @var array<string, array{published: int, scheduled: int, draft: int}>
     */
    private array $moduleCountsCache = [];

    private ?int $activeDoctorsCountCache = null;

    public function __construct(
        protected FeedbackService $feedbackService,
        protected IntegrationTelemetryService $telemetryService,
    ) {}

    /**
     * Strip ringkas Zona 1 di luar area Suara Pasien agar tidak ada duplikasi antar zona.
     *
     * @return list<array{
     *     key: string,
     *     label: string,
     *     value: string,
     *     secondary: string,
     *     badge: ?string,
     *     tone: string,
     *     url: string,
     *     cta: string
     * }>
     */
    public function buildForUser(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $gate = Gate::forUser($user);
        $items = [];

        $contentItem = $this->buildContentItem($gate);
        if ($contentItem !== null) {
            $items[] = $contentItem;
        }

        if ($gate->allows('viewAny', Promotion::class)) {
            $items[] = $this->buildPromotionsItem($gate);
        }

        if ($gate->allows('viewAny', Doctor::class)) {
            $items[] = $this->buildDoctorsItem();
        }

        // Status teknis SIMRS dan antrean sistem hanya untuk Super Admin atau pemegang View:SystemMonitor.
        if ($user->isSuperAdmin() || $user->can('View:SystemMonitor')) {
            $items[] = $this->buildSystemHealthItem();
        }

        return $items;
    }

    /**
     * Ringkasan modul konten berizin dan draf terbaru untuk area kerja editorial Zona 2.
     *
     * @return array{
     *     total_published: int,
     *     total_draft: int,
     *     modules_count: int,
     *     first_create_url: ?string,
     *     first_create_label: ?string,
     *     modules: list<array{
     *         key: string,
     *         label: string,
     *         published: int,
     *         draft: int,
     *         index_url: string,
     *         draft_url: ?string,
     *         create_url: ?string
     *     }>,
     *     recent_items: list<array{
     *         title: string,
     *         module_label: string,
     *         is_draft: bool,
     *         status_label: string,
     *         updated_label: string,
     *         edit_url: string,
     *         sort_draft: int,
     *         sort_timestamp: int
     *     }>
     * }|null
     */
    public function buildEditorialWorkspaceForUser(?User $user): ?array
    {
        if (! $user) {
            return null;
        }

        $gate = Gate::forUser($user);
        $moduleSummaries = [];
        $recentItems = [];
        $totalPublished = 0;
        $totalDraft = 0;
        $firstCreateUrl = null;
        $firstCreateLabel = null;

        foreach ($this->contentModules() as $module) {
            if (! $gate->allows('viewAny', $module['model'])) {
                continue;
            }

            /** @var class-string<\Filament\Resources\Resource> $resourceClass */
            $resourceClass = $module['resource'];
            $counts = $this->resolveModuleCounts($module);
            $published = $counts['published'];
            $draft = $counts['draft'];
            $canCreate = $gate->allows('create', $module['model']);
            $createUrl = $canCreate ? $resourceClass::getUrl('create') : null;

            $totalPublished += $published;
            $totalDraft += $draft;

            if ($createUrl !== null && $firstCreateUrl === null) {
                $firstCreateUrl = $createUrl;
                $firstCreateLabel = __('Buat :module', ['module' => $module['singular_label']]);
            }

            $moduleSummaries[] = [
                'key' => $module['key'],
                'label' => $module['label'],
                'published' => $published,
                'draft' => $draft,
                'index_url' => $resourceClass::getUrl('index'),
                'draft_url' => $draft > 0
                    ? $resourceClass::getUrl('index', ['filters' => [$module['filter'] => ['value' => '0']]])
                    : null,
                'create_url' => $createUrl,
            ];

            /** @var Collection<int, Model> $records */
            $records = ($module['recent'])();
            foreach ($records as $record) {
                $isDraft = ($module['is_draft'])($record);
                $isScheduled = isset($module['is_scheduled']) && ($module['is_scheduled'])($record);
                $updatedAt = $record->getAttribute('updated_at');
                $timestamp = $updatedAt instanceof Carbon ? $updatedAt->getTimestamp() : 0;

                $canEdit = $gate->allows('update', $record);
                $actionUrl = $canEdit
                    ? $resourceClass::getUrl('edit', ['record' => $record])
                    : $resourceClass::getUrl('index');

                $statusLabel = match (true) {
                    $isDraft => __('Draf'),
                    $isScheduled => __('Terjadwal'),
                    default => __('Dipublikasikan'),
                };

                $recentItems[] = [
                    'title' => $this->resolvePrimaryTitle($record, $module['title_column']),
                    'module_label' => $module['label'],
                    'is_draft' => $isDraft,
                    'status_label' => $statusLabel,
                    'updated_label' => $updatedAt instanceof Carbon ? $updatedAt->format('d M Y, H:i') : '-',
                    'edit_url' => $actionUrl,
                    'sort_draft' => $isDraft ? 0 : 1,
                    'sort_timestamp' => $timestamp,
                ];
            }
        }

        if ($moduleSummaries === []) {
            return null;
        }

        // Prioritaskan draf yang belum tayang agar langsung muncul di urutan teratas editor.
        usort($recentItems, static function (array $a, array $b): int {
            return ($a['sort_draft'] <=> $b['sort_draft'])
                ?: ($b['sort_timestamp'] <=> $a['sort_timestamp']);
        });

        return [
            'total_published' => $totalPublished,
            'total_draft' => $totalDraft,
            'modules_count' => count($moduleSummaries),
            'first_create_url' => $firstCreateUrl,
            'first_create_label' => $firstCreateLabel,
            'modules' => $moduleSummaries,
            'recent_items' => array_slice($recentItems, 0, 5),
        ];
    }

    public function canViewAnyContentModule(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        $gate = Gate::forUser($user);

        foreach ($this->contentModules() as $module) {
            if ($gate->allows('viewAny', $module['model'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{
     *     key: string,
     *     label: string,
     *     singular_label: string,
     *     model: class-string<Model>,
     *     resource: class-string<\Filament\Resources\Resource>,
     *     filter: string,
     *     flag_column: string,
     *     schedulable: bool,
     *     title_column: string,
     *     is_draft: callable(Model): bool,
     *     is_scheduled?: callable(Model): bool,
     *     recent: callable(): Collection<int, Model>
     * }>
     */
    private function contentModules(): array
    {
        return [
            [
                'key' => 'news',
                'label' => __('Berita'),
                'singular_label' => __('Berita'),
                'model' => News::class,
                'resource' => NewsResource::class,
                'filter' => 'is_published',
                'flag_column' => 'is_published',
                'schedulable' => true,
                'title_column' => 'title',
                'is_draft' => fn (Model $record): bool => ! (bool) $record->getAttribute('is_published'),
                'is_scheduled' => fn (Model $record): bool => $record instanceof News && $record->publicationState() === 'scheduled',
                'recent' => fn () => News::query()->orderBy('is_published')->latest('updated_at')->limit(3)->get(['id', 'title', 'is_published', 'published_at', 'updated_at']),
            ],
            [
                'key' => 'articles',
                'label' => __('Artikel'),
                'singular_label' => __('Artikel'),
                'model' => Article::class,
                'resource' => ArticleResource::class,
                'filter' => 'is_active',
                'flag_column' => 'is_active',
                'schedulable' => true,
                'title_column' => 'title',
                'is_draft' => fn (Model $record): bool => ! (bool) $record->getAttribute('is_active'),
                'is_scheduled' => fn (Model $record): bool => $record instanceof Article && $record->publicationState() === 'scheduled',
                'recent' => fn () => Article::query()->orderBy('is_active')->latest('updated_at')->limit(3)->get(['id', 'title', 'is_active', 'published_at', 'updated_at']),
            ],
            [
                'key' => 'promotions',
                'label' => __('Promosi'),
                'singular_label' => __('Promosi'),
                'model' => Promotion::class,
                'resource' => PromotionResource::class,
                'filter' => 'is_active',
                'flag_column' => 'is_active',
                'schedulable' => false,
                'title_column' => 'title',
                'is_draft' => fn (Model $record): bool => ! (bool) $record->getAttribute('is_active'),
                'recent' => fn () => Promotion::query()->orderBy('is_active')->latest('updated_at')->limit(3)->get(['id', 'title', 'is_active', 'updated_at']),
            ],
            [
                'key' => 'banner_promotions',
                'label' => __('Banner Promosi'),
                'singular_label' => __('Banner Promosi'),
                'model' => BannerPromotion::class,
                'resource' => BannerPromotionResource::class,
                'filter' => 'is_active',
                'flag_column' => 'is_active',
                'schedulable' => false,
                'title_column' => 'title',
                'is_draft' => fn (Model $record): bool => ! (bool) $record->getAttribute('is_active'),
                'recent' => fn () => BannerPromotion::query()->orderBy('is_active')->latest('updated_at')->limit(3)->get(['id', 'title', 'is_active', 'updated_at']),
            ],
            [
                'key' => 'facility_services',
                'label' => __('Fasilitas & Layanan'),
                'singular_label' => __('Fasilitas & Layanan'),
                'model' => FacilityService::class,
                'resource' => FacilityServiceResource::class,
                'filter' => 'is_active',
                'flag_column' => 'is_active',
                'schedulable' => false,
                'title_column' => 'name',
                'is_draft' => fn (Model $record): bool => ! (bool) $record->getAttribute('is_active'),
                'recent' => fn () => FacilityService::query()->orderBy('is_active')->latest('updated_at')->limit(3)->get(['id', 'name', 'is_active', 'updated_at']),
            ],
            [
                'key' => 'room_facilities',
                'label' => __('Kamar Rawat Inap'),
                'singular_label' => __('Kamar Rawat Inap'),
                'model' => RoomFacility::class,
                'resource' => RoomFacilityResource::class,
                'filter' => 'is_active',
                'flag_column' => 'is_active',
                'schedulable' => false,
                'title_column' => 'name',
                'is_draft' => fn (Model $record): bool => ! (bool) $record->getAttribute('is_active'),
                'recent' => fn () => RoomFacility::query()->orderBy('is_active')->latest('updated_at')->limit(3)->get(['id', 'name', 'is_active', 'updated_at']),
            ],
            [
                'key' => 'online_libraries',
                'label' => __('Perpustakaan Online'),
                'singular_label' => __('Perpustakaan Online'),
                'model' => OnlineLibrary::class,
                'resource' => OnlineLibraryResource::class,
                'filter' => 'is_published',
                'flag_column' => 'is_published',
                'schedulable' => false,
                'title_column' => 'title',
                'is_draft' => fn (Model $record): bool => ! (bool) $record->getAttribute('is_published'),
                'recent' => fn () => OnlineLibrary::query()->orderBy('is_published')->latest('updated_at')->limit(3)->get(['id', 'title', 'is_published', 'updated_at']),
            ],
        ];
    }

    /**
     * Hitung published, scheduled, dan draft dalam 1 query SQL agregat kondisional per modul
     * (portabel SQLite & PostgreSQL 15) lalu memoize selama siklus request aktif.
     *
     * @param  array{key: string, model: class-string<Model>, flag_column: string, schedulable: bool}  $module
     * @return array{published: int, scheduled: int, draft: int}
     */
    private function resolveModuleCounts(array $module): array
    {
        $cacheKey = $module['key'];
        if (isset($this->moduleCountsCache[$cacheKey])) {
            return $this->moduleCountsCache[$cacheKey];
        }

        /** @var class-string<Model> $modelClass */
        $modelClass = $module['model'];
        $flag = $module['flag_column'];

        if ($module['schedulable']) {
            $nowString = now((string) config('app.timezone', 'Asia/Jakarta'))->format('Y-m-d H:i:s');
            $row = $modelClass::query()
                ->selectRaw(
                    "SUM(CASE WHEN {$flag} AND (published_at IS NULL OR published_at <= ?) THEN 1 ELSE 0 END) AS published_count, ".
                    "SUM(CASE WHEN {$flag} AND published_at IS NOT NULL AND published_at > ? THEN 1 ELSE 0 END) AS scheduled_count, ".
                    "SUM(CASE WHEN NOT {$flag} THEN 1 ELSE 0 END) AS draft_count",
                    [$nowString, $nowString],
                )
                ->toBase()
                ->first();

            $counts = [
                'published' => (int) ($row->published_count ?? 0),
                'scheduled' => (int) ($row->scheduled_count ?? 0),
                'draft' => (int) ($row->draft_count ?? 0),
            ];
        } else {
            $row = $modelClass::query()
                ->selectRaw(
                    "SUM(CASE WHEN {$flag} THEN 1 ELSE 0 END) AS published_count, ".
                    "SUM(CASE WHEN NOT {$flag} THEN 1 ELSE 0 END) AS draft_count",
                )
                ->toBase()
                ->first();

            $counts = [
                'published' => (int) ($row->published_count ?? 0),
                'scheduled' => 0,
                'draft' => (int) ($row->draft_count ?? 0),
            ];
        }

        return $this->moduleCountsCache[$cacheKey] = $counts;
    }

    /**
     * @return array{key: string, label: string, value: string, secondary: string, badge: ?string, tone: string, url: string, cta: string}|null
     */
    private function buildContentItem(GateContract $gate): ?array
    {
        $allowedModules = 0;
        $totalPublished = 0;
        $totalScheduled = 0;
        $totalDraft = 0;
        $firstDraftUrl = null;
        $firstCreateUrl = null;
        $fallbackUrl = null;

        foreach ($this->contentModules() as $module) {
            if (! $gate->allows('viewAny', $module['model'])) {
                continue;
            }

            $allowedModules++;
            /** @var class-string<\Filament\Resources\Resource> $resourceClass */
            $resourceClass = $module['resource'];

            if ($fallbackUrl === null) {
                $fallbackUrl = $resourceClass::getUrl('index');
            }

            if ($firstCreateUrl === null && $gate->allows('create', $module['model'])) {
                $firstCreateUrl = $resourceClass::getUrl('create');
            }

            $counts = $this->resolveModuleCounts($module);
            $published = $counts['published'];
            $scheduled = $counts['scheduled'];
            $draft = $counts['draft'];

            $totalPublished += $published;
            $totalScheduled += $scheduled;
            $totalDraft += $draft;

            if ($draft > 0 && $firstDraftUrl === null) {
                $firstDraftUrl = $resourceClass::getUrl('index', [
                    'filters' => [
                        $module['filter'] => ['value' => '0'],
                    ],
                ]);
            }
        }

        if ($allowedModules === 0) {
            return null;
        }

        if ($totalPublished === 0 && $totalScheduled === 0 && $totalDraft === 0) {
            return [
                'key' => 'content_overview',
                'label' => __('Konten Publik'),
                'value' => '0',
                'secondary' => __('Belum ada konten di :modules modul', ['modules' => $allowedModules]),
                'badge' => null,
                'tone' => 'neutral',
                'url' => $firstCreateUrl ?? (string) $fallbackUrl,
                'cta' => $firstCreateUrl !== null ? __('Buat Konten') : __('Kelola Konten'),
            ];
        }

        $secondary = $totalScheduled > 0
            ? __(':draft draf · :scheduled terjadwal di :modules modul', [
                'draft' => $totalDraft,
                'scheduled' => $totalScheduled,
                'modules' => $allowedModules,
            ])
            : __(':draft draf di :modules modul', ['draft' => $totalDraft, 'modules' => $allowedModules]);

        return [
            'key' => 'content_overview',
            'label' => __('Konten Publik'),
            'value' => (string) $totalPublished,
            'secondary' => $secondary,
            'badge' => $totalDraft > 0 ? __(':count Draf', ['count' => $totalDraft]) : null,
            'tone' => $totalDraft > 0 ? 'warning' : 'neutral',
            'url' => $firstDraftUrl ?? (string) $fallbackUrl,
            'cta' => $totalDraft > 0 ? __('Tinjau Draf') : __('Kelola Konten'),
        ];
    }

    /**
     * @return array{key: string, label: string, value: string, secondary: string, badge: ?string, tone: string, url: string, cta: string}
     */
    private function buildPromotionsItem(GateContract $gate): array
    {
        $today = Promotion::today();
        $soonDate = Carbon::parse($today, (string) config('app.timezone', 'Asia/Jakarta'))
            ->addDays(7)
            ->toDateString();

        $endDateExpr = DB::getDriverName() === 'sqlite' ? 'DATE(end_date)' : 'end_date';
        $promoStats = Promotion::query()
            ->activeOn($today)
            ->selectRaw(
                "COUNT(*) AS active_count, SUM(CASE WHEN end_date IS NOT NULL AND {$endDateExpr} <= ? THEN 1 ELSE 0 END) AS expiring_soon_count",
                [$soonDate],
            )
            ->toBase()
            ->first();

        $activeCount = (int) ($promoStats->active_count ?? 0);
        $expiringSoonCount = (int) ($promoStats->expiring_soon_count ?? 0);

        if ($activeCount === 0) {
            $canCreate = $gate->allows('create', Promotion::class);

            return [
                'key' => 'promotions',
                'label' => __('Promosi Aktif'),
                'value' => '0',
                'secondary' => __('Belum ada promosi yang sedang berjalan'),
                'badge' => null,
                'tone' => 'neutral',
                'url' => $canCreate ? PromotionResource::getUrl('create') : PromotionResource::getUrl('index'),
                'cta' => $canCreate ? __('Buat Promosi') : __('Lihat Promosi'),
            ];
        }

        $url = $expiringSoonCount > 0
            ? PromotionResource::getUrl('index', ['filters' => ['expiring_soon' => ['isActive' => true]]])
            : PromotionResource::getUrl('index');

        return [
            'key' => 'promotions',
            'label' => __('Promosi Aktif'),
            'value' => (string) $activeCount,
            'secondary' => $expiringSoonCount > 0
                ? __(':count promo berakhir dalam 7 hari', ['count' => $expiringSoonCount])
                : __('Tidak ada yang segera berakhir'),
            'badge' => $expiringSoonCount > 0 ? __('<= 7 Hari: :count', ['count' => $expiringSoonCount]) : null,
            'tone' => $expiringSoonCount > 0 ? 'warning' : 'neutral',
            'url' => $url,
            'cta' => $expiringSoonCount > 0 ? __('Cek Promo Berakhir') : __('Lihat Promosi'),
        ];
    }

    /**
     * @return array{key: string, label: string, value: string, secondary: string, badge: ?string, tone: string, url: string, cta: string}
     */
    private function buildDoctorsItem(): array
    {
        $activeDoctors = Doctor::query()
            ->where('is_active', true)
            ->select(['id', 'bio', 'location', 'experience', 'education'])
            ->get();

        $totalActive = $activeDoctors->count();
        $this->activeDoctorsCountCache = $totalActive;

        if ($totalActive === 0) {
            return [
                'key' => 'doctors',
                'label' => __('Profil Dokter Bilingual'),
                'value' => __('Belum ada data'),
                'secondary' => __('Menunggu sinkronisasi data dokter'),
                'badge' => null,
                'tone' => 'neutral',
                'url' => DoctorResource::getUrl('index'),
                'cta' => __('Lihat Dokter'),
            ];
        }

        $completeCount = $activeDoctors->filter(fn (Doctor $doctor): bool => $doctor->is_profile_complete)->count();
        $incompleteCount = $totalActive - $completeCount;
        $percent = (int) round(($completeCount / $totalActive) * 100);

        $url = $incompleteCount > 0
            ? DoctorResource::getUrl('index', ['filters' => ['profile_status' => ['value' => '0']]])
            : DoctorResource::getUrl('index');

        return [
            'key' => 'doctors',
            'label' => __('Profil Dokter Bilingual'),
            'value' => $percent.'%',
            'secondary' => __(':complete/:total dokter aktif lengkap', ['complete' => $completeCount, 'total' => $totalActive]),
            'badge' => $incompleteCount > 0 ? __(':count Belum Lengkap', ['count' => $incompleteCount]) : __('Lengkap'),
            'tone' => $incompleteCount === 0 ? 'success' : ($percent >= 50 ? 'warning' : 'danger'),
            'url' => $url,
            'cta' => $incompleteCount > 0 ? __('Lengkapi Profil') : __('Lihat Dokter'),
        ];
    }

    /**
     * @return array{key: string, label: string, value: string, secondary: string, badge: ?string, tone: string, url: string, cta: string}
     */
    private function buildSystemHealthItem(): array
    {
        $failedJobsCount = $this->telemetryService->getFailedJobsCount();
        $rsApiEnabled = (bool) config('rsapi.enabled', true);
        $webhookLast = $this->telemetryService->getLastWebhookSnapshot();
        $webhookFailed = ($webhookLast['status'] ?? null) === 'failed';
        $pendingJobs = $this->telemetryService->getPendingJobsSummary();
        $activeDoctorsCount = $this->activeDoctorsCountCache ??= Doctor::query()->where('is_active', true)->count();

        if ($failedJobsCount > 0 || $webhookFailed) {
            $value = __(':count Gagal', ['count' => max($failedJobsCount, $webhookFailed ? 1 : 0)]);
            $badge = __('Perlu Perhatian');
            $tone = 'danger';
        } elseif ($pendingJobs['is_stalled']) {
            $value = __(':count Tertahan', ['count' => $pendingJobs['total']]);
            $badge = __('Worker Tidak Aktif');
            $tone = 'warning';
        } else {
            $value = $rsApiEnabled ? __('SIMRS Aktif') : __('SIMRS Offline');
            $badge = null;
            $tone = $rsApiEnabled ? 'success' : 'neutral';
        }

        return [
            'key' => 'system_health',
            'label' => __('SIMRS & Antrean Sistem'),
            'value' => $value,
            'secondary' => __(':doctors dokter aktif, :failed antrean gagal', [
                'doctors' => $activeDoctorsCount,
                'failed' => $failedJobsCount,
            ]),
            'badge' => $badge,
            'tone' => $tone,
            'url' => SystemMonitorPage::getUrl(),
            'cta' => __('Buka Monitor Sistem'),
        ];
    }

    private function resolvePrimaryTitle(Model $record, string $column): string
    {
        if (method_exists($record, 'getTranslation')) {
            $idTitle = trim((string) $record->getTranslation($column, 'id', false));
            if ($idTitle !== '') {
                return $idTitle;
            }

            $enTitle = trim((string) $record->getTranslation($column, 'en', false));
            if ($enTitle !== '') {
                return $enTitle;
            }
        }

        $raw = $record->getAttribute($column);

        return is_string($raw) && trim($raw) !== '' ? trim($raw) : '-';
    }
}
