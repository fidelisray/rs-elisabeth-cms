import { expect, test } from '@playwright/test';
import { getDockerCrossConfig, loadSentinels } from '../support/config';
import {
    attachCrossErrorTracker,
    ensureSuperAdminLoggedIn,
    measureGoto,
} from '../support/helpers';

const cfg = getDockerCrossConfig();

test.describe('02 - CMS Extreme Durability: 500-1000 Rows/Module Tables, Pagination, Search, Soft-Delete/Restore & Exports', () => {
    test('loads all 13 high-volume CMS resource tables cleanly with pagination, search, soft-delete/restore, and CSV/PDF export modals', async ({
        page,
    }) => {
        const sentinels = loadSentinels();
        const errors = attachCrossErrorTracker(page, 'spec02-durability-tables');

        await ensureSuperAdminLoggedIn(page);

        const latencyMetrics: Record<string, number> = {};

        await test.step('1. Sapu seluruh 13 tabel modul CMS di bawah beban 500-1.000 baris/modul + pagination', async () => {
            const resources: Array<{ key: string; path: string; checkPage2: boolean }> = [
                { key: 'news', path: '/admin/news', checkPage2: true },
                { key: 'articles', path: '/admin/articles', checkPage2: true },
                { key: 'promotions', path: '/admin/promotions', checkPage2: true },
                { key: 'promotion_categories', path: '/admin/promotion-categories', checkPage2: false },
                { key: 'banner_promotions', path: '/admin/banner-promotions', checkPage2: true },
                { key: 'facility_services', path: '/admin/facility-services', checkPage2: true },
                { key: 'room_facilities', path: '/admin/room-facilities', checkPage2: true },
                { key: 'online_libraries', path: '/admin/online-libraries', checkPage2: true },
                { key: 'site_themes', path: '/admin/site-themes', checkPage2: true },
                { key: 'feedbacks', path: '/admin/feedbacks/feedback', checkPage2: true },
                { key: 'questionnaires', path: '/admin/questionnaires', checkPage2: true },
                { key: 'crm_leads', path: '/admin/crm-leads', checkPage2: true },
                { key: 'dynamic_form_submissions', path: '/admin/dynamic-form-submissions', checkPage2: true },
            ];

            for (const res of resources) {
                const ms = await measureGoto(page, `${cfg.cmsBaseUrl}${res.path}`);
                latencyMetrics[res.key] = ms;
                await expect(page.locator('table').first()).toBeVisible({ timeout: 20_000 });
                expect(ms, `Table ${res.key} took too long (${ms}ms)`).toBeLessThan(15_000);

                if (res.checkPage2) {
                    const page2Btn = page
                        .locator('nav[aria-label*="Pagination"], nav[aria-label*="Paginasi"], .fi-pagination')
                        .locator('button, a')
                        .filter({ hasText: /^2$/ })
                        .first();
                    if (await page2Btn.isVisible()) {
                        await page2Btn.click();
                        await page.waitForLoadState('networkidle');
                        await expect(page.locator('table tbody tr').first()).toBeVisible();
                    }
                }
            }

            console.log('CMS_TABLE_LATENCY_MS=' + JSON.stringify(latencyMetrics));
        });

        await test.step('2. Pencarian cepat (search) record sentinel di tengah 600-700+ baris', async () => {
            const searchTargets = [
                { path: '/admin/news', query: 'Berita Sentinel Peresmian Gedung', expectText: sentinels.sentinels.news.title_id },
                { path: '/admin/articles', query: 'Panduan Sentinel Kesehatan Jantung', expectText: sentinels.sentinels.article.title_id },
                { path: '/admin/promotions', query: 'Promo Sentinel MCU Jantung', expectText: sentinels.sentinels.promotion.title_id },
                { path: '/admin/feedbacks/feedback', query: sentinels.sentinels.feedback.ticket, expectText: sentinels.sentinels.feedback.ticket },
                { path: '/admin/crm-leads', query: sentinels.sentinels.crm_lead.lead_code, expectText: sentinels.sentinels.crm_lead.lead_code },
            ];

            for (const target of searchTargets) {
                await page.goto(`${cfg.cmsBaseUrl}${target.path}`, { waitUntil: 'networkidle' });
                const searchInput = page.locator('input[type="search"], .fi-ta-search-field input').first();
                await expect(searchInput).toBeVisible();
                await searchInput.fill(target.query);
                await expect(page.locator('table tbody')).toContainText(target.expectText, { timeout: 20_000 });
            }
        });

        await test.step('3. Soft-Delete + Filter Trashed + Super Admin Restore pada 600+ data Berita', async () => {
            await page.goto(`${cfg.cmsBaseUrl}/admin/news`, { waitUntil: 'networkidle' });
            const searchInput = page.locator('input[type="search"], .fi-ta-search-field input').first();
            await searchInput.fill('Berita Rumah Sakit Durabilitas #10');
            await expect(page.locator('table tbody')).toContainText('Berita Rumah Sakit Durabilitas #10', { timeout: 20_000 });

            const targetRow = page.locator('table tbody tr', { hasText: 'Berita Rumah Sakit Durabilitas #10' }).first();
            const editLink = targetRow.locator('a[href*="/edit"]').first();
            await expect(editLink).toBeVisible();
            await editLink.click();
            await page.waitForLoadState('networkidle');

            // Hapus (Soft-Delete) dari halaman Edit Berita.
            const deleteBtn = page.getByRole('button', { name: /^(Hapus|Delete)$/i }).first();
            await expect(deleteBtn).toBeVisible();
            await deleteBtn.click();
            const confirmModal = page.locator('.fi-modal-window:visible').last();
            await expect(confirmModal).toBeVisible();
            await confirmModal.getByRole('button', { name: /^(Hapus|Delete|Ya, hapus|Confirm)$/i }).first().click();
            await page.waitForURL(/\/admin\/news$/, { timeout: 25_000 });
            await page.waitForLoadState('networkidle');

            // Buka Filter UI -> pilih "Hanya yang dihapus" / "Only trashed" -> Terapkan -> pulihkan kembali.
            const filterBtn = page
                .locator('.fi-ta-filter-trigger button, button[aria-label*="Filter"], button[title*="Filter"]')
                .first();
            await expect(filterBtn).toBeVisible();
            await filterBtn.click();
            const trashedSelect = page.locator('select[id*="trashed"]').first();
            await expect(trashedSelect).toBeVisible({ timeout: 10_000 });
            const trashedVal = await trashedSelect.locator('option').evaluateAll((opts) => {
                const match = opts.find((o) => /hanya|only/i.test(o.textContent || '') && o.getAttribute('value') !== '');
                return match ? match.getAttribute('value') : '0';
            });
            await trashedSelect.selectOption(trashedVal ?? '0');
            const applyBtn = page
                .locator('.fi-ta-filters-dialog button[type="submit"], button:has-text("Terapkan"), button:has-text("Apply")')
                .first();
            if (await applyBtn.isVisible().catch(() => false)) {
                await applyBtn.click();
            }
            await page.waitForLoadState('networkidle');
            await page.waitForTimeout(800);
            await filterBtn.click();
            await page.waitForTimeout(400);

            const trashedSearch = page.locator('input[type="search"], .fi-ta-search-field input').first();
            await trashedSearch.fill('Berita Rumah Sakit Durabilitas #10');
            await expect(page.locator('table tbody')).toContainText('Berita Rumah Sakit Durabilitas #10', { timeout: 20_000 });

            const restoreBtn = page
                .locator('table tbody tr', { hasText: 'Berita Rumah Sakit Durabilitas #10' })
                .first()
                .getByRole('button', { name: /Pulihkan|Restore/i })
                .first();
            await expect(restoreBtn).toBeVisible();
            await restoreBtn.click();
            const restoreModal = page.locator('.fi-modal-window:visible').last();
            await expect(restoreModal).toBeVisible();
            await restoreModal.getByRole('button', { name: /Pulihkan|Restore|Konfirmasi|Confirm/i }).first().click();
            await page.waitForLoadState('networkidle');
        });

        await test.step('4. Uji Ekspor CSV & Modal Laporan PDF pada 700 Feedback & 1.000 Kuesioner', async () => {
            // Feedbacks (700 baris): buka modal Laporan PDF & cek Ekspor Data CSV/XLSX
            await page.goto(`${cfg.cmsBaseUrl}/admin/feedbacks/feedback`, { waitUntil: 'networkidle' });
            const fbPdfBtn = page.getByRole('button', { name: /Laporan PDF|PDF Report/i }).first();
            await expect(fbPdfBtn).toBeVisible();
            await fbPdfBtn.click();
            const fbPdfModal = page.locator('.fi-modal-window:visible').last();
            await expect(fbPdfModal).toBeVisible();
            await page.keyboard.press('Escape');
            await expect(fbPdfModal).toBeHidden();

            const fbExportBtn = page.getByRole('button', { name: /Ekspor Data|Export Data/i }).first();
            await expect(fbExportBtn).toBeVisible();
            await fbExportBtn.click();
            const fbExportModal = page.locator('.fi-modal-window:visible').last();
            await expect(fbExportModal).toBeVisible();
            const [fbDownload] = await Promise.all([
                page.waitForEvent('download', { timeout: 45_000 }),
                fbExportModal.getByRole('button', { name: /Ekspor|Export|Unduh|Download/i }).last().click(),
            ]);
            expect(fbDownload.suggestedFilename()).toMatch(/\.(csv|xlsx)$/i);
            await page.waitForLoadState('networkidle');

            // Questionnaires (1.000 baris): buka modal Laporan PDF & uji Ekspor Data
            await page.goto(`${cfg.cmsBaseUrl}/admin/questionnaires`, { waitUntil: 'networkidle' });
            const qPdfBtn = page.getByRole('button', { name: /Laporan PDF|PDF Report/i }).first();
            await expect(qPdfBtn).toBeVisible();
            await qPdfBtn.click();
            const qPdfModal = page.locator('.fi-modal-window:visible').last();
            await expect(qPdfModal).toBeVisible();
            await page.keyboard.press('Escape');
            await expect(qPdfModal).toBeHidden();

            const qExportBtn = page.getByRole('button', { name: /Ekspor Data|Export Data/i }).first();
            await expect(qExportBtn).toBeVisible();
            await qExportBtn.click();
            const qExportModal = page.locator('.fi-modal-window:visible').last();
            await expect(qExportModal).toBeVisible();
            const [qDownload] = await Promise.all([
                page.waitForEvent('download', { timeout: 45_000 }),
                qExportModal.getByRole('button', { name: /Ekspor|Export|Unduh|Download/i }).last().click(),
            ]);
            expect(qDownload.suggestedFilename()).toMatch(/\.(csv|xlsx)$/i);
        });

        errors.assertZeroErrors('spec02');
    });
});
