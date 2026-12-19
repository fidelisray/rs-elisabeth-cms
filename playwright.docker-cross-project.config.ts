import { defineConfig, devices } from '@playwright/test';
import { getDockerCrossConfig } from './tests/e2e-docker-cross-project/support/config';

const cfg = getDockerCrossConfig();

export default defineConfig({
    testDir: './tests/e2e-docker-cross-project',
    timeout: cfg.headed ? 360_000 : 180_000,
    expect: {
        timeout: 25_000,
    },
    fullyParallel: false,
    workers: 1,
    forbidOnly: !!process.env.CI,
    retries: 0,
    reporter: [
        ['list'],
        [
            'html',
            {
                outputFolder: 'playwright-report-docker-cross',
                open: 'never',
            },
        ],
    ],
    use: {
        baseURL: cfg.webBaseUrl,
        headless: !cfg.headed,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: cfg.recordVideo
            ? { mode: 'on', size: { width: 1440, height: 900 } }
            : 'retain-on-failure',
        actionTimeout: 25_000,
        navigationTimeout: 45_000,
        ignoreHTTPSErrors: true,
        permissions: ['clipboard-read', 'clipboard-write'],
        launchOptions: {
            slowMo: cfg.slowMo,
            args: cfg.headed ? ['--start-maximized'] : [],
        },
    },
    projects: [
        {
            name: 'docker-cross-chromium',
            testMatch: /specs\/.*\.spec\.ts/,
            use: {
                ...devices['Desktop Chrome'],
                viewport: cfg.headed ? null : { width: 1440, height: 900 },
                deviceScaleFactor: cfg.headed ? undefined : 1,
            },
        },
    ],
});
