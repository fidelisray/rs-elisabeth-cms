import { expect, test } from '@playwright/test';
import { getDockerCrossConfig, loadSentinels } from '../support/config';
import {
    attachCrossErrorTracker,
    loginToCmsPanel,
    saveSuperAdminState,
} from '../support/helpers';

const cfg = getDockerCrossConfig();

test.describe('01 - CMS Onboarding, Zero-PII Dashboard, Panel UX & Staff RBAC under Extreme Volume', () => {
    test('completes ForcePasswordChange, validates 0 PII on Dashboard, switches ID/EN & theme, and verifies Staff RBAC 403 isolation', async ({
        browser,
        page,
    }) => {
        const sentinels = loadSentinels();
        const errors = attachCrossErrorTracker(page, 'spec01-super-admin');

        await test.step('1. Onboarding Super Admin -> ForcePasswordChange -> Dashboard (0 PII)', async () => {
            const firstPass = cfg.initPassword || cfg.newPassword;
            await loginToCmsPanel(page, cfg.adminEmail, firstPass);

            if (page.url().includes('/force-password-change')) {
                const pwdInputs = page.locator('main input[type="password"]');
                await expect(pwdInputs).toHaveCount(2, { timeout: 10_000 });
                await pwdInputs.nth(0).fill(cfg.newPassword);
                await pwdInputs.nth(1).fill(cfg.newPassword);
                await page.waitForTimeout(700);
                await Promise.all([
                    page.waitForURL(/\/admin$/, { timeout: 25_000 }),
                    page.locator('main form button[type="submit"], main button[type="submit"]').first().click(),
                ]);
                await page.waitForLoadState('networkidle');
            }

            await expect(page.locator('h1[data-rse-dashboard-greeting]')).toBeVisible();
            // Pastikan PII pelapor dari 700 Feedbacks TIDAK pernah bocor ke widget Dashboard.
            await expect(page.locator('body')).not.toContainText(sentinels.sentinels.feedback.pii_canary);
            await saveSuperAdminState(page);
        });

        await test.step('2. Dynamic Bilingual Panel UI (ID <-> EN) & Light/Dark Toggle', async () => {
            const switcher = page.locator('header [data-rse-locale-switcher], .fi-topbar [data-rse-locale-switcher]').first();
            await expect(switcher).toBeVisible();

            await Promise.all([
                page.waitForLoadState('networkidle'),
                switcher.locator('button[data-locale-option="en"]').click(),
            ]);
            await expect(page.locator('h1[data-rse-dashboard-greeting]')).toContainText(/Good /i);

            const switcherAfterEn = page.locator('header [data-rse-locale-switcher], .fi-topbar [data-rse-locale-switcher]').first();
            await Promise.all([
                page.waitForLoadState('networkidle'),
                switcherAfterEn.locator('button[data-locale-option="id"]').click(),
            ]);
            await expect(page.locator('h1[data-rse-dashboard-greeting]')).toContainText(/Selamat /i);

            await page.evaluate(() => localStorage.setItem('filament:theme:mode', 'light'));
            await page.reload({ waitUntil: 'networkidle' });
            expect(await page.evaluate(() => document.documentElement.classList.contains('dark'))).toBe(false);

            await page.evaluate(() => localStorage.setItem('filament:theme:mode', 'dark'));
            await page.reload({ waitUntil: 'networkidle' });
            expect(await page.evaluate(() => document.documentElement.classList.contains('dark'))).toBe(true);
        });

        await test.step('3. Buat Role marketing + User Staf & verifikasi isolasi RBAC 403 di jendela terpisah', async () => {
            await page.goto(`${cfg.cmsBaseUrl}/admin/shield/roles`, { waitUntil: 'networkidle' });
            const hasMarketingRole = (await page.locator('table').textContent())?.toLowerCase().includes('marketing') ?? false;

            if (!hasMarketingRole) {
                await page.goto(`${cfg.cmsBaseUrl}/admin/shield/roles/create`, { waitUntil: 'networkidle' });
                await page.locator('input[id$="name"]').first().fill('marketing');
                const selectAllBtn = page
                    .locator('button:has-text("Select all"), button:has-text("Pilih semua"), label:has-text("Select all"), label:has-text("Pilih semua")')
                    .first();
                if (await selectAllBtn.isVisible()) {
                    await selectAllBtn.click();
                    await page.waitForTimeout(400);
                } else {
                    await page.locator('main input[type="checkbox"]').first().click({ force: true });
                    await page.waitForTimeout(400);
                }
                await Promise.all([
                    page.waitForURL((u) => /\/admin\/shield\/roles/.test(u.pathname) && !u.pathname.endsWith('/create'), { timeout: 25_000 }),
                    page.locator('main form button[type="submit"]').first().click(),
                ]);
                await page.waitForLoadState('networkidle');
            }

            await page.goto(`${cfg.cmsBaseUrl}/admin/users`, { waitUntil: 'networkidle' });
            const hasStaffUser = (await page.locator('table').textContent())?.includes(cfg.staffEmail) ?? false;

            if (!hasStaffUser) {
                await page.goto(`${cfg.cmsBaseUrl}/admin/users/create`, { waitUntil: 'networkidle' });
                await page.locator('input[id$="name"]').first().fill('Marketing Cross Durability');
                await page.locator('input[id$="email"]').first().fill(cfg.staffEmail);

                const roleSelect = page.locator('select[id$="roles"]').first();
                await roleSelect.waitFor({ state: 'visible' });
                const marketingVal = await roleSelect.locator('option').evaluateAll((opts) => {
                    const match = opts.find((o) => /marketing/i.test(o.textContent || ''));
                    return match ? match.getAttribute('value') : null;
                });
                expect(marketingVal, 'Marketing role option must exist in UserForm').toBeTruthy();
                await roleSelect.selectOption(marketingVal!);

                await page.locator('main input[type="password"]').nth(0).fill(cfg.staffPassword);
                await Promise.all([
                    page.waitForURL((u) => /\/admin\/users/.test(u.pathname) && !u.pathname.endsWith('/create'), { timeout: 25_000 }),
                    page.locator('main form button[type="submit"]').first().click(),
                ]);
                await page.waitForLoadState('networkidle');
            }

            // Buka sesi Staf Marketing terpisah dan pastikan RBAC ketat bekerja.
            const staffCtx = await browser.newContext({
                viewport: cfg.headed ? null : { width: 1280, height: 800 },
                permissions: ['clipboard-read', 'clipboard-write'],
            });
            const staffPage = await staffCtx.newPage();
            const staffErrors = attachCrossErrorTracker(staffPage, 'spec01-staff-marketing');

            await loginToCmsPanel(staffPage, cfg.staffEmail, cfg.staffPassword);
            if (staffPage.url().includes('/force-password-change')) {
                const nextPass = `${cfg.staffPassword}X1`;
                const sPwds = staffPage.locator('main input[type="password"]');
                await sPwds.nth(0).fill(nextPass);
                await sPwds.nth(1).fill(nextPass);
                await staffPage.waitForTimeout(600);
                await Promise.all([
                    staffPage.waitForURL(/\/admin$/, { timeout: 25_000 }),
                    staffPage.locator('main form button[type="submit"], main button[type="submit"]').first().click(),
                ]);
                await staffPage.waitForLoadState('networkidle');
            }

            // Staf boleh mengakses modul konten pemasaran (News & Promotions).
            const newsResp = await staffPage.goto(`${cfg.cmsBaseUrl}/admin/news`, { waitUntil: 'networkidle' });
            expect(newsResp?.status()).toBe(200);

            // Staf WAJIB ditolak (HTTP 403) pada Users, Roles, dan Audit Logs.
            const usersResp = await staffPage.goto(`${cfg.cmsBaseUrl}/admin/users`, { waitUntil: 'domcontentloaded' });
            const rolesResp = await staffPage.goto(`${cfg.cmsBaseUrl}/admin/shield/roles`, { waitUntil: 'domcontentloaded' });
            const auditResp = await staffPage.goto(`${cfg.cmsBaseUrl}/admin/audit-logs`, { waitUntil: 'domcontentloaded' });
            expect(usersResp?.status()).toBe(403);
            expect(rolesResp?.status()).toBe(403);
            expect(auditResp?.status()).toBe(403);

            // Hanya cek tidak ada HTTP 5xx atau pageError pada staff context.
            expect(staffErrors.pageErrors).toEqual([]);
            expect(staffErrors.serverErrors).toEqual([]);
            await staffCtx.close();
        });

        errors.assertZeroErrors('spec01');
    });
});
