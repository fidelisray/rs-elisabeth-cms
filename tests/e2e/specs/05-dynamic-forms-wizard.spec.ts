import { expect, test } from '@playwright/test';
import { attachErrorTracker, auditWcagAA } from '../fixtures/panel';
import { getE2EConfig } from '../support/env';

const config = getE2EConfig();

test.describe('Dynamic Forms 4-Step Wizard, Preview & Share QR Modal', () => {
    test.use({ storageState: config.storageStatePaths.marketing });

    test('navigates wizard steps cleanly without Livewire/JS errors', async ({ page }) => {
        const errors = attachErrorTracker(page);

        await page.goto('/admin/dynamic-forms/create', { waitUntil: 'networkidle' });

        // Pastikan 4 langkah wizard terpasang.
        const wizardSteps = page.locator('.fi-sc-wizard-header-step, [role="tablist"] li');
        await expect(wizardSteps).toHaveCount(4);

        const titleInput = page.locator('input[id$="title"]').first();
        const slugInput = page.locator('input[id$="slug"]').first();

        await expect(titleInput).toBeVisible();
        await titleInput.fill('Survei Uji Wizard Playwright');
        await titleInput.blur();
        await expect(slugInput).toHaveValue('survei-uji-wizard-playwright', { timeout: 10_000 });

        // Lanjut ke Step 2 (Section & Pertanyaan).
        const nextBtn = page.locator('.fi-sc-wizard-footer button').filter({ hasText: /Next|Lanjut|Berikutnya/i }).first();
        await expect(nextBtn).toBeVisible();
        await nextBtn.click();

        // Verifikasi repeater daftar section tampil pada Step 2.
        await expect(page.locator('.fi-fo-repeater').first()).toBeVisible({ timeout: 10_000 });

        errors.assertZeroErrors();
    });

    test('manages radio choices with zero Livewire roundtrips, hydrates lazy steps, saves cleanly, and passes mobile 390px + WCAG AA', async ({ page }) => {
        test.skip(
            config.isExternalTarget,
            'Creates a real draft dynamic form; only run against isolated E2E database.',
        );

        const errors = attachErrorTracker(page);
        const uniqueSuffix = Date.now();
        const formSlug = `survei-alpine-perf-${uniqueSuffix}`;

        await page.goto('/admin/dynamic-forms/create', { waitUntil: 'networkidle' });

        // Verifikasi Step 3 & Step 4 ditunda saat awal (lazy) agar payload awal tetap ramping.
        await expect(page.locator('[data-rse-step3-deferred="1"]')).toHaveCount(1);
        await expect(page.locator('[data-rse-step4-deferred="1"]')).toHaveCount(1);

        // Langkah 1: isi judul & slug unik lalu pindah ke Langkah 2.
        const titleInput = page.locator('input[id$="title"]').first();
        const slugInput = page.locator('input[id$="slug"]').first();
        await titleInput.fill(`Survei Uji Performa ${uniqueSuffix}`);
        await slugInput.fill(formSlug);

        const nextBtn = page.locator('.fi-sc-wizard-footer button').filter({ hasText: /Next|Lanjut|Berikutnya/i }).first();
        await nextBtn.click();

        const sectionTitleInput = page.locator('.rse-df-sections-repeater input[id$=".title"]').first();
        const fieldLabelInput = page.locator('[data-df-field-label="1"]').first();
        const fieldTypeSelect = page.locator('[data-df-field-type="1"]').first();

        await expect(sectionTitleInput).toBeVisible({ timeout: 10_000 });
        await sectionTitleInput.fill('Evaluasi Layanan');
        await fieldLabelInput.fill('Bagaimana kepuasan Anda?');

        // Ganti tipe ke Radio (1 partial render scoped hanya untuk field_config).
        await fieldTypeSelect.selectOption('radio');
        const optionEditor = page.locator('[data-rse-option-list-editor="1"]').first();
        await expect(optionEditor).toBeVisible({ timeout: 10_000 });

        // Mulai menghitung request /livewire/update: seluruh interaksi judul, label, dan opsi pilihan wajib 0 roundtrip.
        let livewireUpdateRequests = 0;
        const onRequest = (req: { url: () => string; method: () => string }): void => {
            if (req.method() === 'POST' && req.url().includes('/livewire') && req.url().includes('/update')) {
                livewireUpdateRequests++;
            }
        };
        page.on('request', onRequest);

        const opt0 = optionEditor.locator('[data-rse-opt-label-input="0"]');
        const opt1 = optionEditor.locator('[data-rse-opt-label-input="1"]');
        await opt0.fill('Sangat Puas');
        await opt0.blur();
        await opt1.fill('Puas');
        await opt1.blur();

        // Tambah opsi ke-3 secara instan, pindahkan ke atas, tambah opsi ke-4 lalu hapus.
        const addOptBtn = optionEditor.locator('[data-rse-opt-add="1"]');
        await addOptBtn.click();
        const opt2 = optionEditor.locator('[data-rse-opt-label-input="2"]');
        await expect(opt2).toBeVisible();
        await opt2.fill('Cukup');
        await opt2.blur();

        await optionEditor.locator('.rse-df-opt-row').nth(2).locator('button[aria-label*="atas"], button[aria-label*="up"]').first().click();
        await expect(optionEditor.locator('[data-rse-opt-label-input="1"]')).toHaveValue('Cukup');

        await addOptBtn.click();
        await expect(optionEditor.locator('.rse-df-opt-row')).toHaveCount(4);
        await optionEditor.locator('.rse-df-opt-row').nth(3).locator('button.is-danger').click();
        await expect(optionEditor.locator('.rse-df-opt-row')).toHaveCount(3);

        // Toggle Opsi "Lainnya" harus menampilkan input label secara instan di client (0 roundtrip).
        const allowOtherToggle = page.locator('button[role="switch"][id$="options.allow_other"]').first();
        await allowOtherToggle.click();
        await expect(page.locator('input[id$="options.other_label"]').first()).toBeVisible();

        // Blur judul section & label pertanyaan untuk memicu sync key client-side.
        await sectionTitleInput.blur();
        await fieldLabelInput.blur();

        // Tunggu singkat untuk memastikan tidak ada request tertunda yang meluncur.
        await page.waitForTimeout(300);
        page.off('request', onRequest);
        expect(livewireUpdateRequests, 'Editing section/field labels and radio options must trigger 0 Livewire HTTP requests').toBe(0);

        // Audit WCAG AA pada editor opsi Langkah 2.
        await auditWcagAA(page, 'Dynamic Forms Step 2 Alpine Option Editor', {
            exclude: ['.tiptap', '.ProseMirror'],
        });

        // Audit mobile 390px: zero horizontal overflow & tap target >= 44px pada seluruh tombol editor opsi.
        await page.setViewportSize({ width: 390, height: 844 });
        await page.waitForTimeout(150);

        const mobileMetrics = await page.evaluate(() => {
            const overflow = document.documentElement.scrollWidth - document.documentElement.clientWidth;
            const editorBtns = Array.from(
                document.querySelectorAll<HTMLElement>('[data-rse-option-list-editor="1"] button'),
            ).map((btn) => {
                const rect = btn.getBoundingClientRect();

                return { width: Math.round(rect.width), height: Math.round(rect.height) };
            });

            return { overflow, editorBtns };
        });

        expect(mobileMetrics.overflow, 'Mobile 390px viewport must have no horizontal overflow').toBeLessThanOrEqual(2);
        expect(mobileMetrics.editorBtns.length).toBeGreaterThan(0);
        for (const btn of mobileMetrics.editorBtns) {
            expect(btn.height, 'Mobile option editor buttons must be at least 44px tall').toBeGreaterThanOrEqual(44);
            expect(btn.width, 'Mobile option editor buttons must be at least 44px wide').toBeGreaterThanOrEqual(44);
        }

        // Kembali ke viewport desktop, lanjut Step 2 -> Step 3 (lazy hydration) -> Step 4 (lazy hydration) -> Simpan Draft.
        await page.setViewportSize({ width: 1440, height: 900 });
        await nextBtn.click();
        await expect(page.locator('[data-rse-logic-guide]')).toBeVisible({ timeout: 10_000 });
        await expect(page.locator('[data-rse-logic-flow-map]')).toBeVisible();

        await nextBtn.click();
        await expect(page.locator('[data-rse-step4-loaded="1"]')).toBeVisible({ timeout: 10_000 });
        await expect(page.locator('.fi-sc-wizard-step').nth(3)).toContainText(/Pertanyaan Input:\s*1|Input Questions:\s*1/);

        const submitBtn = page.locator('button[data-rse-df-submit="1"]').first();
        await expect(submitBtn).toBeVisible();
        await Promise.all([
            page.waitForURL((url) => /\/admin\/dynamic-forms\/\d+$/.test(url.pathname), { timeout: 15_000 }),
            submitBtn.click(),
        ]);

        await expect(page.locator('main')).toContainText(`Survei Uji Performa ${uniqueSuffix}`);
        await expect(page.getByRole('button', { name: /Pratinjau Interaktif|Interactive Preview/i }).first()).toBeVisible();
        errors.assertZeroErrors();
    });

    test('opens Share Link & QR Code modal on published dynamic form', async ({ page }) => {
        test.skip(
            config.isExternalTarget,
            'Seeded published dynamic form fixture only exists in isolated E2E mode.',
        );

        const errors = attachErrorTracker(page);

        await page.goto('/admin/dynamic-forms', { waitUntil: 'networkidle' });
        await expect(page.locator('table')).toContainText('Survei Kepuasan E2E');

        // Klik aksi Share / Bagikan pada baris formulir terpublikasi.
        const shareButton = page
            .locator('tbody tr')
            .filter({ hasText: 'Survei Kepuasan E2E' })
            .getByRole('button', { name: /Bagikan|Share|QR/i })
            .first();

        await expect(shareButton).toBeVisible();
        await shareButton.click();

        const modal = page.locator('.fi-modal-window:visible').last();
        await expect(modal).toBeVisible();
        await expect(modal).toContainText('/formulir/survei-kepuasan-e2e');
        await expect(modal.locator('svg, img').first()).toBeVisible();

        errors.assertZeroErrors();
    });
});
