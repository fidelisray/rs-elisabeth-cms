import { expect, test } from '@playwright/test';
import { getDockerHumanConfig, loadRunState } from '../support/config';
import {
    attachHumanErrorTracker,
    cmsApiJson,
    ensureSuperAdminLoggedIn,
    measureGoto,
    searchTable,
} from '../support/helpers';

const cfg = getDockerHumanConfig();

test.describe('04 - Pure UI Delivery on WEB (:2301), SiteTheme Modal, i18n alternate_slugs & Live Webhook Redis', () => {
    test('verifies all human-authored CMS content on WEB, checks 0 broken WebP images, validates i18n alternate_slugs, and proves live webhook invalidation', async ({
        page,
    }) => {
        const state = loadRunState();
        const errors = attachHumanErrorTracker(page, 'spec04-web-delivery');

        await test.step('1. Beranda WEB (/): SiteTheme greeting modal, seluruh konten hasil UI Spec 02 & 0 gambar MinIO pecah', async () => {
            await page.goto(`${cfg.webBaseUrl}/lang/id`, { waitUntil: 'networkidle' });
            const homeMs = await measureGoto(page, `${cfg.webBaseUrl}/`);
            console.log(`HUMAN_WEB_HOME_MS=${homeMs}`);

            // Verifikasi SiteTheme aktif & greeting modal hasil ketikan Spec 02.
            await expect(page.locator('html')).toHaveAttribute('data-theme', 'christmas');
            const greetingModal = page.locator('#thematicGreetingModal');
            await expect(greetingModal).toHaveCount(1);
            await expect(greetingModal).toHaveAttribute('data-campaign-version', state.siteTheme.version);
            await expect(greetingModal).toContainText(state.siteTheme.greetingTitleId);

            const closeModalBtn = greetingModal.locator('button.thematic-modal-close');
            if (await closeModalBtn.isVisible({ timeout: 2500 }).catch(() => false)) {
                await closeModalBtn.click();
                await page.waitForTimeout(300);
            }

            await expect(page.locator('#promo-banner-carousel .carousel-item').first()).toBeVisible();
            for (const sectionSel of ['#facilities-and-services', '#promotions', '#latest-articles', '#latest-news']) {
                const sec = page.locator(sectionSel).first();
                await sec.scrollIntoViewIfNeeded();
                await page.waitForTimeout(350);
            }

            await expect(page.locator('#facilities-and-services')).toContainText(state.facility.nameId);
            await expect(page.locator('#promotions')).toContainText(state.promoTwo.titleId);
            await expect(page.locator('#latest-articles')).toContainText(state.article.titleId);
            await expect(page.locator('#latest-news')).toContainText(state.news.titleId);

            // Tunggu gambar lazy-loaded selesai diunduh lalu pastikan seluruh gambar CMS/MinIO termuat utuh & berformat .webp.
            await expect
                .poll(
                    async () =>
                        page.evaluate(() => {
                            const cmsImgs = Array.from(document.querySelectorAll<HTMLImageElement>('img')).filter((img) =>
                                /\/(banners|articles|news|promotions|facility_services|room_facilities)\//.test(img.src),
                            );
                            return cmsImgs.every((img) => img.complete && img.naturalWidth > 0);
                        }),
                    { timeout: 15_000, intervals: [400, 600, 1000] },
                )
                .toBe(true);

            const imageAudit = await page.evaluate(() => {
                const cmsImgs = Array.from(document.querySelectorAll<HTMLImageElement>('img')).filter((img) =>
                    /\/(banners|articles|news|promotions|facility_services|room_facilities)\//.test(img.src),
                );
                return {
                    totalCmsImages: cmsImgs.length,
                    broken: cmsImgs.filter((img) => !img.complete || img.naturalWidth === 0).map((img) => img.src),
                    nonWebp: cmsImgs.filter((img) => !img.src.toLowerCase().includes('.webp')).map((img) => img.src),
                };
            });
            expect(imageAudit.totalCmsImages, 'Expected at least 1 CMS media image rendered on WEB home').toBeGreaterThan(0);
            expect(imageAudit.broken, `Broken CMS images on WEB home: ${imageAudit.broken.join(', ')}`).toEqual([]);
            expect(imageAudit.nonWebp, `Expected all CMS images converted to .webp: ${imageAudit.nonWebp.join(', ')}`).toEqual([]);
        });

        await test.step('2. Katalog Publik: Promotions (featured Promo #2), Fasilitas, Ruang Perawatan (+Repeater), Perpustakaan Online PDF, Formulir & Dokter SIMRS', async () => {
            await page.goto(`${cfg.webBaseUrl}/promotions`, { waitUntil: 'networkidle' });
            await expect(page.locator('[data-promo-featured-wrap]')).toContainText(state.promoTwo.titleId);

            await page.goto(`${cfg.webBaseUrl}/fasilitas`, { waitUntil: 'networkidle' });
            await expect(page.locator('body')).toContainText(state.facility.nameId);

            await page.goto(`${cfg.webBaseUrl}/ruang-perawatan`, { waitUntil: 'networkidle' });
            await expect(page.locator('body')).toContainText(state.room.nameId);
            await page.goto(`${cfg.webBaseUrl}/ruang-perawatan/${state.room.slugId}`, { waitUntil: 'networkidle' });
            await expect(page.locator('body')).toContainText(state.room.nameId);
            await expect(page.locator('body')).toContainText(state.room.amenityId);

            await page.goto(`${cfg.webBaseUrl}/perpustakaan-online`, { waitUntil: 'networkidle' });
            await expect(page.locator('body')).toContainText(state.libraryMain.titleId);
            const pdfLinks = await page.locator('a[href*="/file?download=1"], a[href*=".pdf"], a[href*="online-libraries"]').count();
            expect(pdfLinks, 'Expected downloadable PDF link on Online Library page').toBeGreaterThan(0);

            const legacyCatalogResp = await page.request.get(`${cfg.webBaseUrl}/formulir`);
            expect(legacyCatalogResp.status()).toBe(404);

            await page.goto(`${cfg.webBaseUrl}/forms/${state.dynamicForm.publicToken}`, { waitUntil: 'networkidle' });
            await expect(page.locator('body')).toContainText(state.dynamicForm.title);

            if (state.doctor.enriched && state.doctor.paramedicCode) {
                const docResp = await page.goto(
                    `${cfg.webBaseUrl}/dokter/profil/${state.doctor.paramedicCode}`,
                    { waitUntil: 'networkidle' },
                );
                expect(docResp?.status()).toBe(200);
                await expect(page.locator('body')).toContainText(state.doctor.focusId);
            }
        });

        await test.step('3. Exact-Match Slug (CMS API 404 lintas bahasa) & Switch Bahasa ID <-> EN via alternate_slugs', async () => {
            await page.goto(`${cfg.webBaseUrl}/lang/id`, { waitUntil: 'networkidle' });

            // CMS API exact-match wajib 404 jika mengakses slug EN pada lang=id.
            const apiMismatch = await cmsApiJson('GET', `/api/v1/cms/articles/${state.article.slugEn}?lang=id`);
            expect(apiMismatch.status).toBe(404);

            // WEB otomatis mengalihkan slug EN ke slug ID saat sesi aktif ID.
            await page.goto(`${cfg.webBaseUrl}/articles/${state.article.slugEn}`, { waitUntil: 'networkidle' });
            await expect(page).toHaveURL(new RegExp(`/articles/${state.article.slugId}$`));
            await expect(page.locator('body')).toContainText(state.article.titleId);

            await page.locator('#languageDropdown').click();
            await page.locator('.nav-lang-dropdown a', { hasText: 'English' }).click();
            await expect(page).toHaveURL(new RegExp(`/articles/${state.article.slugEn}$`));
            await expect(page.locator('body')).toContainText(state.article.titleEn);

            // Lanjut ke Berita EN lalu balik ke ID via alternate_slugs.
            await page.goto(`${cfg.webBaseUrl}/news/${state.news.slugEn}`, { waitUntil: 'networkidle' });
            await expect(page.locator('body')).toContainText(state.news.titleEn);

            await page.locator('#languageDropdown').click();
            await page.locator('.nav-lang-dropdown a', { hasText: 'Indonesia' }).click();
            await expect(page).toHaveURL(new RegExp(`/news/${state.news.slugId}$`));
            await expect(page.locator('body')).toContainText(state.news.titleId);
        });

        await test.step('4. Live Webhook End-to-End (Edit Judul Artikel di CMS -> cms_worker -> Redis WEB -> Reload WEB)', async () => {
            // Panaskan cache halaman detail artikel pada Redis WEB.
            await page.goto(`${cfg.webBaseUrl}/lang/id`, { waitUntil: 'networkidle' });
            await page.goto(`${cfg.webBaseUrl}/articles/${state.article.slugId}`, { waitUntil: 'networkidle' });
            await expect(page.locator('body')).toContainText(state.article.titleId);

            // Ubah judul artikel melalui UI CMS.
            await ensureSuperAdminLoggedIn(page);
            await page.goto(`${cfg.cmsBaseUrl}/admin/articles`, { waitUntil: 'networkidle' });
            await searchTable(page, state.article.titleId);
            await page.locator('table tbody tr', { hasText: state.article.titleId }).first().locator('a[href*="/edit"]').first().click();
            await page.waitForLoadState('networkidle');

            const updatedTitleId = `${state.article.titleId} [HUMAN WEBHOOK OK]`;
            await page.locator('input[id$="title.id"]').fill(updatedTitleId);
            await Promise.all([
                page.waitForLoadState('networkidle'),
                page.locator('main form button[type="submit"]').first().click(),
            ]);
            await page.waitForTimeout(1000);

            await expect
                .poll(
                    async () => {
                        await page.goto(`${cfg.webBaseUrl}/articles/${state.article.slugId}`, { waitUntil: 'networkidle' });
                        return (await page.locator('body').textContent()) ?? '';
                    },
                    {
                        message: 'Expected live CMS -> cms_worker -> WEB Redis webhook invalidation to update article title',
                        timeout: 30_000,
                        intervals: [1500, 2000, 3000],
                    },
                )
                .toContain('[HUMAN WEBHOOK OK]');
        });

        errors.assertZeroErrors('spec04');
    });
});
