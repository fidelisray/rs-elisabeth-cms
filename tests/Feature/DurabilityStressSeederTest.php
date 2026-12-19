<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CrmLead;
use App\Models\DynamicForm;
use App\Models\DynamicFormSubmission;
use App\Models\Feedback;
use App\Models\News;
use App\Models\Promotion;
use App\Models\QuestionnaireResponse;
use App\Models\SiteTheme;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DurabilityStressSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class DurabilityStressSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        putenv('ALLOW_DURABILITY_SEED');
        putenv('DURABILITY_SCALE');
        unset($_ENV['ALLOW_DURABILITY_SEED'], $_ENV['DURABILITY_SCALE'], $_SERVER['ALLOW_DURABILITY_SEED'], $_SERVER['DURABILITY_SCALE']);

        parent::tearDown();
    }

    public function test_durability_seeder_refuses_to_run_without_explicit_opt_in_env(): void
    {
        putenv('ALLOW_DURABILITY_SEED');
        unset($_ENV['ALLOW_DURABILITY_SEED'], $_SERVER['ALLOW_DURABILITY_SEED']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ALLOW_DURABILITY_SEED=1');

        (new DurabilityStressSeeder)->run();
    }

    public function test_database_seeder_does_not_invoke_durability_stress_seeder(): void
    {
        $source = (string) file_get_contents(database_path('seeders/DatabaseSeeder.php'));

        $this->assertStringNotContainsString('DurabilityStressSeeder', $source);
        $this->assertSame(0, News::count());
    }

    public function test_durability_seeder_populates_all_modules_and_preserves_schema_invariants(): void
    {
        config(['filesystems.media_disk' => 'media-test']);
        Storage::fake('media-test');

        $this->seed(DatabaseSeeder::class);

        putenv('ALLOW_DURABILITY_SEED=1');
        putenv('DURABILITY_SCALE=0.02');
        $_ENV['ALLOW_DURABILITY_SEED'] = '1';
        $_ENV['DURABILITY_SCALE'] = '0.02';

        $this->artisan('db:seed', ['--class' => DurabilityStressSeeder::class, '--force' => true])
            ->assertExitCode(0);

        $this->assertGreaterThanOrEqual(6, News::withTrashed()->count());
        $this->assertSame(1, Promotion::query()->where('is_featured', true)->count());
        $this->assertSame(1, SiteTheme::query()->where('is_active', true)->count());
        $this->assertGreaterThanOrEqual(6, Feedback::count());
        $this->assertGreaterThanOrEqual(12, QuestionnaireResponse::count());
        $this->assertSame(0, QuestionnaireResponse::whereNull('submitted_at')->count());
        $this->assertGreaterThanOrEqual(6, CrmLead::count());
        $this->assertSame(
            0,
            DB::table('crm_leads')
                ->where('source_type', 'general')
                ->whereNotNull('source_id')
                ->count()
        );
        $this->assertSame(
            0,
            DB::table('crm_leads')
                ->where('source_type', '!=', 'general')
                ->whereNotNull('lead_topic_id')
                ->count()
        );
        $this->assertGreaterThanOrEqual(3, DynamicForm::count());
        $this->assertGreaterThanOrEqual(8, DynamicFormSubmission::count());
        $this->assertGreaterThan(0, DB::table('dynamic_form_submission_answers')->count());
        $this->assertSame(36, DB::table('questionnaire_monthly_baselines')->count());
    }
}
