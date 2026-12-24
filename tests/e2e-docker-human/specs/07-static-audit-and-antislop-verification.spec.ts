import { expect, test, type Locator, type Page } from '@playwright/test';
import { getDockerHumanConfig, loadRunState } from '../support/config';
import {
    attachHumanErrorTracker,
    cmsApiJson,
    completeForcePasswordChangeIfNeeded,
    loginToCmsPanel,
    openAuthenticatedContext,
    openTrashedOnlyFilter,
    searchTable,
    setFilamentToggle,
    softDeleteFromEditPage,
    submitCreateForm,
} from '../support/helpers';

const cfg = getDockerHumanConfig();

async function assertFieldInfoHintInteractiveZeroRoundtrip(
    page: Page,
    contextLabel: string,
    scope?: Locator,
): Promise<void> {
    let livewireRequests = 0;
    const onRequest = (req: { method: () => string; url: () => string }): void => {
        if (req.method() === 'POST' && req.url().includes('/livewire') && req.url().includes('/update')) {
            livewireRequests++;
        }
    };

    const root = scope ?? page.locator('main');
    const visibleHints = root.locator('[data-rse-field-hint="1"] >> visible=true');
    const hintCount = await visibleHints.count();
    expect(hintCount, `Expected at least 1 visible FieldInfoHint on ${contextLabel}`).toBeGreaterThan(0);

    page.on('request', onRequest);
    try {
        const firstHint = visibleHints.first();
        const btn = firstHint.locator('button.rse-field-hint-btn').first();
        const note = firstHint.locator('[role="note"]').first();

        await btn.scrollIntoViewIfNeeded();
        await btn.hover();
        await expect(note, `Hover should open FieldInfoHint on ${contextLabel}`).toBeVisible({ timeout: 5_000 });

        await page.mouse.move(4, 4);
        await btn.focus();
        await page.keyboard.press('Escape');
        await expect(note, `Escape should close FieldInfoHint on ${contextLabel}`).toBeHidden({ timeout: 5_000 });

        await page.keyboard.press('Enter');
        await expect(note, `Enter should reopen FieldInfoHint on ${contextLabel}`).toBeVisible({ timeout: 5_000 });

        await page.keyboard.press('Escape');
        await expect(note, `Final Escape should close FieldInfoHint on ${contextLabel}`).toBeHidden({ timeout: 5_000 });
    } finally {
        page.off('request', onRequest);
    }

    expect(livewireRequests, `FieldInfoHint interactions on ${contextLabel} must trigger 0 Livewire roundtrips`).toBe(0);
}

async function assertTrashedRowHasOnlyTrashActions(row: Locator, label: string): Promise<void> {
    await expect(row, `Trashed row must be visible for ${label}`).toBeVisible({ timeout: 15_000 });

    // Tidak boleh ada link Edit / View / Open PDF / WhatsApp di baris Trash.
    await expect(
        row.locator('a[href*="/edit"], a[target="_blank"], a[href^="https://wa.me"]'),
        `Active links must be hidden on trashed row (${label})`,
    ).toHaveCount(0);

    await expect(
        row.getByRole('link', { name: /^(Ubah|Edit|Lihat|View|WhatsApp|Buka PDF|Open PDF)$/i }),
        `Active row action links must be hidden on trashed row (${label})`,
    ).toHaveCount(0);

    await expect(
        row.getByRole('button', {
            name: /^(Ubah|Edit|Lihat|View|WhatsApp|Unduh|Download|Perbarui Pipeline|Pratinjau|Preview|Tampilkan Ulang Modal|Hapus|Delete)$/i,
        }),
        `Active row action buttons must be hidden on trashed row (${label})`,
    ).toHaveCount(0);

    await expect(
        row.getByRole('button', { name: /Pulihkan|Restore/i }).first(),
        `Restore action must remain visible for super_admin (${label})`,
    ).toBeVisible();
    await expect(
        row.getByRole('button', { name: /Hapus selamanya|Hapus permanen|Force delete/i }).first(),
        `ForceDelete action must remain visible for super_admin (${label})`,
    ).toBeVisible();
}

async function restoreRowFromTrashedTable(page: Page, row: Locator): Promise<void> {
    await row.getByRole('button', { name: /Pulihkan|Restore/i }).first().click();
    const modal = page.locator('.fi-modal-window:visible').last();
    await expect(modal).toBeVisible({ timeout: 10_000 });
    await modal.getByRole('button', { name: /Pulihkan|Restore|Konfirmasi|Confirm/i }).first().click();
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(400);
}

test.describe('07 - Verification of static_audit_fixes_plan.md (Static Audit Bagian I & Antislop UI Bagian II A-E)', () => {
    test('Case 7.1: All 11 trashable resources hide active row actions on trashed rows (0 HTTP 404 path) while keeping Restore & ForceDelete', async ({
        browser,
    }) => {
        const state = loadRunState();
        const admin = await openAuthenticatedContext(
            browser,
            cfg.superAdminStatePath,
            cfg.adminEmail,
            cfg.newPassword,
            'spec07-trash-row-actions',
        );
        const { page, errors } = admin;

        try {

        const editDeleteTargets: Array<{
            label: string;
            listPath: string;
            listRegex: RegExp;
            query: string;
        }> = [
            { label: 'Articles', listPath: '/admin/articles', listRegex: /\/admin\/articles$/, query: state.article.titleId },
            { label: 'BannerPromotions', listPath: '/admin/banner-promotions', listRegex: /\/admin\/banner-promotions$/, query: state.banner.titleId },
            { label: 'FacilityServices', listPath: '/admin/facility-services', listRegex: /\/admin\/facility-services$/, query: state.facility.nameId },
            { label: 'News', listPath: '/admin/news', listRegex: /\/admin\/news$/, query: state.news.titleId },
            { label: 'Promotions', listPath: '/admin/promotions', listRegex: /\/admin\/promotions$/, query: state.promoOne.titleId },
            { label: 'RoomFacilities', listPath: '/admin/room-facilities', listRegex: /\/admin\/room-facilities$/, query: state.room.nameId },
            { label: 'SiteThemes', listPath: '/admin/site-themes', listRegex: /\/admin\/site-themes$/, query: state.siteTheme.name },
            { label: 'PromotionCategories', listPath: '/admin/promotion-categories', listRegex: /\/admin\/promotion-categories$/, query: state.promoCategoryMain.nameId },
            { label: 'CrmLeadTopics', listPath: '/admin/crm-lead-topics', listRegex: /\/admin\/crm-lead-topics$/, query: state.crmTopicMain.nameId },
            { label: 'OnlineLibraries', listPath: '/admin/online-libraries', listRegex: /\/admin\/online-libraries$/, query: state.libraryMain.titleId },
        ];

        for (const target of editDeleteTargets) {
            await test.step(`Trash guard check: ${target.label}`, async () => {
                await page.goto(`${cfg.cmsBaseUrl}${target.listPath}`, { waitUntil: 'networkidle' });
                await searchTable(page, target.query);

                const activeRow = page.locator('table tbody tr', { hasText: target.query }).first();
                await expect(activeRow, `Active row for ${target.label} should exist before soft-delete`).toBeVisible({
                    timeout: 15_000,
                });

                await activeRow.locator('a[href*="/edit"]').first().click();
                await page.waitForLoadState('networkidle');
                await softDeleteFromEditPage(page, target.listRegex);

                await openTrashedOnlyFilter(page);
                await searchTable(page, target.query);

                const trashedRow = page.locator('table tbody tr', { hasText: target.query }).first();
                await assertTrashedRowHasOnlyTrashActions(trashedRow, target.label);
                await restoreRowFromTrashedTable(page, trashedRow);
            });
        }

        await test.step('Trash guard check: CrmLeads (soft-delete -> verify hidden View/WhatsApp/Pipeline -> restore)', async () => {
            const leadName = `Prospek Verifikasi Trash ${state.alphaTag}`;
            const created = await cmsApiJson<{ data?: { lead_code?: string } }>('POST', '/api/v1/cms/leads', {
                full_name: leadName,
                phone_number: '081234567890',
                email: `trash.verify.${state.runTag}@example.test`,
                message: 'Pengujian verifikasi tombol Trash dan AuditLog content.restored.',
                source_type: 'general',
                locale: 'id',
            });
            expect(created.status).toBe(201);
            const leadCode = created.json.data?.lead_code ?? '';
            expect(leadCode).not.toBe('');

            await page.goto(`${cfg.cmsBaseUrl}/admin/crm-leads`, { waitUntil: 'networkidle' });
            await searchTable(page, leadCode);

            const activeRow = page.locator('table tbody tr', { hasText: leadCode }).first();
            await expect(activeRow).toBeVisible({ timeout: 15_000 });
            await activeRow.getByRole('button', { name: /^(Hapus|Delete)$/i }).first().click();
            const confirmDel = page.locator('.fi-modal-window:visible').last();
            await expect(confirmDel).toBeVisible({ timeout: 10_000 });
            await confirmDel.getByRole('button', { name: /^(Hapus|Delete|Ya, hapus|Confirm)$/i }).first().click();
            await page.waitForLoadState('networkidle');

            await openTrashedOnlyFilter(page);
            await searchTable(page, leadCode);

            const trashedRow = page.locator('table tbody tr', { hasText: leadCode }).first();
            await assertTrashedRowHasOnlyTrashActions(trashedRow, 'CrmLeads');
            await restoreRowFromTrashedTable(page, trashedRow);
        });

        errors.assertZeroErrors('spec07-case-7.1');
        } finally {
            await admin.context.close();
        }
    });

    test('Case 7.2: AuditLogsPage records CrmLead content.restored with 0 PII, clean subheading, and 0 em dashes', async ({
        browser,
    }) => {
        const state = loadRunState();
        const admin = await openAuthenticatedContext(
            browser,
            cfg.superAdminStatePath,
            cfg.adminEmail,
            cfg.newPassword,
            'spec07-crm-restore-audit',
        );
        const { page, errors } = admin;

        try {
        await page.goto(`${cfg.cmsBaseUrl}/admin/audit-logs`, { waitUntil: 'networkidle' });

        const pageText = await page.locator('main').innerText();
        expect(pageText).toContain('Riwayat permanen');
        expect(pageText).not.toContain('append-only');
        expect(pageText).not.toContain('\u2014');

        await searchTable(page, 'CrmLead');

        const restoredRow = page
            .locator('table tbody tr')
            .filter({ hasText: 'content.restored' })
            .filter({ hasText: 'CrmLead' })
            .first();
        await expect(restoredRow).toBeVisible({ timeout: 15_000 });

        await restoredRow.getByRole('button', { name: /Inspeksi Metadata|Inspect Metadata/i }).first().click();
        const modal = page.locator('.fi-modal-window:visible').last();
        await expect(modal).toBeVisible({ timeout: 10_000 });

        const modalText = await modal.innerText();
        expect(modalText).toContain('crm_leads');
        expect(modalText).toContain('lead_code');
        expect(modalText).not.toContain(state.crmLead.fullName);
        expect(modalText).not.toContain(`Prospek Verifikasi Trash ${state.alphaTag}`);
        expect(modalText).not.toContain('081234567890');
        expect(modalText).not.toContain(`trash.verify.${state.runTag}@example.test`);
        expect(modalText).not.toContain('\u2014');

        await page.keyboard.press('Escape');
        await expect(modal).toBeHidden({ timeout: 5_000 });

        errors.assertZeroErrors('spec07-case-7.2');
        } finally {
            await admin.context.close();
        }
    });

    test('Case 7.3: Staff deactivate/activate/resetPassword via UsersTable & EditUser revokes active session immediately and records AuditLogs without password leaks', async ({
        browser,
    }) => {
        const state = loadRunState();
        const admin = await openAuthenticatedContext(
            browser,
            cfg.superAdminStatePath,
            cfg.adminEmail,
            cfg.newPassword,
            'spec07-staff-security-admin',
        );
        const { page, errors } = admin;

        const viewerCtx = await browser.newContext({
            viewport: cfg.headed ? null : { width: 1280, height: 800 },
            ignoreHTTPSErrors: true,
        });
        const viewerPage = await viewerCtx.newPage();
        const viewerErrors = attachHumanErrorTracker(viewerPage, 'spec07-staff-security-viewer');

        const tempPass1 = `ViewerReset1!${state.runTag}#A`;
        const tempPass2 = `ViewerEdit2!${state.runTag}#B`;

        try {
            // 1. Staf viewer login aktif di Browser Context 2.
            await loginToCmsPanel(viewerPage, state.viewerEmail, state.viewerPassword);
            await completeForcePasswordChangeIfNeeded(viewerPage, state.viewerPassword);
            await expect(viewerPage.locator('h1[data-rse-dashboard-greeting]')).toBeVisible({ timeout: 20_000 });

            // 2. Super Admin nonaktifkan staf lewat UsersTable -> sesi aktif staf langsung terpental ke login.
            await page.goto(`${cfg.cmsBaseUrl}/admin/users`, { waitUntil: 'networkidle' });
            await searchTable(page, state.viewerEmail);
            const row1 = page.locator('table tbody tr', { hasText: state.viewerEmail }).first();
            await expect(row1).toBeVisible({ timeout: 15_000 });

            await row1.getByRole('button', { name: /^(Nonaktifkan|Deactivate)$/i }).first().click();
            const deactivateModal = page.locator('.fi-modal-window:visible').last();
            await expect(deactivateModal).toBeVisible();
            await Promise.all([
                page.waitForResponse((res) => res.url().includes('/livewire') && res.request().method() === 'POST' && res.status() === 200),
                deactivateModal.getByRole('button', { name: /Konfirmasi|Confirm|Nonaktifkan|Deactivate/i }).first().click(),
            ]);
            await expect(deactivateModal).toBeHidden({ timeout: 15_000 });
            await page.waitForLoadState('networkidle');

            await viewerPage.goto(`${cfg.cmsBaseUrl}/admin`, { waitUntil: 'networkidle' });
            expect(viewerPage.url(), 'Deactivated staff active session must be kicked back to /admin/login').toContain('/admin/login');

            // 3. Super Admin aktifkan kembali lewat UsersTable -> staf bisa login normal.
            await page.goto(`${cfg.cmsBaseUrl}/admin/users`, { waitUntil: 'networkidle' });
            await searchTable(page, state.viewerEmail);
            const row2 = page.locator('table tbody tr', { hasText: state.viewerEmail }).first();
            await row2.getByRole('button', { name: /^(Aktifkan|Activate)$/i }).first().click();
            const activateModal = page.locator('.fi-modal-window:visible').last();
            await expect(activateModal).toBeVisible();
            await Promise.all([
                page.waitForResponse((res) => res.url().includes('/livewire') && res.request().method() === 'POST' && res.status() === 200),
                activateModal.getByRole('button', { name: /Konfirmasi|Confirm|Aktifkan|Activate/i }).first().click(),
            ]);
            await expect(activateModal).toBeHidden({ timeout: 15_000 });
            await page.waitForLoadState('networkidle');

            await loginToCmsPanel(viewerPage, state.viewerEmail, state.viewerPassword);
            await expect(viewerPage.locator('h1[data-rse-dashboard-greeting]')).toBeVisible({ timeout: 20_000 });

            // 4. Super Admin klik Reset Password lewat UsersTable -> sesi aktif staf langsung terpental, login "123456" wajib ganti password.
            await page.goto(`${cfg.cmsBaseUrl}/admin/users`, { waitUntil: 'networkidle' });
            await searchTable(page, state.viewerEmail);
            const row3 = page.locator('table tbody tr', { hasText: state.viewerEmail }).first();
            await row3.getByRole('button', { name: /Reset Password/i }).first().click();
            const resetModal = page.locator('.fi-modal-window:visible').last();
            await expect(resetModal).toBeVisible();
            await Promise.all([
                page.waitForResponse((res) => res.url().includes('/livewire') && res.request().method() === 'POST' && res.status() === 200),
                resetModal.getByRole('button', { name: /Konfirmasi|Confirm|Reset/i }).first().click(),
            ]);
            await expect(resetModal).toBeHidden({ timeout: 15_000 });
            await page.waitForLoadState('networkidle');

            await viewerPage.goto(`${cfg.cmsBaseUrl}/admin`, { waitUntil: 'networkidle' });
            expect(viewerPage.url(), 'Staff session must be revoked after UsersTable resetPassword').toContain('/admin/login');

            await loginToCmsPanel(viewerPage, state.viewerEmail, '123456');
            expect(viewerPage.url(), 'Login with K-9 temporary password 123456 must enforce ForcePasswordChange').toContain('/force-password-change');
            await completeForcePasswordChangeIfNeeded(viewerPage, tempPass1);
            await expect(viewerPage.locator('h1[data-rse-dashboard-greeting]')).toBeVisible({ timeout: 20_000 });

            // 5. Jalur EditUser: nonaktifkan -> redirect ke Index & sesi terpental; lalu buka ulang EditUser -> aktifkan + ubah password -> redirect ke Index & wajib ForcePasswordChange.
            await page.goto(`${cfg.cmsBaseUrl}/admin/users`, { waitUntil: 'networkidle' });
            await searchTable(page, state.viewerEmail);
            await page.locator('table tbody tr', { hasText: state.viewerEmail }).first().locator('a[href*="/edit"]').first().click();
            await page.waitForLoadState('networkidle');

            await setFilamentToggle(page, 'is_active', false);
            await submitCreateForm(page, /\/admin\/users$/);

            await viewerPage.goto(`${cfg.cmsBaseUrl}/admin`, { waitUntil: 'networkidle' });
            expect(viewerPage.url(), 'Staff session must be revoked when deactivated via EditUser').toContain('/admin/login');

            await searchTable(page, state.viewerEmail);
            await page.locator('table tbody tr', { hasText: state.viewerEmail }).first().locator('a[href*="/edit"]').first().click();
            await page.waitForLoadState('networkidle');

            await setFilamentToggle(page, 'is_active', true);
            await page.locator('input[type="password"][id*="password"]').first().fill(tempPass2);
            await submitCreateForm(page, /\/admin\/users$/);
            await page.waitForTimeout(400);

            await loginToCmsPanel(viewerPage, state.viewerEmail, tempPass2);
            expect(viewerPage.url(), 'Staff password edited via EditUser must enforce ForcePasswordChange').toContain('/force-password-change');
            await completeForcePasswordChangeIfNeeded(viewerPage, state.viewerPassword);
            await expect(viewerPage.locator('h1[data-rse-dashboard-greeting]')).toBeVisible({ timeout: 20_000 });

            // 6. Verifikasi AuditLogs mencatat seluruh event user.* tanpa kebocoran password.
            await page.goto(`${cfg.cmsBaseUrl}/admin/audit-logs`, { waitUntil: 'networkidle' });
            await searchTable(page, state.viewerEmail);

            const tableBody = page.locator('table tbody');
            await expect(tableBody).toContainText('user.deactivated', { timeout: 15_000 });
            await expect(tableBody).toContainText('user.activated', { timeout: 15_000 });
            await expect(tableBody).toContainText('user.password_reset', { timeout: 15_000 });

            const pwAuditRow = page.locator('table tbody tr', { hasText: 'user.password_reset' }).first();
            await pwAuditRow.getByRole('button', { name: /Inspeksi Metadata|Inspect Metadata/i }).first().click();
            const auditModal = page.locator('.fi-modal-window:visible').last();
            await expect(auditModal).toBeVisible();
            const modalText = await auditModal.innerText();
            expect(modalText).not.toContain('123456');
            expect(modalText).not.toContain(tempPass1);
            expect(modalText).not.toContain(tempPass2);
            expect(modalText).not.toContain('$2y$');
            await page.keyboard.press('Escape');

            viewerErrors.assertZeroErrors('spec07-case-7.3-viewer');
            errors.assertZeroErrors('spec07-case-7.3-admin');
        } finally {
            await viewerCtx.close();
            await admin.context.close();
        }
    });

    test('Case 7.4: Hard Gate 0 em dashes, clean CustomProfile, Hybrid FieldInfoHint forms (Create & Edit), and non-duplicated Export modals', async ({
        browser,
    }) => {
        const state = loadRunState();
        const admin = await openAuthenticatedContext(
            browser,
            cfg.superAdminStatePath,
            cfg.adminEmail,
            cfg.newPassword,
            'spec07-forms-and-copy',
        );
        const { page, errors } = admin;

        try {

        await test.step('1. CustomProfile ID & EN: bebas buzzword "standar enterprise" & 0 em dash', async () => {
            await page.goto(`${cfg.cmsBaseUrl}/admin/profile`, { waitUntil: 'networkidle' });
            const idText = await page.locator('main').innerText();
            expect(idText).toContain('Pemulihan Akses Darurat (CLI)');
            expect(idText).toContain('php artisan app:super-admin:reset-password');
            expect(idText).not.toMatch(/standar enterprise|CLI Break-Glass|\u2014/i);

            const switcher = page.locator('[data-rse-locale-switcher]').first();
            await Promise.all([
                page.waitForLoadState('networkidle'),
                switcher.locator('button[data-locale-option="en"]').click(),
            ]);

            await page.goto(`${cfg.cmsBaseUrl}/admin/profile`, { waitUntil: 'networkidle' });
            const enText = await page.locator('main').innerText();
            expect(enText).toContain('Emergency Access Recovery (CLI)');
            expect(enText).not.toMatch(/enterprise security|CLI Break-Glass|\u2014/i);

            const switcherEn = page.locator('[data-rse-locale-switcher]').first();
            await Promise.all([
                page.waitForLoadState('networkidle'),
                switcherEn.locator('button[data-locale-option="id"]').click(),
            ]);
        });

        await test.step('2. Audit visual semua form Create (0 trash_notice, 0 em dash, 0 helper repetitif, & FieldInfoHint live)', async () => {
            const createForms: Array<{ path: string; checkHint: boolean; forbidden: string[] }> = [
                {
                    path: '/admin/banner-promotions/create',
                    checkHint: false,
                    forbidden: ['Hanya Super Admin yang dapat memulihkannya.', 'Dapat diedit jika diperlukan', 'Klik pada form dan teks akan terisi otomatis', '\u2014'],
                },
                {
                    path: '/admin/news/create',
                    checkHint: true,
                    forbidden: ['Hanya Super Admin yang dapat memulihkannya.', 'Dapat diedit jika diperlukan', 'Klik pada form dan teks akan terisi otomatis', '\u2014'],
                },
                {
                    path: '/admin/articles/create',
                    checkHint: true,
                    forbidden: ['Hanya Super Admin yang dapat memulihkannya.', 'Dapat diedit jika diperlukan', '\u2014'],
                },
                {
                    path: '/admin/promotions/create',
                    checkHint: true,
                    forbidden: ['Hanya Super Admin yang dapat memulihkannya.', 'Tanggal berakhir kosong:', 'Dapat diedit jika diperlukan', '\u2014'],
                },
                {
                    path: '/admin/facility-services/create',
                    checkHint: true,
                    forbidden: [
                        'Hanya Super Admin yang dapat memulihkannya.',
                        'Penjelasan fasilitas secara singkat dan padat',
                        'otomatis menggunakan nomor resmi Customer Service rumah sakit',
                        'Dapat diedit jika diperlukan',
                        '\u2014',
                    ],
                },
                {
                    path: '/admin/room-facilities/create',
                    checkHint: true,
                    forbidden: ['Hanya Super Admin yang dapat memulihkannya.', 'Dapat diedit jika diperlukan', 'Nama Fasilitas \u2014', 'Spesifikasi \u2014', '\u2014'],
                },
                {
                    path: '/admin/online-libraries/create',
                    checkHint: false,
                    forbidden: ['Hanya Super Admin yang dapat memulihkannya.', 'Dapat diedit jika diperlukan', '\u2014'],
                },
                {
                    path: '/admin/site-themes/create',
                    checkHint: true,
                    forbidden: ['Hanya Super Admin yang dapat memulihkannya.', 'Status Optimasi WebP', '\u2014'],
                },
                {
                    path: '/admin/promotion-categories/create',
                    checkHint: true,
                    forbidden: ['Hanya kategori aktif yang ditampilkan', '\u2014'],
                },
                {
                    path: '/admin/crm-lead-topics/create',
                    checkHint: true,
                    forbidden: ['Identifier unik untuk API', 'Hanya topik aktif yang muncul', '\u2014'],
                },
                {
                    path: '/admin/users/create',
                    checkHint: true,
                    forbidden: ['\u2014'],
                },
            ];

            for (const form of createForms) {
                await page.goto(`${cfg.cmsBaseUrl}${form.path}`, { waitUntil: 'networkidle' });
                const body = await page.locator('main').innerText();
                for (const bad of form.forbidden) {
                    expect(body, `Forbidden string "${bad}" must not appear on ${form.path}`).not.toContain(bad);
                }
                if (form.checkHint) {
                    await assertFieldInfoHintInteractiveZeroRoundtrip(page, form.path);
                }
            }

            // Promotion Create: pastikan checkbox pengaman confirm_no_end_date tetap hadir.
            await page.goto(`${cfg.cmsBaseUrl}/admin/promotions/create`, { waitUntil: 'networkidle' });
            await expect(page.locator('input[type="checkbox"][id*="confirm_no_end_date"]').first()).toBeVisible();

            // RoomFacility Create: buka 1 item Repeater Fasilitas Utama untuk memverifikasi label bersih tanpa em dash.
            await page.goto(`${cfg.cmsBaseUrl}/admin/room-facilities/create`, { waitUntil: 'networkidle' });
            await page.getByRole('button', { name: /\+ Tambah Fasilitas Utama/i }).first().click();
            await page.waitForTimeout(300);
            const roomBody = await page.locator('main').innerText();
            expect(roomBody).toContain('Nama Fasilitas (Indonesia)');
            expect(roomBody).toContain('Nama Fasilitas (English)');
            expect(roomBody).toContain('Spesifikasi (Indonesia, Opsional)');
            expect(roomBody).toContain('Spesifikasi (English, Opsional)');
            expect(roomBody).not.toContain('\u2014');
        });

        await test.step('3. Mode Edit konten bergambar: 1 baris helper WebP & 0 Status Optimasi WebP', async () => {
            await page.goto(`${cfg.cmsBaseUrl}/admin/articles`, { waitUntil: 'networkidle' });
            await searchTable(page, state.article.titleId);
            await page.locator('table tbody tr', { hasText: state.article.titleId }).first().locator('a[href*="/edit"]').first().click();
            await page.waitForLoadState('networkidle');

            const editBody = await page.locator('main').innerText();
            expect(editBody).toContain('Otomatis dikonversi ke WebP saat disimpan');
            expect(editBody).not.toContain('Status Optimasi WebP');
            expect(editBody).not.toContain('Gambar tersimpan sudah berformat WebP teroptimasi.');
            expect(editBody).not.toContain('Hanya Super Admin yang dapat memulihkannya.');
        });

        await test.step('4. Modal Ekspor (Feedbacks, Questionnaires, CrmLeads, DynamicFormSubmissions): 0 em dash & 0 notice duplikat', async () => {
            const exportPages = [
                { path: '/admin/feedbacks/feedback', expectRec: true },
                { path: '/admin/questionnaires', expectRec: true },
                { path: '/admin/crm-leads', expectRec: false },
                { path: '/admin/dynamic-form-submissions', expectRec: true },
            ];

            for (const item of exportPages) {
                await page.goto(`${cfg.cmsBaseUrl}${item.path}`, { waitUntil: 'networkidle' });
                await page.getByRole('button', { name: /Ekspor Data|Export Data/i }).first().click();
                const modal = page.locator('.fi-modal-window:visible').last();
                await expect(modal).toBeVisible({ timeout: 10_000 });

                const modalText = await modal.innerText();
                expect(modalText, `Export modal on ${item.path} must contain 0 em dashes`).not.toContain('\u2014');
                if (item.expectRec) {
                    expect(modalText).toContain('Excel (.xlsx) (Direkomendasikan)');
                }

                await page.keyboard.press('Escape');
                await expect(modal).toBeHidden({ timeout: 5_000 });
            }
        });

        errors.assertZeroErrors('spec07-case-7.4');
        } finally {
            await admin.context.close();
        }
    });

    test('Case 7.5: Dynamic Forms Wizard Step 1-4 shows FieldInfoHint, collapsed Step 3 guide (<details> 44px), and zero dev jargon', async ({
        browser,
    }) => {
        const admin = await openAuthenticatedContext(
            browser,
            cfg.superAdminStatePath,
            cfg.adminEmail,
            cfg.newPassword,
            'spec07-wizard-antislop',
        );
        const { page, errors } = admin;

        try {
        await page.goto(`${cfg.cmsBaseUrl}/admin/dynamic-forms/create`, { waitUntil: 'networkidle' });

        // Step 1: FieldInfoHint pada slug & locale
        await assertFieldInfoHintInteractiveZeroRoundtrip(page, 'Wizard Step 1');
        await page.locator('input[id$="title"]').first().fill('Uji Visual Wizard Bersih');
        await page.locator('input[id$="slug"]').first().fill('uji-visual-wizard-bersih');
        await page.getByRole('button', { name: /Selanjutnya|Berikutnya|Next/i }).first().click();
        await page.waitForTimeout(500);

        // Step 2: isi 1 bagian & 1 pertanyaan lalu lanjut ke Step 3
        await page.locator('input[placeholder*="Data Kunjungan"]').first().fill('Bagian Utama');
        await page.locator('input[data-df-field-label="1"]').first().fill('Pertanyaan Contoh');
        await page.getByRole('button', { name: /Selanjutnya|Berikutnya|Next/i }).first().click();

        // Step 3: <details> tertutup default, <summary> >= 44px, klik membuka 3 kartu bersih
        const details = page.locator('[data-rse-logic-guide] details').first();
        const summary = page.locator('[data-rse-logic-guide] summary').first();
        await expect(details).toBeVisible({ timeout: 15_000 });

        const beforeState = await details.evaluate((el) => el.hasAttribute('open'));
        expect(beforeState, 'Step 3 logic guide <details> must start collapsed').toBe(false);

        const summaryBox = await summary.boundingBox();
        expect(Math.round(summaryBox?.height ?? 0), 'Step 3 guide <summary> must be >= 44px tall').toBeGreaterThanOrEqual(44);

        await summary.click();
        const afterOpen = await details.evaluate((el) => el.hasAttribute('open'));
        expect(afterOpen, 'Clicking Step 3 guide <summary> must expand <details>').toBe(true);

        const step3Text = await page.locator('main').innerText();
        expect(step3Text).toContain('1. Tampil / Sembunyi Pertanyaan');
        expect(step3Text).not.toContain('Level Pertanyaan');
        expect(step3Text).not.toContain('Level Halaman');
        expect(step3Text).not.toContain('\u2014');

        await summary.click();
        expect(await details.evaluate((el) => el.hasAttribute('open'))).toBe(false);

        // Step 4: bebas jargon teknis respondent_key / backend / aktif di API
        await page.getByRole('button', { name: /Selanjutnya|Berikutnya|Next/i }).first().click();
        await page.locator('[data-rse-step4-loaded="1"]').waitFor({ state: 'visible', timeout: 15_000 });

        const step4Text = await page.locator('main').innerText();
        expect(step4Text).not.toContain('respondent_key');
        expect(step4Text).not.toContain('backend');
        expect(step4Text).not.toContain('aktif di API');
        expect(step4Text).not.toContain('\u2014');

        await assertFieldInfoHintInteractiveZeroRoundtrip(page, 'Wizard Step 4', page.locator('[data-rse-step4-loaded="1"]').locator('..'));
        errors.assertZeroErrors('spec07-case-7.5');
        } finally {
            await admin.context.close();
        }
    });

    test('Case 7.6: Dashboard Buat Konten focus ring (2px solid) and Mobile 390x844 locale switcher tap targets (>= 44x44px, 0 overflow)', async ({
        browser,
    }) => {
        const admin = await openAuthenticatedContext(
            browser,
            cfg.superAdminStatePath,
            cfg.adminEmail,
            cfg.newPassword,
            'spec07-a11y-and-mobile',
        );
        const { page, errors } = admin;

        try {

        // 1. Desktop: focus ring pada dropdown + Buat Konten (.rse-create-menu-item:focus-visible)
        const trigger = page.locator('[data-rse-create-content-trigger]').first();
        await expect(trigger).toBeVisible();
        await trigger.click();
        await page.keyboard.press('Tab');

        const focusStyle = await page.evaluate(() => {
            const el = document.activeElement;
            if (!el) return null;
            const cs = getComputedStyle(el);
            return {
                className: el.className,
                outlineStyle: cs.outlineStyle,
                outlineWidth: cs.outlineWidth,
                cursor: cs.cursor,
            };
        });
        expect(focusStyle?.className).toContain('rse-create-menu-item');
        expect(focusStyle?.outlineStyle).toBe('solid');
        expect(parseFloat(focusStyle?.outlineWidth ?? '0'), `Expected visible outline width >= 1.5px (got ${focusStyle?.outlineWidth})`).toBeGreaterThanOrEqual(1.5);
        expect(focusStyle?.cursor).toBe('pointer');

        await page.keyboard.press('Escape');

        // 2. Mobile 390x844 pada context terpisah agar tidak mengubah ukuran jendela desktop headed.
        const mobileCtx = await browser.newContext({
            storageState: cfg.superAdminStatePath,
            viewport: { width: 390, height: 844 },
            ignoreHTTPSErrors: true,
        });
        const mobilePage = await mobileCtx.newPage();
        const mobileErrors = attachHumanErrorTracker(mobilePage, 'spec07-mobile-390');

        try {
            await mobilePage.goto(`${cfg.cmsBaseUrl}/admin`, { waitUntil: 'networkidle' });
            await expect(mobilePage.locator('h1[data-rse-dashboard-greeting]')).toBeVisible({ timeout: 20_000 });

            const metrics = await mobilePage.evaluate(() => {
                const overflow = document.documentElement.scrollWidth - document.documentElement.clientWidth;
                const buttons = Array.from(document.querySelectorAll('.rse-locale-btn')).map((btn) => {
                    const r = btn.getBoundingClientRect();
                    return {
                        label: btn.textContent?.trim() ?? '',
                        width: Math.round(r.width),
                        height: Math.round(r.height),
                    };
                });
                return { overflow, buttons };
            });

            expect(metrics.overflow, 'Mobile 390px dashboard must have 0 horizontal overflow').toBeLessThanOrEqual(2);
            expect(metrics.buttons.length).toBeGreaterThanOrEqual(2);
            for (const b of metrics.buttons) {
                expect(b.width, `Mobile locale button ${b.label} width must be >= 44px`).toBeGreaterThanOrEqual(44);
                expect(b.height, `Mobile locale button ${b.label} height must be >= 44px`).toBeGreaterThanOrEqual(44);
            }

            // Uji klik switcher EN -> ID langsung di viewport mobile 390x844.
            await Promise.all([
                mobilePage.waitForLoadState('networkidle'),
                mobilePage.locator('.rse-locale-btn[data-locale-option="en"]').first().click(),
            ]);
            await expect(mobilePage.locator('h1[data-rse-dashboard-greeting]')).toContainText(/Good /i);

            await Promise.all([
                mobilePage.waitForLoadState('networkidle'),
                mobilePage.locator('.rse-locale-btn[data-locale-option="id"]').first().click(),
            ]);
            await expect(mobilePage.locator('h1[data-rse-dashboard-greeting]')).toContainText(/Selamat /i);

            mobileErrors.assertZeroErrors('spec07-case-7.6-mobile');
        } finally {
            await mobileCtx.close();
        }

        errors.assertZeroErrors('spec07-case-7.6-desktop');
        } finally {
            await admin.context.close();
        }
    });

    test('Case 7.7: Non-technical copywriting, Tema/QR Code glossary, and FieldInfoHint inline proximity/unique Repeater IDs across modules (ID & EN)', async ({
        browser,
    }) => {
        const state = loadRunState();
        const admin = await openAuthenticatedContext(
            browser,
            cfg.superAdminStatePath,
            cfg.adminEmail,
            cfg.newPassword,
            'spec07-non-technical-copy',
        );
        const { page, errors } = admin;

        try {
            const assertInlineProximityAndUniqueIds = async (label: string): Promise<number> => {
                const m = await page.evaluate(() => {
                    const buttons = Array.from(
                        document.querySelectorAll<HTMLElement>('[data-rse-field-hint="1"] button.rse-field-hint-btn'),
                    );
                    const ids = buttons.map((b) => b.getAttribute('aria-controls') ?? '');
                    const gaps: number[] = [];
                    for (const btn of buttons) {
                        const ctn = btn.closest('.fi-fo-field-label-ctn');
                        const lbl = ctn?.querySelector<HTMLElement>('.fi-fo-field-label');
                        const circle = btn.querySelector<HTMLElement>('.rse-field-hint-circle');
                        if (!lbl || !circle) continue;
                        const lr = lbl.getBoundingClientRect();
                        const cr = circle.getBoundingClientRect();
                        if (lr.width === 0 || cr.width === 0) continue;
                        gaps.push(Math.round(cr.left - lr.right));
                    }
                    return { total: buttons.length, unique: new Set(ids.filter(Boolean)).size, gaps };
                });
                expect(m.unique, `${label}: all aria-controls IDs must be unique`).toBe(m.total);
                for (const g of m.gaps) {
                    expect(g, `${label}: FieldInfoHint must sit inline next to label (<= 24px, got ${g}px)`).toBeLessThanOrEqual(24);
                }
                return m.total;
            };

            // 1. PromotionCategories Create (ID & EN)
            await page.goto(`${cfg.cmsBaseUrl}/admin/promotion-categories/create`, { waitUntil: 'networkidle' });
            await assertInlineProximityAndUniqueIds('PromotionCategories');
            const slugHintBtn = page.locator('[data-rse-field-hint="1"] button[aria-label*="Slug"]').first();
            await slugHintBtn.hover();
            const slugNote = page.locator('[data-rse-field-hint="1"] [role="note"] >> visible=true').first();
            await expect(slugNote).toContainText('Otomatis dibuat dari nama kategori dan dipakai sebagai link filter promo di website.');
            await expect(slugNote).not.toContainText('parameter URL filter');

            // 2. Promotions Create (placeholder varian bebas "fallback ke ID")
            await page.goto(`${cfg.cmsBaseUrl}/admin/promotions/create`, { waitUntil: 'networkidle' });
            await assertInlineProximityAndUniqueIds('Promotions');
            await page.getByRole('button', { name: /Tambah Item Harga|Add Price Item/i }).first().click();
            await expect(page.locator('input[placeholder="Opsional (pakai bahasa ID jika kosong)"]').first()).toBeVisible({ timeout: 10_000 });
            await expect(page.locator('input[placeholder*="fallback"]')).toHaveCount(0);

            // 3. FacilityServices Create (bebas "Call to Action (CTA)" & 6 simetris ID/EN)
            await page.goto(`${cfg.cmsBaseUrl}/admin/facility-services/create`, { waitUntil: 'networkidle' });
            expect(await assertInlineProximityAndUniqueIds('FacilityServices')).toBe(6);
            const facText = await page.locator('main').innerText();
            expect(facText).toContain('Atribut Umum & Tombol Aksi');
            expect(facText).not.toContain('Call to Action (CTA)');

            // 4. CrmLeadTopics Create
            await page.goto(`${cfg.cmsBaseUrl}/admin/crm-lead-topics/create`, { waitUntil: 'networkidle' });
            await assertInlineProximityAndUniqueIds('CrmLeadTopics');
            const topicHintBtn = page.locator('[data-rse-field-hint="1"] button[aria-label*="Slug"]').first();
            await topicHintBtn.hover();
            const topicNote = page.locator('[data-rse-field-hint="1"] [role="note"] >> visible=true').first();
            await expect(topicNote).toContainText('Otomatis dibuat dari nama topik untuk menandai kategori prospek di website.');

            // 5. RoomFacilities Create + 2 Repeater rows (9 unique IDs & exclusive cross-row hover)
            await page.goto(`${cfg.cmsBaseUrl}/admin/room-facilities/create`, { waitUntil: 'networkidle' });
            const addMainBtn = page.getByRole('button', { name: /\+ Tambah Fasilitas Utama|Add Primary Facility/i }).first();
            const hlBtns = page.locator('[data-rse-field-hint="1"] button[aria-label*="Highlight Fasilitas"]');
            await addMainBtn.scrollIntoViewIfNeeded();
            await addMainBtn.click();
            await expect(hlBtns).toHaveCount(1, { timeout: 15_000 });
            await addMainBtn.click();
            await expect(hlBtns).toHaveCount(2, { timeout: 15_000 });
            expect(await assertInlineProximityAndUniqueIds('RoomFacilities + 2 Repeater rows')).toBe(9);
            await hlBtns.nth(0).hover();
            await expect(page.locator('[data-rse-field-hint="1"] button[aria-expanded="true"]')).toHaveCount(1);
            await hlBtns.nth(1).hover();
            await expect(page.locator('[data-rse-field-hint="1"] button[aria-expanded="true"]')).toHaveCount(1);

            // 6. ContentPreviewAction modal pada halaman EditArticle (bebas rs-elisabeth-web, bertoken, WEB_FRONTEND_*)
            await page.goto(`${cfg.cmsBaseUrl}/admin/articles`, { waitUntil: 'networkidle' });
            await searchTable(page, state.article.titleId);
            const artRow = page.locator('table tbody tr', { hasText: state.article.titleId }).first();
            await artRow.locator('a[href*="/edit"]').first().click();
            await page.waitForLoadState('networkidle');
            await page.getByRole('button', { name: /Pratinjau di Web|Preview on Web/i }).first().click();
            const previewModal = page.locator('.fi-modal-window:visible').last();
            await expect(previewModal).toBeVisible({ timeout: 10_000 });
            const previewText = await previewModal.innerText();
            expect(previewText).toContain('Buka pratinjau halaman di website publik');
            expect(previewText).not.toMatch(/rs-elisabeth-web|bertoken|WEB_FRONTEND_PUBLIC_URL|WEB_FRONTEND_PREVIEW_SECRET|Token Pratinjau/i);
            await page.keyboard.press('Escape');
            await expect(previewModal).toBeHidden({ timeout: 5_000 });

            // 7. SiteThemes (glosarium Tema, bebas Nama Kampanye & campaign_version)
            await page.goto(`${cfg.cmsBaseUrl}/admin/site-themes`, { waitUntil: 'networkidle' });
            const themesHeaderText = await page.locator('table thead').innerText();
            expect(themesHeaderText).toContain('Nama Tema');
            expect(themesHeaderText).not.toContain('Nama Kampanye');

            await page.getByRole('button', { name: /Kembali ke Tema Default|Reset to Default Theme/i }).first().click();
            const resetThemeModal = page.locator('.fi-modal-window:visible').last();
            await expect(resetThemeModal).toBeVisible({ timeout: 10_000 });
            const resetThemeText = await resetThemeModal.innerText();
            expect(resetThemeText).toContain('Jadwal tema mendatang');
            expect(resetThemeText).not.toContain('Jadwal kampanye');
            await page.keyboard.press('Escape');
            await expect(resetThemeModal).toBeHidden({ timeout: 5_000 });

            await searchTable(page, state.siteTheme.name);
            const themeRow = page.locator('table tbody tr', { hasText: state.siteTheme.name }).first();
            await themeRow.getByRole('button', { name: /Tampilkan Ulang Modal|Show Popup Again/i }).first().click();
            const bumpModal = page.locator('.fi-modal-window:visible').last();
            await expect(bumpModal).toBeVisible({ timeout: 10_000 });
            const bumpText = await bumpModal.innerText();
            expect(bumpText).toContain('popup ucapan');
            expect(bumpText).not.toMatch(/campaign_version|menutup modal ucapan|versi kampanye/i);
            await page.keyboard.press('Escape');
            await expect(bumpModal).toBeHidden({ timeout: 5_000 });

            // 8. DynamicForms (Tautan & QR Code, Share modal bebas kode mentah & jargon cetak, View bebas Konfigurasi Teknis, Analytics bebas field_key & enum mentah)
            await page.goto(`${cfg.cmsBaseUrl}/admin/dynamic-forms`, { waitUntil: 'networkidle' });
            await searchTable(page, state.dynamicForm.title);
            const dfRow = page.locator('table tbody tr', { hasText: state.dynamicForm.title }).first();
            const shareBtn = dfRow.getByRole('button', { name: /Tautan & QR Code|Link & QR Code/i }).first();
            await expect(shareBtn).toBeVisible({ timeout: 10_000 });
            await shareBtn.click();
            const shareModal = page.locator('.fi-modal-window:visible').last();
            await expect(shareModal).toBeVisible({ timeout: 10_000 });
            const shareText = await shareModal.innerText();
            expect(shareText).toContain('Alamat Halaman Web');
            expect(shareText).toContain('Tercatat sebagai sumber Website.');
            expect(shareText).toContain('Tercatat sebagai sumber QR Code.');
            expect(shareText).toContain('Siap cetak untuk poster atau kartu.');
            expect(shareText).not.toMatch(/meta noindex|WEB_FRONTEND_PUBLIC_URL|WEB_FRONTEND_WEBHOOK_URL|Kode QR|web_public|qr_barcode|Quiet Zone|Path Web Publik/i);
            await page.keyboard.press('Escape');
            await expect(shareModal).toBeHidden({ timeout: 5_000 });

            const analyticsHref = await dfRow
                .getByRole('link', { name: /Analitik|Analytics/i })
                .first()
                .getAttribute('href');
            expect(analyticsHref).toBeTruthy();
            const viewDfUrl = (analyticsHref ?? '').replace(/\/analytics\/?$/, '');
            await page.goto(viewDfUrl.startsWith('http') ? viewDfUrl : `${cfg.cmsBaseUrl}${viewDfUrl}`, {
                waitUntil: 'networkidle',
            });
            const viewDfText = await page.locator('main').innerText();
            expect(viewDfText).toContain('Pengaturan Formulir');
            expect(viewDfText).toContain('Alamat Halaman Web');
            expect(viewDfText).not.toMatch(/Konfigurasi Teknis|Prefiks Tiket|\bPath Web\b/i);

            await page.getByRole('link', { name: /Ringkasan & Analitik|Summary & Analytics|Analitik|Analytics/i }).first().click();
            await page.waitForLoadState('networkidle');
            const analyticsText = await page.locator('main').innerText();
            expect(analyticsText).toContain('Semua Versi (Gabung pertanyaan yang sama)');
            expect(analyticsText).not.toMatch(/field_key|\(PUBLISHED\)|\(DRAFT\)|Web Frontend/i);

            // 8b. DynamicFormSubmissions detail menampilkan "Website" (bukan "web_public")
            await page.goto(`${cfg.cmsBaseUrl}/admin/dynamic-form-submissions`, { waitUntil: 'networkidle' });
            const subViewLink = page.locator('table tbody tr a[href*="/admin/dynamic-form-submissions/"]').first();
            if (await subViewLink.isVisible().catch(() => false)) {
                await subViewLink.click();
                await page.waitForLoadState('networkidle');
                const subText = await page.locator('main').innerText();
                expect(subText).toContain('Website');
                expect(subText).not.toMatch(/\bweb_public\b|\bqr_barcode\b|Kunci Arsip/i);
            }

            // 9. Feedback detail (Sumber: Website, 0 web_public), modal Tindak Lanjut Keluhan Pasien ringkas, & Export/PDF modals non-IT
            await page.goto(`${cfg.cmsBaseUrl}/admin/feedbacks/feedback`, { waitUntil: 'networkidle' });
            await page.getByRole('button', { name: /Ekspor Data|Export Data/i }).first().click();
            const fbExportModal = page.locator('.fi-modal-window:visible').last();
            await expect(fbExportModal).toBeVisible({ timeout: 10_000 });
            const fbExportText = await fbExportModal.innerText();
            expect(fbExportText).toContain('tanpa data pribadi pasien');
            expect(fbExportText).not.toContain('tanpa PII');
            await page.keyboard.press('Escape');
            await expect(fbExportModal).toBeHidden({ timeout: 5_000 });

            const fbDetailLink = page.locator('table tbody tr a[href*="/admin/feedbacks/feedback/"]').first();
            if (await fbDetailLink.isVisible().catch(() => false)) {
                await fbDetailLink.click();
                await page.waitForLoadState('networkidle');
                const fbDetailText = await page.locator('main').innerText();
                expect(fbDetailText).toContain('Website');
                expect(fbDetailText).not.toMatch(/\bweb_public\b|\bqr_barcode\b/i);

                const followUpTrigger = page.getByRole('button', { name: /Tindak lanjut|Follow Up/i }).first();
                await expect(followUpTrigger).toBeVisible({ timeout: 10_000 });
                await followUpTrigger.click();
                const followUpModal = page.locator('.rse-feedback-modal').last();
                await expect(followUpModal).toBeVisible({ timeout: 10_000 });
                const followUpInitial = await followUpModal.innerText();
                expect(followUpInitial).toMatch(/Otomatis \d+ jam sejak tiket masuk \(dapat diubah manual\)\./);
                expect(followUpInitial).toContain('Opsional untuk perubahan status Baru atau Diproses.');
                expect(followUpInitial).not.toContain('Hanya terlihat oleh Super Admin');

                await followUpModal.locator('label', { hasText: /Selesai|Resolved/i }).first().click();
                await expect(followUpModal).toContainText('Wajib diisi sebagai ringkasan atau catatan penyelesaian.', { timeout: 10_000 });
                await expect(followUpModal).not.toContainText('minimal 3 karakter');
                await expect(followUpModal).not.toContainText('Hanya terlihat oleh Super Admin');
                await page.keyboard.press('Escape');
                await expect(followUpModal).toBeHidden({ timeout: 5_000 });
            }

            await page.goto(`${cfg.cmsBaseUrl}/admin/questionnaires`, { waitUntil: 'networkidle' });
            await page.getByRole('button', { name: /Impor Baseline|Import Baseline/i }).first().click();
            const baselineModal = page.locator('.fi-modal-window:visible').last();
            await expect(baselineModal).toBeVisible({ timeout: 10_000 });
            const baselineText = await baselineModal.innerText();
            expect(baselineText).toContain('Prioritas Data Langsung');
            expect(baselineText).not.toContain('Prioritas Live-First');
            await page.keyboard.press('Escape');
            await expect(baselineModal).toBeHidden({ timeout: 5_000 });

            // 10. Doctors Sync modal (dari SIMRS, bebas API internal RS)
            await page.goto(`${cfg.cmsBaseUrl}/admin/doctors`, { waitUntil: 'networkidle' });
            const syncBtn = page.getByRole('button', { name: /Sinkronisasi Data Dokter|Sync Doctor Data/i }).first();
            if (await syncBtn.isVisible().catch(() => false)) {
                await syncBtn.click();
                const syncModal = page.locator('.fi-modal-window:visible').last();
                await expect(syncModal).toBeVisible({ timeout: 10_000 });
                const syncText = await syncModal.innerText();
                expect(syncText).toContain('dari SIMRS');
                expect(syncText).not.toContain('API internal RS');
                await page.keyboard.press('Escape');
                await expect(syncModal).toBeHidden({ timeout: 5_000 });
            }

            // 11. Cek parity EN pada PromotionCategories lalu kembalikan ke ID
            await page.goto(`${cfg.cmsBaseUrl}/admin/promotion-categories/create`, { waitUntil: 'networkidle' });
            await Promise.all([
                page.waitForLoadState('networkidle'),
                page.locator('[data-rse-locale-switcher] button[data-locale-option="en"]').first().click(),
            ]);
            await page.locator('[data-rse-field-hint="1"] button[aria-label*="Slug"]').first().hover();
            const enSlugNote = page.locator('[data-rse-field-hint="1"] [role="note"] >> visible=true').first();
            await expect(enSlugNote).toContainText('Generated automatically from the category name and used as the promo filter link on the website.');

            await Promise.all([
                page.waitForLoadState('networkidle'),
                page.locator('[data-rse-locale-switcher] button[data-locale-option="id"]').first().click(),
            ]);

            errors.assertZeroErrors('spec07-case-7.7');
        } finally {
            await admin.context.close();
        }
    });

    test('Case 7.8: Post-Edit redirect standardization (EditArticle, EditUser, EditRole -> Index) & Preview boundary', async ({
        browser,
    }) => {
        const state = loadRunState();
        const admin = await openAuthenticatedContext(
            browser,
            cfg.superAdminStatePath,
            cfg.adminEmail,
            cfg.newPassword,
            'spec07-redirect-parity',
        );
        const { page, errors } = admin;

        try {
            // 1. Articles: baris tabel Index TIDAK memiliki tombol Pratinjau di Web, sedangkan EditArticle tetap memilikinya dan redirect ke Index pasca-simpan.
            await page.goto(`${cfg.cmsBaseUrl}/admin/articles`, { waitUntil: 'networkidle' });
            await searchTable(page, state.article.titleId);
            const articleRow = page.locator('table tbody tr', { hasText: state.article.titleId }).first();
            await expect(articleRow).toBeVisible({ timeout: 15_000 });
            await expect(articleRow.getByRole('button', { name: /Pratinjau di Web|Preview on Web/i })).toHaveCount(0);

            await articleRow.locator('a[href*="/admin/articles/"][href$="/edit"]').first().click();
            await page.waitForLoadState('networkidle');
            await expect(page.getByRole('button', { name: /Pratinjau di Web|Preview on Web/i }).first()).toBeVisible({
                timeout: 10_000,
            });
            await submitCreateForm(page, /\/admin\/articles$/);

            // 2. Users: EditUser staf viewer wajib redirect ketat ke /admin/users pasca-simpan.
            await page.goto(`${cfg.cmsBaseUrl}/admin/users`, { waitUntil: 'networkidle' });
            await searchTable(page, cfg.viewerEmail);
            const viewerUserRow = page.locator('table tbody tr', { hasText: cfg.viewerEmail }).first();
            await expect(viewerUserRow).toBeVisible({ timeout: 15_000 });
            await viewerUserRow.locator('a[href*="/admin/users/"][href$="/edit"]').first().click();
            await page.waitForLoadState('networkidle');
            await submitCreateForm(page, /\/admin\/users$/);

            // 3. Roles: EditRole peran viewer wajib redirect ketat ke /admin/shield/roles pasca-simpan.
            await page.goto(`${cfg.cmsBaseUrl}/admin/shield/roles`, { waitUntil: 'networkidle' });
            await searchTable(page, 'viewer');
            const viewerRoleRow = page.locator('table tbody tr', { hasText: /Viewer/i }).first();
            await expect(viewerRoleRow).toBeVisible({ timeout: 15_000 });
            await viewerRoleRow.locator('a[href*="/admin/shield/roles/"][href$="/edit"]').first().click();
            await page.waitForLoadState('networkidle');
            await submitCreateForm(page, /\/admin\/shield\/roles$/);

            errors.assertZeroErrors('spec07-case-7.8');
        } finally {
            await admin.context.close();
        }
    });

    test('Case 7.9: Go-Live P0 Hardening (0 Google Fonts CDN, Nginx gzip/immutable/security headers, 404 /api/user) & Streaming DynamicFormAnalytics live drill-down', async ({
        browser,
    }) => {
        const state = loadRunState();
        const admin = await openAuthenticatedContext(
            browser,
            cfg.superAdminStatePath,
            cfg.adminEmail,
            cfg.newPassword,
            'spec07-golive-p0',
        );
        const { page, errors } = admin;

        const externalFontRequests: string[] = [];
        const localFontResponses: Array<{ url: string; status: number }> = [];
        let themeCssUrl = '';

        page.on('request', (req) => {
            const url = req.url();
            if (/fonts\.(googleapis|gstatic)\.com/i.test(url)) {
                externalFontRequests.push(url);
            }
        });

        page.on('response', (res) => {
            const url = res.url();
            if (url.includes('/fonts/plus-jakarta-sans/')) {
                localFontResponses.push({ url, status: res.status() });
            }
            if (!themeCssUrl && /\/build\/assets\/theme-[^/?]+\.css/i.test(url)) {
                themeCssUrl = url;
            }
        });

        try {
            // 1. Self-hosted Plus Jakarta Sans: 0 request ke Google Fonts CDN pada Dashboard & Articles.
            await page.goto(`${cfg.cmsBaseUrl}/admin`, { waitUntil: 'networkidle' });
            await page.goto(`${cfg.cmsBaseUrl}/admin/articles`, { waitUntil: 'networkidle' });

            expect(externalFontRequests, 'Admin panel must never request external Google Fonts CDN').toEqual([]);
            expect(
                localFontResponses.some((r) => r.url.includes('/fonts/plus-jakarta-sans/index.css') && r.status === 200),
                'Local Plus Jakarta Sans index.css must return HTTP 200',
            ).toBe(true);

            const fontLoaded = await page.evaluate(async () => {
                await document.fonts.ready;
                return Array.from(document.fonts).some(
                    (f) => /Plus Jakarta Sans/i.test(f.family) && f.status === 'loaded',
                );
            });
            expect(fontLoaded, 'Self-hosted Plus Jakarta Sans font must load cleanly in browser').toBe(true);

            // 2. Hardening header Nginx: gzip pada bundle CSS, immutable cache pada aset/font, security headers, tanpa nomor versi Nginx.
            expect(themeCssUrl, 'Compiled Vite theme CSS URL must be discovered').toBeTruthy();
            const themeResp = await page.request.get(themeCssUrl, {
                headers: { 'Accept-Encoding': 'gzip' },
            });
            expect(themeResp.status()).toBe(200);
            const themeHeaders = themeResp.headers();
            expect(themeHeaders['cache-control'] ?? '').toContain('immutable');
            expect(themeHeaders['cache-control'] ?? '').toContain('max-age=31536000');
            expect(themeHeaders['content-encoding'] ?? '').toContain('gzip');
            expect(themeHeaders['referrer-policy'] ?? '').toContain('strict-origin-when-cross-origin');
            expect(themeHeaders['permissions-policy'] ?? '').toContain('camera=()');
            expect(themeHeaders['server'] ?? '').not.toMatch(/nginx\/\d/i);

            const fontCssResp = await page.request.get(`${cfg.cmsBaseUrl}/fonts/plus-jakarta-sans/index.css`);
            expect(fontCssResp.status()).toBe(200);
            expect(fontCssResp.headers()['cache-control'] ?? '').toContain('immutable');

            // 3. Permukaan serangan API: route sisa /api/user wajib 404.
            const legacyUserApiResp = await page.request.get(`${cfg.cmsBaseUrl}/api/user`, {
                headers: { Accept: 'application/json' },
            });
            expect(legacyUserApiResp.status(), 'Legacy /api/user route must return 404').toBe(404);

            // 4. Streaming DynamicFormAnalyticsService (P1.1) live UI + drill-down filter jawaban.
            await page.goto(`${cfg.cmsBaseUrl}/admin/dynamic-forms`, { waitUntil: 'networkidle' });
            await searchTable(page, state.dynamicForm.title);
            const dfRow = page.locator('table tbody tr', { hasText: state.dynamicForm.title }).first();
            await expect(dfRow).toBeVisible({ timeout: 15_000 });

            await Promise.all([
                page.waitForURL(/\/admin\/dynamic-forms\/\d+\/analytics$/, { timeout: 25_000 }),
                dfRow.getByRole('link', { name: /Analitik|Analytics/i }).first().click(),
            ]);
            await page.waitForLoadState('networkidle');

            const analyticsText = await page.locator('main').innerText();
            expect(analyticsText).toContain('Total Respons Terfilter');
            expect(analyticsText).toContain('Poli Jantung');
            expect(analyticsText).toContain('sample-human-private.pdf');
            await expect(page.locator('a[href*="/dynamic-form-uploads/"]').first()).toBeVisible({ timeout: 10_000 });

            // Drill-down filter berdasarkan jawaban Radio "Unit Poli Kunjungan" -> "Poli Jantung", lalu reset filter.
            const fieldSelect = page.locator('#dfa-answer-field');
            await expect(fieldSelect).toBeVisible({ timeout: 10_000 });
            const radioFieldVal = await fieldSelect.locator('option').evaluateAll((opts) => {
                const match = opts.find((o) => /Unit Poli Kunjungan/i.test(o.textContent || ''));
                return match ? match.getAttribute('value') : null;
            });
            expect(radioFieldVal, 'Expected Unit Poli Kunjungan filter option').toBeTruthy();

            await Promise.all([
                page.waitForResponse((res) => res.url().includes('/livewire') && res.request().method() === 'POST' && res.status() === 200),
                fieldSelect.selectOption(radioFieldVal!),
            ]);

            const valueSelect = page.locator('#dfa-answer-value');
            await expect(valueSelect).toBeVisible({ timeout: 10_000 });
            const jantungVal = await valueSelect.locator('option').evaluateAll((opts) => {
                const match = opts.find((o) => /Poli Jantung/i.test(o.textContent || ''));
                return match ? match.getAttribute('value') : null;
            });
            expect(jantungVal, 'Expected Poli Jantung answer filter option').toBeTruthy();

            await Promise.all([
                page.waitForResponse((res) => res.url().includes('/livewire') && res.request().method() === 'POST' && res.status() === 200),
                valueSelect.selectOption(jantungVal!),
            ]);

            await expect(page.locator('.rse-dfa-segment-banner')).toBeVisible({ timeout: 10_000 });
            await expect(page.locator('.rse-dfa-segment-banner')).toContainText(/Poli Jantung/i);

            await Promise.all([
                page.waitForResponse((res) => res.url().includes('/livewire') && res.request().method() === 'POST' && res.status() === 200),
                page.locator('.rse-dfa-segment-banner button').first().click(),
            ]);
            await expect(page.locator('.rse-dfa-segment-banner')).toBeHidden({ timeout: 10_000 });

            // 5. Tombol permanen QR Code Survei pada /admin/questionnaires (non-empty state pasca Spec 05).
            await page.goto(`${cfg.cmsBaseUrl}/admin/questionnaires`, { waitUntil: 'networkidle' });
            const trendWidget = page.locator('[data-rse-satisfaction-chart="resource"]');
            await expect(trendWidget).toBeVisible({ timeout: 15_000 });
            await expect(trendWidget.locator('[data-rse-chart-empty]')).toHaveCount(0);

            const headerQrBtn = page.locator('[data-rse-header-qr-trigger="1"]').first();
            await expect(headerQrBtn).toBeVisible({ timeout: 10_000 });

            // Pilih filter unit IGD pada grafik -> klik tombol header QR Code Survei -> modal wajib otomatis membuka tab IGD.
            const igdChartFilter = trendWidget.locator('[data-rse-chart-unit="igd"]');
            await Promise.all([
                page.waitForResponse((res) => res.url().includes('/livewire') && res.request().method() === 'POST' && res.status() === 200),
                igdChartFilter.click(),
            ]);
            await expect(igdChartFilter).toHaveAttribute('aria-pressed', 'true');

            await headerQrBtn.click();
            const surveyQrModal = page.locator('[data-rse-survey-qr-modal]');
            await expect(surveyQrModal).toBeVisible({ timeout: 15_000 });
            await expect(surveyQrModal.locator('[data-rse-qr-unit="igd"]')).toHaveAttribute('aria-pressed', 'true');
            await expect(surveyQrModal).toContainText('/kuesioner/igd?source=qr_barcode');
            await expect(surveyQrModal.locator('img').first()).toBeVisible();

            // Uji perpindahan tab Rawat Jalan & Rawat Inap + Salin Tautan + Unduh PNG & SVG.
            await surveyQrModal.locator('[data-rse-qr-unit="rawat-jalan"]').click();
            await expect(surveyQrModal.locator('[data-rse-qr-unit="rawat-jalan"]')).toHaveAttribute('aria-pressed', 'true');
            await expect(surveyQrModal).toContainText('/kuesioner/rawat-jalan?source=qr_barcode');

            await surveyQrModal.locator('[data-rse-qr-unit="rawat-inap"]').click();
            await expect(surveyQrModal.locator('[data-rse-qr-unit="rawat-inap"]')).toHaveAttribute('aria-pressed', 'true');
            await expect(surveyQrModal).toContainText('/kuesioner/rawat-inap?source=qr_barcode');

            await surveyQrModal.getByRole('button', { name: /Salin Tautan|Copy Link/i }).click();
            await expect(surveyQrModal.getByText(/Tautan Disalin|Link Copied/i)).toBeVisible({ timeout: 5_000 });

            const [pngDownload] = await Promise.all([
                page.waitForEvent('download', { timeout: 15_000 }),
                surveyQrModal.getByRole('button', { name: /Unduh PNG|Download PNG/i }).click(),
            ]);
            expect(pngDownload.suggestedFilename()).toBe('qr-survei-rawat-inap.png');

            const [svgDownload] = await Promise.all([
                page.waitForEvent('download', { timeout: 15_000 }),
                surveyQrModal.getByRole('button', { name: /Unduh SVG|Download SVG/i }).click(),
            ]);
            expect(svgDownload.suggestedFilename()).toBe('qr-survei-rawat-inap.svg');

            await page.keyboard.press('Escape');
            await expect(surveyQrModal).toBeHidden({ timeout: 10_000 });

            // Cek paritas i18n EN ("Survey QR Code") lalu kembalikan ke ID.
            await Promise.all([
                page.waitForLoadState('networkidle'),
                page.locator('[data-rse-locale-switcher] button[data-locale-option="en"]').first().click(),
            ]);
            await expect(page.locator('[data-rse-header-qr-trigger="1"]').first()).toContainText('Survey QR Code');

            await Promise.all([
                page.waitForLoadState('networkidle'),
                page.locator('[data-rse-locale-switcher] button[data-locale-option="id"]').first().click(),
            ]);
            await expect(page.locator('[data-rse-header-qr-trigger="1"]').first()).toContainText('QR Code Survei');

            // Cek reflow mobile 390x844 tanpa horizontal overflow pada context terpisah.
            const mobileCtx = await browser.newContext({
                storageState: cfg.superAdminStatePath,
                viewport: { width: 390, height: 844 },
                ignoreHTTPSErrors: true,
            });
            const mobilePage = await mobileCtx.newPage();
            const mobileErrors = attachHumanErrorTracker(mobilePage, 'spec07-case-7.9-mobile-qr');
            try {
                await mobilePage.goto(`${cfg.cmsBaseUrl}/admin/questionnaires`, { waitUntil: 'networkidle' });
                await expect(mobilePage.locator('[data-rse-header-qr-trigger="1"]').first()).toBeVisible({ timeout: 15_000 });
                const mobileOverflow = await mobilePage.evaluate(
                    () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
                );
                expect(mobileOverflow, 'Mobile 390px /admin/questionnaires must have 0 horizontal overflow').toBeLessThanOrEqual(2);
                mobileErrors.assertZeroErrors('spec07-case-7.9-mobile-qr');
            } finally {
                await mobileCtx.close();
            }

            errors.assertZeroErrors('spec07-case-7.9');
        } finally {
            await admin.context.close();
        }
    });
});
