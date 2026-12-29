<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Cms;

use App\Models\PoliReference;
use App\Services\PoliReferenceSyncService;
use App\Support\ApiCacheInvalidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PoliReferenceApiTest extends TestCase
{
    use RefreshDatabase;

    private string $consId = 'WEB-FRONTEND';

    private string $secret = 'test-cms-hmac-secret-key';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'cms_api.clients' => [$this->consId => $this->secret],
            'cms_api.tolerance_minutes' => 5,
            'regonline.cache_ttl_seconds' => 3600,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function hmacHeaders(): array
    {
        $ts = (string) time();
        $signature = base64_encode(hash_hmac('sha256', $ts.$this->consId, $this->secret, true));

        return [
            'X-Cons-ID' => $this->consId,
            'X-Timestamp' => $ts,
            'X-Signature' => $signature,
            'Accept' => 'application/json',
        ];
    }

    public function test_endpoint_requires_valid_hmac_signature(): void
    {
        $this->getJson('/cms/api/v1/poli-references')->assertUnauthorized();
    }

    public function test_endpoint_returns_all_and_active_only_poli_references_with_meta_and_invalidates_cache(): void
    {
        PoliReference::factory()->create([
            'code' => 'PL-02',
            'name' => 'KLINIK BEDAH',
            'is_active' => true,
            'synced_at' => '2026-12-28 10:00:00',
        ]);
        PoliReference::factory()->inactive()->create([
            'code' => 'PL-27',
            'name' => 'KLINIK UMUM',
            'synced_at' => '2026-12-28 10:00:00',
        ]);

        $this->withHeaders($this->hmacHeaders())
            ->getJson('/cms/api/v1/poli-references')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.code', 'PL-02')
            ->assertJsonPath('data.0.is_active', true)
            ->assertJsonPath('data.1.code', 'PL-27')
            ->assertJsonPath('data.1.is_active', false)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.active_count', 1)
            ->assertJsonPath('meta.inactive_count', 1);

        $this->withHeaders($this->hmacHeaders())
            ->getJson('/cms/api/v1/poli-references?active_only=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'PL-02')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.active_count', 1);

        // Tambah data baru -> tanpa invalidasi masih dari cache, setelah invalidasi langsung muncul.
        PoliReference::factory()->create([
            'code' => 'PL-01',
            'name' => 'KLINIK ANAK',
            'is_active' => true,
            'synced_at' => '2026-12-28 11:00:00',
        ]);

        $this->withHeaders($this->hmacHeaders())
            ->getJson('/cms/api/v1/poli-references')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        ApiCacheInvalidator::forgetForModule('poli_references');

        $this->withHeaders($this->hmacHeaders())
            ->getJson('/cms/api/v1/poli-references')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.code', 'PL-01')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.active_count', 2)
            ->assertJsonPath('meta.source', 'dbo.ref_poli_online');
    }

    public function test_endpoint_exposes_meta_source_for_empty_single_and_mixed_mirror(): void
    {
        $this->withHeaders($this->hmacHeaders())
            ->getJson('/cms/api/v1/poli-references')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonPath('meta.source', null);

        PoliReference::factory()->create([
            'code' => 'PL-02',
            'name' => 'KLINIK BEDAH',
            'is_active' => true,
            'source' => 'manual_json_import',
        ]);
        ApiCacheInvalidator::forgetForModule('poli_references');

        $this->withHeaders($this->hmacHeaders())
            ->getJson('/cms/api/v1/poli-references')
            ->assertOk()
            ->assertJsonPath('meta.source', 'manual_json_import');

        PoliReference::factory()->create([
            'code' => 'PL-03',
            'name' => 'KLINIK ANAK',
            'is_active' => true,
            'source' => 'dbo.ref_poli_online',
        ]);
        ApiCacheInvalidator::forgetForModule('poli_references');

        $this->withHeaders($this->hmacHeaders())
            ->getJson('/cms/api/v1/poli-references')
            ->assertOk()
            ->assertJsonPath('meta.source', 'mixed');
    }

    public function test_zero_diff_sync_refreshes_cached_meta_synced_at_without_dispatching_webhook(): void
    {
        Queue::fake();

        $tempSourceDb = sys_get_temp_dir().DIRECTORY_SEPARATOR.'poli_api_sync_'.uniqid('', true).'.sqlite';
        touch($tempSourceDb);

        try {
            config([
                'regonline.enabled' => true,
                'regonline.db_connection' => 'poli_api_source_test',
                'regonline.source_table' => 'ref_poli_online',
                'database.connections.poli_api_source_test' => [
                    'driver' => 'sqlite',
                    'database' => $tempSourceDb,
                    'prefix' => '',
                ],
            ]);

            Schema::connection('poli_api_source_test')->create('ref_poli_online', function ($table): void {
                $table->string('kode_poli', 50);
                $table->string('nama_poli', 255);
                $table->string('isActive', 5);
            });

            DB::connection('poli_api_source_test')->table('ref_poli_online')->insert([
                ['kode_poli' => 'PL-02', 'nama_poli' => 'KLINIK BEDAH', 'isActive' => 'y'],
                ['kode_poli' => 'PL-27', 'nama_poli' => 'KLINIK UMUM', 'isActive' => 'n'],
            ]);

            $this->travelTo('2026-12-28 10:00:00');
            app(PoliReferenceSyncService::class)->syncFromSqlServer('schedule');

            $this->withHeaders($this->hmacHeaders())
                ->getJson('/cms/api/v1/poli-references')
                ->assertOk()
                ->assertJsonPath('meta.synced_at', '2026-12-28T10:00:00+07:00')
                ->assertJsonPath('meta.source', 'ref_poli_online');

            // Satu jam kemudian tanpa perubahan isi -> cache API lokal tetap disegarkan, tanpa webhook.
            Queue::fake();
            $this->travelTo('2026-12-28 11:00:00');
            $unchanged = app(PoliReferenceSyncService::class)->syncFromSqlServer('schedule');

            $this->assertSame('success', $unchanged['status']);
            $this->assertSame(2, $unchanged['unchanged']);
            $this->assertFalse($unchanged['webhook_dispatched']);
            Queue::assertNothingPushed();

            $this->withHeaders($this->hmacHeaders())
                ->getJson('/cms/api/v1/poli-references')
                ->assertOk()
                ->assertJsonPath('meta.synced_at', '2026-12-28T11:00:00+07:00');
        } finally {
            DB::purge('poli_api_source_test');
            if (is_file($tempSourceDb)) {
                @unlink($tempSourceDb);
            }
        }
    }
}
