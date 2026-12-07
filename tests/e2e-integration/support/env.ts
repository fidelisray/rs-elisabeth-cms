import fs from 'node:fs';
import path from 'node:path';
import { getPlaywrightObservationOptions } from '../../e2e/support/observation';

export interface IntegrationConfig {
    isExternalTarget: boolean;
    cmsBaseURL: string;
    webBaseURL: string;
    cmsHost: string;
    cmsPort: number;
    webHost: string;
    webPort: number;
    phpBin: string;
    cmsDir: string;
    webDir: string;
    runtimeDir: string;
    screenshotsDir: string;
    cmsDbPath: string;
    webDbPath: string;
    doctorFaultFlagPath: string;
    poliSnapshotPath: string;
    officialWhatsappNumber: string;
    apiConsId: string;
    apiSecret: string;
    webhookConsId: string;
    webhookSecret: string;
    superAdminEmail: string;
    superAdminPassword: string;
    slowMo: number;
}

/**
 * Membaca hanya kunci non-rahasia HOSPITAL_WHATSAPP_NUMBER dari .env project WEB
 * agar pengujian selalu memvalidasi tombol WhatsApp terhadap nomor CS resmi aktif.
 */
function readWebOfficialWhatsappNumber(webDir: string): string {
    const fallback = '6282138907740';
    const override = (process.env.INTEGRATION_WHATSAPP_NUMBER ?? '').trim();
    const rawCandidate = override !== '' ? override : readSingleNonSecretEnvKey(path.join(webDir, '.env'), 'HOSPITAL_WHATSAPP_NUMBER');

    const digits = (rawCandidate ?? fallback).replace(/\D+/g, '');
    if (digits === '') {
        return fallback;
    }

    return digits.startsWith('0') ? `62${digits.slice(1)}` : digits;
}

function readSingleNonSecretEnvKey(envPath: string, targetKey: string): string | null {
    if (!fs.existsSync(envPath)) {
        return null;
    }

    const lines = fs.readFileSync(envPath, 'utf8').split(/\r?\n/);
    for (const rawLine of lines) {
        const line = rawLine.trim();
        if (line === '' || line.startsWith('#')) {
            continue;
        }
        const eqIdx = line.indexOf('=');
        if (eqIdx <= 0) {
            continue;
        }
        const key = line.slice(0, eqIdx).trim();
        if (key !== targetKey) {
            continue;
        }
        let value = line.slice(eqIdx + 1).trim();
        if (
            (value.startsWith('"') && value.endsWith('"')) ||
            (value.startsWith("'") && value.endsWith("'"))
        ) {
            value = value.slice(1, -1);
        }
        return value;
    }

    return null;
}

export function getIntegrationConfig(): IntegrationConfig {
    const cmsDir = path.resolve(process.cwd());
    const webDir = path.resolve(
        process.env.INTEGRATION_WEB_DIR ?? path.resolve(cmsDir, '..', 'rs-elisabeth-web'),
    );

    const externalCms = (process.env.INTEGRATION_CMS_URL ?? '').trim();
    const externalWeb = (process.env.INTEGRATION_WEB_URL ?? '').trim();
    const isExternalTarget = externalCms !== '' && externalWeb !== '';

    const cmsHost = process.env.INTEGRATION_CMS_HOST ?? '127.0.0.1';
    const cmsPort = Number(process.env.INTEGRATION_CMS_PORT ?? '8011');
    const webHost = process.env.INTEGRATION_WEB_HOST ?? '127.0.0.1';
    const webPort = Number(process.env.INTEGRATION_WEB_PORT ?? '8012');

    const cmsBaseURL = isExternalTarget
        ? externalCms.replace(/\/+$/, '')
        : `http://${cmsHost}:${cmsPort}`;
    const webBaseURL = isExternalTarget
        ? externalWeb.replace(/\/+$/, '')
        : `http://${webHost}:${webPort}`;

    const runtimeDir = path.resolve(cmsDir, 'tests/e2e-integration/.runtime');
    const screenshotsDir = path.join(runtimeDir, 'screenshots');

    const observation = getPlaywrightObservationOptions(600);
    const slowMo = observation.slowMo;

    return {
        isExternalTarget,
        cmsBaseURL,
        webBaseURL,
        cmsHost,
        cmsPort,
        webHost,
        webPort,
        phpBin: process.env.PLAYWRIGHT_PHP_BIN ?? 'php',
        cmsDir,
        webDir,
        runtimeDir,
        screenshotsDir,
        cmsDbPath: path.resolve(cmsDir, 'database/e2e-integration-cms.sqlite'),
        webDbPath: path.resolve(cmsDir, 'database/e2e-integration-web.sqlite'),
        doctorFaultFlagPath: path.join(runtimeDir, 'cms-fail-doctors.flag'),
        poliSnapshotPath: path.join(runtimeDir, 'poli_references.json'),
        officialWhatsappNumber: readWebOfficialWhatsappNumber(webDir),
        apiConsId: process.env.INTEGRATION_CMS_CONSID ?? 'WEB-INTEGRATION-E2E',
        apiSecret:
            process.env.INTEGRATION_CMS_SECRET ??
            'int-cms-api-secret-only-for-isolated-playwright-e2e-2026',
        webhookConsId: process.env.INTEGRATION_WEBHOOK_CONSID ?? 'CMS-INTEGRATION-E2E',
        webhookSecret:
            process.env.INTEGRATION_WEBHOOK_SECRET ??
            'int-webhook-secret-only-for-isolated-playwright-e2e-2026',
        superAdminEmail:
            process.env.INTEGRATION_SUPER_ADMIN_EMAIL ?? 'super-admin@integration.local',
        superAdminPassword:
            process.env.INTEGRATION_SUPER_ADMIN_PASSWORD ?? 'IntSuperAdmin!2026',
        slowMo,
    };
}

function collectProcessEnv(): Record<string, string> {
    const baseEnv: Record<string, string> = {};
    for (const [k, v] of Object.entries(process.env)) {
        if (typeof v === 'string') {
            baseEnv[k] = v;
        }
    }
    return baseEnv;
}

export function buildIsolatedCmsEnv(config: IntegrationConfig): Record<string, string> {
    return {
        ...collectProcessEnv(),
        APP_ENV: 'playwright',
        APP_DEBUG: 'true',
        APP_URL: config.cmsBaseURL,
        APP_KEY: 'base64:MTIzNDU2Nzg5MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTI=',
        APP_TIMEZONE: 'Asia/Jakarta',
        APP_CONFIG_CACHE: path.resolve(config.cmsDir, 'storage/framework/e2e-int-cms-config.php'),
        APP_ROUTES_CACHE: path.resolve(config.cmsDir, 'storage/framework/e2e-int-cms-routes.php'),
        APP_EVENTS_CACHE: path.resolve(config.cmsDir, 'storage/framework/e2e-int-cms-events.php'),
        DB_CONNECTION: 'sqlite',
        DB_DATABASE: config.cmsDbPath,
        DB_URL: '',
        CACHE_STORE: 'database',
        SESSION_DRIVER: 'database',
        QUEUE_CONNECTION: 'sync',
        FILESYSTEM_DISK: 'local',
        MEDIA_DISK: 'public',
        DYNAMIC_FORM_PRIVATE_DISK: 'local',
        RS_API_ENABLED: 'false',
        BOOTSTRAP_MINIO_SETUP: 'false',
        CMS_API_CONSID_WEB: config.apiConsId,
        CMS_API_SECRET_WEB: config.apiSecret,
        CMS_API_TOLERANCE_MINUTES: '5',
        CMS_API_RATE_LIMIT: '600',
        CMS_API_RATE_LIMIT_PER_IP: '1200',
        WEB_FRONTEND_WEBHOOK_URL: `${config.webBaseURL}/api/internal/webhook/cache-invalidate`,
        WEB_FRONTEND_WEBHOOK_CONSID: config.webhookConsId,
        WEB_FRONTEND_WEBHOOK_SECRET: config.webhookSecret,
        WEB_FRONTEND_WEBHOOK_TIMEOUT: '5',
        WEB_FRONTEND_PUBLIC_URL: config.webBaseURL,
        BCRYPT_ROUNDS: '4',
        MAIL_MAILER: 'array',
        BROADCAST_CONNECTION: 'null',
        PLAYWRIGHT_E2E_BOOTSTRAP: '1',
        PLAYWRIGHT_INTEGRATION_MODE: '1',
        INTEGRATION_DOCTOR_FAULT_FLAG: config.doctorFaultFlagPath,
        INTEGRATION_SUPER_ADMIN_EMAIL: config.superAdminEmail,
        INTEGRATION_SUPER_ADMIN_PASSWORD: config.superAdminPassword,
    };
}

export function buildIsolatedWebEnv(config: IntegrationConfig): Record<string, string> {
    return {
        ...collectProcessEnv(),
        APP_ENV: 'testing',
        APP_DEBUG: 'true',
        APP_URL: config.webBaseURL,
        APP_KEY: 'base64:OTg3NjU0MzIxMDk4NzY1NDMyMTA5ODc2NTQzMjEwOTg=',
        APP_TIMEZONE: 'Asia/Jakarta',
        APP_LOCALE: 'id',
        APP_FALLBACK_LOCALE: 'en',
        APP_CONFIG_CACHE: path.join(config.runtimeDir, 'web-config-cache.php'),
        APP_ROUTES_CACHE: path.join(config.runtimeDir, 'web-routes-cache.php'),
        APP_EVENTS_CACHE: path.join(config.runtimeDir, 'web-events-cache.php'),
        DB_CONNECTION: 'sqlite',
        DB_DATABASE: config.webDbPath,
        DB_URL: '',
        DB_SQLSRV_HOST: '',
        DB_SQLSRV_DATABASE: '',
        CACHE_STORE: 'database',
        SESSION_DRIVER: 'database',
        QUEUE_CONNECTION: 'sync',
        RS_API_ENABLED: 'false',
        BOOTSTRAP_EXTERNAL_WARMUP: 'false',
        BOOTSTRAP_GLOSSARY_WARMUP: 'false',
        CMS_API_BASE_URL: `${config.cmsBaseURL}/api/v1/cms`,
        CMS_API_CONSID_WEB: config.apiConsId,
        CMS_API_SECRET_WEB: config.apiSecret,
        CMS_API_TIMEOUT: '10',
        CMS_API_UPLOAD_TIMEOUT: '30',
        CMS_WEBHOOK_ENABLED: 'true',
        CMS_WEBHOOK_CONSID: config.webhookConsId,
        CMS_WEBHOOK_SECRET: config.webhookSecret,
        CMS_WEBHOOK_TOLERANCE: '300',
        CMS_LEGACY_SLUG_FEEDBACK: '',
        CMS_LEGACY_SLUG_IGD: '',
        CMS_LEGACY_SLUG_RAWAT_JALAN: '',
        CMS_LEGACY_SLUG_RAWAT_INAP: '',
        CRM_LEADS_ENABLED: 'true',
        CRM_LEADS_SOURCES: 'promotion,facility_service,room_facility,general',
        THEMATIC_UI_CMS_ENABLED: 'true',
        HOSPITAL_WHATSAPP_NUMBER: config.officialWhatsappNumber,
        REGONLINE_BASE_URL: 'https://regonline.rs-elisabeth.com',
        REGONLINE_URL_ENCRYPTION_KEY: 'integration-regonline-test-encryption-key-2026',
        REGONLINE_POLI_SNAPSHOT_PATH: config.poliSnapshotPath,
        BCRYPT_ROUNDS: '4',
        MAIL_MAILER: 'array',
        BROADCAST_CONNECTION: 'null',
        PLAYWRIGHT_INTEGRATION_WEB_DIR: config.webDir,
        PLAYWRIGHT_INTEGRATION_BOOTSTRAP: '1',
    };
}
