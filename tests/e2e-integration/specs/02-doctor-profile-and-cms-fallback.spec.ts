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

        // Pastikan kondisi normal CMS aktif dan cache WEB bersih
        setCmsDoctorFailure(false);
        await sendSignedWebhookInvalidation(request, 'doctors');

        // 1. Buka halaman /dokter -> dokter aktif tampil, dokter nonaktif tersaring keluar
        await page.goto('/dokter', { waitUntil: 'networkidle' });
        const listContainer = page.locator('#daftar-dokter');
        await expect(listContainer).toContainText('dr. Maria Elisabeth Integrasi, Sp.PD');
        await expect(listContainer).toContainText('dr. Yosef Pratama Integrasi, Sp.JP');
        await expect(listContainer).not.toContainText('dr. Nonaktif Integrasi, Sp.PD');

        // 2. Klik "Cek Profil" dokter dengan profil lengkap dari CMS (ID)
        const mariaCard = page.locator('.doctor-card-item', {
            hasText: 'dr. Maria Elisabeth Integrasi, Sp.PD',
        });
        await mariaCard.locator('.btn-cek-profil').click();

        const detailModal = page.locator('#detailDokter');
        await expect(detailModal).toBeVisible();
        await expect(page.locator('#namaDokter')).toHaveText(
            'dr. Maria Elisabeth Integrasi, Sp.PD',
        );
        await expect(page.locator('#doctor-profile-bio')).toContainText(
            'fokus penanganan diabetes dan metabolisme di RS St. Elisabeth Semarang',
        );
        await expect(page.locator('#doctor-profile-status')).toBeHidden();
        await captureIntegrationScreenshot(page, '03-doctor-profile-cms-live.png');

        // Tutup modal
        await detailModal.locator('.close-btn').click();
        await expect(detailModal).toBeHidden();

        // 3. Klik "Cek Profil" dokter aktif dengan bio NULL -> empty state bersih (bukan teks palsu)
        const yosefCard = page.locator('.doctor-card-item', {
            hasText: 'dr. Yosef Pratama Integrasi, Sp.JP',
        });
        await yosefCard.locator('.btn-cek-profil').click();
        await expect(detailModal).toBeVisible();
        await expect(page.locator('#doctor-profile-bio')).toHaveText('Informasi belum diisi.');
        await detailModal.locator('.close-btn').click();
        await expect(detailModal).toBeHidden();

        // 4. Simulasi kegagalan nyata API CMS (/api/v1/cms/doctors* -> HTTP 503) + invalidasi cache WEB
        test.skip(
            config.isExternalTarget,
            'CMS 503 fault injection runs in isolated Dual-Server integration mode.',
        );

        setCmsDoctorFailure(true);
        await sendSignedWebhookInvalidation(request, 'doctors');

        // Muat ulang /dokter saat CMS down: daftar & jadwal dokter HARUS tetap tampil (fail-open)
        await page.goto('/dokter', { waitUntil: 'networkidle' });
        await expect(listContainer).toContainText('dr. Maria Elisabeth Integrasi, Sp.PD');
        await expect(listContainer).toContainText('Klinik Penyakit Dalam');

        // Buka modal Cek Profil saat CMS down -> WEB proxy mengembalikan 503 -> UI tampilkan fallback aman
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
        await expect(page.locator('#doctor-profile-bio')).toHaveText('Informasi belum diisi.');
        await captureIntegrationScreenshot(page, '04-doctor-profile-cms-fallback-503.png');

        // Pastikan tab Jadwal di modal tetap berfungsi normal meskipun API profil CMS sedang gagal
        await page.locator('#jadwal-tab').click();
        await expect(page.locator('#jadwal-pane')).toBeVisible();
        await expect(page.locator('#modal-schedule-cards')).toContainText('08:00 - 11:00');
        await detailModal.locator('.close-btn').click();
        await expect(detailModal).toBeHidden();

        // 5. Pulihkan CMS API -> buka ulang Cek Profil -> profil dokter kembali termuat normal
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

        errors.assertZeroErrors();
    });
});
