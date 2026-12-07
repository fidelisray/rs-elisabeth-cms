import { expect, test } from '@playwright/test';
import { attachErrorTracker } from '../fixtures/panel';
import { getE2EConfig } from '../support/env';

const config = getE2EConfig();

const EXPECTED_GROUPS_ID = [
    'Pemasaran & Editorial',
    'Layanan & Kamar',
    'Dokter & Perpustakaan',
    'Masukan Pasien',
    'Sistem & Operasional',
    'Kontrol Akses',
];

const EXPECTED_GROUPS_EN = [
    'Marketing & Editorial',
    'Services & Rooms',
    'Doctors & Library',
    'Patient Feedback',
    'System & Operations',
    'Access Control',
];

test.describe('Navigation & RBAC — Super Admin', () => {
    test.use({ storageState: config.storageStatePaths.superAdmin });

    test('sees all 6 navigation groups in default ID locale and can open every registered resource without errors', async ({ page }) => {
        const errors = attachErrorTracker(page);

        await page.goto('/admin', { waitUntil: 'networkidle' });

        const sidebar = page.locator('nav[aria-label*="navigation"], nav[aria-label*="Navigasi"], .fi-sidebar-nav').first();
        await expect(sidebar).toBeVisible();

        for (const groupName of EXPECTED_GROUPS_ID) {
            await expect(sidebar.getByRole('button', { name: groupName, exact: true })).toBeVisible();
        }

        // Kumpulkan seluruh tautan resource di sidebar untuk memastikan tidak ada broken route atau HTTP 500.
        const hrefs = await sidebar
            .locator('a[href*="/admin/"]')
            .evaluateAll((anchors) =>
                Array.from(
                    new Set(
                        anchors
                            .map((a) => a.getAttribute('href') ?? '')
                            .filter((href) => href !== '' && !href.includes('logout')),
                    ),
                ),
            );

        expect(hrefs.length).toBeGreaterThanOrEqual(12);

        for (const href of hrefs) {
            const response = await page.goto(href, { waitUntil: 'networkidle' });
            expect(response?.status(), `Unexpected HTTP status on ${href}`).toBeLessThan(400);
            await expect(page.locator('main')).toBeVisible();
        }

        errors.assertZeroErrors();
    });

    test('toggles panel language dynamically ID <-> EN and persists across page navigation and Livewire updates', async ({ page }) => {
        const errors = attachErrorTracker(page);

        await page.goto('/admin', { waitUntil: 'networkidle' });

        const topbarSwitcher = page.locator('header [data-rse-locale-switcher], .fi-topbar [data-rse-locale-switcher]').first();
        await expect(topbarSwitcher).toBeVisible();
        await expect(topbarSwitcher.locator('button[data-locale-option="id"]')).toHaveAttribute('aria-pressed', 'true');
        await expect(page.locator('h1[data-rse-dashboard-greeting]')).toContainText(/Selamat /i);
        await expect(page.locator('[data-rse-topbar-breadcrumb]')).toContainText('Beranda');
        await expect(page.locator('[data-rse-topbar-breadcrumb]')).toContainText('Dasbor');

        // Beralih ke English (EN).
        await Promise.all([
            page.waitForLoadState('networkidle'),
            topbarSwitcher.locator('button[data-locale-option="en"]').click(),
        ]);

        await expect(page.locator('h1[data-rse-dashboard-greeting]')).toContainText(/Good /i);
        await expect(page.locator('[data-rse-topbar-breadcrumb]')).toContainText('Home');
        await expect(page.locator('[data-rse-topbar-breadcrumb]')).toContainText('Dashboard');
        const sidebar = page.locator('.fi-sidebar-nav').first();
        for (const groupName of EXPECTED_GROUPS_EN) {
            await expect(sidebar.getByRole('button', { name: groupName, exact: true })).toBeVisible();
        }

        // Navigasi ke halaman Articles dan picu Livewire table search untuk membuktikan locale EN tetap persisten.
        await page.goto('/admin/articles', { waitUntil: 'networkidle' });
        await expect(page.locator('h1.fi-header-heading')).toHaveText('Articles');

        const searchInput = page.locator('.fi-ta-search-field input[type="search"], input[type="search"]').first();
        if (await searchInput.isVisible()) {
            await searchInput.fill('tidak-ada-artikel-e2e');
            await page.waitForTimeout(600);
            await expect(page.locator('h1.fi-header-heading')).toHaveText('Articles');
        }

        // Kembalikan ke Bahasa Indonesia (ID) agar state sesi tetap bersih untuk pengujian lain.
        await Promise.all([
            page.waitForLoadState('networkidle'),
            page.locator('header [data-rse-locale-switcher] button[data-locale-option="id"], .fi-topbar [data-rse-locale-switcher] button[data-locale-option="id"]').first().click(),
        ]);

        await expect(page.locator('h1.fi-header-heading')).toHaveText('Artikel');
        await expect(page.locator('.fi-sidebar-nav').first().getByRole('button', { name: 'Pemasaran & Editorial', exact: true })).toBeVisible();

        errors.assertZeroErrors();
    });

    test('enforces super_admin view-only row in Roles, creates custom web-guard role, and validates User creation form', async ({ page }) => {
        test.skip(
            config.isExternalTarget,
            'Role and User management QA assertions run in isolated E2E mode.',
        );

        const errors = attachErrorTracker(page);

        // 1. Halaman Peran: baris super_admin tidak memiliki aksi Edit/Hapus
        await page.goto('/admin/shield/roles', { waitUntil: 'networkidle' });
        const superAdminRow = page.locator('tbody tr', { hasText: /Super Admin|super_admin/i }).first();
        await expect(superAdminRow).toBeVisible();
        await expect(superAdminRow.getByRole('link', { name: /Ubah|Edit/i })).toHaveCount(0);
        await expect(superAdminRow.getByRole('button', { name: /Hapus|Delete/i })).toHaveCount(0);

        // 2. Buat role kustom baru pada guard web melalui form Shield
        await page.goto('/admin/shield/roles/create', { waitUntil: 'networkidle' });
        const roleNameInput = page.locator('input[id*="name"]').first();
        await expect(roleNameInput).toBeVisible();
        await roleNameInput.fill('qa_e2e_auditor');
        await page.getByRole('button', { name: /^Buat$|^Create$/i }).first().click();

        await page.waitForURL((url) => !url.pathname.endsWith('/create'), { timeout: 15_000 });
        await page.goto('/admin/shield/roles', { waitUntil: 'networkidle' });
        const customRow = page.locator('tbody tr', { hasText: /Qa E2e Auditor|qa_e2e_auditor/i }).first();
        await expect(customRow).toBeVisible();
        await expect(customRow).toContainText('web');

        // 3. Halaman Tambah Pengguna: super_admin tidak ada di opsi role & duplikat email beda huruf kapital ditolak server
        await page.goto('/admin/users/create', { waitUntil: 'networkidle' });
        const roleSelect = page.getByLabel(/Peran \/ Jabatan|Role/i).first();
        await expect(roleSelect).toBeVisible();
        await expect(roleSelect).not.toContainText(/Super Admin/i);
        await expect(roleSelect).toContainText(/Qa E2E Auditor/i);

        await page.locator('input[id*="name"]').first().fill('QA Duplicate Check');
        await page.locator('input[type="email"], input[id*="email"]').first().fill(config.credentials.superAdmin.email.toUpperCase());
        await roleSelect.selectOption({ label: 'Marketing' });
        await page.getByRole('button', { name: /^Buat$|^Create$/i }).first().click();

        await expect(page).toHaveURL(/\/admin\/users\/create$/);
        await expect(page.locator('.fi-fo-field-wrp-error-message, [data-validation-error]').first()).toBeVisible();

        errors.assertZeroErrors();
    });
});

test.describe('Navigation & RBAC — Marketing', () => {
    test.use({ storageState: config.storageStatePaths.marketing });

    test('cannot see Access Control and receives 403 on User Management', async ({ page }) => {
        const errors = attachErrorTracker(page);

        await page.goto('/admin', { waitUntil: 'networkidle' });

        const sidebar = page.locator('nav[aria-label*="navigation"], nav[aria-label*="Navigasi"], .fi-sidebar-nav').first();
        await expect(sidebar.getByRole('button', { name: 'Pemasaran & Editorial', exact: true })).toBeVisible();
        await expect(sidebar.getByRole('button', { name: 'Kontrol Akses', exact: true })).toHaveCount(0);
        await expect(sidebar.getByRole('link', { name: 'Manajemen Pengguna', exact: true })).toHaveCount(0);

        const forbiddenResp = await page.goto('/admin/users', { waitUntil: 'domcontentloaded' });
        expect(forbiddenResp?.status()).toBe(403);

        const auditForbidden = await page.goto('/admin/audit-logs', { waitUntil: 'domcontentloaded' });
        expect(auditForbidden?.status()).toBe(403);

        const monitorForbidden = await page.goto('/admin/system-monitor', { waitUntil: 'domcontentloaded' });
        expect(monitorForbidden?.status()).toBe(403);

        // Pastikan tidak ada HTTP 5xx (403 pada halaman terlarang memang diharapkan).
        expect(errors.serverErrors).toEqual([]);
        expect(errors.pageErrors).toEqual([]);
    });
});

test.describe('Navigation & RBAC — Staff IT (Read-Only Content & System Monitor)', () => {
    test.use({ storageState: config.storageStatePaths.staffIt });

    test('can view articles and System Monitor read-only without Invalidate button and receives 403 on Users & Audit Logs', async ({ page }) => {
        const errors = attachErrorTracker(page);

        await page.goto('/admin/articles', { waitUntil: 'networkidle' });
        await expect(page.locator('main')).toBeVisible();
        await expect(page.locator('a[href$="/admin/articles/create"]')).toHaveCount(0);

        // Staff IT berizin View:SystemMonitor dapat membuka System & Integrations secara read-only.
        const monitorResp = await page.goto('/admin/system-monitor', { waitUntil: 'networkidle' });
        expect(monitorResp?.status()).toBe(200);
        await expect(page.locator('[data-rse-system-monitor]')).toBeVisible();
        await expect(page.getByRole('button', { name: /Invalidasi Cache Web|Invalidate Web Cache/i })).toHaveCount(0);

        const forbiddenResp = await page.goto('/admin/users', { waitUntil: 'domcontentloaded' });
        expect(forbiddenResp?.status()).toBe(403);

        const auditForbidden = await page.goto('/admin/audit-logs', { waitUntil: 'domcontentloaded' });
        expect(auditForbidden?.status()).toBe(403);

        expect(errors.serverErrors).toEqual([]);
        expect(errors.pageErrors).toEqual([]);
    });
});
