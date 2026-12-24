import fs from 'node:fs';
import path from 'node:path';

export interface DockerCrossSentinels {
    counts: Record<string, number>;
    sample_media_paths: string[];
    sentinels: {
        promotion_category_slug: string;
        lead_topic_slug: string;
        news: { title_id: string; title_en: string; slug_id: string; slug_en: string };
        article: { title_id: string; title_en: string; slug_id: string; slug_en: string };
        promotion: { title_id: string; title_en: string; slug_id: string; slug_en: string };
        banner_title_id: string;
        facility_name_id: string;
        room: { name_id: string; slug_id: string; slug_en: string };
        online_library: { title_id: string; slug_id: string; slug_en: string };
        site_theme: {
            active_name: string;
            active_key: string;
            active_version: string;
            swap_name: string;
            swap_key: string;
            swap_version: string;
        };
        feedback: { ticket: string; pii_canary: string };
        crm_lead: { lead_code: string; full_name: string };
        dynamic_form: { id: number; slug: string; public_token: string; title: string; submissions_count: number };
    };
}

export interface DockerCrossConfig {
    cmsBaseUrl: string;
    webBaseUrl: string;
    adminEmail: string;
    initPassword: string;
    newPassword: string;
    staffEmail: string;
    staffPassword: string;
    headed: boolean;
    slowMo: number;
    recordVideo: boolean;
    runtimeDir: string;
    storageStatePath: string;
    sentinelsPath: string;
    cmsConsId: string;
    cmsSecret: string;
}

function readDotEnv(filePath: string): Record<string, string> {
    if (!fs.existsSync(filePath)) {
        return {};
    }

    const map: Record<string, string> = {};
    const raw = fs.readFileSync(filePath, 'utf8');
    for (const line of raw.split(/\r?\n/)) {
        const trimmed = line.trim();
        if (!trimmed || trimmed.startsWith('#')) {
            continue;
        }
        const eq = trimmed.indexOf('=');
        if (eq === -1) {
            continue;
        }
        const key = trimmed.slice(0, eq).trim();
        let val = trimmed.slice(eq + 1).trim();
        if ((val.startsWith('"') && val.endsWith('"')) || (val.startsWith("'") && val.endsWith("'"))) {
            val = val.slice(1, -1);
        }
        map[key] = val;
    }

    return map;
}

export function getDockerCrossConfig(): DockerCrossConfig {
    const rootDir = process.cwd();
    const envMap = readDotEnv(path.join(rootDir, '.env'));
    const headed = process.env.HEADED === '1' || process.env.DOCKER_CROSS_HEADED === '1';
    const slowMo = Number(process.env.SLOW_MO ?? process.env.DOCKER_CROSS_SLOW_MO ?? (headed ? '180' : '0'));
    const runtimeDir = path.join(rootDir, 'tests', 'e2e-docker-cross-project', '.runtime');

    return {
        cmsBaseUrl: (process.env.CMS_DOCKER_URL || 'http://127.0.0.1:2302').replace(/\/+$/, ''),
        webBaseUrl: (process.env.WEB_DOCKER_URL || 'http://127.0.0.1:2301').replace(/\/+$/, ''),
        adminEmail: process.env.DOCKER_ADMIN_EMAIL || 'admin@rs-elisabeth.com',
        initPassword: process.env.DOCKER_ADMIN_INIT_PASS || '',
        newPassword: process.env.DOCKER_ADMIN_NEW_PASS || 'RsesCrossTest!2026#Sec9',
        staffEmail: process.env.DOCKER_STAFF_EMAIL || 'marketing.cross@rs-elisabeth.test',
        staffPassword: process.env.DOCKER_STAFF_PASS || 'StaffCross!2026#Sec9',
        headed,
        slowMo: Number.isFinite(slowMo) ? slowMo : 0,
        recordVideo: process.env.DOCKER_CROSS_VIDEO === '1',
        runtimeDir,
        storageStatePath: path.join(runtimeDir, 'cms-super-admin.json'),
        sentinelsPath: path.join(runtimeDir, 'sentinels.json'),
        cmsConsId: envMap.CMS_API_CONSID_WEB || '',
        cmsSecret: envMap.CMS_API_SECRET_WEB || '',
    };
}

export function loadSentinels(): DockerCrossSentinels {
    const cfg = getDockerCrossConfig();
    if (!fs.existsSync(cfg.sentinelsPath)) {
        throw new Error(
            `Sentinel manifest not found at ${cfg.sentinelsPath}. Run DurabilityStressSeeder and save DURABILITY_SENTINELS_JSON first.`,
        );
    }

    return JSON.parse(fs.readFileSync(cfg.sentinelsPath, 'utf8')) as DockerCrossSentinels;
}

export function ensureRuntimeFixtures(): { samplePngPath: string; samplePdfPath: string } {
    const cfg = getDockerCrossConfig();
    fs.mkdirSync(cfg.runtimeDir, { recursive: true });

    const samplePngPath = path.join(cfg.runtimeDir, 'sample-upload.png');
    if (!fs.existsSync(samplePngPath)) {
        // Valid 1x1 PNG (68 bytes).
        const pngBase64 =
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        fs.writeFileSync(samplePngPath, Buffer.from(pngBase64, 'base64'));
    }

    const samplePdfPath = path.join(cfg.runtimeDir, 'sample-attachment.pdf');
    if (!fs.existsSync(samplePdfPath)) {
        const pdf =
            '%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n' +
            '2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n' +
            '3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 300 144] >> endobj\n' +
            'xref\n0 4\n0000000000 65535 f \n0000000010 00000 n \n0000000060 00000 n \n0000000117 00000 n \n' +
            'trailer << /Size 4 /Root 1 0 R >>\nstartxref\n190\n%%EOF\n';
        fs.writeFileSync(samplePdfPath, pdf, 'utf8');
    }

    return { samplePngPath, samplePdfPath };
}
