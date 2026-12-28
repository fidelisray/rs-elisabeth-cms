<?php

declare(strict_types=1);

use App\Filament\Pages\AuditLogsPage;
use App\Filament\Pages\Auth\CustomProfile;
use App\Filament\Pages\Auth\ForcePasswordChange;
use App\Filament\Pages\Dashboard as AppDashboard;
use App\Filament\Pages\SystemMonitorPage;
use App\Filament\Resources\CrmLeads\CrmLeadResource;
use App\Filament\Resources\CrmLeads\Widgets\CrmLeadConversionStatsWidget;
use App\Filament\Resources\Doctors\DoctorResource;
use App\Filament\Resources\DynamicFormSubmissions\DynamicFormSubmissionResource;
use App\Filament\Resources\Feedbacks\FeedbackResource;
use App\Filament\Resources\PoliReferences\PoliReferenceResource;
use App\Filament\Resources\Questionnaires\QuestionnaireResource;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Widgets\DashboardActionStripWidget;
use App\Filament\Widgets\DashboardKpiOverviewWidget;
use App\Filament\Widgets\DashboardQuestionnaireSatisfactionChartWidget;
use App\Filament\Widgets\DashboardRecentActivityWidget;
use App\Filament\Widgets\DynamicFeedbackOverviewWidget;
use App\Filament\Widgets\FeedbackSectionWidget;
use App\Filament\Widgets\PatientVoiceWorkspaceWidget;
use App\Filament\Widgets\QuestionnaireCategoryChartWidget;
use App\Filament\Widgets\QuestionnaireSatisfactionChartWidget;
use App\Filament\Widgets\QuestionnaireSectionWidget;
use BezhanSalleh\FilamentShield\Resources\Roles\RoleResource as VendorRoleResource;
use Filament\Pages\Dashboard;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;

return [
    'shield_resource' => [
        'slug' => 'shield/roles',
        'show_model_path' => false,
        'cluster' => null,
        'tabs' => [
            // AuditLogsPage eksklusif super_admin; SystemMonitorPage diatur melalui Custom Permission View:SystemMonitor.
            'pages' => false,
            // Widget Dashboard modern sudah policy-driven mengikuti hak akses resource masing-masing.
            'widgets' => false,
            'resources' => true,
            'custom_permissions' => true,
        ],
    ],

    'tenant_model' => null,

    'auth_provider_model' => 'App\\Models\\User',

    'super_admin' => [
        'enabled' => true,
        'name' => 'super_admin',
        'define_via_gate' => false,
        'intercept_gate' => 'before',
    ],

    'panel_user' => [
        'enabled' => false,
        'name' => 'panel_user',
    ],

    'permissions' => [
        'separator' => ':',
        'case' => 'pascal',
        'generate' => true,
        // Kunci custom_permissions dipertahankan persis sama dengan PermissionSeeder & Policy.
        'format_custom_permission_keys' => false,
    ],

    'policies' => [
        'path' => app_path('Policies'),
        // merge = false agar konfigurasi resources.manage menggantikan daftar aksi default secara presisi.
        'merge' => false,
        'generate' => true,
        // Restore & ForceDelete eksklusif super_admin (otomatis disinkronkan oleh PermissionSeeder).
        'methods' => [
            'viewAny',
            'view',
            'create',
            'update',
            'delete',
            'deleteAny',
            'replicate',
            'reorder',
        ],
        'single_parameter_methods' => [
            'viewAny',
            'create',
            'deleteAny',
            'reorder',
        ],
    ],

    'localization' => [
        'enabled' => false,
        'key' => 'filament-shield::filament-shield.resource_permission_prefixes_labels',
    ],

    'resources' => [
        'subject' => 'model',
        'manage' => [
            // Master dokter bersumber dari SIMRS MedInfras: hanya View & Update 4 field marketing.
            DoctorResource::class => [
                'viewAny',
                'view',
                'update',
            ],
            // Referensi Poli Online (mirror read-only dbo.ref_poli_online): hanya View; Sync ada di Izin Khusus.
            PoliReferenceResource::class => [
                'viewAny',
                'view',
            ],
            // Kritik & Saran bersifat read-only bagi non-super_admin; tindak lanjut eksklusif super_admin.
            FeedbackResource::class => [
                'viewAny',
                'view',
            ],
            // Kuesioner Kepuasan bersifat read-only; hak Ekspor diatur eksplisit di tab Izin Khusus.
            QuestionnaireResource::class => [
                'viewAny',
                'view',
            ],
            // Respons formulir kustom bersifat immutable; hak Ekspor diatur eksplisit di tab Izin Khusus.
            DynamicFormSubmissionResource::class => [
                'viewAny',
                'view',
            ],
            // Prospek Pasien (CRM Leads): masuk via API publik, tim Marketing dapat diberi View/Update & Export.
            CrmLeadResource::class => [
                'viewAny',
                'view',
                'update',
            ],
        ],
        'exclude' => [
            // Eksklusif super_admin (UserPolicy & RolePolicy memblokir non-super_admin secara keras).
            UserResource::class,
            RoleResource::class,
            VendorRoleResource::class,
        ],
    ],

    'pages' => [
        'subject' => 'class',
        'prefix' => 'view',
        'exclude' => [
            Dashboard::class,
            AppDashboard::class,
            AuditLogsPage::class,
            SystemMonitorPage::class,
            ForcePasswordChange::class,
            CustomProfile::class,
        ],
    ],

    'widgets' => [
        'subject' => 'class',
        'prefix' => 'view',
        'exclude' => [
            AccountWidget::class,
            FilamentInfoWidget::class,
            DashboardActionStripWidget::class,
            DashboardKpiOverviewWidget::class,
            DashboardRecentActivityWidget::class,
            PatientVoiceWorkspaceWidget::class,
            DashboardQuestionnaireSatisfactionChartWidget::class,
            QuestionnaireSatisfactionChartWidget::class,
            QuestionnaireCategoryChartWidget::class,
            FeedbackSectionWidget::class,
            QuestionnaireSectionWidget::class,
            DynamicFeedbackOverviewWidget::class,
            CrmLeadConversionStatsWidget::class,
        ],
    ],

    'custom_permissions' => [
        'View:SystemMonitor' => 'View:SystemMonitor',
        'Trigger:WebCacheInvalidation' => 'Trigger:WebCacheInvalidation',
        'Export:Feedback' => 'Export:Feedback',
        'Export:QuestionnaireResponse' => 'Export:QuestionnaireResponse',
        'Export:DynamicFormSubmission' => 'Export:DynamicFormSubmission',
        'Export:CrmLead' => 'Export:CrmLead',
        'Sync:PoliReference' => 'Sync:PoliReference',
    ],

    'discovery' => [
        'discover_all_resources' => false,
        'discover_all_widgets' => false,
        'discover_all_pages' => false,
    ],

    'register_role_policy' => true,
];
