import { expect, test } from '@playwright/test';
import { ensureRuntimeFixtures, getDockerCrossConfig, loadSentinels } from '../support/config';
import {
    attachCrossErrorTracker,
    cmsApiJson,
    ensureSuperAdminLoggedIn,
    measureGoto,
} from '../support/helpers';

const cfg = getDockerCrossConfig();

test.describe('04 - CMS -> WEB Live Delivery: High-Volume Catalogs, i18n alternate_slugs, SiteTheme, Draft Preview HMAC & Live Webhook Invalidation', () => {
    test('verifies full public portal rendering under 500-1000 rows, exact-match i18n switching, draft preview token, and live worker webhook cache refresh', async ({
        page,
    }) => {
        const sentinels = loadSentinels();
        const errors = attachCrossErrorTracker(page, 'spec04-cms-to-web');

        await test.step('1. Beranda WEB (/): SiteTheme greeting modal aktif, Banner, Fasilitas, Promo, Artikel, Berita & 0 broken images', async () => {
            const ms = await measureGoto(page, `${cfg.webBaseUrl}/`);
            console.log(`WEB_HOME_MS=${ms}`);

            // Verifikasi SiteTheme aktif dari CMS benar-benar tampil di HTML & modal ucapan WEB.
            await expect(page.locator('html')).toHaveAttribute(
                'data-theme',
                sentinels.sentinels.site_theme.active_key,
            );
            const greetingModal = page.locator('#thematicGreetingModal');
            await expect(greetingModal).toHaveCount(1);
            await expect(greetingModal).toHaveAttribute(
                'data-campaign-version',
                sentinels.sentinels.site_theme.active_version,
            );
            await expect(greetingModal).toContainText('Selamat Natal Durabilitas RS Elisabeth');

            // Tutup modal ucapan bila terbuka otomatis agar tidak menghalangi klik elemen di belakangnya.
            const closeModalBtn = greetingModal.locator('button.thematic-modal-close');
            if (await closeModalBtn.isVisible({ timeout: 2500 }).catch(() => false)) {
                await closeModalBtn.click();
                await page.waitForTimeout(300);
            }

            await expect(page.locator('#promo-banner-carousel .carousel-item').first()).toBeVisible();
            await expect(page.locator('#facilities-and-services')).toContainText(
                sentinels.sentinels.facility_name_id,
            );
            await expect(page.locator('#promotions')).toContainText(
                sentinels.sentinels.promotion.title_id,
            );
            await expect(page.locator('#latest-articles')).toContainText(
                sentinels.sentinels.article.title_id,
            );
            await expect(page.locator('#latest-news')).toContainText(
                sentinels.sentinels.news.title_id,
            );

            // Pastikan seluruh gambar dari media CMS/MinIO yang dimuat pada beranda tidak pecah.
            const brokenImages = await page.evaluate(() => {
                return Array.from(document.querySelectorAll<HTMLImageElement>('img'))
                    .filter((img) => img.src.includes('durability-samples') || img.src.includes('/media/'))
                    .filter((img) => img.complete && img.naturalWidth === 0)
                    .map((img) => img.src);
            });
            expect(brokenImages, `Broken CMS images on WEB home: ${brokenImages.join(', ')}`).toEqual([]);
        });

        await test.step('2. Katalog Publik Volume Tinggi (Promotions, Articles, News, Facilities, Rooms, Library, Forms) + Pagination', async () => {
            // Promotions: featured card + pagination page 2
            await page.goto(`${cfg.webBaseUrl}/promotions`, { waitUntil: 'networkidle' });
            await expect(page.locator('[data-promo-featured-wrap]')).toContainText(
                sentinels.sentinels.promotion.title_id,
            );
            await page.goto(`${cfg.webBaseUrl}/promotions?page=2`, { waitUntil: 'networkidle' });
            await expect(page.locator('body')).toContainText(/Paket Promo Kesehatan Durabilitas/i);

            // Facilities, Rooms (+ detail), Online Library, Dynamic Forms catalog
            await page.goto(`${cfg.webBaseUrl}/fasilitas`, { waitUntil: 'networkidle' });
            await expect(page.locator('body')).toContainText(sentinels.sentinels.facility_name_id);

            await page.goto(`${cfg.webBaseUrl}/ruang-perawatan`, { waitUntil: 'networkidle' });
            await expect(page.locator('body')).toContainText(sentinels.sentinels.room.name_id);
            await page.goto(`${cfg.webBaseUrl}/ruang-perawatan/${sentinels.sentinels.room.slug_id}`, {
                waitUntil: 'networkidle',
            });
            await expect(page.locator('body')).toContainText(sentinels.sentinels.room.name_id);

            await page.goto(`${cfg.webBaseUrl}/perpustakaan-online`, { waitUntil: 'networkidle' });
            await expect(page.locator('body')).toContainText(sentinels.sentinels.online_library.title_id);

            const legacyCatalogResp = await page.request.get(`${cfg.webBaseUrl}/formulir`);
            expect(legacyCatalogResp.status()).toBe(404);

            await page.goto(`${cfg.webBaseUrl}/forms/${sentinels.sentinels.dynamic_form.public_token}`, {
                waitUntil: 'networkidle',
            });
            await expect(page.locator('body')).toContainText(sentinels.sentinels.dynamic_form.title);
        });

        await test.step('3. Bilingual Exact-Match Slug & Switch Bahasa ID <-> EN via alternate_slugs (Articles & News)', async () => {
            // Pastikan sesi locale mulai dari ID.
            await page.goto(`${cfg.webBaseUrl}/lang/id`, { waitUntil: 'networkidle' });

            // Exact-match pada CMS API: mengakses slug EN saat lang=id WAJIB HTTP 404 (tanpa fallback lintas bahasa).
            const apiMismatch = await cmsApiJson('GET', `/api/v1/cms/articles/${sentinels.sentinels.article.slug_en}?lang=id`);
            expect(apiMismatch.status).toBe(404);

            // Pada WEB publik: mengakses slug EN saat sesi ID otomatis redirect halus ke slug ID via alternate_slugs.
            await page.goto(`${cfg.webBaseUrl}/articles/${sentinels.sentinels.article.slug_en}`, {
                waitUntil: 'networkidle',
            });
            await expect(page).toHaveURL(new RegExp(`/articles/${sentinels.sentinels.article.slug_id}$`));
            await expect(page.locator('body')).toContainText(sentinels.sentinels.article.title_id);

            await page.locator('#languageDropdown').click();
            await page.locator('.nav-lang-dropdown a', { hasText: 'English' }).click();
            await expect(page).toHaveURL(new RegExp(`/articles/${sentinels.sentinels.article.slug_en}$`));
            await expect(page.locator('body')).toContainText(sentinels.sentinels.article.title_en);

            // Lanjut ke Berita dalam EN lalu kembali ke ID via alternate_slugs.
            await page.goto(`${cfg.webBaseUrl}/news/${sentinels.sentinels.news.slug_en}`, {
                waitUntil: 'networkidle',
            });
            await expect(page.locator('body')).toContainText(sentinels.sentinels.news.title_en);

            await page.locator('#languageDropdown').click();
            await page.locator('.nav-lang-dropdown a', { hasText: 'Indonesia' }).click();
            await expect(page).toHaveURL(new RegExp(`/news/${sentinels.sentinels.news.slug_id}$`));
            await expect(page.locator('body')).toContainText(sentinels.sentinels.news.title_id);
        });

        await test.step('4. Live Draft Preview HMAC: Draf Berita di CMS tidak tayang di publik WEB, tetapi terbuka lewat /preview', async () => {
            const fixtures = ensureRuntimeFixtures();
            await ensureSuperAdminLoggedIn(page);

            const suffix = Date.now().toString().slice(-5);
            const draftTitleId = `Draf Pratinjau Lintas Project ${suffix}`;
            const draftSlugId = `draf-pratinjau-lintas-project-${suffix}`;

            await page.goto(`${cfg.cmsBaseUrl}/admin/news/create`, { waitUntil: 'networkidle' });
            await page.locator('input[id$="title.id"]').fill(draftTitleId);
            await page.locator('input[id$="title.id"]').blur();
            await page.locator('input[id$="slug.id"]').fill(draftSlugId);
            await page.locator('input[id$="category.id"]').fill('Informasi RS');
            await page.locator('textarea[id$="shorts.id"]').fill('Ringkasan draf pratinjau lintas-project Indonesia.');

            await page.locator('input[id$="title.en"]').fill(`Cross Project Draft Preview ${suffix}`);
            await page.locator('input[id$="slug.en"]').fill(`cross-project-draft-preview-${suffix}`);
            await page.locator('input[id$="category.en"]').fill('Hospital Info');
            await page.locator('textarea[id$="shorts.en"]').fill('Cross-project draft preview summary in English.');

            const richEditors = page.locator('.fi-fo-rich-editor [contenteditable="true"]');
            await richEditors.nth(0).click();
            await richEditors.nth(0).fill('Konten berita draf rahasia untuk uji pratinjau token HMAC.');
            await richEditors.nth(1).click();
            await richEditors.nth(1).fill('Secret draft news content for HMAC preview token test.');
            await page.locator('input[id$="author"]').fill('Humas RS');

            const newsFileInput = page.locator('input[type="file"]').first();
            await newsFileInput.setInputFiles(fixtures.samplePngPath);
            await expect(page.locator('.filepond--file-status-main').first()).toContainText(
                /Upload complete|Unggahan selesai|Selesai/i,
                { timeout: 30_000 },
            );

            // Pastikan toggle is_published dalam keadaan MATI (Draf).
            const pubSwitch = page.locator('button[role="switch"][id*="is_published"]').first();
            if ((await pubSwitch.getAttribute('aria-checked')) === 'true') {
                await pubSwitch.click();
            }

            await Promise.all([
                page.waitForURL((u) => /\/admin\/news\/\d+\/edit$|\/admin\/news$/.test(u.pathname), { timeout: 25_000 }),
                page.locator('main form button[type="submit"]').first().click(),
            ]);
            await page.waitForLoadState('networkidle');

            if (!page.url().includes('/edit')) {
                const searchInput = page.locator('.fi-ta-search-field input').first();
                await expect(searchInput).toBeVisible();
                await searchInput.fill(draftTitleId);
                await expect(page.locator('table tbody')).toContainText(draftTitleId, { timeout: 20_000 });
                await page
                    .locator('table tbody tr', { hasText: draftTitleId })
                    .first()
                    .locator('a[href*="/edit"]')
                    .first()
                    .click();
                await page.waitForLoadState('networkidle');
            }

            // Cek publik WEB: slug draf wajib 404.
            const publicDraftResp = await page.request.get(`${cfg.webBaseUrl}/news/${draftSlugId}`);
            expect(publicDraftResp.status()).toBe(404);

            // Klik tombol "Pratinjau di Web" -> buka modal pratinjau -> ambil tautan bertoken HMAC /preview -> buka di WEB!
            const previewBtn = page.getByRole('button', { name: /Pratinjau di Web|Preview on Web/i }).first();
            await expect(previewBtn).toBeVisible();
            await previewBtn.click();

            const previewModal = page.locator('.fi-modal-window:visible').last();
            await expect(previewModal).toBeVisible({ timeout: 10_000 });
            const signedLink = previewModal.locator('a[href*="/preview"]').first();
            await expect(signedLink).toBeVisible({ timeout: 10_000 });

            const signedHref = (await signedLink.getAttribute('href')) ?? '';
            expect(signedHref).toContain('/preview');
            const targetUrl = signedHref.replace('http://192.168.60.85:2301', cfg.webBaseUrl);
            await page.goto(targetUrl, { waitUntil: 'networkidle' });
            await expect(page.locator('body')).toContainText(draftTitleId);
        });

        await test.step('5. Live Webhook Cache Invalidation End-to-End (CMS Edit -> cms_worker -> Redis WEB -> Reload WEB)', async () => {
            // Panaskan cache Redis WEB terlebih dahulu untuk halaman detail artikel sentinel.
            await page.goto(`${cfg.webBaseUrl}/lang/id`, { waitUntil: 'networkidle' });
            await page.goto(`${cfg.webBaseUrl}/articles/${sentinels.sentinels.article.slug_id}`, {
                waitUntil: 'networkidle',
            });
            await expect(page.locator('body')).toContainText(sentinels.sentinels.article.title_id);

            // Ubah judul Artikel sentinel langsung di Panel Admin CMS.
            await ensureSuperAdminLoggedIn(page);
            await page.goto(`${cfg.cmsBaseUrl}/admin/articles`, { waitUntil: 'networkidle' });
            const searchInput = page.locator('.fi-ta-search-field input').first();
            await expect(searchInput).toBeVisible();
            await searchInput.fill(sentinels.sentinels.article.title_id);
            await expect(page.locator('table tbody')).toContainText(sentinels.sentinels.article.title_id, {
                timeout: 20_000,
            });
            await page
                .locator('table tbody tr', { hasText: sentinels.sentinels.article.title_id })
                .first()
                .locator('a[href*="/edit"]')
                .first()
                .click();
            await page.waitForLoadState('networkidle');

            const updatedTitleId = `${sentinels.sentinels.article.title_id} [WEBHOOK LIVE OK]`;
            await page.locator('input[id$="title.id"]').fill(updatedTitleId);
            await Promise.all([
                page.waitForLoadState('networkidle'),
                page.locator('main form button[type="submit"]').first().click(),
            ]);
            await page.waitForTimeout(1000);

            // Polling live WEB tanpa manual cache:clear -> webhook cms_worker wajib menyegarkan Redis WEB otomatis!
            await expect
                .poll(
                    async () => {
                        await page.goto(`${cfg.webBaseUrl}/articles/${sentinels.sentinels.article.slug_id}`, {
                            waitUntil: 'networkidle',
                        });
                        return (await page.locator('body').textContent()) ?? '';
                    },
                    {
                        message: 'Expected live CMS -> cms_worker -> WEB Redis webhook invalidation to update article title',
                        timeout: 25_000,
                        intervals: [1500, 2000, 3000],
                    },
                )
                .toContain('[WEBHOOK LIVE OK]');
        });

        errors.assertZeroErrors('spec04');
    });
});
