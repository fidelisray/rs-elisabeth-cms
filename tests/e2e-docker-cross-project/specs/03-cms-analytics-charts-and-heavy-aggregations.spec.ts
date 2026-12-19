import { expect, test } from '@playwright/test';
import { getDockerCrossConfig, loadSentinels } from '../support/config';
import {
    attachCrossErrorTracker,
    ensureSuperAdminLoggedIn,
    measureGoto,
} from '../support/helpers';

const cfg = getDockerCrossConfig();

test.describe('03 - CMS Heavy Aggregations: 1000 Questionnaires Analytics, 800 Dynamic Form GIN Drill-Down & System Monitor', () => {
    test('renders Monthly Matrix (12 months x 3 units), Dual-Mode Category Chart, Dynamic Form JSONB GIN filter, and zero-PII System Monitor / Audit Logs', async ({
        page,
    }) => {
        const sentinels = loadSentinels();
        const errors = attachCrossErrorTracker(page, 'spec03-analytics-aggregations');

        await ensureSuperAdminLoggedIn(page);

        await test.step('1. Analisa Bulanan Kuesioner (1.000 respons + 36 baseline): 3 tab & perpindahan unit', async () => {
            const ms = await measureGoto(page, `${cfg.cmsBaseUrl}/admin/questionnaires/analytics`);
            console.log(`ANALYTICS_MATRIX_MS=${ms}`);
            await expect(page.locator('[data-rse-questionnaire-analytics]')).toBeVisible({ timeout: 20_000 });
            await expect(page.locator('[data-rse-analytics-tab="matrix"]')).toHaveAttribute('aria-selected', 'true');
            await expect(page.locator('[data-rse-matrix-unit="rawat-jalan"]')).toBeVisible();

            await page.locator('[data-rse-analytics-tab="demographics"]').click();
            await expect(page.locator('[data-rse-analytics-tab="demographics"]')).toHaveAttribute('aria-selected', 'true');

            await page.locator('[data-rse-analytics-tab="suggestions"]').click();
            await expect(page.locator('[data-rse-analytics-tab="suggestions"]')).toHaveAttribute('aria-selected', 'true');

            await page.locator('[data-rse-analytics-tab="matrix"]').click();
            await expect(page.locator('[data-rse-analytics-tab="matrix"]')).toHaveAttribute('aria-selected', 'true');
        });

        await test.step('2. Dual-Mode Category Chart pada /admin/questionnaires di atas 1.000 respons', async () => {
            await page.goto(`${cfg.cmsBaseUrl}/admin/questionnaires`, { waitUntil: 'networkidle' });
            const categoryChart = page.locator('[data-rse-category-chart]');
            await expect(categoryChart).toBeVisible();

            await categoryChart.locator('[data-rse-cat-mode-btn="period"]').click();
            await expect(categoryChart).toHaveAttribute('data-rse-cat-view-mode', 'period', { timeout: 15_000 });

            await categoryChart.locator('[data-rse-cat-period="month"]').click();
            await expect(categoryChart).toHaveAttribute('data-rse-cat-active-period', 'month', { timeout: 15_000 });

            await categoryChart.locator('[data-rse-cat-mode-btn="dimensions"]').click();
            await expect(categoryChart).toHaveAttribute('data-rse-cat-view-mode', 'dimensions', { timeout: 15_000 });
        });

        await test.step('3. Analitik Dynamic Form (800 submission & ~3.200 jawaban JSONB): uji filter indeks GIN', async () => {
            const formId = sentinels.sentinels.dynamic_form.id;
            const ms = await measureGoto(page, `${cfg.cmsBaseUrl}/admin/dynamic-forms/${formId}/analytics`);
            console.log(`DYNAMIC_FORM_ANALYTICS_MS=${ms}`);

            const fieldSelect = page.locator('#dfa-answer-field');
            await expect(fieldSelect).toBeVisible({ timeout: 20_000 });
            // Total respons ~800 tampil pada kartu KPI pertama.
            await expect(page.locator('.rse-dfa-kpi').first()).toContainText('800');

            // Filter berdasarkan unit_kunjungan -> nilai poli_jantung (uji GIN index dfsa_value_json_gin_idx).
            await fieldSelect.selectOption('unit_kunjungan');
            await page.waitForLoadState('networkidle');

            const valueSelect = page.locator('#dfa-answer-value');
            if (await valueSelect.isVisible()) {
                await valueSelect.selectOption('poli_jantung');
                await page.waitForLoadState('networkidle');
                await expect(page.locator('.rse-dfa-kpi').first()).toContainText('200');
            }
        });

        await test.step('4. System Monitor & Audit Logs: clean render & 0 PII canary', async () => {
            await page.goto(`${cfg.cmsBaseUrl}/admin/system-monitor`, { waitUntil: 'networkidle' });
            await expect(page.locator('main')).toBeVisible();
            await expect(page.locator('body')).not.toContainText(sentinels.sentinels.feedback.pii_canary);

            await page.goto(`${cfg.cmsBaseUrl}/admin/audit-logs`, { waitUntil: 'networkidle' });
            await expect(page.locator('table').first()).toBeVisible();
            await expect(page.locator('body')).not.toContainText(sentinels.sentinels.feedback.pii_canary);
        });

        errors.assertZeroErrors('spec03');
    });
});
