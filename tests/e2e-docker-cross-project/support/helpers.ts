import crypto from 'node:crypto';
import fs from 'node:fs';
import { expect, type Page } from '@playwright/test';
import { getDockerCrossConfig } from './config';

export interface CrossErrorTracker {
    consoleErrors: string[];
    pageErrors: string[];
    serverErrors: string[];
    assertZeroErrors: (context?: string) => void;
    reset: () => void;
}

export function attachCrossErrorTracker(page: Page, label: string): CrossErrorTracker {
    const consoleErrors: string[] = [];
    const pageErrors: string[] = [];
    const serverErrors: string[] = [];

    page.on('console', (msg) => {
        if (msg.type() === 'error') {
            const text = msg.text();
            // Abaikan error eksternal non-krusial (Google Maps iframe / FontAwesome kit bila offline)
            if (/fontawesome|googleapis|maps\.google/i.test(text)) {
                return;
            }
            consoleErrors.push(`[${label}] ${text}`);
        }
    });

    page.on('pageerror', (err) => {
        pageErrors.push(`[${label}] ${err.message}`);
    });

    page.on('response', (res) => {
        const url = res.url();
        // Hanya tangkap HTTP 5xx dari origin CMS & WEB lokal Docker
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
    const cfg = getDockerCrossConfig();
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
    const cfg = getDockerCrossConfig();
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
    const cfg = getDockerCrossConfig();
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

export async function ensureSuperAdminLoggedIn(page: Page): Promise<void> {
    const cfg = getDockerCrossConfig();
    await page.goto(`${cfg.cmsBaseUrl}/admin`, { waitUntil: 'networkidle' });

    if (page.url().includes('/admin/login')) {
        await loginToCmsPanel(page, cfg.adminEmail, cfg.newPassword);
        if (page.url().includes('/force-password-change')) {
            const pwdInputs = page.locator('main input[type="password"]');
            await pwdInputs.nth(0).fill(cfg.newPassword);
            await pwdInputs.nth(1).fill(cfg.newPassword);
            await page.waitForTimeout(600);
            await Promise.all([
                page.waitForURL(/\/admin$/, { timeout: 25_000 }),
                page.locator('main form button[type="submit"], main button[type="submit"]').first().click(),
            ]);
            await page.waitForLoadState('networkidle');
        }
    }

    await expect(page.locator('h1[data-rse-dashboard-greeting]')).toBeVisible({ timeout: 20_000 });
}

export async function saveSuperAdminState(page: Page): Promise<void> {
    const cfg = getDockerCrossConfig();
    fs.mkdirSync(cfg.runtimeDir, { recursive: true });
    await page.context().storageState({ path: cfg.storageStatePath });
}

export async function measureGoto(page: Page, url: string): Promise<number> {
    const started = Date.now();
    await page.goto(url, { waitUntil: 'networkidle' });
    return Date.now() - started;
}
