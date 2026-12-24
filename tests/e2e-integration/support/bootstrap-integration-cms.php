<?php

declare(strict_types=1);

/**
 * Bootstrap database SQLite terisolasi milik CMS khusus pengujian integrasi lintas-modul CMS <-> WEB.
 *
 * ATURAN KEAMANAN:
 * - Hanya berjalan saat APP_ENV=playwright|testing dan PLAYWRIGHT_E2E_BOOTSTRAP=1.
 * - Menolak keras menyentuh database lokal/produksi (rs_elisabeth_cms_db atau pgsql).
 */

use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Models\Article;
use App\Models\BannerPromotion;
use App\Models\Doctor;
use App\Models\DynamicForm;
use App\Models\FacilityService;
use App\Models\News;
use App\Models\OnlineLibrary;
use App\Models\Promotion;
use App\Models\Role;
use App\Models\RoomFacility;
use App\Models\User;
use App\Services\DynamicForm\DynamicFormVersionService;
use Database\Seeders\CrmLeadTopicSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

$rootDir = dirname(__DIR__, 3);
require $rootDir.'/vendor/autoload.php';

$appEnv = (string) (getenv('APP_ENV') ?: '');
$bootstrapFlag = (string) (getenv('PLAYWRIGHT_E2E_BOOTSTRAP') ?: '');
$dbConnection = (string) (getenv('DB_CONNECTION') ?: '');
$dbDatabase = (string) (getenv('DB_DATABASE') ?: '');

if (! in_array($appEnv, ['playwright', 'testing'], true) || $bootstrapFlag !== '1') {
    fwrite(STDERR, "[Integration CMS Bootstrap] ABORTED: Requires APP_ENV=playwright|testing and PLAYWRIGHT_E2E_BOOTSTRAP=1.\n");
    exit(1);
}

if ($dbDatabase === '' || str_contains(strtolower($dbDatabase), 'rs_elisabeth_cms_db') || $dbConnection !== 'sqlite') {
    fwrite(STDERR, "[Integration CMS Bootstrap] ABORTED: Refusing to touch non-isolated database ({$dbConnection}:{$dbDatabase}).\n");
    exit(1);
}

$dbDir = dirname($dbDatabase);
if (! is_dir($dbDir)) {
    mkdir($dbDir, 0775, true);
}
if (file_exists($dbDatabase)) {
    unlink($dbDatabase);
}
touch($dbDatabase);

/** @var Application $app */
$app = require $rootDir.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if (! in_array($app->environment(), ['playwright', 'testing'], true) || config('database.default') !== 'sqlite') {
    fwrite(STDERR, "[Integration CMS Bootstrap] ABORTED: Resolved Laravel env/connection mismatch.\n");
    exit(1);
}

if (Artisan::call('migrate:fresh', ['--force' => true]) !== 0) {
    fwrite(STDERR, Artisan::output());
    exit(1);
}

if (Artisan::call('db:seed', ['--class' => PermissionSeeder::class, '--force' => true]) !== 0) {
    fwrite(STDERR, Artisan::output());
    exit(1);
}

if (Artisan::call('db:seed', ['--class' => CrmLeadTopicSeeder::class, '--force' => true]) !== 0) {
    fwrite(STDERR, Artisan::output());
    exit(1);
}

app(PermissionRegistrar::class)->forgetCachedPermissions();

// 1. Akun Super Admin uji untuk verifikasi Panel Admin Filament CMS.
$superAdminRole = Role::findOrCreate(Role::SUPER_ADMIN, 'web');
$superAdminRole->syncPermissions(Permission::where('guard_name', 'web')->get());

$superAdmin = User::create([
    'name' => 'Integration Super Admin',
    'email' => getenv('INTEGRATION_SUPER_ADMIN_EMAIL') ?: 'super-admin@integration.local',
    'password' => Hash::make(getenv('INTEGRATION_SUPER_ADMIN_PASSWORD') ?: 'IntSuperAdmin!2026'),
    'must_change_password' => false,
    'is_active' => true,
]);
$superAdmin->assignRole($superAdminRole);

// 2. Buat berkas media sampel (PNG 16:9 + PDF minimal valid) untuk disk public & unggahan uji.
$runtimeDir = $rootDir.'/tests/e2e-integration/.runtime';
if (! is_dir($runtimeDir)) {
    mkdir($runtimeDir, 0775, true);
}

$samplePngPath = $runtimeDir.'/sample-image.png';
if (function_exists('imagecreatetruecolor')) {
    $img = imagecreatetruecolor(640, 360);
    if ($img !== false) {
        $bg = imagecolorallocate($img, 14, 116, 144);
        $accent = imagecolorallocate($img, 20, 184, 166);
        imagefilledrectangle($img, 0, 0, 639, 359, $bg);
        imagefilledrectangle($img, 40, 40, 599, 319, $accent);
        imagepng($img, $samplePngPath);
        imagedestroy($img);
    }
}

$samplePdfPath = $runtimeDir.'/sample-doc.pdf';
$minimalPdf = "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 300 144] >> endobj\nxref\n0 4\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \ntrailer << /Size 4 /Root 1 0 R >>\nstartxref\n190\n%%EOF\n";
file_put_contents($samplePdfPath, $minimalPdf);

$pngBytes = file_exists($samplePngPath) ? (file_get_contents($samplePngPath) ?: '') : '';
$mediaPaths = [
    'banner1' => 'banner_promotions/int-banner-1.png',
    'banner2' => 'banner_promotions/int-banner-2.png',
    'article1' => 'articles/int-article-1.png',
    'news1' => 'news/int-news-1.png',
    'promo1' => 'promotions/int-promo-1.png',
    'promo2' => 'promotions/int-promo-2.png',
    'facility1' => 'facility_services/int-facility-1.png',
    'facility2' => 'facility_services/int-facility-2.png',
    'facility3' => 'facility_services/int-facility-3.png',
    'room1' => 'room_facilities/int-room-1.png',
    'room2' => 'room_facilities/int-room-2.png',
];

if ($pngBytes !== '') {
    foreach ($mediaPaths as $path) {
        Storage::disk('public')->put($path, $pngBytes);
    }
}
Storage::disk('public')->put('online_libraries/panduan-integrasi.pdf', $minimalPdf);

// 3. Banner Promotions (2 aktif untuk carousel Beranda)
BannerPromotion::create([
    'title' => ['id' => 'Banner Integrasi Layanan Unggulan', 'en' => 'Integration Banner Featured Care'],
    'slug' => ['id' => 'banner-integrasi-layanan-unggulan', 'en' => 'integration-banner-featured-care'],
    'image_path' => $mediaPaths['banner1'],
    'is_active' => true,
]);

BannerPromotion::create([
    'title' => ['id' => 'Banner Integrasi Medical Check Up', 'en' => 'Integration Banner Medical Check Up'],
    'slug' => ['id' => 'banner-integrasi-mcu', 'en' => 'integration-banner-mcu'],
    'image_path' => $mediaPaths['banner2'],
    'is_active' => true,
]);

// 4. Articles (dwibahasa dengan slug berbeda untuk uji alternate_slugs)
Article::create([
    'title' => ['id' => 'Panduan Menjaga Kesehatan Jantung Integrasi', 'en' => 'Integration Heart Health Care Guide'],
    'slug' => ['id' => 'panduan-kesehatan-jantung-integrasi', 'en' => 'integration-heart-health-guide'],
    'image_path' => $mediaPaths['article1'],
    'shorts' => ['id' => 'Tips praktis merawat kesehatan jantung sehari-hari.', 'en' => 'Practical daily tips to care for your heart health.'],
    'content' => [
        'id' => '<p>Konten artikel kesehatan berbahasa Indonesia langsung dari API CMS.</p>',
        'en' => '<p>English health article body fetched directly from the CMS API.</p>',
    ],
    'tags' => ['id' => 'Jantung, Edukasi', 'en' => 'Cardiology, Education'],
    'author' => 'Tim Medis RS',
    'is_active' => true,
]);

// 5. News (dwibahasa)
News::create([
    'title' => ['id' => 'Berita Peresmian Poli Terpadu Integrasi', 'en' => 'Integration Integrated Clinic Launch News'],
    'slug' => ['id' => 'berita-peresmian-poli-terpadu-integrasi', 'en' => 'integration-clinic-launch-news'],
    'image_path' => $mediaPaths['news1'],
    'shorts' => ['id' => 'RS St. Elisabeth membuka layanan poli terpadu modern.', 'en' => 'St. Elisabeth Hospital opens a modern integrated clinic.'],
    'content' => [
        'id' => '<p>Isi berita rumah sakit berbahasa Indonesia dari Headless CMS.</p>',
        'en' => '<p>English hospital news article fetched from the Headless CMS.</p>',
    ],
    'category' => ['id' => 'Berita RS', 'en' => 'Hospital News'],
    'author' => 'Humas RS',
    'is_published' => true,
]);

// 6. Promotions (aktif dalam rentang tanggal)
Promotion::create([
    'title' => ['id' => 'Paket MCU Jantung Integrasi', 'en' => 'Integration Cardiac MCU Package'],
    'slug' => ['id' => 'paket-mcu-jantung-integrasi', 'en' => 'integration-cardiac-mcu-package'],
    'image_path' => $mediaPaths['promo1'],
    'shorts' => ['id' => 'Pemeriksaan jantung lengkap bersama dokter spesialis.', 'en' => 'Comprehensive cardiac screening with our specialists.'],
    'description' => [
        'id' => '<p>Detail promo pemeriksaan kesehatan jantung lengkap RS St. Elisabeth.</p>',
        'en' => '<p>Comprehensive heart screening promotion package details.</p>',
    ],
    'start_date' => now()->subDay()->toDateString(),
    'end_date' => now()->addDays(30)->toDateString(),
    'is_active' => true,
]);

Promotion::create([
    'title' => ['id' => 'Paket Skrining Diabetes Integrasi', 'en' => 'Integration Diabetes Screening Package'],
    'slug' => ['id' => 'paket-skrining-diabetes-integrasi', 'en' => 'integration-diabetes-screening-package'],
    'image_path' => $mediaPaths['promo2'],
    'shorts' => ['id' => 'Cek gula darah, HbA1c, dan konsultasi gizi.', 'en' => 'Blood glucose, HbA1c check, and nutrition consultation.'],
    'description' => [
        'id' => '<p>Promo skrining diabetes untuk deteksi dini dan pencegahan komplikasi.</p>',
        'en' => '<p>Early diabetes screening promotion for prevention.</p>',
    ],
    'start_date' => now()->subDay()->toDateString(),
    'end_date' => now()->addDays(30)->toDateString(),
    'is_active' => true,
]);

// 7. Facility Services (3 skenario CTA WhatsApp)
// 7a. Fasilitas DENGAN label & pesan WA -> tombol WA tampil memakai nomor CS resmi dari .env WEB
FacilityService::create([
    'name' => ['id' => 'Klinik Gizi Terpadu Integrasi', 'en' => 'Integration Nutrition Clinic'],
    'slug' => ['id' => 'klinik-gizi-terpadu-integrasi', 'en' => 'integration-nutrition-clinic'],
    'short_description' => ['id' => 'Konsultasi gizi medis bersama ahli gizi klinik.', 'en' => 'Clinical nutrition consultation with medical dietitians.'],
    'description' => ['id' => '<p>Layanan konsultasi gizi terpadu untuk pasien rawat jalan dan rawat inap.</p>', 'en' => '<p>Integrated clinical nutrition consultation for outpatient and inpatient care.</p>'],
    'image_path' => $mediaPaths['facility1'],
    'category' => 'Layanan Penunjang',
    'highlights' => ['Ahli Gizi Berpengalaman', 'Menu Diet Personal'],
    'wa_link_text' => ['id' => 'Konsultasi Gizi via WA', 'en' => 'Nutrition Chat via WA'],
    'wa_prefilled_message' => ['id' => 'Halo, saya ingin mendaftar Klinik Gizi Terpadu Integrasi', 'en' => 'Hello, I want to book Integration Nutrition Clinic'],
    'wa_number' => null,
    'has_appointment_cta' => true,
    'sort_order' => 1,
    'is_active' => true,
]);

// 7b. Fasilitas TANPA label & pesan WA -> tombol WA TIDAK boleh tampil di /fasilitas
FacilityService::create([
    'name' => ['id' => 'Ruang Farmasi 24 Jam Integrasi', 'en' => 'Integration 24-Hour Pharmacy'],
    'slug' => ['id' => 'ruang-farmasi-24-jam-integrasi', 'en' => 'integration-24h-pharmacy'],
    'short_description' => ['id' => 'Pelayanan obat resep dokter selama 24 jam penuh.', 'en' => 'Full 24-hour prescription pharmacy service.'],
    'description' => ['id' => '<p>Instalasi farmasi melayani resep rawat jalan, rawat inap, dan IGD.</p>', 'en' => '<p>Hospital pharmacy serving outpatient, inpatient, and ER prescriptions.</p>'],
    'image_path' => $mediaPaths['facility2'],
    'category' => 'Layanan 24 Jam',
    'highlights' => ['Buka 24 Jam', 'Apoteker Siaga'],
    'wa_link_text' => null,
    'wa_prefilled_message' => null,
    'wa_number' => null,
    'has_appointment_cta' => false,
    'sort_order' => 2,
    'is_active' => true,
]);

// 7c. Baris Legacy DB yang sengaja masih menyimpan wa_number lama -> API wajib return null,
//     dan WEB wajib tetap memakai HOSPITAL_WHATSAPP_NUMBER resmi dari .env WEB
$legacyFacility = FacilityService::create([
    'name' => ['id' => 'Unit Radiologi Digital Integrasi', 'en' => 'Integration Digital Radiology Unit'],
    'slug' => ['id' => 'unit-radiologi-digital-integrasi', 'en' => 'integration-digital-radiology'],
    'short_description' => ['id' => 'Pemeriksaan MRI, CT-Scan, dan USG resolusi tinggi.', 'en' => 'High-resolution MRI, CT-Scan, and Ultrasound imaging.'],
    'description' => ['id' => '<p>Diagnostik pencitraan digital cepat dengan hasil akurat.</p>', 'en' => '<p>Fast digital diagnostic imaging with accurate reporting.</p>'],
    'image_path' => $mediaPaths['facility3'],
    'category' => 'Diagnostik',
    'highlights' => ['CT-Scan Modern', 'Hasil Cepat'],
    'wa_link_text' => ['id' => 'Tanya Jadwal Radiologi', 'en' => 'Ask Radiology Schedule'],
    'wa_prefilled_message' => ['id' => 'Halo, saya ingin cek jadwal Radiologi Digital Integrasi', 'en' => 'Hello, I want to check Integration Digital Radiology schedule'],
    'wa_number' => '6281111111111',
    'has_appointment_cta' => true,
    'sort_order' => 3,
    'is_active' => true,
]);
$legacyFacility->forceFill(['wa_number' => '6281111111111'])->saveQuietly();

// 8. Room Facilities (Premium & Standar, dwibahasa + amenities + highlight_tags)
RoomFacility::create([
    'name' => ['id' => 'President Suite Integrasi', 'en' => 'Integration President Suite'],
    'slug' => ['id' => 'president-suite-integrasi', 'en' => 'integration-president-suite'],
    'tagline' => ['id' => 'Kamar rawat inap eksklusif dengan ruang keluarga pribadi.', 'en' => 'Exclusive inpatient suite with private family lounge.'],
    'description' => ['id' => '<p>Kenyamanan maksimal dengan fasilitas lengkap dan perawat siaga 24 jam.</p>', 'en' => '<p>Maximum comfort with complete amenities and 24-hour nursing care.</p>'],
    'room_size' => null,
    'bed_count' => 1,
    'max_companion' => 2,
    'image_path' => $mediaPaths['room1'],
    'amenities' => [
        ['group' => ['id' => 'Fasilitas Utama', 'en' => 'Primary Facilities'], 'items' => [
            ['name' => ['id' => 'Tempat Tidur Elektrik', 'en' => 'Electric Hospital Bed'], 'value' => ['id' => '3 Crank', 'en' => '3 Crank'], 'show_in_comparison' => true],
            ['name' => ['id' => 'Oksigen Sentral', 'en' => 'Central Oxygen'], 'value' => null, 'show_in_comparison' => false],
        ]],
        ['group' => ['id' => 'Fasilitas Tambahan', 'en' => 'Supplementary Facilities'], 'items' => [
            ['name' => ['id' => 'Smart TV 55 Inci', 'en' => '55-Inch Smart TV'], 'value' => null, 'show_in_comparison' => true],
        ]],
    ],
    'highlight_tags' => [
        ['icon' => 'fa-solid fa-crown', 'label' => ['id' => 'Suite Eksklusif', 'en' => 'Exclusive Suite']],
        ['icon' => 'fa-solid fa-wifi', 'label' => ['id' => 'Wi-Fi Cepat', 'en' => 'Fast Wi-Fi']],
    ],
    'whatsapp_text' => [
        'id' => 'Halo, saya ingin cek ketersediaan President Suite Integrasi',
        'en' => 'Hello, I would like to check Integration President Suite availability',
    ],
    'sort_order' => 1,
    'is_active' => true,
]);

RoomFacility::create([
    'name' => ['id' => 'Kelas I Standar Integrasi', 'en' => 'Integration Class I Room'],
    'slug' => ['id' => 'kelas-1-standar-integrasi', 'en' => 'integration-class-1-room'],
    'tagline' => ['id' => 'Kamar rawat inap nyaman dan tenang untuk pemulihan optimal.', 'en' => 'Comfortable and quiet inpatient room for optimal recovery.'],
    'description' => ['id' => '<p>Ruangan ber-AC dengan kamar mandi dalam dan pemantauan keperawatan berkala.</p>', 'en' => '<p>Air-conditioned room with ensuite bathroom and regular nursing care.</p>'],
    'room_size' => null,
    'bed_count' => 2,
    'max_companion' => 1,
    'image_path' => $mediaPaths['room2'],
    'amenities' => [
        ['group' => ['id' => 'Fasilitas Utama', 'en' => 'Primary Facilities'], 'items' => [
            ['name' => ['id' => 'Pendingin Ruangan (AC)', 'en' => 'Air Conditioner'], 'value' => null, 'show_in_comparison' => true],
        ]],
    ],
    'highlight_tags' => [
        ['icon' => 'fa-solid fa-bed', 'label' => ['id' => 'Kamar Nyaman', 'en' => 'Comfortable Room']],
    ],
    'whatsapp_text' => [
        'id' => 'Halo, saya ingin informasi Kelas I Standar Integrasi',
        'en' => 'Hello, I would like info about Integration Class I Room',
    ],
    'sort_order' => 2,
    'is_active' => true,
]);

// 9. Doctors (Aktif profil lengkap, Aktif profil kosong, Nonaktif untuk uji filter)
Doctor::create([
    'paramedic_code' => 'INT-DOC-001',
    'name' => 'dr. Maria Elisabeth Integrasi, Sp.PD',
    'specialty_code' => 'KSM-01',
    'specialty_name' => 'Penyakit Dalam',
    'service_unit_name' => 'Klinik Penyakit Dalam',
    'bio' => [
        'id' => 'Dokter spesialis penyakit dalam dengan fokus penanganan diabetes dan metabolisme di RS St. Elisabeth Semarang.',
        'en' => 'Internal medicine specialist focusing on diabetes and metabolic care at St. Elisabeth Hospital Semarang.',
    ],
    'specializations' => [
        ['name' => ['id' => 'Diabetes & Endokrinologi', 'en' => 'Diabetes & Endocrinology']],
        ['name' => ['id' => 'Penyakit Metabolik', 'en' => 'Metabolic Disorders']],
    ],
    'education' => [
        [
            'degree' => ['id' => 'Spesialis Penyakit Dalam (Sp.PD)', 'en' => 'Internal Medicine Specialist'],
            'institution' => ['id' => 'Universitas Diponegoro', 'en' => 'Diponegoro University'],
            'year' => '2015',
        ],
    ],
    'certifications' => [
        [
            'title' => ['id' => 'Fellowship Endokrinologi Klinis', 'en' => 'Clinical Endocrinology Fellowship'],
            'issuer' => ['id' => 'PAPDI', 'en' => 'Indonesian Society of Internal Medicine'],
            'year' => '2020',
        ],
    ],
    'is_active' => true,
]);

Doctor::create([
    'paramedic_code' => 'INT-DOC-002',
    'name' => 'dr. Yosef Pratama Integrasi, Sp.JP',
    'specialty_code' => 'KSM-02',
    'specialty_name' => 'Jantung dan Pembuluh Darah',
    'service_unit_name' => 'Klinik Jantung',
    'bio' => null,
    'specializations' => null,
    'education' => null,
    'certifications' => null,
    'is_active' => true,
]);

Doctor::create([
    'paramedic_code' => 'INT-DOC-OFF',
    'name' => 'dr. Nonaktif Integrasi, Sp.PD',
    'specialty_code' => 'KSM-01',
    'specialty_name' => 'Penyakit Dalam',
    'service_unit_name' => 'Klinik Penyakit Dalam',
    'is_active' => false,
]);

// 10. Online Library (1 dokumen PDF sampel)
OnlineLibrary::create([
    'title' => ['id' => 'Panduan Hak & Kewajiban Pasien Integrasi', 'en' => 'Integration Patient Rights & Responsibilities Guide'],
    'slug' => ['id' => 'panduan-hak-pasien-integrasi', 'en' => 'integration-patient-rights-guide'],
    'category' => ['id' => 'Panduan Pasien', 'en' => 'Patient Guide'],
    'description' => ['id' => '<p>Dokumen resmi edukasi pasien RS St. Elisabeth Semarang.</p>', 'en' => '<p>Official patient education guide of St. Elisabeth Hospital Semarang.</p>'],
    'file_path' => 'online_libraries/panduan-integrasi.pdf',
    'file_name' => 'panduan-integrasi.pdf',
    'file_size' => strlen($minimalPdf),
    'is_published' => true,
]);

// 11. Dynamic Forms (Custom Questionnaire multi-bagian + conditional + rating + file upload, serta mode feedback)
/** @var DynamicFormVersionService $versionService */
$versionService = app(DynamicFormVersionService::class);

$customQuestionnaire = DynamicForm::create([
    'title' => 'Kuesioner Kustom Layanan Poli Integrasi',
    'slug' => 'kuesioner-kustom-poli-integrasi',
    'public_token' => 'IntKuesionerPoli2026AbCd',
    'description' => '<p>Survei dinamis terintegrasi untuk menguji render multi-bagian, percabangan kondisional, rating, dan unggah lampiran privat.</p>',
    'mode' => DynamicFormMode::Questionnaire,
    'locale' => 'id',
    'status' => DynamicFormStatus::Draft,
    'allow_multiple_submissions' => true,
    'is_public_listed' => false,
    'confirmation_message' => 'Terima kasih, jawaban kuesioner kustom Anda berhasil diterima oleh CMS.',
    'created_by_user_id' => $superAdmin->id,
    'created_by' => $superAdmin->email,
]);

$versionService->syncDraftStructure($customQuestionnaire, [
    [
        'section_key' => 'sec_identitas',
        'title' => 'Data Kunjungan',
        'description' => 'Isi informasi singkat kunjungan Anda.',
        'fields' => [
            [
                'field_key' => 'nama_responden',
                'type' => 'short_text',
                'label' => 'Nama Lengkap Responden',
                'is_required' => true,
                'options' => ['subtype' => 'text'],
            ],
            [
                'field_key' => 'butuh_follow_up',
                'type' => 'radio',
                'label' => 'Apakah Anda ingin dihubungi kembali oleh tim RS?',
                'is_required' => true,
                'options' => [
                    'choices' => [
                        ['key' => 'ya', 'label' => 'Ya, hubungi saya'],
                        ['key' => 'tidak', 'label' => 'Tidak perlu'],
                    ],
                ],
            ],
            [
                'field_key' => 'catatan_follow_up',
                'type' => 'long_text',
                'label' => 'Topik tindak lanjut yang diinginkan',
                'is_required' => true,
                'conditional_logic' => [
                    'visibility' => [
                        'enabled' => true,
                        'match' => 'all',
                        'rules' => [
                            [
                                'source_field_key' => 'butuh_follow_up',
                                'operator' => 'equals',
                                'value' => 'ya',
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],
    [
        'section_key' => 'sec_penilaian',
        'title' => 'Penilaian & Lampiran',
        'description' => 'Berikan penilaian layanan serta lampiran bukti bila tersedia.',
        'fields' => [
            [
                'field_key' => 'skor_layanan',
                'type' => 'rating',
                'label' => 'Penilaian kenyamanan ruang tunggu',
                'is_required' => true,
                'options' => ['max_stars' => 5, 'icon' => 'star'],
            ],
            [
                'field_key' => 'lampiran_bukti',
                'type' => 'file_upload',
                'label' => 'Lampiran Foto Pendukung (Opsional)',
                'is_required' => false,
                'options' => [
                    'allowed_extensions' => ['png', 'jpg', 'jpeg', 'pdf'],
                    'max_file_size_mb' => 2,
                    'max_files' => 1,
                ],
            ],
        ],
    ],
], false);
$versionService->publishDraftVersion($customQuestionnaire, $superAdmin->email);

$customFeedback = DynamicForm::create([
    'title' => 'Kotak Aspirasi Digital Integrasi',
    'slug' => 'kotak-aspirasi-digital-integrasi',
    'public_token' => 'IntKotakAspirasi2026EfGh',
    'description' => '<p>Saluran masukan kustom untuk uji tautan privat mode Kritik &amp; Saran.</p>',
    'mode' => DynamicFormMode::Feedback,
    'locale' => 'id',
    'status' => DynamicFormStatus::Draft,
    'allow_multiple_submissions' => true,
    'is_public_listed' => false,
    'created_by_user_id' => $superAdmin->id,
    'created_by' => $superAdmin->email,
]);

$versionService->syncDraftStructure($customFeedback, [
    [
        'section_key' => 'sec_aspirasi',
        'title' => 'Sampaikan Aspirasi',
        'fields' => [
            [
                'field_key' => 'isi_aspirasi',
                'type' => 'long_text',
                'label' => 'Tuliskan aspirasi Anda',
                'is_required' => true,
            ],
        ],
    ],
], false);
$versionService->publishDraftVersion($customFeedback, $superAdmin->email);

app(PermissionRegistrar::class)->forgetCachedPermissions();

echo "[Integration CMS Bootstrap] Isolated CMS SQLite database seeded successfully.\n";
