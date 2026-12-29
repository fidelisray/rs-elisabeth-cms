import { expect, test } from '@playwright/test';
import {
    createInitialRunState,
    getDockerHumanConfig,
    saveRunState,
    updateRunState,
} from '../support/config';
import {
    attachHumanErrorTracker,
    completeForcePasswordChangeIfNeeded,
    loginToCmsPanel,
    saveContextState,
    submitCreateForm,
} from '../support/helpers';

const cfg = getDockerHumanConfig();

test.describe('01 - Pure UI Onboarding, Panel i18n/Theme, 3-Role RBAC Setup & Super Admin Protection', () => {
    test('completes onboarding, tests ID/EN & theme, creates marketing + viewer roles & users via UI, verifies super_admin guards and 403 boundaries', async ({
        browser,
        page,
    }) => {
        const state = createInitialRunState();
        saveRunState(state);
        const errors = attachHumanErrorTracker(page, 'spec01-super-admin');

        await test.step('1. Login pertama Super Admin -> ForcePasswordChange -> Dashboard', async () => {
            const firstPass = cfg.initPassword || cfg.newPassword;
            await loginToCmsPanel(page, cfg.adminEmail, firstPass);
            await completeForcePasswordChangeIfNeeded(page, cfg.newPassword);

            await expect(page.locator('h1[data-rse-dashboard-greeting]')).toBeVisible({ timeout: 20_000 });
            await saveContextState(page, cfg.superAdminStatePath);
        });

        await test.step('2. Dynamic Bilingual Panel UI (ID <-> EN) & Light/Dark Toggle', async () => {
            const switcher = page.locator('header [data-rse-locale-switcher], .fi-topbar [data-rse-locale-switcher]').first();
            await expect(switcher).toBeVisible();

            await Promise.all([
                page.waitForLoadState('networkidle'),
                switcher.locator('button[data-locale-option="en"]').click(),
            ]);
            await expect(page.locator('h1[data-rse-dashboard-greeting]')).toContainText(/Good /i);

            const switcherEn = page.locator('header [data-rse-locale-switcher], .fi-topbar [data-rse-locale-switcher]').first();
            await Promise.all([
                page.waitForLoadState('networkidle'),
                switcherEn.locator('button[data-locale-option="id"]').click(),
            ]);
            await expect(page.locator('h1[data-rse-dashboard-greeting]')).toContainText(/Selamat /i);

            await page.evaluate(() => localStorage.setItem('filament:theme:mode', 'dark'));
            await page.reload({ waitUntil: 'networkidle' });
            expect(await page.evaluate(() => document.documentElement.classList.contains('dark'))).toBe(true);

            await page.evaluate(() => localStorage.setItem('filament:theme:mode', 'light'));
            await page.reload({ waitUntil: 'networkidle' });
            expect(await page.evaluate(() => document.documentElement.classList.contains('dark'))).toBe(false);
            await saveContextState(page, cfg.superAdminStatePath);
        });

        await test.step('3. Verifikasi Proteksi Role super_admin & Buat Role marketing + viewer 100% via Shield UI', async () => {
            await page.goto(`${cfg.cmsBaseUrl}/admin/shield/roles`, { waitUntil: 'networkidle' });

            // RolePolicy: baris super_admin wajib View-only (tidak ada tombol Edit maupun Delete).
            const superAdminRoleRow = page.locator('table tbody tr', { hasText: /Super Admin/i }).first();
            await expect(superAdminRoleRow).toBeVisible();
            await expect(superAdminRoleRow.locator('a[href*="/edit"]')).toHaveCount(0);
            await expect(superAdminRoleRow.getByRole('button', { name: /^(Hapus|Delete)$/i })).toHaveCount(0);

            // Buat role marketing via UI Shield.
            await page.goto(`${cfg.cmsBaseUrl}/admin/shield/roles/create`, { waitUntil: 'networkidle' });

            // Pertahanan berlapis Lapisan 1: Shield UI TIDAK menyediakan checkbox Restore:* / ForceDelete:* untuk role non-super_admin.
            await expect(
                page.locator('input[type="checkbox"][value^="Restore:"], input[type="checkbox"][value^="ForceDelete:"]'),
            ).toHaveCount(0);

            await page.locator('input[id$="name"]').first().fill('marketing');
            const selectAllToggle = page
                .locator(
                    'button[role="switch"][id*="select_all"], input[type="checkbox"][id*="select_all"], button:has-text("Select all"), button:has-text("Pilih semua"), label:has-text("Select all"), label:has-text("Pilih semua")',
                )
                .first();
            await expect(selectAllToggle).toBeVisible();
            await selectAllToggle.click();
            await page.waitForTimeout(500);

            await submitCreateForm(
                page,
                /\/admin\/shield\/roles$/,
            );

            // Buat role viewer (Read-Only murni: hanya ViewAny & View tanpa Create/Update/Delete/Export).
            await page.goto(`${cfg.cmsBaseUrl}/admin/shield/roles/create`, { waitUntil: 'networkidle' });
            await page.locator('input[id$="name"]').first().fill('viewer');

            const viewerPermissions = [
                'ViewAny:News',
                'View:News',
                'ViewAny:Article',
                'View:Article',
                'ViewAny:Promotion',
                'View:Promotion',
                'ViewAny:OnlineLibrary',
                'View:OnlineLibrary',
                'ViewAny:Doctor',
                'View:Doctor',
                'ViewAny:Feedback',
                'View:Feedback',
                'ViewAny:CrmLead',
                'View:CrmLead',
            ];

            for (const perm of viewerPermissions) {
                const cb = page.locator(`input[type="checkbox"][value="${perm}"]`).first();
                await expect(cb, `Expected Shield checkbox for ${perm}`).toBeAttached();
                if (!(await cb.isChecked())) {
                    await cb.check({ force: true });
                }
            }

            await submitCreateForm(
                page,
                /\/admin\/shield\/roles$/,
            );

            await page.goto(`${cfg.cmsBaseUrl}/admin/shield/roles`, { waitUntil: 'networkidle' });
            await expect(page.locator('table tbody')).toContainText(/Marketing/i);
            await expect(page.locator('table tbody')).toContainText(/Viewer/i);
        });

        await test.step('4. Verifikasi Proteksi Akun super_admin & Buat 2 User Staf (marketing & viewer) via UI Users', async () => {
            await page.goto(`${cfg.cmsBaseUrl}/admin/users`, { waitUntil: 'networkidle' });

            // UserPolicy: baris super_admin tidak dapat dihapus.
            const superAdminUserRow = page.locator('table tbody tr', { hasText: cfg.adminEmail }).first();
            await expect(superAdminUserRow).toBeVisible();
            await expect(superAdminUserRow.getByRole('button', { name: /^(Hapus|Delete)$/i })).toHaveCount(0);

            const createStaffUser = async (
                fullName: string,
                email: string,
                roleName: string,
                password: string,
            ): Promise<void> => {
                await page.goto(`${cfg.cmsBaseUrl}/admin/users/create`, { waitUntil: 'networkidle' });
                await page.locator('input[id$="name"]').first().fill(fullName);
                await page.locator('input[id$="email"]').first().fill(email);

                const roleSelect = page.locator('select[id$="roles"]').first();
                await expect(roleSelect).toBeVisible();
                const roleVal = await roleSelect.locator('option').evaluateAll(
                    (opts, targetRole) => {
                        const match = opts.find((o) =>
                            new RegExp(`^\\s*${targetRole}\\s*$`, 'i').test(o.textContent || ''),
                        ) ?? opts.find((o) =>
                            new RegExp(targetRole, 'i').test(o.textContent || ''),
                        );
                        return match ? match.getAttribute('value') : null;
                    },
                    roleName,
                );
                expect(roleVal, `Role option ${roleName} must exist in UserForm`).toBeTruthy();
                await roleSelect.selectOption(roleVal!);

                await page.locator('main input[type="password"]').first().fill(password);
                await submitCreateForm(page, /\/admin\/users$/);
            };

            await createStaffUser('Staf Marketing Human', cfg.marketingEmail, 'marketing', cfg.marketingPassword);
            await createStaffUser('Staf Viewer ReadOnly', cfg.viewerEmail, 'viewer', cfg.viewerPassword);
        });

        await test.step('5. Verifikasi Isolasi RBAC Staf marketing (HTTP 200 konten, HTTP 403 Users/Roles/AuditLogs)', async () => {
            const marketingCtx = await browser.newContext({
                viewport: cfg.headed ? null : { width: 1440, height: 900 },
                permissions: ['clipboard-read', 'clipboard-write'],
                ignoreHTTPSErrors: true,
            });
            const mPage = await marketingCtx.newPage();
            const mErrors = attachHumanErrorTracker(mPage, 'spec01-marketing');

            await loginToCmsPanel(mPage, cfg.marketingEmail, cfg.marketingPassword);
            const nextMarketingPass = `${cfg.marketingPassword}X1`;
            const changed = await completeForcePasswordChangeIfNeeded(mPage, nextMarketingPass);
            if (changed) {
                updateRunState((s) => {
                    s.marketingPassword = nextMarketingPass;
                });
            }
            await saveContextState(mPage, cfg.marketingStatePath);

            const newsResp = await mPage.goto(`${cfg.cmsBaseUrl}/admin/news`, { waitUntil: 'networkidle' });
            expect(newsResp?.status()).toBe(200);

            expect((await mPage.goto(`${cfg.cmsBaseUrl}/admin/users`, { waitUntil: 'domcontentloaded' }))?.status()).toBe(403);
            expect((await mPage.goto(`${cfg.cmsBaseUrl}/admin/shield/roles`, { waitUntil: 'domcontentloaded' }))?.status()).toBe(403);
            expect((await mPage.goto(`${cfg.cmsBaseUrl}/admin/audit-logs`, { waitUntil: 'domcontentloaded' }))?.status()).toBe(403);

            expect(mErrors.pageErrors).toEqual([]);
            expect(mErrors.serverErrors).toEqual([]);
            await marketingCtx.close();
        });

        await test.step('6. Verifikasi Isolasi RBAC Staf viewer Read-Only (tanpa tombol Create & HTTP 403 /create)', async () => {
            const viewerCtx = await browser.newContext({
                viewport: cfg.headed ? null : { width: 1440, height: 900 },
                permissions: ['clipboard-read', 'clipboard-write'],
                ignoreHTTPSErrors: true,
            });
            const vPage = await viewerCtx.newPage();
            const vErrors = attachHumanErrorTracker(vPage, 'spec01-viewer');

            await loginToCmsPanel(vPage, cfg.viewerEmail, cfg.viewerPassword);
            const nextViewerPass = `${cfg.viewerPassword}X1`;
            const changed = await completeForcePasswordChangeIfNeeded(vPage, nextViewerPass);
            if (changed) {
                updateRunState((s) => {
                    s.viewerPassword = nextViewerPass;
                });
            }
            await saveContextState(vPage, cfg.viewerStatePath);

            const newsResp = await vPage.goto(`${cfg.cmsBaseUrl}/admin/news`, { waitUntil: 'networkidle' });
            expect(newsResp?.status()).toBe(200);
            await expect(vPage.locator('a[href*="/admin/news/create"]')).toHaveCount(0);

            expect((await vPage.goto(`${cfg.cmsBaseUrl}/admin/news/create`, { waitUntil: 'domcontentloaded' }))?.status()).toBe(403);
            expect((await vPage.goto(`${cfg.cmsBaseUrl}/admin/articles/create`, { waitUntil: 'domcontentloaded' }))?.status()).toBe(403);
            expect((await vPage.goto(`${cfg.cmsBaseUrl}/admin/promotions/create`, { waitUntil: 'domcontentloaded' }))?.status()).toBe(403);
            expect((await vPage.goto(`${cfg.cmsBaseUrl}/admin/users`, { waitUntil: 'domcontentloaded' }))?.status()).toBe(403);
            expect((await vPage.goto(`${cfg.cmsBaseUrl}/admin/shield/roles`, { waitUntil: 'domcontentloaded' }))?.status()).toBe(403);
            expect((await vPage.goto(`${cfg.cmsBaseUrl}/admin/audit-logs`, { waitUntil: 'domcontentloaded' }))?.status()).toBe(403);

            expect(vErrors.pageErrors).toEqual([]);
            expect(vErrors.serverErrors).toEqual([]);
            await viewerCtx.close();
        });

        await test.step('7. Verifikasi Empty State /admin/questionnaires: tombol header QR Code Survei & CTA empty state keduanya membuka modal', async () => {
            await page.goto(`${cfg.cmsBaseUrl}/admin/questionnaires`, { waitUntil: 'networkidle' });
            const emptyState = page.locator('[data-rse-satisfaction-chart="resource"] [data-rse-chart-empty]');
            await expect(emptyState).toBeVisible({ timeout: 15_000 });

            // 1) Uji CTA empty state "Lihat QR Code Survei"
            await emptyState.locator('[data-rse-open-qr-modal]').click();
            const modalFromEmpty = page.locator('[data-rse-survey-qr-modal]');
            await expect(modalFromEmpty).toBeVisible({ timeout: 10_000 });
            await page.keyboard.press('Escape');
            await expect(modalFromEmpty).toBeHidden({ timeout: 10_000 });

            // 2) Uji tombol header permanen "QR Code Survei"
            const headerQrBtn = page.locator('[data-rse-header-qr-trigger="1"]').first();
            await expect(headerQrBtn).toBeVisible({ timeout: 10_000 });
            await headerQrBtn.click();
            const modalFromHeader = page.locator('[data-rse-survey-qr-modal]');
            await expect(modalFromHeader).toBeVisible({ timeout: 10_000 });
            await expect(modalFromHeader).toContainText('/kuesioner/rawat-jalan?source=qr_barcode');
            await page.keyboard.press('Escape');
            await expect(modalFromHeader).toBeHidden({ timeout: 10_000 });
        });

        errors.assertZeroErrors('spec01');
    });
});
