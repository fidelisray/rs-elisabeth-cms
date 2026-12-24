import { expect, test } from '@playwright/test';
import { getDockerHumanConfig, loadRunState, updateRunState } from '../support/config';
import {
    attachHumanErrorTracker,
    ensureSuperAdminLoggedIn,
    setFilamentToggle,
} from '../support/helpers';

const cfg = getDockerHumanConfig();

test.describe('03 - Pure UI Dynamic Form 4-Step Wizard Builder & SIMRS Doctor Immutability/Enrichment', () => {
    test('builds and publishes a 2-section Dynamic Form via UI Wizard and validates DoctorPolicy immutability + profile enrichment', async ({
        page,
    }) => {
        const state = loadRunState();
        const tag = state.runTag;
        const errors = attachHumanErrorTracker(page, 'spec03-wizard-and-doctor');

        await ensureSuperAdminLoggedIn(page);

        await test.step('1. Dynamic Form Builder 4-Step Wizard (2 section: short_text, radio, rating, file_upload -> Publish)', async () => {
            const formTitle = `Survei Pasien Human UI ${tag}`;
            const formSlug = `survei-pasien-human-ui-${tag}`;

            await page.goto(`${cfg.cmsBaseUrl}/admin/dynamic-forms/create`, { waitUntil: 'networkidle' });

            // Verifikasi 4 langkah wizard terpasang.
            await expect(page.locator('.fi-sc-wizard-header-step, [role="tablist"] li')).toHaveCount(4);

            // Step 1: Identitas Formulir.
            const titleInput = page.locator('input[id$="title"]').first();
            await titleInput.fill(formTitle);
            await titleInput.blur();

            const nextBtn = page
                .locator('.fi-sc-wizard-footer button')
                .filter({ hasText: /Next|Lanjut|Berikutnya/i })
                .first();
            await nextBtn.click();

            // Step 2: Section 1 (Identitas Kunjungan: short_text + radio).
            const section1Title = page.locator('.rse-df-sections-repeater input[id$=".title"]').nth(0);
            await expect(section1Title).toBeVisible({ timeout: 15_000 });
            await section1Title.fill('Identitas Kunjungan');
            await section1Title.blur();

            const field1Label = page.locator('[data-df-field-label="1"]').nth(0);
            await field1Label.fill('Nama Lengkap Responden');
            await field1Label.blur();

            // Tambah Pertanyaan #2 pada Section 1 (Radio).
            await page
                .locator('.rse-df-fields-repeater')
                .nth(0)
                .getByRole('button', { name: /Tambah Pertanyaan|Add Question/i })
                .click();
            const field2Label = page.locator('[data-df-field-label="1"]').nth(1);
            await expect(field2Label).toBeVisible({ timeout: 15_000 });
            await field2Label.fill('Unit Poli Kunjungan');
            await field2Label.blur();

            const field2Type = page.locator('[data-df-field-type="1"]').nth(1);
            await field2Type.selectOption('radio');
            const optionEditor = page.locator('[data-rse-option-list-editor="1"]').first();
            await expect(optionEditor).toBeVisible({ timeout: 15_000 });
            await optionEditor.locator('[data-rse-opt-label-input="0"]').fill('Poli Jantung');
            await optionEditor.locator('[data-rse-opt-label-input="0"]').blur();
            await optionEditor.locator('[data-rse-opt-label-input="1"]').fill('Poli Penyakit Dalam');
            await optionEditor.locator('[data-rse-opt-label-input="1"]').blur();

            // Tambah Section 2 (Evaluasi & Lampiran: rating + file_upload s3_private).
            await page
                .locator('.rse-df-sections-repeater')
                .getByRole('button', { name: /Tambah Bagian|Add Section/i })
                .last()
                .click();
            const section2Title = page.locator('.rse-df-sections-repeater input[id$=".title"]').nth(1);
            await expect(section2Title).toBeVisible({ timeout: 15_000 });
            await section2Title.fill('Evaluasi dan Lampiran');
            await section2Title.blur();

            const field3Label = page.locator('[data-df-field-label="1"]').nth(2);
            await expect(field3Label).toBeVisible({ timeout: 15_000 });
            await field3Label.fill('Penilaian Kenyamanan Ruang Tunggu');
            await field3Label.blur();
            await page.locator('[data-df-field-type="1"]').nth(2).selectOption('rating');
            await page.waitForTimeout(500);

            await page
                .locator('.rse-df-fields-repeater')
                .nth(1)
                .getByRole('button', { name: /Tambah Pertanyaan|Add Question/i })
                .click();
            const field4Label = page.locator('[data-df-field-label="1"]').nth(3);
            await expect(field4Label).toBeVisible({ timeout: 15_000 });
            await field4Label.fill('Lampiran Bukti Kunjungan');
            await field4Label.blur();
            await page.locator('[data-df-field-type="1"]').nth(3).selectOption('file_upload');
            await page.waitForTimeout(600);

            // Step 2 -> Step 3 (Logika Kondisional).
            await nextBtn.click();
            await expect(page.locator('[data-rse-logic-guide]')).toBeVisible({ timeout: 15_000 });

            // Step 3 -> Step 4 (Jadwal, Kuota & Publikasi).
            await nextBtn.click();
            await expect(page.locator('[data-rse-step4-loaded="1"]')).toBeVisible({ timeout: 15_000 });
            await expect(page.locator('.fi-sc-wizard-step').nth(3)).toContainText(
                /Pertanyaan Input:\s*4|Input Questions:\s*4/,
            );

            // Publikasikan langsung (tautan privat berbasis token dibuat otomatis).
            await setFilamentToggle(page, 'publish_now', true);

            const submitBtn = page.locator('button[data-rse-df-submit="1"]').first();
            await expect(submitBtn).toBeVisible();
            await Promise.all([
                page.waitForURL((u) => /\/admin\/dynamic-forms\/\d+$/.test(u.pathname), { timeout: 30_000 }),
                submitBtn.click(),
            ]);
            await page.waitForLoadState('networkidle');

            // Verifikasi mendarat di ViewDynamicForm dengan ringkasan, Tautan & QR Code, serta Pratinjau Interaktif.
            await expect(page.locator('main')).toContainText(formTitle, { timeout: 15_000 });
            const shareBtnOnView = page.getByRole('button', { name: /Tautan & QR Code|Link & QR Code/i }).first();
            await expect(shareBtnOnView).toBeVisible({ timeout: 10_000 });
            await shareBtnOnView.click();
            const shareModal = page.locator('.fi-modal-window:visible').last();
            await expect(shareModal).toBeVisible({ timeout: 15_000 });
            const publicUrlInput = shareModal.locator('#rse-share-public-url');
            await expect(publicUrlInput).toBeVisible({ timeout: 10_000 });
            const publicFormUrl = await publicUrlInput.inputValue();
            const tokenMatch = publicFormUrl.match(/\/forms\/([A-Za-z0-9]{24})(?:$|\?)/);
            expect(tokenMatch, `Expected /forms/<24-char token> URL in Share Modal, got: ${publicFormUrl}`).toBeTruthy();
            const formPublicToken = tokenMatch![1];
            await page.keyboard.press('Escape');
            await expect(shareModal).toBeHidden({ timeout: 10_000 });

            const previewBtnOnView = page.getByRole('button', { name: /Pratinjau Interaktif|Interactive Preview/i }).first();
            await expect(previewBtnOnView).toBeVisible({ timeout: 10_000 });
            await previewBtnOnView.click();
            const previewModal = page.locator('.fi-modal-window:visible').last();
            await expect(previewModal).toBeVisible({ timeout: 15_000 });
            await expect(previewModal).toContainText(formTitle);
            await page.keyboard.press('Escape');
            await expect(previewModal).toBeHidden({ timeout: 10_000 });

            // Buka halaman EditDynamicForm dari View, simpan perubahan, dan pastikan redirect kembali ke Index (/admin/dynamic-forms).
            const editLinkOnView = page.locator('a[href*="/admin/dynamic-forms/"][href$="/edit"]').first();
            await expect(editLinkOnView).toBeVisible({ timeout: 10_000 });
            await Promise.all([
                page.waitForURL((u) => /\/admin\/dynamic-forms\/\d+\/edit$/.test(u.pathname), { timeout: 25_000 }),
                editLinkOnView.click(),
            ]);
            await page.waitForLoadState('networkidle');

            // Lompat langsung ke Step 4 (hasSkippableSteps = true pada EditDynamicForm) lalu simpan.
            await page.locator('.fi-sc-wizard-header-step-btn').nth(3).click();
            await expect(page.locator('[data-rse-step4-loaded="1"]')).toBeVisible({ timeout: 15_000 });
            const saveEditBtn = page.locator('button[data-rse-df-submit="1"]').first();
            await expect(saveEditBtn).toBeVisible({ timeout: 10_000 });
            await Promise.all([
                page.waitForURL((u) => /\/admin\/dynamic-forms$/.test(u.pathname), { timeout: 30_000 }),
                saveEditBtn.click(),
            ]);
            await page.waitForLoadState('networkidle');
            await expect(page.locator('table tbody')).toContainText(formTitle, { timeout: 15_000 });

            updateRunState((s) => {
                s.dynamicForm = { title: formTitle, slug: formSlug, publicToken: formPublicToken };
            });
        });

        await test.step('2. Immutabilitas DoctorPolicy (tanpa Create/Delete bahkan untuk super_admin) & Pengayaan Profil Dokter SIMRS', async () => {
            await page.goto(`${cfg.cmsBaseUrl}/admin/doctors`, { waitUntil: 'networkidle' });

            // DoctorPolicy: tidak ada tombol Buat maupun Hapus bahkan untuk super_admin.
            await expect(page.locator('a[href*="/admin/doctors/create"]')).toHaveCount(0);
            await expect(page.locator('table tbody').getByRole('button', { name: /^(Hapus|Delete)$/i })).toHaveCount(0);

            // Akses langsung /admin/doctors/create wajib ditolak (403/404) tanpa memicu error browser.
            const createDoctorResp = await page.request.get(`${cfg.cmsBaseUrl}/admin/doctors/create`);
            expect([403, 404]).toContain(createDoctorResp.status());

            // Cek apakah data SIMRS tersedia pada tabel dokter.
            const editLinks = page.locator('table tbody tr a[href*="/edit"]');
            const doctorRowCount = await editLinks.count();

            if (doctorRowCount === 0) {
                console.log('SIMRS_DOCTOR_ENRICHMENT=SKIPPED (0 doctor rows; SIMRS offline or not synced)');
                updateRunState((s) => {
                    s.doctor = { enriched: false, paramedicCode: '', name: '', focusId: '' };
                });
                return;
            }

            await editLinks.first().click();
            await page.waitForLoadState('networkidle');

            // Verifikasi halaman Edit Dokter juga tidak punya tombol Delete.
            await expect(page.getByRole('button', { name: /^(Hapus|Delete)$/i })).toHaveCount(0);

            const doctorName = await page.locator('input[id$="name"]').first().inputValue();
            const paramedicCode = await page.locator('input[id$="paramedic_code"]').first().inputValue();
            expect(paramedicCode.trim().length).toBeGreaterThan(0);

            await page
                .locator('textarea[id$="bio.id"]')
                .fill(`Dokter spesialis RS St. Elisabeth Semarang dengan layanan holistik uji human ${tag}.`);
            await page
                .locator('textarea[id$="bio.en"]')
                .fill(`Specialist physician at St. Elisabeth Hospital Semarang providing holistic care test ${tag}.`);

            const focusId = `Layanan Klinis Terpadu ${tag}`;
            const focusEn = `Integrated Clinical Care ${tag}`;
            await page.getByRole('button', { name: /\+\s*Tambah Fokus Keahlian|\+\s*Add/i }).first().click();
            const specNameId = page.locator('input[id*="specializations"][id$="name.id"]').last();
            const specNameEn = page.locator('input[id*="specializations"][id$="name.en"]').last();
            await expect(specNameId).toBeVisible({ timeout: 10_000 });
            await specNameId.fill(focusId);
            await specNameEn.fill(focusEn);

            await Promise.all([
                page.waitForLoadState('networkidle'),
                page.locator('main form button[type="submit"]').first().click(),
            ]);
            await page.waitForTimeout(800);

            console.log(`SIMRS_DOCTOR_ENRICHED=${paramedicCode} (${doctorName})`);
            updateRunState((s) => {
                s.doctor = { enriched: true, paramedicCode, name: doctorName, focusId };
            });
        });

        errors.assertZeroErrors('spec03');
    });
});
