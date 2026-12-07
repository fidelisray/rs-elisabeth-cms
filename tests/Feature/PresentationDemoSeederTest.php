<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\CrmLeadStatus;
use App\Models\CrmLead;
use App\Models\Feedback;
use App\Models\FeedbackFollowup;
use App\Models\LeadActivity;
use App\Models\QuestionnaireResponse;
use App\Services\FeedbackService;
use App\Services\QuestionnaireAnalyticsService;
use Database\Seeders\PresentationDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PresentationDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_presentation_demo_seeder_populates_all_modules_chart_periods_sla_states_and_crm_pipeline(): void
    {
        $this->artisan('demo:presentation-seed')
            ->assertSuccessful();

        // 1. Kuesioner Kepuasan Pasien: 240 total (RJ 84, RI 78, IGD 78)
        $this->assertSame(240, QuestionnaireResponse::query()->where('created_by', PresentationDemoSeeder::DEMO_MARKER)->count());
        $this->assertSame(84, QuestionnaireResponse::query()->where('questionnaire_type', 'rawat-jalan')->count());
        $this->assertSame(78, QuestionnaireResponse::query()->where('questionnaire_type', 'rawat-inap')->count());
        $this->assertSame(78, QuestionnaireResponse::query()->where('questionnaire_type', 'igd')->count());

        // Seluruh 4 periode grafik (day, week, month, year) dan seluruh unit memiliki data positif realistis tanpa seri kosong
        $analytics = app(QuestionnaireAnalyticsService::class);
        foreach (QuestionnaireAnalyticsService::PERIODS as $period) {
            $trend = $analytics->buildTrend(period: $period, unit: 'all', context: 'dashboard', bypassCache: true);

            $this->assertSame(3, $trend['summary']['active_units_count'], "Period {$period} must have all 3 active units.");
            $this->assertGreaterThan(0, $trend['summary']['total_responses'], "Period {$period} must have responses.");
            $this->assertNotNull($trend['summary']['overall_percent']);
            $this->assertGreaterThanOrEqual(75, $trend['summary']['overall_percent']);
            $this->assertLessThanOrEqual(98, $trend['summary']['overall_percent']);

            foreach (QuestionnaireAnalyticsService::UNIT_ORDER as $unit) {
                $unitSeries = $trend['series'][$unit];
                $this->assertGreaterThan(0, $unitSeries['total_responses'], "Unit {$unit} in period {$period} must have data.");
                $nonNullPoints = array_values(array_filter($unitSeries['percentages'], static fn (?int $pct): bool => $pct !== null));
                $this->assertSame(count($trend['labels']), count($nonNullPoints), "All buckets in {$period} for {$unit} should be populated.");
            }
        }

        // Breakdown 3 aspek tertinggi vs 3 aspek perlu perhatian tersedia di ketiga unit
        $feedbackService = app(FeedbackService::class);
        foreach (array_keys(QuestionnaireResponse::TYPES) as $unitType) {
            $breakdown = $feedbackService->getQuestionnaireAspectBreakdown($unitType);
            $this->assertCount(3, $breakdown['highest'], "Unit {$unitType} must return 3 highest aspects.");
            $this->assertCount(3, $breakdown['lowest'], "Unit {$unitType} must return 3 lowest aspects.");
            $this->assertGreaterThan($breakdown['lowest'][0]['percent'], $breakdown['highest'][0]['percent']);
        }

        // 2. Kritik & Saran: 40 tiket + kategori + timeline follow-up + seluruh 5 status SLA
        $this->assertSame(40, Feedback::query()->where('created_by', PresentationDemoSeeder::DEMO_MARKER)->count());
        $this->assertGreaterThanOrEqual(50, FeedbackFollowup::query()->count());

        $summary = $feedbackService->getFeedbackSummary();
        $this->assertSame(40, $summary['total']);
        $this->assertSame(5, $summary['baru']);
        $this->assertSame(9, $summary['diproses']);
        $this->assertSame(26, $summary['selesai']);
        $this->assertSame(3, $summary['sla_breached']);
        $this->assertSame(3, $summary['sla_approaching']);
        $this->assertSame(8, $summary['sla_on_track']);
        $this->assertSame(2, $summary['critical_open']);
        $this->assertSame(22, Feedback::query()->slaResolvedOnTime()->count());
        $this->assertSame(4, Feedback::query()->slaResolvedLate()->count());

        // 3. Prospek Pasien (CrmLead): 24 prospek lintas 5 tahap pipeline + LeadActivity
        $this->assertSame(24, CrmLead::query()->where('created_by', PresentationDemoSeeder::DEMO_MARKER)->count());
        $this->assertSame(5, CrmLead::query()->where('status', CrmLeadStatus::New->value)->count());
        $this->assertSame(5, CrmLead::query()->where('status', CrmLeadStatus::Contacted->value)->count());
        $this->assertSame(4, CrmLead::query()->where('status', CrmLeadStatus::Qualified->value)->count());
        $this->assertSame(7, CrmLead::query()->where('status', CrmLeadStatus::Converted->value)->count());
        $this->assertSame(3, CrmLead::query()->where('status', CrmLeadStatus::Closed->value)->count());
        $this->assertGreaterThan(24, LeadActivity::query()->count());
    }

    public function test_presentation_demo_seeder_is_idempotent_on_repeated_runs(): void
    {
        $this->artisan('demo:presentation-seed')->assertSuccessful();
        $this->artisan('demo:presentation-seed')->assertSuccessful();

        $this->assertSame(240, QuestionnaireResponse::query()->count());
        $this->assertSame(40, Feedback::query()->count());
        $this->assertSame(24, CrmLead::query()->count());
    }

    public function test_presentation_demo_commands_enforce_production_guard_and_allow_explicit_opt_in(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->artisan('demo:presentation-seed')->assertFailed();
            $this->assertSame(0, QuestionnaireResponse::query()->count());
            $this->assertSame(0, Feedback::query()->count());
            $this->assertSame(0, CrmLead::query()->count());

            $this->artisan('demo:presentation-seed', ['--allow-production' => true])->assertSuccessful();
            $this->assertSame(240, QuestionnaireResponse::query()->count());

            $this->artisan('demo:presentation-clear')->assertFailed();
            $this->assertSame(240, QuestionnaireResponse::query()->count());

            $this->artisan('demo:presentation-clear', ['--allow-production' => true])->assertSuccessful();
            $this->assertSame(0, QuestionnaireResponse::query()->count());
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_clear_command_soft_deletes_only_demo_data_and_preserves_real_records_while_supporting_reseed(): void
    {
        $realQuestionnaire = QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'igd',
            'created_by' => 'api_public',
        ]);
        $realFeedback = Feedback::factory()->create([
            'ticket_number' => 'FB-20261201-REAL01',
            'created_by' => 'api_public',
        ]);
        $realLead = CrmLead::factory()->create([
            'lead_code' => 'LD-20261201-REAL01',
            'created_by' => 'api_public',
        ]);

        $this->artisan('demo:presentation-seed')->assertSuccessful();
        $this->assertSame(241, QuestionnaireResponse::query()->count());
        $this->assertSame(41, Feedback::query()->count());
        $this->assertSame(25, CrmLead::query()->count());

        $this->artisan('demo:presentation-clear')->assertSuccessful();

        // Data asli 100% tetap aktif, data demo hilang dari query aktif (soft-deleted, patuh HardDeleteGuard)
        $this->assertSame(1, QuestionnaireResponse::query()->count());
        $this->assertSame(1, Feedback::query()->count());
        $this->assertSame(1, CrmLead::query()->count());
        $this->assertNotSoftDeleted($realQuestionnaire);
        $this->assertNotSoftDeleted($realFeedback);
        $this->assertNotSoftDeleted($realLead);

        // Mengisi ulang pasca-clear tetap sukses tanpa bentrok unique ticket_number / lead_code
        $this->artisan('demo:presentation-seed')->assertSuccessful();
        $this->assertSame(241, QuestionnaireResponse::query()->count());
        $this->assertSame(41, Feedback::query()->count());
        $this->assertSame(25, CrmLead::query()->count());
    }
}
