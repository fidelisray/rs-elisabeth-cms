<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Filament\Resources\DynamicForms\DynamicFormResource;
use App\Filament\Resources\DynamicForms\Pages\CreateDynamicForm;
use App\Filament\Resources\DynamicForms\Pages\EditDynamicForm;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\UserResource;
use App\Models\Article;
use App\Models\DynamicForm;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class PanelResourceRedirectTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    private User $superAdmin;

    private User $marketing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedDefaultTestUsersAndRoles();
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);

        $this->superAdmin = User::where('email', 'admin@rs-elisabeth.com')->firstOrFail();
        $this->marketing = User::where('email', 'marketing@rs-elisabeth.com')->firstOrFail();

        foreach ([$this->superAdmin, $this->marketing] as $user) {
            $user->update(['must_change_password' => false]);
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        Config::set('web_frontend.webhook_url', '');
    }

    public function test_admin_panel_defaults_resource_create_and_edit_redirects_to_index(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertSame('index', $panel->getResourceCreatePageRedirect());
        $this->assertSame('index', $panel->getResourceEditPageRedirect());
    }

    public function test_article_create_and_edit_redirect_to_index_while_create_another_stays_on_create(): void
    {
        Storage::fake((string) config('filesystems.media_disk', 's3'));
        $this->actingAs($this->marketing);

        Livewire::test(CreateArticle::class)
            ->fillForm([
                'title' => [
                    'id' => 'Panduan Tidur Sehat',
                    'en' => 'Healthy Sleep Guide',
                ],
                'slug' => [
                    'id' => 'panduan-tidur-sehat',
                    'en' => 'healthy-sleep-guide',
                ],
                'tags' => [
                    'id' => 'Kesehatan',
                    'en' => 'Health',
                ],
                'shorts' => [
                    'id' => 'Ringkasan panduan tidur sehat.',
                    'en' => 'Summary of healthy sleep guide.',
                ],
                'content' => [
                    'id' => '<p>Konten artikel lengkap Bahasa Indonesia.</p>',
                    'en' => '<p>Full English article content.</p>',
                ],
                'author' => 'Tim Edukasi RS',
                'image_path' => UploadedFile::fake()->image('sleep.png', 160, 90),
                'is_active' => false,
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(ArticleResource::getUrl('index'));

        $article = Article::query()->latest('id')->firstOrFail();

        Livewire::test(CreateArticle::class)
            ->fillForm([
                'title' => [
                    'id' => 'Panduan Gizi Seimbang',
                    'en' => 'Balanced Nutrition Guide',
                ],
                'slug' => [
                    'id' => 'panduan-gizi-seimbang',
                    'en' => 'balanced-nutrition-guide',
                ],
                'tags' => [
                    'id' => 'Gizi',
                    'en' => 'Nutrition',
                ],
                'shorts' => [
                    'id' => 'Ringkasan panduan gizi seimbang.',
                    'en' => 'Summary of balanced nutrition guide.',
                ],
                'content' => [
                    'id' => '<p>Konten artikel gizi lengkap.</p>',
                    'en' => '<p>Full nutrition article content.</p>',
                ],
                'author' => 'Tim Gizi RS',
                'image_path' => UploadedFile::fake()->image('nutrition.png', 160, 90),
                'is_active' => false,
            ])
            ->call('createAnother')
            ->assertHasNoFormErrors()
            ->assertNoRedirect();

        $this->assertSame(2, Article::count());

        Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
            ->fillForm([
                'author' => 'Tim Edukasi RS Revisi',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(ArticleResource::getUrl('index'));
    }

    public function test_user_and_role_create_and_edit_redirect_to_index(): void
    {
        $this->actingAs($this->superAdmin);
        $marketingRole = Role::findByName('marketing', Role::DEFAULT_GUARD);

        Livewire::test(CreateRole::class)
            ->fillForm([
                'name' => 'redirect_auditor',
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(RoleResource::getUrl('index'));

        $createdRole = Role::where('name', 'redirect_auditor')->firstOrFail();

        Livewire::test(EditRole::class, ['record' => $createdRole->getRouteKey()])
            ->fillForm([
                'name' => 'redirect_auditor_updated',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(RoleResource::getUrl('index'));

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Staf Redirect Test',
                'email' => 'redirect.staff@rs-elisabeth.com',
                'roles' => $marketingRole->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(UserResource::getUrl('index'));

        $createdUser = User::where('email', 'redirect.staff@rs-elisabeth.com')->firstOrFail();

        Livewire::test(EditUser::class, ['record' => $createdUser->getRouteKey()])
            ->fillForm([
                'name' => 'Staf Redirect Test Revisi',
                'email' => $createdUser->email,
                'roles' => $marketingRole->id,
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(UserResource::getUrl('index'));
    }

    public function test_dynamic_form_create_redirects_to_view_and_edit_redirects_to_index(): void
    {
        $this->actingAs($this->marketing);

        Livewire::test(CreateDynamicForm::class)
            ->fillForm([
                'title' => 'Survei Rawat Jalan Redirect',
                'slug' => 'survei-rawat-jalan-redirect',
                'mode' => DynamicFormMode::Questionnaire->value,
                'locale' => 'id',
                'sections' => [
                    [
                        'section_key' => 'sec_awal',
                        'title' => 'Bagian Awal',
                        'fields' => [
                            [
                                'field_key' => 'nilai',
                                'type' => 'rating',
                                'label' => 'Penilaian Layanan',
                                'is_required' => true,
                                'options' => ['max_stars' => 5, 'icon' => 'star'],
                            ],
                        ],
                    ],
                ],
                'logic_config' => [
                    'section_jumps' => [],
                    'choice_jumps' => [],
                    'visibility_rules' => [],
                ],
                'allow_multiple_submissions' => true,
                'publish_now' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $created = DynamicForm::where('slug', 'survei-rawat-jalan-redirect')->firstOrFail();
        $this->assertSame(DynamicFormStatus::Published, $created->status);

        // Verifikasi exact target URL redirect pada CreateDynamicForm menuju ViewDynamicForm
        Livewire::test(CreateDynamicForm::class)
            ->fillForm([
                'title' => 'Survei Rawat Inap Redirect',
                'slug' => 'survei-rawat-inap-redirect',
                'mode' => DynamicFormMode::Questionnaire->value,
                'locale' => 'id',
                'sections' => [
                    [
                        'section_key' => 'sec_awal',
                        'title' => 'Bagian Awal',
                        'fields' => [
                            [
                                'field_key' => 'nilai',
                                'type' => 'rating',
                                'label' => 'Penilaian Kamar',
                                'is_required' => true,
                                'options' => ['max_stars' => 5, 'icon' => 'star'],
                            ],
                        ],
                    ],
                ],
                'logic_config' => [
                    'section_jumps' => [],
                    'choice_jumps' => [],
                    'visibility_rules' => [],
                ],
                'allow_multiple_submissions' => true,
                'publish_now' => false,
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(DynamicFormResource::getUrl('view', [
                'record' => DynamicForm::where('slug', 'survei-rawat-inap-redirect')->firstOrFail(),
            ]));

        // Verifikasi EditDynamicForm mengarah kembali ke Index
        Livewire::test(EditDynamicForm::class, ['record' => $created->getRouteKey()])
            ->fillForm([
                'title' => 'Survei Rawat Jalan Redirect Revisi',
                'slug' => 'survei-rawat-jalan-redirect',
                'mode' => DynamicFormMode::Questionnaire->value,
                'locale' => 'id',
                'sections' => [
                    [
                        'section_key' => 'sec_awal',
                        'title' => 'Bagian Awal',
                        'fields' => [
                            [
                                'field_key' => 'nilai',
                                'type' => 'rating',
                                'label' => 'Penilaian Layanan',
                                'is_required' => true,
                                'options' => ['max_stars' => 5, 'icon' => 'star'],
                            ],
                        ],
                    ],
                ],
                'is_public_listed' => false,
                'publish_now' => true,
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(DynamicFormResource::getUrl('index'));
    }

    public function test_dynamic_form_create_falls_back_to_index_when_user_lacks_view_permission(): void
    {
        $createOnlyRole = Role::firstOrCreate([
            'name' => 'dynamic_form_creator_only',
            'guard_name' => Role::DEFAULT_GUARD,
        ]);
        $createOnlyRole->syncPermissions([
            Permission::findByName('ViewAny:DynamicForm', Role::DEFAULT_GUARD),
            Permission::findByName('Create:DynamicForm', Role::DEFAULT_GUARD),
        ]);

        $creator = User::factory()->create([
            'must_change_password' => false,
            'is_active' => true,
        ]);
        $creator->assignRole($createOnlyRole);

        $this->actingAs($creator);

        Livewire::test(CreateDynamicForm::class)
            ->fillForm([
                'title' => 'Survei Tanpa Izin View',
                'slug' => 'survei-tanpa-izin-view',
                'mode' => DynamicFormMode::Questionnaire->value,
                'locale' => 'id',
                'sections' => [
                    [
                        'section_key' => 'sec_awal',
                        'title' => 'Bagian Awal',
                        'fields' => [
                            [
                                'field_key' => 'pesan',
                                'type' => 'short_text',
                                'label' => 'Pesan Singkat',
                                'is_required' => true,
                            ],
                        ],
                    ],
                ],
                'logic_config' => [
                    'section_jumps' => [],
                    'choice_jumps' => [],
                    'visibility_rules' => [],
                ],
                'allow_multiple_submissions' => true,
                'publish_now' => false,
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(DynamicFormResource::getUrl('index'));
    }
}
