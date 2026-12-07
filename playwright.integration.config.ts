import { defineConfig, devices } from '@playwright/test';
import { getPlaywrightObservationOptions } from './tests/e2e/support/observation';
import {
    buildIsolatedCmsEnv,
    buildIsolatedWebEnv,
    getIntegrationConfig,
} from './tests/e2e-integration/support/env';

const integrationConfig = getIntegrationConfig();
const observation = getPlaywrightObservationOptions(600);
const cmsEnv = buildIsolatedCmsEnv(integrationConfig);
const webEnv = buildIsolatedWebEnv(integrationConfig);

export default defineConfig({
    testDir: './tests/e2e-integration',
    timeout: observation.isWatchMode || observation.slowMo > 0 ? 360_000 : 150_000,
    expect: {
        timeout: 20_000,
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
                outputFolder: 'playwright-report-integration',
                open: observation.openReport,
            },
        ],
    ],
    globalSetup: './tests/e2e-integration/global-setup.ts',
    use: {
        baseURL: integrationConfig.webBaseURL,
        trace: observation.recordAll ? 'on' : 'on-first-retry',
        screenshot: observation.recordAll ? 'on' : 'only-on-failure',
        video: observation.recordAll
            ? { mode: 'on', size: { width: 1440, height: 900 } }
            : 'retain-on-failure',
        actionTimeout: 20_000,
        navigationTimeout: 45_000,
        ignoreHTTPSErrors: true,
        launchOptions: {
            slowMo: observation.slowMo,
            args: observation.launchArgs,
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
