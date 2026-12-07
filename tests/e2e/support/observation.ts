export type PlaywrightOpenReportMode = 'always' | 'never' | 'on-failure';

export interface PlaywrightObservationOptions {
    isWatchMode: boolean;
    recordAll: boolean;
    slowMo: number;
    openReport: PlaywrightOpenReportMode;
    launchArgs: string[];
}

/**
 * Resolusi opsi observasi Playwright yang konsisten antara config loader dan child worker.
 * Tidak bergantung pada process.argv karena worker Playwright tidak mewarisi argumen CLI.
 */
export function getPlaywrightObservationOptions(
    defaultWatchSlowMo = 600,
): PlaywrightObservationOptions {
    const isWatchMode = process.env.PLAYWRIGHT_WATCH_MODE === '1';
    const recordAll = isWatchMode || process.env.PLAYWRIGHT_RECORD_ALL === '1';

    const rawSlowMo = (process.env.PLAYWRIGHT_SLOW_MO ?? '').trim();
    const parsedSlowMo = rawSlowMo !== '' ? Number(rawSlowMo) : NaN;
    const slowMo =
        Number.isFinite(parsedSlowMo) && parsedSlowMo >= 0
            ? parsedSlowMo
            : isWatchMode
              ? defaultWatchSlowMo
              : 0;

    const rawOpen = (process.env.PLAYWRIGHT_OPEN_REPORT ?? '').trim();
    const openReport: PlaywrightOpenReportMode =
        rawOpen === 'always' || rawOpen === 'never' || rawOpen === 'on-failure'
            ? rawOpen
            : isWatchMode
              ? 'always'
              : 'never';

    const launchArgs = isWatchMode ? ['--start-maximized'] : [];

    return {
        isWatchMode,
        recordAll,
        slowMo,
        openReport,
        launchArgs,
    };
}
