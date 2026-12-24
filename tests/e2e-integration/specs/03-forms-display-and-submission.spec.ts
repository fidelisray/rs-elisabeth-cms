import path from 'node:path';
import { expect, test, type Page } from '@playwright/test';
import { getIntegrationConfig } from '../support/env';
import {
    attachIntegrationErrorTracker,
    captureIntegrationScreenshot,
    loginToCmsAdmin,
    queryCmsSqlite,
} from '../support/helpers';

const config = getIntegrationConfig();

async function fillAndSubmitStaticQuestionnaire(
    page: Page,
    unitPath: 'igd' | 'rawat-jalan' | 'rawat-inap',
    suggestionText?: string,
): Promise<void> {
    await page.goto(`/kuesioner/${unitPath}`, { waitUntil: 'networkidle' });

    const form = page.locator('#patientQuestionnaireForm');
    await expect(form).toBeVisible();

    // Uji validasi kosong di Rawat Jalan untuk memastikan ringkasan error muncul
    if (unitPath === 'rawat-jalan') {
        await page.locator('#submitBtn').click();
        await expect(page.locator('#questionnaireErrorSummary')).toBeVisible();
    }

    // Pilih semua kartu pertanyaan radio (3 demografi + seluruh pertanyaan rating) secara realistis
    const ratingCards = page.locator('.question-item-card[data-rating-card="1"]');
    const totalCards = await ratingCards.count();
    expect(totalCards).toBeGreaterThanOrEqual(14);

    for (let i = 0; i < totalCards; i++) {
        const card = ratingCards.nth(i);
        // Klik label pill pilihan ke-3 (atau terakhir bila hanya 2 opsi seperti jenis kelamin)
        const labels = card.locator('label.demography-pill-label, label.rating-pill-label');
        const labelCount = await labels.count();
        const pickIndex = labelCount >= 3 ? 2 : 0;
        await labels.nth(pickIndex).click();
    }

    if (suggestionText) {
        await page.locator('#suggestions').fill(suggestionText);
    }

    await page.locator('#submitBtn').click();
    await expect(page.locator('.questionnaire-success-card')).toBeVisible({ timeout: 25_000 });
    await expect(page.locator('.questionnaire-success-card')).toContainText(
        'Terima Kasih Atas Partisipasi Anda',
    );
}

test.describe('03 - Feedback, Static Questionnaires, & Custom Questionnaire Display + Submission to CMS', () => {
    test('displays and submits Feedback, all 3 Static Questionnaires, and Custom Dynamic Form (with attachment) from WEB into CMS database & Admin Panel', async ({
        page,
    }) => {
        const errors = attachIntegrationErrorTracker(page);
        let ticketNumber = '';

        await test.step('1. Kritik & Saran (/kritik-dan-saran): validasi kosong, isi lengkap, kirim ke CMS & cek DB', async () => {
            await page.goto('/kritik-dan-saran', { waitUntil: 'networkidle' });
            await expect(page.locator('#patientFeedbackForm')).toBeVisible();

            await page.locator('#btnSubmitFeedback').click();
            await expect(page.locator('#reporterNameError')).not.toHaveText('');

            await page.locator('#reporter_name').fill('Siti Rahmawati Integrasi');
            await page.locator('#phone_number').fill('081234567890');
            await page.locator('label.relation-pill-label', { hasText: 'Lainnya' }).click();
            await expect(page.locator('#relationOtherContainer')).toBeVisible();
            await page.locator('#relation_other').fill('Keponakan Pasien');
            await page.locator('#patient_name').fill('Bapak Hendra Integrasi');

            await page
                .locator('label.category-card-label', { hasText: 'Fasilitas & Sarana Prasarana' })
                .click();
            await page
                .locator('label.category-card-label:has(input[value="Lainnya"])')
                .click();
            await expect(page.locator('#categoryOtherContainer')).toBeVisible();
            await page.locator('#category_other').fill('Petunjuk Arah Gedung');

            await page
                .locator('#complaint_detail')
                .fill(
                    'Papan petunjuk arah menuju ruang radiologi di koridor lantai satu kurang terang saat sore hari.',
                );
            await page
                .locator('#expected_solution')
                .fill('Mohon ditambahkan lampu penerangan dan penanda arah yang lebih kontras.');

            await page.locator('#btnSubmitFeedback').click();
            await expect(page.locator('.feedback-success-card')).toBeVisible({ timeout: 25_000 });

            ticketNumber = (
                (await page.locator('.ticket-number-code').textContent()) ?? ''
            ).trim();
            expect(ticketNumber).toMatch(/^FB-\d{8}-[A-Z0-9]+$/);
            await captureIntegrationScreenshot(page, '05-feedback-submitted-web.png');

            if (!config.isExternalTarget) {
                const fbRows = queryCmsSqlite<{ ticket_number: string; status: string }>(
                    'SELECT ticket_number, status FROM feedbacks WHERE ticket_number = ?',
                    [ticketNumber],
                );
                expect(fbRows).toHaveLength(1);
                expect(fbRows[0].status).toBe('baru');
            }
        });

        await test.step('2. Kuesioner Kepuasan Statis (Rawat Jalan, IGD, Rawat Inap): kirim ke CMS & cek DB', async () => {
            await fillAndSubmitStaticQuestionnaire(
                page,
                'rawat-jalan',
                'Pelayanan poliklinik ramah, mohon pertahankan kecepatan antrean farmasi.',
            );
            await fillAndSubmitStaticQuestionnaire(
                page,
                'igd',
                'Penanganan triase IGD cepat dan komunikatif.',
            );
            await fillAndSubmitStaticQuestionnaire(
                page,
                'rawat-inap',
                'Kamar bersih, perawat sigap membantu selama rawat inap.',
            );
            await captureIntegrationScreenshot(page, '06-questionnaire-submitted-web.png');

            if (!config.isExternalTarget) {
                const qRows = queryCmsSqlite<{ questionnaire_type: string; total: number }>(
                    'SELECT questionnaire_type, COUNT(*) AS total FROM questionnaire_responses GROUP BY questionnaire_type',
                );
                const counts = Object.fromEntries(
                    qRows.map((row) => [row.questionnaire_type, Number(row.total)]),
                );
                expect(counts['igd']).toBeGreaterThanOrEqual(1);
                expect(counts['rawat-jalan']).toBeGreaterThanOrEqual(1);
                expect(counts['rawat-inap']).toBeGreaterThanOrEqual(1);
            }
        });

        await test.step('3. Formulir Kustom Dinamis (/forms/{token}): tolak katalog /formulir, verifikasi UI kuesioner & unggah berkas privat SHA-256', async () => {
            const legacyCatalogRes = await page.request.get('/formulir');
            expect(legacyCatalogRes.status()).toBe(404);
            const legacySlugRes = await page.request.get('/formulir/kuesioner-kustom-poli-integrasi');
            expect(legacySlugRes.status()).toBe(404);
            const formsRootRes = await page.request.get('/forms');
            expect(formsRootRes.status()).toBe(404);

            let formToken = 'IntKuesionerPoli2026AbCd';
            if (!config.isExternalTarget) {
                const tokenRows = queryCmsSqlite<{ public_token: string }>(
                    'SELECT public_token FROM dynamic_forms WHERE slug = ? LIMIT 1',
                    ['kuesioner-kustom-poli-integrasi'],
                );
                if (tokenRows[0]?.public_token) {
                    formToken = tokenRows[0].public_token;
                }
            }

            const formRes = await page.goto(`/forms/${formToken}`, { waitUntil: 'networkidle' });
            expect(formRes?.status()).toBe(200);
            expect(formRes?.headers()['x-robots-tag']).toContain('noindex');
            await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', 'noindex, nofollow');
            await expect(page.locator('.df-progress-box')).toBeVisible();
            await expect(page.locator('#df_input_nama_responden')).toBeVisible();

            // Bagian 1: Teks + Radio pemicu field kondisional
            await page.locator('#df_input_nama_responden').fill('Rina Kusuma Integrasi');
            await expect(page.locator('#df_input_catatan_follow_up')).toBeHidden();
            await page.locator('label.df-choice-option', { hasText: 'Ya, hubungi saya' }).click();
            await expect(page.locator('#df_input_catatan_follow_up')).toBeVisible();
            await page
                .locator('#df_input_catatan_follow_up')
                .fill('Mohon konfirmasi jadwal kontrol lanjutan poli penyakit dalam.');

            await page.locator('[data-action="next-submit"]').click();

            // Bagian 2: Rating bintang + Unggah berkas lampiran privat (X-Content-SHA256)
            await expect(page.locator('.df-rating-group')).toBeVisible();
            await page.locator('.df-rating-label').nth(4).click();

            const samplePngPath = path.join(config.runtimeDir, 'sample-image.png');
            await page.locator('#df_input_lampiran_bukti').setInputFiles(samplePngPath);
            await expect(page.locator('.df-upload-item-sub')).toContainText('Siap dikirim', {
                timeout: 20_000,
            });

            await page.locator('[data-action="next-submit"]').click();
            await expect(page.locator('.df-success-card')).toBeVisible({ timeout: 25_000 });
            await expect(page.locator('#dynamicFormApp')).toContainText(
                'Terima Kasih, Jawaban Anda Terkirim',
                { timeout: 25_000 },
            );
            await expect(page.locator('#dynamicFormApp')).toContainText(
                'Terima kasih, jawaban kuesioner kustom Anda berhasil diterima oleh CMS.',
            );
            await captureIntegrationScreenshot(page, '07-dynamic-form-submitted-web.png');

            if (!config.isExternalTarget) {
                const subRows = queryCmsSqlite<{ id: number; answers: string }>(
                    'SELECT id, answers FROM dynamic_form_submissions ORDER BY id DESC LIMIT 1',
                );
                expect(subRows).toHaveLength(1);
                expect(subRows[0].answers).toContain('Rina Kusuma Integrasi');

                const uploadRows = queryCmsSqlite<{
                    id: number;
                    submission_id: number | null;
                    attached_at: string | null;
                    storage_path: string | null;
                }>(
                    'SELECT id, submission_id, attached_at, storage_path FROM dynamic_form_uploads ORDER BY id DESC LIMIT 1',
                );
                expect(uploadRows).toHaveLength(1);
                expect(uploadRows[0].submission_id).toBe(subRows[0].id);
                expect(uploadRows[0].attached_at).not.toBeNull();
                expect(uploadRows[0].storage_path ?? '').toContain('dynamic-forms/');
            }
        });

        await test.step('4. Panel Admin Filament CMS (/admin): verifikasi seluruh kiriman masuk & tampil', async () => {
            await loginToCmsAdmin(page);

            await page.goto(`${config.cmsBaseURL}/admin/feedbacks/feedback`, {
                waitUntil: 'networkidle',
            });
            await expect(page.locator('main')).toContainText(ticketNumber);
            await captureIntegrationScreenshot(page, '08-cms-admin-received-submissions.png');

            await page.goto(`${config.cmsBaseURL}/admin/questionnaires`, {
                waitUntil: 'networkidle',
            });
            await expect(page.locator('main')).toContainText('Rawat Jalan');
            await expect(page.locator('main')).toContainText('IGD');
            await expect(page.locator('main')).toContainText('Rawat Inap');

            await page.goto(`${config.cmsBaseURL}/admin/dynamic-form-submissions`, {
                waitUntil: 'networkidle',
            });
            await expect(page.locator('main')).toContainText(
                'Kuesioner Kustom Layanan Poli Integrasi',
            );
        });

        errors.assertZeroErrors();
    });
});
