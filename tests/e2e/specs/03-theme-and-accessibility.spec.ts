import { expect, test } from '@playwright/test';
import { attachErrorTracker, auditWcagAA } from '../fixtures/panel';
import { getE2EConfig } from '../support/env';

const config = getE2EConfig();

test.describe('Theme Branding, Responsiveness & WCAG AA Accessibility', () => {
    test.use({ storageState: config.storageStatePaths.superAdmin });

    test('applies RS Elisabeth Medical Navy tokens, brand lockup, favicon, and supports dark mode without overflow', async ({ page }) => {
        const errors = attachErrorTracker(page);

        await page.goto('/admin', { waitUntil: 'networkidle' });

        // 1. Verifikasi stylesheet brand token & nilai warna Medical Navy (#095988).
        await expect(page.locator('style[data-rse-brand-tokens]')).toHaveCount(1);

        const lightTokens = await page.evaluate(() => {
            const rootStyle = getComputedStyle(document.documentElement);
            return {
                brand600: rootStyle.getPropertyValue('--rse-brand-600').trim().toLowerCase(),
                brandAccent: rootStyle.getPropertyValue('--rse-brand-accent').trim().toLowerCase(),
                secondary500: rootStyle.getPropertyValue('--rse-secondary-500').trim().toLowerCase(),
                scrollWidth: document.documentElement.scrollWidth,
                innerWidth: window.innerWidth,
            };
        });

        expect(lightTokens.brand600).toBe('#095988');
        expect(lightTokens.brandAccent).toBe('#095988');
        expect(lightTokens.secondary500).toBe('#159e74');
        expect(
            lightTokens.scrollWidth,
            `Horizontal overflow detected (${lightTokens.scrollWidth} > ${lightTokens.innerWidth})`,
        ).toBeLessThanOrEqual(lightTokens.innerWidth + 2);

        // 2. Verifikasi brand lockup (visible pada Desktop sidebar maupun Tablet topbar) & favicon.
        await expect(page.locator('.rse-brand-lockup:visible').first()).toBeVisible();
        const faviconHref = await page.locator('link[rel*="icon"]').first().getAttribute('href');
        expect(faviconHref ?? '').toContain('web-icon.webp');

        // 3. Verifikasi kalibrasi token Dark Mode (.dark).
        const darkAccent = await page.evaluate(() => {
            document.documentElement.classList.add('dark');
            const accent = getComputedStyle(document.documentElement)
                .getPropertyValue('--rse-brand-accent')
                .trim()
                .toLowerCase();
            document.documentElement.classList.remove('dark');
            return accent;
        });

        expect(darkAccent).toBe('#1997e6');

        // 4. Audit WCAG 2.0/2.1 AA pada halaman Dashboard (Light Mode & Dark Mode) + mobile reflow.
        await auditWcagAA(page, 'Admin Dashboard Light (/admin)');

        await page.evaluate(() => {
            localStorage.setItem('theme', 'dark');
        });
        await page.reload({ waitUntil: 'networkidle' });
        await expect
            .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
            .toBe(true);
        await auditWcagAA(page, 'Admin Dashboard Dark (/admin)');

        await page.evaluate(() => {
            localStorage.setItem('theme', 'light');
        });
        await page.reload({ waitUntil: 'networkidle' });
        await expect
            .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
            .toBe(false);

        // Uji klik dan keyboard pada seluruh elemen interaktif Dashboard (R-32, R-35) + mobile 390px tanpa horizontal overflow (R-03).
        const stripCells = page.locator('[data-rse-dashboard-kpi-strip] a[data-rse-kpi-card]');
        const stripCount = await stripCells.count();
        expect(stripCount).toBeGreaterThanOrEqual(3);
        for (let i = 0; i < stripCount; i++) {
            const href = await stripCells.nth(i).getAttribute('href');
            expect(href ?? '').toContain('/admin/');
        }

        for (const tabKey of ['content', 'feedback', 'questionnaires', 'dynamic_forms', 'crm_leads']) {
            const tab = page.locator(`[data-rse-pv-tab="${tabKey}"]`);
            if ((await tab.count()) > 0) {
                await tab.click();
                await expect(tab).toHaveAttribute('aria-selected', 'true');
                await expect(page.locator(`[data-rse-pv-panel="${tabKey}"]`)).toBeVisible();
            }
        }

        const contentTab = page.locator('[data-rse-pv-tab="content"]');
        if ((await contentTab.count()) > 0) {
            await contentTab.click();
            await expect(contentTab).toHaveAttribute('aria-selected', 'true');
            await contentTab.focus();
            await page.keyboard.press('ArrowRight');
            await expect(page.locator('[data-rse-pv-tab="feedback"]')).toHaveAttribute('aria-selected', 'true');
            await page.keyboard.press('End');
            const lastTab = page.locator('[data-rse-pv-tab]').last();
            await expect(lastTab).toHaveAttribute('aria-selected', 'true');
            await page.keyboard.press('Home');
            await expect(contentTab).toHaveAttribute('aria-selected', 'true');
        }

        const questionnairesTab = page.locator('[data-rse-pv-tab="questionnaires"]');
        if ((await questionnairesTab.count()) > 0) {
            await questionnairesTab.click();
            const rawatJalanBtn = page.locator('[data-rse-pv-panel="questionnaires"] button.rse-ws-unit-btn', {
                hasText: /Rawat Jalan/i,
            }).first();
            if ((await rawatJalanBtn.count()) > 0) {
                await rawatJalanBtn.click();
                await expect(rawatJalanBtn).toHaveAttribute('aria-pressed', 'true');
            }
        }

        // Uji klik kontrol interaktif grafik kepuasan pasien di Dasbor (R-35).
        const dashboardChart = page.locator('[data-rse-satisfaction-chart="dashboard"]');
        if ((await dashboardChart.count()) > 0) {
            await expect(dashboardChart).toBeVisible();
            for (const periodKey of ['week', 'month', 'year', 'day']) {
                const btn = dashboardChart.locator(`[data-rse-chart-period="${periodKey}"]`);
                await btn.click();
                await expect(btn).toHaveAttribute('aria-pressed', 'true');
            }
            await dashboardChart.locator('[data-rse-chart-refresh]').click();
        }

        const originalViewport = page.viewportSize();
        await page.setViewportSize({ width: 390, height: 844 });
        const mobileMetrics = await page.evaluate(() => ({
            scrollWidth: document.documentElement.scrollWidth,
            innerWidth: window.innerWidth,
        }));
        expect(
            mobileMetrics.scrollWidth,
            `Mobile horizontal overflow (${mobileMetrics.scrollWidth} > ${mobileMetrics.innerWidth})`,
        ).toBeLessThanOrEqual(mobileMetrics.innerWidth + 2);
        if (originalViewport) {
            await page.setViewportSize(originalViewport);
        }

        const systemStripLink = page.locator('[data-rse-kpi-card="system_health"]');
        if ((await systemStripLink.count()) > 0) {
            await systemStripLink.click();
            await page.waitForLoadState('networkidle');
            await expect(page.locator('[data-rse-system-monitor]')).toBeVisible();
        }

        errors.assertZeroErrors();
    });

    test('renders live Patient Satisfaction Analytics chart on Questionnaires page with WCAG AA Light and Dark compliance', async ({ page }) => {
        const errors = attachErrorTracker(page);

        await page.goto('/admin/questionnaires', { waitUntil: 'networkidle' });
        const resourceChart = page.locator('[data-rse-satisfaction-chart="resource"]');
        await expect(resourceChart).toBeVisible();
        await expect(resourceChart.locator('canvas')).toBeVisible();

        await resourceChart.locator('[data-rse-chart-unit="rawat-jalan"]').click();
        await expect(resourceChart.locator('[data-rse-chart-unit="rawat-jalan"]')).toHaveAttribute('aria-pressed', 'true');
        await resourceChart.locator('[data-rse-chart-period="month"]').click();
        await expect(resourceChart.locator('[data-rse-chart-period="month"]')).toHaveAttribute('aria-pressed', 'true');
        await resourceChart.locator('[data-rse-chart-refresh]').click();
        await auditWcagAA(page, 'Questionnaires Analytics Light (/admin/questionnaires)');

        await page.evaluate(() => {
            localStorage.setItem('theme', 'dark');
        });
        await page.reload({ waitUntil: 'networkidle' });
        await expect
            .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
            .toBe(true);
        await auditWcagAA(page, 'Questionnaires Analytics Dark (/admin/questionnaires)');

        await page.evaluate(() => {
            localStorage.setItem('theme', 'light');
        });

        errors.assertZeroErrors();
    });

    test('passes WCAG AA accessibility audit on News table page', async ({ page }) => {
        const errors = attachErrorTracker(page);

        await page.goto('/admin/news', { waitUntil: 'networkidle' });
        await expect(page.locator('main')).toBeVisible();

        await auditWcagAA(page, 'News Resource List (/admin/news)');

        errors.assertZeroErrors();
    });

    test('passes WCAG AA accessibility audit on System Monitor and Audit Logs pages', async ({ page }) => {
        const errors = attachErrorTracker(page);

        await page.goto('/admin/system-monitor', { waitUntil: 'networkidle' });
        await expect(page.locator('[data-rse-system-monitor]')).toBeVisible();
        await auditWcagAA(page, 'System & Integrations Monitor (/admin/system-monitor)');

        await page.goto('/admin/audit-logs', { waitUntil: 'networkidle' });
        await expect(page.locator('[data-rse-audit-logs]')).toBeVisible();
        await auditWcagAA(page, 'Audit Logs Viewer (/admin/audit-logs)');

        errors.assertZeroErrors();
    });
});
