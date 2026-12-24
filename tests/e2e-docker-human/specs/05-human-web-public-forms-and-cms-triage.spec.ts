import { expect, test, type Page } from '@playwright/test';
import {
    ensureHumanFixtures,
    getDockerHumanConfig,
    loadRunState,
    updateRunState,
} from '../support/config';
import {
    attachHumanErrorTracker,
    ensureSuperAdminLoggedIn,
    openAuthenticatedContext,
    searchTable,
} from '../support/helpers';

const cfg = getDockerHumanConfig();

async function submitStaticQuestionnaire(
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
    await expect(page.locator('.questionnaire-success-card')).toContainText('Terima Kasih Atas Partisipasi Anda');
}

test.describe('05 - WEB Public Forms -> CMS Triage, RBAC Feedback/CrmLead/Submissions, 0 PII & Mobile 390px', () => {
    test('submits Feedback, 3 Static Questionnaires, CRM Lead & Dynamic Form (+s3_private PDF) from WEB and verifies CMS triage, RBAC, 0 PII & mobile layout', async ({
        browser,
        page,
    }) => {
        const state = loadRunState();
        const fixtures = ensureHumanFixtures();
        const errors = attachHumanErrorTracker(page, 'spec05-forms-and-triage');

        const reporterPii = `Ibu Kartika Human ${state.alphaTag}`;
        const patientPii = `Ananda Human ${state.alphaTag}`;
        let feedbackTicket = '';
        let crmLeadCode = '';

        await test.step('1. Kritik & Saran (/kritik-dan-saran): validasi kosong -> kirim keluhan valid', async () => {
            await page.goto(`${cfg.webBaseUrl}/lang/id`, { waitUntil: 'networkidle' });
            await page.goto(`${cfg.webBaseUrl}/kritik-dan-saran`, { waitUntil: 'networkidle' });
            await expect(page.locator('#patientFeedbackForm')).toBeVisible();

            await page.locator('#btnSubmitFeedback').click();
            await expect(page.locator('#reporterNameError')).not.toHaveText('');

            await page.locator('#reporter_name').fill(reporterPii);
            await page.locator('#phone_number').fill('081234567892');
            await page.locator('label.relation-pill-label', { hasText: 'Orang Tua' }).click();
            await page.locator('#patient_name').fill(patientPii);
            await page.locator('label.category-card-label', { hasText: 'Fasilitas & Sarana Prasarana' }).click();
            await page
                .locator('#complaint_detail')
                .fill('Pengujian pure-UI kritik dan saran dari portal web Docker menuju panel CMS.');
            await page
                .locator('#expected_solution')
                .fill('Mohon konfirmasi tindak lanjut dan perlindungan PII pada panel admin.');

            await page.locator('#btnSubmitFeedback').click();
            await expect(page.locator('.feedback-success-card')).toBeVisible({ timeout: 25_000 });

            feedbackTicket = ((await page.locator('.ticket-number-code').textContent()) ?? '').trim();
            expect(feedbackTicket).toMatch(/^FB-\d{8}-[A-Z0-9]+$/);
        });

        await test.step('2. Kirim 3 Kuesioner Kepuasan Statis (Rawat Jalan, IGD, Rawat Inap)', async () => {
            await submitStaticQuestionnaire(page, 'rawat-jalan', `Saran Rawat Jalan Human ${state.runTag}`);
            await submitStaticQuestionnaire(page, 'igd', `Saran IGD Human ${state.runTag}`);
            await submitStaticQuestionnaire(page, 'rawat-inap', `Saran Rawat Inap Human ${state.runTag}`);
        });

        await test.step('3. Kirim Prospek CRM dari Sesi Browser WEB (POST /permintaan-informasi)', async () => {
            const leadName = `Bapak Prospek Human ${state.alphaTag}`;
            await page.goto(`${cfg.webBaseUrl}/informasi-pelanggan`, { waitUntil: 'networkidle' });
            const modalTrigger = page.locator('[data-crm-lead-trigger]').first();

            if (await modalTrigger.isVisible().catch(() => false)) {
                await modalTrigger.click();
                await expect(page.locator('#crmLeadModal')).toBeVisible();
                await page.locator('#crmLeadFullName').fill(leadName);
                await page.locator('#crmLeadPhoneNumber').fill('081298765433');
                await page.locator('#crmLeadEmail').fill(`prospek.human.${state.runTag}@example.test`);
                await page.locator('#crmLeadMessage').fill('Ingin menanyakan paket MCU unggulan RS Elisabeth.');
                await page.locator('#crmLeadSubmitBtn').click();
                await expect(page.locator('#crmLeadSuccessBox')).toBeVisible({ timeout: 25_000 });
                crmLeadCode = ((await page.locator('#crmLeadSuccessCode').textContent()) ?? '').trim();
            } else {
                const result = await page.evaluate(
                    async ({ name, suffix }) => {
                        const xsrfMatch = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
                        const xsrfToken = xsrfMatch ? decodeURIComponent(xsrfMatch[1]) : '';
                        const csrfMeta =
                            document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ??
                            document.querySelector<HTMLInputElement>('input[name="_token"]')?.value ??
                            '';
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
                                full_name: name,
                                phone_number: '081298765433',
                                email: `prospek.human.${suffix}@example.test`,
                                message: 'Ingin menanyakan paket MCU unggulan RS Elisabeth melalui endpoint WEB.',
                            }),
                        });
                        const data = await res.json().catch(() => ({}));
                        return { status: res.status, data };
                    },
                    { name: leadName, suffix: state.runTag },
                );
                expect(result.status, `WEB POST /permintaan-informasi failed: ${JSON.stringify(result)}`).toBe(201);
                crmLeadCode = String(result.data?.data?.lead_code ?? result.data?.lead_code ?? '');
            }

            expect(crmLeadCode).toMatch(/^LD-/);
            updateRunState((s) => {
                s.feedback = { ticket: feedbackTicket, reporterPii, patientPii };
                s.crmLead = { leadCode: crmLeadCode, fullName: leadName };
            });
        });

        await test.step('4. Kirim Dynamic Form hasil Wizard Spec 03 + Unggah PDF Privat (s3_private)', async () => {
            await page.goto(`${cfg.webBaseUrl}/forms/${state.dynamicForm.publicToken}`, { waitUntil: 'networkidle' });
            await expect(page.locator('#dynamicFormApp')).toBeVisible();

            // Section 1: short_text + radio.
            await page.locator('#dynamicFormApp input[type="text"]').first().fill(`Ibu Sinta Human ${state.alphaTag}`);
            await page.locator('#dynamicFormApp label.df-choice-option', { hasText: 'Poli Jantung' }).first().click();
            await page.locator('[data-action="next-submit"]').click();

            // Section 2: rating + file_upload (s3_private).
            await expect(page.locator('.df-rating-group')).toBeVisible({ timeout: 15_000 });
            await page.locator('.df-rating-label').nth(4).click();
            await page.locator('#dynamicFormApp input[type="file"]').first().setInputFiles(fixtures.samplePrivatePdfPath);
            await expect(page.locator('.df-upload-item-sub')).toContainText(/Siap dikirim|Ready/i, {
                timeout: 25_000,
            });

            await page.locator('[data-action="next-submit"]').click();
            await expect(page.locator('#dynamicFormApp')).toContainText(
                /Terima Kasih, Jawaban Anda Terkirim|Thank You/i,
                { timeout: 25_000 },
            );
        });

        await test.step('5. RBAC FeedbackPolicy & CrmLeadPolicy untuk Staf marketing & viewer (Non-Super-Admin)', async () => {
            // Staf marketing: Feedback read-only (tanpa tombol Tindak Lanjut), CrmLead boleh Perbarui Pipeline tetapi tidak ada Delete/Trash.
            const marketing = await openAuthenticatedContext(
                browser,
                cfg.marketingStatePath,
                state.marketingEmail,
                state.marketingPassword,
                'spec05-marketing',
            );
            await marketing.page.goto(`${cfg.cmsBaseUrl}/admin/feedbacks/feedback`, { waitUntil: 'networkidle' });
            await searchTable(marketing.page, feedbackTicket);
            await expect(marketing.page.locator('table tbody')).toContainText(feedbackTicket, { timeout: 15_000 });
            await marketing.page
                .locator('table tbody tr', { hasText: feedbackTicket })
                .first()
                .locator('a')
                .first()
                .click();
            await marketing.page.waitForLoadState('networkidle');
            await expect(marketing.page.locator('.rse-lead-pipeline-btn')).toHaveCount(0);
            await expect(marketing.page.getByRole('button', { name: /^(Hapus|Delete)$/i })).toHaveCount(0);

            await marketing.page.goto(`${cfg.cmsBaseUrl}/admin/crm-leads`, { waitUntil: 'networkidle' });
            await searchTable(marketing.page, crmLeadCode);
            const marketingLeadRow = marketing.page.locator('table tbody tr', { hasText: crmLeadCode }).first();
            await expect(marketingLeadRow).toBeVisible();
            await expect(
                marketingLeadRow.getByRole('button', { name: /Perbarui Pipeline|Update Pipeline/i }),
            ).toHaveCount(1);
            await expect(marketingLeadRow.getByRole('button', { name: /^(Hapus|Delete)$/i })).toHaveCount(0);
            await expect(marketing.page.locator('select[id*="trashed"]')).toHaveCount(0);
            marketing.errors.assertZeroErrors('spec05-marketing');
            await marketing.context.close();

            // Staf viewer (Read-Only): tidak ada tombol Ekspor, Tindak Lanjut, Perbarui Pipeline, maupun Delete.
            const viewer = await openAuthenticatedContext(
                browser,
                cfg.viewerStatePath,
                state.viewerEmail,
                state.viewerPassword,
                'spec05-viewer',
            );
            await viewer.page.goto(`${cfg.cmsBaseUrl}/admin/feedbacks/feedback`, { waitUntil: 'networkidle' });
            await expect(viewer.page.getByRole('button', { name: /Ekspor Data|Export Data/i })).toHaveCount(0);
            await viewer.page.goto(`${cfg.cmsBaseUrl}/admin/crm-leads`, { waitUntil: 'networkidle' });
            await expect(viewer.page.getByRole('button', { name: /Ekspor Data|Export Data/i })).toHaveCount(0);
            await expect(
                viewer.page.locator('table tbody').getByRole('button', { name: /Perbarui Pipeline|Update Pipeline/i }),
            ).toHaveCount(0);
            viewer.errors.assertZeroErrors('spec05-viewer');
            await viewer.context.close();
        });

        await test.step('6. Super Admin Triage Feedback, 0 PII Dashboard/AuditLogs, Immutabilitas Submissions & SystemMonitor', async () => {
            await ensureSuperAdminLoggedIn(page);

            // Nol PII di Dashboard dan AuditLogs.
            await expect(page.locator('body')).not.toContainText(reporterPii);
            await expect(page.locator('body')).not.toContainText(patientPii);

            await page.goto(`${cfg.cmsBaseUrl}/admin/audit-logs`, { waitUntil: 'networkidle' });
            await expect(page.locator('body')).not.toContainText(reporterPii);

            // Tindak lanjut Feedback oleh super_admin -> ubah status ke Diproses + simpan catatan internal.
            await page.goto(`${cfg.cmsBaseUrl}/admin/feedbacks/feedback`, { waitUntil: 'networkidle' });
            await expect(page.locator('a[href$="/create"]')).toHaveCount(0);
            await expect(page.locator('table tbody').getByRole('button', { name: /^(Hapus|Delete)$/i })).toHaveCount(0);

            await searchTable(page, feedbackTicket);
            await expect(page.locator('table tbody')).toContainText(feedbackTicket, { timeout: 15_000 });
            await page.locator('table tbody tr', { hasText: feedbackTicket }).first().locator('a').first().click();
            await page.waitForLoadState('networkidle');

            const followUpBtn = page.locator('.rse-lead-pipeline-btn').first();
            await expect(followUpBtn).toBeVisible();
            await followUpBtn.click();

            const followUpModal = page.locator('.rse-feedback-modal:visible, .fi-modal-window:visible').last();
            await expect(followUpModal).toBeVisible({ timeout: 10_000 });
            await followUpModal.locator('label', { hasText: /Diproses|In Progress/i }).first().click();
            await followUpModal
                .locator('textarea[id*="internal_note"]')
                .first()
                .fill('Sudah dikoordinasikan dengan unit terkait pada uji black-box human.');
            await followUpModal.getByRole('button', { name: /Simpan tindak lanjut|Save/i }).first().click();
            await expect(followUpModal).toBeHidden({ timeout: 15_000 });
            await expect(page.locator('body')).toContainText(/Diproses|In Progress/i);

            // Verifikasi 3 Kuesioner, Analitik, Dynamic Form Submissions, & Immutabilitas (tanpa Create/Delete bahkan untuk super_admin).
            await page.goto(`${cfg.cmsBaseUrl}/admin/questionnaires`, { waitUntil: 'networkidle' });
            await expect(page.locator('a[href$="/create"]')).toHaveCount(0);
            await expect(page.locator('table tbody').getByRole('button', { name: /^(Hapus|Delete)$/i })).toHaveCount(0);
            await expect(page.locator('table tbody tr').first()).toBeVisible();

            await page.goto(`${cfg.cmsBaseUrl}/admin/questionnaires/analytics`, { waitUntil: 'networkidle' });
            await expect(page.locator('main')).toBeVisible();

            await page.goto(`${cfg.cmsBaseUrl}/admin/dynamic-form-submissions`, { waitUntil: 'networkidle' });
            await expect(page.locator('a[href$="/create"]')).toHaveCount(0);
            await expect(page.locator('table tbody').getByRole('button', { name: /^(Hapus|Delete)$/i })).toHaveCount(0);
            await expect(page.locator('table tbody')).toContainText(state.dynamicForm.title, { timeout: 15_000 });

            await page.goto(`${cfg.cmsBaseUrl}/admin/system-monitor`, { waitUntil: 'networkidle' });
            await expect(page.locator('main')).toBeVisible();
        });

        await test.step('7. Mobile 390x844 Responsiveness (0 horizontal overflow pada WEB & CMS)', async () => {
            const mobileCtx = await browser.newContext({
                storageState: cfg.superAdminStatePath,
                viewport: { width: 390, height: 844 },
                ignoreHTTPSErrors: true,
            });
            const mPage = await mobileCtx.newPage();

            await mPage.goto(`${cfg.webBaseUrl}/`, { waitUntil: 'networkidle' });
            const closeBtn = mPage.locator('#thematicGreetingModal button.thematic-modal-close');
            if (await closeBtn.isVisible({ timeout: 2000 }).catch(() => false)) {
                await closeBtn.click();
            }
            const webOverflow = await mPage.evaluate(
                () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
            );
            expect(webOverflow, `WEB mobile overflow: ${webOverflow}px`).toBeLessThanOrEqual(2);

            await mPage.goto(`${cfg.cmsBaseUrl}/admin`, { waitUntil: 'networkidle' });
            const cmsOverflow = await mPage.evaluate(
                () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
            );
            expect(cmsOverflow, `CMS mobile overflow: ${cmsOverflow}px`).toBeLessThanOrEqual(2);

            await mobileCtx.close();
        });

        errors.assertZeroErrors('spec05');
    });
});
