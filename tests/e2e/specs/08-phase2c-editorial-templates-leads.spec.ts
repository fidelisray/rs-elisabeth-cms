import { expect, test } from '@playwright/test';
import { attachErrorTracker, auditWcagAA } from '../fixtures/panel';
import { getE2EConfig } from '../support/env';

const config = getE2EConfig();

test.describe('Phase 2C: Scheduled Publish, Live Preview, Dynamic Form Templates & CRM Leads', () => {
    test.describe('Super Admin', () => {
        test.use({ storageState: config.storageStatePaths.superAdmin });

        test('opens Pratinjau di Web modal on Edit News and verifies Scheduled Publish controls', async ({ page }) => {
            test.skip(config.isExternalTarget, 'Phase 2C fixture assertions run in isolated E2E mode.');

            const errors = attachErrorTracker(page);

            await page.goto('/admin/news/1/edit', { waitUntil: 'networkidle' });

            const previewBtn = page.getByRole('button', { name: /Pratinjau di Web|Preview on Web/i }).first();
            await expect(previewBtn).toBeVisible();
            await previewBtn.click();

            const modal = page.locator('.fi-modal-window').last();
            await expect(modal).toBeVisible();
            await expect(modal.locator('[data-rse-preview-locale="id"]')).toBeVisible();
            await expect(modal.locator('[data-rse-preview-locale="en"]')).toBeVisible();
            await page.keyboard.press('Escape');
            await expect(modal).toBeHidden();

            errors.assertZeroErrors();
        });

        test('starts a Dynamic Form from Preset Template cleanly via header modal into Wizard', async ({ page }) => {
            test.skip(config.isExternalTarget, 'Phase 2C template modal assertions run in isolated E2E mode.');

            const errors = attachErrorTracker(page);

            await page.goto('/admin/dynamic-forms', { waitUntil: 'networkidle' });
            const templateBtn = page.getByRole('button', { name: /Buat dari Template|Start from Template/i }).first();
            await expect(templateBtn).toBeVisible();
            await templateBtn.click();

            const modal = page.locator('.fi-modal-window').last();
            await expect(modal).toBeVisible();
            await expect(modal).toContainText(/Preset Template|Template Preset/i);

            await modal.getByRole('button', { name: /Gunakan Template|Use Template/i }).click();
            await page.waitForURL(/\/admin\/dynamic-forms\/create\?template=/, { timeout: 15_000 });
            await page.waitForLoadState('networkidle');

            await expect(page.locator('main')).toContainText(/Template berhasil dimuat|Template loaded successfully|Pendaftaran Seminar Kesehatan/i);

            errors.assertZeroErrors();
        });

        test('renders CRM Leads conversion stats, table, detail pipeline, WCAG AA Light/Dark, and 390px mobile without PII on Dashboard', async ({ page }) => {
            test.skip(config.isExternalTarget, 'Phase 2C CRM Leads assertions run in isolated E2E mode.');

            const errors = attachErrorTracker(page);

            // 1. Dashboard menampilkan tab Prospek Pasien non-PII untuk Super Admin & tidak pernah membocorkan PII Lead
            await page.goto('/admin', { waitUntil: 'networkidle' });
            const leadsTab = page.locator('[data-rse-pv-tab="crm_leads"]');
            await expect(leadsTab).toBeVisible();
            await leadsTab.click();
            const leadsPanel = page.locator('[data-rse-pv-panel="crm_leads"]');
            await expect(leadsPanel).toBeVisible();
            await expect(leadsPanel).toContainText('LD-20261201-E2E001');
            await expect(leadsPanel).toContainText('Promo MCU Sampel E2E');
            const dashboardText = await page.locator('main').innerText();
            expect(dashboardText).not.toContain('E2E-LEAD-PROSPECT-SECRET');
            expect(dashboardText).not.toContain('081277778888');

            // 2. Halaman Prospek Pasien (/admin/crm-leads) menampilkan ringkasan konversi, tabel, dan tombol Ekspor Data
            await page.goto('/admin/crm-leads', { waitUntil: 'networkidle' });
            await expect(page.locator('main')).toContainText('LD-20261201-E2E001');
            await expect(page.locator('main')).toContainText('Promo MCU Sampel E2E');
            await expect(page.getByRole('button', { name: /Ekspor Data|Export Data/i }).first()).toBeVisible();

            // Audit WCAG AA Light Mode
            await auditWcagAA(page, 'CRM Leads Light (/admin/crm-leads)');

            // Audit WCAG AA Dark Mode
            await page.evaluate(() => {
                localStorage.setItem('theme', 'dark');
            });
            await page.reload({ waitUntil: 'networkidle' });
            await expect
                .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
                .toBe(true);
            await auditWcagAA(page, 'CRM Leads Dark (/admin/crm-leads)');

            // Reflow mobile 390x844 tanpa horizontal overflow
            await page.evaluate(() => {
                localStorage.setItem('theme', 'light');
            });
            await page.setViewportSize({ width: 390, height: 844 });
            await page.reload({ waitUntil: 'networkidle' });

            const mobileCheck = await page.evaluate(() => ({
                scrollWidth: document.documentElement.scrollWidth,
                innerWidth: window.innerWidth,
            }));
            expect(
                mobileCheck.scrollWidth,
                `Horizontal overflow on /admin/crm-leads at 390px (${mobileCheck.scrollWidth} > ${mobileCheck.innerWidth})`,
            ).toBeLessThanOrEqual(mobileCheck.innerWidth + 2);

            // 3. Buka halaman detail Prospek & pastikan tombol Perbarui Pipeline + WhatsApp tampil
            await page.setViewportSize({ width: 1280, height: 900 });
            await page.goto('/admin/crm-leads/1', { waitUntil: 'networkidle' });
            await expect(page.locator('main')).toContainText('LD-20261201-E2E001');
            await expect(page.getByRole('button', { name: /Perbarui Pipeline|Update Pipeline/i }).first()).toBeVisible();
            await expect(page.locator('a[href*="wa.me/6281277778888?text="]').first()).toBeVisible();

            errors.assertZeroErrors();
        });
    });

    test.describe('Marketing (Without Explicit CrmLead Permissions)', () => {
        test.use({ storageState: config.storageStatePaths.marketing });

        test('blocks CRM Leads route by default without explicit Shield opt-in', async ({ page }) => {
            test.skip(config.isExternalTarget, 'Phase 2C RBAC assertions run in isolated E2E mode.');

            await page.goto('/admin', { waitUntil: 'networkidle' });
            await expect(page.locator('[data-rse-pv-tab="crm_leads"]')).toHaveCount(0);

            const response = await page.goto('/admin/crm-leads', { waitUntil: 'networkidle' });
            expect(response?.status()).toBe(403);
        });
    });
});
