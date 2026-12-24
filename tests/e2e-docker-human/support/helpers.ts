import crypto from 'node:crypto';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import { expect, type Browser, type BrowserContext, type Page } from '@playwright/test';
import { getDockerHumanConfig } from './config';

export interface HumanErrorTracker {
    consoleErrors: string[];
    pageErrors: string[];
    serverErrors: string[];
    assertZeroErrors: (context?: string) => void;
    reset: () => void;
}

export function attachHumanErrorTracker(page: Page, label: string): HumanErrorTracker {
    const consoleErrors: string[] = [];
    const pageErrors: string[] = [];
    const serverErrors: string[] = [];

    page.on('console', (msg) => {
        if (msg.type() === 'error') {
            const text = msg.text();
            const locUrl = msg.location()?.url ?? '';
            if (
                /fontawesome|googleapis|gstatic|ui-avatars|maps\.google/i.test(`${text} ${locUrl}`)
                || (/ERR_NAME_NOT_RESOLVED|ERR_NETWORK_CHANGED|ERR_INTERNET_DISCONNECTED/i.test(text)
                    && locUrl !== ''
                    && !/(127\.0\.0\.1|localhost|192\.168\.|172\.)/.test(locUrl))
            ) {
                return;
            }
            consoleErrors.push(`[${label}] ${text}${locUrl ? ` (${locUrl})` : ''}`);
        }
    });

    page.on('pageerror', (err) => {
        pageErrors.push(`[${label}] ${err.message}`);
    });

    page.on('response', (res) => {
        const url = res.url();
        if (res.status() >= 500 && /(127\.0\.0\.1|localhost|192\.168\.)/.test(url)) {
            serverErrors.push(`[${label}] HTTP ${res.status()} ${url}`);
        }
    });

    return {
        consoleErrors,
        pageErrors,
        serverErrors,
        assertZeroErrors: (context = label) => {
            expect(pageErrors, `Uncaught page errors (${context}):\n${pageErrors.join('\n')}`).toEqual([]);
            expect(serverErrors, `HTTP 5xx responses (${context}):\n${serverErrors.join('\n')}`).toEqual([]);
            expect(consoleErrors, `Browser console errors (${context}):\n${consoleErrors.join('\n')}`).toEqual([]);
        },
        reset: () => {
            consoleErrors.length = 0;
            pageErrors.length = 0;
            serverErrors.length = 0;
        },
    };
}

export function makeCmsHmacHeaders(rawBody = ''): Record<string, string> {
    const cfg = getDockerHumanConfig();
    const timestamp = Math.floor(Date.now() / 1000).toString();
    const signature = crypto
        .createHmac('sha256', cfg.cmsSecret)
        .update(`${timestamp}${cfg.cmsConsId}${rawBody}`)
        .digest('base64');

    return {
        'X-Cons-ID': cfg.cmsConsId,
        'X-Timestamp': timestamp,
        'X-Signature': signature,
        Accept: 'application/json',
        ...(rawBody ? { 'Content-Type': 'application/json' } : {}),
    };
}

export async function cmsApiJson<T = Record<string, unknown>>(
    method: 'GET' | 'POST',
    apiPath: string,
    payload: Record<string, unknown> | null = null,
): Promise<{ status: number; json: T }> {
    const cfg = getDockerHumanConfig();
    const rawBody = payload ? JSON.stringify(payload) : '';
    const res = await fetch(`${cfg.cmsBaseUrl}${apiPath}`, {
        method,
        headers: makeCmsHmacHeaders(rawBody),
        body: rawBody || undefined,
    });
    const json = (await res.json().catch(() => ({}))) as T;

    return { status: res.status, json };
}

export async function loginToCmsPanel(
    page: Page,
    email: string,
    password: string,
): Promise<void> {
    const cfg = getDockerHumanConfig();
    await page.goto(`${cfg.cmsBaseUrl}/admin/login`, { waitUntil: 'networkidle' });
    await page.locator('input[type="email"], input[id*="email"]').first().fill(email);
    await page.locator('input[type="password"], input[id*="password"]').first().fill(password);

    const submitBtn = page.locator('form button[type="submit"]').first();
    await Promise.all([
        page.waitForURL((url) => !url.pathname.endsWith('/login'), { timeout: 25_000 }),
        submitBtn.click(),
    ]);
    await page.waitForLoadState('networkidle');
}

export async function completeForcePasswordChangeIfNeeded(
    page: Page,
    nextPassword: string,
): Promise<boolean> {
    if (!page.url().includes('/force-password-change')) {
        return false;
    }

    const pwdInputs = page.locator('main input[type="password"]');
    await expect(pwdInputs).toHaveCount(2, { timeout: 10_000 });
    await pwdInputs.nth(0).fill(nextPassword);
    await pwdInputs.nth(1).fill(nextPassword);
    await page.waitForTimeout(600);
    await Promise.all([
        page.waitForURL(/\/admin$/, { timeout: 25_000 }),
        page.locator('main form button[type="submit"], main button[type="submit"]').first().click(),
    ]);
    await page.waitForLoadState('networkidle');
    return true;
}

export async function ensureSuperAdminLoggedIn(page: Page): Promise<void> {
    const cfg = getDockerHumanConfig();
    await page.goto(`${cfg.cmsBaseUrl}/admin`, { waitUntil: 'networkidle' });

    if (page.url().includes('/admin/login')) {
        await loginToCmsPanel(page, cfg.adminEmail, cfg.newPassword);
        await completeForcePasswordChangeIfNeeded(page, cfg.newPassword);
    }

    await expect(page.locator('h1[data-rse-dashboard-greeting]')).toBeVisible({ timeout: 20_000 });
}

export async function saveContextState(page: Page, filePath: string): Promise<void> {
    fs.mkdirSync(getDockerHumanConfig().runtimeDir, { recursive: true });
    await page.context().storageState({ path: filePath });
}

export async function openAuthenticatedContext(
    browser: Browser,
    storageStatePath: string,
    email: string,
    password: string,
    label: string,
): Promise<{ context: BrowserContext; page: Page; errors: HumanErrorTracker }> {
    const cfg = getDockerHumanConfig();
    const hasState = fs.existsSync(storageStatePath);
    const context = await browser.newContext({
        ...(hasState ? { storageState: storageStatePath } : {}),
        viewport: cfg.headed ? null : { width: 1440, height: 900 },
        permissions: ['clipboard-read', 'clipboard-write'],
        ignoreHTTPSErrors: true,
    });
    const page = await context.newPage();
    const errors = attachHumanErrorTracker(page, label);

    await page.goto(`${cfg.cmsBaseUrl}/admin`, { waitUntil: 'networkidle' });
    if (page.url().includes('/admin/login')) {
        await loginToCmsPanel(page, email, password);
        await completeForcePasswordChangeIfNeeded(page, password);
        await saveContextState(page, storageStatePath);
    }

    await expect(page.locator('h1[data-rse-dashboard-greeting]')).toBeVisible({ timeout: 20_000 });
    return { context, page, errors };
}

export async function uploadFilePond(page: Page, filePath: string, inputIndex = 0): Promise<void> {
    const fileInput = page.locator('input[type="file"]').nth(inputIndex);
    await fileInput.setInputFiles(filePath);
    await expect(page.locator('.filepond--file-status-main').nth(inputIndex)).toContainText(
        /Upload complete|Unggahan selesai|Selesai/i,
        { timeout: 35_000 },
    );
    await page.waitForTimeout(300);
}

export async function setFilamentToggle(
    page: Page,
    idSubstring: string,
    desiredState: boolean,
): Promise<void> {
    const toggle = page.locator(`button[role="switch"][id*="${idSubstring}"]`).first();
    await expect(toggle).toBeVisible({ timeout: 10_000 });
    const current = (await toggle.getAttribute('aria-checked')) === 'true';
    if (current !== desiredState) {
        await toggle.click();
        await expect(toggle).toHaveAttribute('aria-checked', desiredState ? 'true' : 'false', {
            timeout: 10_000,
        });
    }
}

export async function searchTable(page: Page, query: string): Promise<void> {
    const searchInput = page.locator('.fi-ta-search-field input').first();
    await expect(searchInput).toBeVisible({ timeout: 15_000 });
    await searchInput.fill('');
    await searchInput.fill(query);
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(500);
}

export async function openTrashedOnlyFilter(page: Page): Promise<void> {
    const filterBtn = page
        .locator('.fi-ta-filter-trigger button, button[aria-label*="Filter"], button[title*="Filter"]')
        .first();
    await expect(filterBtn).toBeVisible({ timeout: 15_000 });
    await filterBtn.click();

    const trashedSelect = page.locator('select[id*="trashed"]').first();
    await expect(trashedSelect).toBeVisible({ timeout: 10_000 });
    const trashedVal = await trashedSelect.locator('option').evaluateAll((opts) => {
        const match = opts.find((o) => /hanya|only/i.test(o.textContent || '') && o.getAttribute('value') !== '');
        return match ? match.getAttribute('value') : '0';
    });
    await trashedSelect.selectOption(trashedVal ?? '0');

    const applyBtn = page
        .locator('.fi-ta-filters-dialog button[type="submit"], button:has-text("Terapkan"), button:has-text("Apply")')
        .first();
    if (await applyBtn.isVisible().catch(() => false)) {
        await applyBtn.click();
    }
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(600);

    // Close the filter popover so it does not cover table rows.
    if (await trashedSelect.isVisible().catch(() => false)) {
        await filterBtn.click();
        await page.waitForTimeout(300);
    }
}

export async function softDeleteFromEditPage(
    page: Page,
    expectedListPathRegex: RegExp,
): Promise<void> {
    const deleteBtn = page.getByRole('button', { name: /^(Hapus|Delete)$/i }).first();
    await expect(deleteBtn).toBeVisible({ timeout: 15_000 });
    await deleteBtn.click();

    const confirmModal = page.locator('.fi-modal-window:visible').last();
    await expect(confirmModal).toBeVisible({ timeout: 10_000 });
    await Promise.all([
        page.waitForURL((u) => expectedListPathRegex.test(u.pathname), { timeout: 25_000 }),
        confirmModal.getByRole('button', { name: /^(Hapus|Delete|Ya, hapus|Confirm)$/i }).first().click(),
    ]);
    await page.waitForLoadState('networkidle');
}

export async function submitCreateForm(page: Page, expectedPathAfterSave: RegExp): Promise<void> {
    const submitBtn = page
        .locator('main form button[type="submit"]')
        .filter({ hasText: /Buat|Create|Simpan|Save/i })
        .first();
    await expect(submitBtn).toBeVisible({ timeout: 15_000 });
    await Promise.all([
        page.waitForURL(expectedPathAfterSave, { timeout: 35_000 }),
        submitBtn.click(),
    ]);
    await page.waitForLoadState('networkidle');
}

export async function measureGoto(page: Page, url: string): Promise<number> {
    const started = Date.now();
    await page.goto(url, { waitUntil: 'networkidle' });
    return Date.now() - started;
}

/**
 * Read-only / security-verification probe via Docker container PHP runtime.
 * Used ONLY for asserting MinIO s3 object deletion after ForceDelete and verifying
 * that HardDeleteGuard blocks CLI/console forceDelete(). Never used to seed data.
 */
export function runCmsPhpReadOnlyProbe<T = Record<string, unknown>>(phpBody: string): T {
    const cfg = getDockerHumanConfig();
    const bootstrap =
        "require '/var/www/html/vendor/autoload.php'; " +
        "$app = require '/var/www/html/bootstrap/app.php'; " +
        "$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); " +
        phpBody;
    const b64 = Buffer.from(bootstrap, 'utf8').toString('base64');
    const stdout = execFileSync(
        cfg.dockerBin,
        ['exec', 'rses_cms_app', 'php', '-r', `eval(base64_decode('${b64}'));`],
        { encoding: 'utf8', timeout: 30_000 },
    );

    const marker = 'PROBE_JSON:';
    const idx = stdout.lastIndexOf(marker);
    if (idx === -1) {
        throw new Error(`Probe did not emit ${marker}. Raw output:\n${stdout}`);
    }

    return JSON.parse(stdout.slice(idx + marker.length).trim()) as T;
}
