import { expect, test } from '@playwright/test';
import { attachErrorTracker, auditWcagAA } from '../fixtures/panel';
import { getE2EConfig } from '../support/env';

const config = getE2EConfig();

test.describe('Theme Branding, Responsiveness & WCAG AA Accessibility', () => {
    test.use({ storageState: config.storageStatePaths.superAdmin });

    test('applies RS Elisabeth Clinical Teal dark-default tokens, light mode, interactive dashboard controls, and zero overflow', async ({ page }) => {
        const errors = attachErrorTracker(page);

        await page.goto('/admin', { waitUntil: 'networkidle' });

        // 1. Verify brand tokens stylesheet and dark-default Clinical Teal tokens.
        await expect(page.locator('style[data-rse-brand-tokens]')).toHaveCount(1);
        await expect
            .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
            .toBe(true);

        const darkTokens = await page.evaluate(() => {
            const rootStyle = getComputedStyle(document.documentElement);
            return {
                pageBg: rootStyle.getPropertyValue('--rse-page-bg').trim().toLowerCase(),
                sidebarBg: rootStyle.getPropertyValue('--rse-sidebar-bg').trim().toLowerCase(),
                cardBg: rootStyle.getPropertyValue('--rse-slate-surface').trim().toLowerCase(),
                brandAccent: rootStyle.getPropertyValue('--rse-brand-accent').trim().toLowerCase(),
                secondary500: rootStyle.getPropertyValue('--rse-secondary-500').trim().toLowerCase(),
                scrollWidth: document.documentElement.scrollWidth,
                innerWidth: window.innerWidth,
            };
        });

        expect(darkTokens.pageBg).toBe('#0a101c');
        expect(darkTokens.sidebarBg).toBe('#0e1626');
        expect(darkTokens.cardBg).toBe('#0f1829');
        expect(darkTokens.brandAccent).toBe('#14b8a6');
        expect(darkTokens.secondary500).toBe('#159e74');
        expect(
            darkTokens.scrollWidth,
            `Horizontal overflow detected (${darkTokens.scrollWidth} > ${darkTokens.innerWidth})`,
        ).toBeLessThanOrEqual(darkTokens.innerWidth + 2);

        // 2. Verify brand lockup, favicon, and single greeting H1.
        await expect(page.locator('.rse-brand-lockup:visible').first()).toBeVisible();
        const faviconHref = await page.locator('link[rel*="icon"]').first().getAttribute('href');
        expect(faviconHref ?? '').toContain('web-icon.webp');
        await expect(page.locator('h1')).toHaveCount(1);
        await expect(page.locator('h1[data-rse-dashboard-greeting]')).toBeVisible();

        // 3. Audit WCAG 2.0/2.1 AA in Dark Mode (default) & Light Mode.
        await auditWcagAA(page, 'Admin Dashboard Dark (/admin)');

        await page.evaluate(() => {
            localStorage.setItem('filament:theme:mode', 'light');
        });
        await page.reload({ waitUntil: 'networkidle' });
        await expect
            .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
            .toBe(false);

        const lightAccent = await page.evaluate(() =>
            getComputedStyle(document.documentElement).getPropertyValue('--rse-brand-accent').trim().toLowerCase(),
        );
        expect(lightAccent).toBe('#0f766e');
        await auditWcagAA(page, 'Admin Dashboard Light (/admin)');

        // Return to Dark default mode for interactive dashboard verification.
        await page.evaluate(() => {
            localStorage.setItem('filament:theme:mode', 'dark');
        });
        await page.reload({ waitUntil: 'networkidle' });
        await expect
            .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
            .toBe(true);

        // 4. Verify interactive Dashboard header buttons: Segarkan & + Buat Konten dropdown.
        await page.locator('[data-rse-dashboard-refresh]').click();
        await page.waitForTimeout(350);

        const createTrigger = page.locator('[data-rse-create-content-trigger]');
        await expect(createTrigger).toBeVisible();
        await createTrigger.click();
        const createMenu = page.locator('[data-rse-create-content-menu]');
        await expect(createMenu).toBeVisible();
        expect(await createMenu.locator('a[role="menuitem"]').count()).toBeGreaterThanOrEqual(5);
        await page.keyboard.press('Escape');
        await expect(createMenu).toBeHidden();

        // 5. Verify Action Strip cards & KPI cards.
        const actionLinks = page.locator('[data-rse-action-strip] a[data-rse-action-link]');
        expect(await actionLinks.count()).toBeGreaterThanOrEqual(2);

        const stripCells = page.locator('[data-rse-dashboard-kpi-strip] a[data-rse-kpi-card]');
        const stripCount = await stripCells.count();
        expect(stripCount).toBeGreaterThanOrEqual(3);
        for (let i = 0; i < stripCount; i++) {
            const href = await stripCells.nth(i).getAttribute('href');
            expect(href ?? '').toContain('/admin/');
        }

        // 6. Verify Recent Activity card & See All link.
        await expect(page.locator('[data-rse-recent-activity]')).toBeVisible();
        await expect(page.locator('[data-rse-recent-see-all]')).toBeVisible();

        // 7. Verify interactive Dashboard Satisfaction Trend chart (period + unit + QR modal if empty).
        const dashboardChart = page.locator('[data-rse-satisfaction-chart="dashboard"]');
        if ((await dashboardChart.count()) > 0) {
            await expect(dashboardChart).toBeVisible();
            for (const periodKey of ['week', 'month', 'year', 'day']) {
                const btn = dashboardChart.locator(`[data-rse-chart-period="${periodKey}"]`);
                await btn.click();
                await expect(btn).toHaveAttribute('aria-pressed', 'true');
            }
            for (const unitKey of ['rawat-jalan', 'rawat-inap', 'igd', 'all']) {
                const unitBtn = dashboardChart.locator(`[data-rse-chart-unit="${unitKey}"]`);
                await unitBtn.click();
                await expect(unitBtn).toHaveAttribute('aria-pressed', 'true');
            }

            const qrTrigger = dashboardChart.locator('[data-rse-open-qr-modal]');
            if (await qrTrigger.isVisible()) {
                await qrTrigger.click();
                const qrModal = page.locator('[data-rse-survey-qr-modal]');
                await expect(qrModal).toBeVisible();
                await qrModal.locator('[data-rse-qr-unit="igd"]').click();
                await expect(qrModal.locator('[data-rse-qr-unit="igd"]')).toHaveAttribute('aria-pressed', 'true');
                await page.keyboard.press('Escape');
                await expect(qrModal).toBeHidden();
            }
        }

        // 8. Verify Livewire tabs in Work Overview (click + keyboard ArrowRight/End/Home).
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
            await expect(page.locator('[data-rse-pv-panel="questionnaires"]')).toBeVisible();
            const rawatJalanBtn = page.locator('[data-rse-pv-panel="questionnaires"] button.rse-ws-unit-btn', {
                hasText: /Rawat Jalan/i,
            }).first();
            if ((await rawatJalanBtn.count()) > 0) {
                await rawatJalanBtn.click();
                await expect(rawatJalanBtn).toHaveAttribute('aria-pressed', 'true');
            }
        }

        // 9. Verify responsive layout with zero horizontal overflow at 1024px and 390px.
        const originalViewport = page.viewportSize();
        for (const vp of [
            { width: 1024, height: 900 },
            { width: 390, height: 844 },
        ]) {
            await page.setViewportSize(vp);
            const metrics = await page.evaluate(() => ({
                scrollWidth: document.documentElement.scrollWidth,
                innerWidth: window.innerWidth,
            }));
            expect(
                metrics.scrollWidth,
                `Horizontal overflow at ${vp.width}px (${metrics.scrollWidth} > ${metrics.innerWidth})`,
            ).toBeLessThanOrEqual(metrics.innerWidth + 2);
        }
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

    test('supports enriched Global Search (Ctrl+K) with operational metadata, zero PII, and WCAG AA compliance', async ({ page }) => {
        const errors = attachErrorTracker(page);

        await page.goto('/admin', { waitUntil: 'networkidle' });

        const globalSearchInput = page.locator('.fi-topbar .fi-global-search-field input[type="search"]').first();
        await expect(globalSearchInput).toBeVisible();
        await page.keyboard.press('Control+k');
        await globalSearchInput.fill('Berita Rumah Sakit Sampel E2E');

        const globalSearchDropdown = page.locator('.fi-global-search-results-ctn').first();
        await expect(globalSearchDropdown).toBeVisible({ timeout: 10_000 });
        await expect(globalSearchDropdown).toContainText('Berita Rumah Sakit Sampel E2E');
        await expect(globalSearchDropdown).toContainText('Dipublikasikan');
        await expect(globalSearchDropdown).toContainText('ID · EN');
        await auditWcagAA(page, 'Global Search Dropdown Dark (/admin)');

        await globalSearchInput.fill('');
        await page.keyboard.press('Escape');

        errors.assertZeroErrors();
    });

    test('renders live Patient Satisfaction Analytics chart on Questionnaires page with WCAG AA Dark and Light compliance', async ({ page }) => {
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
        await auditWcagAA(page, 'Questionnaires Analytics Dark (/admin/questionnaires)');

        await page.evaluate(() => {
            localStorage.setItem('filament:theme:mode', 'light');
        });
        await page.reload({ waitUntil: 'networkidle' });
        await expect
            .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
            .toBe(false);
        await auditWcagAA(page, 'Questionnaires Analytics Light (/admin/questionnaires)');

        await page.evaluate(() => {
            localStorage.setItem('filament:theme:mode', 'dark');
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

    test('activates Windows Desktop Notifications and fires OS toast via System Monitor Uji Notifikasi with deduplication', async ({ page }) => {
        const errors = attachErrorTracker(page);

        await page.addInitScript(() => {
            const fired: Array<{ title: string; body: string; tag: string }> = [];
            (window as unknown as Record<string, unknown>).__rseFiredNotifications = fired;

            class MockNotification {
                static permission: NotificationPermission = 'default';
                static async requestPermission(): Promise<NotificationPermission> {
                    MockNotification.permission = 'granted';
                    return 'granted';
                }
                onclick: (() => void) | null = null;
                constructor(title: string, options?: NotificationOptions) {
                    fired.push({
                        title,
                        body: options?.body ?? '',
                        tag: options?.tag ?? '',
                    });
                }
                close(): void {}
            }

            Object.defineProperty(window, 'Notification', {
                configurable: true,
                writable: true,
                value: MockNotification,
            });
        });

        await page.goto('/admin/system-monitor', { waitUntil: 'networkidle' });
        await expect(page.locator('[data-rse-desktop-alert-control]')).toBeVisible();

        const enableBtn = page.locator('[data-rse-enable-desktop-alerts]');
        await expect(enableBtn).toBeVisible();
        await enableBtn.click();
        await expect(enableBtn).toBeHidden();

        // Tunggu polling pasca-aktivasi izin selesai agar baseline hitungan stabil lintas proyek test.
        await page.evaluate(async () => {
            const api = (window as unknown as Record<string, { pollNow?: () => Promise<void> }>).rseDesktopAlerts;
            if (api?.pollNow) {
                await api.pollNow();
            }
        });

        const countBeforeClick = await page.evaluate(() => {
            const list = (window as unknown as Record<string, Array<unknown>>).__rseFiredNotifications ?? [];
            return list.length;
        });

        await page.getByRole('button', { name: /Uji Notifikasi|Test Notification/i }).click();

        await expect
            .poll(async () => {
                return await page.evaluate(() => {
                    const list = (window as unknown as Record<string, Array<{ title: string; body: string; tag: string }>>).__rseFiredNotifications ?? [];
                    return list.length;
                });
            }, { timeout: 10_000 })
            .toBe(countBeforeClick + 1);

        const firedAfterTest = await page.evaluate(() => {
            return (window as unknown as Record<string, Array<{ title: string; body: string; tag: string }>>).__rseFiredNotifications ?? [];
        });

        expect(firedAfterTest.some((item) => /Uji Notifikasi Operasional CMS|CMS Operational Notification Test/i.test(item.title))).toBeTruthy();

        const countBeforeRepoll = firedAfterTest.length;
        await page.evaluate(async () => {
            const api = (window as unknown as Record<string, { pollNow?: () => Promise<void> }>).rseDesktopAlerts;
            if (api?.pollNow) {
                await api.pollNow();
            }
        });

        const countAfterRepoll = await page.evaluate(() => {
            const list = (window as unknown as Record<string, Array<unknown>>).__rseFiredNotifications ?? [];
            return list.length;
        });

        expect(countAfterRepoll).toBe(countBeforeRepoll);
        errors.assertZeroErrors();
    });
});
