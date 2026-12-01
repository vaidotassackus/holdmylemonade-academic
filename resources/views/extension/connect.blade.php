<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $appName }}: Connect Extension</title>
    <style nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}">
        :root {
            color-scheme: light;
        }

        body {
            margin: 0;
            font: 16px/1.45 -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            color: #0f172a;
            background: #f8fafc;
        }

        .wrap {
            max-width: 560px;
            margin: 36px auto;
            padding: 0 16px;
        }

        .card {
            border: 1px solid #dbe2ea;
            border-radius: 16px;
            background: #fff;
            padding: 20px;
        }

        h1 {
            margin: 0 0 10px;
            font-size: 24px;
            line-height: 1.2;
        }

        p {
            margin: 0 0 10px;
            color: #334155;
        }

        .muted {
            font-size: 13px;
            color: #64748b;
        }

        .ok {
            color: #047857;
            font-weight: 600;
        }

        .warn {
            color: #b45309;
            font-weight: 600;
        }

        .err {
            color: #b91c1c;
            font-weight: 600;
        }

        .actions {
            margin-top: 16px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        button {
            border: 0;
            border-radius: 10px;
            padding: 10px 14px;
            font: inherit;
            font-weight: 600;
            cursor: pointer;
            background: #1d4ed8;
            color: #fff;
        }

        .ghost {
            background: #e2e8f0;
            color: #0f172a;
        }

    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <h1>Connect Chrome Extension</h1>

        @if ($result === 'approved')
            <p class="ok">Extension access approved. Extension should finish sign-in automatically after popup opens.</p>
        @elseif ($result === 'expired')
            <p class="err">Connection request expired. Please restart from the extension popup.</p>
        @elseif ($result === 'consumed')
            <p class="warn">This connection request was already used. Start a new one from extension popup.</p>
        @endif

        @if ($status === 'pending' || $status === 'approved')
            <p>You are signed in as <strong>{{ $userName }}</strong>.</p>
            <p class="muted">Approving will allow your extension to get an API token without typing password in extension.</p>
            @if (!empty($expiresAt))
                <p class="muted">Request expires at: {{ $expiresAt }}</p>
            @endif

            @if ($status === 'pending')
                <form method="post" action="{{ route('extension.connect.approve') }}">
                    @csrf
                    <input type="hidden" name="state" value="{{ $state }}">
                    <input type="hidden" name="ext_id" value="{{ $extensionId }}">
                    <div class="actions">
                        <button type="submit">Approve Extension</button>
                        <button type="button" class="ghost closeWindowBtn">Close</button>
                    </div>
                </form>
            @else
                <div class="actions">
                    @if (!empty($extensionId))
                        <button id="openExtensionBtn" type="button">Continue in extension</button>
                    @endif
                    <button type="button" class="ghost closeWindowBtn">Close</button>
                </div>
                @if (!empty($extensionId))
                    <p id="openExtensionStatus" class="muted">Click "Continue in extension" to open the popup automatically.</p>
                @else
                    <p class="muted">Extension ID was not provided. Open extension popup manually. Sign-in will sync automatically.</p>
                @endif
            @endif
        @elseif ($status === 'expired')
            <p class="err">This connection request has expired. Restart from extension popup.</p>
        @else
            <p class="err">Invalid connection request. Restart from extension popup.</p>
        @endif
    </div>
</div>
<script nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}">
    document.querySelectorAll('.closeWindowBtn').forEach((button) => {
        button.addEventListener('click', () => window.close());
    });

    @if (!empty($extensionId))
        (() => {
            const openButton = document.getElementById('openExtensionBtn');
            const statusEl = document.getElementById('openExtensionStatus');
            const extensionId = @json($extensionId);

            if (!openButton || !statusEl || !extensionId) {
                return;
            }

            const setStatus = (message, kind) => {
                statusEl.textContent = message;
                statusEl.classList.remove('ok', 'err', 'muted');
                statusEl.classList.add(kind || 'muted');
            };

            openButton.addEventListener('click', () => {
                if (!window.chrome || !window.chrome.runtime || typeof window.chrome.runtime.sendMessage !== 'function') {
                    setStatus('Cannot reach extension API in this browser. Open popup manually.', 'err');
                    return;
                }

                setStatus('Opening extension popup...', 'muted');

                try {
                    window.chrome.runtime.sendMessage(
                        extensionId,
                        { type: 'HML_OPEN_POPUP' },
                        (response) => {
                            const lastError = window.chrome.runtime.lastError;
                            if (lastError) {
                                setStatus(lastError.message || 'Could not open extension popup.', 'err');
                                return;
                            }

                            if (!response || response.ok !== true) {
                                const message = response && response.message
                                    ? response.message
                                    : 'Could not open extension popup.';
                                setStatus(message, 'err');
                                return;
                            }

                            setStatus('Popup opened. Sign-in should finish automatically.', 'ok');
                        }
                    );
                } catch (error) {
                    setStatus(error && error.message ? error.message : 'Could not open extension popup.', 'err');
                }
            });
        })();
    @endif
</script>
</body>
</html>
