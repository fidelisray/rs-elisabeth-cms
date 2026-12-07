import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

const SUITES = {
    cms: {
        configArgs: [],
        reportDir: 'playwright-report',
    },
    integration: {
        configArgs: ['-c', 'playwright.integration.config.ts'],
        reportDir: 'playwright-report-integration',
    },
};

const VALID_MODES = new Set(['run', 'headed', 'ui', 'watch', 'record', 'debug', 'report']);

const [suiteKey, mode, ...extraArgs] = process.argv.slice(2);

if (!suiteKey || !(suiteKey in SUITES) || !mode || !VALID_MODES.has(mode)) {
    console.error(
        'Usage: node tests/e2e/support/run-playwright.mjs <cms|integration> <run|headed|ui|watch|record|debug|report> [...playwrightArgs]',
    );
    process.exit(1);
}

const playwrightCli = path.resolve(process.cwd(), 'node_modules/@playwright/test/cli.js');
if (!fs.existsSync(playwrightCli)) {
    console.error(`Playwright CLI tidak ditemukan di: ${playwrightCli}`);
    process.exit(1);
}

const suite = SUITES[suiteKey];
const env = { ...process.env };
let cliArgs = [];

if (mode === 'report') {
    cliArgs = ['show-report', suite.reportDir, ...extraArgs];
} else if (mode === 'ui') {
    env.PLAYWRIGHT_WATCH_MODE ??= '0';
    env.PLAYWRIGHT_RECORD_ALL ??= '0';
    env.PLAYWRIGHT_OPEN_REPORT ??= 'never';
    cliArgs = ['test', ...suite.configArgs, '--ui', ...extraArgs];
} else if (mode === 'debug') {
    env.PLAYWRIGHT_WATCH_MODE ??= '0';
    env.PLAYWRIGHT_RECORD_ALL ??= '0';
    env.PLAYWRIGHT_OPEN_REPORT ??= 'never';
    cliArgs = ['test', ...suite.configArgs, '--debug', ...extraArgs];
} else if (mode === 'headed') {
    env.PLAYWRIGHT_SLOW_MO ??= '200';
    cliArgs = ['test', ...suite.configArgs, '--headed', ...extraArgs];
} else if (mode === 'watch') {
    env.PLAYWRIGHT_WATCH_MODE = '1';
    env.PLAYWRIGHT_RECORD_ALL = '1';
    env.PLAYWRIGHT_SLOW_MO ??= '600';
    env.PLAYWRIGHT_OPEN_REPORT ??= 'always';
    cliArgs = ['test', ...suite.configArgs, '--headed', ...extraArgs];
} else if (mode === 'record') {
    env.PLAYWRIGHT_RECORD_ALL = '1';
    env.PLAYWRIGHT_OPEN_REPORT ??= 'never';
    cliArgs = ['test', ...suite.configArgs, ...extraArgs];
} else {
    cliArgs = ['test', ...suite.configArgs, ...extraArgs];
}

const result = spawnSync(process.execPath, [playwrightCli, ...cliArgs], {
    stdio: 'inherit',
    env,
});

if (result.error) {
    console.error(result.error);
    process.exit(1);
}

if (result.signal) {
    process.kill(process.pid, result.signal);
}

process.exit(result.status ?? 1);
