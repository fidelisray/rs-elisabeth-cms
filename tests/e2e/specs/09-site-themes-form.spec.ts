import { expect, test } from '@playwright/test';
import { attachErrorTracker, auditWcagAA } from '../fixtures/panel';
import { getE2EConfig } from '../support/env';

const config = getE2EConfig();

test.describe('SiteTheme Form UX: Side-by-Side Bilingual, 3s Hover Hints & Upload Helper Text', () => {
    test.use({ storageState: config.storageStatePaths.superAdmin });

    test('renders side-by-side ID/EN fields, exclusive hover hints with 3s auto-hide, upload helper text, 0 roundtrip active toggle, mobile 390px, and WCAG AA', async ({ page }) => {
        const errors = attachErrorTracker(page);

        await page.goto('/admin/site-themes/create', { waitUntil: 'networkidle' });

        // 1. Pastikan tidak ada placeholder Penghapusan, tab bahasa terpisah, tombol CTA, maupun teks teknis lama.
        await expect(page.locator('body')).not.toContainText('Hanya Super Admin yang dapat memulihkannya.');
        await expect(page.locator('body')).not.toContainText('Bawaan preset');
        await expect(page.locator('body')).not.toContainText('reduced motion');
        await expect(page.locator('body')).not.toContainText('Tombol Aksi Popup');
        await expect(page.locator('body')).not.toContainText('Tujuan Tombol');
        await expect(page.locator('body')).not.toContainText('Tautan Tombol');
        await expect(page.locator('body')).not.toContainText('Teks Tombol');
        await expect(page.locator('#greeting-locale-id')).toHaveCount(0);
        await expect(page.locator('input[id$="greeting_cta_label.id"], input[id$="greeting_cta_url"]')).toHaveCount(0);

        // 2. Pastikan field multibahasa ID dan EN tampil berdampingan (side-by-side) pada desktop.
        const titleIdInput = page.locator('input[id$="greeting_title.id"]').first();
        const titleEnInput = page.locator('input[id$="greeting_title.en"]').first();
        await expect(titleIdInput).toBeVisible();
        await expect(titleEnInput).toBeVisible();

        const [titleIdBox, titleEnBox] = await Promise.all([
            titleIdInput.boundingBox(),
            titleEnInput.boundingBox(),
        ]);
        expect(titleIdBox).not.toBeNull();
        expect(titleEnBox).not.toBeNull();
        expect(Math.abs((titleIdBox?.y ?? 0) - (titleEnBox?.y ?? 0))).toBeLessThan(12);
        expect(titleEnBox?.x ?? 0).toBeGreaterThan(titleIdBox?.x ?? 0);

        // 3. Pastikan field unggah gambar memiliki helper text WebP di bawah field dan TANPA ikon info hint.
        const uploadFieldWrapper = page
            .locator('.fi-fo-field')
            .filter({ hasText: /Gambar Ucapan \(Opsional\)|Greeting Image \(Optional\)/i })
            .first();
        await expect(uploadFieldWrapper).toBeVisible();
        await expect(uploadFieldWrapper).toContainText('960x540');
        await expect(uploadFieldWrapper.locator('[data-rse-field-hint="1"]')).toHaveCount(0);

        // 4. Uji perilaku hover hint eksklusif, jeda tutup 3 detik, keyboard, & 0 roundtrip Livewire.
        let livewireRequests = 0;
        const trackLivewire = (req: { url: () => string; method: () => string }): void => {
            if (req.method() === 'POST' && req.url().includes('/livewire') && req.url().includes('/update')) {
                livewireRequests++;
            }
        };
        page.on('request', trackLivewire);

        const allHints = page.locator('[data-rse-field-hint="1"]');
        await expect(allHints).toHaveCount(9);

        // 4a. Pastikan seluruh DOM ID / aria-controls unik dan setiap ikon (i) rapat tepat di sebelah label (<= 24px).
        const desktopLayoutMetrics = await page.evaluate(() => {
            const buttons = Array.from(
                document.querySelectorAll<HTMLElement>('[data-rse-field-hint="1"] button.rse-field-hint-btn'),
            );
            const controlIds = buttons.map((b) => b.getAttribute('aria-controls') ?? '');
            const proximityGaps: Array<{ label: string; gapPx: number }> = [];

            for (const btn of buttons) {
                const labelCtn = btn.closest('.fi-fo-field-label-ctn');
                const labelEl = labelCtn?.querySelector<HTMLElement>('.fi-fo-field-label');
                const circleEl = btn.querySelector<HTMLElement>('.rse-field-hint-circle');
                if (!labelEl || !circleEl) {
                    continue;
                }
                const labelRect = labelEl.getBoundingClientRect();
                const circleRect = circleEl.getBoundingClientRect();
                if (labelRect.width === 0 || circleRect.width === 0) {
                    continue;
                }
                proximityGaps.push({
                    label: btn.getAttribute('aria-label') ?? '',
                    gapPx: Math.round(circleRect.left - labelRect.right),
                });
            }

            return {
                total: buttons.length,
                uniqueControlIds: new Set(controlIds.filter(Boolean)).size,
                proximityGaps,
            };
        });

        expect(desktopLayoutMetrics.uniqueControlIds, 'Every FieldInfoHint must have a unique aria-controls ID').toBe(
            desktopLayoutMetrics.total,
        );
        expect(desktopLayoutMetrics.proximityGaps.length).toBeGreaterThan(0);
        for (const item of desktopLayoutMetrics.proximityGaps) {
            expect(
                item.gapPx,
                `FieldInfoHint ${item.label} must sit tightly next to its label (<= 24px, got ${item.gapPx}px)`,
            ).toBeGreaterThanOrEqual(-4);
            expect(
                item.gapPx,
                `FieldInfoHint ${item.label} must not be pushed to the far right edge (<= 24px, got ${item.gapPx}px)`,
            ).toBeLessThanOrEqual(24);
        }

        const snowHint = page.locator('[data-rse-field-hint="1"]').filter({
            has: page.locator('button[aria-label="Info: Efek Partikel Musiman"], button[aria-label="Info: Seasonal Particle Effect"]'),
        }).first();
        const snowBtn = snowHint.locator('button.rse-field-hint-btn');
        const snowPopover = snowHint.locator('[role="note"]');

        const ornamentHint = page.locator('[data-rse-field-hint="1"]').filter({
            has: page.locator('button[aria-label="Info: Ornamen Tema"], button[aria-label="Info: Theme Ornaments"]'),
        }).first();
        const ornamentBtn = ornamentHint.locator('button.rse-field-hint-btn');
        const ornamentPopover = ornamentHint.locator('[role="note"]');

        await expect(snowBtn).not.toHaveAttribute('title');
        await expect(snowPopover).toBeHidden();
        await expect(ornamentPopover).toBeHidden();

        // Hover ikon pertama -> langsung terbuka di atas ikon, tidak menabrak sidebar, & di dalam viewport.
        await snowBtn.hover();
        await expect(snowBtn).toHaveAttribute('aria-expanded', 'true');
        await expect(snowPopover).toBeVisible();
        await expect(snowPopover).toHaveAttribute('data-placement', 'top');

        const popoverGeometry = await page.evaluate(() => {
            const btn = document.querySelector<HTMLElement>(
                '[data-rse-field-hint="1"] button[aria-label="Info: Efek Partikel Musiman"], [data-rse-field-hint="1"] button[aria-label="Info: Seasonal Particle Effect"]',
            );
            const circle = btn?.querySelector<HTMLElement>('.rse-field-hint-circle');
            const popId = btn?.getAttribute('aria-controls');
            const pop = popId ? document.getElementById(popId) : null;
            const sidebar = document.querySelector<HTMLElement>('.fi-sidebar');
            if (!circle || !pop) {
                return null;
            }
            const c = circle.getBoundingClientRect();
            const p = pop.getBoundingClientRect();
            const s = sidebar ? sidebar.getBoundingClientRect() : null;
            return {
                popLeft: Math.round(p.left),
                popRight: Math.round(p.right),
                popTop: Math.round(p.top),
                popBottom: Math.round(p.bottom),
                circleTop: Math.round(c.top),
                sidebarRight: s ? Math.round(s.right) : 0,
                viewportW: document.documentElement.clientWidth,
            };
        });

        expect(popoverGeometry).not.toBeNull();
        expect(popoverGeometry!.popLeft, 'Open popover must not collide with desktop sidebar').toBeGreaterThanOrEqual(
            popoverGeometry!.sidebarRight,
        );
        expect(popoverGeometry!.popRight, 'Open popover must fit inside viewport right edge').toBeLessThanOrEqual(
            popoverGeometry!.viewportW,
        );
        expect(popoverGeometry!.popTop, 'Open popover must stay inside viewport top edge').toBeGreaterThanOrEqual(0);
        expect(popoverGeometry!.popBottom, 'Top-placed popover must open above the (i) circle').toBeLessThanOrEqual(
            popoverGeometry!.circleTop + 2,
        );

        // Hover ikon kedua -> ikon kedua terbuka dan ikon pertama langsung tertutup (eksklusif 1 hint).
        await ornamentBtn.hover();
        await expect(ornamentBtn).toHaveAttribute('aria-expanded', 'true');
        await expect(ornamentPopover).toBeVisible();
        await expect(snowPopover).toBeHidden();

        // Kursor berpindah ke atas kotak popover -> timer 3 detik ditahan agar teks tetap bisa dibaca.
        await ornamentPopover.hover();
        await page.waitForTimeout(3150);
        await expect(ornamentPopover).toBeVisible();

        // Kursor menjauh -> tetap terbuka saat 1,2 detik, lalu tertutup otomatis setelah 3 detik.
        await page.mouse.move(8, 8);
        await page.waitForTimeout(1200);
        await expect(ornamentPopover).toBeVisible();
        await expect(ornamentPopover).toBeHidden({ timeout: 3000 });
        await expect(ornamentBtn).toHaveAttribute('aria-expanded', 'false');

        // Keyboard focus membuka popover otomatis, Escape menutup seketika, dan Enter membuka kembali.
        await snowBtn.focus();
        await expect(snowPopover).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(snowPopover).toBeHidden();
        await page.keyboard.press('Enter');
        await expect(snowPopover).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(snowPopover).toBeHidden();

        // Toggle is_active tidak memicu request Livewire kosong.
        const activeToggle = page.locator('button[role="switch"][id$="is_active"]').first();
        await expect(activeToggle).toBeVisible();
        await activeToggle.click();
        await page.waitForTimeout(250);

        page.off('request', trackLivewire);
        expect(livewireRequests, 'Hover hints, keyboard hints, and active toggle must trigger 0 Livewire HTTP requests').toBe(0);

        // 5. Audit WCAG AA (axe-core) saat form dan satu popover info terbuka (Light & Dark).
        // Kecualikan trigger DateTimePicker bawaan Filament 5.9 (nested <input> di dalam <button> pada vendor view).
        await snowBtn.hover();
        await expect(snowPopover).toBeVisible();
        await auditWcagAA(page, 'SiteTheme Create Form Light (Desktop with open hover hint)', {
            exclude: ['.fi-fo-date-time-picker-trigger'],
        });

        await page.evaluate(() => {
            document.documentElement.classList.add('dark');
        });
        await page.waitForTimeout(200);
        await auditWcagAA(page, 'SiteTheme Create Form Dark (Desktop with open hover hint)', {
            exclude: ['.fi-fo-date-time-picker-trigger'],
        });

        await page.evaluate(() => {
            document.documentElement.classList.remove('dark');
        });
        await page.keyboard.press('Escape');

        // 6. Audit mobile 390px: field ID/EN menumpuk vertikal, 0 horizontal overflow, & target sentuh >= 44px.
        await page.setViewportSize({ width: 390, height: 844 });
        await page.waitForTimeout(150);

        const [mobileTitleIdBox, mobileTitleEnBox] = await Promise.all([
            titleIdInput.boundingBox(),
            titleEnInput.boundingBox(),
        ]);
        expect(mobileTitleIdBox).not.toBeNull();
        expect(mobileTitleEnBox).not.toBeNull();
        expect(mobileTitleEnBox?.y ?? 0).toBeGreaterThan(mobileTitleIdBox?.y ?? 0);

        const hintButtons = page.locator('[data-rse-field-hint="1"] button.rse-field-hint-btn');
        await hintButtons.nth(1).click();
        await page.waitForTimeout(100);

        const mobileMetrics = await page.evaluate(() => {
            const overflow = document.documentElement.scrollWidth - document.documentElement.clientWidth;
            const boxes = Array.from(
                document.querySelectorAll<HTMLElement>('[data-rse-field-hint="1"] button.rse-field-hint-btn'),
            ).map((btn) => {
                const rect = btn.getBoundingClientRect();

                return { width: Math.round(rect.width), height: Math.round(rect.height) };
            });

            return { overflow, boxes };
        });

        expect(mobileMetrics.overflow, 'Mobile 390px SiteTheme form must not overflow horizontally').toBeLessThanOrEqual(2);
        for (const box of mobileMetrics.boxes) {
            expect(box.width, 'Info hint button width must be >= 44px').toBeGreaterThanOrEqual(44);
            expect(box.height, 'Info hint button height must be >= 44px').toBeGreaterThanOrEqual(44);
        }

        errors.assertZeroErrors();
    });
});
