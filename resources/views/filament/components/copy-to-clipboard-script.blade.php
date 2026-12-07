@once
    <script>
        window.rseCopyToClipboard = function (value, message) {
            if (!value) {
                return;
            }

            const notify = () => {
                const label = message || @js(__('Disalin'));

                if (typeof window.FilamentNotification === 'function') {
                    new window.FilamentNotification()
                        .title(label)
                        .success()
                        .send();
                }
            };

            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                navigator.clipboard.writeText(value).then(notify).catch(() => {
                    window.rseCopyFallback(value, notify);
                });
                return;
            }

            window.rseCopyFallback(value, notify);
        };

        window.rseCopyFallback = function (value, onDone) {
            const area = document.createElement('textarea');
            area.value = value;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();
            try {
                document.execCommand('copy');
                if (typeof onDone === 'function') {
                    onDone();
                }
            } finally {
                document.body.removeChild(area);
            }
        };
    </script>
@endonce
