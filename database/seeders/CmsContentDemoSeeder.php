<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Enums\FeedbackTicketStatus;
use App\Models\Article;
use App\Models\BannerPromotion;
use App\Models\DynamicForm;
use App\Models\DynamicFormSubmission;
use App\Models\FacilityService;
use App\Models\News;
use App\Models\OnlineLibrary;
use App\Models\Promotion;
use App\Models\RoomFacility;
use App\Observers\WebFrontendWebhookObserver;
use App\Services\DashboardKpiService;
use App\Services\DynamicForm\DynamicFormSubmissionService;
use App\Services\DynamicForm\DynamicFormTemplateCatalog;
use App\Services\DynamicForm\DynamicFormVersionService;
use App\Services\WebFrontendWebhookService;
use App\Support\ApiCacheInvalidator;
use App\Support\PresentationMediaFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Seeder data presentasi manajemen untuk 8 modul konten CMS:
 * - Banner Promotions (4 aktif)
 * - Articles (6 live, 1 terjadwal, 1 draf)
 * - News (6 live, 1 terjadwal, 1 draf)
 * - Promotions (5 aktif, 1 akan datang, 1 draf)
 * - Facility Services (6 aktif)
 * - Inpatient Rooms / RoomFacility (6 aktif, sesuai kelas kamar resmi RS)
 * - Online Library (5 terbit, 1 draf dengan berkas PDF asli DomPDF)
 * - Dynamic Forms (2 formulir terbit: questionnaire + feedback) beserta 36 respons terindeks
 *
 * TIDAK didaftarkan di DatabaseSeeder.php. Seluruh baris ditandai
 * `created_by = PresentationDemoSeeder::DEMO_MARKER` dan media diisolasi pada
 * sub-prefix `{modul}/demo-presentation/*` di disk `config('filesystems.media_disk')`
 * agar langsung lolos MinIO Bucket Policy publik tanpa bercampur dengan media asli.
 */
class CmsContentDemoSeeder extends Seeder
{
    public const DEMO_MARKER = PresentationDemoSeeder::DEMO_MARKER;

    /**
     * @var list<string>
     */
    public const AFFECTED_CACHE_MODULES = [
        'banner_promotions',
        'articles',
        'news',
        'promotions',
        'facilities',
        'room_facilities',
        'online_libraries',
        'dynamic_forms',
    ];

    public function run(): void
    {
        $allowProduction = filter_var(
            env('ALLOW_PRESENTATION_DEMO_SEED', false),
            FILTER_VALIDATE_BOOLEAN,
        );

        self::seedDemoData($allowProduction);
    }

    public static function assertSafeEnvironment(bool $allowProduction = false): void
    {
        PresentationDemoSeeder::assertSafeEnvironment($allowProduction);
    }

    /**
     * @return array{
     *     banner_promotions: int,
     *     articles: int,
     *     news: int,
     *     promotions: int,
     *     facility_services: int,
     *     room_facilities: int,
     *     online_libraries: int,
     *     dynamic_forms: int,
     *     dynamic_form_submissions: int
     * }
     */
    public static function activeDemoCounts(): array
    {
        return [
            'banner_promotions' => BannerPromotion::query()->where('created_by', self::DEMO_MARKER)->count(),
            'articles' => Article::query()->where('created_by', self::DEMO_MARKER)->count(),
            'news' => News::query()->where('created_by', self::DEMO_MARKER)->count(),
            'promotions' => Promotion::query()->where('created_by', self::DEMO_MARKER)->count(),
            'facility_services' => FacilityService::query()->where('created_by', self::DEMO_MARKER)->count(),
            'room_facilities' => RoomFacility::query()->where('created_by', self::DEMO_MARKER)->count(),
            'online_libraries' => OnlineLibrary::query()->where('created_by', self::DEMO_MARKER)->count(),
            'dynamic_forms' => DynamicForm::query()->where('created_by', self::DEMO_MARKER)->count(),
            'dynamic_form_submissions' => DynamicFormSubmission::query()->where('created_by', self::DEMO_MARKER)->count(),
        ];
    }

    /**
     * @return array{
     *     created: array{
     *         banner_promotions: int,
     *         articles: int,
     *         news: int,
     *         promotions: int,
     *         facility_services: int,
     *         room_facilities: int,
     *         online_libraries: int,
     *         dynamic_forms: int,
     *         dynamic_form_submissions: int
     *     },
     *     skipped: array{
     *         banner_promotions: bool,
     *         articles: bool,
     *         news: bool,
     *         promotions: bool,
     *         facility_services: bool,
     *         room_facilities: bool,
     *         online_libraries: bool,
     *         dynamic_forms: bool
     *     },
     *     active: array{
     *         banner_promotions: int,
     *         articles: int,
     *         news: int,
     *         promotions: int,
     *         facility_services: int,
     *         room_facilities: int,
     *         online_libraries: int,
     *         dynamic_forms: int,
     *         dynamic_form_submissions: int
     *     },
     *     webhook: array{status: string, message: string}
     * }
     */
    public static function seedDemoData(bool $allowProduction = false, bool $dispatchWebhook = true): array
    {
        self::assertSafeEnvironment($allowProduction);

        $instance = new self;
        $media = app(PresentationMediaFactory::class);
        $now = now((string) config('app.timezone', 'Asia/Jakarta'));
        $existing = self::activeDemoCounts();

        $created = [
            'banner_promotions' => 0,
            'articles' => 0,
            'news' => 0,
            'promotions' => 0,
            'facility_services' => 0,
            'room_facilities' => 0,
            'online_libraries' => 0,
            'dynamic_forms' => 0,
            'dynamic_form_submissions' => 0,
        ];

        $skipped = [
            'banner_promotions' => $existing['banner_promotions'] > 0,
            'articles' => $existing['articles'] > 0,
            'news' => $existing['news'] > 0,
            'promotions' => $existing['promotions'] > 0,
            'facility_services' => $existing['facility_services'] > 0,
            'room_facilities' => $existing['room_facilities'] > 0,
            'online_libraries' => $existing['online_libraries'] > 0,
            'dynamic_forms' => $existing['dynamic_forms'] > 0,
        ];

        WebFrontendWebhookObserver::withoutDispatching(function () use ($instance, $media, $now, &$created, $skipped): void {
            DB::transaction(function () use ($instance, $media, $now, &$created, $skipped): void {
                if (! $skipped['banner_promotions']) {
                    $created['banner_promotions'] = $instance->seedBannerPromotions($media);
                }

                if (! $skipped['articles']) {
                    $created['articles'] = $instance->seedArticles($media, $now);
                }

                if (! $skipped['news']) {
                    $created['news'] = $instance->seedNews($media, $now);
                }

                if (! $skipped['promotions']) {
                    $created['promotions'] = $instance->seedPromotions($media, $now);
                }

                if (! $skipped['facility_services']) {
                    $created['facility_services'] = $instance->seedFacilityServices($media);
                }

                if (! $skipped['room_facilities']) {
                    $created['room_facilities'] = $instance->seedRoomFacilities($media);
                }

                if (! $skipped['online_libraries']) {
                    $created['online_libraries'] = $instance->seedOnlineLibraries($media, $now);
                }

                if (! $skipped['dynamic_forms']) {
                    $dfStats = $instance->seedDynamicForms($now);
                    $created['dynamic_forms'] = $dfStats['forms'];
                    $created['dynamic_form_submissions'] = $dfStats['submissions'];
                }
            });
        });

        self::invalidateLocalCaches();
        $webhook = self::dispatchCollectiveWebhook($dispatchWebhook);

        return [
            'created' => $created,
            'skipped' => $skipped,
            'active' => self::activeDemoCounts(),
            'webhook' => $webhook,
        ];
    }

    /**
     * Soft-delete khusus konten demo bertanda DEMO_MARKER tanpa menyentuh konten
     * asli dan tetap mematuhi HardDeleteGuard. Pembersihan berkas media di
     * `{modul}/demo-presentation/*` bersifat opt-in melalui $purgeMedia.
     *
     * @return array{
     *     deleted: array{
     *         banner_promotions: int,
     *         articles: int,
     *         news: int,
     *         promotions: int,
     *         facility_services: int,
     *         room_facilities: int,
     *         online_libraries: int,
     *         dynamic_forms: int,
     *         dynamic_form_submissions: int
     *     },
     *     purged_media_files: int,
     *     webhook: array{status: string, message: string}
     * }
     */
    public static function clearDemoData(
        bool $allowProduction = false,
        bool $purgeMedia = false,
        bool $dispatchWebhook = true,
    ): array {
        self::assertSafeEnvironment($allowProduction);

        $deleted = [
            'banner_promotions' => 0,
            'articles' => 0,
            'news' => 0,
            'promotions' => 0,
            'facility_services' => 0,
            'room_facilities' => 0,
            'online_libraries' => 0,
            'dynamic_forms' => 0,
            'dynamic_form_submissions' => 0,
        ];

        WebFrontendWebhookObserver::withoutDispatching(function () use (&$deleted): void {
            DB::transaction(function () use (&$deleted): void {
                $models = [
                    'banner_promotions' => BannerPromotion::class,
                    'articles' => Article::class,
                    'news' => News::class,
                    'promotions' => Promotion::class,
                    'facility_services' => FacilityService::class,
                    'room_facilities' => RoomFacility::class,
                    'online_libraries' => OnlineLibrary::class,
                    'dynamic_form_submissions' => DynamicFormSubmission::class,
                    'dynamic_forms' => DynamicForm::class,
                ];

                foreach ($models as $key => $modelClass) {
                    $modelClass::query()
                        ->where('created_by', self::DEMO_MARKER)
                        ->get()
                        ->each(function (Model $item) use (&$deleted, $key): void {
                            $item->delete();
                            $deleted[$key]++;
                        });
                }
            });
        });

        $purgedMediaFiles = 0;
        if ($purgeMedia) {
            $purgedMediaFiles = app(PresentationMediaFactory::class)->purgePresentationMedia();
        }

        self::invalidateLocalCaches();
        $webhook = self::dispatchCollectiveWebhook($dispatchWebhook);

        return [
            'deleted' => $deleted,
            'purged_media_files' => $purgedMediaFiles,
            'webhook' => $webhook,
        ];
    }

    private static function invalidateLocalCaches(): void
    {
        foreach (self::AFFECTED_CACHE_MODULES as $module) {
            ApiCacheInvalidator::forgetForModule($module);
        }

        DashboardKpiService::invalidateCache();
    }

    /**
     * @return array{status: string, message: string}
     */
    private static function dispatchCollectiveWebhook(bool $dispatchWebhook): array
    {
        if (! $dispatchWebhook) {
            return [
                'status' => 'skipped',
                'message' => 'Pengiriman webhook dinonaktifkan melalui opsi --no-webhook.',
            ];
        }

        try {
            $sent = app(WebFrontendWebhookService::class)->dispatch('all', 'content.updated');

            if ($sent) {
                return [
                    'status' => 'dispatched',
                    'message' => '1 webhook kolektif (module=all) berhasil dikirim ke Web Frontend.',
                ];
            }

            return [
                'status' => 'unconfigured',
                'message' => 'Webhook Web Frontend belum dikonfigurasi; hanya cache API lokal yang diperbarui.',
            ];
        } catch (Throwable $e) {
            return [
                'status' => 'failed',
                'message' => 'Cache API lokal diperbarui, namun pengiriman webhook gagal: '.$e->getMessage(),
            ];
        }
    }

    private function seedBannerPromotions(PresentationMediaFactory $media): int
    {
        $items = [
            [
                'slug' => [
                    'id' => 'layanan-digital-elisameds-rs-elisabeth',
                    'en' => 'elisameds-digital-service-rs-elisabeth',
                ],
                'title' => [
                    'id' => 'Kemudahan Pendaftaran dan Akses Layanan Melalui Aplikasi ElisaMeds',
                    'en' => 'Convenient Registration and Service Access with the ElisaMeds App',
                ],
                'fixture' => 'banners/elisameds-app.webp',
                'file' => 'banner-01-elisameds.webp',
                'card' => [
                    'width' => 1920,
                    'height' => 1080,
                    'theme' => 'navy',
                    'badge' => 'Layanan Digital Pasien',
                    'title' => 'Aplikasi ElisaMeds RS St. Elisabeth Semarang',
                    'subtitle' => 'Pendaftaran poliklinik, pemantauan antrean, dan informasi jadwal dokter dalam satu aplikasi resmi.',
                ],
            ],
            [
                'slug' => [
                    'id' => 'instalasi-gawat-darurat-24-jam-siaga',
                    'en' => '24-hour-emergency-department-readiness',
                ],
                'title' => [
                    'id' => 'Instalasi Gawat Darurat (IGD) 24 Jam Siaga Melayani Kegawatdaruratan Medis',
                    'en' => '24-Hour Emergency Department Ready for Urgent Medical Care',
                ],
                'fixture' => null,
                'file' => 'banner-02-igd-24-jam.webp',
                'card' => [
                    'width' => 1920,
                    'height' => 1080,
                    'theme' => 'teal',
                    'badge' => 'Layanan Gawat Darurat 24 Jam',
                    'title' => 'Instalasi Gawat Darurat Siaga 24 Jam',
                    'subtitle' => 'Didukung tim dokter jaga, perawat terlatih, ruang triase terstruktur, dan akses penunjang diagnostik terpadu.',
                ],
            ],
            [
                'slug' => [
                    'id' => 'paket-medical-check-up-terpadu-semarang',
                    'en' => 'comprehensive-medical-check-up-semarang',
                ],
                'title' => [
                    'id' => 'Deteksi Dini Kesehatan Melalui Layanan Medical Check-Up Terpadu',
                    'en' => 'Early Health Detection Through Integrated Medical Check-Up Services',
                ],
                'fixture' => null,
                'file' => 'banner-03-mcu-terpadu.webp',
                'card' => [
                    'width' => 1920,
                    'height' => 1080,
                    'theme' => 'slate',
                    'badge' => 'Medical Check-Up Terpadu',
                    'title' => 'Pemeriksaan Kesehatan Berkala untuk Individu dan Institusi',
                    'subtitle' => 'Rangkaian pemeriksaan laboratorium, radiologi, rekam jantung, dan konsultasi dokter dalam alur terkoordinasi.',
                ],
            ],
            [
                'slug' => [
                    'id' => 'fasilitas-rawat-inap-nyaman-rs-elisabeth',
                    'en' => 'comfortable-inpatient-care-facilities',
                ],
                'title' => [
                    'id' => 'Ruang Perawatan Rawat Inap yang Nyaman untuk Pemulihan Pasien dan Keluarga',
                    'en' => 'Comfortable Inpatient Rooms Designed for Patient and Family Recovery',
                ],
                'fixture' => null,
                'file' => 'banner-04-rawat-inap.webp',
                'card' => [
                    'width' => 1920,
                    'height' => 1080,
                    'theme' => 'emerald',
                    'badge' => 'Fasilitas Rawat Inap',
                    'title' => 'Pilihan Kelas Kamar Rawat Inap Sesuai Kebutuhan Pasien',
                    'subtitle' => 'Tersedia mulai dari Kelas 2, Kelas 1, VIP, Executive, Suite, hingga President Suite dengan pendampingan perawat 24 jam.',
                ],
            ],
        ];

        $count = 0;
        foreach ($items as $index => $item) {
            $imagePath = $media->ensureWebpAsset('banners', $item['file'], $item['fixture'], $item['card']);
            $existing = $this->findTrashedDemoByBilingualSlug(BannerPromotion::class, $item['slug']['id'], $item['slug']['en']);

            if ($existing instanceof BannerPromotion) {
                $existing->restore();
                $resolvedSlugs = $this->resolveUniqueBilingualSlugs(
                    BannerPromotion::class,
                    $item['slug']['id'],
                    $item['slug']['en'],
                    $existing->id,
                );
                $existing->fill([
                    'title' => $item['title'],
                    'slug' => $resolvedSlugs,
                    'image_path' => $imagePath,
                    'is_active' => true,
                    'sort_order' => $index + 1,
                ]);
                $existing->save();
            } else {
                $resolvedSlugs = $this->resolveUniqueBilingualSlugs(
                    BannerPromotion::class,
                    $item['slug']['id'],
                    $item['slug']['en'],
                );
                BannerPromotion::create([
                    'title' => $item['title'],
                    'slug' => $resolvedSlugs,
                    'image_path' => $imagePath,
                    'is_active' => true,
                    'created_by' => self::DEMO_MARKER,
                ]);
            }

            $count++;
        }

        return $count;
    }

    private function seedArticles(PresentationMediaFactory $media, Carbon $now): int
    {
        $items = [
            [
                'slug' => [
                    'id' => 'mengenali-gejala-awal-stroke-dan-pendampingan-lansia',
                    'en' => 'recognizing-early-stroke-symptoms-and-elderly-care',
                ],
                'title' => [
                    'id' => 'Mengenali Gejala Awal Stroke dan Langkah Pendampingan Lansia di Rumah',
                    'en' => 'Recognizing Early Stroke Symptoms and Supporting Elderly Patients at Home',
                ],
                'shorts' => [
                    'id' => 'Kenali tanda bahaya stroke dengan prinsip SeGeRa Ke RS agar pasien lansia memperoleh evaluasi medis tepat waktu.',
                    'en' => 'Learn early warning signs of stroke so elderly family members receive timely medical evaluation at the emergency department.',
                ],
                'content' => [
                    'id' => '<p>Stroke merupakan kondisi kegawatdaruratan neurologis yang membutuhkan penilaian medis secepat mungkin. Pada pasien lanjut usia, gejala awal terkadang tampak ringan sehingga sering dianggap kelelahan biasa.</p><h3>Tanda Awal yang Perlu Diwaspadai</h3><ul><li>Senyum terlihat tidak simetris atau satu sisi wajah tampak turun.</li><li>Gerak separuh lengan atau tungkai melemah secara mendadak.</li><li>Bicara menjadi pelo, sulit dipahami, atau tiba-tiba sulit menemukan kata.</li><li>Gangguan penglihatan mendadak atau kehilangan keseimbangan saat berdiri.</li></ul><p>Apabila muncul satu atau lebih gejala tersebut, segera bawa pasien ke Instalasi Gawat Darurat RS St. Elisabeth Semarang agar tim medis dapat melakukan pemeriksaan penunjang dan tata laksana sesuai protokol klinis.</p>',
                    'en' => '<p>Stroke is a neurological emergency that requires prompt clinical evaluation. In older adults, early symptoms may appear subtle and are sometimes mistaken for ordinary fatigue.</p><h3>Warning Signs Families Should Watch For</h3><ul><li>Facial asymmetry or drooping on one side when smiling.</li><li>Sudden weakness or numbness in one arm or leg.</li><li>Slurred speech or sudden difficulty understanding simple sentences.</li><li>Abrupt visual disturbance or loss of balance while walking.</li></ul><p>If any of these signs appear, bring the patient promptly to the 24-Hour Emergency Department at RS St. Elisabeth Semarang for neurological assessment and diagnostic imaging.</p>',
                ],
                'tags' => [
                    'id' => 'neurologi,stroke,kesehatan-lansia,edukasi-pasien',
                    'en' => 'neurology,stroke,elderly-care,patient-education',
                ],
                'author' => 'Tim Edukasi Neurologi RS St. Elisabeth',
                'is_active' => true,
                'published_at' => $now->copy()->subDays(18),
                'views' => 342,
                'fixture' => 'articles/pendampingan-lansia.webp',
                'file' => 'article-01-gejala-stroke-lansia.webp',
                'theme' => 'navy',
                'badge' => 'Edukasi Neurologi',
            ],
            [
                'slug' => [
                    'id' => 'panduan-pola-makan-seimbang-pengendalian-hipertensi',
                    'en' => 'balanced-nutrition-guide-for-hypertension-control',
                ],
                'title' => [
                    'id' => 'Panduan Pola Makan Seimbang untuk Membantu Pengendalian Hipertensi',
                    'en' => 'Balanced Nutrition Guide to Support Healthy Blood Pressure Control',
                ],
                'shorts' => [
                    'id' => 'Pengaturan asupan natrium, serat, dan pemantauan tekanan darah berkala berperan penting dalam pencegahan komplikasi hipertensi.',
                    'en' => 'Managing sodium intake, dietary fiber, and routine blood pressure checks helps reduce long-term hypertension complications.',
                ],
                'content' => [
                    'id' => '<p>Tekanan darah tinggi sering berlangsung tanpa keluhan khas pada tahap awal. Selain kepatuhan terhadap obat yang diresepkan dokter, pengaturan pola makan harian menjadi bagian penting dalam menjaga stabilitas tekanan darah.</p><h3>Prinsip Pengaturan Gizi Harian</h3><ul><li>Batasi konsumsi garam dapur serta makanan olahan kemasan tinggi natrium.</li><li>Perbanyak sayuran hijau, buah segar, kacang-kacangan, dan sumber protein rendah lemak.</li><li>Cukupi kebutuhan cairan harian dan batasi minuman tinggi gula.</li><li>Lakukan pencatatan tekanan darah mandiri secara rutin sebelum kontrol ke poliklinik.</li></ul><p>Pasien dengan penyakit penyerta seperti diabetes atau gangguan ginjal dianjurkan berkonsultasi dengan dokter spesialis dan ahli gizi klinik untuk menyusun menu yang sesuai.</p>',
                    'en' => '<p>High blood pressure often develops without clear symptoms in its early stages. Alongside prescribed medication, consistent daily nutrition habits play a central role in maintaining stable readings.</p><h3>Practical Daily Nutrition Habits</h3><ul><li>Reduce added table salt and high-sodium packaged foods.</li><li>Increase fresh vegetables, whole fruits, legumes, and lean protein sources.</li><li>Maintain adequate hydration and limit sugar-sweetened beverages.</li><li>Record home blood pressure readings before scheduled outpatient follow-up visits.</li></ul><p>Patients with coexisting diabetes or kidney disease should consult their physician and clinical dietitian for a tailored meal plan.</p>',
                ],
                'tags' => [
                    'id' => 'hipertensi,gizi-klinik,penyakit-dalam',
                    'en' => 'hypertension,clinical-nutrition,internal-medicine',
                ],
                'author' => 'Instalasi Gizi Klinik RS St. Elisabeth',
                'is_active' => true,
                'published_at' => $now->copy()->subDays(14),
                'views' => 289,
                'fixture' => null,
                'file' => 'article-02-pola-makan-hipertensi.webp',
                'theme' => 'teal',
                'badge' => 'Gizi Klinik & Penyakit Dalam',
            ],
            [
                'slug' => [
                    'id' => 'manfaat-vaksinasi-influenza-dan-pneumonia-kelompok-rentan',
                    'en' => 'benefits-of-influenza-and-pneumonia-vaccination',
                ],
                'title' => [
                    'id' => 'Manfaat Vaksinasi Influenza dan Pneumonia bagi Dewasa dan Lansia',
                    'en' => 'Benefits of Influenza and Pneumonia Vaccination for Adults and Seniors',
                ],
                'shorts' => [
                    'id' => 'Vaksinasi berkala membantu menurunkan risiko infeksi saluran napas berat pada kelompok lansia dan penyandang penyakit kronis.',
                    'en' => 'Scheduled vaccination helps lower the risk of severe respiratory infection in older adults and individuals with chronic conditions.',
                ],
                'content' => [
                    'id' => '<p>Infeksi saluran pernapasan akibat virus influenza maupun bakteri pneumokokus dapat menimbulkan keluhan lebih berat pada lansia, tenaga kerja dengan mobilitas tinggi, serta pasien dengan riwayat penyakit jantung, paru, atau diabetes.</p><h3>Pertimbangan Sebelum Vaksinasi</h3><ul><li>Pastikan kondisi tubuh sedang sehat dan tidak mengalami demam tinggi saat jadwal penyuntikan.</li><li>Informasikan riwayat alergi obat, riwayat vaksinasi sebelumnya, serta obat rutin kepada dokter.</li><li>Lakukan observasi singkat sesuai anjuran tenaga kesehatan pascavaksinasi.</li></ul><p>Klinik Vaksinasi RS St. Elisabeth Semarang melayani konsultasi jenis vaksin dewasa dan penjadwalan imunisasi sesuai rekomendasi klinis dokter.</p>',
                    'en' => '<p>Respiratory infections caused by influenza viruses or pneumococcal bacteria can lead to more severe complications in seniors, frequent travelers, and patients living with heart, lung, or metabolic conditions.</p><h3>Before Your Vaccination Visit</h3><ul><li>Ensure you are feeling well and free of high fever on the day of vaccination.</li><li>Share any history of allergies, prior immunizations, and current medications with the physician.</li><li>Remain for brief post-vaccination observation as advised by clinical staff.</li></ul><p>The Adult Vaccination Clinic at RS St. Elisabeth Semarang provides physician consultation and scheduled immunization services.</p>',
                ],
                'tags' => [
                    'id' => 'vaksinasi,pencegahan,kesehatan-paru',
                    'en' => 'vaccination,prevention,respiratory-health',
                ],
                'author' => 'Klinik Vaksinasi RS St. Elisabeth',
                'is_active' => true,
                'published_at' => $now->copy()->subDays(11),
                'views' => 254,
                'fixture' => null,
                'file' => 'article-03-vaksinasi-dewasa.webp',
                'theme' => 'slate',
                'badge' => 'Pencegahan & Imunisasi',
            ],
            [
                'slug' => [
                    'id' => 'persiapan-sebelum-menjalani-medical-check-up-rutin',
                    'en' => 'preparing-for-your-routine-medical-check-up',
                ],
                'title' => [
                    'id' => 'Persiapan Penting Sebelum Menjalani Medical Check-Up Rutin',
                    'en' => 'Essential Preparation Steps Before a Routine Medical Check-Up',
                ],
                'shorts' => [
                    'id' => 'Durasi puasa, jam istirahat, dan daftar obat harian memengaruhi akurasi hasil pemeriksaan laboratorium saat MCU.',
                    'en' => 'Fasting duration, adequate sleep, and sharing your current medication list support accurate Medical Check-Up laboratory results.',
                ],
                'content' => [
                    'id' => '<p>Persiapan yang tepat sebelum pemeriksaan Medical Check-Up (MCU) membantu tenaga laboratorium dan dokter memperoleh gambaran kondisi metabolik tubuh secara akurat.</p><h3>Langkah Persiapan Sehari Sebelum MCU</h3><ul><li>Berpuasa makan selama 10 hingga 12 jam sebelum pengambilan darah apabila paket mencakup gula darah puasa dan profil lipid (tetap diperbolehkan minum air putih).</li><li>Istirahat cukup minimal 7 jam dan hindari aktivitas olahraga berat pada malam sebelumnya.</li><li>Bawa kartu identitas, hasil MCU sebelumnya jika ada, serta daftar obat rutin yang sedang dikonsumsi.</li></ul><p>Tim MCU RS St. Elisabeth Semarang akan membantu menyesuaikan alur pemeriksaan berdasarkan usia, pekerjaan, dan riwayat kesehatan Anda.</p>',
                    'en' => '<p>Proper preparation before a Medical Check-Up (MCU) helps clinical laboratory teams and physicians obtain accurate baseline health measurements.</p><h3>Checklist the Day Before Your Appointment</h3><ul><li>Fast from food for 10 to 12 hours before blood collection when fasting glucose or lipid panels are included (plain water remains permitted).</li><li>Get at least 7 hours of sleep and avoid strenuous exercise the evening prior.</li><li>Bring personal identification, previous health records if available, and a list of current medications.</li></ul><p>Our MCU team at RS St. Elisabeth Semarang coordinates each examination step based on your age, occupation, and medical history.</p>',
                ],
                'tags' => [
                    'id' => 'medical-check-up,laboratorium,deteksi-dini',
                    'en' => 'medical-check-up,laboratory,early-detection',
                ],
                'author' => 'Unit Medical Check-Up RS St. Elisabeth',
                'is_active' => true,
                'published_at' => $now->copy()->subDays(8),
                'views' => 198,
                'fixture' => null,
                'file' => 'article-04-persiapan-mcu.webp',
                'theme' => 'emerald',
                'badge' => 'Medical Check-Up',
            ],
            [
                'slug' => [
                    'id' => 'pemulihan-nyeri-punggung-bawah-melalui-fisioterapi-terukur',
                    'en' => 'recovering-from-lower-back-pain-with-physiotherapy',
                ],
                'title' => [
                    'id' => 'Pemulihan Nyeri Punggung Bawah Melalui Program Fisioterapi Terukur',
                    'en' => 'Managing Lower Back Pain Through Structured Physiotherapy',
                ],
                'shorts' => [
                    'id' => 'Evaluasi dokter rehabilitasi medik dan latihan peregangan terarah membantu memulihkan fungsi gerak secara aman.',
                    'en' => 'Rehabilitation physician assessment and guided mobility exercises support safe functional recovery for lower back discomfort.',
                ],
                'content' => [
                    'id' => '<p>Nyeri punggung bawah merupakan salah satu keluhan muskuloskeletal yang paling sering dialami pekerja kantoran maupun individu yang rutin mengangkat beban. Penanganan yang tepat diawali dengan identifikasi penyebab nyeri oleh dokter.</p><h3>Peran Rehabilitasi Medik</h3><ul><li>Evaluasi postur, kekuatan otot inti, serta rentang gerak tulang belakang.</li><li>Terapi modalitas dan latihan terapeutik bertahap bersama fisioterapis bersertifikat.</li><li>Edukasi ergonomi posisi duduk dan cara mengangkat barang di rumah maupun tempat kerja.</li></ul><p>Segera periksakan diri apabila nyeri punggung disertai kesemutan menjalar ke tungkai atau kelemahan otot.</p>',
                    'en' => '<p>Lower back pain is a frequent musculoskeletal complaint among desk workers and individuals performing repetitive lifting. Safe recovery starts with an accurate clinical assessment to determine the underlying cause.</p><h3>How Medical Rehabilitation Helps</h3><ul><li>Assessment of posture, core muscle stability, and spinal range of motion.</li><li>Targeted therapeutic modalities and progressive exercises guided by certified physiotherapists.</li><li>Practical ergonomic guidance for desk work and safe lifting habits at home.</li></ul><p>Seek medical review promptly if back pain is accompanied by radiating leg numbness or muscle weakness.</p>',
                ],
                'tags' => [
                    'id' => 'fisioterapi,rehabilitasi-medik,tulang-belakang',
                    'en' => 'physiotherapy,medical-rehabilitation,spine-health',
                ],
                'author' => 'Instalasi Rehabilitasi Medik RS St. Elisabeth',
                'is_active' => true,
                'published_at' => $now->copy()->subDays(5),
                'views' => 176,
                'fixture' => null,
                'file' => 'article-05-fisioterapi-punggung.webp',
                'theme' => 'navy',
                'badge' => 'Rehabilitasi Medik',
            ],
            [
                'slug' => [
                    'id' => 'menjaga-kualitas-tidur-dan-kesehatan-jantung-usia-produktif',
                    'en' => 'protecting-sleep-quality-and-heart-health-in-working-adults',
                ],
                'title' => [
                    'id' => 'Menjaga Kualitas Tidur dan Kesehatan Jantung pada Usia Produktif',
                    'en' => 'Protecting Sleep Quality and Heart Health During Working Years',
                ],
                'shorts' => [
                    'id' => 'Kurang tidur kronis berkaitan dengan peningkatan stres kardiovaskular; bangun kebiasaan tidur teratur sejak dini.',
                    'en' => 'Chronic sleep deprivation places added strain on cardiovascular health; consistent evening routines support long-term heart wellness.',
                ],
                'content' => [
                    'id' => '<p>Jadwal kerja padat sering membuat waktu istirahat malam terabaikan. Dalam jangka panjang, gangguan tidur kronis dapat memengaruhi regulasi tekanan darah, metabolisme gula, serta kebugaran harian.</p><h3>Kebiasaan Sederhana untuk Tidur Lebih Berkualitas</h3><ul><li>Tetapkan jam tidur dan jam bangun yang konsisten setiap hari.</li><li>Kurangi paparan layar gawai serta kafein setidaknya beberapa jam sebelum tidur.</li><li>Jadwalkan aktivitas fisik intensitas ringan hingga sedang pada pagi atau sore hari.</li></ul><p>Apabila Anda mengalami dengkuran keras disertai henti napas saat tidur atau rasa kantuk berat di siang hari, konsultasikan kondisi tersebut ke dokter spesialis di RS St. Elisabeth Semarang.</p>',
                    'en' => '<p>Demanding work schedules often shorten nightly rest. Over time, persistent sleep disruption can affect blood pressure regulation, glucose metabolism, and daytime concentration.</p><h3>Practical Habits for Better Rest</h3><ul><li>Maintain consistent bedtime and wake-up hours across weekdays and weekends.</li><li>Limit screen exposure and caffeine intake in the hours leading up to sleep.</li><li>Schedule moderate physical activity earlier in the day.</li></ul><p>If loud snoring, witnessed breathing pauses during sleep, or persistent daytime fatigue occur, discuss an evaluation with a physician at RS St. Elisabeth Semarang.</p>',
                ],
                'tags' => [
                    'id' => 'kardiologi,kesehatan-jantung,gaya-hidup-sehat',
                    'en' => 'cardiology,heart-health,healthy-lifestyle',
                ],
                'author' => 'Tim Promosi Kesehatan RS St. Elisabeth',
                'is_active' => true,
                'published_at' => $now->copy()->subDays(2),
                'views' => 141,
                'fixture' => null,
                'file' => 'article-06-tidur-kesehatan-jantung.webp',
                'theme' => 'teal',
                'badge' => 'Kesehatan Jantung',
            ],
            [
                'slug' => [
                    'id' => 'pencegahan-diabetes-melitus-tipe-2-usia-dewasa-muda',
                    'en' => 'preventing-type-2-diabetes-in-young-adults',
                ],
                'title' => [
                    'id' => 'Pencegahan Diabetes Melitus Tipe 2 sejak Usia Dewasa Muda',
                    'en' => 'Preventing Type 2 Diabetes Starting in Young Adulthood',
                ],
                'shorts' => [
                    'id' => 'Artikel terjadwal: skrining gula darah berkala dan pengelolaan indeks massa tubuh untuk menekan risiko diabetes.',
                    'en' => 'Scheduled article: periodic blood glucose screening and balanced activity to reduce type 2 diabetes risk.',
                ],
                'content' => [
                    'id' => '<p>Perubahan pola konsumsi minuman manis dan kurangnya aktivitas fisik mendorong munculnya gangguan toleransi glukosa pada usia yang semakin muda. Pemeriksaan gula darah puasa serta HbA1c secara berkala membantu mendeteksi kondisi pradiabetes lebih awal.</p><p>Konsultasikan faktor risiko keluarga dan rencana pencegahan personal bersama dokter spesialis penyakit dalam RS St. Elisabeth Semarang.</p>',
                    'en' => '<p>High intake of sweetened beverages and sedentary daily routines have contributed to earlier onset of impaired glucose tolerance. Routine fasting blood glucose and HbA1c screening help identify prediabetes early.</p><p>Discuss personal risk factors and preventive steps with an internal medicine specialist at RS St. Elisabeth Semarang.</p>',
                ],
                'tags' => [
                    'id' => 'diabetes,metabolik,pencegahan',
                    'en' => 'diabetes,metabolic-health,prevention',
                ],
                'author' => 'Klinik Penyakit Dalam RS St. Elisabeth',
                'is_active' => true,
                'published_at' => $now->copy()->addDays(3),
                'views' => 0,
                'fixture' => null,
                'file' => 'article-07-pencegahan-diabetes.webp',
                'theme' => 'slate',
                'badge' => 'Terjadwal - Metabolik',
            ],
            [
                'slug' => [
                    'id' => 'panduan-persiapan-pasien-menjelang-operasi-terencana',
                    'en' => 'patient-preparation-guide-before-elective-surgery',
                ],
                'title' => [
                    'id' => 'Panduan Persiapan Pasien Menjelang Prosedur Operasi Terencana',
                    'en' => 'Patient Preparation Guide Before Planned Surgical Procedures',
                ],
                'shorts' => [
                    'id' => 'Draf editorial: ringkasan tahapan konsultasi prabedah, aturan puasa anestesi, dan pendampingan keluarga.',
                    'en' => 'Editorial draft: overview of preoperative consultation, anesthesia fasting rules, and family preparation.',
                ],
                'content' => [
                    'id' => '<p>Sebelum menjalani tindakan pembedahan terencana, pasien akan melewati tahap konsultasi dengan dokter bedah dan dokter spesialis anestesi guna menilai kesiapan klinis serta keamanan prosedur.</p><p>Kepatuhan terhadap instruksi puasa, daftar obat yang perlu dilanjutkan atau dihentikan sementara, dan kelengkapan dokumen rawat inap membantu proses tindakan berjalan tertib.</p>',
                    'en' => '<p>Before undergoing a planned surgical procedure, patients complete consultations with both the surgeon and anesthesiologist to confirm clinical readiness and procedural safety.</p><p>Following fasting guidance, medication adjustments, and admission document checklists helps ensure an orderly surgical experience.</p>',
                ],
                'tags' => [
                    'id' => 'bedah,anestesi,panduan-pasien',
                    'en' => 'surgery,anesthesia,patient-guide',
                ],
                'author' => 'Instalasi Bedah Sentral RS St. Elisabeth',
                'is_active' => false,
                'published_at' => null,
                'views' => 0,
                'fixture' => null,
                'file' => 'article-08-persiapan-operasi.webp',
                'theme' => 'emerald',
                'badge' => 'Draf - Panduan Bedah',
            ],
        ];

        $count = 0;
        foreach ($items as $item) {
            $imagePath = $media->ensureWebpAsset('articles', $item['file'], $item['fixture'], [
                'width' => 1280,
                'height' => 720,
                'theme' => $item['theme'],
                'badge' => $item['badge'],
                'title' => $item['title']['id'],
                'subtitle' => $item['shorts']['id'],
            ]);

            $existing = $this->findTrashedDemoByBilingualSlug(Article::class, $item['slug']['id'], $item['slug']['en']);

            if ($existing instanceof Article) {
                $existing->restore();
                $resolvedSlugs = $this->resolveUniqueBilingualSlugs(
                    Article::class,
                    $item['slug']['id'],
                    $item['slug']['en'],
                    $existing->id,
                );
                $existing->fill([
                    'title' => $item['title'],
                    'slug' => $resolvedSlugs,
                    'image_path' => $imagePath,
                    'shorts' => $item['shorts'],
                    'content' => $item['content'],
                    'tags' => $item['tags'],
                    'author' => $item['author'],
                    'is_active' => $item['is_active'],
                    'published_at' => $item['published_at'],
                    'views' => $item['views'],
                ]);
                $existing->save();
            } else {
                $resolvedSlugs = $this->resolveUniqueBilingualSlugs(
                    Article::class,
                    $item['slug']['id'],
                    $item['slug']['en'],
                );
                Article::create([
                    'title' => $item['title'],
                    'slug' => $resolvedSlugs,
                    'image_path' => $imagePath,
                    'shorts' => $item['shorts'],
                    'content' => $item['content'],
                    'tags' => $item['tags'],
                    'author' => $item['author'],
                    'is_active' => $item['is_active'],
                    'published_at' => $item['published_at'],
                    'views' => $item['views'],
                    'created_by' => self::DEMO_MARKER,
                ]);
            }

            $count++;
        }

        return $count;
    }

    private function seedNews(PresentationMediaFactory $media, Carbon $now): int
    {
        $items = [
            [
                'slug' => [
                    'id' => 'penguatan-sistem-pendaftaran-digital-rawat-jalan',
                    'en' => 'strengthening-digital-outpatient-registration-system',
                ],
                'title' => [
                    'id' => 'RS St. Elisabeth Semarang Perkuat Sistem Pendaftaran Digital Rawat Jalan',
                    'en' => 'RS St. Elisabeth Semarang Strengthens Digital Outpatient Registration System',
                ],
                'category' => [
                    'id' => 'Layanan RS',
                    'en' => 'Hospital Services',
                ],
                'shorts' => [
                    'id' => 'Optimalisasi integrasi jadwal dokter dan pendaftaran daring mendukung ketertiban alur kunjungan poliklinik.',
                    'en' => 'Improved online scheduling and registration integration supports smoother outpatient clinic visits.',
                ],
                'content' => [
                    'id' => '<p>RS St. Elisabeth Semarang terus menyempurnakan layanan pendaftaran pasien rawat jalan melalui integrasi informasi jadwal praktik dokter dan pendaftaran digital. Langkah ini ditujukan untuk mempersingkat waktu administrasi di loket sekaligus memberi kepastian alur kunjungan bagi pasien dan keluarga.</p><p>Melalui website resmi rumah sakit dan aplikasi layanan pasien, masyarakat dapat mengecek jadwal dokter spesialis serta mempersiapkan berkas kunjungan sebelum tiba di Jl. Kawi No. 1, Semarang.</p>',
                    'en' => '<p>RS St. Elisabeth Semarang continues to strengthen outpatient registration services by aligning physician practice schedules with digital registration channels. The initiative aims to reduce front-desk administrative bottlenecks and give patients clearer visit expectations.</p><p>Through the hospital website and patient service application, visitors can review specialist clinic schedules and prepare visit documents before arriving at Jl. Kawi No. 1, Semarang.</p>',
                ],
                'author' => 'Humas RS St. Elisabeth Semarang',
                'is_published' => true,
                'published_at' => $now->copy()->subDays(16),
                'file' => 'news-01-pendaftaran-digital.webp',
                'theme' => 'navy',
            ],
            [
                'slug' => [
                    'id' => 'edukasi-kesehatan-jantung-komunitas-warga-semarang',
                    'en' => 'community-heart-health-education-semarang',
                ],
                'title' => [
                    'id' => 'Kegiatan Edukasi Kesehatan Jantung bagi Komunitas Warga Kota Semarang',
                    'en' => 'Community Heart Health Education Program for Semarang Residents',
                ],
                'category' => [
                    'id' => 'Kegiatan RS',
                    'en' => 'Hospital Events',
                ],
                'shorts' => [
                    'id' => 'Tim medis RS St. Elisabeth menyelenggarakan penyuluhan pencegahan penyakit kardiovaskular dan pemeriksaan tekanan darah.',
                    'en' => 'RS St. Elisabeth clinicians hosted a cardiovascular prevention talk and routine blood pressure screening for local residents.',
                ],
                'content' => [
                    'id' => '<p>Sebagai bagian dari komitmen promosi kesehatan masyarakat, RS St. Elisabeth Semarang menyelenggarakan sesi edukasi kesehatan jantung yang terbuka bagi komunitas warga sekitar. Materi membahas pengenalan faktor risiko hipertensi, kolesterol, serta aktivitas fisik terukur.</p><p>Kegiatan juga dilengkapi sesi tanya jawab langsung bersama dokter dan pembagian lembar panduan gaya hidup sehat bagi keluarga.</p>',
                    'en' => '<p>As part of its community health outreach, RS St. Elisabeth Semarang organized a heart health education session for neighborhood residents. Topics covered blood pressure awareness, lipid management, and sustainable daily exercise.</p><p>Participants engaged in a direct question-and-answer session with clinicians and received printed family health guides.</p>',
                ],
                'author' => 'Unit PKRS RS St. Elisabeth',
                'is_published' => true,
                'published_at' => $now->copy()->subDays(13),
                'file' => 'news-02-edukasi-jantung.webp',
                'theme' => 'teal',
            ],
            [
                'slug' => [
                    'id' => 'pembaruan-standar-keselamatan-pasien-dan-ppi-ruang-rawat',
                    'en' => 'patient-safety-and-infection-prevention-standards-update',
                ],
                'title' => [
                    'id' => 'Penguatan Standar Keselamatan Pasien dan Pencegahan Infeksi di Ruang Rawat',
                    'en' => 'Reinforcing Patient Safety and Infection Prevention Standards Across Inpatient Units',
                ],
                'category' => [
                    'id' => 'Mutu & Keselamatan',
                    'en' => 'Quality & Safety',
                ],
                'shorts' => [
                    'id' => 'Komite Mutu dan PPI melakukan audit kepatuhan kebersihan tangan, identifikasi pasien, dan edukasi pengunjung secara berkala.',
                    'en' => 'The Quality and Infection Prevention teams conduct ongoing hand-hygiene audits, patient identification checks, and visitor education.',
                ],
                'content' => [
                    'id' => '<p>Keselamatan pasien menjadi prioritas utama pada setiap lini pelayanan di RS St. Elisabeth Semarang. Komite Mutu bersama Tim Pencegahan dan Pengendalian Infeksi (PPI) rutin melaksanakan evaluasi kepatuhan kebersihan tangan, pencegahan risiko jatuh, serta ketepatan identifikasi pasien.</p><p>Keluarga dan pengunjung pasien juga diajak berperan aktif dengan mengikuti jam besuk dan tata tertib kebersihan ruang rawat.</p>',
                    'en' => '<p>Patient safety remains a core priority across all clinical units at RS St. Elisabeth Semarang. The Quality Committee and Infection Prevention team perform regular audits covering hand hygiene compliance, fall-risk prevention, and accurate patient identification.</p><p>Families and visitors are invited to support this effort by observing visiting hours and ward hygiene instructions.</p>',
                ],
                'author' => 'Komite Mutu RS St. Elisabeth',
                'is_published' => true,
                'published_at' => $now->copy()->subDays(9),
                'file' => 'news-03-keselamatan-pasien.webp',
                'theme' => 'slate',
            ],
            [
                'slug' => [
                    'id' => 'pelatihan-tanggap-darurat-medis-berkala-tim-igd',
                    'en' => 'periodic-emergency-response-drill-for-er-staff',
                ],
                'title' => [
                    'id' => 'Pelatihan Tanggap Darurat Medis Berkala bagi Tim IGD dan Keperawatan',
                    'en' => 'Periodic Emergency Response Training for ER and Nursing Teams',
                ],
                'category' => [
                    'id' => 'Pengembangan SDM',
                    'en' => 'Staff Development',
                ],
                'shorts' => [
                    'id' => 'Simulasi triase cepat dan koordinasi kode darurat rutin digelar guna menjaga kesiapsiagaan tim 24 jam.',
                    'en' => 'Rapid triage drills and emergency code simulations are conducted regularly to maintain 24-hour clinical readiness.',
                ],
                'content' => [
                    'id' => '<p>Untuk mempertahankan kesiapsiagaan dalam menangani kasus kegawatdaruratan, RS St. Elisabeth Semarang menggelar pelatihan dan simulasi klinis berkala bagi dokter jaga, perawat IGD, dan unit rawat intensif.</p><p>Latihan mencakup alur triase pasien multipel, komunikasi antarunit, serta penanganan henti jantung dan kegawatan trauma sesuai prosedur keselamatan rumah sakit.</p>',
                    'en' => '<p>To sustain clinical readiness for urgent cases, RS St. Elisabeth Semarang conducts regular emergency drills for ER physicians, emergency nurses, and intensive care staff.</p><p>Training exercises cover multi-patient triage workflows, inter-unit coordination, and resuscitation protocols aligned with hospital safety standards.</p>',
                ],
                'author' => 'Bidang Diklat RS St. Elisabeth',
                'is_published' => true,
                'published_at' => $now->copy()->subDays(6),
                'file' => 'news-04-pelatihan-igd.webp',
                'theme' => 'emerald',
            ],
            [
                'slug' => [
                    'id' => 'layanan-konsultasi-gizi-klinik-pasien-metabolik',
                    'en' => 'clinical-nutrition-consultation-for-metabolic-care',
                ],
                'title' => [
                    'id' => 'Optimalisasi Layanan Konsultasi Gizi Klinik bagi Pasien Penyakit Metabolik',
                    'en' => 'Enhancing Clinical Nutrition Consultations for Metabolic Care Patients',
                ],
                'category' => [
                    'id' => 'Layanan RS',
                    'en' => 'Hospital Services',
                ],
                'shorts' => [
                    'id' => 'Pendampingan diet terukur bagi pasien diabetes, hipertensi, dan pemulihan pascaperawatan tersedia di poliklinik.',
                    'en' => 'Structured dietary counseling for diabetes, hypertension, and post-hospitalization recovery is available in the outpatient clinic.',
                ],
                'content' => [
                    'id' => '<p>Instalasi Gizi Klinik RS St. Elisabeth Semarang memperluas layanan konseling gizi rawat jalan bagi pasien dengan diabetes melitus, dislipidemia, hipertensi, serta pasien dalam masa pemulihan pascaoperasi.</p><p>Setiap pasien memperoleh evaluasi pola makan personal dan panduan porsi harian yang realistis diterapkan di rumah.</p>',
                    'en' => '<p>The Clinical Nutrition Department at RS St. Elisabeth Semarang has expanded outpatient dietary counseling for patients managing diabetes, dyslipidemia, hypertension, and postoperative recovery.</p><p>Each consultation includes an individualized dietary assessment and practical daily portion guidance for home meals.</p>',
                ],
                'author' => 'Humas RS St. Elisabeth Semarang',
                'is_published' => true,
                'published_at' => $now->copy()->subDays(4),
                'file' => 'news-05-konsultasi-gizi.webp',
                'theme' => 'navy',
            ],
            [
                'slug' => [
                    'id' => 'kemudahan-akses-jadwal-dokter-dan-informasi-website-rs',
                    'en' => 'easier-access-to-doctor-schedules-and-hospital-portal',
                ],
                'title' => [
                    'id' => 'Kemudahan Akses Jadwal Dokter, Perpustakaan Online, dan Formulir Layanan di Portal RS',
                    'en' => 'Easier Access to Doctor Schedules, Online Library, and Patient Forms on the Hospital Portal',
                ],
                'category' => [
                    'id' => 'Pengumuman',
                    'en' => 'Announcements',
                ],
                'shorts' => [
                    'id' => 'Portal website RS St. Elisabeth kini memuat informasi fasilitas kamar, dokumen panduan pasien, dan kanal suara pasien secara terpadu.',
                    'en' => 'The RS St. Elisabeth web portal brings together inpatient room details, downloadable patient guides, and patient feedback channels.',
                ],
                'content' => [
                    'id' => '<p>Pasien dan keluarga kini dapat mengakses beragam informasi layanan RS St. Elisabeth Semarang melalui satu portal web dwibahasa (Bahasa Indonesia dan Bahasa Inggris). Mulai dari pencarian jadwal praktik dokter, informasi kelas kamar rawat inap, hingga dokumen panduan pasien di Perpustakaan Online tersedia secara terbuka.</p><p>Rumah sakit juga menyediakan kanal Kritik dan Saran serta Survei Kepuasan Pasien agar setiap masukan layanan dapat ditindaklanjuti secara terukur.</p>',
                    'en' => '<p>Patients and families can now access RS St. Elisabeth Semarang service details through a single bilingual web portal in Indonesian and English. Features include specialist schedules, inpatient room comparisons, and downloadable patient guides in the Online Library.</p><p>The portal also provides structured Patient Feedback and Satisfaction Survey channels so service input can be reviewed and followed up consistently.</p>',
                ],
                'author' => 'Tim Humas & TI RS St. Elisabeth',
                'is_published' => true,
                'published_at' => $now->copy()->subDays(1),
                'file' => 'news-06-portal-informasi-rs.webp',
                'theme' => 'teal',
            ],
            [
                'slug' => [
                    'id' => 'agenda-seminar-awam-kesehatan-tulang-dan-sendi-lansia',
                    'en' => 'upcoming-public-seminar-bone-and-joint-health',
                ],
                'title' => [
                    'id' => 'Agenda Seminar Awam Kesehatan Tulang dan Sendi bagi Usia Lanjut',
                    'en' => 'Upcoming Public Seminar on Bone and Joint Health for Older Adults',
                ],
                'category' => [
                    'id' => 'Kegiatan RS',
                    'en' => 'Hospital Events',
                ],
                'shorts' => [
                    'id' => 'Berita terjadwal: pengumuman seminar edukasi pencegahan osteoporosis dan latihan mobilitas aman.',
                    'en' => 'Scheduled news: announcement for an upcoming community seminar on osteoporosis prevention and safe mobility.',
                ],
                'content' => [
                    'id' => '<p>RS St. Elisabeth Semarang menjadwalkan seminar awam bertema kesehatan tulang dan sendi pada usia lanjut bersama dokter spesialis ortopedi dan tim rehabilitasi medik. Informasi pendaftaran peserta akan dibuka melalui kanal resmi rumah sakit.</p>',
                    'en' => '<p>RS St. Elisabeth Semarang has scheduled a public health seminar on bone and joint care for seniors featuring orthopedic specialists and rehabilitation therapists. Registration instructions will be shared through official hospital channels.</p>',
                ],
                'author' => 'Unit PKRS RS St. Elisabeth',
                'is_published' => true,
                'published_at' => $now->copy()->addDays(2),
                'file' => 'news-07-seminar-tulang-sendi.webp',
                'theme' => 'slate',
            ],
            [
                'slug' => [
                    'id' => 'pembaruan-jadwal-poliklinik-menjelang-hari-libur-nasional',
                    'en' => 'polyclinic-schedule-notice-for-upcoming-public-holidays',
                ],
                'title' => [
                    'id' => 'Pembaruan Jadwal Operasional Poliklinik Spesialis Menjelang Hari Libur Nasional',
                    'en' => 'Outpatient Polyclinic Operating Hours Update for Upcoming Public Holidays',
                ],
                'category' => [
                    'id' => 'Pengumuman',
                    'en' => 'Announcements',
                ],
                'shorts' => [
                    'id' => 'Draf pengumuman: penyesuaian jam layanan poliklinik sementara IGD dan Rawat Inap tetap beroperasi 24 jam.',
                    'en' => 'Draft announcement: outpatient clinic schedule adjustments while the ER and Inpatient units remain open 24 hours.',
                ],
                'content' => [
                    'id' => '<p>Menjelang hari libur nasional, layanan poliklinik rawat jalan akan mengikuti jadwal penyesuaian operasional, sedangkan Instalasi Gawat Darurat (IGD), Farmasi IGD, Laboratorium, dan Rawat Inap tetap beroperasi penuh selama 24 jam.</p>',
                    'en' => '<p>During upcoming public holidays, outpatient specialist clinics will observe adjusted operating hours while the 24-Hour Emergency Department, emergency pharmacy, laboratory, and inpatient wards remain fully operational.</p>',
                ],
                'author' => 'Humas RS St. Elisabeth Semarang',
                'is_published' => false,
                'published_at' => null,
                'file' => 'news-08-jadwal-libur-nasional.webp',
                'theme' => 'emerald',
            ],
        ];

        $count = 0;
        foreach ($items as $item) {
            $imagePath = $media->ensureWebpAsset('news', $item['file'], null, [
                'width' => 1280,
                'height' => 720,
                'theme' => $item['theme'],
                'badge' => 'Berita RS | '.$item['category']['id'],
                'title' => $item['title']['id'],
                'subtitle' => $item['shorts']['id'],
            ]);

            $existing = $this->findTrashedDemoByBilingualSlug(News::class, $item['slug']['id'], $item['slug']['en']);

            if ($existing instanceof News) {
                $existing->restore();
                $resolvedSlugs = $this->resolveUniqueBilingualSlugs(
                    News::class,
                    $item['slug']['id'],
                    $item['slug']['en'],
                    $existing->id,
                );
                $existing->fill([
                    'title' => $item['title'],
                    'slug' => $resolvedSlugs,
                    'category' => $item['category'],
                    'author' => $item['author'],
                    'shorts' => $item['shorts'],
                    'content' => $item['content'],
                    'image_path' => $imagePath,
                    'is_published' => $item['is_published'],
                    'published_at' => $item['published_at'],
                ]);
                $existing->save();
            } else {
                $resolvedSlugs = $this->resolveUniqueBilingualSlugs(
                    News::class,
                    $item['slug']['id'],
                    $item['slug']['en'],
                );
                News::create([
                    'title' => $item['title'],
                    'slug' => $resolvedSlugs,
                    'category' => $item['category'],
                    'author' => $item['author'],
                    'shorts' => $item['shorts'],
                    'content' => $item['content'],
                    'image_path' => $imagePath,
                    'is_published' => $item['is_published'],
                    'published_at' => $item['published_at'],
                    'created_by' => self::DEMO_MARKER,
                ]);
            }

            $count++;
        }

        return $count;
    }

    private function seedPromotions(PresentationMediaFactory $media, Carbon $now): int
    {
        $today = $now->copy()->startOfDay();

        $items = [
            [
                'slug' => [
                    'id' => 'program-vaksinasi-influenza-dan-pneumonia-pcv20',
                    'en' => 'influenza-and-pneumonia-pcv20-vaccination-program',
                ],
                'title' => [
                    'id' => 'Program Vaksinasi Influenza dan Pneumonia PCV20 Dewasa',
                    'en' => 'Adult Influenza and Pneumonia PCV20 Vaccination Program',
                ],
                'shorts' => [
                    'id' => 'Layanan imunisasi influenza dan pneumonia PCV20 dengan konsultasi dokter di Klinik Vaksinasi RS St. Elisabeth Semarang.',
                    'en' => 'Adult influenza and PCV20 pneumonia immunization with physician consultation at RS St. Elisabeth Semarang.',
                ],
                'description' => [
                    'id' => '<p>Lindungi kesehatan saluran pernapasan Anda dan keluarga melalui layanan vaksinasi Influenza dan Pneumonia PCV20 di RS St. Elisabeth Semarang. Layanan mencakup pemeriksaan kelayakan klinis oleh dokter sebelum penyuntikan.</p><h3>Ketentuan Layanan</h3><ul><li>Berlaku untuk pasien dewasa dengan pendaftaran terjadwal di Klinik Vaksinasi.</li><li>Informasi ketentuan paket, ketersediaan stok vaksin, dan penjadwalan dapat dikonfirmasi melalui bagian Pendaftaran atau layanan WhatsApp resmi RS St. Elisabeth Semarang.</li></ul>',
                    'en' => '<p>Support respiratory health protection for yourself and your family through adult Influenza and PCV20 Pneumonia vaccination at RS St. Elisabeth Semarang. Visits include pre-vaccination clinical screening by a physician.</p><h3>Service Notes</h3><ul><li>Available for eligible adults by scheduled appointment at the Vaccination Clinic.</li><li>Package availability, current schedules, and fee details can be confirmed through the Registration Desk or official RS St. Elisabeth Semarang WhatsApp channel.</li></ul>',
                ],
                'start_date' => $today->copy()->subDays(10)->toDateString(),
                'end_date' => $today->copy()->addDays(45)->toDateString(),
                'is_active' => true,
                'fixture' => 'promotions/vaksinasi-influenza-pcv20.webp',
                'file' => 'promo-01-vaksinasi-pcv20.webp',
                'theme' => 'navy',
                'badge' => 'Program Vaksinasi Dewasa',
            ],
            [
                'slug' => [
                    'id' => 'paket-layanan-fisioterapi-dan-rehabilitasi-medik',
                    'en' => 'physiotherapy-and-medical-rehabilitation-package',
                ],
                'title' => [
                    'id' => 'Paket Layanan Fisioterapi dan Rehabilitasi Medik Terpadu',
                    'en' => 'Integrated Physiotherapy and Medical Rehabilitation Package',
                ],
                'shorts' => [
                    'id' => 'Pilihan sesi fisioterapi Basic, Advance, dan Premium sesuai hasil evaluasi dokter spesialis rehabilitasi medik.',
                    'en' => 'Structured Basic, Advance, and Premium physiotherapy session options guided by rehabilitation physicians.',
                ],
                'description' => [
                    'id' => '<p>Instalasi Rehabilitasi Medik RS St. Elisabeth Semarang menghadirkan paket layanan fisioterapi berjenjang untuk membantu pemulihan nyeri otot, sendi, tulang belakang, maupun pascacedera.</p><h3>Keunggulan Layanan</h3><ul><li>Dilakukan oleh fisioterapis terlatih berdasarkan program terapi dokter spesialis rehabilitasi medik.</li><li>Tersedia pilihan paket sesi sesuai kebutuhan pemulihan pasien.</li><li>Konfirmasi jadwal sesi dan informasi administrasi dapat dilakukan melalui bagian Pendaftaran RS St. Elisabeth Semarang.</li></ul>',
                    'en' => '<p>The Medical Rehabilitation Department at RS St. Elisabeth Semarang offers tiered physiotherapy packages to assist recovery from muscle, joint, spine, and post-injury conditions.</p><h3>Service Highlights</h3><ul><li>Delivered by trained physiotherapists following individualized treatment plans from rehabilitation specialists.</li><li>Multiple session options tailored to clinical recovery goals.</li><li>Confirm appointment scheduling and package details through the Registration Desk at RS St. Elisabeth Semarang.</li></ul>',
                ],
                'start_date' => $today->copy()->subDays(7)->toDateString(),
                'end_date' => $today->copy()->addDays(60)->toDateString(),
                'is_active' => true,
                'fixture' => 'promotions/paket-fisioterapi.webp',
                'file' => 'promo-02-paket-fisioterapi.webp',
                'theme' => 'teal',
                'badge' => 'Rehabilitasi Medik',
            ],
            [
                'slug' => [
                    'id' => 'paket-medical-check-up-dasar-dan-eksekutif',
                    'en' => 'basic-and-executive-medical-check-up-package',
                ],
                'title' => [
                    'id' => 'Paket Medical Check-Up Dasar dan Eksekutif RS St. Elisabeth',
                    'en' => 'Basic and Executive Medical Check-Up Packages at RS St. Elisabeth',
                ],
                'shorts' => [
                    'id' => 'Pemeriksaan kesehatan menyeluruh meliputi laboratorium, radiologi, rekam jantung, dan konsultasi hasil dokter.',
                    'en' => 'Comprehensive preventive check-up covering clinical lab panels, radiology, ECG, and physician consultation.',
                ],
                'description' => [
                    'id' => '<p>Layanan Medical Check-Up RS St. Elisabeth Semarang dirancang bagi individu maupun karyawan institusi untuk memantau fungsi organ vital dan faktor risiko penyakit metabolik secara berkala.</p><h3>Cakupan Pemeriksaan</h3><ul><li>Pemeriksaan fisik oleh dokter umum dan konsultasi hasil pemeriksaan.</li><li>Panel laboratorium darah lengkap, profil lipid, fungsi hati, fungsi ginjal, serta gula darah.</li><li>Pemeriksaan penunjang EKG dan foto toraks sesuai pilihan paket.</li></ul><p>Hubungi Unit MCU atau Pendaftaran RS St. Elisabeth Semarang untuk informasi rincian paket dan penjadwalan puasa pemeriksaan.</p>',
                    'en' => '<p>RS St. Elisabeth Semarang Medical Check-Up packages are designed for individuals and corporate teams to evaluate vital organ function and metabolic risk factors periodically.</p><h3>Included Components</h3><ul><li>Physical examination and post-screening physician review.</li><li>Complete blood count, lipid profile, liver function, kidney function, and fasting glucose tests.</li><li>ECG and chest imaging according to the selected tier.</li></ul><p>Contact our MCU Unit or Registration Desk for detailed package scope and fasting preparation scheduling.</p>',
                ],
                'start_date' => $today->copy()->subDays(5)->toDateString(),
                'end_date' => $today->copy()->addDays(50)->toDateString(),
                'is_active' => true,
                'fixture' => null,
                'file' => 'promo-03-mcu-eksekutif.webp',
                'theme' => 'slate',
                'badge' => 'Medical Check-Up',
            ],
            [
                'slug' => [
                    'id' => 'paket-skrining-kesehatan-jantung-terpadu',
                    'en' => 'integrated-heart-health-screening-package',
                ],
                'title' => [
                    'id' => 'Paket Skrining Kesehatan Jantung Terpadu',
                    'en' => 'Integrated Heart Health Screening Package',
                ],
                'shorts' => [
                    'id' => 'Evaluasi faktor risiko kardiovaskular meliputi EKG, profil lemak darah, dan konsultasi dokter spesialis jantung.',
                    'en' => 'Cardiovascular risk evaluation including ECG, lipid laboratory profile, and cardiologist consultation.',
                ],
                'description' => [
                    'id' => '<p>Skrining jantung berkala dianjurkan bagi individu berusia di atas 35 tahun atau yang memiliki riwayat keluarga hipertensi, kolesterol tinggi, maupun penyakit jantung koroner.</p><p>Rangkaian pemeriksaan mencakup EKG, profil lipid lengkap, serta konsultasi hasil bersama dokter spesialis jantung dan pembuluh darah. Informasi jadwal layanan tersedia melalui Pendaftaran RS St. Elisabeth Semarang.</p>',
                    'en' => '<p>Periodic cardiac screening is recommended for adults over 35 or those with a family history of hypertension, elevated cholesterol, or coronary artery disease.</p><p>Screening includes ECG testing, a full lipid profile, and specialist review with our cardiology team. Contact RS St. Elisabeth Semarang Registration for appointment availability.</p>',
                ],
                'start_date' => $today->copy()->subDays(3)->toDateString(),
                'end_date' => $today->copy()->addDays(40)->toDateString(),
                'is_active' => true,
                'fixture' => null,
                'file' => 'promo-04-skrining-jantung.webp',
                'theme' => 'navy',
                'badge' => 'Skrining Kardiovaskular',
            ],
            [
                'slug' => [
                    'id' => 'paket-pemeriksaan-laboratorium-profil-metabolik-diabetes',
                    'en' => 'metabolic-and-diabetes-laboratory-screening-package',
                ],
                'title' => [
                    'id' => 'Paket Pemeriksaan Laboratorium Profil Metabolik dan Diabetes',
                    'en' => 'Metabolic Profile and Diabetes Laboratory Screening Package',
                ],
                'shorts' => [
                    'id' => 'Pemantauan gula darah puasa, HbA1c, asam urat, dan kolesterol di Laboratorium Patologi Klinik 24 Jam.',
                    'en' => 'Fasting blood glucose, HbA1c, uric acid, and cholesterol panel at our 24-Hour Clinical Pathology Laboratory.',
                ],
                'description' => [
                    'id' => '<p>Pemeriksaan laboratorium metabolik membantu menilai kendali gula darah jangka menengah (HbA1c), kadar kolesterol, trigliserida, serta asam urat secara cepat dan akurat.</p><p>Pasien dianjurkan berpuasa 10 hingga 12 jam sebelum pengambilan sampel darah. Silakan konfirmasi jadwal dan ketentuan administrasi melalui Pendaftaran RS St. Elisabeth Semarang.</p>',
                    'en' => '<p>Metabolic laboratory screening evaluates medium-term glucose control (HbA1c), cholesterol fractions, triglycerides, and uric acid levels reliably.</p><p>Patients are advised to fast 10 to 12 hours prior to blood draw. Confirm scheduling and package requirements through the RS St. Elisabeth Semarang Registration Desk.</p>',
                ],
                'start_date' => $today->copy()->subDays(2)->toDateString(),
                'end_date' => $today->copy()->addDays(35)->toDateString(),
                'is_active' => true,
                'fixture' => null,
                'file' => 'promo-05-lab-metabolik.webp',
                'theme' => 'emerald',
                'badge' => 'Laboratorium Klinik',
            ],
            [
                'slug' => [
                    'id' => 'program-skrining-kesehatan-lansia-mendatang',
                    'en' => 'upcoming-senior-wellness-screening-program',
                ],
                'title' => [
                    'id' => 'Program Skrining Kesehatan Lansia Terpadu (Segera Hadir)',
                    'en' => 'Integrated Senior Wellness Screening Program (Upcoming)',
                ],
                'shorts' => [
                    'id' => 'Promo terjadwal mendatang: pemeriksaan fungsi organ dasar dan konsultasi geriatri bagi pasien lanjut usia.',
                    'en' => 'Upcoming scheduled promotion: core organ function screening and physician review tailored for senior patients.',
                ],
                'description' => [
                    'id' => '<p>Program skrining kesehatan lansia dirancang untuk membantu keluarga memantau tekanan darah, metabolisme gula, fungsi ginjal, serta kebugaran harian orang tua secara berkala.</p>',
                    'en' => '<p>The senior wellness screening program helps families monitor blood pressure, blood glucose, renal markers, and daily mobility for older loved ones.</p>',
                ],
                'start_date' => $today->copy()->addDays(5)->toDateString(),
                'end_date' => $today->copy()->addDays(65)->toDateString(),
                'is_active' => true,
                'fixture' => null,
                'file' => 'promo-06-skrining-lansia.webp',
                'theme' => 'teal',
                'badge' => 'Akan Datang - Layanan Lansia',
            ],
            [
                'slug' => [
                    'id' => 'paket-edukasi-pendampingan-kesehatan-ibu-hamil',
                    'en' => 'maternal-health-education-and-care-package',
                ],
                'title' => [
                    'id' => 'Paket Edukasi dan Pendampingan Kesehatan Ibu Hamil',
                    'en' => 'Maternal Health Education and Antenatal Care Package',
                ],
                'shorts' => [
                    'id' => 'Draf promo: rangkaian konsultasi antenatal, edukasi gizi kehamilan, dan persiapan persalinan.',
                    'en' => 'Draft promotion: antenatal consultation series, maternal nutrition education, and delivery preparation.',
                ],
                'description' => [
                    'id' => '<p>Draf program pendampingan kesehatan ibu hamil yang memadukan pemeriksaan antenatal rutin, edukasi gizi ibu dan janin, serta pengenalan ruang perawatan ibu dan anak di RS St. Elisabeth Semarang.</p>',
                    'en' => '<p>Draft maternal care package combining routine antenatal check-ups, prenatal nutrition counseling, and maternity ward orientation at RS St. Elisabeth Semarang.</p>',
                ],
                'start_date' => $today->copy()->toDateString(),
                'end_date' => $today->copy()->addDays(90)->toDateString(),
                'is_active' => false,
                'fixture' => null,
                'file' => 'promo-07-kesehatan-ibu.webp',
                'theme' => 'slate',
                'badge' => 'Draf - Kesehatan Ibu & Anak',
            ],
        ];

        $count = 0;
        foreach ($items as $item) {
            $imagePath = $media->ensureWebpAsset('promotions', $item['file'], $item['fixture'], [
                'width' => 1200,
                'height' => 1500,
                'theme' => $item['theme'],
                'badge' => $item['badge'],
                'title' => $item['title']['id'],
                'subtitle' => $item['shorts']['id'],
                'footer' => 'RS St. Elisabeth Semarang | Jl. Kawi No. 1, Semarang',
            ]);

            $existing = $this->findTrashedDemoByBilingualSlug(Promotion::class, $item['slug']['id'], $item['slug']['en']);

            if ($existing instanceof Promotion) {
                $existing->restore();
                $resolvedSlugs = $this->resolveUniqueBilingualSlugs(
                    Promotion::class,
                    $item['slug']['id'],
                    $item['slug']['en'],
                    $existing->id,
                );
                $existing->fill([
                    'title' => $item['title'],
                    'slug' => $resolvedSlugs,
                    'shorts' => $item['shorts'],
                    'description' => $item['description'],
                    'image_path' => $imagePath,
                    'start_date' => $item['start_date'],
                    'end_date' => $item['end_date'],
                    'is_active' => $item['is_active'],
                ]);
                $existing->save();
            } else {
                $resolvedSlugs = $this->resolveUniqueBilingualSlugs(
                    Promotion::class,
                    $item['slug']['id'],
                    $item['slug']['en'],
                );
                Promotion::create([
                    'title' => $item['title'],
                    'slug' => $resolvedSlugs,
                    'shorts' => $item['shorts'],
                    'description' => $item['description'],
                    'image_path' => $imagePath,
                    'start_date' => $item['start_date'],
                    'end_date' => $item['end_date'],
                    'is_active' => $item['is_active'],
                    'created_by' => self::DEMO_MARKER,
                ]);
            }

            $count++;
        }

        return $count;
    }

    private function seedFacilityServices(PresentationMediaFactory $media): int
    {
        $items = [
            [
                'slug' => [
                    'id' => 'instalasi-gawat-darurat-24-jam',
                    'en' => '24-hour-emergency-department',
                ],
                'name' => [
                    'id' => 'Instalasi Gawat Darurat (IGD) 24 Jam',
                    'en' => '24-Hour Emergency Department (ER)',
                ],
                'short_description' => [
                    'id' => 'Penanganan kegawatdaruratan medis, bedah, dan trauma selama 24 jam dengan alur triase cepat serta dukungan ruang resusitasi.',
                    'en' => 'Round-the-clock medical, surgical, and trauma emergency care supported by rapid triage and dedicated resuscitation rooms.',
                ],
                'description' => [
                    'id' => '<p>Instalasi Gawat Darurat (IGD) RS St. Elisabeth Semarang beroperasi penuh 24 jam setiap hari untuk menangani pasien dengan kondisi gawat darurat medis, bedah, kebidanan, maupun anak.</p><h3>Fasilitas & Alur Layanan</h3><ul><li>Sistem triase terstruktur untuk menentukan prioritas penanganan sesuai tingkat kegawatan.</li><li>Ruang resusitasi, ruang observasi, serta ruang tindakan bedah minor.</li><li>Akses langsung ke Instalasi Radiologi, Laboratorium 24 Jam, Farmasi, dan Ruang Rawat Intensif.</li></ul>',
                    'en' => '<p>The Emergency Department at RS St. Elisabeth Semarang operates 24 hours a day to manage urgent medical, surgical, obstetric, and pediatric emergencies.</p><h3>Capabilities & Care Workflow</h3><ul><li>Structured triage system prioritizing care by clinical urgency.</li><li>Dedicated resuscitation bay, observation area, and minor procedure rooms.</li><li>Direct coordination with 24-hour radiology, clinical laboratory, pharmacy, and intensive care units.</li></ul>',
                ],
                'category' => 'Layanan 24 Jam',
                'highlights' => [
                    'Siaga 24 Jam Penuh',
                    'Sistem Triase Terstruktur',
                    'Ruang Resusitasi & Observasi',
                    'Terintegrasi Lab & Radiologi 24 Jam',
                ],
                'wa_link_text' => [
                    'id' => 'Hubungi Informasi IGD',
                    'en' => 'Contact ER Information',
                ],
                'wa_prefilled_message' => [
                    'id' => 'Halo RS St. Elisabeth Semarang, saya memerlukan informasi layanan IGD 24 Jam.',
                    'en' => 'Hello RS St. Elisabeth Semarang, I would like information about the 24-Hour Emergency Department.',
                ],
                'has_appointment_cta' => false,
                'fixture' => 'facility_services/igd-24-jam.webp',
                'file' => 'facility-01-igd-24-jam.webp',
                'theme' => 'navy',
            ],
            [
                'slug' => [
                    'id' => 'klinik-mata-dan-bedah-mikro',
                    'en' => 'ophthalmology-and-microsurgery-clinic',
                ],
                'name' => [
                    'id' => 'Klinik Mata & Bedah Mikro',
                    'en' => 'Ophthalmology & Microsurgery Clinic',
                ],
                'short_description' => [
                    'id' => 'Layanan pemeriksaan refraksi, evaluasi katarak, glaukoma, serta tindakan bedah mikro mata bersama dokter spesialis mata.',
                    'en' => 'Comprehensive eye examination, cataract and glaucoma evaluation, and ophthalmic microsurgery by eye specialists.',
                ],
                'description' => [
                    'id' => '<p>Klinik Mata RS St. Elisabeth Semarang melayani pemeriksaan kesehatan mata menyeluruh bagi anak, dewasa, hingga pasien lanjut usia dengan dukungan peralatan diagnostik oftalmologi modern.</p><h3>Lingkup Pelayanan</h3><ul><li>Pemeriksaan ketajaman penglihatan, tekanan bola mata, dan evaluasi retina.</li><li>Konsultasi serta persiapan tindakan operasi katarak dan kelainan segmen anterior.</li><li>Pemantauan berkala bagi pasien diabetes dan hipertensi yang berisiko mengalami gangguan retina.</li></ul>',
                    'en' => '<p>The Ophthalmology Clinic at RS St. Elisabeth Semarang provides comprehensive eye care for children, adults, and seniors supported by modern ophthalmic diagnostic instruments.</p><h3>Clinical Scope</h3><ul><li>Visual acuity testing, intraocular pressure measurement, and retinal evaluation.</li><li>Cataract consultation, preoperative assessment, and anterior-segment procedures.</li><li>Routine retinal monitoring for patients with diabetes or hypertension.</li></ul>',
                ],
                'category' => 'Layanan Medis',
                'highlights' => [
                    'Dokter Spesialis Mata Berpengalaman',
                    'Diagnostik Oftalmologi Modern',
                    'Evaluasi Katarak & Glaukoma',
                    'Skrining Retina Pasien Kronis',
                ],
                'wa_link_text' => [
                    'id' => 'Tanya Jadwal Klinik Mata',
                    'en' => 'Ask About Eye Clinic Schedule',
                ],
                'wa_prefilled_message' => [
                    'id' => 'Halo RS St. Elisabeth Semarang, saya ingin menanyakan jadwal layanan Klinik Mata.',
                    'en' => 'Hello RS St. Elisabeth Semarang, I would like to ask about Ophthalmology Clinic schedules.',
                ],
                'has_appointment_cta' => true,
                'fixture' => 'facility_services/klinik-mata-bedah-mikro.webp',
                'file' => 'facility-02-klinik-mata.webp',
                'theme' => 'teal',
            ],
            [
                'slug' => [
                    'id' => 'instalasi-radiologi-dan-pencitraan-diagnostik',
                    'en' => 'radiology-and-diagnostic-imaging',
                ],
                'name' => [
                    'id' => 'Instalasi Radiologi & Pencitraan Diagnostik',
                    'en' => 'Radiology & Diagnostic Imaging Center',
                ],
                'short_description' => [
                    'id' => 'Layanan pencitraan medis meliputi foto rontgen digital, USG diagnostik, serta CT Scan untuk mendukung ketepatan diagnosis klinis.',
                    'en' => 'Medical imaging services including digital X-ray, diagnostic ultrasound, and CT scanning to support accurate clinical diagnosis.',
                ],
                'description' => [
                    'id' => '<p>Instalasi Radiologi RS St. Elisabeth Semarang menyediakan layanan pencitraan diagnostik bagi pasien rawat jalan, rawat inap, maupun kasus gawat darurat dengan pengawasan dokter spesialis radiologi.</p><h3>Layanan Tersedia</h3><ul><li>Radiografi digital (foto toraks, tulang, dan pemeriksaan kontras sesuai indikasi).</li><li>Ultrasonografi (USG) abdomen, kebidanan, serta vaskular.</li><li>CT Scan diagnostik untuk evaluasi trauma, saraf, dan organ dalam.</li></ul>',
                    'en' => '<p>The Radiology Department at RS St. Elisabeth Semarang serves outpatient, inpatient, and emergency imaging needs under the supervision of board-certified radiologists.</p><h3>Available Modalities</h3><ul><li>Digital radiography for chest, orthopedic, and indicated contrast studies.</li><li>Abdominal, obstetric, and vascular ultrasound imaging.</li><li>Diagnostic CT scanning for neurological, trauma, and internal organ assessment.</li></ul>',
                ],
                'category' => 'Layanan Penunjang',
                'highlights' => [
                    'Radiografi Digital & USG',
                    'Layanan CT Scan Diagnostik',
                    'Interpretasi Dokter Spesialis Radiologi',
                    'Dukungan Kasus IGD 24 Jam',
                ],
                'wa_link_text' => [
                    'id' => 'Informasi Layanan Radiologi',
                    'en' => 'Radiology Service Information',
                ],
                'wa_prefilled_message' => [
                    'id' => 'Halo RS St. Elisabeth Semarang, saya ingin menanyakan prosedur pemeriksaan Radiologi.',
                    'en' => 'Hello RS St. Elisabeth Semarang, I would like information about Radiology imaging procedures.',
                ],
                'has_appointment_cta' => true,
                'fixture' => null,
                'file' => 'facility-03-radiologi.webp',
                'theme' => 'slate',
            ],
            [
                'slug' => [
                    'id' => 'laboratorium-patologi-klinik-24-jam',
                    'en' => '24-hour-clinical-pathology-laboratory',
                ],
                'name' => [
                    'id' => 'Laboratorium Patologi Klinik 24 Jam',
                    'en' => '24-Hour Clinical Pathology Laboratory',
                ],
                'short_description' => [
                    'id' => 'Pemeriksaan hematologi, kimia klinik, imunologi, dan mikrobiologi dengan kendali mutu ketat selama 24 jam.',
                    'en' => 'Hematology, clinical chemistry, immunology, and microbiology testing backed by strict quality assurance 24 hours a day.',
                ],
                'description' => [
                    'id' => '<p>Laboratorium Patologi Klinik RS St. Elisabeth Semarang melayani pemeriksaan sampel darah, urin, dan spesimen klinis lainnya sepanjang 24 jam guna mendukung kecepatan diagnosis dokter.</p><h3>Jenis Pemeriksaan</h3><ul><li>Hematologi lengkap, hemostasis, dan golongan darah.</li><li>Kimia klinik (fungsi hati, ginjal, profil lipid, gula darah, HbA1c, dan elektrolit).</li><li>Pemeriksaan imunologi, serologi, serta penunjang Medical Check-Up.</li></ul>',
                    'en' => '<p>The Clinical Pathology Laboratory at RS St. Elisabeth Semarang provides 24-hour diagnostic testing of blood, urine, and clinical specimens to support timely clinical decision-making.</p><h3>Testing Panels</h3><ul><li>Complete hematology, coagulation, and blood typing panels.</li><li>Clinical chemistry covering liver, renal, lipid, glucose, HbA1c, and electrolyte markers.</li><li>Immunology, serology, and Medical Check-Up diagnostic panels.</li></ul>',
                ],
                'category' => 'Layanan 24 Jam',
                'highlights' => [
                    'Beroperasi 24 Jam Setiap Hari',
                    'Kendali Mutu Internal & Eksternal',
                    'Hasil Terintegrasi Rekam Medis',
                    'Melayani Pasien Umum & MCU',
                ],
                'wa_link_text' => [
                    'id' => 'Informasi Pemeriksaan Lab',
                    'en' => 'Laboratory Inquiry',
                ],
                'wa_prefilled_message' => [
                    'id' => 'Halo RS St. Elisabeth Semarang, saya ingin menanyakan persiapan pemeriksaan Laboratorium.',
                    'en' => 'Hello RS St. Elisabeth Semarang, I would like information about Laboratory test preparation.',
                ],
                'has_appointment_cta' => true,
                'fixture' => null,
                'file' => 'facility-04-laboratorium.webp',
                'theme' => 'emerald',
            ],
            [
                'slug' => [
                    'id' => 'poliklinik-spesialis-dan-subspesialis',
                    'en' => 'specialist-and-subspecialist-polyclinics',
                ],
                'name' => [
                    'id' => 'Poliklinik Spesialis & Subspesialis',
                    'en' => 'Specialist & Subspecialist Polyclinics',
                ],
                'short_description' => [
                    'id' => 'Layanan rawat jalan terpadu mencakup Penyakit Dalam, Jantung, Saraf, Anak, Kebidanan, Bedah, Ortopedi, dan klinik spesialis lainnya.',
                    'en' => 'Comprehensive outpatient clinics spanning Internal Medicine, Cardiology, Neurology, Pediatrics, Obstetrics, Surgery, Orthopedics, and more.',
                ],
                'description' => [
                    'id' => '<p>Poliklinik Rawat Jalan RS St. Elisabeth Semarang menghadirkan layanan konsultasi dokter spesialis dan subspesialis dalam lingkungan ruang tunggu yang tertib serta terhubung langsung dengan Farmasi, Laboratorium, dan Radiologi.</p><h3>Klinik Utama</h3><ul><li>Penyakit Dalam, Jantung & Pembuluh Darah, Paru, dan Saraf.</li><li>Kesehatan Anak, Kebidanan & Kandungan, serta Klinik Laktasi.</li><li>Bedah Umum, Bedah Ortopedi, THT-KL, Kulit & Kelamin, serta Gigi & Mulut.</li></ul>',
                    'en' => '<p>Outpatient Polyclinics at RS St. Elisabeth Semarang offer specialist and subspecialist consultations in orderly waiting areas directly connected to Pharmacy, Laboratory, and Radiology services.</p><h3>Core Clinics</h3><ul><li>Internal Medicine, Cardiology, Pulmonology, and Neurology.</li><li>Pediatrics, Obstetrics & Gynecology, and Maternal Support Clinics.</li><li>General Surgery, Orthopedics, ENT, Dermatology, and Dental Care.</li></ul>',
                ],
                'category' => 'Layanan Medis',
                'highlights' => [
                    'Beragam Klinik Spesialis & Subspesialis',
                    'Pendaftaran Daring & Jadwal Terbuka',
                    'Terhubung Langsung ke Farmasi',
                    'Ruang Tunggu Nyaman & Tertib',
                ],
                'wa_link_text' => [
                    'id' => 'Cek Informasi Poliklinik',
                    'en' => 'Check Polyclinic Information',
                ],
                'wa_prefilled_message' => [
                    'id' => 'Halo RS St. Elisabeth Semarang, saya ingin menanyakan jadwal poliklinik spesialis.',
                    'en' => 'Hello RS St. Elisabeth Semarang, I would like to inquire about specialist clinic schedules.',
                ],
                'has_appointment_cta' => true,
                'fixture' => null,
                'file' => 'facility-05-poliklinik.webp',
                'theme' => 'navy',
            ],
            [
                'slug' => [
                    'id' => 'instalasi-rehabilitasi-medik-dan-fisioterapi',
                    'en' => 'medical-rehabilitation-and-physiotherapy-unit',
                ],
                'name' => [
                    'id' => 'Instalasi Rehabilitasi Medik & Fisioterapi',
                    'en' => 'Medical Rehabilitation & Physiotherapy Unit',
                ],
                'short_description' => [
                    'id' => 'Program pemulihan gerak, nyeri muskuloskeletal, pascastroke, dan terapi wicara bersama dokter spesialis rehabilitasi medik dan fisioterapis.',
                    'en' => 'Functional mobility restoration, musculoskeletal pain therapy, and post-stroke rehabilitation guided by specialists and physiotherapists.',
                ],
                'description' => [
                    'id' => '<p>Instalasi Rehabilitasi Medik RS St. Elisabeth Semarang mendampingi pasien dalam memulihkan kemandirian gerak dan kualitas hidup pascaoperasi, pascastroke, maupun akibat gangguan sendi dan tulang belakang.</p><h3>Program Terapi</h3><ul><li>Fisioterapi muskuloskeletal dan latihan penguatan sendi bertahap.</li><li>Rehabilitasi neurologis pascastroke dan gangguan keseimbangan.</li><li>Terapi modalitas elektroterapi, ultrasonografi terapi, serta edukasi latihan rumah.</li></ul>',
                    'en' => '<p>The Medical Rehabilitation Unit at RS St. Elisabeth Semarang supports patients rebuilding functional mobility after surgery, stroke, or musculoskeletal injury.</p><h3>Therapy Programs</h3><ul><li>Musculoskeletal physiotherapy and progressive joint conditioning.</li><li>Post-stroke neurological rehabilitation and balance retraining.</li><li>Therapeutic modalities alongside practical home-exercise education.</li></ul>',
                ],
                'category' => 'Layanan Penunjang',
                'highlights' => [
                    'Dokter Spesialis Rehabilitasi Medik',
                    'Fisioterapis Bersertifikat',
                    'Pemulihan Pascastroke & Ortopedi',
                    'Paket Terapi Berjenjang',
                ],
                'wa_link_text' => [
                    'id' => 'Daftar Konsultasi Fisioterapi',
                    'en' => 'Inquire About Physiotherapy',
                ],
                'wa_prefilled_message' => [
                    'id' => 'Halo RS St. Elisabeth Semarang, saya ingin menanyakan layanan Rehabilitasi Medik dan Fisioterapi.',
                    'en' => 'Hello RS St. Elisabeth Semarang, I would like to inquire about Medical Rehabilitation and Physiotherapy.',
                ],
                'has_appointment_cta' => true,
                'fixture' => null,
                'file' => 'facility-06-rehabilitasi-medik.webp',
                'theme' => 'teal',
            ],
        ];

        $count = 0;
        foreach ($items as $index => $item) {
            $imagePath = $media->ensureWebpAsset('facility_services', $item['file'], $item['fixture'], [
                'width' => 1280,
                'height' => 720,
                'theme' => $item['theme'],
                'badge' => 'Fasilitas & Layanan | '.$item['category'],
                'title' => $item['name']['id'],
                'subtitle' => $item['short_description']['id'],
            ]);

            $existing = $this->findTrashedDemoByBilingualSlug(FacilityService::class, $item['slug']['id'], $item['slug']['en']);

            if ($existing instanceof FacilityService) {
                $existing->restore();
                $resolvedSlugs = $this->resolveUniqueBilingualSlugs(
                    FacilityService::class,
                    $item['slug']['id'],
                    $item['slug']['en'],
                    $existing->id,
                );
                $existing->fill([
                    'name' => $item['name'],
                    'slug' => $resolvedSlugs,
                    'short_description' => $item['short_description'],
                    'description' => $item['description'],
                    'image_path' => $imagePath,
                    'category' => $item['category'],
                    'highlights' => $item['highlights'],
                    'wa_link_text' => $item['wa_link_text'],
                    'wa_prefilled_message' => $item['wa_prefilled_message'],
                    'has_appointment_cta' => $item['has_appointment_cta'],
                    'sort_order' => $index + 1,
                    'is_active' => true,
                ]);
                $existing->save();
            } else {
                $resolvedSlugs = $this->resolveUniqueBilingualSlugs(
                    FacilityService::class,
                    $item['slug']['id'],
                    $item['slug']['en'],
                );
                FacilityService::create([
                    'name' => $item['name'],
                    'slug' => $resolvedSlugs,
                    'short_description' => $item['short_description'],
                    'description' => $item['description'],
                    'image_path' => $imagePath,
                    'category' => $item['category'],
                    'highlights' => $item['highlights'],
                    'wa_link_text' => $item['wa_link_text'],
                    'wa_prefilled_message' => $item['wa_prefilled_message'],
                    'has_appointment_cta' => $item['has_appointment_cta'],
                    'sort_order' => $index + 1,
                    'is_active' => true,
                    'created_by' => self::DEMO_MARKER,
                ]);
            }

            $count++;
        }

        return $count;
    }

    private function seedRoomFacilities(PresentationMediaFactory $media): int
    {
        $items = [
            [
                'slug' => [
                    'id' => 'ruang-perawatan-president-suite',
                    'en' => 'president-suite-inpatient-room',
                ],
                'name' => [
                    'id' => 'President Suite',
                    'en' => 'President Suite',
                ],
                'tagline' => [
                    'id' => 'Ruang perawatan luas dengan area tamu, ruang makan, dan mini kitchen untuk privasi keluarga',
                    'en' => 'Spacious private care suite with lounge, dining area, and mini kitchen for family comfort',
                ],
                'description' => [
                    'id' => '<p>Ruang President Suite RS St. Elisabeth Semarang berukuran 10 x 9,8 m2, dirancang untuk memberikan ketenangan maksimal selama masa pemulihan pasien sekaligus kenyamanan bagi keluarga pendamping.</p><p>Informasi ketersediaan kamar dan persyaratan administrasi rawat inap dapat dikonfirmasi melalui bagian Pendaftaran Rawat Inap (Admission).</p>',
                    'en' => '<p>The President Suite at RS St. Elisabeth Semarang measures 10 x 9.8 m2, thoughtfully arranged to support calm inpatient recovery alongside generous living space for accompanying family members.</p><p>Room availability and inpatient admission details can be confirmed through the Inpatient Admission Desk.</p>',
                ],
                'room_size' => '10 x 9,8 m2',
                'bed_count' => 1,
                'max_companion' => 2,
                'amenities' => [
                    [
                        'group' => ['id' => 'Fasilitas Utama', 'en' => 'Primary Facilities'],
                        'items' => [
                            ['name' => ['id' => '1 Tempat Tidur Pasien', 'en' => '1 Patient Bed'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => '1 Tempat Tidur Penunggu', 'en' => '1 Companion Bed'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => '2 Kamar Mandi Dalam', 'en' => '2 En-Suite Bathrooms'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => '1 Set Meja Kursi Tamu & Meja Makan', 'en' => 'Guest Lounge & Dining Set'], 'value' => null, 'show_in_comparison' => false],
                            ['name' => ['id' => 'TV LED & AC', 'en' => 'LED TV & Air Conditioning'], 'value' => null, 'show_in_comparison' => true],
                        ],
                    ],
                    [
                        'group' => ['id' => 'Fasilitas Tambahan', 'en' => 'Supplementary Facilities'],
                        'items' => [
                            ['name' => ['id' => 'Kulkas, Microwave & Dispenser', 'en' => 'Refrigerator, Microwave & Water Dispenser'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => 'Mini Kitchen', 'en' => 'Mini Kitchen'], 'value' => null, 'show_in_comparison' => false],
                            ['name' => ['id' => 'Perlengkapan Mandi & Sarapan/Snack Penunggu', 'en' => 'Toiletries & Companion Breakfast/Snack'], 'value' => null, 'show_in_comparison' => false],
                        ],
                    ],
                ],
                'highlight_tags' => [
                    ['icon' => 'fa-solid fa-bed', 'label' => ['id' => '1 Bed + Bed Penunggu', 'en' => '1 Bed + Companion Bed']],
                    ['icon' => 'fa-solid fa-utensils', 'label' => ['id' => 'Mini Kitchen & Ruang Makan', 'en' => 'Mini Kitchen & Dining']],
                    ['icon' => 'fa-solid fa-bath', 'label' => ['id' => '2 Kamar Mandi Dalam', 'en' => '2 En-Suite Bathrooms']],
                ],
                'whatsapp_text' => [
                    'id' => 'Halo RS St. Elisabeth Semarang, saya ingin menanyakan ketersediaan kamar rawat inap kelas President Suite.',
                    'en' => 'Hello RS St. Elisabeth Semarang, I would like to inquire about President Suite inpatient room availability.',
                ],
                'fixture' => 'room-facilities/president-suite.webp',
                'file' => 'room-01-president-suite.webp',
                'theme' => 'navy',
            ],
            [
                'slug' => [
                    'id' => 'ruang-perawatan-suite',
                    'en' => 'suite-inpatient-room',
                ],
                'name' => [
                    'id' => 'Suite',
                    'en' => 'Suite',
                ],
                'tagline' => [
                    'id' => 'Kamar rawat inap privat berukuran 6 x 7 m2 dengan ruang tamu dan sofa bed pendamping',
                    'en' => 'Private 6 x 7 m2 inpatient room featuring guest seating and a companion sofa bed',
                ],
                'description' => [
                    'id' => '<p>Ruang Suite menghadirkan suasana pemulihan privat seluas 6 x 7 m2 dengan fasilitas tempat tidur pasien elektrik, set meja kursi tamu, serta sofa bed untuk keluarga penunggu.</p><p>Silakan hubungi bagian Admission RS St. Elisabeth Semarang untuk informasi ketersediaan kamar.</p>',
                    'en' => '<p>The Suite room offers a quiet 6 x 7 m2 private recovery environment equipped with a patient bed, guest seating area, and companion sofa bed.</p><p>Contact the Admission Desk at RS St. Elisabeth Semarang to confirm current room availability.</p>',
                ],
                'room_size' => '6 x 7 m2',
                'bed_count' => 1,
                'max_companion' => 1,
                'amenities' => [
                    [
                        'group' => ['id' => 'Fasilitas Utama', 'en' => 'Primary Facilities'],
                        'items' => [
                            ['name' => ['id' => '1 Tempat Tidur Pasien', 'en' => '1 Patient Bed'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => 'Kamar Mandi Dalam', 'en' => 'En-Suite Bathroom'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => '1 Set Meja Kursi Tamu & Sofa Bed', 'en' => 'Guest Seating Set & Sofa Bed'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => 'TV LED & AC', 'en' => 'LED TV & Air Conditioning'], 'value' => null, 'show_in_comparison' => true],
                        ],
                    ],
                    [
                        'group' => ['id' => 'Fasilitas Tambahan', 'en' => 'Supplementary Facilities'],
                        'items' => [
                            ['name' => ['id' => 'Kulkas', 'en' => 'Refrigerator'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => 'Perlengkapan Mandi', 'en' => 'Complimentary Toiletries'], 'value' => null, 'show_in_comparison' => false],
                            ['name' => ['id' => 'Sarapan & Snack untuk 1 Orang Penunggu', 'en' => 'Breakfast & Snack for 1 Companion'], 'value' => null, 'show_in_comparison' => false],
                        ],
                    ],
                ],
                'highlight_tags' => [
                    ['icon' => 'fa-solid fa-bed', 'label' => ['id' => 'Kamar Privat 6 x 7 m2', 'en' => 'Private 6 x 7 m2 Room']],
                    ['icon' => 'fa-solid fa-couch', 'label' => ['id' => 'Sofa Bed & Area Tamu', 'en' => 'Sofa Bed & Guest Area']],
                    ['icon' => 'fa-solid fa-mug-hot', 'label' => ['id' => 'Sarapan 1 Penunggu', 'en' => 'Companion Breakfast']],
                ],
                'whatsapp_text' => [
                    'id' => 'Halo RS St. Elisabeth Semarang, saya ingin menanyakan ketersediaan kamar rawat inap kelas Suite.',
                    'en' => 'Hello RS St. Elisabeth Semarang, I would like to inquire about Suite inpatient room availability.',
                ],
                'fixture' => 'room-facilities/suite.webp',
                'file' => 'room-02-suite.webp',
                'theme' => 'teal',
            ],
            [
                'slug' => [
                    'id' => 'ruang-perawatan-executive',
                    'en' => 'executive-inpatient-room',
                ],
                'name' => [
                    'id' => 'Executive',
                    'en' => 'Executive',
                ],
                'tagline' => [
                    'id' => 'Kamar rawat inap satu tempat tidur berukuran 4 x 7 m2 dengan area tamu dan sofa bed nyaman',
                    'en' => 'Single-bed 4 x 7 m2 inpatient room with guest seating and a comfortable sofa bed',
                ],
                'description' => [
                    'id' => '<p>Ruang Executive berukuran 4 x 7 m2 menawarkan tata ruang rapi dan privat bagi 1 pasien dengan kelengkapan kamar mandi dalam, set kursi tamu, sofa bed penunggu, kulkas, serta perlengkapan mandi.</p>',
                    'en' => '<p>The Executive room measures 4 x 7 m2 and offers a calm single-occupancy layout complete with an en-suite bathroom, guest seating, companion sofa bed, refrigerator, and bath amenities.</p>',
                ],
                'room_size' => '4 x 7 m2',
                'bed_count' => 1,
                'max_companion' => 1,
                'amenities' => [
                    [
                        'group' => ['id' => 'Fasilitas Utama', 'en' => 'Primary Facilities'],
                        'items' => [
                            ['name' => ['id' => '1 Tempat Tidur Pasien', 'en' => '1 Patient Bed'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => 'Kamar Mandi Dalam', 'en' => 'En-Suite Bathroom'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => '1 Set Meja Kursi Tamu & Sofa Bed', 'en' => 'Guest Seating & Sofa Bed'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => 'TV LED & AC', 'en' => 'LED TV & Air Conditioning'], 'value' => null, 'show_in_comparison' => true],
                        ],
                    ],
                    [
                        'group' => ['id' => 'Fasilitas Tambahan', 'en' => 'Supplementary Facilities'],
                        'items' => [
                            ['name' => ['id' => 'Kulkas', 'en' => 'Refrigerator'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => 'Perlengkapan Mandi', 'en' => 'Toiletries'], 'value' => null, 'show_in_comparison' => false],
                        ],
                    ],
                ],
                'highlight_tags' => [
                    ['icon' => 'fa-solid fa-bed', 'label' => ['id' => '1 Pasien Privat', 'en' => 'Private Single Room']],
                    ['icon' => 'fa-solid fa-couch', 'label' => ['id' => 'Sofa Bed Penunggu', 'en' => 'Companion Sofa Bed']],
                    ['icon' => 'fa-solid fa-snowflake', 'label' => ['id' => 'AC, TV LED & Kulkas', 'en' => 'AC, LED TV & Fridge']],
                ],
                'whatsapp_text' => [
                    'id' => 'Halo RS St. Elisabeth Semarang, saya ingin menanyakan ketersediaan kamar rawat inap kelas Executive.',
                    'en' => 'Hello RS St. Elisabeth Semarang, I would like to inquire about Executive inpatient room availability.',
                ],
                'fixture' => 'room-facilities/executive.webp',
                'file' => 'room-03-executive.webp',
                'theme' => 'slate',
            ],
            [
                'slug' => [
                    'id' => 'ruang-perawatan-vip',
                    'en' => 'vip-inpatient-room',
                ],
                'name' => [
                    'id' => 'VIP',
                    'en' => 'VIP',
                ],
                'tagline' => [
                    'id' => 'Kamar privat berukuran 4 x 6 m2 dilengkapi sofa bed, TV LED, AC, dan kulkas',
                    'en' => 'Private 4 x 6 m2 inpatient room with sofa bed, LED TV, AC, and refrigerator',
                ],
                'description' => [
                    'id' => '<p>Ruang VIP RS St. Elisabeth Semarang berukuran 4 x 6 m2 memberikan privasi penuh bagi satu pasien dengan pencahayaan alami, kamar mandi dalam, sofa bed penunggu, TV LED, AC, serta kulkas.</p>',
                    'en' => '<p>VIP inpatient rooms at RS St. Elisabeth Semarang measure 4 x 6 m2, providing private single-patient accommodation with natural light, an en-suite bathroom, companion sofa bed, LED TV, AC, and refrigerator.</p>',
                ],
                'room_size' => '4 x 6 m2',
                'bed_count' => 1,
                'max_companion' => 1,
                'amenities' => [
                    [
                        'group' => ['id' => 'Fasilitas Utama', 'en' => 'Primary Facilities'],
                        'items' => [
                            ['name' => ['id' => '1 Tempat Tidur Pasien', 'en' => '1 Patient Bed'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => 'Kamar Mandi Dalam', 'en' => 'En-Suite Bathroom'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => 'Sofa Bed Penunggu', 'en' => 'Companion Sofa Bed'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => 'TV LED & AC', 'en' => 'LED TV & Air Conditioning'], 'value' => null, 'show_in_comparison' => true],
                        ],
                    ],
                    [
                        'group' => ['id' => 'Fasilitas Tambahan', 'en' => 'Supplementary Facilities'],
                        'items' => [
                            ['name' => ['id' => 'Kulkas', 'en' => 'Refrigerator'], 'value' => null, 'show_in_comparison' => true],
                        ],
                    ],
                ],
                'highlight_tags' => [
                    ['icon' => 'fa-solid fa-bed', 'label' => ['id' => 'Kamar Privat 4 x 6 m2', 'en' => 'Private 4 x 6 m2']],
                    ['icon' => 'fa-solid fa-couch', 'label' => ['id' => 'Sofa Bed', 'en' => 'Sofa Bed']],
                    ['icon' => 'fa-solid fa-tv', 'label' => ['id' => 'TV LED & Kulkas', 'en' => 'LED TV & Fridge']],
                ],
                'whatsapp_text' => [
                    'id' => 'Halo RS St. Elisabeth Semarang, saya ingin menanyakan ketersediaan kamar rawat inap kelas VIP.',
                    'en' => 'Hello RS St. Elisabeth Semarang, I would like to inquire about VIP inpatient room availability.',
                ],
                'fixture' => 'room-facilities/vip.webp',
                'file' => 'room-04-vip.webp',
                'theme' => 'navy',
            ],
            [
                'slug' => [
                    'id' => 'ruang-perawatan-kelas-1',
                    'en' => 'class-1-inpatient-room',
                ],
                'name' => [
                    'id' => 'Kelas 1',
                    'en' => 'Class 1',
                ],
                'tagline' => [
                    'id' => 'Ruang perawatan nyaman berukuran 4 x 3 m2 dengan 1 tempat tidur pasien dan fasilitas lengkap',
                    'en' => 'Comfortable 4 x 3 m2 single-bed care room with essential inpatient amenities',
                ],
                'description' => [
                    'id' => '<p>Ruang Kelas 1 berukuran 4 x 3 m2 diperuntukkan bagi 1 pasien dengan dukungan kamar mandi dalam, sofa bed penunggu, TV LED, AC, serta kulkas untuk kenyamanan selama perawatan.</p>',
                    'en' => '<p>Class 1 rooms measure 4 x 3 m2 and accommodate 1 patient with an en-suite bathroom, companion sofa bed, LED TV, air conditioning, and refrigerator.</p>',
                ],
                'room_size' => '4 x 3 m2',
                'bed_count' => 1,
                'max_companion' => 1,
                'amenities' => [
                    [
                        'group' => ['id' => 'Fasilitas Utama', 'en' => 'Primary Facilities'],
                        'items' => [
                            ['name' => ['id' => '1 Tempat Tidur Pasien', 'en' => '1 Patient Bed'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => 'Kamar Mandi Dalam', 'en' => 'En-Suite Bathroom'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => 'Sofa Bed', 'en' => 'Sofa Bed'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => 'TV LED & AC', 'en' => 'LED TV & Air Conditioning'], 'value' => null, 'show_in_comparison' => true],
                        ],
                    ],
                    [
                        'group' => ['id' => 'Fasilitas Tambahan', 'en' => 'Supplementary Facilities'],
                        'items' => [
                            ['name' => ['id' => 'Kulkas', 'en' => 'Refrigerator'], 'value' => null, 'show_in_comparison' => true],
                        ],
                    ],
                ],
                'highlight_tags' => [
                    ['icon' => 'fa-solid fa-bed', 'label' => ['id' => '1 Tempat Tidur', 'en' => '1 Patient Bed']],
                    ['icon' => 'fa-solid fa-bath', 'label' => ['id' => 'Kamar Mandi Dalam', 'en' => 'En-Suite Bath']],
                    ['icon' => 'fa-solid fa-snowflake', 'label' => ['id' => 'AC & TV LED', 'en' => 'AC & LED TV']],
                ],
                'whatsapp_text' => [
                    'id' => 'Halo RS St. Elisabeth Semarang, saya ingin menanyakan ketersediaan kamar rawat inap Kelas 1.',
                    'en' => 'Hello RS St. Elisabeth Semarang, I would like to inquire about Class 1 inpatient room availability.',
                ],
                'fixture' => 'room-facilities/kelas-1.webp',
                'file' => 'room-05-kelas-1.webp',
                'theme' => 'emerald',
            ],
            [
                'slug' => [
                    'id' => 'ruang-perawatan-kelas-2',
                    'en' => 'class-2-inpatient-room',
                ],
                'name' => [
                    'id' => 'Kelas 2',
                    'en' => 'Class 2',
                ],
                'tagline' => [
                    'id' => 'Kamar perawatan bersih berkapasitas 2 tempat tidur dengan tirai privasi dan pemantauan perawat 24 jam',
                    'en' => 'Clean two-bed inpatient room with privacy curtains and 24-hour nursing support',
                ],
                'description' => [
                    'id' => '<p>Ruang Kelas 2 RS St. Elisabeth Semarang menyediakan kapasitas 2 tempat tidur pasien yang dilengkapi tirai sekat privasi, oksigen sentral, bel panggilan perawat, AC, TV LED bersama, serta kamar mandi dalam.</p>',
                    'en' => '<p>Class 2 rooms at RS St. Elisabeth Semarang accommodate 2 patients with privacy curtains, central oxygen, nurse call buttons, air conditioning, shared LED TV, and an en-suite bathroom.</p>',
                ],
                'room_size' => '5 x 6 m2',
                'bed_count' => 2,
                'max_companion' => 1,
                'amenities' => [
                    [
                        'group' => ['id' => 'Fasilitas Utama', 'en' => 'Primary Facilities'],
                        'items' => [
                            ['name' => ['id' => '2 Tempat Tidur Pasien dengan Tirai Privasi', 'en' => '2 Patient Beds with Privacy Curtains'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => 'Kamar Mandi Dalam', 'en' => 'En-Suite Bathroom'], 'value' => null, 'show_in_comparison' => true],
                            ['name' => ['id' => 'Oksigen Sentral & Bel Panggilan Perawat', 'en' => 'Central Oxygen & Nurse Call System'], 'value' => null, 'show_in_comparison' => false],
                            ['name' => ['id' => 'AC & TV LED Bersama', 'en' => 'Air Conditioning & Shared LED TV'], 'value' => null, 'show_in_comparison' => true],
                        ],
                    ],
                    [
                        'group' => ['id' => 'Fasilitas Tambahan', 'en' => 'Supplementary Facilities'],
                        'items' => [
                            ['name' => ['id' => 'Kursi Penunggu & Nakas Pasien', 'en' => 'Companion Chair & Bedside Cabinet'], 'value' => null, 'show_in_comparison' => false],
                        ],
                    ],
                ],
                'highlight_tags' => [
                    ['icon' => 'fa-solid fa-bed', 'label' => ['id' => '2 Tempat Tidur', 'en' => '2 Patient Beds']],
                    ['icon' => 'fa-solid fa-bell', 'label' => ['id' => 'Nurse Call 24 Jam', 'en' => '24/7 Nurse Call']],
                    ['icon' => 'fa-solid fa-snowflake', 'label' => ['id' => 'AC & Kamar Mandi Dalam', 'en' => 'AC & En-Suite Bath']],
                ],
                'whatsapp_text' => [
                    'id' => 'Halo RS St. Elisabeth Semarang, saya ingin menanyakan ketersediaan kamar rawat inap Kelas 2.',
                    'en' => 'Hello RS St. Elisabeth Semarang, I would like to inquire about Class 2 inpatient room availability.',
                ],
                'fixture' => null,
                'file' => 'room-06-kelas-2.webp',
                'theme' => 'navy',
            ],
        ];

        $count = 0;
        foreach ($items as $index => $item) {
            $imagePath = $media->ensureWebpAsset('room_facilities', $item['file'], $item['fixture'], [
                'width' => 1280,
                'height' => 720,
                'theme' => $item['theme'],
                'badge' => 'Ruang Rawat Inap | '.$item['room_size'],
                'title' => 'Ruang Perawatan '.$item['name']['id'],
                'subtitle' => $item['tagline']['id'],
            ]);

            $existing = $this->findTrashedDemoByBilingualSlug(RoomFacility::class, $item['slug']['id'], $item['slug']['en']);

            if ($existing instanceof RoomFacility) {
                $existing->restore();
                $resolvedSlugs = $this->resolveUniqueBilingualSlugs(
                    RoomFacility::class,
                    $item['slug']['id'],
                    $item['slug']['en'],
                    $existing->id,
                );
                $existing->fill([
                    'name' => $item['name'],
                    'slug' => $resolvedSlugs,
                    'tagline' => $item['tagline'],
                    'description' => $item['description'],
                    'room_size' => $item['room_size'],
                    'bed_count' => $item['bed_count'],
                    'max_companion' => $item['max_companion'],
                    'image_path' => $imagePath,
                    'amenities' => $item['amenities'],
                    'highlight_tags' => $item['highlight_tags'],
                    'whatsapp_text' => $item['whatsapp_text'],
                    'sort_order' => $index + 1,
                    'is_active' => true,
                ]);
                $existing->save();
            } else {
                $resolvedSlugs = $this->resolveUniqueBilingualSlugs(
                    RoomFacility::class,
                    $item['slug']['id'],
                    $item['slug']['en'],
                );
                RoomFacility::create([
                    'name' => $item['name'],
                    'slug' => $resolvedSlugs,
                    'tagline' => $item['tagline'],
                    'description' => $item['description'],
                    'room_size' => $item['room_size'],
                    'bed_count' => $item['bed_count'],
                    'max_companion' => $item['max_companion'],
                    'image_path' => $imagePath,
                    'amenities' => $item['amenities'],
                    'highlight_tags' => $item['highlight_tags'],
                    'whatsapp_text' => $item['whatsapp_text'],
                    'sort_order' => $index + 1,
                    'is_active' => true,
                    'created_by' => self::DEMO_MARKER,
                ]);
            }

            $count++;
        }

        return $count;
    }

    private function seedOnlineLibraries(PresentationMediaFactory $media, Carbon $now): int
    {
        $publishedDate = $now->format('d F Y');

        $items = [
            [
                'slug' => [
                    'id' => 'panduan-layanan-pasien-rawat-jalan-dan-poliklinik',
                    'en' => 'outpatient-and-polyclinic-service-guide',
                ],
                'title' => [
                    'id' => 'Panduan Layanan Pasien Rawat Jalan & Pendaftaran Poliklinik',
                    'en' => 'Outpatient & Polyclinic Registration Service Guide',
                ],
                'category' => [
                    'id' => 'Panduan Pasien',
                    'en' => 'Patient Guides',
                ],
                'description' => [
                    'id' => 'Dokumen informasi lengkap mengenai alur pendaftaran poliklinik, persiapan berkas identitas, pengambilan obat di Farmasi, serta layanan pemeriksaan penunjang rawat jalan.',
                    'en' => 'Complete guide covering outpatient clinic registration steps, required identity documents, pharmacy pickup, and diagnostic referrals.',
                ],
                'download_name' => 'panduan-pasien-rawat-jalan-rs-elisabeth.pdf',
                'is_published' => true,
                'pdf' => [
                    'title' => 'Panduan Layanan Pasien Rawat Jalan & Pendaftaran Poliklinik',
                    'subtitle' => 'Alur kunjungan, pendaftaran digital, pemeriksaan dokter, hingga pengambilan obat di RS St. Elisabeth Semarang.',
                    'category' => 'Panduan Pasien Rawat Jalan',
                    'documentCode' => 'PKRS-RJ-001',
                    'unitName' => 'Instalasi Rawat Jalan & Humas RS St. Elisabeth Semarang',
                    'publishedDate' => $publishedDate,
                    'audience' => 'Pasien Rawat Jalan dan Keluarga Pendamping',
                    'summary' => 'Panduan ini membantu pasien memahami tahapan layanan rawat jalan secara tertib sejak pendaftaran hingga penyelesaian administrasi dan pengambilan obat.',
                    'sections' => [
                        [
                            'heading' => '1. Tahapan Pendaftaran Kunjungan Poliklinik',
                            'body' => 'Pasien dapat melakukan pengecekan jadwal praktik dokter melalui portal website resmi atau aplikasi ElisaMeds sebelum datang ke rumah sakit.',
                            'points' => [
                                'Siapkan KTP/KIA, kartu berobat (bagi pasien lama), serta kartu penjamin asuransi atau BPJS Kesehatan bila digunakan.',
                                'Datang minimal 30 menit sebelum jadwal praktik dokter untuk verifikasi berkas pendaftaran.',
                                'Ikuti nomor antrean yang tertera pada layar informasi ruang tunggu poliklinik.',
                            ],
                        ],
                        [
                            'heading' => '2. Pemeriksaan Dokter & Penunjang Medis',
                            'body' => 'Dokter spesialis akan melakukan anamnesis, pemeriksaan fisik, dan bila diperlukan menerbitkan pengantar pemeriksaan laboratorium atau radiologi.',
                            'points' => [
                                'Sampaikan seluruh keluhan utama, riwayat alergi obat, dan obat yang sedang rutin dikonsumsi.',
                                'Serahkan lembar pengantar penunjang ke loket Laboratorium atau Radiologi sesuai petunjuk perawat.',
                            ],
                        ],
                        [
                            'heading' => '3. Penyelesaian Administrasi & Pengambilan Obat',
                            'body' => 'Setelah konsultasi selesai, pasien menyelesaikan administrasi kasir lalu menuju Instalasi Farmasi untuk mengambil obat beserta penjelasan cara minum dari apoteker.',
                            'points' => [
                                'Periksa kembali nama pasien, dosis, serta aturan pakai pada etiket obat sebelum meninggalkan loket.',
                                'Catat tanggal jadwal kontrol berikutnya pada ringkasan kunjungan.',
                            ],
                        ],
                    ],
                    'checklist' => [
                        'Kartu identitas asli (KTP / KIA) dan kartu penjamin kesehatan',
                        'Daftar obat rutin serta hasil pemeriksaan medis sebelumnya bila ada',
                        'Konfirmasi jadwal dokter pada hari kunjungan',
                    ],
                ],
            ],
            [
                'slug' => [
                    'id' => 'panduan-tata-tertib-dan-informasi-pasien-rawat-inap',
                    'en' => 'inpatient-admission-and-visiting-guidelines',
                ],
                'title' => [
                    'id' => 'Panduan Tata Tertib & Informasi Pasien Rawat Inap',
                    'en' => 'Inpatient Admission & Visiting Guidelines',
                ],
                'category' => [
                    'id' => 'Panduan Pasien',
                    'en' => 'Patient Guides',
                ],
                'description' => [
                    'id' => 'Informasi prosedur pendaftaran rawat inap, perlengkapan yang perlu dibawa pasien, ketentuan penunggu, jam besuk, dan proses pemulangan pasien.',
                    'en' => 'Guidance on inpatient admission procedures, personal items to bring, companion rules, visiting hours, and hospital discharge.',
                ],
                'download_name' => 'panduan-pasien-rawat-inap-rs-elisabeth.pdf',
                'is_published' => true,
                'pdf' => [
                    'title' => 'Panduan Tata Tertib & Informasi Pasien Rawat Inap',
                    'subtitle' => 'Informasi praktis bagi pasien rawat inap, keluarga penunggu, dan pengunjung di RS St. Elisabeth Semarang.',
                    'category' => 'Panduan Rawat Inap',
                    'documentCode' => 'PKRS-RI-002',
                    'unitName' => 'Instalasi Rawat Inap & Admission RS St. Elisabeth Semarang',
                    'publishedDate' => $publishedDate,
                    'audience' => 'Pasien Rawat Inap, Penunggu, dan Pengunjung',
                    'summary' => 'Tata tertib ini disusun untuk menjaga ketenangan istirahat pasien, mencegah penularan infeksi di ruang rawat, dan memastikan kelancaran perawatan.',
                    'sections' => [
                        [
                            'heading' => '1. Pendaftaran Rawat Inap (Admission)',
                            'body' => 'Pendaftaran rawat inap dilakukan berdasarkan surat perintah rawat inap dari dokter IGD atau dokter poliklinik di loket Admission.',
                            'points' => [
                                'Pilih kelas kamar sesuai ketersediaan dan ketentuan penjamin yang berlaku.',
                                'Perawat akan melakukan orientasi kamar meliputi bel panggilan perawat, jadwal makan, dan fasilitas ruang.',
                            ],
                        ],
                        [
                            'heading' => '2. Ketentuan Penunggu & Jam Besuk',
                            'body' => 'Kenyamanan istirahat pasien sangat dipengaruhi oleh ketertiban jumlah pengunjung serta kebersihan lingkungan kamar.',
                            'points' => [
                                'Jumlah penunggu di dalam kamar disesuaikan dengan ketentuan kelas kamar.',
                                'Pengunjung diharapkan mencuci tangan menggunakan handrub sebelum dan sesudah mengunjungi pasien.',
                                'Anak usia di bawah 12 tahun tidak disarankan memasuki ruang perawatan demi mencegah risiko infeksi.',
                            ],
                        ],
                        [
                            'heading' => '3. Persiapan Pemulangan Pasien (Discharge)',
                            'body' => 'Pasien diperbolehkan pulang setelah dokter penanggung jawab pelayanan (DPJP) menyatakan kondisi klinis stabil dan resume medis selesai disiapkan.',
                            'points' => [
                                'Pastikan keluarga menerima ringkasan pulang, obat pulang, serta jadwal kontrol poliklinik.',
                            ],
                        ],
                    ],
                    'checklist' => [
                        'Pakaian ganti nyaman secukupnya dan perlengkapan mandi pribadi',
                        'Kartu identitas pasien, kartu keluarga/penjamin, dan obat rutin yang sebelumnya dikonsumsi',
                        'Tidak membawa barang berharga berlebihan ke ruang perawatan',
                    ],
                ],
            ],
            [
                'slug' => [
                    'id' => 'hak-dan-kewajiban-pasien-serta-keluarga',
                    'en' => 'patient-and-family-rights-and-responsibilities',
                ],
                'title' => [
                    'id' => 'Hak & Kewajiban Pasien serta Keluarga di RS St. Elisabeth Semarang',
                    'en' => 'Patient & Family Rights and Responsibilities',
                ],
                'category' => [
                    'id' => 'Regulasi & Edukasi',
                    'en' => 'Regulations & Education',
                ],
                'description' => [
                    'id' => 'Ringkasan resmi hak pasien atas informasi medis, kerahasiaan rekam medis, persetujuan tindakan, serta kewajiban pasien dan keluarga selama dirawat.',
                    'en' => 'Official summary of patient rights to medical information, confidentiality, informed consent, and shared responsibilities during care.',
                ],
                'download_name' => 'hak-dan-kewajiban-pasien-rs-elisabeth.pdf',
                'is_published' => true,
                'pdf' => [
                    'title' => 'Hak & Kewajiban Pasien serta Keluarga',
                    'subtitle' => 'Komitmen layanan yang menghormati martabat, keselamatan, dan keterbukaan informasi di RS St. Elisabeth Semarang.',
                    'category' => 'Regulasi & Mutu Pelayanan',
                    'documentCode' => 'PKRS-HK-003',
                    'unitName' => 'Komite Mutu & Hukum RS St. Elisabeth Semarang',
                    'publishedDate' => $publishedDate,
                    'audience' => 'Seluruh Pasien dan Keluarga',
                    'summary' => 'Pemahaman bersama atas hak dan kewajiban pasien membantu membangun kemitraan klinis yang transparan antara pasien, keluarga, dan tenaga kesehatan.',
                    'sections' => [
                        [
                            'heading' => '1. Hak Utama Pasien',
                            'body' => 'Setiap pasien berhak memperoleh pelayanan kesehatan yang manusiawi, aman, bermutu, dan nondiskriminatif sesuai standar profesi.',
                            'points' => [
                                'Memperoleh informasi jelas mengenai diagnosis, rencana tindakan, alternatif terapi, dan perkiraan biaya.',
                                'Memberikan persetujuan atau menolak tindakan medis setelah menerima penjelasan (informed consent).',
                                'Mendapatkan perlindungan kerahasiaan data pribadi dan isi rekam medis.',
                                'Menyampaikan saran, apresiasi, maupun pengaduan melalui kanal resmi rumah sakit.',
                            ],
                        ],
                        [
                            'heading' => '2. Kewajiban Pasien & Keluarga',
                            'body' => 'Keterbukaan dan kepatuhan pasien berperan langsung dalam ketepatan diagnosis serta keselamatan perawatan.',
                            'points' => [
                                'Memberikan informasi kesehatan yang jujur dan lengkap mengenai riwayat penyakit maupun obat.',
                                'Mematuhi rencana terapi yang disepakati bersama dokter serta tata tertib rumah sakit.',
                                'Menghormati privasi pasien lain dan keselamatan tenaga kesehatan yang bertugas.',
                            ],
                        ],
                    ],
                    'checklist' => [
                        'Ajukan pertanyaan bila ada penjelasan dokter atau perawat yang belum dipahami',
                        'Simpan bukti pendaftaran dan tanda terima administrasi resmi rumah sakit',
                    ],
                ],
            ],
            [
                'slug' => [
                    'id' => 'panduan-persiapan-pemeriksaan-laboratorium-dan-radiologi',
                    'en' => 'laboratory-and-radiology-preparation-guide',
                ],
                'title' => [
                    'id' => 'Panduan Persiapan Pemeriksaan Laboratorium & Radiologi',
                    'en' => 'Laboratory & Radiology Test Preparation Guide',
                ],
                'category' => [
                    'id' => 'Penunjang Medis',
                    'en' => 'Diagnostic Support',
                ],
                'description' => [
                    'id' => 'Petunjuk durasi puasa, konsumsi air putih, persiapan USG abdomen, serta informasi keamanan pemeriksaan CT Scan dan radiografi.',
                    'en' => 'Practical instructions covering fasting duration, water intake, abdominal ultrasound readiness, and imaging safety notes.',
                ],
                'download_name' => 'panduan-persiapan-lab-radiologi-rs-elisabeth.pdf',
                'is_published' => true,
                'pdf' => [
                    'title' => 'Panduan Persiapan Pemeriksaan Laboratorium & Radiologi',
                    'subtitle' => 'Langkah persiapan pasien untuk menjaga akurasi hasil pemeriksaan penunjang diagnostik.',
                    'category' => 'Panduan Penunjang Medis',
                    'documentCode' => 'PKRS-PM-004',
                    'unitName' => 'Instalasi Laboratorium & Radiologi RS St. Elisabeth Semarang',
                    'publishedDate' => $publishedDate,
                    'audience' => 'Pasien Pemeriksaan Penunjang dan Peserta MCU',
                    'summary' => 'Persiapan sebelum pengambilan sampel darah maupun pencitraan radiologi membantu mencegah pengulangan pemeriksaan dan menjaga ketepatan hasil klinis.',
                    'sections' => [
                        [
                            'heading' => '1. Persiapan Pemeriksaan Laboratorium Darah',
                            'body' => 'Beberapa parameter kimia darah dipengaruhi langsung oleh asupan makanan dan minuman manis sebelum pengambilan spesimen.',
                            'points' => [
                                'Puasa makan selama 10 hingga 12 jam untuk pemeriksaan gula darah puasa, profil lipid, dan panel metabolik.',
                                'Air putih tetap diperbolehkan secukupnya selama masa puasa; hindari kopi, teh manis, dan susu.',
                                'Informasikan kepada petugas bila sedang mengonsumsi obat pengencer darah atau insulin.',
                            ],
                        ],
                        [
                            'heading' => '2. Persiapan Pemeriksaan Radiologi & USG',
                            'body' => 'Setiap modalitas pencitraan memiliki persyaratan khusus demi menghasilkan citra organ yang optimal.',
                            'points' => [
                                'Untuk USG abdomen atas, pasien umumnya diminta berpuasa 6 hingga 8 jam sebelumnya.',
                                'Untuk USG kandung kemih atau pelvis, minum air putih dan tahan buang air kecil sesuai instruksi petugas.',
                                'Beritahukan kepada radiografer bila sedang hamil atau memiliki riwayat alergi zat kontras.',
                            ],
                        ],
                    ],
                    'checklist' => [
                        'Membawa surat pengantar dokter dari poliklinik atau rujukan luar',
                        'Melepas perhiasan atau benda logam pada area yang akan difoto radiologi',
                    ],
                ],
            ],
            [
                'slug' => [
                    'id' => 'panduan-keselamatan-pasien-dan-pencegahan-risiko-jatuh',
                    'en' => 'patient-safety-and-fall-prevention-handbook',
                ],
                'title' => [
                    'id' => 'Panduan Keselamatan Pasien & Pencegahan Risiko Jatuh di Rumah Sakit',
                    'en' => 'Patient Safety & Fall Prevention Handbook',
                ],
                'category' => [
                    'id' => 'Keselamatan Pasien',
                    'en' => 'Patient Safety',
                ],
                'description' => [
                    'id' => 'Edukasi pencegahan risiko jatuh di kamar rawat dan kamar mandi, arti gelang identitas pasien, serta 6 langkah kebersihan tangan bagi keluarga.',
                    'en' => 'Educational handbook on fall prevention in inpatient rooms, patient wristband identification, and hand hygiene steps for families.',
                ],
                'download_name' => 'panduan-keselamatan-pasien-risiko-jatuh.pdf',
                'is_published' => true,
                'pdf' => [
                    'title' => 'Panduan Keselamatan Pasien & Pencegahan Risiko Jatuh',
                    'subtitle' => 'Peran aktif pasien dan keluarga dalam mewujudkan lingkungan perawatan yang aman di RS St. Elisabeth Semarang.',
                    'category' => 'Keselamatan Pasien',
                    'documentCode' => 'PKRS-KP-005',
                    'unitName' => 'Komite Keselamatan Pasien & PPI RS St. Elisabeth Semarang',
                    'publishedDate' => $publishedDate,
                    'audience' => 'Pasien Rawat Inap, Pasien Lansia, dan Keluarga',
                    'summary' => 'Keselamatan pasien membutuhkan kerja sama erat antara petugas rumah sakit dan keluarga pendamping, terutama pada pasien lanjut usia, pascaoperasi, atau yang mengonsumsi obat penyebab kantuk.',
                    'sections' => [
                        [
                            'heading' => '1. Langkah Praktis Pencegahan Risiko Jatuh',
                            'body' => 'Risiko jatuh dapat ditekan secara bermakna apabila tata letak kamar dan bantuan mobilitas diperhatikan sejak hari pertama perawatan.',
                            'points' => [
                                'Pastikan pagar pengaman tempat tidur terpasang saat pasien beristirahat.',
                                'Gunakan bel panggilan perawat apabila pasien merasa pusing atau membutuhkan bantuan menuju kamar mandi.',
                                'Gunakan alas kaki tidak licin saat berjalan di dalam kamar maupun koridor.',
                                'Jaga lantai kamar tetap kering dan bebas dari kabel atau barang yang menghalangi jalan.',
                            ],
                        ],
                        [
                            'heading' => '2. Identifikasi Pasien & Kebersihan Tangan',
                            'body' => 'Petugas akan selalu mencocokkan nama lengkap dan tanggal lahir pasien pada gelang identitas sebelum memberikan obat atau tindakan.',
                            'points' => [
                                'Jangan melepas gelang identitas pasien selama masa perawatan berlangsung.',
                                'Biasakan mencuci tangan dengan sabun atau cairan berbasis alkohol sebelum menyentuh pasien dan setelah dari kamar mandi.',
                            ],
                        ],
                    ],
                    'checklist' => [
                        'Bel panggilan perawat mudah dijangkau dari tangan pasien',
                        'Penerangan kamar tidur dan kamar mandi memadai saat malam hari',
                        'Keluarga melapor ke perawat bila meninggalkan pasien sementara waktu',
                    ],
                ],
            ],
            [
                'slug' => [
                    'id' => 'panduan-alur-rujukan-dan-klaim-asuransi-kesehatan',
                    'en' => 'referral-workflow-and-health-insurance-claim-guide',
                ],
                'title' => [
                    'id' => 'Panduan Alur Rujukan & Administrasi Klaim Asuransi Kesehatan',
                    'en' => 'Referral Workflow & Health Insurance Administration Guide',
                ],
                'category' => [
                    'id' => 'Administrasi',
                    'en' => 'Administration',
                ],
                'description' => [
                    'id' => 'Draf panduan dokumen persyaratan rujukan berjenjang, verifikasi kepesertaan asuransi swasta rekanan, dan konfirmasi surat jaminan.',
                    'en' => 'Draft guide detailing tiered referral documents, partner private insurance verification, and guarantee letter confirmation.',
                ],
                'download_name' => 'panduan-alur-rujukan-asuransi-rs-elisabeth.pdf',
                'is_published' => false,
                'pdf' => [
                    'title' => 'Panduan Alur Rujukan & Administrasi Klaim Asuransi Kesehatan',
                    'subtitle' => 'Draf dokumen informasi kelengkapan berkas penjamin asuransi dan rujukan pasien.',
                    'category' => 'Draf - Administrasi Penjamin',
                    'documentCode' => 'PKRS-ADM-006',
                    'unitName' => 'Unit Administrasi & Casemix RS St. Elisabeth Semarang',
                    'publishedDate' => $publishedDate,
                    'audience' => 'Pasien Penjamin Asuransi & Institusi Rekanan',
                    'summary' => 'Dokumen draf ini merangkum kelengkapan berkas administratif yang perlu disiapkan pasien pengguna asuransi rekanan guna mempercepat verifikasi.',
                    'sections' => [
                        [
                            'heading' => '1. Verifikasi Kepesertaan & Surat Rujukan',
                            'body' => 'Pastikan status kepesertaan aktif dan surat rujukan dari fasilitas kesehatan tingkat pertama masih berlaku sebelum tanggal kunjungan poliklinik.',
                            'points' => [
                                'Siapkan kartu kepesertaan fisik atau digital beserta kartu identitas resmi.',
                                'Konfirmasikan ketentuan manfaat polis kepada pihak asuransi sebelum tindakan rawat inap terencana.',
                            ],
                        ],
                    ],
                    'checklist' => [
                        'Kartu asuransi aktif dan identitas resmi peserta',
                        'Surat rujukan atau surat pengantar kontrol sesuai ketentuan penjamin',
                    ],
                ],
            ],
        ];

        $count = 0;
        foreach ($items as $item) {
            $pdfMeta = $media->ensurePatientGuidePdf(
                slug: $item['slug']['id'],
                downloadFileName: $item['download_name'],
                documentData: $item['pdf'],
            );

            $existing = $this->findTrashedDemoByBilingualSlug(OnlineLibrary::class, $item['slug']['id'], $item['slug']['en']);

            if ($existing instanceof OnlineLibrary) {
                $existing->restore();
                $resolvedSlugs = $this->resolveUniqueBilingualSlugs(
                    OnlineLibrary::class,
                    $item['slug']['id'],
                    $item['slug']['en'],
                    $existing->id,
                );
                $existing->fill([
                    'title' => $item['title'],
                    'slug' => $resolvedSlugs,
                    'description' => $item['description'],
                    'category' => $item['category'],
                    'file_path' => $pdfMeta['file_path'],
                    'file_name' => $pdfMeta['file_name'],
                    'file_size' => $pdfMeta['file_size'],
                    'is_published' => $item['is_published'],
                ]);
                $existing->save();
            } else {
                $resolvedSlugs = $this->resolveUniqueBilingualSlugs(
                    OnlineLibrary::class,
                    $item['slug']['id'],
                    $item['slug']['en'],
                );
                OnlineLibrary::create([
                    'title' => $item['title'],
                    'slug' => $resolvedSlugs,
                    'description' => $item['description'],
                    'category' => $item['category'],
                    'file_path' => $pdfMeta['file_path'],
                    'file_name' => $pdfMeta['file_name'],
                    'file_size' => $pdfMeta['file_size'],
                    'is_published' => $item['is_published'],
                    'created_by' => self::DEMO_MARKER,
                ]);
            }

            $count++;
        }

        return $count;
    }

    /**
     * Membuat atau memulihkan 2 formulir dinamis terbit (1 kuesioner + 1 feedback)
     * menggunakan DynamicFormTemplateCatalog, DynamicFormVersionService, dan
     * DynamicFormSubmissionService agar seluruh analitik dan tabel respons terisi utuh.
     *
     * @return array{forms: int, submissions: int}
     */
    private function seedDynamicForms(Carbon $now): array
    {
        $catalog = app(DynamicFormTemplateCatalog::class);
        $versionService = app(DynamicFormVersionService::class);
        $submissionService = app(DynamicFormSubmissionService::class);

        $formsCount = 0;
        $submissionsCount = 0;

        // 1. Form Kuesioner Dinamis (24 respons melintasi 24 hari terakhir)
        $unitPrefill = $catalog->buildWizardPrefill(DynamicFormTemplateCatalog::UNIT_SATISFACTION, 'id');
        if ($unitPrefill !== null) {
            $questionnaireForm = $this->upsertPublishedDemoDynamicForm(
                baseSlug: 'survei-kepuasan-unit-layanan-demo',
                attributes: [
                    'title' => 'Survei Kepuasan Unit Layanan RS St. Elisabeth Semarang',
                    'description' => '<p>Formulir evaluasi mutu layanan unit poliklinik, farmasi, laboratorium, dan radiologi RS St. Elisabeth Semarang.</p>',
                    'mode' => DynamicFormMode::Questionnaire,
                    'locale' => 'id',
                    'allow_multiple_submissions' => true,
                    'is_public_listed' => true,
                    'ticket_prefix' => null,
                    'confirmation_message' => 'Terima kasih atas partisipasi Anda dalam peningkatan mutu layanan RS St. Elisabeth Semarang.',
                    'closed_message' => 'Periode pengisian survei ini telah selesai.',
                ],
                sections: (array) $unitPrefill['sections'],
                versionService: $versionService,
            );
            $formsCount++;
            $submissionsCount += $this->seedQuestionnaireFormSubmissions($questionnaireForm, $submissionService, $now);
        }

        // 2. Form Masukan & Saran Poliklinik (12 respons lintas status tiket New / InProgress / Resolved)
        $feedbackPrefill = $catalog->buildWizardPrefill(DynamicFormTemplateCatalog::POLYCLINIC_FEEDBACK, 'id');
        if ($feedbackPrefill !== null) {
            $feedbackForm = $this->upsertPublishedDemoDynamicForm(
                baseSlug: 'masukan-layanan-poliklinik-demo',
                attributes: [
                    'title' => 'Formulir Masukan & Saran Layanan Poliklinik',
                    'description' => '<p>Kanal masukan terstruktur bagi pasien dan keluarga terkait kenyamanan serta alur layanan poliklinik rawat jalan.</p>',
                    'mode' => DynamicFormMode::Feedback,
                    'locale' => 'id',
                    'allow_multiple_submissions' => true,
                    'is_public_listed' => true,
                    'ticket_prefix' => 'DF-POLI',
                    'confirmation_message' => 'Terima kasih. Masukan Anda telah tercatat dan akan ditinjau tim mutu layanan.',
                    'closed_message' => 'Formulir masukan poliklinik sedang tidak menerima tanggapan.',
                ],
                sections: (array) $feedbackPrefill['sections'],
                versionService: $versionService,
            );
            $formsCount++;
            $submissionsCount += $this->seedFeedbackFormSubmissions($feedbackForm, $submissionService, $now);
        }

        return [
            'forms' => $formsCount,
            'submissions' => $submissionsCount,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $sections
     */
    private function upsertPublishedDemoDynamicForm(
        string $baseSlug,
        array $attributes,
        array $sections,
        DynamicFormVersionService $versionService,
    ): DynamicForm {
        $trashed = DynamicForm::onlyTrashed()
            ->where('created_by', self::DEMO_MARKER)
            ->get()
            ->first(static fn (DynamicForm $item): bool => $item->slug === $baseSlug || str_starts_with($item->slug, $baseSlug.'-'));

        if ($trashed instanceof DynamicForm) {
            $trashed->restore();
            $resolvedSlug = $this->resolveUniquePlainSlug(DynamicForm::class, $baseSlug, $trashed->id);
            $trashed->fill(array_merge($attributes, ['slug' => $resolvedSlug]));
            $trashed->save();

            if (! $trashed->published_version_id) {
                $versionService->syncDraftStructure($trashed, $sections, alreadyNormalized: true);
                $versionService->publishDraftVersion($trashed, self::DEMO_MARKER);
            } elseif ($trashed->status !== DynamicFormStatus::Published) {
                $trashed->update(['status' => DynamicFormStatus::Published]);
            }

            return $trashed->fresh();
        }

        $resolvedSlug = $this->resolveUniquePlainSlug(DynamicForm::class, $baseSlug);

        $form = DynamicForm::create(array_merge($attributes, [
            'slug' => $resolvedSlug,
            'status' => DynamicFormStatus::Draft,
            'created_by' => self::DEMO_MARKER,
        ]));

        $versionService->syncDraftStructure($form, $sections, alreadyNormalized: true);
        $versionService->publishDraftVersion($form, self::DEMO_MARKER);

        return $form->fresh();
    }

    private function seedQuestionnaireFormSubmissions(
        DynamicForm $form,
        DynamicFormSubmissionService $submissionService,
        Carbon $now,
    ): int {
        $restoredCount = $this->restoreTrashedDemoSubmissions($form, $now);
        if ($restoredCount > 0) {
            return $restoredCount;
        }

        $units = ['rawat_jalan', 'farmasi', 'laboratorium', 'radiologi'];
        $lowScoreReasons = [
            'Antrean pengambilan obat pada jam sibuk pagi masih memerlukan tambahan loket penyerahan.',
            'Informasi perkiraan waktu tunggu pemeriksaan penunjang diharapkan dapat diperbarui lebih berkala di layar ruang tunggu.',
            'Penanda arah menuju area registrasi ulang dapat diperbesar agar lebih mudah dibaca pasien lansia.',
            'Tempat duduk di ruang tunggu poli penyakit dalam sempat penuh pada pukul 09.30 WIB.',
        ];

        $count = 0;
        for ($i = 0; $i < 24; $i++) {
            $submittedAt = $now->copy()->subDays(23 - $i)->setTime(9 + ($i % 7), 10 + (($i * 7) % 45));
            if ($submittedAt->greaterThan($now)) {
                $submittedAt = $now->copy()->subMinutes(15 + $i);
            }

            $rating = match ($i % 6) {
                0 => 3,
                1, 2 => 4,
                default => 5,
            };

            $answers = [
                'unit_layanan' => $units[$i % count($units)],
                'tanggal_kunjungan' => $submittedAt->toDateString(),
                'rating_keseluruhan' => $rating,
                'matriks_aspek' => [
                    'kecepatan' => $rating <= 3 ? 'cukup' : ($rating === 4 ? 'baik' : 'sangat_baik'),
                    'keramahan' => $rating <= 3 ? 'baik' : 'sangat_baik',
                    'kebersihan' => $rating <= 3 ? 'baik' : 'sangat_baik',
                ],
                'rekomendasi_nps' => $rating <= 3 ? 3 : ($rating === 4 ? 4 : 5),
            ];

            if ($rating <= 3) {
                $answers['kendala_skor_rendah'] = $lowScoreReasons[$i % count($lowScoreReasons)];
            }

            $submission = $submissionService->submit($form, [
                'version_id' => $form->published_version_id,
                'answers' => $answers,
                'locale' => ($i % 8 === 0) ? 'en' : 'id',
                'source' => ($i % 3 === 0) ? 'qr_barcode' : 'web_public',
                'submitted_at' => $submittedAt->toDateTimeString(),
            ]);

            $submission->created_by = self::DEMO_MARKER;
            $submission->created_at = $submittedAt;
            $submission->updated_at = $submittedAt;
            $submission->save();

            $count++;
        }

        return $count;
    }

    private function seedFeedbackFormSubmissions(
        DynamicForm $form,
        DynamicFormSubmissionService $submissionService,
        Carbon $now,
    ): int {
        $restoredCount = $this->restoreTrashedDemoSubmissions($form, $now);
        if ($restoredCount > 0) {
            return $restoredCount;
        }

        $entries = [
            [
                'poli' => 'penyakit_dalam',
                'topics' => ['waktu_tunggu', 'administrasi'],
                'detail' => 'Pelayanan dokter sangat jelas, namun antrean pendaftaran ulang pada jam pagi cukup padat.',
                'hope' => 'Penambahan petugas pemandu anjungan pendaftaran mandiri pada pukul 08.00 hingga 10.00 WIB.',
                'contact' => 'ya',
                'status' => FeedbackTicketStatus::Baru,
                'note' => null,
                'days_ago' => 1,
            ],
            [
                'poli' => 'anak',
                'topics' => ['fasilitas_ruang'],
                'detail' => 'Ruang tunggu poli anak bersih dan rapi, akan sangat membantu bila tersedia lebih banyak kursi bagi orang tua yang menggendong bayi.',
                'hope' => 'Penataan ulang area duduk prioritas ibu dan balita.',
                'contact' => 'tidak',
                'status' => FeedbackTicketStatus::Baru,
                'note' => null,
                'days_ago' => 2,
            ],
            [
                'poli' => 'jantung',
                'topics' => ['waktu_tunggu'],
                'detail' => 'Informasi estimasi pemanggilan pasien kontrol EKG sempat kurang terdengar di bagian belakang ruang tunggu.',
                'hope' => 'Peningkatan kejernihan pengeras suara dan tampilan nomor antrean di layar.',
                'contact' => 'ya',
                'status' => FeedbackTicketStatus::Baru,
                'note' => null,
                'days_ago' => 3,
            ],
            [
                'poli' => 'kandungan',
                'topics' => ['pelayanan_medis', 'fasilitas_ruang'],
                'detail' => 'Bidan dan perawat sangat ramah saat pemeriksaan antenatal; usulan penambahan informasi tertulis tentang persiapan persalinan di area tunggu.',
                'hope' => 'Penyediaan QR Code akses Perpustakaan Online di meja pendaftaran poli.',
                'contact' => 'tidak',
                'status' => FeedbackTicketStatus::Diproses,
                'note' => 'Diteruskan ke Unit PKRS untuk pemasangan stand QR Perpustakaan Online di ruang tunggu poli kebidanan.',
                'days_ago' => 5,
            ],
            [
                'poli' => 'penyakit_dalam',
                'topics' => ['administrasi'],
                'detail' => 'Alur verifikasi rujukan asuransi sudah dibantu petugas, tetapi keterangan urutan berkas dapat diperjelas sejak meja informasi.',
                'hope' => 'Daftar periksa berkas penjamin dipasang di dekat loket pendaftaran.',
                'contact' => 'ya',
                'status' => FeedbackTicketStatus::Diproses,
                'note' => 'Koordinasi dengan Unit Admission & Pendaftaran untuk pembaruan papan informasi berkas.',
                'days_ago' => 7,
            ],
            [
                'poli' => 'jantung',
                'topics' => ['pelayanan_medis'],
                'detail' => 'Dokter menjelaskan hasil pemeriksaan laboratorium dan rencana obat rutin dengan sangat sabar.',
                'hope' => 'Pertahankan kualitas komunikasi edukasi pasien pada sesi kontrol.',
                'contact' => 'tidak',
                'status' => FeedbackTicketStatus::Diproses,
                'note' => 'Apresiasi diteruskan ke kepala instalasi rawat jalan pada rapat evaluasi mingguan.',
                'days_ago' => 8,
            ],
            [
                'poli' => 'anak',
                'topics' => ['waktu_tunggu', 'pelayanan_medis'],
                'detail' => 'Pemeriksaan imunisasi anak berjalan tertib, namun menunggu panggilan ruang tindakan sempat sedikit lama.',
                'hope' => 'Pemisahan alur antrean imunisasi sehat dan konsultasi anak sakit.',
                'contact' => 'ya',
                'status' => FeedbackTicketStatus::Diproses,
                'note' => 'Sedang dikaji pengaturan jadwal sesi khusus imunisasi anak oleh koordinator poliklinik.',
                'days_ago' => 10,
            ],
            [
                'poli' => 'penyakit_dalam',
                'topics' => ['fasilitas_ruang'],
                'detail' => 'Suhu pendingin ruangan di koridor depan poliklinik terasa cukup dingin bagi pasien lanjut usia.',
                'hope' => 'Penyesuaian suhu AC koridor pada rentang nyaman.',
                'contact' => 'tidak',
                'status' => FeedbackTicketStatus::Selesai,
                'note' => 'Tim IPSRS telah menyetel ulang suhu ruangan pada 24 derajat Celsius dan terkonfirmasi stabil.',
                'days_ago' => 12,
            ],
            [
                'poli' => 'kandungan',
                'topics' => ['administrasi'],
                'detail' => 'Proses pendaftaran melalui ElisaMeds sangat membantu mempersingkat waktu tunggu di loket.',
                'hope' => 'Perluasan sosialisasi penggunaan aplikasi bagi pasien kontrol rutin.',
                'contact' => 'tidak',
                'status' => FeedbackTicketStatus::Selesai,
                'note' => 'Masukan dicatat sebagai bahan evaluasi layanan digital; poster panduan ElisaMeds telah dipasang di lobi.',
                'days_ago' => 14,
            ],
            [
                'poli' => 'jantung',
                'topics' => ['fasilitas_ruang', 'waktu_tunggu'],
                'detail' => 'Ketersediaan kursi roda di area drop-off lobi utama sangat memudahkan pasien lansia menuju poliklinik.',
                'hope' => 'Pertahankan kesigapan petugas keamanan dan porter di pintu masuk.',
                'contact' => 'tidak',
                'status' => FeedbackTicketStatus::Selesai,
                'note' => 'Apresiasi disampaikan kepada tim layanan pelanggan dan satuan pengamanan.',
                'days_ago' => 16,
            ],
            [
                'poli' => 'anak',
                'topics' => ['pelayanan_medis'],
                'detail' => 'Perawat menjelaskan aturan minum obat sirup dan tanda demam yang perlu diwaspadai dengan bahasa yang mudah dipahami.',
                'hope' => 'Pertahankan edukasi tertulis saat penyerahan resep di farmasi.',
                'contact' => 'tidak',
                'status' => FeedbackTicketStatus::Selesai,
                'note' => 'Diteruskan sebagai umpan balik positif ke tim keperawatan poli anak dan farmasi.',
                'days_ago' => 18,
            ],
            [
                'poli' => 'penyakit_dalam',
                'topics' => ['waktu_tunggu', 'administrasi'],
                'detail' => 'Layar nomor antrean poliklinik sudah informatif dan petugas membantu arah menuju laboratorium dengan ramah.',
                'hope' => 'Lanjutkan pemeliharaan sistem antrean secara berkala.',
                'contact' => 'tidak',
                'status' => FeedbackTicketStatus::Selesai,
                'note' => 'Masukan telah direkap dalam laporan evaluasi mutu layanan poliklinik bulanan.',
                'days_ago' => 20,
            ],
        ];

        $count = 0;
        foreach ($entries as $idx => $entry) {
            $submittedAt = $now->copy()->subDays($entry['days_ago'])->setTime(9 + ($idx % 6), 15 + (($idx * 5) % 40));
            if ($submittedAt->greaterThan($now)) {
                $submittedAt = $now->copy()->subMinutes(10 + $idx);
            }

            $answers = [
                'poliklinik_tujuan' => $entry['poli'],
                'kategori_masukan' => $entry['topics'],
                'uraian_masukan' => $entry['detail'],
                'harapan_perbaikan' => $entry['hope'],
                'ingin_dihubungi' => $entry['contact'],
            ];

            if ($entry['contact'] === 'ya') {
                $answers['kontak_pelapor'] = sprintf('0812000010%02d', $idx + 1);
            }

            $submission = $submissionService->submit($form, [
                'version_id' => $form->published_version_id,
                'answers' => $answers,
                'locale' => 'id',
                'source' => 'web_public',
                'submitted_at' => $submittedAt->toDateTimeString(),
            ]);

            $submission->ticket_number = $this->resolveUniqueSubmissionTicketNumber($idx + 1);
            $submission->status = $entry['status'];
            $submission->internal_note = $entry['note'];
            $submission->created_by = self::DEMO_MARKER;
            $submission->created_at = $submittedAt;
            $submission->updated_at = $submittedAt;
            $submission->save();

            $count++;
        }

        return $count;
    }

    private function restoreTrashedDemoSubmissions(DynamicForm $form, Carbon $now): int
    {
        $trashed = DynamicFormSubmission::onlyTrashed()
            ->where('dynamic_form_id', $form->id)
            ->where('created_by', self::DEMO_MARKER)
            ->orderBy('id')
            ->get();

        if ($trashed->isEmpty()) {
            return 0;
        }

        $total = $trashed->count();
        foreach ($trashed as $index => $submission) {
            $submission->restore();

            $freshDate = $now->copy()->subDays(max(0, $total - 1 - $index))->setTime(9 + ($index % 7), 15);
            if ($freshDate->greaterThan($now)) {
                $freshDate = $now->copy()->subMinutes(10 + $index);
            }

            $submission->submitted_at = $freshDate;
            $submission->save();
        }

        return $total;
    }

    private function resolveUniqueSubmissionTicketNumber(int $sequence): string
    {
        $base = sprintf('DF-DEMO-%03d', $sequence);
        if (! DynamicFormSubmission::withTrashed()->where('ticket_number', $base)->exists()) {
            return $base;
        }

        $suffix = 2;
        while (DynamicFormSubmission::withTrashed()->where('ticket_number', "{$base}-{$suffix}")->exists()) {
            $suffix++;
        }

        return "{$base}-{$suffix}";
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function findTrashedDemoByBilingualSlug(string $modelClass, string $baseIdSlug, string $baseEnSlug): ?Model
    {
        $trashed = $modelClass::onlyTrashed()
            ->where('created_by', self::DEMO_MARKER)
            ->get();

        foreach ($trashed as $item) {
            $idSlug = (string) $item->getTranslation('slug', 'id', false);
            $enSlug = (string) $item->getTranslation('slug', 'en', false);

            if (
                $idSlug === $baseIdSlug
                || $enSlug === $baseEnSlug
                || str_starts_with($idSlug, $baseIdSlug.'-demo')
                || str_starts_with($enSlug, $baseEnSlug.'-demo')
            ) {
                return $item;
            }
        }

        return null;
    }

    /**
     * Menjamin slug dwibahasa (`id` dan `en`) tidak pernah melanggar indeks unik
     * PostgreSQL `TranslatedSlugIndexes` (yang juga mencakup baris soft-deleted),
     * serta tidak pernah menyentuh baris non-demo yang sudah ada.
     *
     * @param  class-string<Model>  $modelClass
     * @return array{id: string, en: string}
     */
    private function resolveUniqueBilingualSlugs(
        string $modelClass,
        string $baseIdSlug,
        string $baseEnSlug,
        ?int $ignoreId = null,
    ): array {
        $usedId = [];
        $usedEn = [];

        $existingRows = $modelClass::withTrashed()->get(['id', 'slug']);
        foreach ($existingRows as $row) {
            if ($ignoreId !== null && (int) $row->getKey() === $ignoreId) {
                continue;
            }

            $idVal = (string) $row->getTranslation('slug', 'id', false);
            $enVal = (string) $row->getTranslation('slug', 'en', false);

            if ($idVal !== '') {
                $usedId[$idVal] = true;
            }
            if ($enVal !== '') {
                $usedEn[$enVal] = true;
            }
        }

        $candidateId = $baseIdSlug;
        $candidateEn = $baseEnSlug;
        $attempt = 0;

        while (isset($usedId[$candidateId]) || isset($usedEn[$candidateEn])) {
            $attempt++;
            $suffix = $attempt === 1 ? '-demo' : "-demo-{$attempt}";
            $candidateId = $baseIdSlug.$suffix;
            $candidateEn = $baseEnSlug.$suffix;
        }

        return [
            'id' => $candidateId,
            'en' => $candidateEn,
        ];
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function resolveUniquePlainSlug(string $modelClass, string $baseSlug, ?int $ignoreId = null): string
    {
        $query = $modelClass::withTrashed()->select(['id', 'slug']);
        $used = [];
        foreach ($query->get() as $row) {
            if ($ignoreId !== null && (int) $row->getKey() === $ignoreId) {
                continue;
            }

            $slugVal = (string) $row->getAttribute('slug');
            if ($slugVal !== '') {
                $used[$slugVal] = true;
            }
        }

        $candidate = $baseSlug;
        $attempt = 0;

        while (isset($used[$candidate])) {
            $attempt++;
            $suffix = '-v'.($attempt + 1);
            $candidate = $baseSlug.$suffix;
        }

        return $candidate;
    }
}
