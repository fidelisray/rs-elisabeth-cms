<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\CrmLeadStatus;
use App\Enums\DynamicFormStatus;
use App\Filament\Resources\CrmLeads\CrmLeadResource;
use App\Filament\Resources\DynamicForms\DynamicFormResource;
use App\Filament\Resources\DynamicFormSubmissions\DynamicFormSubmissionResource;
use App\Filament\Resources\Feedbacks\FeedbackResource;
use App\Filament\Resources\Questionnaires\QuestionnaireResource;
use App\Models\CrmLead;
use App\Models\DynamicForm;
use App\Models\DynamicFormSubmission;
use App\Models\Feedback;
use App\Models\QuestionnaireResponse;
use App\Models\User;
use App\Services\DashboardKpiService;
use App\Services\FeedbackService;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\On;

/**
 * Policy-driven "Ringkasan Kerja" workspace with Livewire tab switching (no page reload),
 * 60-second cached tab counters, 4-column editorial table, and zero patient PII.
 */
class PatientVoiceWorkspaceWidget extends Widget
{
    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.patient-voice-workspace-widget';

    protected static ?int $sort = 10;

    protected int|string|array $columnSpan = 'full';

    public string $activeTab = '';

    public string $activeUnit = 'igd';

    public static function canView(): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        return app(DashboardKpiService::class)->canViewAnyContentModule($user)
            || Gate::allows('viewAny', Feedback::class)
            || Gate::allows('viewAny', QuestionnaireResponse::class)
            || Gate::allows('viewAny', DynamicForm::class)
            || Gate::allows('viewAny', DynamicFormSubmission::class)
            || Gate::allows('viewAny', CrmLead::class);
    }

    #[On('rse-dashboard-refresh')]
    public function handleDashboardRefresh(): void {}

    public function setActiveTab(string $tab): void
    {
        $allowed = array_column($this->resolvePermittedTabs(Auth::user()), 'key');
        if (in_array($tab, $allowed, true)) {
            $this->activeTab = $tab;
        }
    }

    public function setActiveUnit(string $unit): void
    {
        if (array_key_exists($unit, QuestionnaireResponse::TYPES)) {
            $this->activeUnit = $unit;
        }
    }

    public function getPollingInterval(): ?string
    {
        $interval = trim((string) config('dashboard.polling_interval', '60s.visible'));

        return $interval !== '' ? $interval : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function getViewData(): array
    {
        $user = Auth::user();
        $kpiService = app(DashboardKpiService::class);
        $feedbackService = app(FeedbackService::class);

        $tabs = $this->resolvePermittedTabs($user);
        $allowedKeys = array_column($tabs, 'key');
        $currentTab = in_array($this->activeTab, $allowedKeys, true)
            ? $this->activeTab
            : ($allowedKeys[0] ?? null);

        $singleMode = count($tabs) === 1;
        [$workspaceTitle, $workspaceSubtitle] = $this->resolveHeaderCopy($tabs);

        $contentData = null;
        $feedbackData = null;
        $questionnaireData = null;
        $dynamicData = null;
        $crmLeadsData = null;

        if ($currentTab === 'content') {
            $contentData = $kpiService->buildContentModulesTableForUser($user);
        } elseif ($currentTab === 'feedback') {
            $feedbackData = $this->buildFeedbackTabData($feedbackService);
        } elseif ($currentTab === 'questionnaires') {
            $questionnaireData = $this->buildQuestionnaireTabData($feedbackService);
        } elseif ($currentTab === 'dynamic_forms') {
            $dynamicData = $this->buildDynamicFormsTabData();
        } elseif ($currentTab === 'crm_leads') {
            $crmLeadsData = $this->buildCrmLeadsTabData();
        }

        return [
            'tabs' => $tabs,
            'singleMode' => $singleMode,
            'workspaceTitle' => $workspaceTitle,
            'workspaceSubtitle' => $workspaceSubtitle,
            'currentTab' => $currentTab,
            'pollingInterval' => $this->getPollingInterval(),
            'activeUnit' => array_key_exists($this->activeUnit, QuestionnaireResponse::TYPES)
                ? $this->activeUnit
                : 'igd',
            'contentData' => $contentData,
            'feedbackData' => $feedbackData,
            'questionnaireData' => $questionnaireData,
            'dynamicData' => $dynamicData,
            'crmLeadsData' => $crmLeadsData,
        ];
    }

    /**
     * Builds permitted tabs with lightweight 60s-cached counters so tab switches stay instant.
     *
     * @return list<array{key: string, label: string, count: int}>
     */
    private function resolvePermittedTabs(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $kpiService = app(DashboardKpiService::class);
        $version = DashboardKpiService::currentCacheVersion();
        $ttl = DashboardKpiService::CACHE_TTL_SECONDS;
        $tabs = [];

        $contentTable = $kpiService->buildContentModulesTableForUser($user);
        if ($contentTable !== null) {
            $tabs[] = [
                'key' => 'content',
                'label' => __('Konten & Draf'),
                'count' => (int) $contentTable['total_items'],
            ];
        }

        if (Gate::allows('viewAny', Feedback::class)) {
            $feedbackCount = (int) Cache::remember(
                "rse:dash:tab_feedback_total:{$version}",
                $ttl,
                static fn (): int => Feedback::query()->count(),
            );

            $tabs[] = [
                'key' => 'feedback',
                'label' => __('Kritik & Saran'),
                'count' => $feedbackCount,
            ];
        }

        if (Gate::allows('viewAny', QuestionnaireResponse::class)) {
            $questionnaireCount = (int) Cache::remember(
                "rse:dash:tab_questionnaires_total:{$version}",
                $ttl,
                static fn (): int => QuestionnaireResponse::query()->count(),
            );

            $tabs[] = [
                'key' => 'questionnaires',
                'label' => __('Kuesioner'),
                'count' => $questionnaireCount,
            ];
        }

        $canViewDynamicForms = Gate::allows('viewAny', DynamicForm::class);
        $canViewDynamicSubmissions = Gate::allows('viewAny', DynamicFormSubmission::class);
        if ($canViewDynamicForms || $canViewDynamicSubmissions) {
            $userScope = $user->isSuperAdmin() ? 'sa' : 'u'.$user->getKey();
            $dynamicCount = $canViewDynamicSubmissions
                ? (int) Cache::remember(
                    "rse:dash:tab_dynamic_subs_total:{$version}:{$userScope}",
                    $ttl,
                    static fn (): int => DynamicFormSubmission::query()
                        ->ownedByOrSuperAdmin($user)
                        ->whereHas('form', static fn ($q) => $q->whereNull('dynamic_forms.deleted_at'))
                        ->count(),
                )
                : (int) Cache::remember(
                    "rse:dash:tab_dynamic_forms_active:{$version}:{$userScope}",
                    $ttl,
                    static fn (): int => DynamicForm::query()
                        ->ownedByOrSuperAdmin($user)
                        ->where('status', DynamicFormStatus::Published->value)
                        ->whereNotNull('published_version_id')
                        ->count(),
                );

            $tabs[] = [
                'key' => 'dynamic_forms',
                'label' => __('Formulir Kustom'),
                'count' => $dynamicCount,
            ];
        }

        if (Gate::allows('viewAny', CrmLead::class)) {
            $leadsCount = (int) Cache::remember(
                "rse:dash:tab_crm_leads_total:{$version}",
                $ttl,
                static fn (): int => CrmLead::query()->count(),
            );

            $tabs[] = [
                'key' => 'crm_leads',
                'label' => __('Prospek Pasien'),
                'count' => $leadsCount,
            ];
        }

        return $tabs;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFeedbackTabData(FeedbackService $feedbackService): array
    {
        $summary = $feedbackService->getFeedbackSummary();
        $latest = $feedbackService->getLatestFeedback(5)->map(static function (Feedback $item): array {
            $categories = array_values(array_filter(
                (array) ($item->categories ?? []),
                static fn ($cat): bool => is_string($cat) && trim($cat) !== '',
            ));
            $priority = $item->priorityEnum();
            $slaStatus = $item->slaStatus();

            return [
                'ticket' => $item->ticket_number,
                'categories' => $categories !== [] ? implode(', ', $categories) : '-',
                'detail' => Str::limit(trim((string) $item->complaint_detail), 120, '...'),
                'priority' => $priority->value,
                'priority_label' => $priority->label(),
                'unit' => $item->formattedAssignedUnit() ?? '-',
                'sla_status' => $slaStatus->value,
                'sla_label' => $slaStatus->label(),
                'status' => $item->status,
                'status_label' => FeedbackResource::statusLabel($item->status),
                'submitted' => optional($item->submitted_at)->format('d M Y, H:i') ?? '-',
                'url' => FeedbackResource::getUrl('view', ['record' => $item]),
            ];
        })->all();

        $slaBreached = (int) ($summary['sla_breached'] ?? 0);
        $slaApproaching = (int) ($summary['sla_approaching'] ?? 0);

        return [
            'summary' => $summary,
            'latest' => $latest,
            'index_url' => FeedbackResource::getUrl('index'),
            'sla_breached_url' => $slaBreached > 0
                ? FeedbackResource::getUrl('index', ['filters' => ['sla_status' => ['value' => 'breached']]])
                : null,
            'sla_approaching_url' => $slaApproaching > 0
                ? FeedbackResource::getUrl('index', ['filters' => ['sla_status' => ['value' => 'approaching']]])
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildQuestionnaireTabData(FeedbackService $feedbackService): array
    {
        $units = [];
        $totalResponses = 0;

        foreach (QuestionnaireResponse::TYPES as $type => $label) {
            $summary = $feedbackService->getQuestionnaireSummary($type);
            $aspects = $feedbackService->getQuestionnaireAspectBreakdown($type);
            $unitTotal = (int) ($summary['total'] ?? 0);
            $totalResponses += $unitTotal;

            $units[] = [
                'type' => $type,
                'label' => $label,
                'total' => $unitTotal,
                'satisfaction' => $feedbackService->getSatisfactionPercent($type),
                'highest' => $aspects['highest'],
                'lowest' => $aspects['lowest'],
                'latest' => $feedbackService->getLatestQuestionnaires($type, 5)->map(static function (QuestionnaireResponse $q) use ($feedbackService): array {
                    $score = $feedbackService->calculateResponseScore((array) ($q->ratings ?? []));

                    return [
                        'score_percent' => $score['percent'],
                        'payment' => $q->payment_method ?: '-',
                        'age' => $q->age_group ?: '-',
                        'suggestions' => filled($q->suggestions) ? Str::limit(trim((string) $q->suggestions), 100, '...') : '-',
                        'submitted' => optional($q->submitted_at)->format('d M Y, H:i') ?? '-',
                        'url' => QuestionnaireResource::getUrl('view', ['record' => $q]),
                    ];
                })->all(),
            ];
        }

        return [
            'total' => $totalResponses,
            'units' => $units,
            'index_url' => QuestionnaireResource::getUrl('index'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDynamicFormsTabData(): array
    {
        $user = Auth::user();
        $canViewDynamicForms = Gate::allows('viewAny', DynamicForm::class);
        $canViewDynamicSubmissions = Gate::allows('viewAny', DynamicFormSubmission::class);

        $activeFormsCount = 0;
        $activeForms = [];

        if ($canViewDynamicForms) {
            $activeFormsQuery = DynamicForm::query()
                ->ownedByOrSuperAdmin($user)
                ->where('status', DynamicFormStatus::Published->value)
                ->whereNotNull('published_version_id');

            $activeFormsCount = (clone $activeFormsQuery)->count();
            $activeForms = (clone $activeFormsQuery)
                ->withCount('submissions')
                ->orderByDesc('updated_at')
                ->limit(5)
                ->get()
                ->map(static fn (DynamicForm $form): array => [
                    'title' => $form->title,
                    'mode' => $form->mode->label(),
                    'submissions_count' => (int) $form->submissions_count,
                    'analytics_url' => DynamicFormResource::getUrl('analytics', ['record' => $form]),
                ])->all();
        }

        $totalSubmissions = 0;
        $latestSubmissions = [];

        if ($canViewDynamicSubmissions) {
            $submissionQuery = DynamicFormSubmission::query()
                ->ownedByOrSuperAdmin($user)
                ->whereHas('form', static fn ($q) => $q->whereNull('dynamic_forms.deleted_at'));

            $totalSubmissions = (clone $submissionQuery)->count();
            $latestSubmissions = (clone $submissionQuery)
                ->with('form:id,title,mode')
                ->orderByDesc('submitted_at')
                ->limit(5)
                ->get()
                ->map(static fn (DynamicFormSubmission $sub): array => [
                    'response_label' => __('Respons #:id', ['id' => $sub->id]),
                    'form_title' => $sub->form?->title ?? '-',
                    'mode_label' => $sub->form?->mode?->label() ?? '-',
                    'submitted_at' => optional($sub->submitted_at)->format('d M Y, H:i') ?? '-',
                    'view_url' => DynamicFormSubmissionResource::getUrl('view', ['record' => $sub]),
                ])->all();
        }

        return [
            'can_view_forms' => $canViewDynamicForms,
            'can_view_submissions' => $canViewDynamicSubmissions,
            'active_forms_count' => $activeFormsCount,
            'total_submissions_count' => $totalSubmissions,
            'active_forms' => $activeForms,
            'latest_submissions' => $latestSubmissions,
            'forms_index_url' => $canViewDynamicForms ? DynamicFormResource::getUrl('index') : null,
            'create_form_url' => Gate::allows('create', DynamicForm::class) ? DynamicFormResource::getUrl('create') : null,
            'submissions_index_url' => $canViewDynamicSubmissions ? DynamicFormSubmissionResource::getUrl('index') : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCrmLeadsTabData(): array
    {
        $statusCounts = CrmLead::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $newCount = (int) ($statusCounts[CrmLeadStatus::New->value] ?? 0);
        $followUpCount = (int) ($statusCounts[CrmLeadStatus::Contacted->value] ?? 0)
            + (int) ($statusCounts[CrmLeadStatus::Qualified->value] ?? 0);
        $convertedCount = (int) ($statusCounts[CrmLeadStatus::Converted->value] ?? 0);
        $totalLeads = (int) $statusCounts->sum();

        // Select only non-PII columns so Dashboard never hydrates visitor contact fields.
        $latestLeads = CrmLead::query()
            ->select(['id', 'lead_code', 'source_type', 'source_title_snapshot', 'status', 'submitted_at'])
            ->orderByDesc('submitted_at')
            ->limit(5)
            ->get()
            ->map(static function (CrmLead $lead): array {
                $sourceType = $lead->sourceTypeEnum();
                $status = $lead->statusEnum();

                return [
                    'lead_code' => $lead->lead_code,
                    'source_label' => $sourceType->label(),
                    'topic' => filled($lead->source_title_snapshot)
                        ? Str::limit(trim((string) $lead->source_title_snapshot), 90, '...')
                        : $sourceType->label(),
                    'status' => $status->value,
                    'status_label' => $status->label(),
                    'submitted_at' => optional($lead->submitted_at)->format('d M Y, H:i') ?? '-',
                    'view_url' => CrmLeadResource::getUrl('view', ['record' => $lead]),
                ];
            })->all();

        return [
            'summary' => [
                'new' => $newCount,
                'in_follow_up' => $followUpCount,
                'converted' => $convertedCount,
                'total' => $totalLeads,
            ],
            'latest' => $latestLeads,
            'index_url' => CrmLeadResource::getUrl('index'),
            'new_filter_url' => $newCount > 0
                ? CrmLeadResource::getUrl('index', ['filters' => ['status' => ['value' => CrmLeadStatus::New->value]]])
                : null,
        ];
    }

    /**
     * @param  list<array{key: string, label: string, count: int}>  $tabs
     * @return array{0: string, 1: string}
     */
    private function resolveHeaderCopy(array $tabs): array
    {
        if (count($tabs) === 1) {
            return match ($tabs[0]['key']) {
                'content' => [
                    __('Konten & Draf'),
                    __('Ringkasan publikasi dan draf pada modul yang Anda kelola.'),
                ],
                'feedback' => [
                    __('Kritik & Saran'),
                    __('Laporan terbaru dari pengunjung dan pasien rumah sakit.'),
                ],
                'questionnaires' => [
                    __('Kuesioner'),
                    __('Ringkasan hasil kepuasan pasien untuk tiap unit layanan.'),
                ],
                'dynamic_forms' => [
                    __('Formulir Kustom'),
                    __('Status formulir terpublikasi dan respons terbaru yang masuk.'),
                ],
                'crm_leads' => [
                    __('Prospek Pasien'),
                    __('Ringkasan permintaan informasi pengunjung website yang perlu ditindaklanjuti.'),
                ],
                default => [__('Ringkasan Kerja'), ''],
            };
        }

        return [
            __('Ringkasan Kerja'),
            '',
        ];
    }
}
