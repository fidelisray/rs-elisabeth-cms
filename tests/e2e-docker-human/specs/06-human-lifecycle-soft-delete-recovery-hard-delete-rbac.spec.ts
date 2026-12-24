import { expect, test } from '@playwright/test';
import {
    ensureHumanFixtures,
    getDockerHumanConfig,
    loadRunState,
} from '../support/config';
import {
    attachHumanErrorTracker,
    ensureSuperAdminLoggedIn,
    openAuthenticatedContext,
    openTrashedOnlyFilter,
    runCmsPhpReadOnlyProbe,
    searchTable,
    setFilamentToggle,
    softDeleteFromEditPage,
    submitCreateForm,
    uploadFilePond,
} from '../support/helpers';

const cfg = getDockerHumanConfig();

test.describe('06 - Full Lifecycle Matrix: Soft-Delete, Trash Isolation, Recovery (Restore), Hard-Delete (ForceDelete), MinIO Cleanup, AuditLog & CLI HardDeleteGuard', () => {
    test.describe('A. News Lifecycle: Marketing Soft-Delete -> Viewer 403 -> Super Admin Restore -> Super Admin Hard-Delete + MinIO WebP & AuditLog', () => {
        test.describe.configure({ mode: 'serial' });

        let lifecycleNewsTitleId = '';
        let lifecycleNewsSlugId = '';
        let lifecycleNewsEditUrl = '';
        let lifecycleNewsImagePath = '';

        test('Case 6.1 & 6.2: marketing creates & soft-deletes News, viewer gets 403 & no actions, marketing cannot see Trash/Restore/ForceDelete', async ({
            browser,
        }) => {
            const state = loadRunState();
            const fixtures = ensureHumanFixtures();
            const tag = state.runTag;

            const attemptTag = `${tag}-${Date.now().toString().slice(-3)}`;
            lifecycleNewsTitleId = `Berita Lifecycle Marketing ${attemptTag}`;
            lifecycleNewsSlugId = `berita-lifecycle-marketing-${attemptTag}`;

            const marketing = await openAuthenticatedContext(
                browser,
                cfg.marketingStatePath,
                state.marketingEmail,
                state.marketingPassword,
                'spec06-marketing',
            );

            await test.step('1. Staf marketing membuat Berita aktif via UI', async () => {
                await marketing.page.goto(`${cfg.cmsBaseUrl}/admin/news/create`, { waitUntil: 'networkidle' });
                await marketing.page.locator('input[id$="title.id"]').fill(lifecycleNewsTitleId);
                await marketing.page.locator('input[id$="title.id"]').blur();
                await marketing.page.locator('input[id$="slug.id"]').fill(lifecycleNewsSlugId);
                await marketing.page.locator('input[id$="category.id"]').fill('Lifecycle QA');
                await marketing.page.locator('textarea[id$="shorts.id"]').fill('Ringkasan berita uji lifecycle soft delete oleh marketing.');

                await marketing.page.locator('input[id$="title.en"]').fill(`Marketing Lifecycle News ${attemptTag}`);
                await marketing.page.locator('input[id$="title.en"]').blur();
                await marketing.page.locator('input[id$="slug.en"]').fill(`marketing-lifecycle-news-${attemptTag}`);
                await marketing.page.locator('input[id$="category.en"]').fill('Lifecycle QA');
                await marketing.page.locator('textarea[id$="shorts.en"]').fill('Summary of marketing soft-delete lifecycle test news.');

                const editors = marketing.page.locator('.fi-fo-rich-editor [contenteditable="true"]');
                await editors.nth(0).click();
                await editors.nth(0).fill('Konten berita uji siklus hapus, pulihkan, dan hapus permanen.');
                await editors.nth(1).click();
                await editors.nth(1).fill('News content for soft-delete, recovery, and permanent delete lifecycle testing.');

                await marketing.page.locator('input[id$="author"]').fill('Staf Marketing Human');
                await uploadFilePond(marketing.page, fixtures.samplePngPath);
                await setFilamentToggle(marketing.page, 'is_published', true);
                await submitCreateForm(marketing.page, /\/admin\/news(\/\d+(\/edit)?)?$/);

                if (!marketing.page.url().includes('/edit')) {
                    await searchTable(marketing.page, lifecycleNewsTitleId);
                    await expect(marketing.page.locator('table tbody')).toContainText(lifecycleNewsTitleId, {
                        timeout: 15_000,
                    });
                    await marketing.page
                        .locator('table tbody tr', { hasText: lifecycleNewsTitleId })
                        .first()
                        .locator('a[href*="/edit"]')
                        .first()
                        .click();
                    await marketing.page.waitForLoadState('networkidle');
                }
                lifecycleNewsEditUrl = marketing.page.url();

                // Pastikan berita tayang (HTTP 200) di publik WEB.
                await expect
                    .poll(
                        async () => (await marketing.page.request.get(`${cfg.webBaseUrl}/news/${lifecycleNewsSlugId}`)).status(),
                        { timeout: 25_000, intervals: [1000, 2000, 2500] },
                    )
                    .toBe(200);
            });

            await test.step('2. Case 6.2: Role viewer (Read-Only) tidak melihat tombol Edit/Delete/Trash & ditolak 403 di /edit', async () => {
                const viewer = await openAuthenticatedContext(
                    browser,
                    cfg.viewerStatePath,
                    state.viewerEmail,
                    state.viewerPassword,
                    'spec06-viewer',
                );

                await viewer.page.goto(`${cfg.cmsBaseUrl}/admin/news`, { waitUntil: 'networkidle' });
                await searchTable(viewer.page, lifecycleNewsTitleId);
                const viewerRow = viewer.page.locator('table tbody tr', { hasText: lifecycleNewsTitleId }).first();
                await expect(viewerRow).toBeVisible({ timeout: 15_000 });

                await expect(viewer.page.locator('a[href*="/admin/news/create"]')).toHaveCount(0);
                await expect(viewerRow.locator('a[href*="/edit"]')).toHaveCount(0);
                await expect(viewerRow.getByRole('button', { name: /^(Hapus|Delete|Pulihkan|Restore|Hapus selamanya|Hapus permanen|Force delete)$/i })).toHaveCount(0);

                // Direct navigation ke URL Edit berita oleh viewer wajib HTTP 403.
                const editResp = await viewer.page.request.get(lifecycleNewsEditUrl);
                expect(editResp.status()).toBe(403);

                viewer.errors.assertZeroErrors('spec06-viewer');
                await viewer.context.close();
            });

            await test.step('3. Staf marketing melakukan Soft-Delete & terisolasi dari Trash/Restore/ForceDelete', async () => {
                await marketing.page.goto(lifecycleNewsEditUrl, { waitUntil: 'networkidle' });
                await softDeleteFromEditPage(marketing.page, /\/admin\/news$/);

                // Record hilang dari daftar aktif (0 baris tabel) dan mengembalikan HTTP 404 pada publik WEB.
                await searchTable(marketing.page, lifecycleNewsTitleId);
                await expect(marketing.page.locator('table tbody tr')).toHaveCount(0);

                await expect
                    .poll(
                        async () => (await marketing.page.request.get(`${cfg.webBaseUrl}/news/${lifecycleNewsSlugId}`)).status(),
                        { timeout: 25_000, intervals: [1000, 2000, 2500] },
                    )
                    .toBe(404);

                // Pastikan filter Trashed, Restore, dan ForceDelete TIDAK tersedia bagi marketing.
                const filterBtn = marketing.page
                    .locator('.fi-ta-filter-trigger button, button[aria-label*="Filter"], button[title*="Filter"]')
                    .first();
                if (await filterBtn.isVisible().catch(() => false)) {
                    await filterBtn.click();
                    await marketing.page.waitForTimeout(400);
                }
                await expect(marketing.page.locator('select[id*="trashed"]')).toHaveCount(0);
                await expect(
                    marketing.page.getByRole('button', { name: /Pulihkan|Restore|Hapus selamanya|Hapus permanen|Force delete/i }),
                ).toHaveCount(0);
            });

            marketing.errors.assertZeroErrors('spec06-marketing');
            await marketing.context.close();
        });

        test('Case 6.3: super_admin recovers (Restore) soft-deleted News and restores public WEB 200 availability', async ({
            browser,
        }) => {
            const state = loadRunState();
            const sa = await openAuthenticatedContext(
                browser,
                cfg.superAdminStatePath,
                cfg.adminEmail,
                state.superAdminPassword,
                'spec06-restore',
            );

            await sa.page.goto(`${cfg.cmsBaseUrl}/admin/news`, { waitUntil: 'networkidle' });
            await openTrashedOnlyFilter(sa.page);
            await searchTable(sa.page, lifecycleNewsTitleId);
            await expect(sa.page.locator('table tbody')).toContainText(lifecycleNewsTitleId, { timeout: 15_000 });

            const restoreBtn = sa.page
                .locator('table tbody tr', { hasText: lifecycleNewsTitleId })
                .first()
                .getByRole('button', { name: /Pulihkan|Restore/i })
                .first();
            await expect(restoreBtn).toBeVisible();
            await restoreBtn.click();

            const restoreModal = sa.page.locator('.fi-modal-window:visible').last();
            await expect(restoreModal).toBeVisible();
            await restoreModal.getByRole('button', { name: /Pulihkan|Restore|Konfirmasi|Confirm/i }).first().click();
            await sa.page.waitForLoadState('networkidle');

            // Kembali ke daftar aktif dan pastikan berita tampil lagi di CMS dan WEB (HTTP 200).
            await sa.page.goto(`${cfg.cmsBaseUrl}/admin/news`, { waitUntil: 'networkidle' });
            await searchTable(sa.page, lifecycleNewsTitleId);
            await expect(sa.page.locator('table tbody')).toContainText(lifecycleNewsTitleId, { timeout: 15_000 });

            await expect
                .poll(
                    async () => (await sa.page.request.get(`${cfg.webBaseUrl}/news/${lifecycleNewsSlugId}`)).status(),
                    { timeout: 25_000, intervals: [1000, 2000, 2500] },
                )
                .toBe(200);

            sa.errors.assertZeroErrors('spec06-restore');
            await sa.context.close();
        });

        test('Case 6.4: super_admin permanently deletes (ForceDelete) News, deletes MinIO WebP file, and logs content.force_deleted in AuditLog', async ({
            browser,
        }) => {
            const state = loadRunState();
            const sa = await openAuthenticatedContext(
                browser,
                cfg.superAdminStatePath,
                cfg.adminEmail,
                state.superAdminPassword,
                'spec06-hard-delete-news',
            );

            // Read-only probe: catat path WebP & pastikan objek ada di MinIO s3 sebelum ForceDelete.
            const before = runCmsPhpReadOnlyProbe<{ id: number; image_path: string; exists: boolean }>(
                `$r = App\\Models\\News::withTrashed()->where('slug->id', ${JSON.stringify(lifecycleNewsSlugId)})->firstOrFail(); ` +
                    `$p = (string) $r->getRawOriginal('image_path'); ` +
                    `echo 'PROBE_JSON:' . json_encode(['id' => $r->id, 'image_path' => $p, 'exists' => Illuminate\\Support\\Facades\\Storage::disk(config('filesystems.media_disk'))->exists($p)]);`,
            );
            lifecycleNewsImagePath = before.image_path;
            expect(before.image_path).toMatch(/\.webp$/i);
            expect(before.exists, `Expected MinIO WebP object ${before.image_path} to exist before ForceDelete`).toBe(true);

            // Soft-delete lagi lalu ForceDelete lewat UI Trash.
            await sa.page.goto(`${cfg.cmsBaseUrl}/admin/news/${before.id}/edit`, { waitUntil: 'networkidle' });
            await softDeleteFromEditPage(sa.page, /\/admin\/news$/);

            await openTrashedOnlyFilter(sa.page);
            await searchTable(sa.page, lifecycleNewsTitleId);
            await expect(sa.page.locator('table tbody')).toContainText(lifecycleNewsTitleId, { timeout: 15_000 });

            const forceDeleteBtn = sa.page
                .locator('table tbody tr', { hasText: lifecycleNewsTitleId })
                .first()
                .getByRole('button', { name: /Hapus selamanya|Hapus permanen|Force delete/i })
                .first();
            await expect(forceDeleteBtn).toBeVisible();
            await forceDeleteBtn.click();

            const confirmModal = sa.page.locator('.fi-modal-window:visible').last();
            await expect(confirmModal).toBeVisible();
            await confirmModal.getByRole('button', { name: /Hapus|Delete|Konfirmasi|Confirm/i }).first().click();
            await sa.page.waitForLoadState('networkidle');
            await sa.page.waitForTimeout(800);

            // Verifikasi: record hilang permanen dari DB, file WebP ikut terhapus di MinIO s3, dan tercatat di AuditLogs.
            const after = runCmsPhpReadOnlyProbe<{ db_count: number; exists_in_minio: boolean }>(
                `$count = App\\Models\\News::withTrashed()->where('id', ${before.id})->count(); ` +
                    `$exists = Illuminate\\Support\\Facades\\Storage::disk(config('filesystems.media_disk'))->exists(${JSON.stringify(lifecycleNewsImagePath)}); ` +
                    `echo 'PROBE_JSON:' . json_encode(['db_count' => $count, 'exists_in_minio' => $exists]);`,
            );
            expect(after.db_count, 'Force-deleted News row must be permanently gone from DB').toBe(0);
            expect(after.exists_in_minio, `MinIO WebP file ${lifecycleNewsImagePath} must be deleted after ForceDelete`).toBe(false);

            await sa.page.goto(`${cfg.cmsBaseUrl}/admin/audit-logs`, { waitUntil: 'networkidle' });
            await expect(sa.page.locator('table tbody')).toContainText(/content\.force_deleted|Hapus Permanen/i, {
                timeout: 15_000,
            });
            await expect(sa.page.locator('body')).not.toContainText(state.feedback.reporterPii || 'NON_EXISTENT_CANARY');

            sa.errors.assertZeroErrors('spec06-hard-delete-news');
            await sa.context.close();
        });
    });

    test('Case 6.5: super_admin ForceDelete on OnlineLibrary permanently removes row AND cleans up PDF in MinIO s3', async ({
        page,
    }) => {
        const state = loadRunState();
        const errors = attachHumanErrorTracker(page, 'spec06-online-library-force-delete');

        await ensureSuperAdminLoggedIn(page);

        const before = runCmsPhpReadOnlyProbe<{ id: number; file_path: string; exists: boolean; trashed: boolean }>(
            `$r = App\\Models\\OnlineLibrary::withTrashed()->where('slug->id', ${JSON.stringify(state.libraryLifecycle.slugId)})->firstOrFail(); ` +
                `$p = (string) $r->getRawOriginal('file_path'); ` +
                `echo 'PROBE_JSON:' . json_encode(['id' => $r->id, 'file_path' => $p, 'exists' => Illuminate\\Support\\Facades\\Storage::disk(config('filesystems.media_disk'))->exists($p), 'trashed' => $r->trashed()]);`,
        );
        expect(before.file_path).toMatch(/\.pdf$/i);
        expect(before.exists, `Expected MinIO PDF ${before.file_path} to exist before ForceDelete`).toBe(true);

        if (!before.trashed) {
            await page.goto(`${cfg.cmsBaseUrl}/admin/online-libraries/${before.id}/edit`, { waitUntil: 'networkidle' });
            await softDeleteFromEditPage(page, /\/admin\/online-libraries$/);
        } else {
            await page.goto(`${cfg.cmsBaseUrl}/admin/online-libraries`, { waitUntil: 'networkidle' });
        }

        await openTrashedOnlyFilter(page);
        await searchTable(page, state.libraryLifecycle.titleId);
        await expect(page.locator('table tbody')).toContainText(state.libraryLifecycle.titleId, { timeout: 15_000 });

        const forceDeleteBtn = page
            .locator('table tbody tr', { hasText: state.libraryLifecycle.titleId })
            .first()
            .getByRole('button', { name: /Hapus selamanya|Hapus permanen|Force delete/i })
            .first();
        await expect(forceDeleteBtn).toBeVisible();
        await forceDeleteBtn.click();

        const confirmModal = page.locator('.fi-modal-window:visible').last();
        await expect(confirmModal).toBeVisible();
        await confirmModal.getByRole('button', { name: /Hapus|Delete|Konfirmasi|Confirm/i }).first().click();
        await page.waitForLoadState('networkidle');
        await page.waitForTimeout(800);

        const after = runCmsPhpReadOnlyProbe<{ db_count: number; exists_in_minio: boolean }>(
            `$count = App\\Models\\OnlineLibrary::withTrashed()->where('id', ${before.id})->count(); ` +
                `$exists = Illuminate\\Support\\Facades\\Storage::disk(config('filesystems.media_disk'))->exists(${JSON.stringify(before.file_path)}); ` +
                `echo 'PROBE_JSON:' . json_encode(['db_count' => $count, 'exists_in_minio' => $exists]);`,
        );

        expect(after.db_count, 'Force-deleted OnlineLibrary row must be permanently gone from DB').toBe(0);
        // Assertion ketat: file PDF di MinIO s3 tidak boleh tertinggal sebagai orphan setelah ForceDelete.
        expect(
            after.exists_in_minio,
            `BUG CAUGHT: OnlineLibrary PDF (${before.file_path}) remains orphaned in MinIO s3 after ForceDelete because HardDeleteContent::MEDIA_COLUMNS omits file_path`,
        ).toBe(false);

        errors.assertZeroErrors('spec06-online-library-force-delete');
    });

    test('Case 6.6a: super_admin Soft-Delete -> Trash -> ForceDelete on PromotionCategory completes with 0 HTTP 500', async ({
        page,
    }) => {
        const state = loadRunState();
        const errors = attachHumanErrorTracker(page, 'spec06-promo-cat-force-delete');

        await ensureSuperAdminLoggedIn(page);
        await page.goto(`${cfg.cmsBaseUrl}/admin/promotion-categories`, { waitUntil: 'networkidle' });
        await searchTable(page, state.promoCategoryLifecycle.nameId);
        const activeCatRow = page.locator('table tbody tr', { hasText: state.promoCategoryLifecycle.nameId }).first();
        if (await activeCatRow.isVisible().catch(() => false)) {
            await activeCatRow.locator('a[href*="/edit"]').first().click();
            await page.waitForLoadState('networkidle');
            await softDeleteFromEditPage(page, /\/admin\/promotion-categories$/);
        }

        await openTrashedOnlyFilter(page);
        errors.assertZeroErrors('spec06-promo-cat-trashed-filter');

        await searchTable(page, state.promoCategoryLifecycle.nameId);
        await expect(page.locator('table tbody')).toContainText(state.promoCategoryLifecycle.nameId, { timeout: 15_000 });

        const forceDeleteBtn = page
            .locator('table tbody tr', { hasText: state.promoCategoryLifecycle.nameId })
            .first()
            .getByRole('button', { name: /Hapus selamanya|Hapus permanen|Force delete/i })
            .first();
        await expect(forceDeleteBtn).toBeVisible();
        await forceDeleteBtn.click();

        const confirmModal = page.locator('.fi-modal-window:visible').last();
        await expect(confirmModal).toBeVisible();
        await confirmModal.getByRole('button', { name: /Hapus|Delete|Konfirmasi|Confirm/i }).first().click();
        await page.waitForLoadState('networkidle');

        errors.assertZeroErrors('spec06-promo-cat-force-delete');
    });

    test('Case 6.6b: super_admin Soft-Delete -> Trash -> ForceDelete on CrmLeadTopic completes with 0 HTTP 500', async ({
        page,
    }) => {
        const state = loadRunState();
        const errors = attachHumanErrorTracker(page, 'spec06-crm-topic-force-delete');

        await ensureSuperAdminLoggedIn(page);
        await page.goto(`${cfg.cmsBaseUrl}/admin/crm-lead-topics`, { waitUntil: 'networkidle' });
        await searchTable(page, state.crmTopicLifecycle.nameId);
        const activeTopicRow = page.locator('table tbody tr', { hasText: state.crmTopicLifecycle.nameId }).first();
        if (await activeTopicRow.isVisible().catch(() => false)) {
            await activeTopicRow.locator('a[href*="/edit"]').first().click();
            await page.waitForLoadState('networkidle');
            await softDeleteFromEditPage(page, /\/admin\/crm-lead-topics$/);
        }

        await openTrashedOnlyFilter(page);
        errors.assertZeroErrors('spec06-crm-topic-trashed-filter');

        await searchTable(page, state.crmTopicLifecycle.nameId);
        await expect(page.locator('table tbody')).toContainText(state.crmTopicLifecycle.nameId, { timeout: 15_000 });

        const forceDeleteBtn = page
            .locator('table tbody tr', { hasText: state.crmTopicLifecycle.nameId })
            .first()
            .getByRole('button', { name: /Hapus selamanya|Hapus permanen|Force delete/i })
            .first();
        await expect(forceDeleteBtn).toBeVisible();
        await forceDeleteBtn.click();

        const confirmModal = page.locator('.fi-modal-window:visible').last();
        await expect(confirmModal).toBeVisible();
        await confirmModal.getByRole('button', { name: /Hapus|Delete|Konfirmasi|Confirm/i }).first().click();
        await page.waitForLoadState('networkidle');

        errors.assertZeroErrors('spec06-crm-topic-force-delete');
    });

    test('Case 6.6c: super_admin completes full Soft-Delete -> Restore -> ForceDelete lifecycle on CrmLead with 0 HTTP 500 and 0 PII in AuditLog', async ({
        page,
    }) => {
        const state = loadRunState();
        const errors = attachHumanErrorTracker(page, 'spec06-crm-lead-lifecycle');

        await ensureSuperAdminLoggedIn(page);
        await page.goto(`${cfg.cmsBaseUrl}/admin/crm-leads`, { waitUntil: 'networkidle' });
        await searchTable(page, state.crmLead.leadCode);
        const leadRow = page.locator('table tbody tr', { hasText: state.crmLead.leadCode }).first();

        // 1. Soft-Delete dari halaman ViewCrmLead (bila record masih aktif di tabel).
        if (await leadRow.isVisible().catch(() => false)) {
            await leadRow.locator('a').first().click();
            await page.waitForLoadState('networkidle');
            await softDeleteFromEditPage(page, /\/admin\/crm-leads$/);
        }

        // 2. Buka Filter Only trashed (0 HTTP 500) -> Recovery (Restore).
        await openTrashedOnlyFilter(page);
        errors.assertZeroErrors('spec06-crm-lead-trashed-filter');

        await searchTable(page, state.crmLead.leadCode);
        await expect(page.locator('table tbody')).toContainText(state.crmLead.leadCode, { timeout: 15_000 });

        const restoreBtn = page
            .locator('table tbody tr', { hasText: state.crmLead.leadCode })
            .first()
            .getByRole('button', { name: /Pulihkan|Restore/i })
            .first();
        await expect(restoreBtn).toBeVisible();
        await restoreBtn.click();

        const restoreModal = page.locator('.fi-modal-window:visible').last();
        await expect(restoreModal).toBeVisible();
        await restoreModal.getByRole('button', { name: /Pulihkan|Restore|Konfirmasi|Confirm/i }).first().click();
        await page.waitForLoadState('networkidle');

        // 3. Soft-Delete langsung dari baris tabel -> ForceDelete permanen.
        await page.goto(`${cfg.cmsBaseUrl}/admin/crm-leads`, { waitUntil: 'networkidle' });
        await searchTable(page, state.crmLead.leadCode);
        const restoredRow = page.locator('table tbody tr', { hasText: state.crmLead.leadCode }).first();
        await expect(restoredRow).toBeVisible({ timeout: 15_000 });

        const tableDeleteBtn = restoredRow.getByRole('button', { name: /^(Hapus|Delete)$/i }).first();
        await expect(tableDeleteBtn).toBeVisible();
        await tableDeleteBtn.click();
        const delModal = page.locator('.fi-modal-window:visible').last();
        await expect(delModal).toBeVisible();
        await delModal.getByRole('button', { name: /^(Hapus|Delete|Ya, hapus|Confirm)$/i }).first().click();
        await page.waitForLoadState('networkidle');

        await openTrashedOnlyFilter(page);
        await searchTable(page, state.crmLead.leadCode);
        await expect(page.locator('table tbody')).toContainText(state.crmLead.leadCode, { timeout: 15_000 });

        const forceDeleteBtn = page
            .locator('table tbody tr', { hasText: state.crmLead.leadCode })
            .first()
            .getByRole('button', { name: /Hapus selamanya|Hapus permanen|Force delete/i })
            .first();
        await expect(forceDeleteBtn).toBeVisible();
        await forceDeleteBtn.click();
        const forceModal = page.locator('.fi-modal-window:visible').last();
        await expect(forceModal).toBeVisible();
        await forceModal.getByRole('button', { name: /Hapus|Delete|Konfirmasi|Confirm/i }).first().click();
        await page.waitForLoadState('networkidle');
        await page.waitForTimeout(600);

        // 4. Verifikasi record hilang permanen dari DB & AuditLog bebas PII prospek.
        const after = runCmsPhpReadOnlyProbe<{ db_count: number }>(
            `$count = App\\Models\\CrmLead::withTrashed()->where('lead_code', ${JSON.stringify(state.crmLead.leadCode)})->count(); ` +
                `echo 'PROBE_JSON:' . json_encode(['db_count' => $count]);`,
        );
        expect(after.db_count, 'Force-deleted CrmLead row must be permanently gone from DB').toBe(0);

        await page.goto(`${cfg.cmsBaseUrl}/admin/audit-logs`, { waitUntil: 'networkidle' });
        await expect(page.locator('table tbody')).toContainText(/content\.force_deleted|Hapus Permanen/i, {
            timeout: 15_000,
        });
        await expect(page.locator('body')).not.toContainText(state.crmLead.fullName);

        errors.assertZeroErrors('spec06-crm-lead-lifecycle');
    });

    test('Case 6.7: HardDeleteGuard blocks CLI/console forceDelete() even when wrapped in HardDeleteGuard::allow()', async () => {
        const state = loadRunState();

        const probe = runCmsPhpReadOnlyProbe<{
            direct_blocked: boolean;
            direct_exception: string;
            wrapped_blocked: boolean;
            wrapped_exception: string;
            still_exists: boolean;
        }>(
            `$news = App\\Models\\News::where('slug->id', ${JSON.stringify(state.news.slugId)})->firstOrFail(); ` +
                `$directBlocked = false; $directEx = ''; ` +
                `try { $news->forceDelete(); } catch (Throwable $e) { $directBlocked = $e instanceof App\\Exceptions\\HardDeleteForbiddenException; $directEx = get_class($e); } ` +
                `$wrappedBlocked = false; $wrappedEx = ''; ` +
                `try { App\\Support\\HardDeleteGuard::allow(fn () => $news->forceDelete()); } catch (Throwable $e) { $wrappedBlocked = $e instanceof App\\Exceptions\\HardDeleteForbiddenException; $wrappedEx = get_class($e); } ` +
                `$exists = App\\Models\\News::where('id', $news->id)->exists(); ` +
                `echo 'PROBE_JSON:' . json_encode(['direct_blocked' => $directBlocked, 'direct_exception' => $directEx, 'wrapped_blocked' => $wrappedBlocked, 'wrapped_exception' => $wrappedEx, 'still_exists' => $exists]);`,
        );

        expect(probe.direct_blocked, `Direct CLI forceDelete must throw HardDeleteForbiddenException (got ${probe.direct_exception})`).toBe(true);
        expect(probe.wrapped_blocked, `Wrapped CLI forceDelete must throw HardDeleteForbiddenException (got ${probe.wrapped_exception})`).toBe(true);
        expect(probe.still_exists, 'News record must remain intact after blocked CLI forceDelete').toBe(true);
    });
});
