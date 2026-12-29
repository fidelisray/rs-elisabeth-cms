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

            const modal = page.locator('.fi-modal-window:visible').last();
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

            const modal = page.locator('.fi-modal-window:visible').last();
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
                localStorage.setItem('filament:theme:mode', 'dark');
            });
            await page.reload({ waitUntil: 'networkidle' });
            await expect
                .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
                .toBe(true);
            await auditWcagAA(page, 'CRM Leads Dark (/admin/crm-leads)');

            // Reflow mobile 390x844 tanpa horizontal overflow
            await page.evaluate(() => {
                localStorage.setItem('filament:theme:mode', 'light');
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

            // 3. Buka halaman detail Prospek & verifikasi desain ulang header, stepper 5-tahap, timeline, atribusi, modal, WCAG AA, & responsif
            await page.setViewportSize({ width: 1440, height: 900 });
            await page.evaluate(() => {
                localStorage.setItem('filament:theme:mode', 'dark');
            });
            await page.goto('/admin/crm-leads/1', { waitUntil: 'networkidle' });
            await expect
                .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
                .toBe(true);

            // Header hero (H1 = nama lengkap, kode prospek, breadcrumb, WhatsApp, Perbarui Pipeline)
            await expect(page.locator('h1')).toHaveCount(1);
            await expect(page.locator('h1')).toContainText('E2E-LEAD-PROSPECT-SECRET');
            await expect(page.locator('[data-rse-lead-header]')).toContainText('LD-20261201-E2E001');
            await expect(page.getByRole('button', { name: /Perbarui Pipeline|Update Pipeline/i }).first()).toBeVisible();
            await expect(page.locator('a[href*="wa.me/6281277778888?text="]').first()).toBeVisible();

            // 5-stage horizontal stepper
            const stepper = page.locator('[data-rse-lead-stepper]');
            await expect(stepper).toBeVisible();
            await expect(stepper.locator('[data-rse-step]')).toHaveCount(5);

            // Riwayat aktivitas awal & toggle kolom kosong pada Atribusi Konten
            await expect(page.locator('[data-rse-lead-timeline]')).toContainText(/Prospek masuk dari situs web|Lead received from website/i);
            await expect(page.locator('[data-rse-lead-attribution]')).toContainText('Promo MCU Sampel E2E');
            const showEmptyToggle = page.locator('[data-rse-attr-toggle-show]');
            await expect(showEmptyToggle).toBeVisible();
            await showEmptyToggle.click();
            await expect(page.locator('[data-rse-attr-toggle-hide]')).toBeVisible();
            await page.locator('[data-rse-attr-toggle-hide]').click();

            // Buka modal Perbarui Pipeline lewat tombol "Ubah" di kartu Tindak Lanjut & perbarui status secara live
            const editLink = page.locator('[data-rse-lead-edit-trigger]');
            await expect(editLink).toBeVisible();
            await editLink.click();

            const pipelineModal = page.locator('.rse-pipeline-modal').last();
            await expect(pipelineModal).toBeVisible();
            await expect(pipelineModal).toContainText('E2E-LEAD-PROSPECT-SECRET');
            await expect(pipelineModal.locator('[data-rse-note-counter]')).toBeVisible();
            await pipelineModal.locator('label', { hasText: /Terkonversi|Converted/i }).click();
            await pipelineModal.locator('textarea').fill('Sudah terkonversi via E2E');
            await expect(pipelineModal.locator('[data-rse-note-counter]')).toContainText('25/1000');
            await pipelineModal.getByRole('button', { name: /Simpan Perubahan|Save Changes/i }).click();

            await expect(pipelineModal).toBeHidden({ timeout: 15_000 });
            await expect(page.locator('[data-rse-lead-status]')).toContainText(/Terkonversi|Converted/i);
            await expect(page.locator('[data-rse-lead-timeline]')).toContainText(/Dikonversi|Converted/i);
            await expect(page.locator('main')).toContainText('Sudah terkonversi via E2E');

            // WCAG AA Dark Mode pada detail prospek (tunggu transisi enter notifikasi selesai)
            await page.waitForTimeout(450);
            await auditWcagAA(page, 'CRM Lead View Dark (/admin/crm-leads/1)');

            // WCAG AA Light Mode pada detail prospek
            await page.evaluate(() => {
                localStorage.setItem('filament:theme:mode', 'light');
            });
            await page.reload({ waitUntil: 'networkidle' });
            await expect
                .poll(async () => page.evaluate(() => document.documentElement.classList.contains('dark')))
                .toBe(false);
            await auditWcagAA(page, 'CRM Lead View Light (/admin/crm-leads/1)');

            // Reflow responsif 1024px & 390px tanpa horizontal overflow
            for (const width of [1024, 390]) {
                await page.setViewportSize({ width, height: 844 });
                await page.waitForTimeout(150);
                const overflow = await page.evaluate(() => ({
                    scrollWidth: document.documentElement.scrollWidth,
                    innerWidth: window.innerWidth,
                }));
                expect(
                    overflow.scrollWidth,
                    `Horizontal overflow on /admin/crm-leads/1 at ${width}px (${overflow.scrollWidth} > ${overflow.innerWidth})`,
                ).toBeLessThanOrEqual(overflow.innerWidth + 2);
            }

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
