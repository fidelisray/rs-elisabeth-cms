import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { getDockerCrossConfig } from '../support/config';
import { attachCrossErrorTracker, cmsApiJson } from '../support/helpers';

interface PoliReferenceApiItem {
    code: string;
    name: string;
    is_active: boolean;
    source?: string;
    synced_at?: string | null;
}

async function runWcagAudit(page: Page, contextLabel: string): Promise<void> {
    const results = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa'])
        .analyze();

    const seriousOrCritical = results.violations.filter(
        (v) => v.impact === 'critical' || v.impact === 'serious',
    );

    if (seriousOrCritical.length > 0) {
        const summary = seriousOrCritical
            .map((v) => `${v.impact?.toUpperCase()} ${v.id}: ${v.help} (${v.nodes.length} nodes)`)
            .join('\n');
        console.log(`[AXE VIOLATIONS - ${contextLabel}]\n${summary}`);
    } else {
        console.log(`[AXE PASS] ${contextLabel}: 0 critical/serious WCAG AA violations (${results.violations.length} minor/moderate).`);
    }

    expect(
        seriousOrCritical,
        `WCAG AA serious/critical violations on ${contextLabel}`,
    ).toEqual([]);
}

test.describe('Live Black-Box: Referensi Poli Online (CMS <-> Web)', () => {
    test('walks through CMS read-only mirror, System Monitor, HMAC API, webhook, and Web /dokter', async ({ page }) => {
        const cfg = getDockerCrossConfig();
        const errors = attachCrossErrorTracker(page, 'poli-live-blackbox');

        // Step A: Interactive login on CMS admin panel
        console.log(`[LIVE BLACK-BOX] Step A: Opening ${cfg.cmsBaseUrl}/admin/login`);
        await page.goto(`${cfg.cmsBaseUrl}/admin/login`, { waitUntil: 'networkidle' });

        if (page.url().includes('/admin/login')) {
            const emailInput = page.locator('input[type="email"], input[id*="email"]').first();
            const passwordInput = page.locator('input[type="password"], input[id*="password"]').first();

            await emailInput.fill(cfg.adminEmail);

            const envPassword = process.env.DOCKER_ADMIN_PASS ?? '';
            if (envPassword !== '') {
                await passwordInput.fill(envPassword);
                await Promise.all([
                    page.waitForURL((url) => !url.pathname.endsWith('/login'), { timeout: 30_000 }),
                    page.locator('form button[type="submit"]').first().click(),
                ]);
            } else {
                await passwordInput.focus();
                console.log('[LIVE BLACK-BOX] Waiting for manual Super Admin login in Chromium window...');
                await page.waitForURL((url) => !url.pathname.endsWith('/login'), { timeout: 120_000 });
            }

            await page.waitForLoadState('networkidle');
        }

        await expect(page.locator('h1[data-rse-dashboard-greeting]')).toBeVisible({ timeout: 25_000 });
        console.log('[LIVE BLACK-BOX] Step A PASS: Authenticated on CMS Dashboard.');

        // Step B: CMS /admin/poli-references read-only mirror, search, modal, i18n, WCAG AA
        console.log('[LIVE BLACK-BOX] Step B: Navigating to Referensi Poli Online');
        const poliNavLink = page.locator('nav.fi-sidebar-nav a').filter({ hasText: /Referensi Poli Online|Online Clinic References/i }).first();
        await expect(poliNavLink).toBeVisible();
        await Promise.all([
            page.waitForURL(/\/admin\/poli-references/, { timeout: 20_000 }),
            poliNavLink.click(),
        ]);
        await page.waitForLoadState('networkidle');

        // Ensure Indonesian locale before checking ID headings
        const localeSwitcher = page.locator('header [data-rse-locale-switcher], .fi-topbar [data-rse-locale-switcher]').first();
        await expect(localeSwitcher).toBeVisible();
        const idSwitchBtn = localeSwitcher.locator('button[data-locale-option="id"]');
        if ((await idSwitchBtn.getAttribute('aria-pressed')) !== 'true') {
            await Promise.all([
                page.waitForLoadState('networkidle'),
                idSwitchBtn.click(),
            ]);
        }

        await expect(page.locator('h1.fi-header-heading')).toHaveText('Referensi Poli Online');

        // Read-only invariants: no Create button, no row Edit/Delete actions
        await expect(page.getByRole('link', { name: /Buat Referensi Poli Online|Create Online Clinic Reference/i })).toHaveCount(0);
        await expect(page.getByRole('button', { name: /Buat Referensi Poli Online|Create Online Clinic Reference/i })).toHaveCount(0);
        await expect(page.locator('table tbody tr a, table tbody tr button').filter({ hasText: /^(Ubah|Edit|Hapus|Delete)$/i })).toHaveCount(0);

        // Header actions present
        await expect(page.getByRole('button', { name: 'Sinkronisasi Sekarang' })).toBeVisible();
        const importBtn = page.getByRole('button', { name: 'Impor Snapshot JSON' });
        await expect(importBtn).toBeVisible();

        // Table search (scoped inside <main> so it never hits the topbar Global Search)
        const searchInput = page.locator('main .fi-ta-search-field input[type="search"], main .fi-ta-header-toolbar input[type="search"], main input[type="search"]').first();
        await expect(searchInput).toBeVisible();
        await searchInput.fill('KLINIK BEDAH');
        await expect(page.locator('table tbody')).toContainText('PL-02', { timeout: 15_000 });
        await expect(page.locator('table tbody')).toContainText('KLINIK BEDAH');
        await searchInput.fill('');
        await page.waitForLoadState('networkidle');

        // Open Impor Snapshot JSON modal and close cleanly with Escape
        await importBtn.click();
        const importDialog = page.locator('.fi-modal-open .fi-modal-window').filter({ hasText: /poli_references\.json/i }).first();
        await expect(importDialog).toBeVisible({ timeout: 10_000 });
        await page.keyboard.press('Escape');
        await expect(importDialog).toBeHidden({ timeout: 10_000 });

        // Dynamic bilingual Panel UI check (ID -> EN -> ID)
        const enBtn = page.locator('header [data-rse-locale-switcher] button[data-locale-option="en"], .fi-topbar [data-rse-locale-switcher] button[data-locale-option="en"]').first();
        await expect(enBtn).toBeVisible();
        await Promise.all([
            page.waitForLoadState('networkidle'),
            enBtn.click(),
        ]);
        await expect(page.locator('h1.fi-header-heading')).toHaveText('Online Clinic References', { timeout: 15_000 });

        const idBtn = page.locator('header [data-rse-locale-switcher] button[data-locale-option="id"], .fi-topbar [data-rse-locale-switcher] button[data-locale-option="id"]').first();
        await expect(idBtn).toBeVisible();
        await Promise.all([
            page.waitForLoadState('networkidle'),
            idBtn.click(),
        ]);
        await expect(page.locator('h1.fi-header-heading')).toHaveText('Referensi Poli Online', { timeout: 15_000 });

        await runWcagAudit(page, 'CMS /admin/poli-references');
        console.log('[LIVE BLACK-BOX] Step B PASS: /admin/poli-references read-only, search, modal, i18n, and WCAG AA verified.');

        // Step C: CMS /admin/system-monitor 2x2 card, WCAG AA, and live webhook trigger
        console.log('[LIVE BLACK-BOX] Step C: Navigating to Sistem & Integrasi');
        const monitorLink = page.locator('nav.fi-sidebar-nav a').filter({ hasText: /Sistem & Integrasi|System & Integrations/i }).first();
        await expect(monitorLink).toBeVisible();
        await Promise.all([
            page.waitForURL(/\/admin\/system-monitor/, { timeout: 20_000 }),
            monitorLink.click(),
        ]);
        await page.waitForLoadState('networkidle');

        await expect(page.locator('h1.fi-header-heading')).toHaveText('Sistem & Integrasi');

        const poliCard = page.getByRole('region', { name: 'Sinkronisasi Referensi Poli (RegOnline)' });
        await expect(poliCard).toBeVisible();
        await expect(poliCard).toContainText('74 / 40');
        await expect(poliCard).toContainText('Driver pdo_sqlsrv');
        await expect(poliCard).toContainText('Aktif');

        await runWcagAudit(page, 'CMS /admin/system-monitor (default theme)');

        // Verify both Light and Dark themes on System Monitor 2x2 grid
        await page.evaluate(() => localStorage.setItem('filament:theme:mode', 'light'));
        await page.reload({ waitUntil: 'networkidle' });
        await expect(page.getByRole('region', { name: 'Sinkronisasi Referensi Poli (RegOnline)' })).toBeVisible();
        await runWcagAudit(page, 'CMS /admin/system-monitor (Light)');

        await page.evaluate(() => localStorage.setItem('filament:theme:mode', 'dark'));
        await page.reload({ waitUntil: 'networkidle' });
        await expect(page.getByRole('region', { name: 'Sinkronisasi Referensi Poli (RegOnline)' })).toBeVisible();
        await runWcagAudit(page, 'CMS /admin/system-monitor (Dark)');

        // Trigger manual cache invalidation webhook for poli_references
        await page.getByRole('button', { name: 'Invalidasi Cache Web' }).click();
        const invalidateDialog = page.locator('.fi-modal-open .fi-modal-window').filter({ hasText: 'Konfirmasi Invalidasi Cache Web' }).first();
        await expect(invalidateDialog).toBeVisible({ timeout: 10_000 });

        const moduleTrigger = invalidateDialog.locator('[role="combobox"], .fi-select-input-btn, button[aria-haspopup="listbox"]').first();
        await moduleTrigger.click();
        await page.getByRole('option', { name: 'Referensi Poli Online' }).click();
        await invalidateDialog.getByRole('button', { name: 'Jalankan Invalidasi' }).click();

        await expect(
            page.locator('.fi-no-notification, [role="status"]').filter({ hasText: /Invalidasi|berhasil|selesai|webhook|cache/i }).first(),
        ).toBeVisible({ timeout: 20_000 });

        if (process.env.DOCKER_EXPECT_NON_SUPERADMIN === '1') {
            const forbiddenRes = await page.request.get(`${cfg.cmsBaseUrl}/admin/users`);
            expect(forbiddenRes.status()).toBe(403);
            console.log('[LIVE BLACK-BOX] Step C RBAC PASS: Non-super_admin QA user received HTTP 403 on /admin/users.');
        }

        console.log('[LIVE BLACK-BOX] Step C PASS: System Monitor 2x2 card, Light/Dark WCAG AA, and manual webhook verified.');

        // Step D: CMS REST API v1 live HMAC checks
        console.log('[LIVE BLACK-BOX] Step D: Checking HMAC REST API /cms/api/v1/poli-references');
        const allRes = await cmsApiJson<{ data: PoliReferenceApiItem[] }>('GET', '/cms/api/v1/poli-references');
        expect(allRes.status).toBe(200);
        expect(Array.isArray(allRes.json.data)).toBe(true);
        expect(allRes.json.data).toHaveLength(74);
        for (const item of allRes.json.data) {
            expect(typeof item.code).toBe('string');
            expect(item.code.trim().length).toBeGreaterThan(0);
            expect(typeof item.name).toBe('string');
            expect(item.name.trim().length).toBeGreaterThan(0);
            expect(typeof item.is_active).toBe('boolean');
        }

        const activeRes = await cmsApiJson<{ data: PoliReferenceApiItem[] }>('GET', '/cms/api/v1/poli-references?active_only=1');
        expect(activeRes.status).toBe(200);
        expect(Array.isArray(activeRes.json.data)).toBe(true);
        expect(activeRes.json.data).toHaveLength(40);
        expect(activeRes.json.data.every((item) => item.is_active === true)).toBe(true);
        console.log('[LIVE BLACK-BOX] Step D PASS: HMAC API returned 74 total / 40 active clinics.');

        // Step E: Web Public Portal /dokter live black-box check
        console.log(`[LIVE BLACK-BOX] Step E: Opening ${cfg.webBaseUrl}/dokter`);
        await page.goto(`${cfg.webBaseUrl}/dokter`, { waitUntil: 'networkidle' });

        const listJsonRaw = await page.locator('#regonline-poli-list-json').textContent();
        const activeJsonRaw = await page.locator('#regonline-active-poli-json').textContent();
        const poliList = JSON.parse(listJsonRaw ?? '[]') as PoliReferenceApiItem[];
        const activeCodes = JSON.parse(activeJsonRaw ?? '[]') as string[];

        expect(poliList).toHaveLength(74);
        expect(activeCodes).toHaveLength(40);

        // Switch to Outpatient Clinic filter tab and search BEDAH
        await page.locator('#tabFilterPoli').click();
        await expect(page.locator('#panelFilterPoli')).toBeVisible();
        const poliSearch = page.locator('#poliSearchInput');
        await expect(poliSearch).toBeVisible();
        await poliSearch.fill('BEDAH');

        const visiblePoliLabels = page.locator('#poliCheckboxes label:visible, #poliCheckboxes .form-check:visible');
        await expect(page.locator('#poliCheckboxes')).toContainText(/KLINIK BEDAH|KLINIK ELISABETH BEDAH/i);
        const visibleCount = await visiblePoliLabels.count();
        expect(visibleCount).toBeGreaterThan(0);

        const firstCheckbox = page.locator('#poliCheckboxes input[type="checkbox"]:visible').first();
        await expect(firstCheckbox).toBeVisible();
        const checkedBefore = await firstCheckbox.isChecked();
        await firstCheckbox.click();
        await expect(firstCheckbox).toBeChecked({ checked: !checkedBefore });
        await firstCheckbox.click();
        await expect(firstCheckbox).toBeChecked({ checked: checkedBefore });
        await poliSearch.fill('');

        // Switch Web locale to EN and verify labels, then restore ID
        await page.goto(`${cfg.webBaseUrl}/lang/en`, { waitUntil: 'networkidle' });
        await page.goto(`${cfg.webBaseUrl}/dokter`, { waitUntil: 'networkidle' });
        await expect(page.locator('#tabFilterPoli')).toContainText('Outpatient Clinic');
        await page.locator('#tabFilterPoli').click();
        await expect(page.locator('#poliSearchInput')).toHaveAttribute('placeholder', /Search clinic/i);

        await page.goto(`${cfg.webBaseUrl}/lang/id`, { waitUntil: 'networkidle' });
        await page.goto(`${cfg.webBaseUrl}/dokter`, { waitUntil: 'networkidle' });
        console.log('[LIVE BLACK-BOX] Step E PASS: Web /dokter JSON, clinic search/filter, and ID/EN switch verified.');

        errors.assertZeroErrors('poli-live-blackbox');
        console.log('[LIVE BLACK-BOX] ALL STEPS PASSED with 0 console/page/5xx errors.');
    });
});
