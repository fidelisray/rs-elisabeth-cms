<?php

namespace Tests\Feature;

use App\Filament\Resources\Doctors\DoctorResource;
use App\Models\Doctor;
use App\Services\DoctorApiService;
use App\Services\DoctorSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DoctorModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('rsapi.enabled', true);

        Config::set('cms_api.clients', [
            'TEST-WEB-CONSID' => 'test-secret-web-key-1234567890',
        ]);
        Config::set('cms_api.tolerance_minutes', 5);
    }

    public function test_doctor_model_structured_bilingual_marketing_fields_and_optional_certifications(): void
    {
        $doctor = Doctor::create([
            'paramedic_code' => 'TEST-001',
            'name' => 'dr. Budi Santoso, Sp.A',
            'specialty_code' => 'KSM-01',
            'specialty_name' => 'Spesialis Anak',
            'is_active' => true,
        ]);

        $doctor->setTranslation('bio', 'id', 'Dokter spesialis anak ramah');
        $doctor->setTranslation('bio', 'en', 'Friendly pediatrician');
        $doctor->specializations = [
            ['name' => ['id' => 'Tumbuh Kembang Anak', 'en' => 'Child Growth & Development']],
        ];
        $doctor->education = [
            [
                'degree' => ['id' => 'Spesialis Anak (Sp.A)', 'en' => 'Pediatrics Specialist'],
                'institution' => ['id' => 'Universitas Diponegoro', 'en' => 'Diponegoro University'],
                'year' => '2016',
            ],
        ];
        // Certifications sengaja NULL: profil inti tetap berstatus lengkap.
        $doctor->save();

        $fresh = $doctor->fresh();
        $this->assertEquals('Dokter spesialis anak ramah', $fresh->getTranslation('bio', 'id'));
        $this->assertEquals('Friendly pediatrician', $fresh->getTranslation('bio', 'en'));
        $this->assertSame('Tumbuh Kembang Anak', $fresh->specializations[0]['name']['id']);
        $this->assertSame('Diponegoro University', $fresh->education[0]['institution']['en']);
        $this->assertNull($fresh->certifications);
        $this->assertTrue($fresh->is_profile_complete);
    }

    public function test_doctor_model_rejects_partial_bilingual_repeater_items(): void
    {
        $doctor = Doctor::create([
            'paramedic_code' => 'TEST-VAL-01',
            'name' => 'dr. Validasi',
            'specialty_code' => 'KSM-01',
            'specialty_name' => 'Spesialis Anak',
            'is_active' => true,
        ]);

        $this->expectException(ValidationException::class);

        $doctor->education = [
            [
                'degree' => ['id' => 'Spesialis Anak', 'en' => ''],
                'institution' => ['id' => 'Universitas Diponegoro', 'en' => 'Diponegoro University'],
                'year' => '2018',
            ],
        ];
        $doctor->save();
    }

    public function test_sync_service_does_not_overwrite_marketing_fields(): void
    {
        $doctor = Doctor::create([
            'paramedic_code' => 'MEDIN-100',
            'name' => 'dr. Lama, Sp.B',
            'specialty_code' => 'KSM-10',
            'specialty_name' => 'Bedah Umum',
            'is_active' => true,
            'bio' => ['id' => 'Bio diedit oleh tim marketing', 'en' => 'Bio edited by marketing'],
            'specializations' => [
                ['name' => ['id' => 'Bedah Laparoskopi', 'en' => 'Laparoscopic Surgery']],
            ],
            'education' => [
                [
                    'degree' => ['id' => 'Spesialis Bedah', 'en' => 'General Surgery Specialist'],
                    'institution' => ['id' => 'UGM', 'en' => 'Gadjah Mada University'],
                    'year' => '2015',
                ],
            ],
            'certifications' => [
                [
                    'title' => ['id' => 'Fellowship Bedah Minimal Invasif', 'en' => 'Minimally Invasive Surgery Fellowship'],
                    'issuer' => ['id' => 'IKABI', 'en' => 'Indonesian Surgeons Association'],
                    'year' => '2020',
                ],
            ],
        ]);

        $mockApiService = $this->createMock(DoctorApiService::class);
        $mockApiService->method('getDaftarSpesialisasi')->willReturn([
            (object) ['Code' => 'KSM-10', 'Name' => 'Bedah Umum'],
        ]);
        $mockApiService->method('getDokterBySpesialisasi')->with('KSM-10')->willReturn([
            'Success' => true,
            'ScheduleRoutine' => [
                [
                    'ParamedicCode' => 'MEDIN-100',
                    'ParamedicName' => 'dr. Baru Diupdate SIMRS, Sp.B, Subsp.BD',
                    'SpecialtyID' => 'KSM-10',
                    'SpecialtyName' => 'Bedah Digestif',
                    'ServiceUnitName' => 'Klinik Bedah',
                ],
            ],
        ]);

        $syncService = new DoctorSyncService($mockApiService);
        $result = $syncService->syncFromMedInfras();

        $this->assertEquals(1, $result['total']);
        $this->assertEquals(0, $result['created']);
        $this->assertEquals(1, $result['updated']);

        $fresh = $doctor->fresh();
        $this->assertEquals('dr. Baru Diupdate SIMRS, Sp.B, Subsp.BD', $fresh->name);
        $this->assertEquals('Bedah Digestif', $fresh->specialty_name);

        // Konten marketing tidak pernah tertimpa sinkronisasi SIMRS
        $this->assertEquals('Bio diedit oleh tim marketing', $fresh->getTranslation('bio', 'id'));
        $this->assertEquals('Bio edited by marketing', $fresh->getTranslation('bio', 'en'));
        $this->assertSame('Bedah Laparoskopi', $fresh->specializations[0]['name']['id']);
        $this->assertSame('UGM', $fresh->education[0]['institution']['id']);
        $this->assertSame('Fellowship Bedah Minimal Invasif', $fresh->certifications[0]['title']['id']);
    }

    public function test_doctor_resource_disables_create_and_delete(): void
    {
        $doctor = new Doctor([
            'paramedic_code' => 'MEDIN-999',
            'name' => 'dr. Test',
        ]);

        $this->assertFalse(DoctorResource::canCreate());
        $this->assertFalse(DoctorResource::canDelete($doctor));
        $this->assertFalse(DoctorResource::canDeleteAny());
    }

    public function test_api_cms_doctors_endpoint_projects_localized_structured_fields(): void
    {
        Doctor::create([
            'paramedic_code' => 'DOC-API-01',
            'name' => 'dr. Sarah, Sp.JP',
            'specialty_code' => 'KSM-05',
            'specialty_name' => 'Jantung & Pembuluh Darah',
            'bio' => ['id' => 'Spesialis jantung terpercaya', 'en' => 'Trusted cardiologist'],
            'specializations' => [
                ['name' => ['id' => 'Intervensi Koroner', 'en' => 'Coronary Intervention']],
                ['name' => ['id' => 'Ekokardiografi', 'en' => 'Echocardiography']],
            ],
            'education' => [
                [
                    'degree' => ['id' => 'Spesialis Jantung (Sp.JP)', 'en' => 'Cardiology Specialist'],
                    'institution' => ['id' => 'Universitas Diponegoro', 'en' => 'Diponegoro University'],
                    'year' => '2017',
                ],
            ],
            'certifications' => [
                [
                    'title' => ['id' => 'Fellowship Kardiologi Intervensi', 'en' => 'Interventional Cardiology Fellowship'],
                    'issuer' => ['id' => 'PERKI', 'en' => 'Indonesian Heart Association'],
                    'year' => '2021',
                ],
            ],
            'is_active' => true,
        ]);

        $timestamp = (string) time();
        $consId = 'TEST-WEB-CONSID';
        $secretKey = 'test-secret-web-key-1234567890';
        $signature = base64_encode(hash_hmac('sha256', $timestamp.$consId, $secretKey, true));

        $headers = [
            'X-Cons-ID' => $consId,
            'X-Timestamp' => $timestamp,
            'X-Signature' => $signature,
            'Accept' => 'application/json',
        ];

        $responseId = $this->withHeaders($headers)->getJson('/api/v1/cms/doctors/DOC-API-01?lang=id');
        $responseId->assertOk()
            ->assertJsonPath('data.paramedic_code', 'DOC-API-01')
            ->assertJsonPath('data.bio', 'Spesialis jantung terpercaya')
            ->assertJsonPath('data.specializations.0', 'Intervensi Koroner')
            ->assertJsonPath('data.education.0.degree', 'Spesialis Jantung (Sp.JP)')
            ->assertJsonPath('data.education.0.institution', 'Universitas Diponegoro')
            ->assertJsonPath('data.education.0.year', '2017')
            ->assertJsonPath('data.certifications.0.title', 'Fellowship Kardiologi Intervensi')
            ->assertJsonPath('data.certifications.0.issuer', 'PERKI')
            ->assertJsonMissingPath('data.location')
            ->assertJsonMissingPath('data.experience');

        $responseEn = $this->withHeaders($headers)->getJson('/api/v1/cms/doctors/DOC-API-01?lang=en');
        $responseEn->assertOk()
            ->assertJsonPath('data.bio', 'Trusted cardiologist')
            ->assertJsonPath('data.specializations.0', 'Coronary Intervention')
            ->assertJsonPath('data.education.0.degree', 'Cardiology Specialist')
            ->assertJsonPath('data.education.0.institution', 'Diponegoro University')
            ->assertJsonPath('data.certifications.0.title', 'Interventional Cardiology Fellowship')
            ->assertJsonPath('data.certifications.0.issuer', 'Indonesian Heart Association');
    }

    public function test_migration_converts_legacy_education_string_and_supports_clean_rollback(): void
    {
        $migration = require database_path('migrations/2026_12_09_120000_restructure_doctor_profile_fields_on_doctors_table.php');

        // Rollback ke skema lama, masukkan data education legacy, lalu jalankan up()
        $migration->down();

        DB::table('doctors')->insert([
            'paramedic_code' => 'LEGACY-EDU-01',
            'name' => 'dr. Legacy',
            'specialty_code' => 'KSM-01',
            'specialty_name' => 'Penyakit Dalam',
            'bio' => json_encode(['id' => 'Bio lama', 'en' => 'Legacy bio']),
            'location' => json_encode(['id' => 'Semarang', 'en' => 'Semarang']),
            'experience' => json_encode(['id' => '5 Tahun', 'en' => '5 Years']),
            'education' => json_encode(['id' => 'Universitas Diponegoro', 'en' => 'Diponegoro University']),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration->up();

        $doctor = Doctor::where('paramedic_code', 'LEGACY-EDU-01')->firstOrFail();
        $this->assertCount(1, $doctor->education);
        $this->assertNull($doctor->education[0]['degree']);
        $this->assertSame('Universitas Diponegoro', $doctor->education[0]['institution']['id']);
        $this->assertSame('Diponegoro University', $doctor->education[0]['institution']['en']);
        $this->assertNull($doctor->education[0]['year']);
    }
}
