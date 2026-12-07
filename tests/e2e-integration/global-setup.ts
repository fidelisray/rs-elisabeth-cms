import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import {
    buildIsolatedCmsEnv,
    buildIsolatedWebEnv,
    getIntegrationConfig,
} from './support/env';

export default async function globalSetup(): Promise<void> {
    const config = getIntegrationConfig();
    fs.mkdirSync(config.runtimeDir, { recursive: true });
    fs.mkdirSync(config.screenshotsDir, { recursive: true });

    if (fs.existsSync(config.doctorFaultFlagPath)) {
        fs.rmSync(config.doctorFaultFlagPath, { force: true });
    }

    if (config.isExternalTarget) {
        console.log(
            `[Integration Playwright] External target mode active (WEB=${config.webBaseURL}, CMS=${config.cmsBaseURL}); skipping isolated DB bootstrap.`,
        );
        return;
    }

    const cmsEnv = buildIsolatedCmsEnv(config);
    const webEnv = buildIsolatedWebEnv(config);

    // Bersihkan berkas config/route/event cache sisa eksekusi sebelumnya.
    for (const filePath of [
        cmsEnv.APP_CONFIG_CACHE,
        cmsEnv.APP_ROUTES_CACHE,
        cmsEnv.APP_EVENTS_CACHE,
        webEnv.APP_CONFIG_CACHE,
        webEnv.APP_ROUTES_CACHE,
        webEnv.APP_EVENTS_CACHE,
    ]) {
        if (filePath && fs.existsSync(filePath)) {
            fs.rmSync(filePath, { force: true });
        }
    }

    // Matikan webhook saat seeding awal (server WEB belum menyala pada fase globalSetup).
    const cmsSeedEnv: Record<string, string> = {
        ...cmsEnv,
        WEB_FRONTEND_WEBHOOK_URL: '',
    };

    const cmsBootstrap = path.resolve(
        config.cmsDir,
        'tests/e2e-integration/support/bootstrap-integration-cms.php',
    );
    const webBootstrap = path.resolve(
        config.cmsDir,
        'tests/e2e-integration/support/bootstrap-integration-web.php',
    );

    console.log(
        `[Integration Playwright] Bootstrapping isolated CMS SQLite DB (${config.cmsDbPath}) & WEB SQLite DB (${config.webDbPath})...`,
    );
    console.log(
        `[Integration Playwright] Official Customer Service WhatsApp number from WEB .env: ${config.officialWhatsappNumber}`,
    );

    execFileSync(config.phpBin, [cmsBootstrap], {
        cwd: config.cmsDir,
        env: cmsSeedEnv,
        stdio: 'inherit',
    });

    execFileSync(config.phpBin, [webBootstrap], {
        cwd: config.webDir,
        env: webEnv,
        stdio: 'inherit',
    });
}
