import { defineConfig, devices } from '@playwright/test';
import {
    buildIsolatedCmsEnv,
    buildIsolatedWebEnv,
    getIntegrationConfig,
} from './tests/e2e-integration/support/env';

const integrationConfig = getIntegrationConfig();
const cmsEnv = buildIsolatedCmsEnv(integrationConfig);
const webEnv = buildIsolatedWebEnv(integrationConfig);

export default defineConfig({
    testDir: './tests/e2e-integration',
    timeout: 150_000,
    expect: {
        timeout: 20_000,
    },
    fullyParallel: false,
    workers: 1,
    forbidOnly: !!process.env.CI,
    retries: 0,
    reporter: [
        ['list'],
        ['html', { outputFolder: 'playwright-report-integration', open: 'never' }],
    ],
    globalSetup: './tests/e2e-integration/global-setup.ts',
    use: {
        baseURL: integrationConfig.webBaseURL,
        trace: 'on-first-retry',
        screenshot: 'only-on-failure',
        video: 'retain-on-failure',
        actionTimeout: 20_000,
        navigationTimeout: 45_000,
        ignoreHTTPSErrors: true,
        launchOptions: {
            slowMo: integrationConfig.slowMo,
        },
    },
    webServer: integrationConfig.isExternalTarget
        ? undefined
        : [
              {
                  command: `${integrationConfig.phpBin} -d max_execution_time=120 -S ${integrationConfig.cmsHost}:${integrationConfig.cmsPort} -t public tests/e2e-integration/support/cms-server-router.php`,
                  url: `${integrationConfig.cmsBaseURL}/up`,
                  reuseExistingServer: false,
                  timeout: 60_000,
                  env: cmsEnv,
              },
              {
                  command: `${integrationConfig.phpBin} -d max_execution_time=120 -S ${integrationConfig.webHost}:${integrationConfig.webPort} -t "${integrationConfig.webDir}/public" tests/e2e-integration/support/web-server-router.php`,
                  url: `${integrationConfig.webBaseURL}/up`,
                  reuseExistingServer: false,
                  timeout: 60_000,
                  env: webEnv,
              },
          ],
    projects: [
        {
            name: 'integration-chromium',
            testMatch: /specs\/.*\.spec\.ts/,
            use: {
                ...devices['Desktop Chrome'],
                viewport: { width: 1440, height: 900 },
            },
        },
    ],
});
