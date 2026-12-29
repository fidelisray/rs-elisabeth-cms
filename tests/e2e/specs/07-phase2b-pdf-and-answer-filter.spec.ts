import { expect, test } from '@playwright/test';
import { attachErrorTracker, auditWcagAA } from '../fixtures/panel';
import { getE2EConfig } from '../support/env';

const config = getE2EConfig();

test.describe('Phase 2B: Module Executive PDF Reports & Dynamic Form Answer-Value Filtering', () => {
    test.describe('Super Admin', () => {
        test.use({ storageState: config.storageStatePaths.superAdmin });

        test('opens Executive PDF modal cleanly on Feedback & Questionnaires and enforces zero console errors', async ({ page }) => {
            test.skip(config.isExternalTarget, 'Phase 2B isolated fixture assertions only run in isolated E2E mode.');
            test.setTimeout(90_000);

            const errors = attachErrorTracker(page);

            // 1. Kritik & Saran: tombol Laporan PDF tampil di sebelah Ekspor Data dan membuka modal periode & tanda tangan.
            await page.goto('/admin/feedbacks/feedback', { waitUntil: 'networkidle' });
            const feedbackPdfBtn = page.getByRole('button', { name: /Laporan PDF|PDF Report/i }).first();
            await expect(feedbackPdfBtn).toBeVisible();
            await feedbackPdfBtn.click();

            const feedbackModal = page.locator('.fi-modal-window:visible').last();
            await expect(feedbackModal).toBeVisible();
            await expect(feedbackModal).toContainText(/Periode Laporan|Report Period/i);
            await expect(feedbackModal).toContainText(/Komite Mutu|Quality Committee/i);
            await expect(feedbackModal).toContainText(/Log Audit|Audit Log/i);
            await page.keyboard.press('Escape');
            await expect(feedbackModal).toBeHidden();

            // 2. Kuesioner Kepuasan: tombol permanen QR Code Survei dan tombol Laporan PDF tampil meski data sudah terisi.
            await page.goto('/admin/questionnaires', { waitUntil: 'networkidle' });

            const headerQrBtn = page.locator('[data-rse-header-qr-trigger="1"]').first();
            await expect(headerQrBtn).toBeVisible();
            await headerQrBtn.click();

            const qrModal = page.locator('[data-rse-survey-qr-modal]');
            await expect(qrModal).toBeVisible();
            await qrModal.locator('[data-rse-qr-unit="igd"]').click();
            await expect(qrModal.locator('[data-rse-qr-unit="igd"]')).toHaveAttribute('aria-pressed', 'true');
            await qrModal.locator('[data-rse-qr-unit="rawat-inap"]').click();
            await expect(qrModal.locator('[data-rse-qr-unit="rawat-inap"]')).toHaveAttribute('aria-pressed', 'true');
            await page.keyboard.press('Escape');
            await expect(qrModal).toBeHidden();

            const questPdfBtn = page.getByRole('button', { name: /Laporan PDF|PDF Report/i }).first();
            await expect(questPdfBtn).toBeVisible();
            await questPdfBtn.click();

            const questModal = page.locator('.fi-modal-window:visible').last();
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
            await page.evaluate(() => {
                localStorage.setItem('filament:theme:mode', 'light');
            });
            await page.reload({ waitUntil: 'networkidle' });
            await auditWcagAA(page, 'Questionnaire Monthly Analytics Light');
            await page.evaluate(() => {
                localStorage.setItem('filament:theme:mode', 'dark');
            });
            await page.reload({ waitUntil: 'networkidle' });
            await expect
                .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
                .toBe(true);
            await auditWcagAA(page, 'Questionnaire Monthly Analytics Dark');

            // Reflow mobile 390x844 tanpa horizontal overflow di level halaman (tabel scroll internal di .rse-ma-scroll)
            await page.evaluate(() => {
                localStorage.setItem('filament:theme:mode', 'light');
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

        test('renders Dual-Mode Category Chart (Per Dimensi & Per Periode) with WCAG AA Light/Dark and zero mobile 390px overflow', async ({ page }) => {
            test.skip(config.isExternalTarget, 'Dual-Mode Category Chart assertions require isolated E2E fixture data.');

            const errors = attachErrorTracker(page);

            await page.goto('/admin/questionnaires', { waitUntil: 'networkidle' });

            const trendChart = page.locator('[data-rse-satisfaction-chart="resource"]');
            const categoryChart = page.locator('[data-rse-category-chart]');
            await expect(trendChart).toBeVisible();
            await expect(categoryChart).toBeVisible();

            const trendBox = await trendChart.boundingBox();
            const categoryBox = await categoryChart.boundingBox();
            expect(trendBox).not.toBeNull();
            expect(categoryBox).not.toBeNull();
            expect((categoryBox?.y ?? 0) > (trendBox?.y ?? 0)).toBe(true);

            // Pada default Per Dimensi + Harian: bar parameter & banner Cakupan Data langsung tampil, preset Hari ini berfungsi.
            await expect(categoryChart.locator('[data-rse-cat-subfilter]')).toBeVisible();
            const scopeBanner = categoryChart.locator('[data-rse-cat-scope-banner]');
            await expect(scopeBanner).toBeVisible();
            await expect(scopeBanner).toContainText(/Cakupan Data|Data Scope/i);

            const todayPresetBtn = categoryChart.locator('[data-rse-cat-day-preset="today"]');
            await expect(todayPresetBtn).toBeVisible();
            await todayPresetBtn.click();
            await expect(todayPresetBtn).toHaveAttribute('aria-pressed', 'true', { timeout: 10_000 });
            await expect(scopeBanner).toContainText(/1 hari, Hari ini|1 day, Today/i);

            // Ubah filter di grafik atas -> grafik kategori otomatis tersinkron.
            await trendChart.locator('[data-rse-chart-period="month"]').click();
            await expect(categoryChart).toHaveAttribute('data-rse-cat-active-period', 'month', { timeout: 10_000 });
            await trendChart.locator('[data-rse-chart-unit="rawat-jalan"]').click();
            await expect(categoryChart).toHaveAttribute('data-rse-cat-active-unit', 'rawat-jalan', { timeout: 10_000 });

            // Kontrol mandiri di grafik kategori: kembalikan ke Semua Layanan + ubah urutan ke Skor Terendah.
            await categoryChart.locator('[data-rse-cat-unit="all"]').click();
            await expect(categoryChart).toHaveAttribute('data-rse-cat-active-unit', 'all', { timeout: 10_000 });
            await categoryChart.locator('[data-rse-cat-sort="lowest_first"]').click();
            await expect(categoryChart).toHaveAttribute('data-rse-cat-active-sort', 'lowest_first', { timeout: 10_000 });

            // Uji Mode Ganda: beralih ke Per Periode -> sub-filter Minggu & dropdown Dimensi tampil rapi.
            await categoryChart.locator('[data-rse-cat-mode-btn="period"]').click();
            await expect(categoryChart).toHaveAttribute('data-rse-cat-view-mode', 'period', { timeout: 10_000 });
            await categoryChart.locator('[data-rse-cat-period="week"]').click();
            await expect(categoryChart).toHaveAttribute('data-rse-cat-active-period', 'week', { timeout: 10_000 });
            await expect(categoryChart.locator('[data-rse-cat-subfilter]')).toBeVisible();
            await expect(categoryChart.locator('[data-rse-cat-dimension-select]')).toBeVisible();

            // Audit WCAG AA Dark Mode (default tema panel) pada Mode Per Periode & Per Dimensi.
            await auditWcagAA(page, 'Questionnaires Category Chart Period Dark');
            await categoryChart.locator('[data-rse-cat-mode-btn="dimensions"]').click();
            await expect(categoryChart).toHaveAttribute('data-rse-cat-view-mode', 'dimensions', { timeout: 10_000 });
            await auditWcagAA(page, 'Questionnaires Category Chart Dimensions Dark');

            // Beralih ke Light Mode dan audit WCAG AA untuk kedua mode (Per Dimensi & Per Periode).
            await page.evaluate(() => {
                localStorage.setItem('filament:theme:mode', 'light');
            });
            await page.reload({ waitUntil: 'networkidle' });
            await expect
                .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
                .toBe(false);
            await auditWcagAA(page, 'Questionnaires Category Chart Dimensions Light');

            const lightCatChart = page.locator('[data-rse-category-chart]');
            await lightCatChart.locator('[data-rse-cat-mode-btn="period"]').click();
            await expect(lightCatChart).toHaveAttribute('data-rse-cat-view-mode', 'period', { timeout: 10_000 });
            await lightCatChart.locator('[data-rse-cat-period="week"]').click();
            await expect(lightCatChart).toHaveAttribute('data-rse-cat-active-period', 'week', { timeout: 10_000 });
            await auditWcagAA(page, 'Questionnaires Category Chart Period Light');

            // Audit 0 horizontal overflow di mobile 390x844 pada kedua mode (Per Dimensi & Per Periode).
            await page.setViewportSize({ width: 390, height: 844 });
            await page.reload({ waitUntil: 'networkidle' });

            const listMobileOverflow = await page.evaluate(() => ({
                scrollWidth: document.documentElement.scrollWidth,
                innerWidth: window.innerWidth,
            }));
            expect(
                listMobileOverflow.scrollWidth,
                `Horizontal overflow on /admin/questionnaires (Per Dimensi) at 390px (${listMobileOverflow.scrollWidth} > ${listMobileOverflow.innerWidth})`,
            ).toBeLessThanOrEqual(listMobileOverflow.innerWidth + 2);

            const mobileCatChart = page.locator('[data-rse-category-chart]');
            await mobileCatChart.locator('[data-rse-cat-mode-btn="period"]').click();
            await expect(mobileCatChart).toHaveAttribute('data-rse-cat-view-mode', 'period', { timeout: 10_000 });
            await mobileCatChart.locator('[data-rse-cat-period="week"]').click();
            await expect(mobileCatChart).toHaveAttribute('data-rse-cat-active-period', 'week', { timeout: 10_000 });

            const periodMobileOverflow = await page.evaluate(() => ({
                scrollWidth: document.documentElement.scrollWidth,
                innerWidth: window.innerWidth,
            }));
            expect(
                periodMobileOverflow.scrollWidth,
                `Horizontal overflow on /admin/questionnaires (Per Periode) at 390px (${periodMobileOverflow.scrollWidth} > ${periodMobileOverflow.innerWidth})`,
            ).toBeLessThanOrEqual(periodMobileOverflow.innerWidth + 2);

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
                localStorage.setItem('filament:theme:mode', 'dark');
            });
            await page.reload({ waitUntil: 'networkidle' });
            await expect
                .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
                .toBe(true);
            await auditWcagAA(page, 'Dynamic Form Analytics Dark');

            // Kembalikan ke Light Mode lalu cek reflow mobile 390x844 tanpa horizontal overflow
            await page.evaluate(() => {
                localStorage.setItem('filament:theme:mode', 'light');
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
