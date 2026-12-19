import { spawnSync } from 'node:child_process';

const mode = process.argv[2] || 'headless';
const env = { ...process.env };

if (mode === 'live' || mode === 'headed') {
    env.HEADED = '1';
    env.SLOW_MO = env.SLOW_MO || '180';
}

const extraArgs = process.argv.slice(3);
const result = spawnSync(
    process.platform === 'win32' ? 'npx.cmd' : 'npx',
    ['playwright', 'test', '-c', 'playwright.docker-cross-project.config.ts', ...extraArgs],
    { stdio: 'inherit', env, shell: process.platform === 'win32' },
);

process.exit(result.status ?? 1);
