# Hold My Lemonade Chrome Extension (MVP)

This extension gives quick access to:
- Login via website session (Google / Passkey / Magiclink capable)
- Pending goals list
- Approve pending goals (parent)
- Create a new goal (parent)

## Install locally

1. Open `chrome://extensions`
2. Enable **Developer mode**
3. Click **Load unpacked**
4. Select this folder: `chrome-extension/`

## First login

1. Open extension popup
2. Click **Login via website**
3. Approve access in opened web tab
4. Optional: click **Continue in extension** on the web page to open popup automatically
5. Popup should finish sign-in automatically

## API endpoints used

- `POST /api/v1/auth/logout`
- `POST /api/v1/extension/connect/init`
- `GET /api/v1/extension/connect/poll`
- `GET /api/v1/extension/family`
- `GET /api/v1/extension/metrics`
- `GET /api/v1/extension/goals`
- `POST /api/v1/extension/goals`
- `POST /api/v1/extension/goals/{goal}/approve`

## Notes

- Auth token is stored in Chrome local extension storage.
- This is an MVP; publish-hardening (scoped host permissions, stricter UX states, tests, icons) should be done before Chrome Web Store submission.
