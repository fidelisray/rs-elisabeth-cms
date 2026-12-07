<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Theme\BrandColors;
use Filament\Enums\ThemeMode;
use Filament\Facades\Filament;
use Filament\Support\Colors\Color;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class ThemeBrandingTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedDefaultTestUsersAndRoles();
    }

    public function test_admin_panel_registers_calibrated_rs_elisabeth_brand_palette_and_branding(): void
    {
        $panel = Filament::getPanel('admin');
        $colors = $panel->getColors();

        $this->assertSame(BrandColors::primary(), $colors['primary']);
        $this->assertSame('#14b8a6', $colors['primary'][500]);
        $this->assertSame('#0f766e', $colors['primary'][600]);
        $this->assertSame('#5eead4', $colors['primary'][300]);

        $this->assertSame(BrandColors::secondary(), $colors['success']);
        $this->assertSame('#159e74', $colors['success'][500]);
        $this->assertSame('#0f7a59', $colors['success'][600]);

        $this->assertSame(BrandColors::neutral(), $colors['gray']);
        $this->assertSame(BrandColors::info(), $colors['info']);
        $this->assertSame(BrandColors::warning(), $colors['warning']);
        $this->assertSame(Color::Rose, $colors['danger']);

        $this->assertSame('RS Elisabeth CMS', $panel->getBrandName());
        $this->assertSame(ThemeMode::Dark, $panel->getDefaultThemeMode());
        $this->assertSame('Plus Jakarta Sans', $panel->getFontFamily());
        $this->assertNotContains(FilamentInfoWidget::class, $panel->getWidgets());
    }

    public function test_brand_palette_pairs_meet_wcag_aa_text_contrast(): void
    {
        $primary = BrandColors::primary();
        $secondary = BrandColors::secondary();
        $neutral = BrandColors::neutral();

        // Dark mode default primary button & sidebar active pairs
        $this->assertTrue(Color::isTextContrastRatioAccessible($primary[500], '#05201c'));
        $this->assertTrue(Color::isTextContrastRatioAccessible($primary[300], '#0f3a3a'));
        $this->assertTrue(Color::isTextContrastRatioAccessible('#e8eef7', $neutral[950]));
        $this->assertTrue(Color::isTextContrastRatioAccessible('#e8eef7', $neutral[900]));
        $this->assertTrue(Color::isTextContrastRatioAccessible('#9aa8bd', $neutral[900]));

        // Dark semantic callout pairs (warning / info / success)
        $this->assertTrue(Color::isTextContrastRatioAccessible('#fbbf24', '#171409'));
        $this->assertTrue(Color::isTextContrastRatioAccessible('#7db7ff', '#0d172a'));
        $this->assertTrue(Color::isTextContrastRatioAccessible('#34d399', '#0b1a1b'));

        // Light mode primary button, hover, and sidebar active pairs
        $this->assertTrue(Color::isTextContrastRatioAccessible($primary[600], '#ffffff'));
        $this->assertTrue(Color::isTextContrastRatioAccessible($primary[700], '#ffffff'));
        $this->assertTrue(Color::isTextContrastRatioAccessible($primary[600], $primary[100]));

        // Secondary / Clinical Emerald pairs (light & dark)
        $this->assertTrue(Color::isTextContrastRatioAccessible($secondary[600], '#ffffff'));
        $this->assertTrue(Color::isTextContrastRatioAccessible($secondary[500], '#0f172a'));
        $this->assertTrue(Color::isTextContrastRatioAccessible($secondary[800], $secondary[100]));
        $this->assertTrue(Color::isTextContrastRatioAccessible($secondary[200], $secondary[950]));
    }

    public function test_login_and_dashboard_render_brand_tokens_and_logo(): void
    {
        $loginResponse = $this->get('/admin/login')->assertOk();
        $loginResponse->assertSee('data-rse-brand-tokens', false);
        $loginResponse->assertSee('#14b8a6', false);
        $loginResponse->assertSee('web-icon.webp', false);
        $loginResponse->assertSee('RS Elisabeth');
        $loginResponse->assertSee('rse-login-help-note', false);
        $loginResponse->assertDontSee('data-rse-locale-switcher', false);

        $this->get('/admin/recovery-login')->assertNotFound();

        $user = User::where('email', 'marketing@rs-elisabeth.com')->firstOrFail();
        $user->update(['must_change_password' => false]);

        $dashboardResponse = $this->actingAs($user)->get('/admin')->assertOk();
        $dashboardResponse->assertSee('data-rse-brand-tokens', false);
        $dashboardResponse->assertSee('rse-brand-lockup', false);
        $dashboardResponse->assertSee('web-icon.webp', false);
        $dashboardResponse->assertSee('data-rse-topbar-breadcrumb', false);
        $dashboardResponse->assertDontSee('fi-wi-filament-info', false);
    }

    public function test_custom_views_use_brand_tokens_instead_of_legacy_navy_or_hardcoded_amber_accents(): void
    {
        $viewsWithoutHardcodedAccents = [
            resource_path('views/filament/pages/dashboard.blade.php'),
            resource_path('views/filament/widgets/dashboard-action-strip-widget.blade.php'),
            resource_path('views/filament/widgets/dashboard-kpi-overview-widget.blade.php'),
            resource_path('views/filament/widgets/dashboard-recent-activity-widget.blade.php'),
            resource_path('views/filament/widgets/questionnaire-satisfaction-chart-widget.blade.php'),
            resource_path('views/filament/widgets/patient-voice-workspace-widget.blade.php'),
            resource_path('views/filament/widgets/dynamic-feedback-overview-widget.blade.php'),
            resource_path('views/filament/pages/system-monitor-page.blade.php'),
            resource_path('views/filament/pages/partials/audit-log-metadata-modal.blade.php'),
            resource_path('views/filament/resources/dynamic-forms/pages/analytics.blade.php'),
            resource_path('views/filament/resources/dynamic-forms/components/live-preview.blade.php'),
            resource_path('views/filament/resources/dynamic-forms/components/logic-flow-map.blade.php'),
            resource_path('views/filament/resources/dynamic-forms/components/logic-guide.blade.php'),
            resource_path('views/filament/resources/dynamic-forms/components/share-modal.blade.php'),
            resource_path('views/filament/resources/dynamic-form-submissions/pages/view-submission.blade.php'),
            resource_path('views/filament/resources/dynamic-forms/styles/wizard-builder-styles.blade.php'),
            resource_path('views/filament/resources/feedbacks/components/followup-timeline.blade.php'),
            resource_path('views/filament/resources/crm-leads/components/view-header.blade.php'),
            resource_path('views/filament/resources/crm-leads/components/pipeline-stepper.blade.php'),
            resource_path('views/filament/resources/crm-leads/components/activity-timeline.blade.php'),
            resource_path('views/filament/resources/crm-leads/components/attribution-fields.blade.php'),
            resource_path('views/filament/components/content-preview-modal.blade.php'),
            resource_path('views/filament/pages/auth/force-password-change.blade.php'),
        ];

        $forbiddenHexes = ['#095988', '#0d74b0', '#1997e6', '#b45309', '#fbbf24', '#d97706'];

        foreach ($viewsWithoutHardcodedAccents as $path) {
            $contents = strtolower((string) file_get_contents($path));

            foreach ($forbiddenHexes as $hex) {
                $this->assertStringNotContainsString(
                    $hex,
                    $contents,
                    "Found hardcoded legacy/amber hex {$hex} in {$path}"
                );
            }
        }
    }
}
