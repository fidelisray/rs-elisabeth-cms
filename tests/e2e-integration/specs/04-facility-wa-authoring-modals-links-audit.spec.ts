import path from 'node:path';
import { expect, test } from '@playwright/test';
import { getIntegrationConfig } from '../support/env';
import {
    assertAllWhatsappLinksUseOfficialNumber,
    assertSingleOrZeroModalOpen,
    attachIntegrationErrorTracker,
    captureIntegrationScreenshot,
    loginToCmsAdmin,
    queryCmsSqlite,
    sendSignedWebhookInvalidation,
    signedCmsApiGet,
} from '../support/helpers';

const config = getIntegrationConfig();

test.describe('04 - Facility WA Authoring (CMS -> WEB), Modal Stacking Guard, Links, & Official CS WhatsApp Audit', () => {
    test('verifies FacilityServiceForm has no wa_number field, creates facility in CMS Admin, verifies official CS WA on WEB, guards all modals against stacking, and audits all WA & internal links', async ({
        page,
        request,
    }) => {
        const errors = attachIntegrationErrorTracker(page);

        // ============================================================
        // 1. ALUR LIVE CMS ADMIN (/admin/facility-services/create) -> WEB (/fasilitas)
        // ============================================================
        await loginToCmsAdmin(page);
        await page.goto(`${config.cmsBaseURL}/admin/facility-services/create`, {
            waitUntil: 'networkidle',
        });

        // Pastikan field input Nomor WhatsApp (wa_number) sudah benar-benar hilang dari UI form
        await expect(
            page.locator('input[type="text"][id*="wa_number"], input[type="tel"][id*="wa_number"]'),
        ).toHaveCount(0);
        await expect(page.locator('label', { hasText: /^Nomor WhatsApp$/i })).toHaveCount(0);

        // Pastikan catatan informasi nomor CS resmi rumah sakit tampil jelas
        await expect(page.locator('main')).toContainText(
            'otomatis menggunakan nomor resmi Customer Service rumah sakit',
        );
        await captureIntegrationScreenshot(page, '09-cms-facility-form-no-wa-number.png');

        // Buat fasilitas baru langsung di Panel Admin CMS
        await page.getByLabel('Nama Fasilitas (Indonesia)').fill('Klinik Fisioterapi Live E2E');
        await page.getByLabel('Identifier / Slug (Indonesia)').fill('klinik-fisioterapi-live-e2e');
        await page
            .getByLabel('Deskripsi Singkat Fasilitas (Indonesia)')
            .fill('Layanan rehabilitasi medik dan fisioterapi modern.');
        await page
            .locator('.fi-fo-rich-editor')
            .nth(0)
            .locator('[contenteditable="true"]')
            .click();
        await page
            .locator('.fi-fo-rich-editor')
            .nth(0)
            .locator('[contenteditable="true"]')
            .fill('Terapi gerak dan rehabilitasi medik bersama fisioterapis berpengalaman.');
        await page
            .getByLabel('Label Tombol WhatsApp (Indonesia - Opsional)')
            .fill('Booking Fisioterapi WA');
        await page
            .getByLabel('Pesan Otomatis WhatsApp (Indonesia - Opsional)')
            .fill('Halo, saya ingin reservasi Klinik Fisioterapi Live E2E');

        await page.getByLabel('Nama Fasilitas (English)').fill('Live E2E Physiotherapy Clinic');
        await page.getByLabel('Identifier / Slug (English)').fill('live-e2e-physiotherapy-clinic');
        await page
            .getByLabel('Deskripsi Singkat Fasilitas (English)')
            .fill('Modern medical rehabilitation and physiotherapy care.');
        await page
            .locator('.fi-fo-rich-editor')
            .nth(1)
            .locator('[contenteditable="true"]')
            .click();
        await page
            .locator('.fi-fo-rich-editor')
            .nth(1)
            .locator('[contenteditable="true"]')
            .fill('Comprehensive physiotherapy care with certified rehabilitation specialists.');
        await page
            .getByLabel('Label Tombol WhatsApp (English - Opsional)')
            .fill('Book Physiotherapy WA');
        await page
            .getByLabel('Pesan Otomatis WhatsApp (English - Opsional)')
            .fill('Hello, I would like to book Live E2E Physiotherapy Clinic');

        // Pilih Kategori Layanan
        await page.getByLabel('Kategori Layanan').selectOption('Layanan Medis');

        // Unggah gambar fasilitas (FilePond)
        const samplePngPath = path.join(config.runtimeDir, 'sample-image.png');
        const fileInput = page.locator('input[type="file"].filepond--browser').first();
        await fileInput.setInputFiles(samplePngPath);
        await expect(page.locator('.filepond--item[data-filepond-item-state="processing-complete"]'))
            .toHaveCount(1, { timeout: 25_000 });

        // Aktifkan status publikasi agar tampil di website
        await page.getByRole('switch', { name: /Aktif dan Tampilkan/i }).click();

        // Simpan melalui tombol Buat
        await page.getByRole('button', { name: /^Buat$/ }).first().click();
        await page.waitForURL((url) => url.pathname.endsWith('/admin/facility-services'), {
            timeout: 25_000,
        });

        // Verifikasi di DB CMS bahwa wa_number tersimpan NULL dan API v1 tidak pernah membocorkan nomor lama
        if (!config.isExternalTarget) {
            const facRows = queryCmsSqlite<{ id: number; wa_number: string | null }>(
                "SELECT id, wa_number FROM facility_services WHERE slug LIKE '%klinik-fisioterapi-live-e2e%'",
            );
            expect(facRows).toHaveLength(1);
            expect(facRows[0].wa_number).toBeNull();
        }

        const apiFacRes = await signedCmsApiGet(request, 'facilities', { lang: 'id' });
        expect(apiFacRes.status()).toBe(200);
        const apiFacBody = (await apiFacRes.json()) as {
            data: Array<{
                slug: string;
                wa_number: unknown;
                wa_action_url: unknown;
                wa_link_text: string | null;
                wa_prefilled_message: string | null;
            }>;
        };
        expect(apiFacBody.data.length).toBeGreaterThanOrEqual(4);
        for (const item of apiFacBody.data) {
            expect(item.wa_number, `API wa_number for ${item.slug} must be null`).toBeNull();
            expect(item.wa_action_url, `API wa_action_url for ${item.slug} must be null`).toBeNull();
        }
        expect(JSON.stringify(apiFacBody)).not.toContain('6281111111111');

        // Segarkan cache facilities WEB via webhook (sekaligus verifikasi sinkronisasi instan)
        await sendSignedWebhookInvalidation(request, 'facilities');

        // Buka /fasilitas di WEB dan verifikasi fasilitas yang baru dibuat di CMS langsung muncul
        await page.goto('/fasilitas', { waitUntil: 'networkidle' });
        const newFacTab = page.locator('#tab-facility-klinik-fisioterapi-live-e2e');
        await expect(newFacTab).toBeVisible();
        await newFacTab.click();

        const newFacPanel = page.locator('#facility-klinik-fisioterapi-live-e2e');
        await expect(newFacPanel).toBeVisible();
        const newFacWaBtn = newFacPanel.locator('a.btn-primary-facility');
        await expect(newFacWaBtn).toBeVisible();
        await expect(newFacWaBtn).toContainText('Booking Fisioterapi WA');
        await expect(newFacWaBtn).toHaveAttribute(
            'href',
            new RegExp(
                `^https://wa\\.me/${config.officialWhatsappNumber}\\?text=.*Klinik\\+Fisioterapi\\+Live\\+E2E`,
            ),
        );

        // Pastikan fasilitas tanpa label & pesan WA tidak menampilkan tombol WA
        await page.locator('#tab-facility-ruang-farmasi-24-jam-integrasi').click();
        await expect(
            page.locator('#facility-ruang-farmasi-24-jam-integrasi a.btn-primary-facility'),
        ).toHaveCount(0);

        // Pastikan fasilitas legacy (DB sempat berisi 6281111111111) tetap memakai nomor resmi .env WEB
        await page.locator('#tab-facility-unit-radiologi-digital-integrasi').click();
        await expect(
            page.locator('#facility-unit-radiologi-digital-integrasi a.btn-primary-facility'),
        ).toHaveAttribute(
            'href',
            new RegExp(`^https://wa\\.me/${config.officialWhatsappNumber}\\?text=`),
        );
        expect(await page.content()).not.toContain('6281111111111');

        // ============================================================
        // 2. AUDIT MODAL TANPA TUMPUK (DOKTER, PROMOSI + CRM LEAD, BERANDA + TEMATIK)
        // ============================================================
        // 2a. /dokter: #detailDokter -> Tab Jadwal -> klik slot booking -> #bookingConfirmModal (NO STACKING)
        await page.goto('/dokter', { waitUntil: 'networkidle' });
        await expect(page.locator('.doctor-card-item').first()).toBeVisible();

        await page
            .locator('.doctor-card-item', { hasText: 'dr. Maria Elisabeth Integrasi, Sp.PD' })
            .locator('.btn-cek-profil')
            .click();
        await expect(page.locator('#detailDokter')).toBeVisible();
        await assertSingleOrZeroModalOpen(page, 1, 'Dokter Detail Modal Opened');

        // Pastikan ikon tombol "Buat Janji Dokter" bukan ikon WhatsApp, melainkan ikon kalender
        await expect(page.locator('#detailDokter .button-janji .fa-whatsapp')).toHaveCount(0);
        await expect(
            page.locator('#detailDokter .button-janji .fa-calendar-check'),
        ).toHaveCount(2);

        // Pindah ke tab Jadwal dan klik slot interaktif dari dalam modal #detailDokter
        await page.locator('#jadwal-tab').click();
        const modalSlot = page.locator('#modal-schedule-cards .jadwal-slot-interactive').first();
        await expect(modalSlot).toBeVisible();
        await modalSlot.click();

        await expect(page.locator('#bookingConfirmModal')).toBeVisible({ timeout: 10_000 });
        await expect(page.locator('#detailDokter')).toBeHidden();
        await assertSingleOrZeroModalOpen(
            page,
            1,
            'Dokter -> Booking Modal Transition (No Stacking)',
        );
        await captureIntegrationScreenshot(page, '10-dokter-booking-modal-no-stacking.png');

        // Tutup modal booking -> pastikan 0 modal & 0 backdrop tertinggal
        await page.locator('#bookingConfirmModal button[data-bs-dismiss="modal"]').first().click();
        await expect(page.locator('#bookingConfirmModal')).toBeHidden();
        await assertSingleOrZeroModalOpen(page, 0, 'Dokter Booking Modal Closed');

        // 2b. /promotions: #promoModal -> Minta Info -> #crmLeadModal (NO STACKING) + submit CRM Lead ke CMS
        await page.goto('/promotions', { waitUntil: 'networkidle' });
        await page.locator('[data-promo-card]').first().click();
        await expect(page.locator('#promoModal')).toBeVisible();
        await assertSingleOrZeroModalOpen(page, 1, 'Promo Modal Opened');

        await page.locator('#promoModalLeadBtn').click();
        await expect(page.locator('#crmLeadModal')).toBeVisible({ timeout: 10_000 });
        await expect(page.locator('#promoModal')).toBeHidden();
        await assertSingleOrZeroModalOpen(
            page,
            1,
            'Promo -> CRM Lead Modal Transition (No Stacking)',
        );

        // Klik Batal -> #promoModal harus pulih tanpa menumpuk
        await page.locator('#crmLeadModal button[data-bs-dismiss="modal"]', { hasText: 'Batal' }).click();
        await expect(page.locator('#crmLeadModal')).toBeHidden();
        await expect(page.locator('#promoModal')).toBeVisible({ timeout: 10_000 });
        await assertSingleOrZeroModalOpen(page, 1, 'CRM Lead Cancel Restored Promo Modal');

        // Buka lagi dan kirim CRM Lead nyata ke CMS
        await page.locator('#promoModalLeadBtn').click();
        await expect(page.locator('#crmLeadModal')).toBeVisible({ timeout: 10_000 });
        await expect(page.locator('#promoModal')).toBeHidden();

        await page.locator('#crmLeadFullName').fill('Andi Wijaya Integrasi');
        await page.locator('#crmLeadPhoneNumber').fill('081322334455');
        await page.locator('#crmLeadEmail').fill('andi.integrasi@example.test');
        await page
            .locator('#crmLeadMessage')
            .fill('Mohon informasi jadwal dan persiapan paket MCU jantung ini.');
        await page.locator('#crmLeadSubmitBtn').click();

        await expect(page.locator('#crmLeadSuccessBox')).toBeVisible({ timeout: 20_000 });
        const leadCode = ((await page.locator('#crmLeadSuccessCode').textContent()) ?? '').trim();
        expect(leadCode).toMatch(/^LD-\d{8}-[A-Z0-9]+$/);

        if (!config.isExternalTarget) {
            const leadRows = queryCmsSqlite<{ lead_code: string; source_type: string }>(
                'SELECT lead_code, source_type FROM crm_leads WHERE lead_code = ?',
                [leadCode],
            );
            expect(leadRows).toHaveLength(1);
            expect(leadRows[0].source_type).toBe('promotion');
        }

        await page.locator('#crmLeadSuccessBox button[data-bs-dismiss="modal"]').click();
        await expect(page.locator('#crmLeadModal')).toBeHidden();
        await assertSingleOrZeroModalOpen(page, 0, 'CRM Lead Submitted & Closed');

        // 2c. Beranda (/): deep-link ?promo={slug} + theme_preview=christmas -> #thematicGreetingModal WAJIB tidak menumpuk di atas #promoModal
        await page.goto('/?theme_preview=christmas&promo=paket-mcu-jantung-integrasi', {
            waitUntil: 'domcontentloaded',
        });
        await expect(page.locator('#promoModal')).toBeVisible({ timeout: 10_000 });
        await expect(page.locator('#promoModalWaBtn')).toHaveAttribute(
            'href',
            new RegExp(`^https://wa\\.me/${config.officialWhatsappNumber}\\?text=`),
        );
        // Tunggu melewati delay thematicGreetingModal (350ms preview / 1200ms normal)
        await page.waitForTimeout(1500);
        await assertSingleOrZeroModalOpen(
            page,
            1,
            'Home Promo Modal + Christmas Preview (Thematic Modal Must Not Stack)',
        );
        await expect(page.locator('#thematicGreetingModal')).toBeHidden();
        await page.locator('#promoModal button[data-bs-dismiss="modal"]').first().click();
        await expect(page.locator('#promoModal')).toBeHidden();
        await assertSingleOrZeroModalOpen(page, 0, 'Home Promo Modal Closed');

        // Verifikasi juga klik kartu promo secara manual di Beranda tetap membuka 1 modal dengan tombol WA CS resmi
        await page.locator('.promo-card').first().click();
        await expect(page.locator('#promoModal')).toBeVisible();
        await expect(page.locator('#promoModalWaBtn')).toHaveAttribute(
            'href',
            new RegExp(`^https://wa\\.me/${config.officialWhatsappNumber}\\?text=`),
        );
        await assertSingleOrZeroModalOpen(page, 1, 'Home Promo Card Manual Click');
        await page.locator('#promoModal button[data-bs-dismiss="modal"]').first().click();
        await expect(page.locator('#promoModal')).toBeHidden();
        await assertSingleOrZeroModalOpen(page, 0, 'Home Promo Card Manual Click Closed');

        // 2d. /informasi-pelanggan: dropdown topik prospek dari CMS /api/v1/cms/lead-topics
        await page.goto('/informasi-pelanggan', { waitUntil: 'networkidle' });
        await page.locator('[data-crm-lead-trigger]').first().click();
        await expect(page.locator('#crmLeadModal')).toBeVisible();
        const topicOptionCount = await page.locator('#crmLeadTopicId option').count();
        expect(topicOptionCount).toBeGreaterThan(1);
        await page.locator('#crmLeadModal button[data-bs-dismiss="modal"]').first().click();
        await expect(page.locator('#crmLeadModal')).toBeHidden();
        await assertSingleOrZeroModalOpen(page, 0, 'Customer Info CRM Lead Modal Closed');

        // ============================================================
        // 3. AUDIT GLOBAL NOMOR WHATSAPP RESMI (.env) & LINK DI SELURUH HALAMAN WEB
        // ============================================================
        const publicRoutes = [
            '/',
            '/tentang-kami',
            '/dokter',
            '/fasilitas',
            '/ruang-perawatan',
            '/ruang-perawatan/president-suite-integrasi',
            '/promotions',
            '/informasi-pelanggan',
            '/kritik-dan-saran',
            '/kuesioner',
            '/formulir',
            '/articles',
            '/news',
            '/perpustakaan-online',
            '/glosarium',
        ];

        let totalWhatsappLinksChecked = 0;
        const internalUrlsToVerify = new Set<string>();

        for (const routePath of publicRoutes) {
            const response = await page.goto(routePath, { waitUntil: 'networkidle' });
            expect(response?.status(), `Page ${routePath} returned bad HTTP status`).toBeLessThan(
                400,
            );

            totalWhatsappLinksChecked += await assertAllWhatsappLinksUseOfficialNumber(
                page,
                config.officialWhatsappNumber,
                routePath,
            );

            // Pastikan tautan alamat di footer bukan '#' mati
            const footerAddressHref = await page
                .locator('#footer a', { hasText: 'Jl. Kawi No.1' })
                .first()
                .getAttribute('href');
            expect(footerAddressHref).toMatch(/^https:\/\/www\.google\.com\/maps/);

            // Kumpulkan seluruh link navigasi & footer internal untuk verifikasi HTTP status
            const discovered = await page.evaluate((origin) => {
                const anchors = Array.from(
                    document.querySelectorAll<HTMLAnchorElement>(
                        '#mainNavbar a[href], #footer a[href], #quick-access a[href], .hero-breadcrumb a[href]',
                    ),
                );
                return anchors
                    .map((a) => a.getAttribute('href') ?? '')
                    .filter((href) => {
                        if (
                            href === '' ||
                            href === '#' ||
                            href.startsWith('tel:') ||
                            href.startsWith('mailto:') ||
                            href.startsWith('javascript:')
                        ) {
                            return false;
                        }
                        try {
                            const u = new URL(href, origin);
                            return u.origin === origin && !u.pathname.startsWith('/lang/');
                        } catch {
                            return false;
                        }
                    })
                    .map((href) => {
                        const u = new URL(href, origin);
                        return `${u.pathname}${u.search}`;
                    });
            }, config.webBaseURL);

            for (const u of discovered) {
                internalUrlsToVerify.add(u);
            }
        }

        expect(totalWhatsappLinksChecked).toBeGreaterThanOrEqual(15);
        expect(internalUrlsToVerify.size).toBeGreaterThanOrEqual(10);

        // Pastikan seluruh tautan internal dari navbar, quick access, footer, & breadcrumb merespons < 400
        for (const internalPath of internalUrlsToVerify) {
            const checkRes = await request.get(`${config.webBaseURL}${internalPath}`);
            expect(
                checkRes.status(),
                `Broken internal link detected: ${internalPath} -> HTTP ${checkRes.status()}`,
            ).toBeLessThan(400);
        }

        errors.assertZeroErrors();
    });
});
