<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\HardDeleteContent;
use App\Enums\SiteThemePreset;
use App\Filament\Resources\SiteThemes\Pages\CreateSiteTheme;
use App\Filament\Resources\SiteThemes\Pages\EditSiteTheme;
use App\Filament\Resources\SiteThemes\Pages\ListSiteThemes;
use App\Jobs\SendCacheInvalidationWebhookJob;
use App\Models\AuditLog;
use App\Models\SiteTheme;
use App\Models\User;
use App\Services\ContentPreviewService;
use Filament\Facades\Filament;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;
use Tests\Traits\GeneratesHmacHeaders;

class SiteThemeTest extends TestCase
{
    use GeneratesHmacHeaders;
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    private User $superAdmin;

    private User $marketing;

    private User $staffIt;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('cms_api.clients.TESTING-APP', 'TESTING-SECRET-12345');
        Config::set('filesystems.media_disk', 'media-test');
        Config::set('web_frontend.public_url', 'https://rs-elisabeth.test');
        Config::set('web_frontend.preview_secret', 'preview-hmac-secret-test-key');
        Config::set('web_frontend.preview_ttl_minutes', 15);
        Storage::fake('media-test');

        $this->seedDefaultTestUsersAndRoles();
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);

        $this->superAdmin = User::where('email', 'admin@rs-elisabeth.com')->firstOrFail();
        $this->marketing = User::where('email', 'marketing@rs-elisabeth.com')->firstOrFail();
        $this->staffIt = User::where('email', 'it@rs-elisabeth.com')->firstOrFail();

        foreach ([$this->superAdmin, $this->marketing, $this->staffIt] as $user) {
            $user->update(['must_change_password' => false]);
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_marketing_can_create_edit_and_soft_delete_site_theme_via_filament(): void
    {
        Bus::fake([SendCacheInvalidationWebhookJob::class]);
        $this->actingAs($this->marketing);

        Livewire::test(CreateSiteTheme::class)
            ->fillForm([
                'name' => 'Natal 2026 - Classic Festive',
                'theme_key' => SiteThemePreset::Christmas->value,
                'campaign_version' => 'christmas-2026-v1',
                'is_active' => true,
                'starts_at' => '2026-12-01 00:00:00',
                'ends_at' => '2027-01-05 23:59:00',
                'snow_enabled' => true,
                'ornaments_enabled' => true,
                'greeting_modal_enabled' => true,
                'greeting_title' => [
                    'id' => 'Selamat Natal 2026',
                    'en' => 'Merry Christmas 2026',
                ],
                'greeting_frequency_hours' => 24,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $theme = SiteTheme::query()->where('name', 'Natal 2026 - Classic Festive')->firstOrFail();
        $this->assertTrue($theme->is_active);
        $this->assertSame('christmas', $theme->theme_key);
        $this->assertSame('Selamat Natal 2026', $theme->localizedPair('greeting_title')['id']);
        $this->assertSame($this->marketing->id, $theme->created_by_user_id);

        Bus::assertDispatched(SendCacheInvalidationWebhookJob::class, static function (SendCacheInvalidationWebhookJob $job): bool {
            return $job->module === 'site_themes' && $job->event === 'content.created';
        });

        Livewire::test(EditSiteTheme::class, ['record' => $theme->getRouteKey()])
            ->assertActionVisible('previewOnWeb')
            ->assertActionVisible('bumpCampaignVersion')
            ->fillForm([
                'snow_enabled' => false,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($theme->fresh()->snow_enabled);

        $this->assertTrue($theme->delete());
        $this->assertSoftDeleted('site_themes', ['id' => $theme->id]);

        $trashed = SiteTheme::withTrashed()->findOrFail($theme->id);
        $this->assertFalse($this->marketing->can('restore', $trashed));
        $this->assertFalse($this->marketing->can('forceDelete', $trashed));
    }

    public function test_all_six_presets_are_implemented_while_invalid_theme_key_is_rejected(): void
    {
        $this->actingAs($this->superAdmin);

        $this->assertSame(SiteThemePreset::allValues(), SiteThemePreset::implementedValues());
        foreach (SiteThemePreset::cases() as $preset) {
            $this->assertTrue($preset->isImplemented());
            $this->assertStringNotContainsString('Segera Hadir', $preset->dropdownLabel());
        }

        // Valid new preset (Ramadan) succeeds via Filament and is served by public API
        Livewire::test(CreateSiteTheme::class)
            ->fillForm([
                'name' => 'Ramadan 2027 - Deep Emerald',
                'theme_key' => SiteThemePreset::Ramadan->value,
                'campaign_version' => 'ramadan-2027-v1',
                'is_active' => true,
                'snow_enabled' => true,
                'ornaments_enabled' => true,
                'greeting_modal_enabled' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->withHmac()
            ->getJson('/api/v1/cms/site-theme')
            ->assertOk()
            ->assertJsonPath('data.theme_key', SiteThemePreset::Ramadan->value)
            ->assertJsonPath('data.campaign_version', 'ramadan-2027-v1');

        // Unknown theme_key is still rejected by Filament form and model guard
        Livewire::test(CreateSiteTheme::class)
            ->fillForm([
                'name' => 'Preset Tidak Dikenal',
                'theme_key' => 'unknown_holiday',
                'campaign_version' => 'unknown-2027-v1',
                'is_active' => false,
            ])
            ->call('create')
            ->assertHasFormErrors(['theme_key']);

        $this->expectException(ValidationException::class);
        SiteTheme::create([
            'name' => 'Bypass Preset Guard',
            'theme_key' => 'unknown_holiday',
            'campaign_version' => 'unknown-2027-v2',
            'is_active' => false,
        ]);
    }

    public function test_overlapping_active_schedules_are_blocked_while_non_overlapping_and_drafts_are_allowed(): void
    {
        $this->actingAs($this->superAdmin);

        $first = SiteTheme::factory()->active(
            Carbon::parse('2026-12-01 00:00:00', 'Asia/Jakarta'),
            Carbon::parse('2026-12-31 23:59:00', 'Asia/Jakarta')
        )->create(['name' => 'Natal Desember 2026']);

        // Overlapping active schedule is rejected in Filament form
        Livewire::test(CreateSiteTheme::class)
            ->fillForm([
                'name' => 'Kampanye Bentrok',
                'theme_key' => SiteThemePreset::Christmas->value,
                'campaign_version' => 'christmas-conflict-v1',
                'is_active' => true,
                'starts_at' => '2026-12-20 00:00:00',
                'ends_at' => '2027-01-10 23:59:00',
            ])
            ->call('create')
            ->assertHasFormErrors(['is_active']);

        // Draft with same overlapping dates IS allowed
        Livewire::test(CreateSiteTheme::class)
            ->fillForm([
                'name' => 'Draf Cadangan Desember',
                'theme_key' => SiteThemePreset::Christmas->value,
                'campaign_version' => 'christmas-draft-v1',
                'is_active' => false,
                'starts_at' => '2026-12-20 00:00:00',
                'ends_at' => '2027-01-10 23:59:00',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        // Separate non-overlapping future active schedule IS allowed
        Livewire::test(CreateSiteTheme::class)
            ->fillForm([
                'name' => 'Natal Januari 2027',
                'theme_key' => SiteThemePreset::Christmas->value,
                'campaign_version' => 'christmas-2027-v1',
                'is_active' => true,
                'starts_at' => '2027-01-02 00:00:00',
                'ends_at' => '2027-01-10 23:59:00',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(3, SiteTheme::count());

        // Open-ended active schedule conflicts with existing active schedule at model layer
        $this->expectException(ValidationException::class);
        SiteTheme::create([
            'name' => 'Aktif Tanpa Batas',
            'theme_key' => SiteThemePreset::Christmas->value,
            'campaign_version' => 'christmas-open-v1',
            'is_active' => true,
            'starts_at' => null,
            'ends_at' => null,
        ]);

        $this->assertModelExists($first);
    }

    public function test_reset_to_default_kill_switch_deactivates_only_currently_live_theme_and_dispatches_webhook(): void
    {
        $now = Carbon::parse('2026-12-15 10:00:00', 'Asia/Jakarta');
        $this->travelTo($now);

        $liveTheme = SiteTheme::factory()->active(
            $now->copy()->subDays(5),
            $now->copy()->addDays(15)
        )->create(['name' => 'Natal Sedang Tayang']);

        $futureTheme = SiteTheme::factory()->scheduled(
            $now->copy()->addDays(20),
            $now->copy()->addDays(30)
        )->create(['name' => 'Jadwal Masa Depan']);

        Bus::fake([SendCacheInvalidationWebhookJob::class]);
        $this->actingAs($this->marketing);

        Livewire::test(ListSiteThemes::class)
            ->assertActionVisible('resetToDefault')
            ->callAction('resetToDefault')
            ->assertNotified();

        $this->assertFalse($liveTheme->fresh()->is_active);
        $this->assertTrue($futureTheme->fresh()->is_active);

        Bus::assertDispatchedTimes(SendCacheInvalidationWebhookJob::class, 1);
        Bus::assertDispatched(SendCacheInvalidationWebhookJob::class, static fn (SendCacheInvalidationWebhookJob $job): bool => $job->module === 'site_themes');

        $audit = AuditLog::query()->where('action', 'site_theme.reset_to_default')->firstOrFail();
        $this->assertSame(1, $audit->metadata['deactivated_count']);
        $this->assertSame([$liveTheme->id], $audit->metadata['theme_ids']);

        // Kill-switch automatically hides once no theme is currently live
        Livewire::test(ListSiteThemes::class)
            ->assertActionHidden('resetToDefault');
    }

    public function test_bump_campaign_version_increments_version_writes_audit_and_dispatches_webhook(): void
    {
        $theme = SiteTheme::factory()->active()->create([
            'name' => 'Natal 2026',
            'campaign_version' => 'christmas-2026-v1',
        ]);

        Bus::fake([SendCacheInvalidationWebhookJob::class]);
        $this->actingAs($this->marketing);

        Livewire::test(ListSiteThemes::class)
            ->callTableAction('bumpCampaignVersion', $theme)
            ->assertNotified();

        $this->assertSame('christmas-2026-v2', $theme->fresh()->campaign_version);
        Bus::assertDispatched(SendCacheInvalidationWebhookJob::class, static fn (SendCacheInvalidationWebhookJob $job): bool => $job->module === 'site_themes');

        $audit = AuditLog::query()->where('action', 'site_theme.campaign_version_bumped')->firstOrFail();
        $this->assertSame('christmas-2026-v1', $audit->metadata['previous_version']);
        $this->assertSame('christmas-2026-v2', $audit->metadata['new_version']);
    }

    public function test_site_theme_signed_preview_always_generates_multi_page_token_and_serves_api_payload(): void
    {
        $now = Carbon::parse('2026-12-15 10:00:00', 'Asia/Jakarta');
        $this->travelTo($now);

        $liveTheme = SiteTheme::factory()->active($now->copy()->subDay(), $now->copy()->addDays(10))->create();
        $draftTheme = SiteTheme::factory()->create(['is_active' => false]);

        $service = app(ContentPreviewService::class);

        foreach ([
            [$liveTheme, 'published', false],
            [$draftTheme, 'draft', true],
        ] as [$record, $expectedState, $expectedIsDraft]) {
            $link = $service->buildPreviewLink('site_themes', $record, 'id', $now);

            $this->assertSame($expectedState, $link['publication_state']);
            $this->assertSame($expectedIsDraft, $link['is_draft']);
            $this->assertStringContainsString('/preview?', (string) $link['url']);

            parse_str((string) parse_url((string) $link['url'], PHP_URL_QUERY), $queryParams);
            $this->assertSame('site_themes', $queryParams['module'] ?? null);
            $this->assertSame('home', $queryParams['page'] ?? null);
            $token = (string) ($queryParams['token'] ?? '');
            $this->assertNotSame('', $token);

            $response = $this->withHmac()
                ->getJson("/api/v1/cms/preview/site_themes/{$record->id}?token=".urlencode($token).'&lang=id');

            $response->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertJsonPath('data.id', $record->id)
                ->assertJsonPath('data.theme_key', 'christmas')
                ->assertJsonPath('meta.is_preview', true)
                ->assertJsonPath('meta.module', 'site_themes')
                ->assertJsonPath('meta.publication_state', $expectedState);
        }

        // Failure modes: invalid token (403) and missing HMAC (401)
        $this->withHmac()
            ->getJson("/api/v1/cms/preview/site_themes/{$draftTheme->id}?token=invalid.token")
            ->assertForbidden();

        $signed = $service->signDraftToken('site_themes', $draftTheme->id, 'id', $now);
        $this->assertNotNull($signed);

        $this->flushHeaders()
            ->getJson("/api/v1/cms/preview/site_themes/{$draftTheme->id}?token=".urlencode($signed['token']))
            ->assertUnauthorized();
    }

    public function test_scheduled_publish_command_dispatches_webhook_once_on_theme_start_and_once_on_end(): void
    {
        $base = Carbon::parse('2026-12-01 08:00:00', 'Asia/Jakarta');
        $this->travelTo($base);

        $startsAt = $base->copy()->addMinutes(5);
        $endsAt = $base->copy()->addMinutes(15);

        $theme = SiteTheme::factory()->active($startsAt, $endsAt)->create();

        Queue::fake([SendCacheInvalidationWebhookJob::class]);

        // Pass starts_at
        $this->travelTo($startsAt->copy()->addMinute());
        $this->artisan('app:content:publish-scheduled')->assertSuccessful();

        Queue::assertPushed(SendCacheInvalidationWebhookJob::class, 1);
        $this->assertNotNull($theme->fresh()->start_notified_at);
        $this->assertNull($theme->fresh()->end_notified_at);

        // Idempotent re-run before ends_at sends nothing
        Queue::fake([SendCacheInvalidationWebhookJob::class]);
        $this->artisan('app:content:publish-scheduled')->assertSuccessful();
        Queue::assertNothingPushed();

        // Pass ends_at
        $this->travelTo($endsAt->copy()->addMinute());
        $this->artisan('app:content:publish-scheduled')->assertSuccessful();

        Queue::assertPushed(SendCacheInvalidationWebhookJob::class, 1);
        $this->assertNotNull($theme->fresh()->end_notified_at);

        // Idempotent re-run after ends_at sends nothing
        Queue::fake([SendCacheInvalidationWebhookJob::class]);
        $this->artisan('app:content:publish-scheduled')->assertSuccessful();
        Queue::assertNothingPushed();
    }

    public function test_super_admin_hard_delete_removes_theme_and_artwork_from_media_disk_while_it_staff_is_read_only(): void
    {
        $this->actingAs($this->staffIt);
        $this->get('/admin/site-themes')->assertOk();
        $this->get('/admin/site-themes/create')->assertForbidden();

        $this->actingAs($this->superAdmin);
        Storage::disk('media-test')->put('site-themes/natal-art.webp', 'binary-webp');
        $theme = SiteTheme::factory()->create([
            'greeting_artwork_path' => 'site-themes/natal-art.webp',
        ]);
        $theme->delete();

        $deleted = app(HardDeleteContent::class)->handle(SiteTheme::withTrashed()->findOrFail($theme->id));

        $this->assertTrue($deleted);
        $this->assertDatabaseMissing('site_themes', ['id' => $theme->id]);
        Storage::disk('media-test')->assertMissing('site-themes/natal-art.webp');
    }

    public function test_site_theme_form_uses_side_by_side_bilingual_fields_hover_hints_and_upload_helper_text(): void
    {
        $this->actingAs($this->marketing);

        $component = Livewire::test(CreateSiteTheme::class);
        $html = $component->html();
        $schema = $component->instance()->form;

        // 1. Tidak ada deskripsi Section, tab bahasa terpisah, placeholder Penghapusan, maupun jargon lama
        $this->assertStringNotContainsString('Hanya Super Admin yang dapat memulihkannya.', $html);
        $this->assertStringNotContainsString('greeting-locale-id', $html);
        $this->assertStringNotContainsString('Bawaan preset', $html);
        $this->assertStringNotContainsString('reduced motion', $html);
        $this->assertNull($schema->getComponentByStatePath('trash_notice', withHidden: true));

        $collectComponents = static function (array $items) use (&$collectComponents): array {
            $flat = [];
            foreach ($items as $item) {
                $flat[] = $item;
                foreach ($item->getChildSchemas(withHidden: true) as $childSchema) {
                    $flat = [...$flat, ...$collectComponents($childSchema->getComponents(withActions: false, withHidden: true))];
                }
            }

            return $flat;
        };

        $allComponents = $collectComponents($schema->getComponents(withActions: false, withHidden: true));
        foreach ($allComponents as $item) {
            $this->assertNotInstanceOf(Tabs::class, $item, 'SiteThemeForm should keep bilingual ID/EN fields side-by-side instead of tabs.');

            if ($item instanceof Section) {
                $this->assertNull($item->getDescription(), "Section [{$item->getHeading()}] should not render a verbose description.");
            }

            if ($item instanceof Field) {
                $belowContent = $item->getChildSchema(Field::BELOW_CONTENT_SCHEMA_KEY)?->getComponents(withActions: false, withHidden: true) ?? [];

                if ($item->getName() === 'greeting_artwork_path') {
                    $this->assertNotEmpty($belowContent, 'Artwork FileUpload must keep WebP helperText below the field.');
                    $this->assertNull($item->getHint(), 'Artwork FileUpload must not render a FieldInfoHint icon.');
                } else {
                    $this->assertEmpty($belowContent, "Field [{$item->getName()}] should not render permanent helper text.");
                }
            }
        }

        // 2. is_active, starts_at, ends_at tetap non-live(); theme_key & greeting_modal_enabled tetap live()
        $this->assertFalse($schema->getComponentByStatePath('is_active', withHidden: true)->isLive());
        $this->assertFalse($schema->getComponentByStatePath('starts_at', withHidden: true)->isLive());
        $this->assertFalse($schema->getComponentByStatePath('ends_at', withHidden: true)->isLive());
        $this->assertTrue($schema->getComponentByStatePath('theme_key', withHidden: true)->isLive());
        $this->assertTrue($schema->getComponentByStatePath('greeting_modal_enabled', withHidden: true)->isLive());

        // 3. 9 ikon info hover (delay 3000 ms, tanpa atribut title ganda), placeholder awam, tanpa field tombol CTA, & helper text upload WebP terender
        $this->assertSame(9, substr_count($html, 'data-rse-field-hint="1"'));
        $this->assertStringContainsString('data-rse-hide-delay="3000"', $html);
        $this->assertStringNotContainsString('title="Info:', $html);
        $this->assertStringNotContainsString('Tombol Aksi Popup', $html);
        $this->assertStringNotContainsString('Tujuan Tombol', $html);
        $this->assertStringNotContainsString('Tautan Tombol', $html);
        $this->assertStringNotContainsString('Teks Tombol', $html);
        $this->assertNull($schema->getComponentByStatePath('greeting_cta_url', withHidden: true));
        $this->assertNull($schema->getComponentByStatePath('greeting_cta_label.id', withHidden: true));
        $this->assertFalse(Schema::hasColumn('site_themes', 'greeting_cta_label'));
        $this->assertFalse(Schema::hasColumn('site_themes', 'greeting_cta_url'));
        $this->assertStringContainsString('aria-expanded', $html);
        $this->assertStringContainsString('role="note"', $html);
        $this->assertStringContainsString('Contoh: Tema Natal 2026', $html);
        $this->assertStringContainsString('Contoh: Selamat Hari Natal 2026', $html);
        $this->assertStringContainsString('Langsung tayang jika kosong', $html);
        $this->assertStringContainsString('resolusi ideal 960x540', $html);
        $this->assertStringContainsString('Label Atas (Indonesia)', $html);
        $this->assertStringContainsString('Label Atas (English)', $html);

        // 4. Mengisi 4 pasangan field side-by-side ID dan EN menyimpan pasangan dwibahasa secara utuh
        $component
            ->fillForm([
                'name' => 'Natal Side By Side',
                'theme_key' => SiteThemePreset::Christmas->value,
                'campaign_version' => 'christmas-side-v1',
                'is_active' => false,
                'greeting_modal_enabled' => true,
                'greeting_badge' => ['id' => 'Ucapan Natal RS', 'en' => 'RS Christmas Greeting'],
                'greeting_title' => ['id' => 'Selamat Natal', 'en' => 'Merry Christmas'],
                'greeting_message' => ['id' => 'Damai sejahtera bagi Anda.', 'en' => 'Peace and joy to you.'],
                'greeting_artwork_alt' => ['id' => 'Ilustrasi Natal', 'en' => 'Christmas artwork'],
                'greeting_frequency_hours' => 48,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $saved = SiteTheme::query()->where('name', 'Natal Side By Side')->firstOrFail();
        $this->assertSame(['id' => 'Ucapan Natal RS', 'en' => 'RS Christmas Greeting'], $saved->localizedPair('greeting_badge'));
        $this->assertSame(['id' => 'Selamat Natal', 'en' => 'Merry Christmas'], $saved->localizedPair('greeting_title'));
        $this->assertSame(['id' => 'Damai sejahtera bagi Anda.', 'en' => 'Peace and joy to you.'], $saved->localizedPair('greeting_message'));
        $this->assertSame(['id' => 'Ilustrasi Natal', 'en' => 'Christmas artwork'], $saved->localizedPair('greeting_artwork_alt'));
        $this->assertSame(48, $saved->greeting_frequency_hours);
    }
}
