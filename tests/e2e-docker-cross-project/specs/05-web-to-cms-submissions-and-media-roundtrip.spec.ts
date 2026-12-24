import { expect, test, type Page } from '@playwright/test';
import { ensureRuntimeFixtures, getDockerCrossConfig, loadSentinels } from '../support/config';
import { attachCrossErrorTracker, ensureSuperAdminLoggedIn } from '../support/helpers';

const cfg = getDockerCrossConfig();

async function submitStaticQuestionnaireOnWeb(
    page: Page,
    unitPath: 'igd' | 'rawat-jalan' | 'rawat-inap',
    suggestion: string,
): Promise<void> {
    await page.goto(`${cfg.webBaseUrl}/kuesioner/${unitPath}`, { waitUntil: 'networkidle' });
    await expect(page.locator('#patientQuestionnaireForm')).toBeVisible();

    if (unitPath === 'rawat-jalan') {
        await page.locator('#submitBtn').click();
        await expect(page.locator('#questionnaireErrorSummary')).toBeVisible();
    }

    const cards = page.locator('.question-item-card[data-rating-card="1"]');
    const totalCards = await cards.count();
    expect(totalCards).toBeGreaterThanOrEqual(14);

    for (let i = 0; i < totalCards; i++) {
        const labels = cards.nth(i).locator('label.demography-pill-label, label.rating-pill-label');
        const labelCount = await labels.count();
        await labels.nth(labelCount >= 3 ? 2 : 0).click();
    }

    await page.locator('#suggestions').fill(suggestion);
    await page.locator('#submitBtn').click();
    await expect(page.locator('.questionnaire-success-card')).toBeVisible({ timeout: 25_000 });
    await expect(page.locator('.questionnaire-success-card')).toContainText(
        'Terima Kasih Atas Partisipasi Anda',
    );
}

test.describe('05 - WEB -> CMS Inbound Submissions, Private Upload, CRM Lead Pipeline & Media WebP Roundtrip', () => {
    test('submits Feedback, 3 Static Questionnaires, CRM Lead, and Dynamic Form (+ PDF upload) from WEB into CMS, plus CMS WebP promo -> WEB render', async ({
        page,
    }) => {
        const sentinels = loadSentinels();
        const fixtures = ensureRuntimeFixtures();
        const errors = attachCrossErrorTracker(page, 'spec05-web-to-cms');

        const uniqueSuffix = Date.now().toString().slice(-5);
        const alphaTag = Array.from(uniqueSuffix)
            .map((d) => String.fromCharCode(65 + Number(d)))
            .join('');
        const feedbackReporterPii = `Ibu Mawar Cross ${alphaTag}`;
        let feedbackTicket = '';
        let crmLeadCode = '';

        await test.step('1. Kritik & Saran (/kritik-dan-saran): validasi kosong -> kirim -> muncul di CMS Feedbacks & 0 PII Dashboard/AuditLogs', async () => {
            await page.goto(`${cfg.webBaseUrl}/lang/id`, { waitUntil: 'networkidle' });
            await page.goto(`${cfg.webBaseUrl}/kritik-dan-saran`, { waitUntil: 'networkidle' });
            await expect(page.locator('#patientFeedbackForm')).toBeVisible();

            // Uji validasi kosong.
            await page.locator('#btnSubmitFeedback').click();
            await expect(page.locator('#reporterNameError')).not.toHaveText('');

            await page.locator('#reporter_name').fill(feedbackReporterPii);
            await page.locator('#phone_number').fill('081234567891');
            await page.locator('label.relation-pill-label', { hasText: 'Orang Tua' }).click();
            await page.locator('#patient_name').fill(`Ananda Cross ${alphaTag}`);
            await page
                .locator('label.category-card-label', { hasText: 'Fasilitas & Sarana Prasarana' })
                .click();
            await page
                .locator('#complaint_detail')
                .fill('Pengujian lintas-project kritik & saran dari portal web Docker menuju CMS.');
            await page
                .locator('#expected_solution')
                .fill('Mohon verifikasi penerimaan tiket dan isolasi PII pada panel CMS.');

            await page.locator('#btnSubmitFeedback').click();
            await expect(page.locator('.feedback-success-card')).toBeVisible({ timeout: 25_000 });

            feedbackTicket = ((await page.locator('.ticket-number-code').textContent()) ?? '').trim();
            expect(feedbackTicket).toMatch(/^FB-\d{8}-[A-Z0-9]+$/);
        });

        await test.step('2. Kirim 3 Kuesioner Kepuasan Statis (Rawat Jalan, IGD, Rawat Inap) dari WEB ke CMS', async () => {
            await submitStaticQuestionnaireOnWeb(
                page,
                'rawat-jalan',
                `Saran Rawat Jalan Lintas Project ${uniqueSuffix}`,
            );
            await submitStaticQuestionnaireOnWeb(
                page,
                'igd',
                `Saran IGD Lintas Project ${uniqueSuffix}`,
            );
            await submitStaticQuestionnaireOnWeb(
                page,
                'rawat-inap',
                `Saran Rawat Inap Lintas Project ${uniqueSuffix}`,
            );
        });

        await test.step('3. Kirim Prospek CRM (/informasi-pelanggan -> POST /permintaan-informasi) dari WEB ke CMS', async () => {
            await page.goto(`${cfg.webBaseUrl}/informasi-pelanggan`, { waitUntil: 'networkidle' });
            const modalTrigger = page.locator('[data-crm-lead-trigger]').first();

            if (await modalTrigger.isVisible().catch(() => false)) {
                await modalTrigger.click();
                await expect(page.locator('#crmLeadModal')).toBeVisible();
                await page.locator('#crmLeadFullName').fill(`Bapak Prospek Cross ${alphaTag}`);
                await page.locator('#crmLeadPhoneNumber').fill('081298765432');
                await page.locator('#crmLeadEmail').fill(`prospek.cross.${uniqueSuffix}@example.test`);
                await page
                    .locator('#crmLeadMessage')
                    .fill('Ingin menanyakan jadwal dan paket MCU lintas-project Docker.');
                await page.locator('#crmLeadSubmitBtn').click();
                await expect(page.locator('#crmLeadSuccessBox')).toBeVisible({ timeout: 25_000 });
                crmLeadCode = ((await page.locator('#crmLeadSuccessCode').textContent()) ?? '').trim();
            } else {
                // Tombol modal sedang bertanda [TEMP HIDDEN: CRM Leads] pada template Blade WEB;
                // uji langsung endpoint web POST /permintaan-informasi menggunakan sesi browser & cookie XSRF-TOKEN WEB yang asli.
                const result = await page.evaluate(
                    async ({ alpha, suffix }) => {
                        const xsrfMatch = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
                        const xsrfToken = xsrfMatch ? decodeURIComponent(xsrfMatch[1]) : '';
                        const csrfMeta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content
                            ?? document.querySelector<HTMLInputElement>('input[name="_token"]')?.value
                            ?? '';
                        const res = await fetch('/permintaan-informasi', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                Accept: 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                ...(xsrfToken ? { 'X-XSRF-TOKEN': xsrfToken } : {}),
                                ...(csrfMeta ? { 'X-CSRF-TOKEN': csrfMeta } : {}),
                            },
                            body: JSON.stringify({
                                source_type: 'general',
                                full_name: `Bapak Prospek Cross ${alpha}`,
                                phone_number: '081298765432',
                                email: `prospek.cross.${suffix}@example.test`,
                                message: 'Ingin menanyakan jadwal dan paket MCU melalui endpoint WEB Docker.',
                            }),
                        });
                        const data = await res.json().catch(() => ({}));
                        return { status: res.status, data };
                    },
                    { alpha: alphaTag, suffix: uniqueSuffix },
                );
                expect(result.status, `WEB POST /permintaan-informasi failed: ${JSON.stringify(result)}`).toBe(201);
                crmLeadCode = String(result.data?.data?.lead_code ?? result.data?.lead_code ?? '');
            }

            expect(crmLeadCode).toMatch(/^LD-/);
        });

        await test.step('4. Kirim Dynamic Form Multi-Step + Unggah Lampiran PDF Privat (s3_private) dari WEB ke CMS', async () => {
            await page.goto(`${cfg.webBaseUrl}/forms/${sentinels.sentinels.dynamic_form.public_token}`, {
                waitUntil: 'networkidle',
            });
            await expect(page.locator('#df_input_nama_responden')).toBeVisible();

            await page.locator('#df_input_nama_responden').fill(`Ibu Sinta Dynamic ${uniqueSuffix}`);
            await page.locator('label.df-choice-option', { hasText: 'Poli Jantung' }).click();
            await page.locator('[data-action="next-submit"]').click();

            await expect(page.locator('.df-rating-group')).toBeVisible();
            await page.locator('.df-rating-label').nth(4).click();
            await page.locator('#df_input_saran_singkat').fill(`Saran survei dinamis lintas-project ${uniqueSuffix}`);

            await page.locator('#df_input_lampiran_bukti').setInputFiles(fixtures.samplePdfPath);
            await expect(page.locator('.df-upload-item-sub')).toContainText(/Siap dikirim|Ready/i, {
                timeout: 25_000,
            });

            await page.locator('[data-action="next-submit"]').click();
            await expect(page.locator('#dynamicFormApp')).toContainText(
                /Terima Kasih, Jawaban Anda Terkirim|Thank You/i,
                { timeout: 25_000 },
            );
        });

        await test.step('5. Verifikasi seluruh kiriman WEB masuk di Panel Admin CMS + 0 PII di Dashboard/AuditLogs', async () => {
            await ensureSuperAdminLoggedIn(page);

            // Dashboard & AuditLogs WAJIB 0 PII dari feedback baru.
            await expect(page.locator('body')).not.toContainText(feedbackReporterPii);

            await page.goto(`${cfg.cmsBaseUrl}/admin/audit-logs`, { waitUntil: 'networkidle' });
            await expect(page.locator('body')).not.toContainText(feedbackReporterPii);

            // Feedback baru ditemukan di tabel CMS.
            await page.goto(`${cfg.cmsBaseUrl}/admin/feedbacks/feedback`, { waitUntil: 'networkidle' });
            const fbSearch = page.locator('input[type="search"], .fi-ta-search-field input').first();
            await fbSearch.fill(feedbackTicket);
            await expect(page.locator('table tbody')).toContainText(feedbackTicket, { timeout: 20_000 });

            // CRM Lead baru ditemukan di tabel CMS.
            await page.goto(`${cfg.cmsBaseUrl}/admin/crm-leads`, { waitUntil: 'networkidle' });
            const leadSearch = page.locator('input[type="search"], .fi-ta-search-field input').first();
            await leadSearch.fill(crmLeadCode);
            await expect(page.locator('table tbody')).toContainText(crmLeadCode, { timeout: 20_000 });

            // Dynamic Form submission baru terlihat di halaman Submissions.
            await page.goto(`${cfg.cmsBaseUrl}/admin/dynamic-form-submissions`, { waitUntil: 'networkidle' });
            await expect(page.locator('table tbody')).toContainText(sentinels.sentinels.dynamic_form.title, {
                timeout: 20_000,
            });
        });

        await test.step('6. Roundtrip Media: Upload PNG pada Promo baru di CMS -> Konversi WebP MinIO -> Tampil di WEB /promotions', async () => {
            const promoTitleId = `Promo Media WebP Cross ${uniqueSuffix}`;
            const promoSlugId = `promo-media-webp-cross-${uniqueSuffix}`;

            await page.goto(`${cfg.cmsBaseUrl}/admin/promotions/create`, { waitUntil: 'networkidle' });
            await page.locator('input[id$="title.id"]').fill(promoTitleId);
            await page.locator('input[id$="title.id"]').blur();
            await page.locator('input[id$="slug.id"]').fill(promoSlugId);
            await page.locator('textarea[id$="shorts.id"]').fill('Ringkasan promo media WebP lintas-project.');

            const editors = page.locator('.fi-fo-rich-editor [contenteditable="true"]');
            await editors.nth(0).click();
            await editors.nth(0).fill('Deskripsi promo bahasa Indonesia dengan gambar WebP MinIO.');
            await page.locator('input[id$="title.en"]').fill(`Cross WebP Media Promo ${uniqueSuffix}`);
            await page.locator('input[id$="slug.en"]').fill(`cross-webp-media-promo-${uniqueSuffix}`);
            await page.locator('textarea[id$="shorts.en"]').fill('Cross-project WebP media promo summary.');
            await editors.nth(1).click();
            await editors.nth(1).fill('English promotion description with MinIO WebP image.');

            // Centang konfirmasi bila tanggal berakhir promo dikosongkan.
            const confirmNoEndDate = page.locator('input[type="checkbox"][id*="confirm_no_end_date"]').first();
            if (await confirmNoEndDate.isVisible().catch(() => false)) {
                await confirmNoEndDate.check();
            }

            const fileInput = page.locator('input[type="file"]').first();
            await fileInput.setInputFiles(fixtures.samplePngPath);
            // Tunggu FilePond selesai mengunggah file sementara ke Livewire sebelum submit.
            await expect(page.locator('.filepond--file-status-main')).toContainText(
                /Upload complete|Unggahan selesai|Selesai/i,
                { timeout: 30_000 },
            );

            // Aktifkan toggle is_active agar promo langsung tayang di WEB publik.
            const promoActiveSwitch = page.locator('button[role="switch"][id*="is_active"]').first();
            if ((await promoActiveSwitch.count()) && (await promoActiveSwitch.getAttribute('aria-checked')) !== 'true') {
                await promoActiveSwitch.click();
            }

            await Promise.all([
                page.waitForURL((u) => /\/admin\/promotions/.test(u.pathname) && !u.pathname.endsWith('/create'), {
                    timeout: 30_000,
                }),
                page.locator('main form button[type="submit"]').first().click(),
            ]);
            await page.waitForLoadState('networkidle');

            // Tunggu webhook menyegarkan cache WEB lalu pastikan promo baru tampil & gambarnya .webp termuat utuh!
            await expect
                .poll(
                    async () => {
                        await page.goto(`${cfg.webBaseUrl}/promotions/${promoSlugId}`, {
                            waitUntil: 'networkidle',
                        });
                        return (await page.locator('body').textContent()) ?? '';
                    },
                    {
                        message: 'Expected newly uploaded CMS promotion to become reachable on WEB',
                        timeout: 25_000,
                        intervals: [1500, 2500, 3000],
                    },
                )
                .toContain(promoTitleId);

            const webpLoaded = await page.evaluate(() => {
                const imgs = Array.from(document.querySelectorAll<HTMLImageElement>('img')).filter((img) =>
                    img.src.includes('.webp') && img.src.includes('promotions'),
                );
                return imgs.some((img) => img.complete && img.naturalWidth > 0);
            });
            expect(webpLoaded, 'Uploaded PNG must render as a valid loaded .webp image on WEB').toBe(true);
        });

        errors.assertZeroErrors('spec05');
    });
});
