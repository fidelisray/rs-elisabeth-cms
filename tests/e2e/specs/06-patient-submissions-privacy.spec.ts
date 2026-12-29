import { expect, test } from '@playwright/test';
import { attachErrorTracker, auditWcagAA } from '../fixtures/panel';
import { getE2EConfig } from '../support/env';

const config = getE2EConfig();

const PII_SENTINELS = {
    ticket: 'FB-20261127-E2E001',
    reporter: 'E2E-PII-REPORTER-SECRET',
    patient: 'E2E-PII-PATIENT-SECRET',
    phone: '089998887776',
};

test.describe('Patient Submissions Privacy & Strict Super Admin Follow-Up', () => {
    test.describe('Super Admin', () => {
        test.use({ storageState: config.storageStatePaths.superAdmin });

        test('Dashboard hides patient PII while Feedback detail allows super_admin follow-up', async ({ page }) => {
            test.skip(
                config.isExternalTarget,
                'PII sentinel & follow-up mutation assertions only run in isolated E2E mode.',
            );

            const errors = attachErrorTracker(page);

            // 1. Dashboard (/admin) merender KPI strip & Tabbed Patient Voice dan TIDAK BOLEH menampilkan PII pasien.
            await page.goto('/admin', { waitUntil: 'networkidle' });
            await expect(page.locator('[data-rse-dashboard-kpi-strip]')).toBeVisible();
            await expect(page.locator('[data-rse-patient-voice-workspace]')).toBeVisible();

            // Uji perpindahan 4 tab Area Kerja adaptif secara interaktif tanpa error.
            for (const tabKey of ['content', 'feedback', 'questionnaires', 'dynamic_forms']) {
                const tabButton = page.locator(`[data-rse-pv-tab="${tabKey}"]`);
                await expect(tabButton).toBeVisible();
                await tabButton.click();
                await expect(tabButton).toHaveAttribute('aria-selected', 'true');
            }

            const dashboardBody = await page.locator('main').innerText();
            expect(dashboardBody).not.toContain(PII_SENTINELS.reporter);
            expect(dashboardBody).not.toContain(PII_SENTINELS.patient);
            expect(dashboardBody).not.toContain(PII_SENTINELS.phone);

            // 2. Buka daftar Feedback -> pastikan aksi Ekspor Data tampil & modal ekspor terbuka bersih, lalu klik detail tiket sentinel.
            await page.goto('/admin/feedbacks/feedback', { waitUntil: 'networkidle' });
            const feedbackExportButton = page.getByRole('button', { name: /Ekspor Data|Export Data/i }).first();
            await expect(feedbackExportButton).toBeVisible();
            await feedbackExportButton.click();

            const exportModal = page.locator('.fi-modal-window:visible').last();
            await expect(exportModal).toBeVisible();
            await expect(exportModal).toContainText(/Mode Anonim|Anonymized Mode/i);
            await page.keyboard.press('Escape');
            await expect(exportModal).toBeHidden();

            const row = page.locator('tbody tr').filter({ hasText: PII_SENTINELS.ticket }).first();
            await expect(row).toBeVisible();

            const viewLink = row.locator('a[href*="/admin/feedbacks/feedback/"]').first();
            await viewLink.click();
            await page.waitForLoadState('networkidle');

            await expect(page.locator('main')).toContainText(PII_SENTINELS.reporter);
            await expect(page.locator('main')).toContainText(PII_SENTINELS.patient);
            await expect(page.locator('main')).toContainText('Website');
            await expect(page.locator('main')).not.toContainText('web_public');

            // 3. Super Admin memiliki tombol Tindak lanjut / Follow Up dengan copywriting non-teknis ringkas.
            const followUpButton = page.getByRole('button', { name: /Tindak lanjut|Follow Up/i }).first();
            await expect(followUpButton).toBeVisible();
            await followUpButton.click();

            const modal = page.locator('.rse-feedback-modal').last();
            await expect(modal).toBeVisible();
            await expect(modal.locator('[data-rse-feedback-note-counter]')).toBeVisible();
            await expect(modal).toContainText(/Otomatis \d+ jam sejak tiket masuk \(dapat diubah manual\)\.|Automatic \d+ hours from submission \(can be adjusted manually\)\./);
            await expect(modal).toContainText(/Opsional untuk perubahan status Baru atau Diproses\.|Optional for New or In Progress status changes\./);
            await expect(modal).not.toContainText(/Hanya terlihat oleh Super Admin|Visible only to Super Admin/i);

            await modal.locator('label', { hasText: /Selesai|Resolved/i }).click();
            await expect(modal).toContainText(/Wajib diisi sebagai ringkasan atau catatan penyelesaian\.|Required as a resolution summary or note\./);
            await expect(modal).not.toContainText(/minimal 3 karakter|at least 3 characters/i);

            await modal.locator('label', { hasText: /Diproses|In Progress/i }).click();
            await modal.locator('textarea').first().fill('E2E-SECRET-INTERNAL-NOTE-ONLY-SUPER-ADMIN');
            await modal.locator('button[type="submit"]').first().click();

            await expect(modal).toBeHidden({ timeout: 15_000 });
            await expect(page.locator('[data-rse-feedback-status]')).toContainText(/Diproses|In Progress/i, { timeout: 10_000 });
            await expect(page.locator('[data-rse-feedback-stepper]')).toBeVisible();
            await expect(page.locator('[data-rse-feedback-timeline]')).toBeVisible();
            await expect(page.locator('[data-rse-feedback-timeline]')).toContainText('E2E-SECRET-INTERNAL-NOTE-ONLY-SUPER-ADMIN');

            // 4. Super Admin juga melihat aksi Ekspor Data pada Kuesioner Kepuasan.
            await page.goto('/admin/questionnaires', { waitUntil: 'networkidle' });
            await expect(page.getByRole('button', { name: /Ekspor Data|Export Data/i }).first()).toBeVisible();

            errors.assertZeroErrors();
        });

        test('renders all 4 Suara Pasien detail views with WCAG AA Dark/Light and zero horizontal overflow across 1440px, 1024px, and 390px', async ({ page }) => {
            test.skip(
                config.isExternalTarget,
                'Seeded Suara Pasien detail fixtures only exist in isolated E2E mode.',
            );

            const errors = attachErrorTracker(page);

            const detailPages = [
                {
                    name: 'Feedback Detail',
                    url: '/admin/feedbacks/feedback/1',
                    headerSelector: '[data-rse-feedback-header]',
                    requiredSelectors: ['[data-rse-feedback-stepper]', '[data-rse-feedback-timeline]'],
                },
                {
                    name: 'Questionnaire Detail',
                    url: '/admin/questionnaires/1',
                    headerSelector: '[data-rse-questionnaire-header]',
                    requiredSelectors: ['[data-rse-questionnaire-summary]', '[data-rse-questionnaire-answers]'],
                },
                {
                    name: 'Dynamic Form Submission Detail',
                    url: '/admin/dynamic-form-submissions/1',
                    headerSelector: '[data-rse-submission-header]',
                    requiredSelectors: ['[data-rse-submission-summary]', '[data-rse-submission-metadata]'],
                },
                {
                    name: 'Dynamic Form Definition Detail',
                    url: '/admin/dynamic-forms/1',
                    headerSelector: '[data-rse-dynamic-form-header]',
                    requiredSelectors: ['[data-rse-dynamic-form-structure]', '[data-rse-dynamic-form-availability]'],
                },
            ];

            for (const target of detailPages) {
                await page.setViewportSize({ width: 1440, height: 900 });
                await page.goto(target.url, { waitUntil: 'networkidle' });
                await page.evaluate(() => {
                    localStorage.setItem('filament:theme:mode', 'dark');
                });
                await page.reload({ waitUntil: 'networkidle' });
                await expect
                    .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
                    .toBe(true);

                await expect(page.locator('h1')).toHaveCount(1);
                await expect(page.locator(target.headerSelector)).toBeVisible();
                for (const selector of target.requiredSelectors) {
                    await expect(page.locator(selector)).toBeVisible();
                }

                await auditWcagAA(page, `${target.name} Dark (${target.url})`);

                await page.evaluate(() => {
                    localStorage.setItem('filament:theme:mode', 'light');
                });
                await page.reload({ waitUntil: 'networkidle' });
                await expect
                    .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
                    .toBe(false);

                await auditWcagAA(page, `${target.name} Light (${target.url})`);

                for (const width of [1024, 390]) {
                    await page.setViewportSize({ width, height: 844 });
                    await page.waitForTimeout(150);
                    const overflow = await page.evaluate(() => ({
                        scrollWidth: document.documentElement.scrollWidth,
                        innerWidth: window.innerWidth,
                    }));
                    expect(
                        overflow.scrollWidth,
                        `Horizontal overflow on ${target.url} at ${width}px (${overflow.scrollWidth} > ${overflow.innerWidth})`,
                    ).toBeLessThanOrEqual(overflow.innerWidth + 2);
                }
            }

            errors.assertZeroErrors();
        });
    });

    test.describe('Marketing (Read-Only Feedback Policy)', () => {
        test.use({ storageState: config.storageStatePaths.marketing });

        test('can read Feedback detail but CANNOT see Follow-Up or Export actions without explicit permissions', async ({ page }) => {
            test.skip(
                config.isExternalTarget,
                'Seeded Feedback sentinel only exists in isolated E2E mode.',
            );

            const errors = attachErrorTracker(page);

            // Marketing tanpa View:SystemMonitor tidak boleh melihat kartu SIMRS & Antrean Sistem pada Dashboard,
            // tetapi melihat grafik kepuasan pasien karena memiliki izin ViewAny:QuestionnaireResponse.
            await page.goto('/admin', { waitUntil: 'networkidle' });
            await expect(page.locator('[data-rse-dashboard-kpi-strip]')).toBeVisible();
            await expect(page.locator('[data-rse-kpi-card="system_health"]')).toHaveCount(0);
            await expect(page.locator('[data-rse-satisfaction-chart="dashboard"]')).toBeVisible();

            await page.goto('/admin/feedbacks/feedback', { waitUntil: 'networkidle' });
            await expect(page.getByRole('button', { name: /Ekspor Data|Export Data/i })).toHaveCount(0);

            const row = page.locator('tbody tr').filter({ hasText: PII_SENTINELS.ticket }).first();
            await expect(row).toBeVisible();

            const viewLink = row.locator('a[href*="/admin/feedbacks/feedback/"]').first();
            await viewLink.click();
            await page.waitForLoadState('networkidle');

            await expect(page.locator('main')).toContainText(PII_SENTINELS.ticket);
            await expect(page.locator('[data-rse-feedback-timeline]')).toBeVisible();
            await expect(page.locator('main')).not.toContainText('E2E-SECRET-INTERNAL-NOTE-ONLY-SUPER-ADMIN');
            await expect(page.getByRole('button', { name: /Tindak lanjut|Follow Up/i })).toHaveCount(0);

            // Tanpa Export:QuestionnaireResponse, tombol Ekspor Data juga tersembunyi di Kuesioner Kepuasan.
            await page.goto('/admin/questionnaires', { waitUntil: 'networkidle' });
            await expect(page.getByRole('button', { name: /Ekspor Data|Export Data/i })).toHaveCount(0);

            errors.assertZeroErrors();
        });
    });
});
