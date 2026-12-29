<?php

use App\Http\Controllers\Api\Cms\ArticleApiController;
use App\Http\Controllers\Api\Cms\BannerPromotionApiController;
use App\Http\Controllers\Api\Cms\ContentPreviewApiController;
use App\Http\Controllers\Api\Cms\CrmLeadApiController;
use App\Http\Controllers\Api\Cms\CrmLeadTopicApiController;
use App\Http\Controllers\Api\Cms\DoctorApiController;
use App\Http\Controllers\Api\Cms\DynamicFormApiController;
use App\Http\Controllers\Api\Cms\DynamicFormSubmissionApiController;
use App\Http\Controllers\Api\Cms\DynamicFormUploadApiController;
use App\Http\Controllers\Api\Cms\FacilityServiceApiController;
use App\Http\Controllers\Api\Cms\FeedbackApiController;
use App\Http\Controllers\Api\Cms\NewsApiController;
use App\Http\Controllers\Api\Cms\OnlineLibraryApiController;
use App\Http\Controllers\Api\Cms\PoliReferenceApiController;
use App\Http\Controllers\Api\Cms\PromotionApiController;
use App\Http\Controllers\Api\Cms\QuestionnaireApiController;
use App\Http\Controllers\Api\Cms\RoomFacilityApiController;
use App\Http\Controllers\Api\Cms\SiteThemeApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->name('cms.api.v1.')
    // Batas per IP berjalan lebih dulu (untuk semua request, termasuk yang gagal HMAC).
    // Batas per klien dihitung di dalam verifyCmsHmac setelah signature valid.
    ->middleware(['throttleCmsIp', 'verifyCmsHmac', 'setCmsLocale'])
    ->group(function () {
        Route::get('/news', [NewsApiController::class, 'index']);
        Route::get('/news/{slug}', [NewsApiController::class, 'show']);

        Route::get('/articles', [ArticleApiController::class, 'index']);
        Route::get('/articles/{identifier}', [ArticleApiController::class, 'show']);

        Route::get('/promotions', [PromotionApiController::class, 'index']);
        Route::get('/promotions/{identifier}', [PromotionApiController::class, 'show']);

        Route::get('/facilities', [FacilityServiceApiController::class, 'index']);
        Route::get('/facilities/{slug}', [FacilityServiceApiController::class, 'show']);

        // Room Facilities (Ruang Perawatan)
        Route::get('/room-facilities', [RoomFacilityApiController::class, 'index']);
        Route::get('/room-facilities/{slug}', [RoomFacilityApiController::class, 'show']);

        // Banner Promotions (Carousel Halaman Utama)
        Route::get('/banner-promotions', [BannerPromotionApiController::class, 'index']);

        // Doctors (Profil Dokter)
        Route::get('/doctors', [DoctorApiController::class, 'index']);
        Route::get('/doctors/{paramedicCode}', [DoctorApiController::class, 'show']);

        // Referensi Poliklinik RegOnline (Mirror Read-Only dbo.ref_poli_online)
        Route::get('/poli-references', [PoliReferenceApiController::class, 'index']);

        // Perpustakaan Online (Online Library Documents)
        Route::get('/online-libraries', [OnlineLibraryApiController::class, 'index']);
        Route::get('/online-libraries/{identifier}', [OnlineLibraryApiController::class, 'show']);

        // Kritik dan saran pasien (Web Frontend, POST). Body ikut ditandatangani HMAC.
        Route::post('/feedbacks', [FeedbackApiController::class, 'store']);

        // Kuesioner kepuasan pasien. Skema read-only (SSOT) & pengiriman per jenis unit.
        Route::get('/questionnaires/schema', [QuestionnaireApiController::class, 'schema']);
        Route::post('/questionnaires/{type}', [QuestionnaireApiController::class, 'store'])
            ->where('type', 'igd|rawat-jalan|rawat-inap');

        // Formulir dinamis (Dynamic Forms: Kuesioner & Feedback Dinamis bertoken unik).
        Route::get('/forms', [DynamicFormApiController::class, 'index']);
        Route::get('/forms/{token}', [DynamicFormApiController::class, 'show']);
        Route::post('/forms/{token}/uploads', [DynamicFormUploadApiController::class, 'store'])
            ->name('forms.uploads');
        Route::post('/forms/{token}/submissions', [DynamicFormSubmissionApiController::class, 'store']);

        // Pratinjau draf konten bertoken HMAC-SHA256 stateless (FR-11 Lanjutan).
        Route::get('/preview/{module}/{id}', [ContentPreviewApiController::class, 'show'])
            ->whereNumber('id');

        // Prospek & permintaan informasi pasien dari website publik (FR-14 CRM Leads).
        Route::get('/lead-topics', [CrmLeadTopicApiController::class, 'index']);
        Route::post('/leads', [CrmLeadApiController::class, 'store']);

        // Konfigurasi tema musiman aktif untuk website publik (Dynamic Thematic UI).
        Route::get('/site-theme', [SiteThemeApiController::class, 'show']);
    });
