<?php

namespace Tests\Feature;

use App\Filament\Resources\RoomFacilities\Pages\CreateRoomFacility;
use App\Filament\Resources\RoomFacilities\Pages\EditRoomFacility;
use App\Jobs\SendCacheInvalidationWebhookJob;
use App\Models\RoomFacility;
use App\Models\User;
use App\Support\RoomNestedContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;
use Tests\Traits\GeneratesHmacHeaders;

class RoomNestedTranslationsTest extends TestCase
{
    use GeneratesHmacHeaders, RefreshDatabase, SeedsTestRolesAndUsers;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        config(['filesystems.media_disk' => 'media-test']);
        Storage::fake('media-test');
    }

    private function nested(): array
    {
        return [
            'amenities' => [
                ['group' => ['id' => 'Fasilitas Utama', 'en' => 'Primary Facilities'], 'items' => [
                    ['name' => ['id' => 'Tempat Tidur', 'en' => 'Bed'], 'value' => ['id' => 'Elektrik', 'en' => 'Electric'], 'show_in_comparison' => true],
                    ['name' => ['id' => 'Televisi', 'en' => 'Television'], 'value' => null, 'show_in_comparison' => false],
                ]],
                ['group' => ['id' => 'Fasilitas Tambahan', 'en' => 'Supplementary Facilities'], 'items' => [
                    ['name' => ['id' => 'Kursi', 'en' => 'Chair'], 'value' => ['id' => '', 'en' => ''], 'show_in_comparison' => false],
                ]],
            ],
            'highlight_tags' => [
                ['icon' => 'fa-solid fa-bed', 'label' => ['id' => 'Kamar Nyaman', 'en' => 'Comfortable Room']],
                ['icon' => 'fa-solid fa-tv', 'label' => ['id' => 'Hiburan', 'en' => 'Entertainment']],
            ],
            'whatsapp_text' => ['id' => 'Halo, mohon informasi kamar.', 'en' => 'Hello, please send room information.'],
        ];
    }

    private function actAsMarketing(): void
    {
        $this->seedDefaultTestUsersAndRoles();
        $user = User::where('email', 'marketing@rs-elisabeth.com')->firstOrFail();
        $user->update(['must_change_password' => false]);
        $this->actingAs($user);
    }

    private function createForm(?array $payload = null)
    {
        $this->actAsMarketing();
        $payload ??= $this->nested();
        $split = RoomNestedContent::splitAmenities($payload['amenities'] ?? []);

        return Livewire::test(CreateRoomFacility::class)->fillForm([
            'name.id' => 'Kamar Uji', 'slug.id' => 'kamar-uji', 'tagline.id' => 'Tagline ID', 'description.id' => 'Deskripsi ID',
            'name.en' => 'Test Room', 'slug.en' => 'test-room', 'tagline.en' => 'EN tagline', 'description.en' => 'EN description',
            'bed_count' => 1, 'max_companion' => 2,
            'image_path' => UploadedFile::fake()->image('room.png', 640, 360),
            'main_amenities' => $split['main'],
            'additional_amenities' => $split['additional'],
            'highlight_tags' => $payload['highlight_tags'],
            'whatsapp_text.id' => $payload['whatsapp_text']['id'] ?? null,
            'whatsapp_text.en' => $payload['whatsapp_text']['en'] ?? null,
            'is_active' => true,
        ]);
    }

    public function test_api_projects_nested_text_per_locale_without_exposing_translation_objects(): void
    {
        $room = RoomFacility::factory()->create([...$this->nested(), 'is_active' => true]);

        foreach (['en', 'id', 'en'] as $locale) {
            $response = $this->withHmac()->getJson('/api/v1/cms/room-facilities?lang='.$locale)->assertOk();
            $detail = $this->withHmac()->getJson('/api/v1/cms/room-facilities/'.$room->getTranslation('slug', $locale, false).'?lang='.$locale)->assertOk();
            $group = $locale === 'id' ? 'Fasilitas Utama' : 'Primary Facilities';
            $name = $locale === 'id' ? 'Tempat Tidur' : 'Bed';
            $value = $locale === 'id' ? 'Elektrik' : 'Electric';

            foreach ([[$response, 'data.0'], [$detail, 'data']] as [$result, $prefix]) {
                $result->assertJsonPath($prefix.'.amenities.0.group', $group)
                    ->assertJsonPath($prefix.'.amenities.0.items.0.name', $name)
                    ->assertJsonPath($prefix.'.amenities.0.items.0.value', $value)
                    ->assertJsonPath($prefix.'.amenities.0.items.0.show_in_comparison', true)
                    ->assertJsonPath($prefix.'.amenities.0.items.1.value', null)
                    ->assertJsonPath($prefix.'.highlight_tags.0.icon', 'fa-solid fa-bed')
                    ->assertJsonPath($prefix.'.highlight_tags.0.label', $this->nested()['highlight_tags'][0]['label'][$locale])
                    ->assertJsonPath($prefix.'.whatsapp_text', $this->nested()['whatsapp_text'][$locale]);
                $this->assertSame(['group', 'items'], array_keys($result->json($prefix.'.amenities.0')));
                $this->assertCount(2, $result->json($prefix.'.amenities'));
                $this->assertCount(2, $result->json($prefix.'.amenities.0.items'));
            }
        }

        $this->assertEquals($this->nested()['amenities'][0]['group'], $room->fresh()->amenities[0]['group']);
    }

    public function test_create_form_preserves_shared_structure_across_locale_switches_and_saves_both_languages(): void
    {
        $component = $this->createForm();
        $component->assertFormSet([
            'whatsapp_text.id' => $this->nested()['whatsapp_text']['id'],
            'whatsapp_text.en' => $this->nested()['whatsapp_text']['en'],
        ])->call('create')->assertHasNoFormErrors();

        $room = RoomFacility::query()->sole();
        $this->assertEquals($this->nested()['amenities'][0], $room->amenities[0]);
        $this->assertEquals($this->nested()['highlight_tags'], $room->highlight_tags);
        $this->assertEquals($this->nested()['whatsapp_text'], $room->getTranslations('whatsapp_text'));
        $this->assertNull($room->room_size);
        $this->assertSame('1', (string) $room->bed_count);
    }

    public static function invalidNestedValues(): array
    {
        return [
            'group-en-missing' => ['amenities.0.group.en', null],
            'group-id-whitespace' => ['amenities.0.group.id', '   '],
            'group-number' => ['amenities.0.group.en', 42],
            'item-name-en-missing' => ['amenities.0.items.0.name.en', null],
            'item-name-object' => ['amenities.0.items.0.name.en', ['bad' => 'value']],
            'item-value-partial' => ['amenities.0.items.0.value.en', null],
            'item-value-number' => ['amenities.0.items.0.value.en', 42],
            'missing-items' => ['amenities.0.items', []],
            'non-boolean-flag' => ['amenities.0.items.0.show_in_comparison', 'invalid'],
            'tag-label-en-missing' => ['highlight_tags.0.label.en', null],
            'tag-label-whitespace' => ['highlight_tags.0.label.id', '   '],
            'tag-icon-missing' => ['highlight_tags.0.icon', null],
            'legacy-group-string' => ['amenities.0.group', 'Fasilitas Lama'],
            'legacy-item-string' => ['amenities.0.items.0.name', 'Tempat Tidur'],
            'legacy-tag-string' => ['highlight_tags.0.label', 'Label Lama'],
            'unexpected-group-key' => ['amenities.0.group', ['id' => 'Grup', 'en' => 'Group', 'fr' => 'Autre']],
            'group-too-long' => ['amenities.0.group.en', str_repeat('A', 101)],
        ];
    }

    #[DataProvider('invalidNestedValues')]
    public function test_model_rejects_invalid_nested_content_without_writing_it(string $path, mixed $value): void
    {
        $payload = $this->nested();
        data_set($payload, $path, $value);
        $payload['whatsapp_text'] = null;

        try {
            RoomFacility::factory()->create($payload);
            $this->fail('Invalid bilingual nested data was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($path, $exception->errors());
            $this->assertSame(0, RoomFacility::count());
        }
    }

    public function test_form_rejects_missing_nested_translation_and_does_not_create_a_record(): void
    {
        $payload = $this->nested();
        $payload['amenities'][0]['items'][0]['name']['en'] = '';
        $component = $this->createForm($payload);
        $component->call('create')->assertHasFormErrors();
        $this->assertSame(0, RoomFacility::count());
    }

    public function test_form_invalid_nested_edit_does_not_overwrite_existing_content(): void
    {
        $this->actAsMarketing();
        Storage::disk('media-test')->put('rooms/test.webp', 'test image');
        $room = RoomFacility::factory()->create([...$this->nested(), 'image_path' => 'rooms/test.webp']);
        $before = $room->amenities;
        $split = RoomNestedContent::splitAmenities($before);
        $split['main'][0]['name']['en'] = '';

        Livewire::test(EditRoomFacility::class, ['record' => $room->getRouteKey()])
            ->fillForm(['main_amenities' => $split['main']])->call('save')->assertHasFormErrors();

        $this->assertEquals($before, $room->fresh()->amenities);
    }

    public function test_storage_shape_and_nested_values_remain_shared_when_application_locale_changes(): void
    {
        $room = RoomFacility::factory()->create($this->nested());
        app()->setLocale('en');
        $fresh = $room->fresh();
        $this->assertEquals($this->nested()['amenities'][0]['group'], $fresh->amenities[0]['group']);
        $this->assertEquals($this->nested()['highlight_tags'], $fresh->highlight_tags);
        $this->assertSame($this->nested()['whatsapp_text']['en'], $fresh->whatsapp_text);
        app()->setLocale('id');
        $this->assertSame($this->nested()['whatsapp_text']['id'], $fresh->whatsapp_text);

        $columns = collect(Schema::getColumns('room_facilities'))->keyBy('name');
        foreach (['amenities', 'highlight_tags', 'whatsapp_text'] as $column) {
            $this->assertTrue($columns[$column]['nullable']);
            if (DB::getDriverName() === 'pgsql') {
                $this->assertSame('jsonb', $columns[$column]['type_name']);
            }
        }
    }

    public function test_edit_reorders_adds_and_removes_shared_items_without_locale_drift(): void
    {
        $this->actAsMarketing();
        Storage::disk('media-test')->put('rooms/test.webp', 'test image');
        $room = RoomFacility::factory()->create([...$this->nested(), 'image_path' => 'rooms/test.webp']);
        $payload = $this->nested();
        $split = RoomNestedContent::splitAmenities($payload['amenities']);
        $split['main'] = array_reverse($split['main']);
        $split['main'][] = ['name' => ['id' => 'Meja', 'en' => 'Desk'], 'value' => null, 'show_in_comparison' => true];
        $payload['highlight_tags'] = [$payload['highlight_tags'][1]];

        Livewire::test(EditRoomFacility::class, ['record' => $room->getRouteKey()])
            ->fillForm([
                'main_amenities' => $split['main'],
                'additional_amenities' => $split['additional'],
                'highlight_tags' => $payload['highlight_tags'],
                'whatsapp_text.en' => 'Updated English message',
            ])
            ->call('save')->assertHasNoFormErrors();

        $fresh = $room->fresh();
        $this->assertSame('Fasilitas Utama', $fresh->amenities[0]['group']['id']);
        $this->assertSame('Desk', $fresh->amenities[0]['items'][2]['name']['en']);
        $this->assertCount(1, $fresh->highlight_tags);
        $this->assertSame('Updated English message', $fresh->getTranslation('whatsapp_text', 'en', false));
        $this->assertSame($this->nested()['whatsapp_text']['id'], $fresh->getTranslation('whatsapp_text', 'id', false));
    }

    public function test_invalid_edit_leaves_the_previous_nested_data_unchanged(): void
    {
        $room = RoomFacility::factory()->create($this->nested())->fresh();
        $before = $room->getRawOriginal('amenities');
        $payload = $room->amenities;
        $payload[0]['group']['en'] = '';

        try {
            $room->update(['amenities' => $payload]);
            $this->fail('Invalid nested update was accepted.');
        } catch (ValidationException) {
            $this->assertSame($before, $room->fresh()->getRawOriginal('amenities'));
        }
    }

    public function test_optional_nested_lists_and_whatsapp_can_be_empty(): void
    {
        $room = RoomFacility::factory()->create(['amenities' => [], 'highlight_tags' => [], 'whatsapp_text' => null, 'is_active' => true]);
        $this->withHmac()->getJson('/api/v1/cms/room-facilities?lang=en')->assertOk()
            ->assertJsonPath('data.0.amenities', [])->assertJsonPath('data.0.highlight_tags', [])
            ->assertJsonPath('data.0.whatsapp_text', null);
        $this->assertSame([], $room->fresh()->amenities);
    }

    public function test_form_can_remove_groups_items_tags_and_whatsapp_without_recreating_them_on_locale_switch(): void
    {
        $this->actAsMarketing();
        Storage::disk('media-test')->put('rooms/test.webp', 'test image');
        $room = RoomFacility::factory()->create([...$this->nested(), 'image_path' => 'rooms/test.webp', 'is_active' => true]);
        $groups = [$this->nested()['amenities'][0]];
        $groups[0]['items'] = [$groups[0]['items'][0]];

        Livewire::test(EditRoomFacility::class, ['record' => $room->getRouteKey()])
            ->fillForm(['main_amenities' => $groups[0]['items'], 'additional_amenities' => [], 'highlight_tags' => [], 'whatsapp_text.id' => '', 'whatsapp_text.en' => ''])
            ->call('save')->assertHasNoFormErrors();

        $fresh = $room->fresh();
        $this->assertCount(1, $fresh->amenities);
        $this->assertCount(1, $fresh->amenities[0]['items']);
        $this->assertSame([], $fresh->highlight_tags);
        $this->assertNull($fresh->getRawOriginal('whatsapp_text'));
        $this->withHmac()->getJson('/api/v1/cms/room-facilities?lang=en')->assertOk()
            ->assertJsonPath('data.0.amenities.0.items.0.name', 'Bed')
            ->assertJsonCount(1, 'data.0.amenities')->assertJsonCount(1, 'data.0.amenities.0.items')
            ->assertJsonPath('data.0.highlight_tags', [])->assertJsonPath('data.0.whatsapp_text', null);
    }

    public function test_form_rejects_one_language_optional_specification(): void
    {
        $payload = $this->nested();
        $payload['amenities'][0]['items'][0]['value']['en'] = '';
        $this->createForm($payload)->call('create')->assertHasFormErrors();
        $this->assertSame(0, RoomFacility::count());
    }

    public function test_optional_specification_can_be_blank_or_complete_and_is_trimmed(): void
    {
        $payload = $this->nested();
        $payload['amenities'][0]['items'][0]['value'] = ['id' => '  Elektrik  ', 'en' => '  Electric  '];
        $room = RoomFacility::factory()->create($payload)->fresh();
        $this->assertEquals(['id' => 'Elektrik', 'en' => 'Electric'], $room->amenities[0]['items'][0]['value']);
        $this->assertNull($room->amenities[1]['items'][0]['value']);
    }

    public function test_partial_whatsapp_is_rejected_until_both_locales_are_filled(): void
    {
        $payload = $this->nested();
        $payload['whatsapp_text']['en'] = '';
        $component = $this->createForm($payload)->call('create')->assertNotified();
        $this->assertSame(0, RoomFacility::count());
        $component->fillForm(['whatsapp_text.en' => 'English message'])->call('create')->assertHasNoFormErrors();
        $this->assertSame('English message', RoomFacility::query()->sole()->getTranslation('whatsapp_text', 'en', false));
    }

    public function test_nested_edit_invalidates_both_locale_caches_and_dispatches_the_existing_webhook(): void
    {
        $room = RoomFacility::factory()->create([...$this->nested(), 'is_active' => true]);
        foreach (['id', 'en'] as $locale) {
            $this->withHmac()->getJson('/api/v1/cms/room-facilities?lang='.$locale)->assertOk();
        }
        Bus::fake();
        $payload = $room->amenities;
        $payload[0]['group']['en'] = 'Updated Primary Facilities';
        $room->update(['amenities' => $payload]);
        $this->assertFalse(Cache::has('rs_web_cms_api_room_facilities_id'));
        $this->assertFalse(Cache::has('rs_web_cms_api_room_facilities_en'));
        Bus::assertDispatchedTimes(SendCacheInvalidationWebhookJob::class, 1);
        $this->withHmac()->getJson('/api/v1/cms/room-facilities?lang=en')->assertOk()
            ->assertJsonPath('data.0.amenities.0.group', 'Updated Primary Facilities');
    }

    public function test_create_room_with_only_primary_facilities_succeeds_and_room_size_is_null(): void
    {
        $payload = [
            'amenities' => [
                ['group' => ['id' => 'Fasilitas Utama', 'en' => 'Primary Facilities'], 'items' => [
                    ['name' => ['id' => 'Oksigen', 'en' => 'Oxygen'], 'value' => null, 'show_in_comparison' => true],
                ]],
            ],
            'highlight_tags' => [],
            'whatsapp_text' => null,
        ];

        $component = $this->createForm($payload);
        $component->call('create')->assertHasNoFormErrors();

        $room = RoomFacility::query()->sole();
        $this->assertNull($room->room_size);
        $this->assertCount(1, $room->amenities);
        $this->assertSame('Fasilitas Utama', $room->amenities[0]['group']['id']);
        $this->assertSame('Primary Facilities', $room->amenities[0]['group']['en']);
    }

    public function test_create_room_without_primary_facilities_fails_validation(): void
    {
        $this->actAsMarketing();

        Livewire::test(CreateRoomFacility::class)->fillForm([
            'name.id' => 'Kamar Tanpa Fasilitas Utama', 'slug.id' => 'kamar-tanpa-fasilitas-utama',
            'tagline.id' => 'Tagline', 'description.id' => 'Deskripsi',
            'name.en' => 'Room Without Primary', 'slug.en' => 'room-without-primary',
            'tagline.en' => 'Tagline EN', 'description.en' => 'Description EN',
            'bed_count' => 1, 'max_companion' => 1,
            'main_amenities' => [],
            'additional_amenities' => [
                ['name' => ['id' => 'Kursi', 'en' => 'Chair'], 'value' => null, 'show_in_comparison' => false],
            ],
            'highlight_tags' => [],
            'is_active' => true,
        ])->call('create')->assertHasFormErrors(['main_amenities']);

        $this->assertSame(0, RoomFacility::count());
    }

    public function test_edit_form_smart_maps_legacy_group_names(): void
    {
        $this->actAsMarketing();
        Storage::disk('media-test')->put('rooms/test.webp', 'test image');
        $legacyAmenities = [
            ['group' => ['id' => 'Grup A', 'en' => 'Group A'], 'items' => [
                ['name' => ['id' => 'Item 1', 'en' => 'Item 1 EN'], 'value' => null, 'show_in_comparison' => true],
            ]],
            ['group' => ['id' => 'Grup B', 'en' => 'Group B'], 'items' => [
                ['name' => ['id' => 'Item 2', 'en' => 'Item 2 EN'], 'value' => null, 'show_in_comparison' => false],
            ]],
        ];
        $room = RoomFacility::factory()->create(['amenities' => $legacyAmenities, 'image_path' => 'rooms/test.webp']);

        $edit = Livewire::test(EditRoomFacility::class, ['record' => $room->getRouteKey()]);

        // First group should map to main_amenities, second group to additional_amenities
        $mainValues = collect($edit->get('data.main_amenities'))->pluck('name.id')->all();
        $this->assertContains('Item 1', $mainValues);

        $additionalValues = collect($edit->get('data.additional_amenities'))->pluck('name.id')->all();
        $this->assertContains('Item 2', $additionalValues);

        // Saving updates structure to fixed groups and nullifies room_size
        $edit->call('save')->assertHasNoFormErrors();

        $fresh = $room->fresh();
        $this->assertSame('Fasilitas Utama', $fresh->amenities[0]['group']['id']);
        $this->assertSame('Primary Facilities', $fresh->amenities[0]['group']['en']);
        $this->assertSame('Item 1', $fresh->amenities[0]['items'][0]['name']['id']);
        $this->assertSame('Fasilitas Tambahan', $fresh->amenities[1]['group']['id']);
        $this->assertSame('Supplementary Facilities', $fresh->amenities[1]['group']['en']);
        $this->assertSame('Item 2', $fresh->amenities[1]['items'][0]['name']['id']);
        $this->assertNull($fresh->room_size);
    }

    public function test_api_safely_handles_malformed_legacy_amenities_and_highlight_tags(): void
    {
        $room = RoomFacility::factory()->create([
            'name' => ['id' => 'Kamar Legacy', 'en' => 'Legacy Room'],
            'slug' => ['id' => 'kamar-legacy', 'en' => 'legacy-room'],
            'is_active' => true,
            'sort_order' => 1,
        ]);

        DB::table('room_facilities')
            ->where('id', $room->id)
            ->update([
                'amenities' => json_encode([
                    'AC',
                    ['group' => ['id' => 'Utama', 'en' => 'Main'], 'items' => ['TV', ['name' => ['id' => 'Wi-Fi', 'en' => 'Wi-Fi']]]],
                ]),
                'highlight_tags' => json_encode([
                    'Nyaman',
                    ['icon' => 'fa-solid fa-wifi', 'label' => ['id' => 'Wi-Fi', 'en' => 'Wi-Fi']],
                ]),
            ]);

        Cache::flush();

        $response = $this->withHmac()->getJson('/api/v1/cms/room-facilities?lang=id');
        $response->assertOk()
            ->assertJsonPath('data.0.name', 'Kamar Legacy')
            ->assertJsonPath('data.0.amenities.0.group', 'Utama')
            ->assertJsonPath('data.0.amenities.0.items.0.name', 'Wi-Fi')
            ->assertJsonPath('data.0.highlight_tags.0.label', 'Wi-Fi');
    }
}
