@php
    $pollSeconds = max(15, (int) config('ops_alerts.desktop_polling_seconds', 60));
    $feedUrl = route('filament.admin.ops-alerts.desktop-feed');
    $iconUrl = asset('images/web-icon.webp');
    $userId = (int) auth()->id();
    $summaryTitle = __('Peringatan Operasional RS Elisabeth CMS');
    $summaryBodyTemplate = __('Terdapat :count peringatan baru lainnya. Klik untuk membuka panel.');
@endphp

<script>
    (() => {
        if (window.__rseDesktopAlertBridgeInit) {
            return;
        }
        window.__rseDesktopAlertBridgeInit = true;

        const feedUrl = @js($feedUrl);
        const iconUrl = @js($iconUrl);
        const pollMs = @js($pollSeconds * 1000);
        const storageKey = @js('rse_desktop_alert_seen_v1:'.$userId);
        const summaryTitle = @js($summaryTitle);
        const summaryBodyTemplate = @js($summaryBodyTemplate);

        const loadSeenIds = () => {
            try {
                const raw = window.localStorage.getItem(storageKey);
                const parsed = raw ? JSON.parse(raw) : [];
                return Array.isArray(parsed) ? parsed.filter((id) => typeof id === 'string') : [];
            } catch {
                return [];
            }
        };

        const saveSeenIds = (ids) => {
            try {
                window.localStorage.setItem(storageKey, JSON.stringify(ids.slice(-100)));
            } catch {
                // Abaikan bila localStorage penuh atau dinonaktifkan.
            }
        };

        const getState = () => {
            if (!('Notification' in window)) {
                return 'unsupported';
            }
            if (!window.isSecureContext) {
                return 'insecure';
            }
            return window.Notification.permission;
        };

        const emitState = () => {
            window.dispatchEvent(new CustomEvent('rse:desktop-alert-state-changed', {
                detail: { state: getState() },
            }));
        };

        const showOsNotification = (title, body, url, tag) => {
            try {
                const toast = new window.Notification(title, {
                    body: body || '',
                    icon: iconUrl,
                    tag: tag,
                });
                toast.onclick = () => {
                    try {
                        window.focus();
                    } catch {
                        // noop
                    }
                    if (typeof url === 'string' && url.startsWith('/admin')) {
                        window.location.assign(url);
                    }
                    toast.close();
                };
            } catch {
                // Abaikan bila OS/browser menolak instansiasi Notification.
            }
        };

        let inFlight = false;
        const pollNow = async () => {
            if (inFlight || getState() !== 'granted') {
                return;
            }
            inFlight = true;
            try {
                const response = await window.fetch(feedUrl, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                if (!response.ok) {
                    return;
                }
                const payload = await response.json();
                const items = Array.isArray(payload?.items) ? payload.items : [];
                if (items.length === 0) {
                    return;
                }

                const seen = loadSeenIds();
                const seenSet = new Set(seen);
                const unseen = items.filter((item) => item && typeof item.id === 'string' && !seenSet.has(item.id));
                if (unseen.length === 0) {
                    return;
                }

                // Tampilkan maks 3 notifikasi individu agar Windows desktop tidak terbanjiri pasca-restart.
                const toDisplay = unseen.length > 3 ? unseen.slice(0, 2) : unseen;
                toDisplay.forEach((item) => {
                    showOsNotification(item.title, item.body, item.url, 'rse-ops-' + item.id);
                });

                if (unseen.length > 3) {
                    const remaining = unseen.length - 2;
                    showOsNotification(
                        summaryTitle,
                        summaryBodyTemplate.replace(':count', String(remaining)),
                        '/admin/system-monitor',
                        'rse-ops-summary-' + Date.now(),
                    );
                }

                unseen.forEach((item) => {
                    if (!seenSet.has(item.id)) {
                        seen.push(item.id);
                        seenSet.add(item.id);
                    }
                });
                saveSeenIds(seen);
            } catch {
                // Jangan ganggu antarmuka admin bila jaringan sementara terputus.
            } finally {
                inFlight = false;
            }
        };

        const requestPermission = async () => {
            if (getState() === 'unsupported' || getState() === 'insecure') {
                emitState();
                return getState();
            }
            try {
                await window.Notification.requestPermission();
            } catch {
                // noop
            }
            emitState();
            if (getState() === 'granted') {
                await pollNow();
            }
            return getState();
        };

        window.rseDesktopAlerts = {
            getState,
            requestPermission,
            pollNow,
        };

        window.addEventListener('rse:poll-desktop-alerts', () => {
            void pollNow();
        });

        window.setTimeout(() => {
            emitState();
            void pollNow();
        }, 1500);

        window.setInterval(() => {
            void pollNow();
        }, pollMs);
    })();
</script>
