import path from 'node:path';
import { expect, test } from '@playwright/test';
import { getIntegrationConfig } from '../support/env';
import {
    assertAllWhatsappLinksUseOfficialNumber,
    assertSingleOrZeroModalOpen,
    attachIntegrationErrorTracker,
    captureIntegrationScreenshot,
    dismissBootstrapModal,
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

        await test.step('1. Authoring Fasilitas di CMS Admin (tanpa wa_number) -> verifikasi CTA WhatsApp CS resmi di WEB (/fasilitas)', async () => {
            await loginToCmsAdmin(page);
            await page.goto(`${config.cmsBaseURL}/admin/facility-services/create`, {
                waitUntil: 'networkidle',
            });

            // Pastikan field input Nomor WhatsApp (wa_number) sudah benar-benar hilang dari UI form
            await expect(
                page.locator('input[type="text"][id*="wa_number"], input[type="tel"][id*="wa_number"]'),
            ).toHaveCount(0);
            await expect(page.locator('label', { hasText: /^Nomor WhatsApp$/i })).toHaveCount(0);

            // Pastikan catatan informasi nomor CS resmi rumah sakit tampil jelas melalui ikon FieldInfoHint
            const waHintBtn = page.getByRole('button', {
                name: 'Info: Label Tombol WhatsApp (Indonesia - Opsional)',
            });
            await expect(waHintBtn).toBeVisible();
            await waHintBtn.click();
            const waHintNote = page
                .locator('.rse-field-hint-popover')
                .filter({ hasText: 'Tombol WhatsApp otomatis memakai nomor CS resmi RS.' })
                .first();
            await expect(waHintNote).toBeVisible();
            await captureIntegrationScreenshot(page, '09-cms-facility-form-no-wa-number.png');
            await page.keyboard.press('Escape');
            await expect(waHintNote).toBeHidden();

            // Buat fasilitas baru langsung di Panel Admin CMS
            await page.getByLabel('Nama Fasilitas (Indonesia)').fill('Klinik Fisioterapi Live E2E');
            await page
                .getByLabel('Identifier / Slug (Indonesia)')
                .fill('klinik-fisioterapi-live-e2e');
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
                .getByRole('textbox', { name: 'Label Tombol WhatsApp (Indonesia - Opsional)', exact: true })
                .fill('Booking Fisioterapi WA');
            await page
                .getByRole('textbox', { name: 'Pesan Otomatis WhatsApp (Indonesia - Opsional)', exact: true })
                .fill('Halo, saya ingin reservasi Klinik Fisioterapi Live E2E');

            await page.getByLabel('Nama Fasilitas (English)').fill('Live E2E Physiotherapy Clinic');
            await page
                .getByLabel('Identifier / Slug (English)')
                .fill('live-e2e-physiotherapy-clinic');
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
                .getByRole('textbox', { name: 'Label Tombol WhatsApp (English - Opsional)', exact: true })
                .fill('Book Physiotherapy WA');
            await page
                .getByRole('textbox', { name: 'Pesan Otomatis WhatsApp (English - Opsional)', exact: true })
                .fill('Hello, I would like to book Live E2E Physiotherapy Clinic');

            await page.getByLabel('Kategori Layanan').selectOption('Layanan Medis');

            const samplePngPath = path.join(config.runtimeDir, 'sample-image.png');
            const fileInput = page.locator('input[type="file"].filepond--browser').first();
            await fileInput.setInputFiles(samplePngPath);
            await expect(
                page.locator('.filepond--item[data-filepond-item-state="processing-complete"]'),
            ).toHaveCount(1, { timeout: 25_000 });

            await page.getByRole('switch', { name: /Tampilkan di website|Aktif dan Tampilkan/i }).click();

            await page.getByRole('button', { name: /^Buat$/ }).first().click();
            await page.waitForURL((url) => url.pathname.endsWith('/admin/facility-services'), {
                timeout: 25_000,
            });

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
                expect(
                    item.wa_action_url,
                    `API wa_action_url for ${item.slug} must be null`,
                ).toBeNull();
            }
            expect(JSON.stringify(apiFacBody)).not.toContain('6281111111111');

            await sendSignedWebhookInvalidation(request, 'facilities');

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

            await page.locator('#tab-facility-ruang-farmasi-24-jam-integrasi').click();
            await expect(
                page.locator('#facility-ruang-farmasi-24-jam-integrasi a.btn-primary-facility'),
            ).toHaveCount(0);

            await page.locator('#tab-facility-unit-radiologi-digital-integrasi').click();
            await expect(
                page.locator('#facility-unit-radiologi-digital-integrasi a.btn-primary-facility'),
            ).toHaveAttribute(
                'href',
                new RegExp(`^https://wa\\.me/${config.officialWhatsappNumber}\\?text=`),
            );
            expect(await page.content()).not.toContain('6281111111111');
        });

        await test.step('2. Audit anti-tumpuk modal & ikon kalender di /dokter (#detailDokter -> #bookingConfirmModal)', async () => {
            await page.goto('/dokter', { waitUntil: 'networkidle' });
            await expect(page.locator('.doctor-card-item').first()).toBeVisible();

            await page
                .locator('.doctor-card-item', { hasText: 'dr. Maria Elisabeth Integrasi, Sp.PD' })
                .locator('.btn-cek-profil')
                .click();
            await expect(page.locator('#detailDokter')).toBeVisible();
            await assertSingleOrZeroModalOpen(page, 1, 'Dokter Detail Modal Opened');

            await expect(page.locator('#detailDokter .button-janji .fa-whatsapp')).toHaveCount(0);
            await expect(
                page.locator('#detailDokter .button-janji .fa-calendar-check'),
            ).toHaveCount(2);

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

            await dismissBootstrapModal(page, '#bookingConfirmModal');
            await assertSingleOrZeroModalOpen(page, 0, 'Dokter Booking Modal Closed');
        });

        await test.step('3. Audit anti-tumpuk modal & pengiriman Prospek CRM di /promotions (#promoModal <-> #crmLeadModal)', async () => {
            await page.goto('/promotions', { waitUntil: 'networkidle' });
            await page.locator('[data-promo-card]').first().click();
            await expect(page.locator('#promoModal')).toBeVisible();
            await assertSingleOrZeroModalOpen(page, 1, 'Promo Modal Opened');
            await expect(page.locator('#promoModalWaBtn')).toHaveAttribute(
                'href',
                new RegExp(`^https://wa\\.me/${config.officialWhatsappNumber}\\?text=`),
            );

            const hasPromoLeadBtn = (await page.locator('#promoModalLeadBtn').count()) > 0;
            if (hasPromoLeadBtn) {
                await page.locator('#promoModalLeadBtn').click();
                await expect(page.locator('#crmLeadModal')).toBeVisible({ timeout: 10_000 });
                await expect(page.locator('#promoModal')).toBeHidden();
                await assertSingleOrZeroModalOpen(
                    page,
                    1,
                    'Promo -> CRM Lead Modal Transition (No Stacking)',
                );

                await page
                    .locator('#crmLeadModal button[data-bs-dismiss="modal"]', { hasText: 'Batal' })
                    .click();
                await expect(page.locator('#crmLeadModal')).toBeHidden();
                await expect(page.locator('#promoModal')).toBeVisible({ timeout: 10_000 });
                await assertSingleOrZeroModalOpen(page, 1, 'CRM Lead Cancel Restored Promo Modal');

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

                await dismissBootstrapModal(
                    page,
                    '#crmLeadModal',
                    '#crmLeadSuccessBox button[data-bs-dismiss="modal"]',
                );
                await assertSingleOrZeroModalOpen(page, 0, 'CRM Lead Submitted & Closed');
            } else {
                // v1.0.0 policy: CTA CRM Leads disembunyikan sementara ([TEMP HIDDEN: CRM Leads]).
                await expect(page.locator('#promoModalDetailBtn')).toBeVisible();
                await dismissBootstrapModal(page, '#promoModal');
                await assertSingleOrZeroModalOpen(page, 0, 'Promo Modal Closed (CRM Leads Hidden)');
            }
        });

        await test.step('4. Audit anti-tumpuk Beranda (Tema Natal + Kartu Promo) & halaman /informasi-pelanggan', async () => {
            await page.goto('/?theme_preview=christmas', {
                waitUntil: 'networkidle',
            });
            await expect(page.locator('#thematicGreetingModal')).toBeVisible({ timeout: 10_000 });
            await assertSingleOrZeroModalOpen(
                page,
                1,
                'Home Christmas Greeting Modal Opened (Must Not Stack)',
            );
            await expect(page.locator('#promoModal')).toBeHidden();
            await dismissBootstrapModal(page, '#thematicGreetingModal');
            await assertSingleOrZeroModalOpen(page, 0, 'Home Christmas Greeting Modal Closed');

            await page.locator('[data-promo-card]').first().click();
            await expect(page.locator('#promoModal')).toBeVisible();
            await expect(page.locator('#promoModalWaBtn')).toHaveAttribute(
                'href',
                new RegExp(`^https://wa\\.me/${config.officialWhatsappNumber}\\?text=`),
            );
            await assertSingleOrZeroModalOpen(page, 1, 'Home Promo Card Manual Click');
            await dismissBootstrapModal(page, '#promoModal');
            await assertSingleOrZeroModalOpen(page, 0, 'Home Promo Card Manual Click Closed');

            await page.goto('/informasi-pelanggan', { waitUntil: 'networkidle' });
            const hasCustomerInfoLeadTrigger = (await page.locator('[data-crm-lead-trigger]').count()) > 0;
            if (hasCustomerInfoLeadTrigger) {
                await page.locator('[data-crm-lead-trigger]').first().click();
                await expect(page.locator('#crmLeadModal')).toBeVisible();
                const topicOptionCount = await page.locator('#crmLeadTopicId option').count();
                expect(topicOptionCount).toBeGreaterThan(1);
                await dismissBootstrapModal(page, '#crmLeadModal');
                await assertSingleOrZeroModalOpen(page, 0, 'Customer Info CRM Lead Modal Closed');
            } else {
                await assertSingleOrZeroModalOpen(page, 0, 'Customer Info Page Loaded (CRM Leads Hidden)');
            }
        });

        await test.step('5. Audit global nomor WhatsApp CS resmi (.env) & tautan internal di 14 rute publik WEB', async () => {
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

                const footerAddressHref = await page
                    .locator('#footer a', { hasText: 'Jl. Kawi No.1' })
                    .first()
                    .getAttribute('href');
                expect(footerAddressHref).toMatch(/^https:\/\/www\.google\.com\/maps/);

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

            for (const internalPath of internalUrlsToVerify) {
                const checkRes = await request.get(`${config.webBaseURL}${internalPath}`);
                expect(
                    checkRes.status(),
                    `Broken internal link detected: ${internalPath} -> HTTP ${checkRes.status()}`,
                ).toBeLessThan(400);
            }
        });

        errors.assertZeroErrors();
    });
});
