# Native iOS Passkey Bridge Contract

This web app now supports passkeys in native wrappers through a JS bridge.

## Supported bridge entrypoints

The frontend will auto-detect any of these:

### Login (assertion)
- `window.HML_PASSKEY_GET(options)`
- `window.HML_PASSKEY_AUTHENTICATE(options)`
- `window.Capacitor.Plugins.HMLPasskeys.authenticate(options)`
- `window.Capacitor.Plugins.HMLPasskey.authenticate(options)`

### Registration (attestation)
- `window.HML_PASSKEY_CREATE(options)`
- `window.HML_PASSKEY_REGISTER(options)`
- `window.Capacitor.Plugins.HMLPasskeys.register(options)`
- `window.Capacitor.Plugins.HMLPasskey.register(options)`

## Input payload

Bridge function receives either:
- `{ publicKey: <PublicKeyCredentialRequestOptions|PublicKeyCredentialCreationOptions> }`
- or directly `<PublicKeyCredentialRequestOptions|PublicKeyCredentialCreationOptions>`

Both are supported by the frontend fallback logic.

## Return payload format

Bridge should return a JSON object (or JSON string) compatible with WebAuthn:

### Login
```json
{
  "id": "base64url-id",
  "rawId": "base64url-raw-id",
  "type": "public-key",
  "response": {
    "clientDataJSON": "base64url",
    "authenticatorData": "base64url",
    "signature": "base64url",
    "userHandle": "base64url-optional"
  }
}
```

### Registration
```json
{
  "id": "base64url-id",
  "rawId": "base64url-raw-id",
  "type": "public-key",
  "response": {
    "clientDataJSON": "base64url",
    "attestationObject": "base64url"
  },
  "transports": ["internal", "hybrid"]
}
```

## Error behavior

- User cancellation should throw a `NotAllowedError`-style error.
- If bridge is missing, frontend falls back to browser passkeys (if supported) or shows the Safari fallback message.
