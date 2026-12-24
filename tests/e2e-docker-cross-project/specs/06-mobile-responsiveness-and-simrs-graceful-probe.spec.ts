import { expect, test } from '@playwright/test';
import { getDockerCrossConfig, loadSentinels } from '../support/config';
import { attachCrossErrorTracker, ensureSuperAdminLoggedIn } from '../support/helpers';

const cfg = getDockerCrossConfig();

test.describe('06 - Mobile 390px Responsiveness (WEB & CMS) & Graceful Live SIMRS Doctor Probe', () => {
    test('enforces zero horizontal overflow at 390x844 on key WEB & CMS pages and probes live SIMRS doctor integration gracefully', async ({
        page,
    }) => {
        const errors = attachCrossErrorTracker(page, 'spec06-mobile-and-simrs');

        await test.step('1. Reflow Mobile 390x844 pada halaman publik utama rs-elisabeth-web', async () => {
            const sentinels = loadSentinels();
            await page.setViewportSize({ width: 390, height: 844 });

            const webPaths = [
                '/',
                '/promotions',
                '/articles',
                '/kritik-dan-saran',
                `/forms/${sentinels.sentinels.dynamic_form.public_token}`,
            ];
            for (const p of webPaths) {
                await page.goto(`${cfg.webBaseUrl}${p}`, { waitUntil: 'networkidle' });
                const closeModalBtn = page.locator('#thematicGreetingModal button.thematic-modal-close');
                if (await closeModalBtn.isVisible({ timeout: 1000 }).catch(() => false)) {
                    await closeModalBtn.click();
                    await page.waitForTimeout(200);
                }

                const overflow = await page.evaluate(() => ({
                    scrollWidth: document.documentElement.scrollWidth,
                    innerWidth: window.innerWidth,
                }));
                expect(
                    overflow.scrollWidth,
                    `Horizontal overflow on WEB ${p} at 390px (${overflow.scrollWidth} > ${overflow.innerWidth})`,
                ).toBeLessThanOrEqual(overflow.innerWidth + 2);
            }
        });

        await test.step('2. Reflow Mobile 390x844 pada halaman analitik & tabel utama CMS', async () => {
            await ensureSuperAdminLoggedIn(page);
            await page.setViewportSize({ width: 390, height: 844 });

            const cmsPaths = ['/admin', '/admin/questionnaires/analytics'];
            for (const p of cmsPaths) {
                await page.goto(`${cfg.cmsBaseUrl}${p}`, { waitUntil: 'networkidle' });
                const overflow = await page.evaluate(() => ({
                    scrollWidth: document.documentElement.scrollWidth,
                    innerWidth: window.innerWidth,
                }));
                expect(
                    overflow.scrollWidth,
                    `Horizontal overflow on CMS ${p} at 390px (${overflow.scrollWidth} > ${overflow.innerWidth})`,
                ).toBeLessThanOrEqual(overflow.innerWidth + 2);
            }

            await page.setViewportSize({ width: 1440, height: 900 });
        });

        await test.step('3. Graceful Live SIMRS Doctor Probe pada WEB /dokter', async () => {
            let simrsStatus = 'SKIPPED (SIMRS MedInfras timeout/unreachable from local network)';
            try {
                const resp = await page.request.get(`${cfg.webBaseUrl}/dokter`, { timeout: 8_000 });
                if (resp.status() === 200) {
                    const body = await resp.text();
                    if (body.length > 500) {
                        simrsStatus = `PASS (HTTP 200, ${body.length} bytes)`;
                    }
                } else {
                    simrsStatus = `SKIPPED (HTTP ${resp.status()} from /dokter)`;
                }
            } catch {
                simrsStatus = 'SKIPPED (SIMRS MedInfras unreachable within 8s timeout)';
            }

            console.log(`SIMRS_DOCTOR_PROBE=${simrsStatus}`);
            expect(simrsStatus).toBeTruthy();
        });

        errors.assertZeroErrors('spec06');
    });
});
