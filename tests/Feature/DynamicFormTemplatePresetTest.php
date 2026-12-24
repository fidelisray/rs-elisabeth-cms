<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DynamicFormStatus;
use App\Filament\Resources\DynamicForms\Pages\CreateDynamicForm;
use App\Filament\Resources\DynamicForms\Pages\ListDynamicForms;
use App\Models\DynamicForm;
use App\Models\User;
use App\Services\DynamicForm\DynamicFormLogicEvaluator;
use App\Services\DynamicForm\DynamicFormTemplateCatalog;
use App\Services\DynamicForm\DynamicFormVersionService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class DynamicFormTemplatePresetTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    private User $marketing;

    private User $staffIt;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedDefaultTestUsersAndRoles();
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);

        $this->marketing = User::where('email', 'marketing@rs-elisabeth.com')->firstOrFail();
        $this->staffIt = User::where('email', 'it@rs-elisabeth.com')->firstOrFail();

        foreach ([$this->marketing, $this->staffIt] as $user) {
            $user->update(['must_change_password' => false]);
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_all_four_hospital_templates_pass_logic_validation_in_both_indonesian_and_english(): void
    {
        $catalog = app(DynamicFormTemplateCatalog::class);
        $evaluator = app(DynamicFormLogicEvaluator::class);
        $versionService = app(DynamicFormVersionService::class);

        $keys = array_keys($catalog->catalogMetadata());
        $this->assertCount(4, $keys);

        foreach ($keys as $key) {
            foreach (['id', 'en'] as $locale) {
                $prefill = $catalog->buildWizardPrefill($key, $locale);
                $this->assertNotNull($prefill, "Template {$key} ({$locale}) returned null.");
                $this->assertSame($locale, $prefill['locale']);
                $this->assertNotEmpty($prefill['sections']);
                $this->assertNotEmpty($prefill['logic_config']['visibility_rules']);

                $this->assertSame([], $evaluator->validateUniqueRawKeys($prefill['sections']), "Duplicate keys in {$key} ({$locale})");
                $this->assertSame([], $evaluator->validateRawLogicConfig($prefill['logic_config']), "Invalid raw logic in {$key} ({$locale})");

                $merged = $versionService->mergeLogicConfigIntoSections($prefill['sections'], $prefill['logic_config']);
                $this->assertSame([], $evaluator->validateSchemaLogic($merged), "Invalid merged schema logic in {$key} ({$locale})");
            }
        }
    }

    public function test_unique_token_and_internal_slug_generation_avoids_collisions_including_soft_deleted_forms(): void
    {
        $existing = DynamicForm::create([
            'title' => 'Pendaftaran Seminar Kesehatan RS St. Elisabeth',
            'mode' => 'questionnaire',
            'locale' => 'id',
            'status' => DynamicFormStatus::Draft,
        ]);
        $existing->delete();

        $prefill = app(DynamicFormTemplateCatalog::class)
            ->buildWizardPrefill(DynamicFormTemplateCatalog::EVENT_REGISTRATION, 'id');

        $this->assertNotNull($prefill);
        $this->assertArrayNotHasKey('slug', $prefill);
        $this->assertFalse($prefill['is_public_listed']);
    }

    public function test_list_dynamic_forms_modal_and_create_wizard_prefill_allow_saving_from_template(): void
    {
        // Staff IT (read-only DynamicForm) tidak melihat tombol Buat dari Template
        $this->actingAs($this->staffIt);
        Livewire::test(ListDynamicForms::class)->assertActionHidden('createFromTemplate');

        // Marketing melihat tombol Buat dari Template & dapat memuat prefill ke CreateDynamicForm
        $this->actingAs($this->marketing);
        Livewire::test(ListDynamicForms::class)
            ->assertActionVisible('createFromTemplate')
            ->callAction('createFromTemplate', [
                'template' => DynamicFormTemplateCatalog::MCU_INTEREST,
                'locale' => 'id',
            ])
            ->assertRedirect();

        Livewire::withQueryParams([
            'template' => DynamicFormTemplateCatalog::MCU_INTEREST,
            'locale' => 'id',
        ])
            ->test(CreateDynamicForm::class)
            ->assertSet('data.locale', 'id')
            ->set('data.publish_now', true)
            ->call('create')
            ->assertHasNoFormErrors();

        $created = DynamicForm::where('title', 'Formulir Minat Paket Medical Check-Up (MCU)')->first();
        $this->assertNotNull($created);
        $this->assertSame(DynamicForm::PUBLIC_TOKEN_LENGTH, strlen((string) $created->public_token));
        $this->assertSame($this->marketing->id, $created->created_by_user_id);
        $this->assertFalse($created->is_public_listed);
        $this->assertSame(DynamicFormStatus::Published, $created->status);
        $this->assertNotNull($created->published_version_id);
        $this->assertSame(2, $created->publishedVersion->sections()->count());
    }
}
