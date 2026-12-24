import fs from 'node:fs';
import path from 'node:path';
import zlib from 'node:zlib';

export interface HumanRunState {
    runTag: string;
    alphaTag: string;
    superAdminPassword: string;
    marketingEmail: string;
    marketingPassword: string;
    viewerEmail: string;
    viewerPassword: string;
    banner: { titleId: string; titleEn: string; slugId: string; slugEn: string };
    article: { titleId: string; titleEn: string; slugId: string; slugEn: string };
    news: { titleId: string; titleEn: string; slugId: string; slugEn: string };
    promoCategoryMain: { nameId: string; nameEn: string; slug: string };
    promoCategoryLifecycle: { nameId: string; nameEn: string; slug: string };
    promoOne: { titleId: string; titleEn: string; slugId: string; slugEn: string };
    promoTwo: { titleId: string; titleEn: string; slugId: string; slugEn: string };
    facility: { nameId: string; nameEn: string; slugId: string; slugEn: string };
    room: { nameId: string; nameEn: string; slugId: string; slugEn: string; amenityId: string; amenityEn: string };
    libraryMain: { titleId: string; titleEn: string; slugId: string; slugEn: string };
    libraryLifecycle: { titleId: string; titleEn: string; slugId: string; slugEn: string };
    siteTheme: { name: string; version: string; greetingTitleId: string; greetingTitleEn: string };
    crmTopicMain: { nameId: string; nameEn: string; slug: string };
    crmTopicLifecycle: { nameId: string; nameEn: string; slug: string };
    dynamicForm: { title: string; slug: string; publicToken: string };
    doctor: { enriched: boolean; paramedicCode: string; name: string; focusId: string };
    feedback: { ticket: string; reporterPii: string; patientPii: string };
    crmLead: { leadCode: string; fullName: string };
}

export interface DockerHumanConfig {
    cmsBaseUrl: string;
    webBaseUrl: string;
    adminEmail: string;
    initPassword: string;
    newPassword: string;
    marketingEmail: string;
    marketingPassword: string;
    viewerEmail: string;
    viewerPassword: string;
    headed: boolean;
    slowMo: number;
    recordVideo: boolean;
    runtimeDir: string;
    superAdminStatePath: string;
    marketingStatePath: string;
    viewerStatePath: string;
    runStatePath: string;
    cmsConsId: string;
    cmsSecret: string;
    dockerBin: string;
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

function resolveDockerBin(): string {
    if (process.env.DOCKER_BIN && fs.existsSync(process.env.DOCKER_BIN)) {
        return process.env.DOCKER_BIN;
    }

    const winCandidate = 'C:\\Users\\COLORFUL\\AppData\\Local\\Programs\\DockerDesktop\\resources\\bin\\docker.exe';
    if (process.platform === 'win32' && fs.existsSync(winCandidate)) {
        return winCandidate;
    }

    return 'docker';
}

export function getDockerHumanConfig(): DockerHumanConfig {
    const rootDir = process.cwd();
    const envMap = readDotEnv(path.join(rootDir, '.env'));
    const headed = process.env.HEADED === '1' || process.env.DOCKER_HUMAN_HEADED === '1';
    const slowMo = Number(process.env.SLOW_MO ?? process.env.DOCKER_HUMAN_SLOW_MO ?? (headed ? '250' : '0'));
    const runtimeDir = path.join(rootDir, 'tests', 'e2e-docker-human', '.runtime');

    return {
        cmsBaseUrl: (process.env.CMS_DOCKER_URL || 'http://127.0.0.1:2302').replace(/\/+$/, ''),
        webBaseUrl: (process.env.WEB_DOCKER_URL || 'http://127.0.0.1:2301').replace(/\/+$/, ''),
        adminEmail: process.env.DOCKER_ADMIN_EMAIL || 'admin@rs-elisabeth.com',
        initPassword: process.env.DOCKER_ADMIN_INIT_PASS || '',
        newPassword: process.env.DOCKER_ADMIN_NEW_PASS || 'RsesHumanUi!2026#Sec9',
        marketingEmail: process.env.DOCKER_MARKETING_EMAIL || 'marketing.human@rs-elisabeth.test',
        marketingPassword: process.env.DOCKER_MARKETING_PASS || 'MarketingHuman!2026#Sec9',
        viewerEmail: process.env.DOCKER_VIEWER_EMAIL || 'viewer.human@rs-elisabeth.test',
        viewerPassword: process.env.DOCKER_VIEWER_PASS || 'ViewerHuman!2026#Sec9',
        headed,
        slowMo: Number.isFinite(slowMo) ? slowMo : 0,
        recordVideo: process.env.DOCKER_HUMAN_VIDEO === '1',
        runtimeDir,
        superAdminStatePath: path.join(runtimeDir, 'cms-super-admin.json'),
        marketingStatePath: path.join(runtimeDir, 'cms-marketing.json'),
        viewerStatePath: path.join(runtimeDir, 'cms-viewer.json'),
        runStatePath: path.join(runtimeDir, 'human-run-state.json'),
        cmsConsId: envMap.CMS_API_CONSID_WEB || '',
        cmsSecret: envMap.CMS_API_SECRET_WEB || '',
        dockerBin: resolveDockerBin(),
    };
}

export function createInitialRunState(): HumanRunState {
    const cfg = getDockerHumanConfig();
    const runTag = Date.now().toString().slice(-6);
    const alphaTag = Array.from(runTag)
        .map((d) => String.fromCharCode(65 + Number(d)))
        .join('');

    return {
        runTag,
        alphaTag,
        superAdminPassword: cfg.newPassword,
        marketingEmail: cfg.marketingEmail,
        marketingPassword: cfg.marketingPassword,
        viewerEmail: cfg.viewerEmail,
        viewerPassword: cfg.viewerPassword,
        banner: { titleId: '', titleEn: '', slugId: '', slugEn: '' },
        article: { titleId: '', titleEn: '', slugId: '', slugEn: '' },
        news: { titleId: '', titleEn: '', slugId: '', slugEn: '' },
        promoCategoryMain: { nameId: '', nameEn: '', slug: '' },
        promoCategoryLifecycle: { nameId: '', nameEn: '', slug: '' },
        promoOne: { titleId: '', titleEn: '', slugId: '', slugEn: '' },
        promoTwo: { titleId: '', titleEn: '', slugId: '', slugEn: '' },
        facility: { nameId: '', nameEn: '', slugId: '', slugEn: '' },
        room: { nameId: '', nameEn: '', slugId: '', slugEn: '', amenityId: '', amenityEn: '' },
        libraryMain: { titleId: '', titleEn: '', slugId: '', slugEn: '' },
        libraryLifecycle: { titleId: '', titleEn: '', slugId: '', slugEn: '' },
        siteTheme: { name: '', version: '', greetingTitleId: '', greetingTitleEn: '' },
        crmTopicMain: { nameId: '', nameEn: '', slug: '' },
        crmTopicLifecycle: { nameId: '', nameEn: '', slug: '' },
        dynamicForm: { title: '', slug: '', publicToken: '' },
        doctor: { enriched: false, paramedicCode: '', name: '', focusId: '' },
        feedback: { ticket: '', reporterPii: '', patientPii: '' },
        crmLead: { leadCode: '', fullName: '' },
    };
}

export function loadRunState(): HumanRunState {
    const cfg = getDockerHumanConfig();
    if (!fs.existsSync(cfg.runStatePath)) {
        const fresh = createInitialRunState();
        saveRunState(fresh);
        return fresh;
    }

    return JSON.parse(fs.readFileSync(cfg.runStatePath, 'utf8')) as HumanRunState;
}

export function saveRunState(state: HumanRunState): void {
    const cfg = getDockerHumanConfig();
    fs.mkdirSync(cfg.runtimeDir, { recursive: true });
    fs.writeFileSync(cfg.runStatePath, JSON.stringify(state, null, 2), 'utf8');
}

export function updateRunState(mutator: (state: HumanRunState) => void): HumanRunState {
    const state = loadRunState();
    mutator(state);
    saveRunState(state);
    return state;
}

function crc32(buf: Buffer): number {
    let crc = 0xffffffff;
    for (let i = 0; i < buf.length; i++) {
        crc ^= buf[i];
        for (let j = 0; j < 8; j++) {
            crc = (crc >>> 1) ^ (0xedb88320 & -(crc & 1));
        }
    }
    return (crc ^ 0xffffffff) >>> 0;
}

function pngChunk(type: string, data: Buffer): Buffer {
    const typeBuf = Buffer.from(type, 'ascii');
    const lenBuf = Buffer.alloc(4);
    lenBuf.writeUInt32BE(data.length, 0);
    const crcBuf = Buffer.alloc(4);
    crcBuf.writeUInt32BE(crc32(Buffer.concat([typeBuf, data])), 0);
    return Buffer.concat([lenBuf, typeBuf, data, crcBuf]);
}

function buildSolid16x9Png(width: number, height: number, r: number, g: number, b: number): Buffer {
    const signature = Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]);
    const ihdr = Buffer.alloc(13);
    ihdr.writeUInt32BE(width, 0);
    ihdr.writeUInt32BE(height, 4);
    ihdr[8] = 8; // bit depth
    ihdr[9] = 2; // RGB
    ihdr[10] = 0;
    ihdr[11] = 0;
    ihdr[12] = 0;

    const stride = width * 3 + 1;
    const raw = Buffer.alloc(stride * height);
    for (let y = 0; y < height; y++) {
        const rowStart = y * stride;
        raw[rowStart] = 0; // filter none
        for (let x = 0; x < width; x++) {
            const px = rowStart + 1 + x * 3;
            raw[px] = r;
            raw[px + 1] = g;
            raw[px + 2] = b;
        }
    }

    const idat = zlib.deflateSync(raw);
    return Buffer.concat([
        signature,
        pngChunk('IHDR', ihdr),
        pngChunk('IDAT', idat),
        pngChunk('IEND', Buffer.alloc(0)),
    ]);
}

export function ensureHumanFixtures(): {
    samplePngPath: string;
    samplePdfPath: string;
    samplePrivatePdfPath: string;
} {
    const cfg = getDockerHumanConfig();
    fs.mkdirSync(cfg.runtimeDir, { recursive: true });

    const samplePngPath = path.join(cfg.runtimeDir, 'sample-human-16x9.png');
    if (!fs.existsSync(samplePngPath)) {
        // Genuine 160x90 (16:9) Medical Navy RGB PNG so Image Editor & WebP converter process a real landscape image.
        fs.writeFileSync(samplePngPath, buildSolid16x9Png(160, 90, 26, 75, 132));
    }

    const pdfTemplate =
        '%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n' +
        '2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n' +
        '3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 300 144] >> endobj\n' +
        'xref\n0 4\n0000000000 65535 f \n0000000010 00000 n \n0000000060 00000 n \n0000000117 00000 n \n' +
        'trailer << /Size 4 /Root 1 0 R >>\nstartxref\n190\n%%EOF\n';

    const samplePdfPath = path.join(cfg.runtimeDir, 'sample-human-library.pdf');
    if (!fs.existsSync(samplePdfPath)) {
        fs.writeFileSync(samplePdfPath, pdfTemplate, 'utf8');
    }

    const samplePrivatePdfPath = path.join(cfg.runtimeDir, 'sample-human-private.pdf');
    if (!fs.existsSync(samplePrivatePdfPath)) {
        fs.writeFileSync(samplePrivatePdfPath, pdfTemplate, 'utf8');
    }

    return { samplePngPath, samplePdfPath, samplePrivatePdfPath };
}
