import { execFileSync } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { expect, type Page, type APIRequestContext } from '@playwright/test';
import {
    buildIsolatedCmsEnv,
    getIntegrationConfig,
    type IntegrationConfig,
} from './env';

export interface ErrorTracker {
    pageErrors: string[];
    consoleErrors: string[];
    serverErrors: string[];
    assertZeroErrors: () => void;
}

export function attachIntegrationErrorTracker(
    page: Page,
    options: { allowStatusUrls?: RegExp[] } = {},
): ErrorTracker {
    const pageErrors: string[] = [];
    const consoleErrors: string[] = [];
    const serverErrors: string[] = [];
    const allowStatusUrls = options.allowStatusUrls ?? [];

    page.on('pageerror', (err) => {
        pageErrors.push(err.message);
    });

    page.on('console', (msg) => {
        if (msg.type() !== 'error') {
            return;
        }
        const text = msg.text();
        if (
            allowStatusUrls.some((pattern) => pattern.test(text)) ||
            /Failed to load resource: the server responded with a status of 503/.test(text) &&
                allowStatusUrls.length > 0
        ) {
            return;
        }
        // FontAwesome kit CDN bisa gagal saat lingkungan offline; jangan anggap bug aplikasi.
        if (/kit\.fontawesome\.com|ka-f\.fontawesome\.com/i.test(text)) {
            return;
        }
        consoleErrors.push(text);
    });

    page.on('response', (res) => {
        if (res.status() < 500) {
            return;
        }
        const url = res.url();
        if (allowStatusUrls.some((pattern) => pattern.test(url))) {
            return;
        }
        serverErrors.push(`${res.status()} ${url}`);
    });

    return {
        pageErrors,
        consoleErrors,
        serverErrors,
        assertZeroErrors: () => {
            expect(pageErrors, `Uncaught page errors: ${pageErrors.join(' | ')}`).toEqual([]);
            expect(consoleErrors, `Console errors: ${consoleErrors.join(' | ')}`).toEqual([]);
            expect(serverErrors, `HTTP 5xx responses: ${serverErrors.join(' | ')}`).toEqual([]);
        },
    };
}

export function setCmsDoctorFailure(enabled: boolean, config: IntegrationConfig = getIntegrationConfig()): void {
    fs.mkdirSync(path.dirname(config.doctorFaultFlagPath), { recursive: true });
    if (enabled) {
        fs.writeFileSync(config.doctorFaultFlagPath, '1', 'utf8');
    } else if (fs.existsSync(config.doctorFaultFlagPath)) {
        fs.rmSync(config.doctorFaultFlagPath, { force: true });
    }
}

/**
 * Mengirim sinyal webhook invalidasi cache HMAC-SHA256 nyata dari CMS ke endpoint internal WEB.
 */
export async function sendSignedWebhookInvalidation(
    request: APIRequestContext,
    moduleName: string,
    config: IntegrationConfig = getIntegrationConfig(),
): Promise<void> {
    const timestamp = String(Math.floor(Date.now() / 1000));
    const rawBody = JSON.stringify({
        module: moduleName,
        event: 'content.updated',
        slug: null,
    });
    const signature = crypto
        .createHmac('sha256', config.webhookSecret)
        .update(`${timestamp}${config.webhookConsId}${rawBody}`)
        .digest('base64');

    const response = await request.post(
        `${config.webBaseURL}/api/internal/webhook/cache-invalidate`,
        {
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Cons-ID': config.webhookConsId,
                'X-Timestamp': timestamp,
                'X-Signature': signature,
            },
            data: rawBody,
        },
    );

    expect(
        response.status(),
        `Webhook invalidation for module "${moduleName}" failed with body: ${await response.text()}`,
    ).toBe(200);
}

/**
 * Menjalankan panggilan GET HMAC-SHA256 langsung ke API CMS (verifikasi kontrak server-to-server).
 */
export async function signedCmsApiGet(
    request: APIRequestContext,
    apiPath: string,
    query: Record<string, string> = {},
    config: IntegrationConfig = getIntegrationConfig(),
) {
    const timestamp = String(Math.floor(Date.now() / 1000));
    const signature = crypto
        .createHmac('sha256', config.apiSecret)
        .update(`${timestamp}${config.apiConsId}`)
        .digest('base64');

    const url = new URL(`${config.cmsBaseURL}/api/v1/cms/${apiPath.replace(/^\/+/, '')}`);
    for (const [k, v] of Object.entries(query)) {
        url.searchParams.set(k, v);
    }

    return request.get(url.toString(), {
        headers: {
            Accept: 'application/json',
            'X-Cons-ID': config.apiConsId,
            'X-Timestamp': timestamp,
            'X-Signature': signature,
        },
    });
}

/**
 * Menjalankan query SELECT read-only ke SQLite CMS terisolasi melalui PDO PHP
 * untuk memastikan data kiriman dari WEB benar-benar tersimpan di tabel CMS.
 */
export function queryCmsSqlite<T extends Record<string, unknown>>(
    sql: string,
    params: Array<string | number> = [],
    config: IntegrationConfig = getIntegrationConfig(),
): T[] {
    const phpCode = `
        $pdo = new PDO('sqlite:' . $argv[1]);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $stmt = $pdo->prepare($argv[2]);
        $stmt->execute(json_decode($argv[3], true, 512, JSON_THROW_ON_ERROR));
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    `;

    const stdout = execFileSync(
        config.phpBin,
        ['-r', phpCode, config.cmsDbPath, sql, JSON.stringify(params)],
        {
            cwd: config.cmsDir,
            encoding: 'utf8',
        },
    );

    return JSON.parse(stdout) as T[];
}

/**
 * Menjalankan perintah artisan CMS dalam lingkungan terisolasi (mis. webhook:cache-invalidate).
 */
export function runCmsArtisan(
    args: string[],
    config: IntegrationConfig = getIntegrationConfig(),
): string {
    return execFileSync(config.phpBin, ['artisan', ...args], {
        cwd: config.cmsDir,
        env: buildIsolatedCmsEnv(config),
        encoding: 'utf8',
    });
}

/**
 * Memastikan seluruh tombol/tautan WhatsApp di halaman aktif menggunakan nomor CS resmi dari .env WEB.
 */
export async function assertAllWhatsappLinksUseOfficialNumber(
    page: Page,
    expectedNumber: string,
    contextLabel: string,
): Promise<number> {
    const waLinks = await page.evaluate(() => {
        const anchors = Array.from(
            document.querySelectorAll<HTMLAnchorElement>(
                'a[href*="wa.me"], a[href*="whatsapp.com"]',
            ),
        );

        return anchors.map((anchor) => ({
            href: anchor.getAttribute('href') ?? '',
            text: (anchor.textContent ?? '').trim(),
            title: anchor.getAttribute('title') ?? '',
        }));
    });

    for (const link of waLinks) {
        expect(
            link.href,
            `[${contextLabel}] WhatsApp link "${link.text || link.title}" must use official number ${expectedNumber}, got: ${link.href}`,
        ).toMatch(new RegExp(`^https://wa\\.me/${expectedNumber}(?:\\?.*)?$`));
    }

    return waLinks.length;
}

/**
 * Memastikan maksimal hanya 1 modal Bootstrap yang sedang terbuka (.modal.show)
 * dan maksimal 1 backdrop aktif (anti modal bertumpuk).
 */
export async function assertSingleOrZeroModalOpen(
    page: Page,
    expectedOpenCount: 0 | 1,
    contextLabel: string,
): Promise<void> {
    const readModalState = () =>
        page.evaluate(() => ({
            openModalIds: Array.from(document.querySelectorAll('.modal.show')).map(
                (el) => el.id || el.className,
            ),
            backdropCount: document.querySelectorAll('.modal-backdrop').length,
            bodyHasModalOpen: document.body.classList.contains('modal-open'),
        }));

    await expect
        .poll(async () => (await readModalState()).openModalIds.length, {
            message: `[${contextLabel}] Expected ${expectedOpenCount} open modal(s)`,
            timeout: 5_000,
        })
        .toBe(expectedOpenCount);

    if (expectedOpenCount === 0) {
        await expect
            .poll(async () => (await readModalState()).backdropCount, {
                message: `[${contextLabel}] Orphan modal-backdrop detected`,
                timeout: 5_000,
            })
            .toBe(0);
        await expect
            .poll(async () => (await readModalState()).bodyHasModalOpen, {
                message: `[${contextLabel}] body.modal-open remained stuck`,
                timeout: 5_000,
            })
            .toBe(false);
    } else {
        await expect
            .poll(async () => (await readModalState()).backdropCount, {
                message: `[${contextLabel}] Stacked modal backdrops detected`,
                timeout: 5_000,
            })
            .toBeLessThanOrEqual(1);
    }
}

/**
 * Menunggu transisi fade-in Bootstrap 5 selesai (_isTransitioning === false) sebelum mengklik
 * tombol tutup modal agar klik tidak terabaikan saat eksekusi cepat tanpa slowMo.
 */
export async function dismissBootstrapModal(
    page: Page,
    modalSelector: string,
    dismissButtonSelector = `${modalSelector} button[data-bs-dismiss="modal"]`,
): Promise<void> {
    await expect
        .poll(
            async () =>
                page.evaluate((selector) => {
                    const el = document.querySelector<HTMLElement>(selector);
                    if (!el || !el.classList.contains('show')) {
                        return false;
                    }
                    const bsModal = (
                        window as unknown as {
                            bootstrap?: {
                                Modal?: {
                                    getInstance?: (node: HTMLElement) => {
                                        _isTransitioning?: boolean;
                                    } | null;
                                };
                            };
                        }
                    ).bootstrap?.Modal?.getInstance?.(el);

                    return (
                        (!bsModal || bsModal._isTransitioning !== true) &&
                        window.getComputedStyle(el).opacity === '1'
                    );
                }, modalSelector),
            {
                message: `Waiting for Bootstrap modal ${modalSelector} fade-in transition to settle`,
                timeout: 5_000,
            },
        )
        .toBe(true);

    await page.locator(dismissButtonSelector).first().click();
    await expect(page.locator(modalSelector)).toBeHidden();
}

export async function loginToCmsAdmin(
    page: Page,
    config: IntegrationConfig = getIntegrationConfig(),
): Promise<void> {
    await page.goto(`${config.cmsBaseURL}/admin/login`, { waitUntil: 'networkidle' });

    if (!page.url().includes('/admin/login')) {
        return;
    }

    await page.locator('input[type="email"], input[id*="email"]').first().fill(config.superAdminEmail);
    await page.locator('input[type="password"], input[id*="password"]').first().fill(config.superAdminPassword);
    await page.locator('button[type="submit"]').first().click();
    await page.waitForURL((url) => url.pathname.startsWith('/admin') && !url.pathname.endsWith('/login'), {
        timeout: 30_000,
    });
    await page.waitForLoadState('networkidle');
}

export async function captureIntegrationScreenshot(
    page: Page,
    fileName: string,
    fullPage = false,
    config: IntegrationConfig = getIntegrationConfig(),
): Promise<string> {
    fs.mkdirSync(config.screenshotsDir, { recursive: true });
    const fullPath = path.join(config.screenshotsDir, fileName);
    await page.screenshot({ path: fullPath, fullPage });
    return fullPath;
}
