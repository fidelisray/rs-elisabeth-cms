import { expect, test } from '@playwright/test';
import { getIntegrationConfig } from '../support/env';
import {
    assertAllWhatsappLinksUseOfficialNumber,
    attachIntegrationErrorTracker,
    captureIntegrationScreenshot,
    runCmsArtisan,
    sendSignedWebhookInvalidation,
} from '../support/helpers';

const config = getIntegrationConfig();

test.describe('01 - CMS -> WEB Content Delivery, i18n alternate_slugs, & Webhook Invalidation', () => {
    test('renders all CMS content modules on WEB (Banner, Articles, News, Promotions, Facilities, Rooms, Questionnaires, Library) with ID/EN switching and webhook refresh', async ({
        page,
        request,
    }) => {
        const errors = attachIntegrationErrorTracker(page);

        // 1. Beranda (/): Banner Carousel, Facilities, Promotions, Articles, ElisaNews
        await page.goto('/', { waitUntil: 'networkidle' });
        await expect(page.locator('#promo-banner-carousel .carousel-item')).toHaveCount(2);
        await expect(
            page.locator('#promo-banner-carousel img[alt="Banner Integrasi Layanan Unggulan"]'),
        ).toBeVisible();

        await expect(page.locator('#facilities-and-services')).toContainText(
            'Klinik Gizi Terpadu Integrasi',
        );
        await expect(page.locator('#promotions')).toContainText('Paket MCU Jantung Integrasi');
        await expect(page.locator('#latest-articles')).toContainText(
            'Panduan Menjaga Kesehatan Jantung Integrasi',
        );
        await expect(page.locator('#latest-news')).toContainText(
            'Berita Peresmian Poli Terpadu Integrasi',
        );

        // Pastikan gambar dari CMS (Banner, Promo, Artikel, Berita) benar-benar termuat utuh.
        const brokenCmsImages = await page.evaluate(() => {
            const imgs = Array.from(document.querySelectorAll<HTMLImageElement>('img')).filter((img) =>
                img.src.includes('/storage/'),
            );
            return imgs
                .filter((img) => img.complete && img.naturalWidth === 0)
                .map((img) => img.src);
        });
        expect(brokenCmsImages, `Broken CMS images on home: ${brokenCmsImages.join(', ')}`).toEqual([]);

        await assertAllWhatsappLinksUseOfficialNumber(
            page,
            config.officialWhatsappNumber,
            'Home (/)',
        );
        await captureIntegrationScreenshot(page, '01-home-cms-content.png');

        // 2. Artikel Kesehatan: navigasi klik dari navbar -> detail -> switch ID -> EN (alternate_slugs)
        await page.locator('#mainNavbar a.nav-link', { hasText: /^Artikel$/i }).click();
        await expect(page).toHaveURL(/\/articles$/);
        await expect(page.locator('body')).toContainText(
            'Panduan Menjaga Kesehatan Jantung Integrasi',
        );

        await page
            .locator('a', { hasText: 'Panduan Menjaga Kesehatan Jantung Integrasi' })
            .first()
            .click();
        await expect(page).toHaveURL(/\/articles\/panduan-kesehatan-jantung-integrasi$/);
        await expect(page.locator('.article-content')).toContainText(
            'Konten artikel kesehatan berbahasa Indonesia langsung dari API CMS.',
        );

        // Switch bahasa ID -> EN dan pastikan exact-match redirect ke alternate_slugs.en
        await page.locator('#languageDropdown').click();
        await page.locator('.nav-lang-dropdown a', { hasText: 'English' }).click();
        await expect(page).toHaveURL(/\/articles\/integration-heart-health-guide$/);
        await expect(page.locator('.article-content')).toContainText(
            'English health article body fetched directly from the CMS API.',
        );

        // 3. Berita (ElisaNews) dalam bahasa EN lalu kembali ke ID
        await page.locator('#mainNavbar a.nav-link', { hasText: /ElisaNews/i }).click();
        await expect(page).toHaveURL(/\/news$/);
        await expect(page.locator('body')).toContainText(
            'Integration Integrated Clinic Launch News',
        );
        await page
            .locator('a', { hasText: 'Integration Integrated Clinic Launch News' })
            .first()
            .click();
        await expect(page).toHaveURL(/\/news\/integration-clinic-launch-news$/);
        await expect(page.locator('.article-content')).toContainText(
            'English hospital news article fetched from the Headless CMS.',
        );

        // Kembalikan bahasa ke Indonesia dan pastikan redirect ke slug ID
        await page.locator('#languageDropdown').click();
        await page.locator('.nav-lang-dropdown a', { hasText: 'Indonesia' }).click();
        await expect(page).toHaveURL(/\/news\/berita-peresmian-poli-terpadu-integrasi$/);
        await expect(page.locator('.article-content')).toContainText(
            'Isi berita rumah sakit berbahasa Indonesia dari Headless CMS.',
        );

        // 4. Paket & Promo (/promotions)
        await page.locator('#mainNavbar a.nav-link', { hasText: /Paket & Promo/i }).click();
        await expect(page).toHaveURL(/\/promotions$/);
        await expect(page.locator('#promotions-list')).toContainText('Paket MCU Jantung Integrasi');
        await expect(page.locator('#promotions-list')).toContainText(
            'Paket Skrining Diabetes Integrasi',
        );

        // 5. Fasilitas & Layanan (/fasilitas) + verifikasi 3 kasus tombol WA
        await page.locator('#mainNavbar a.nav-link', { hasText: /^Fasilitas$/i }).click();
        await expect(page).toHaveURL(/\/fasilitas$/);
        await expect(page.locator('#facilities-workspace')).toContainText(
            'Klinik Gizi Terpadu Integrasi',
        );
        await expect(page.locator('#facilities-workspace')).toContainText(
            'Ruang Farmasi 24 Jam Integrasi',
        );
        await expect(page.locator('#facilities-workspace')).toContainText(
            'Unit Radiologi Digital Integrasi',
        );

        // Fasilitas 1: punya wa_link_text & wa_prefilled_message -> tombol WA tampil memakai nomor CS resmi
        const giziPanel = page.locator('#facility-klinik-gizi-terpadu-integrasi');
        await expect(giziPanel).toBeVisible();
        const giziWaBtn = giziPanel.locator('a.btn-primary-facility');
        await expect(giziWaBtn).toBeVisible();
        await expect(giziWaBtn).toContainText('Konsultasi Gizi via WA');
        await expect(giziWaBtn).toHaveAttribute(
            'href',
            new RegExp(`^https://wa\\.me/${config.officialWhatsappNumber}\\?text=.*Klinik\\+Gizi`),
        );

        // Fasilitas 2: wa_link_text & wa_prefilled_message kosong -> tombol WA TIDAK boleh tampil
        await page.locator('#tab-facility-ruang-farmasi-24-jam-integrasi').click();
        const farmasiPanel = page.locator('#facility-ruang-farmasi-24-jam-integrasi');
        await expect(farmasiPanel).toBeVisible();
        await expect(farmasiPanel.locator('a.btn-primary-facility')).toHaveCount(0);

        // Fasilitas 3 (Legacy DB row dengan wa_number lama 6281111111111): tombol WA wajib pakai nomor resmi .env
        await page.locator('#tab-facility-unit-radiologi-digital-integrasi').click();
        const radioPanel = page.locator('#facility-unit-radiologi-digital-integrasi');
        await expect(radioPanel).toBeVisible();
        const radioWaBtn = radioPanel.locator('a.btn-primary-facility');
        await expect(radioWaBtn).toBeVisible();
        await expect(radioWaBtn).toHaveAttribute(
            'href',
            new RegExp(`^https://wa\\.me/${config.officialWhatsappNumber}\\?text=`),
        );
        expect(await page.content()).not.toContain('6281111111111');
        await captureIntegrationScreenshot(page, '02-facilities-official-wa.png');

        // 6. Ruang Perawatan (/ruang-perawatan -> detail -> ID/EN alternate_slugs)
        await page.locator('#mainNavbar a.nav-link', { hasText: /Ruang Perawatan/i }).click();
        await expect(page).toHaveURL(/\/ruang-perawatan$/);
        await expect(page.locator('#room-cards-grid')).toContainText('President Suite Integrasi');
        await expect(page.locator('#room-cards-grid')).toContainText('Kelas I Standar Integrasi');

        await page
            .locator('a.btn-detail[href*="/ruang-perawatan/president-suite-integrasi"]')
            .first()
            .click();
        await expect(page).toHaveURL(/\/ruang-perawatan\/president-suite-integrasi$/);
        await expect(page.locator('#room-detail')).toContainText('Tempat Tidur Elektrik');
        await expect(page.locator('#room-detail')).toContainText('Suite Eksklusif');
        await assertAllWhatsappLinksUseOfficialNumber(
            page,
            config.officialWhatsappNumber,
            'Room Detail ID',
        );

        // Ganti ke EN di detail kamar
        await page.locator('#languageDropdown').click();
        await page.locator('.nav-lang-dropdown a', { hasText: 'English' }).click();
        await expect(page).toHaveURL(/\/ruang-perawatan\/integration-president-suite$/);
        await expect(page.locator('#room-detail')).toContainText('Electric Hospital Bed');
        await page.locator('#languageDropdown').click();
        await page.locator('.nav-lang-dropdown a', { hasText: 'Indonesia' }).click();
        await expect(page).toHaveURL(/\/ruang-perawatan\/president-suite-integrasi$/);

        // 7. Hub Kuesioner Statis (/kuesioner), Katalog Formulir Dinamis (/formulir), & Perpustakaan Online
        await page.goto('/kuesioner', { waitUntil: 'networkidle' });
        await expect(page.locator('body')).toContainText('Instalasi Gawat Darurat (IGD)');
        await expect(page.locator('body')).toContainText('Poliklinik Rawat Jalan');
        await expect(page.locator('body')).toContainText('Ruang Rawat Inap');

        await page.goto('/formulir', { waitUntil: 'networkidle' });
        await expect(page.locator('body')).toContainText(
            'Kuesioner Kustom Layanan Poli Integrasi',
        );
        await expect(page.locator('body')).toContainText('Kotak Aspirasi Digital Integrasi');

        await page.goto('/perpustakaan-online', { waitUntil: 'networkidle' });
        await expect(page.locator('body')).toContainText(
            'Panduan Hak & Kewajiban Pasien Integrasi',
        );

        // 8. Verifikasi Webhook Invalidasi Cache (CMS -> WEB) nyata via CLI & HMAC endpoint
        if (!config.isExternalTarget) {
            const artisanOut = runCmsArtisan(['webhook:cache-invalidate', 'news']);
            expect(artisanOut.toLowerCase()).not.toContain('failed');
        }
        await sendSignedWebhookInvalidation(request, 'all');

        errors.assertZeroErrors();
    });
});
