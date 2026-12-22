import { expect, test } from '@playwright/test';
import {
    ensureHumanFixtures,
    getDockerHumanConfig,
    loadRunState,
    updateRunState,
} from '../support/config';
import {
    attachHumanErrorTracker,
    ensureSuperAdminLoggedIn,
    searchTable,
    setFilamentToggle,
    submitCreateForm,
    uploadFilePond,
} from '../support/helpers';

const cfg = getDockerHumanConfig();

test.describe('02 - Pure UI Content Authoring across All 9 CMS Modules (Zero Seeder)', () => {
    test('authors Banner, Article, News (Draft -> HMAC Preview -> Publish), Promo Categories, Promotions (is_featured exclusivity), Facility, Room (+Repeater), Online Library PDF, SiteTheme, and CRM Topics 100% via UI', async ({
        browser,
        page,
    }) => {
        const state = loadRunState();
        const fixtures = ensureHumanFixtures();
        const tag = state.runTag;
        const errors = attachHumanErrorTracker(page, 'spec02-content-authoring');

        await ensureSuperAdminLoggedIn(page);

        await test.step('1. Banner Promosi (/admin/banner-promotions/create) + Upload PNG -> WebP', async () => {
            const titleId = `Banner Layanan Unggulan Human ${tag}`;
            const slugId = `banner-layanan-unggulan-human-${tag}`;
            const titleEn = `Human Featured Service Banner ${tag}`;
            const slugEn = `human-featured-service-banner-${tag}`;

            await page.goto(`${cfg.cmsBaseUrl}/admin/banner-promotions/create`, { waitUntil: 'networkidle' });
            await page.locator('input[id$="title.id"]').fill(titleId);
            await page.locator('input[id$="title.id"]').blur();
            await page.locator('input[id$="slug.id"]').fill(slugId);

            await page.locator('input[id$="title.en"]').fill(titleEn);
            await page.locator('input[id$="title.en"]').blur();
            await page.locator('input[id$="slug.en"]').fill(slugEn);

            await uploadFilePond(page, fixtures.samplePngPath);
            await setFilamentToggle(page, 'is_active', true);

            await submitCreateForm(page, /\/admin\/banner-promotions(\/\d+(\/edit)?)?$/);

            updateRunState((s) => {
                s.banner = { titleId, titleEn, slugId, slugEn };
            });
        });

        await test.step('2. Artikel Kesehatan (/admin/articles/create) + RichEditor + Upload PNG -> WebP', async () => {
            const titleId = `Panduan Jantung Sehat Human ${tag}`;
            const slugId = `panduan-jantung-sehat-human-${tag}`;
            const titleEn = `Human Healthy Heart Guide ${tag}`;
            const slugEn = `human-healthy-heart-guide-${tag}`;

            await page.goto(`${cfg.cmsBaseUrl}/admin/articles/create`, { waitUntil: 'networkidle' });
            await page.locator('input[id$="title.id"]').fill(titleId);
            await page.locator('input[id$="title.id"]').blur();
            await page.locator('input[id$="slug.id"]').fill(slugId);
            await page.locator('input[id$="tags.id"]').fill('Kardiologi');
            await page.locator('textarea[id$="shorts.id"]').fill('Ringkasan panduan menjaga kesehatan jantung dari RS St. Elisabeth Semarang.');

            await page.locator('input[id$="title.en"]').fill(titleEn);
            await page.locator('input[id$="title.en"]').blur();
            await page.locator('input[id$="slug.en"]').fill(slugEn);
            await page.locator('input[id$="tags.en"]').fill('Cardiology');
            await page.locator('textarea[id$="shorts.en"]').fill('Summary guide to maintaining heart health from St. Elisabeth Hospital Semarang.');

            const editors = page.locator('.fi-fo-rich-editor [contenteditable="true"]');
            await editors.nth(0).click();
            await editors.nth(0).fill('Konten edukasi kesehatan jantung lengkap Bahasa Indonesia hasil authoring murni UI.');
            await editors.nth(1).click();
            await editors.nth(1).fill('Complete English heart health education content authored purely through the UI.');

            await page.locator('input[id$="author"]').fill('Tim Edukasi Medis RS');
            await uploadFilePond(page, fixtures.samplePngPath);
            await setFilamentToggle(page, 'is_active', true);

            await submitCreateForm(page, /\/admin\/articles(\/\d+(\/edit)?)?$/);

            updateRunState((s) => {
                s.article = { titleId, titleEn, slugId, slugEn };
            });
        });

        await test.step('3. Berita ElisaNews: Draf -> Cek 404 di WEB -> Pratinjau Token HMAC /preview -> Publikasikan', async () => {
            const titleId = `Peresmian Layanan Baru Human ${tag}`;
            const slugId = `peresmian-layanan-baru-human-${tag}`;
            const titleEn = `New Service Inauguration Human ${tag}`;
            const slugEn = `new-service-inauguration-human-${tag}`;

            await page.goto(`${cfg.cmsBaseUrl}/admin/news/create`, { waitUntil: 'networkidle' });
            await page.locator('input[id$="title.id"]').fill(titleId);
            await page.locator('input[id$="title.id"]').blur();
            await page.locator('input[id$="slug.id"]').fill(slugId);
            await page.locator('input[id$="category.id"]').fill('Berita RS');
            await page.locator('textarea[id$="shorts.id"]').fill('Ringkasan berita peresmian fasilitas layanan baru di RS St. Elisabeth.');

            await page.locator('input[id$="title.en"]').fill(titleEn);
            await page.locator('input[id$="title.en"]').blur();
            await page.locator('input[id$="slug.en"]').fill(slugEn);
            await page.locator('input[id$="category.en"]').fill('Hospital News');
            await page.locator('textarea[id$="shorts.en"]').fill('Summary of new service inauguration news at St. Elisabeth Hospital.');

            const editors = page.locator('.fi-fo-rich-editor [contenteditable="true"]');
            await editors.nth(0).click();
            await editors.nth(0).fill('Isi berita draf dwibahasa Indonesia untuk uji pratinjau token HMAC sebelum tayang.');
            await editors.nth(1).click();
            await editors.nth(1).fill('Bilingual English draft news body for HMAC token preview verification prior to publishing.');

            await page.locator('input[id$="author"]').fill('Humas RS Elisabeth');
            await uploadFilePond(page, fixtures.samplePngPath);

            // Simpan dulu sebagai Draf (is_published OFF).
            await setFilamentToggle(page, 'is_published', false);
            await submitCreateForm(page, /\/admin\/news(\/\d+(\/edit)?)?$/);

            if (!page.url().includes('/edit')) {
                await searchTable(page, titleId);
                await expect(page.locator('table tbody')).toContainText(titleId, { timeout: 15_000 });
                await page.locator('table tbody tr', { hasText: titleId }).first().locator('a[href*="/edit"]').first().click();
                await page.waitForLoadState('networkidle');
            }

            // Pastikan slug draf mengembalikan HTTP 404 pada publik WEB.
            const publicDraftResp = await page.request.get(`${cfg.webBaseUrl}/news/${slugId}`);
            expect(publicDraftResp.status()).toBe(404);

            // Klik tombol Pratinjau di Web -> buka tautan bertoken HMAC /preview di konteks browser WEB.
            const previewBtn = page.getByRole('button', { name: /Pratinjau di Web|Preview on Web/i }).first();
            await expect(previewBtn).toBeVisible();
            await previewBtn.click();

            const previewModal = page.locator('.fi-modal-window').last();
            await expect(previewModal).toBeVisible({ timeout: 10_000 });
            const signedLink = previewModal.locator('a[href*="/preview"]').first();
            await expect(signedLink).toBeVisible({ timeout: 10_000 });
            const signedHref = (await signedLink.getAttribute('href')) ?? '';
            expect(signedHref).toContain('/preview');

            const previewUrl = signedHref.replace(/^https?:\/\/[^/]+/, cfg.webBaseUrl);
            const previewCtx = await browser.newContext({ ignoreHTTPSErrors: true });
            const previewPage = await previewCtx.newPage();
            await previewPage.goto(previewUrl, { waitUntil: 'networkidle' });
            await expect(previewPage.locator('body')).toContainText(titleId);
            await previewCtx.close();

            // Tutup modal pratinjau lalu ubah status berita menjadi Tayang (is_published ON).
            await page.keyboard.press('Escape');
            await expect(previewModal).toBeHidden({ timeout: 10_000 });
            await setFilamentToggle(page, 'is_published', true);

            await Promise.all([
                page.waitForLoadState('networkidle'),
                page.locator('main form button[type="submit"]').first().click(),
            ]);
            await page.waitForTimeout(500);

            updateRunState((s) => {
                s.news = { titleId, titleEn, slugId, slugEn };
            });
        });

        await test.step('4. Kategori Promosi (Utama + Lifecycle) & 2 Promosi Aktif (Uji Eksklusivitas Tunggal is_featured)', async () => {
            const createPromoCategory = async (nameId: string, nameEn: string, slug: string): Promise<void> => {
                await page.goto(`${cfg.cmsBaseUrl}/admin/promotion-categories/create`, { waitUntil: 'networkidle' });
                await page.locator('input[id$="name.id"]').fill(nameId);
                await page.locator('input[id$="name.id"]').blur();
                await page.locator('input[id$="name.en"]').fill(nameEn);
                await page.locator('input[id$="slug"]').fill(slug);
                await setFilamentToggle(page, 'is_active', true);
                await submitCreateForm(page, /\/admin\/promotion-categories(\/\d+(\/edit)?)?$/);
            };

            const catMain = {
                nameId: `Screening Kesehatan Human ${tag}`,
                nameEn: `Human Health Screening ${tag}`,
                slug: `screening-kesehatan-human-${tag}`,
            };
            const catLife = {
                nameId: `Kategori Promo Uji Hapus ${tag}`,
                nameEn: `Lifecycle Delete Promo Category ${tag}`,
                slug: `kategori-promo-uji-hapus-${tag}`,
            };

            await createPromoCategory(catMain.nameId, catMain.nameEn, catMain.slug);
            await createPromoCategory(catLife.nameId, catLife.nameEn, catLife.slug);

            const createPromotion = async (
                titleId: string,
                slugId: string,
                titleEn: string,
                slugEn: string,
                featured: boolean,
            ): Promise<void> => {
                await page.goto(`${cfg.cmsBaseUrl}/admin/promotions/create`, { waitUntil: 'networkidle' });
                await page.locator('input[id$="title.id"]').fill(titleId);
                await page.locator('input[id$="title.id"]').blur();
                await page.locator('input[id$="slug.id"]').fill(slugId);
                await page.locator('textarea[id$="shorts.id"]').fill('Ringkasan paket promosi kesehatan RS St. Elisabeth Semarang.');

                await page.locator('input[id$="title.en"]').fill(titleEn);
                await page.locator('input[id$="title.en"]').blur();
                await page.locator('input[id$="slug.en"]').fill(slugEn);
                await page.locator('textarea[id$="shorts.en"]').fill('Summary of St. Elisabeth Hospital Semarang health promotion package.');

                const editors = page.locator('.fi-fo-rich-editor [contenteditable="true"]');
                await editors.nth(0).click();
                await editors.nth(0).fill('Deskripsi lengkap paket promosi kesehatan dalam Bahasa Indonesia.');
                await editors.nth(1).click();
                await editors.nth(1).fill('Complete health promotion package description in English.');

                const confirmNoEndDate = page.locator('input[type="checkbox"][id*="confirm_no_end_date"]').first();
                if (await confirmNoEndDate.isVisible().catch(() => false)) {
                    await confirmNoEndDate.check();
                }

                await uploadFilePond(page, fixtures.samplePngPath);
                await setFilamentToggle(page, 'is_active', true);
                await setFilamentToggle(page, 'is_featured', featured);
                await submitCreateForm(page, /\/admin\/promotions(\/\d+(\/edit)?)?$/);
            };

            const promo1 = {
                titleId: `Promo MCU Awal Human ${tag}`,
                slugId: `promo-mcu-awal-human-${tag}`,
                titleEn: `Initial MCU Promo Human ${tag}`,
                slugEn: `initial-mcu-promo-human-${tag}`,
            };
            const promo2 = {
                titleId: `Promo MCU Unggulan Human ${tag}`,
                slugId: `promo-mcu-unggulan-human-${tag}`,
                titleEn: `Featured MCU Promo Human ${tag}`,
                slugEn: `featured-mcu-promo-human-${tag}`,
            };

            await createPromotion(promo1.titleId, promo1.slugId, promo1.titleEn, promo1.slugEn, true);
            await createPromotion(promo2.titleId, promo2.slugId, promo2.titleEn, promo2.slugEn, true);

            // Buktikan eksklusivitas tunggal is_featured lewat UI: Promo #1 otomatis non-unggulan setelah Promo #2 diaktifkan.
            await page.goto(`${cfg.cmsBaseUrl}/admin/promotions`, { waitUntil: 'networkidle' });
            await searchTable(page, promo1.titleId);
            await page.locator('table tbody tr', { hasText: promo1.titleId }).first().locator('a[href*="/edit"]').first().click();
            await page.waitForLoadState('networkidle');
            const promo1Featured = page.locator('button[role="switch"][id*="is_featured"]').first();
            await expect(promo1Featured).toHaveAttribute('aria-checked', 'false');

            updateRunState((s) => {
                s.promoCategoryMain = catMain;
                s.promoCategoryLifecycle = catLife;
                s.promoOne = promo1;
                s.promoTwo = promo2;
            });
        });

        await test.step('5. Fasilitas & Layanan (/admin/facility-services/create) + Tags + Upload PNG -> WebP', async () => {
            const nameId = `Pusat Diagnostik Terpadu Human ${tag}`;
            const slugId = `pusat-diagnostik-terpadu-human-${tag}`;
            const nameEn = `Human Integrated Diagnostic Center ${tag}`;
            const slugEn = `human-integrated-diagnostic-center-${tag}`;

            await page.goto(`${cfg.cmsBaseUrl}/admin/facility-services/create`, { waitUntil: 'networkidle' });
            await page.locator('input[id$="name.id"]').fill(nameId);
            await page.locator('input[id$="name.id"]').blur();
            await page.locator('input[id$="slug.id"]').fill(slugId);
            await page.locator('textarea[id$="short_description.id"]').fill('Layanan diagnostik modern dengan peralatan lengkap 24 jam.');

            await page.locator('input[id$="name.en"]').fill(nameEn);
            await page.locator('input[id$="name.en"]').blur();
            await page.locator('input[id$="slug.en"]').fill(slugEn);
            await page.locator('textarea[id$="short_description.en"]').fill('Modern 24-hour diagnostic services with comprehensive equipment.');

            const editors = page.locator('.fi-fo-rich-editor [contenteditable="true"]');
            await editors.nth(0).click();
            await editors.nth(0).fill('Deskripsi lengkap fasilitas diagnostik terpadu Bahasa Indonesia.');
            await editors.nth(1).click();
            await editors.nth(1).fill('Complete description of the integrated diagnostic center in English.');

            await page.locator('select[id$="category"]').first().selectOption('Layanan Medis');

            const tagsInput = page.locator('.fi-fo-tags-input input[type="text"], input[id*="highlights"]').first();
            await tagsInput.fill('Layanan 24 Jam');
            await tagsInput.press('Enter');
            await tagsInput.fill('Dokter Spesialis');
            await tagsInput.press('Enter');

            await uploadFilePond(page, fixtures.samplePngPath);
            await setFilamentToggle(page, 'is_active', true);

            await submitCreateForm(page, /\/admin\/facility-services(\/\d+(\/edit)?)?$/);

            updateRunState((s) => {
                s.facility = { nameId, nameEn, slugId, slugEn };
            });
        });

        await test.step('6. Kamar Rawat Inap (/admin/room-facilities/create) + Repeater Fasilitas Utama + Upload PNG', async () => {
            const nameId = `Paviliun VIP Human ${tag}`;
            const slugId = `paviliun-vip-human-${tag}`;
            const nameEn = `Human VIP Pavilion ${tag}`;
            const slugEn = `human-vip-pavilion-${tag}`;
            const amenityId = 'Air Conditioner (AC)';
            const amenityEn = 'Air Conditioner (AC)';

            await page.goto(`${cfg.cmsBaseUrl}/admin/room-facilities/create`, { waitUntil: 'networkidle' });
            await page.locator('input[id$="name.id"]').fill(nameId);
            await page.locator('input[id$="name.id"]').blur();
            await page.locator('input[id$="slug.id"]').fill(slugId);
            await page.locator('textarea[id$="tagline.id"]').fill('Ruang rawat inap nyaman dengan privasi keluarga.');
            await page.locator('textarea[id$="description.id"]').fill('Deskripsi lengkap kamar VIP rawat inap RS St. Elisabeth Semarang.');

            await page.locator('input[id$="name.en"]').fill(nameEn);
            await page.locator('input[id$="name.en"]').blur();
            await page.locator('input[id$="slug.en"]').fill(slugEn);
            await page.locator('textarea[id$="tagline.en"]').fill('Comfortable inpatient suite with family privacy.');
            await page.locator('textarea[id$="description.en"]').fill('Full description of St. Elisabeth Hospital Semarang VIP inpatient suite.');

            await uploadFilePond(page, fixtures.samplePngPath);

            // Tambah 1 item pada Repeater main_amenities.
            await page.getByRole('button', { name: /\+\s*Tambah Fasilitas Utama|\+\s*Add/i }).first().click();
            const amenityIdInput = page.locator('input[id*="main_amenities"][id$="name.id"]').first();
            const amenityEnInput = page.locator('input[id*="main_amenities"][id$="name.en"]').first();
            await expect(amenityIdInput).toBeVisible({ timeout: 10_000 });
            await amenityIdInput.fill(amenityId);
            await amenityEnInput.fill(amenityEn);

            await page.locator('input[id$="bed_count"]').fill('1');
            await page.locator('input[id$="max_companion"]').fill('2');
            await setFilamentToggle(page, 'is_active', true);

            await submitCreateForm(page, /\/admin\/room-facilities(\/\d+(\/edit)?)?$/);

            updateRunState((s) => {
                s.room = { nameId, nameEn, slugId, slugEn, amenityId, amenityEn };
            });
        });

        await test.step('7. Perpustakaan Online (/admin/online-libraries/create): 2 Dokumen PDF (Utama + Lifecycle Hard-Delete)', async () => {
            const createLibraryDoc = async (
                titleId: string,
                slugId: string,
                titleEn: string,
                slugEn: string,
            ): Promise<void> => {
                await page.goto(`${cfg.cmsBaseUrl}/admin/online-libraries/create`, { waitUntil: 'networkidle' });
                await page.locator('input[id$="title.id"]').fill(titleId);
                await page.locator('input[id$="title.id"]').blur();
                await page.locator('input[id$="slug.id"]').fill(slugId);
                await page.locator('input[id$="category.id"]').fill('Panduan Pasien');

                await page.locator('input[id$="title.en"]').fill(titleEn);
                await page.locator('input[id$="title.en"]').blur();
                await page.locator('input[id$="slug.en"]').fill(slugEn);
                await page.locator('input[id$="category.en"]').fill('Patient Guide');

                const editors = page.locator('.fi-fo-rich-editor [contenteditable="true"]');
                await editors.nth(0).click();
                await editors.nth(0).fill('Dokumen panduan resmi pasien rawat inap dan rawat jalan.');
                await editors.nth(1).click();
                await editors.nth(1).fill('Official patient guide document for inpatient and outpatient care.');

                await uploadFilePond(page, fixtures.samplePdfPath);
                await setFilamentToggle(page, 'is_published', true);
                await submitCreateForm(page, /\/admin\/online-libraries(\/\d+(\/edit)?)?$/);
            };

            const libMain = {
                titleId: `Panduan Pasien Human ${tag}`,
                slugId: `panduan-pasien-human-${tag}`,
                titleEn: `Human Patient Guide ${tag}`,
                slugEn: `human-patient-guide-${tag}`,
            };
            const libLife = {
                titleId: `Dokumen PDF Uji Hapus ${tag}`,
                slugId: `dokumen-pdf-uji-hapus-${tag}`,
                titleEn: `Lifecycle Delete PDF Document ${tag}`,
                slugEn: `lifecycle-delete-pdf-document-${tag}`,
            };

            await createLibraryDoc(libMain.titleId, libMain.slugId, libMain.titleEn, libMain.slugEn);
            await createLibraryDoc(libLife.titleId, libLife.slugId, libLife.titleEn, libLife.slugEn);

            updateRunState((s) => {
                s.libraryMain = libMain;
                s.libraryLifecycle = libLife;
            });
        });

        await test.step('8. Tema Website (/admin/site-themes/create): Tema Natal Aktif + Greeting Modal Bilingual', async () => {
            const themeName = `Tema Natal Human UI ${tag}`;
            const version = `christmas-human-${tag}`;
            const greetingTitleId = `Selamat Natal RS Elisabeth Human ${tag}`;
            const greetingTitleEn = `Merry Christmas St Elisabeth Human ${tag}`;

            await page.goto(`${cfg.cmsBaseUrl}/admin/site-themes/create`, { waitUntil: 'networkidle' });
            await page.locator('input[id$="name"]').first().fill(themeName);
            await page.locator('input[id$="campaign_version"]').first().fill(version);
            await setFilamentToggle(page, 'is_active', true);
            await setFilamentToggle(page, 'snow_enabled', true);
            await setFilamentToggle(page, 'ornaments_enabled', true);
            await setFilamentToggle(page, 'greeting_modal_enabled', true);

            await page.locator('input[id$="greeting_badge.id"]').fill('Ucapan Natal RS Elisabeth');
            await page.locator('input[id$="greeting_badge.en"]').fill('St Elisabeth Christmas Greeting');
            await page.locator('input[id$="greeting_title.id"]').fill(greetingTitleId);
            await page.locator('input[id$="greeting_title.en"]').fill(greetingTitleEn);
            await page.locator('textarea[id$="greeting_message.id"]').fill('Damai dan sukacita Natal menyertai seluruh pasien dan keluarga.');
            await page.locator('textarea[id$="greeting_message.en"]').fill('May Christmas peace and joy accompany all patients and families.');

            await submitCreateForm(page, /\/admin\/site-themes(\/\d+(\/edit)?)?$/);

            updateRunState((s) => {
                s.siteTheme = { name: themeName, version, greetingTitleId, greetingTitleEn };
            });
        });

        await test.step('9. Topik Prospek CRM (/admin/crm-lead-topics/create): Utama + Lifecycle Hard-Delete', async () => {
            const createTopic = async (nameId: string, nameEn: string, slug: string): Promise<void> => {
                await page.goto(`${cfg.cmsBaseUrl}/admin/crm-lead-topics/create`, { waitUntil: 'networkidle' });
                await page.locator('input[id$="name.id"]').fill(nameId);
                await page.locator('input[id$="name.id"]').blur();
                await page.locator('input[id$="name.en"]').fill(nameEn);
                await page.locator('input[id$="slug"]').fill(slug);
                await setFilamentToggle(page, 'is_active', true);
                await submitCreateForm(page, /\/admin\/crm-lead-topics(\/\d+(\/edit)?)?$/);
            };

            const topicMain = {
                nameId: `Konsultasi MCU Human ${tag}`,
                nameEn: `Human MCU Consultation ${tag}`,
                slug: `konsultasi-mcu-human-${tag}`,
            };
            const topicLife = {
                nameId: `Topik Prospek Uji Hapus ${tag}`,
                nameEn: `Lifecycle Delete Lead Topic ${tag}`,
                slug: `topik-prospek-uji-hapus-${tag}`,
            };

            await createTopic(topicMain.nameId, topicMain.nameEn, topicMain.slug);
            await createTopic(topicLife.nameId, topicLife.nameEn, topicLife.slug);

            updateRunState((s) => {
                s.crmTopicMain = topicMain;
                s.crmTopicLifecycle = topicLife;
            });
        });

        errors.assertZeroErrors('spec02');
    });
});
