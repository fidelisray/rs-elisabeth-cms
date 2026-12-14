import { expect, test } from '@playwright/test';
import { attachErrorTracker, auditWcagAA } from '../fixtures/panel';
import { getE2EConfig } from '../support/env';

const config = getE2EConfig();

test.describe('Phase 2B: Module Executive PDF Reports & Dynamic Form Answer-Value Filtering', () => {
    test.describe('Super Admin', () => {
        test.use({ storageState: config.storageStatePaths.superAdmin });

        test('opens Executive PDF modal cleanly on Feedback & Questionnaires and enforces zero console errors', async ({ page }) => {
            test.skip(config.isExternalTarget, 'Phase 2B isolated fixture assertions only run in isolated E2E mode.');

            const errors = attachErrorTracker(page);

            // 1. Kritik & Saran: tombol Laporan PDF tampil di sebelah Ekspor Data dan membuka modal periode & tanda tangan.
            await page.goto('/admin/feedbacks/feedback', { waitUntil: 'networkidle' });
            const feedbackPdfBtn = page.getByRole('button', { name: /Laporan PDF|PDF Report/i }).first();
            await expect(feedbackPdfBtn).toBeVisible();
            await feedbackPdfBtn.click();

            const feedbackModal = page.locator('.fi-modal-window').last();
            await expect(feedbackModal).toBeVisible();
            await expect(feedbackModal).toContainText(/Periode Laporan|Report Period/i);
            await expect(feedbackModal).toContainText(/Komite Mutu|Quality Committee/i);
            await expect(feedbackModal).toContainText(/Log Audit|Audit Log/i);
            await page.keyboard.press('Escape');
            await expect(feedbackModal).toBeHidden();

            // 2. Kuesioner Kepuasan: tombol Laporan PDF tampil dan membuka modal dua mode PDF (Portrait & Landscape).
            await page.goto('/admin/questionnaires', { waitUntil: 'networkidle' });
            const questPdfBtn = page.getByRole('button', { name: /Laporan PDF|PDF Report/i }).first();
            await expect(questPdfBtn).toBeVisible();
            await questPdfBtn.click();

            const questModal = page.locator('.fi-modal-window').last();
            await expect(questModal).toBeVisible();
            await expect(questModal).toContainText(/Mode Laporan PDF|PDF Report Mode/i);
            await expect(questModal).toContainText(/Periode Laporan|Report Period/i);
            await expect(questModal).toContainText(/Komite Mutu|Quality Committee/i);
            await page.keyboard.press('Escape');
            await expect(questModal).toBeHidden();

            // 3. Halaman Analisa Bulanan (/admin/questionnaires/analytics): 3 tab, WCAG AA Light/Dark, & 390px mobile zero overflow.
            await page.goto('/admin/questionnaires/analytics', { waitUntil: 'networkidle' });
            await expect(page.locator('[data-rse-questionnaire-analytics]')).toBeVisible();
            await expect(page.locator('[data-rse-analytics-tab="matrix"]')).toHaveAttribute('aria-selected', 'true');
            await expect(page.locator('[data-rse-matrix-unit="rawat-jalan"]')).toBeVisible();

            // Uji perpindahan tab Demografi & Skor Likert serta Tinjauan Saran Pasien.
            await page.locator('[data-rse-analytics-tab="demographics"]').click();
            await expect(page.locator('[data-rse-analytics-tab="demographics"]')).toHaveAttribute('aria-selected', 'true');
            await page.locator('[data-rse-analytics-tab="suggestions"]').click();
            await expect(page.locator('[data-rse-analytics-tab="suggestions"]')).toHaveAttribute('aria-selected', 'true');
            await page.locator('[data-rse-analytics-tab="matrix"]').click();
            await expect(page.locator('[data-rse-analytics-tab="matrix"]')).toHaveAttribute('aria-selected', 'true');

            // WCAG AA Light & Dark Mode
            await auditWcagAA(page, 'Questionnaire Monthly Analytics Light');
            await page.evaluate(() => {
                localStorage.setItem('theme', 'dark');
            });
            await page.reload({ waitUntil: 'networkidle' });
            await expect
                .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
                .toBe(true);
            await auditWcagAA(page, 'Questionnaire Monthly Analytics Dark');

            // Reflow mobile 390x844 tanpa horizontal overflow di level halaman (tabel scroll internal di .rse-ma-scroll)
            await page.evaluate(() => {
                localStorage.setItem('theme', 'light');
            });
            await page.setViewportSize({ width: 390, height: 844 });
            await page.reload({ waitUntil: 'networkidle' });

            const analyticsOverflow = await page.evaluate(() => ({
                scrollWidth: document.documentElement.scrollWidth,
                innerWidth: window.innerWidth,
            }));
            expect(
                analyticsOverflow.scrollWidth,
                `Horizontal overflow on /admin/questionnaires/analytics at 390px (${analyticsOverflow.scrollWidth} > ${analyticsOverflow.innerWidth})`,
            ).toBeLessThanOrEqual(analyticsOverflow.innerWidth + 2);

            await page.setViewportSize({ width: 1280, height: 900 });

            errors.assertZeroErrors();
        });

        test('drills down Dynamic Form analytics by field answer value and passes WCAG AA (Light/Dark) + 390px mobile', async ({ page }) => {
            test.skip(config.isExternalTarget, 'Phase 2B Dynamic Form drill-down assertions require isolated E2E data.');

            const errors = attachErrorTracker(page);

            // 1. Buka Ringkasan & Analitik dari Survei Kepuasan E2E
            await page.goto('/admin/dynamic-forms/1/analytics', { waitUntil: 'networkidle' });

            const fieldSelect = page.locator('#dfa-answer-field');
            await expect(fieldSelect).toBeVisible();
            await expect(page.locator('.rse-dfa-kpi').first()).toContainText('2');

            // Pilih field rating_pelayanan -> operator gte -> nilai 4 -> hasil tersaring dari 2 ke 1
            await fieldSelect.selectOption('rating_pelayanan');
            const opSelect = page.locator('#dfa-answer-operator');
            await expect(opSelect).toBeVisible();
            await opSelect.selectOption('gte');

            const valInput = page.locator('#dfa-answer-value');
            await expect(valInput).toBeVisible();
            await valInput.fill('4');

            await expect(page.locator('.rse-dfa-segment-banner')).toBeVisible({ timeout: 10_000 });
            await expect(page.locator('.rse-dfa-kpi').first()).toContainText('1');

            // Audit WCAG AA Light Mode pada kondisi segmen drill-down aktif
            await auditWcagAA(page, 'Dynamic Form Analytics Drill-Down Light');

            // Audit WCAG AA Dark Mode (reload agar transisi 150ms selesai)
            await page.evaluate(() => {
                localStorage.setItem('theme', 'dark');
            });
            await page.reload({ waitUntil: 'networkidle' });
            await expect
                .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
                .toBe(true);
            await auditWcagAA(page, 'Dynamic Form Analytics Dark');

            // Kembalikan ke Light Mode lalu cek reflow mobile 390x844 tanpa horizontal overflow
            await page.evaluate(() => {
                localStorage.setItem('theme', 'light');
            });
            await page.setViewportSize({ width: 390, height: 844 });
            await page.reload({ waitUntil: 'networkidle' });

            const mobileOverflow = await page.evaluate(() => ({
                scrollWidth: document.documentElement.scrollWidth,
                innerWidth: window.innerWidth,
            }));
            expect(
                mobileOverflow.scrollWidth,
                `Horizontal overflow at 390px (${mobileOverflow.scrollWidth} > ${mobileOverflow.innerWidth})`,
            ).toBeLessThanOrEqual(mobileOverflow.innerWidth + 2);

            // 2. Pastikan halaman Respons Formulir Kustom tampil bersih bersama Filter Jawaban Pertanyaan
            await page.setViewportSize({ width: 1280, height: 900 });
            await page.goto('/admin/dynamic-form-submissions', { waitUntil: 'networkidle' });
            await expect(page.locator('tbody tr')).toHaveCount(2);

            errors.assertZeroErrors();
        });
    });

    test.describe('Marketing (Without Export Permissions)', () => {
        test.use({ storageState: config.storageStatePaths.marketing });

        test('hides Laporan PDF action on Feedback & Questionnaires without explicit Export permissions', async ({ page }) => {
            test.skip(config.isExternalTarget, 'Phase 2B RBAC assertions require isolated E2E users.');

            const errors = attachErrorTracker(page);

            await page.goto('/admin/feedbacks/feedback', { waitUntil: 'networkidle' });
            await expect(page.getByRole('button', { name: /Laporan PDF|PDF Report/i })).toHaveCount(0);

            await page.goto('/admin/questionnaires', { waitUntil: 'networkidle' });
            await expect(page.getByRole('button', { name: /Laporan PDF|PDF Report/i })).toHaveCount(0);

            errors.assertZeroErrors();
        });
    });
});
