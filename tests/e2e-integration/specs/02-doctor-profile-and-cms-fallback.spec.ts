import { expect, test } from '@playwright/test';
import { getIntegrationConfig } from '../support/env';
import {
    attachIntegrationErrorTracker,
    captureIntegrationScreenshot,
    sendSignedWebhookInvalidation,
    setCmsDoctorFailure,
} from '../support/helpers';

const config = getIntegrationConfig();

test.describe('02 - Doctor Profile CMS API Connection & Graceful Fallback on CMS Outage', () => {
    test.afterEach(() => {
        setCmsDoctorFailure(false);
    });

    test('fetches active doctor profiles from CMS API, hides inactive doctors, and falls back gracefully when CMS API returns 503', async ({
        page,
        request,
    }) => {
        const errors = attachIntegrationErrorTracker(page, {
            allowStatusUrls: [/\/dokter\/profil\/INT-DOC-001/],
        });

        const listContainer = page.locator('#daftar-dokter');
        const detailModal = page.locator('#detailDokter');

        await test.step('1. Buka /dokter: dokter aktif tampil dan dokter nonaktif CMS tersaring keluar', async () => {
            setCmsDoctorFailure(false);
            await sendSignedWebhookInvalidation(request, 'doctors');

            await page.goto('/dokter', { waitUntil: 'networkidle' });
            await expect(listContainer).toContainText('dr. Maria Elisabeth Integrasi, Sp.PD');
            await expect(listContainer).toContainText('dr. Yosef Pratama Integrasi, Sp.JP');
            await expect(listContainer).not.toContainText('dr. Nonaktif Integrasi, Sp.PD');
        });

        await test.step('2. Modal Cek Profil memuat bio, fokus keahlian, riwayat pendidikan, dan sertifikat langsung dari API CMS', async () => {
            const mariaCard = page.locator('.doctor-card-item', {
                hasText: 'dr. Maria Elisabeth Integrasi, Sp.PD',
            });
            await mariaCard.locator('.btn-cek-profil').click();

            await expect(detailModal).toBeVisible();
            await expect(page.locator('#namaDokter')).toHaveText(
                'dr. Maria Elisabeth Integrasi, Sp.PD',
            );
            await expect(page.locator('#doctor-profile-bio')).toContainText(
                'fokus penanganan diabetes dan metabolisme di RS St. Elisabeth Semarang',
            );
            await expect(page.locator('#doctor-profile-specializations')).toContainText(
                'Diabetes & Endokrinologi',
            );
            await expect(page.locator('#doctor-profile-education')).toContainText(
                'Universitas Diponegoro',
            );
            await expect(page.locator('#doctor-profile-certifications')).toContainText(
                'Fellowship Endokrinologi Klinis',
            );
            await expect(page.locator('#doctor-profile-status')).toBeHidden();
            await captureIntegrationScreenshot(page, '03-doctor-profile-cms-live.png');

            await detailModal.locator('.close-btn').click();
            await expect(detailModal).toBeHidden();
        });

        await test.step('3. Modal Cek Profil dokter tanpa data profil menampilkan empty state tunggal yang bersih', async () => {
            const yosefCard = page.locator('.doctor-card-item', {
                hasText: 'dr. Yosef Pratama Integrasi, Sp.JP',
            });
            await yosefCard.locator('.btn-cek-profil').click();
            await expect(detailModal).toBeVisible();
            await expect(page.locator('#doctor-profile-status')).toHaveText('Informasi profil dokter belum tersedia.');
            await expect(page.locator('#doctor-profile-sections')).toBeHidden();
            await detailModal.locator('.close-btn').click();
            await expect(detailModal).toBeHidden();
        });

        test.skip(
            config.isExternalTarget,
            'CMS 503 fault injection runs in isolated Dual-Server integration mode.',
        );

        await test.step('4. Simulasi API CMS gagal (HTTP 503): daftar jadwal tetap fail-open & modal menampilkan pesan fallback', async () => {
            setCmsDoctorFailure(true);
            await sendSignedWebhookInvalidation(request, 'doctors');

            await page.goto('/dokter', { waitUntil: 'networkidle' });
            await expect(listContainer).toContainText('dr. Maria Elisabeth Integrasi, Sp.PD');
            await expect(listContainer).toContainText('Klinik Penyakit Dalam');

            const profile503Promise = page.waitForResponse(
                (res) =>
                    res.url().includes('/dokter/profil/INT-DOC-001') &&
                    res.status() === 503,
            );
            await page
                .locator('.doctor-card-item', { hasText: 'dr. Maria Elisabeth Integrasi, Sp.PD' })
                .locator('.btn-cek-profil')
                .click();

            const profile503Response = await profile503Promise;
            expect(profile503Response.status()).toBe(503);

            await expect(detailModal).toBeVisible();
            await expect(page.locator('#doctor-profile-status')).toBeVisible();
            await expect(page.locator('#doctor-profile-status')).toContainText(
                'Profil belum dapat dimuat. Silakan coba lagi nanti.',
            );
            await expect(page.locator('#doctor-profile-sections')).toBeHidden();
            await captureIntegrationScreenshot(page, '04-doctor-profile-cms-fallback-503.png');

            // Pastikan tab Jadwal di modal tetap berfungsi normal meskipun API profil CMS sedang gagal
            await page.locator('#jadwal-tab').click();
            await expect(page.locator('#jadwal-pane')).toBeVisible();
            await expect(page.locator('#modal-schedule-cards')).toContainText('08:00 - 11:00');
            await detailModal.locator('.close-btn').click();
            await expect(detailModal).toBeHidden();
        });

        await test.step('5. Pemulihan API CMS: profil dokter kembali termuat normal', async () => {
            setCmsDoctorFailure(false);
            await page
                .locator('.doctor-card-item', { hasText: 'dr. Maria Elisabeth Integrasi, Sp.PD' })
                .locator('.btn-cek-profil')
                .click();
            await expect(detailModal).toBeVisible();
            await expect(page.locator('#doctor-profile-bio')).toContainText(
                'fokus penanganan diabetes dan metabolisme di RS St. Elisabeth Semarang',
            );
            await expect(page.locator('#doctor-profile-status')).toBeHidden();
            await detailModal.locator('.close-btn').click();
            await expect(detailModal).toBeHidden();
        });

        errors.assertZeroErrors();
    });
});
