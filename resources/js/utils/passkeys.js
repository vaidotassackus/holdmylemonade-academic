import {
    preparePublicKeyOptions,
    serializeCredential,
    uint8ArrayToBase64Url,
} from './webauthn'

function toUint8Array(value) {
    if (value instanceof Uint8Array) {
        return value
    }

    if (value instanceof ArrayBuffer) {
        return new Uint8Array(value)
    }

    if (Array.isArray(value)) {
        return new Uint8Array(value)
    }

    if (
        value &&
        typeof value === 'object' &&
        value.type === 'Buffer' &&
        Array.isArray(value.data)
    ) {
        return new Uint8Array(value.data)
    }

    return null
}

function normalizeBinaryValue(value) {
    if (typeof value === 'string') {
        return value
    }

    const bytes = toUint8Array(value)
    if (!bytes) {
        return ''
    }

    return uint8ArrayToBase64Url(bytes)
}

function parseMaybeJson(value) {
    if (typeof value !== 'string') {
        return value
    }

    try {
        return JSON.parse(value)
    } catch {
        return value
    }
}

function getByPath(source, paths) {
    if (!source || typeof source !== 'object') {
        return null
    }

    for (const path of paths) {
        if (!path) continue

        const parts = path.split('.')
        let current = source
        let matched = true

        for (const key of parts) {
            if (!current || typeof current !== 'object' || !(key in current)) {
                matched = false
                break
            }
            current = current[key]
        }

        if (matched && current !== undefined && current !== null) {
            return current
        }
    }

    return null
}

function normalizeTransports(value) {
    if (Array.isArray(value)) {
        return value.filter((item) => typeof item === 'string' && item !== '')
    }

    if (typeof value === 'string' && value !== '') {
        return [value]
    }

    return undefined
}

function normalizeNativeCredentialPayload(mode, payload) {
    const parsedPayload = parseMaybeJson(payload)
    const credential = parseMaybeJson(
        getByPath(parsedPayload, ['credential']) ?? parsedPayload,
    )

    if (!credential || typeof credential !== 'object') {
        throw new Error('Invalid passkey payload from native bridge.')
    }

    const responseSource =
        getByPath(credential, ['response']) && typeof credential.response === 'object'
            ? credential.response
            : credential

    const normalized = {
        id: String(getByPath(credential, ['id', 'credentialId', 'credentialID', 'rawId', 'rawID']) ?? ''),
        rawId: normalizeBinaryValue(
            getByPath(credential, ['rawId', 'rawID', 'id', 'credentialId', 'credentialID']),
        ),
        type: String(getByPath(credential, ['type']) ?? 'public-key'),
        response: {
            clientDataJSON: normalizeBinaryValue(
                getByPath(responseSource, ['clientDataJSON', 'clientDataJson', 'client_data_json']),
            ),
        },
    }

    if (mode === 'register') {
        normalized.response.attestationObject = normalizeBinaryValue(
            getByPath(responseSource, ['attestationObject', 'attestation_object']),
        )
    } else {
        normalized.response.authenticatorData = normalizeBinaryValue(
            getByPath(responseSource, ['authenticatorData', 'authenticator_data']),
        )
        normalized.response.signature = normalizeBinaryValue(
            getByPath(responseSource, ['signature']),
        )
        normalized.response.userHandle = normalizeBinaryValue(
            getByPath(responseSource, ['userHandle', 'user_handle']),
        ) || undefined
    }

    const transports = normalizeTransports(
        getByPath(credential, ['transports', 'response.transports']),
    )
    if (transports && transports.length > 0) {
        normalized.transports = transports
    }

    const requiredFields = mode === 'register'
        ? ['clientDataJSON', 'attestationObject']
        : ['clientDataJSON', 'authenticatorData', 'signature']

    for (const field of requiredFields) {
        const value = normalized.response[field]
        if (typeof value !== 'string' || value === '') {
            throw new Error('Invalid passkey payload from native bridge.')
        }
    }

    if (!normalized.rawId) {
        normalized.rawId = normalized.id
    }

    if (normalized.type !== 'public-key') {
        normalized.type = 'public-key'
    }

    return normalized
}

function getNativeBridgeHandler(mode) {
    if (typeof window === 'undefined') {
        return null
    }

    const pluginCandidates = [
        window?.Capacitor?.Plugins?.HMLPasskeys,
        window?.Capacitor?.Plugins?.HMLPasskey,
        window?.Capacitor?.Plugins?.HMLBridge,
        window?.Capacitor?.Plugins?.Passkeys,
        window?.Capacitor?.Plugins?.Passkey,
        window?.HMLBridge,
    ].filter(Boolean)

    const handlerNames = mode === 'register'
        ? [
            'register',
            'create',
            'createCredential',
            'registerPasskey',
            'passkeyRegister',
            'createPasskey',
        ]
        : [
            'authenticate',
            'get',
            'getAssertion',
            'assert',
            'authenticatePasskey',
            'passkeyAuthenticate',
            'getPasskey',
            'login',
        ]

    for (const plugin of pluginCandidates) {
        for (const name of handlerNames) {
            const handler = plugin?.[name]
            if (typeof handler === 'function') {
                return handler.bind(plugin)
            }
        }
    }

    const globals = mode === 'register'
        ? [
            'HML_PASSKEY_CREATE',
            'HML_PASSKEY_REGISTER',
            'HML_PASSKEY_CREATE_CREDENTIAL',
        ]
        : [
            'HML_PASSKEY_GET',
            'HML_PASSKEY_AUTHENTICATE',
            'HML_PASSKEY_SIGN_IN',
            'HML_PASSKEY_LOGIN',
            'HML_PASSKEY_ASSERT',
        ]

    for (const key of globals) {
        const handler = window?.[key]
        if (typeof handler === 'function') {
            return handler
        }
    }

    return null
}

async function invokeNativeHandler(mode, options) {
    const handler = getNativeBridgeHandler(mode)
    if (!handler) {
        const error = new Error('Native passkey bridge is not available.')
        error.code = 'native_passkey_unavailable'
        throw error
    }

    try {
        const result = await handler({ publicKey: options })
        return normalizeNativeCredentialPayload(mode, result)
    } catch (error) {
        if (error?.code === 'native_passkey_unavailable') {
            throw error
        }

        const message = String(error?.message || '').toLowerCase()
        const shouldRetryWithoutWrapper =
            message.includes('argument')
            || message.includes('parameter')
            || message.includes('publickey')
            || message.includes('options')

        if (!shouldRetryWithoutWrapper) {
            throw error
        }

        // Some wrappers accept the publicKey options directly.
        const result = await handler(options)
        return normalizeNativeCredentialPayload(mode, result)
    }
}

export function isBrowserPasskeySupported() {
    if (typeof window === 'undefined') {
        return false
    }

    if (!window.isSecureContext || typeof window.PublicKeyCredential === 'undefined') {
        return false
    }

    const ua = navigator.userAgent || ''
    const isIosWebView = /iPhone|iPad|iPod/.test(ua) && !/Safari\//.test(ua)
    if (!isIosWebView) {
        return true
    }

    const match = ua.match(/OS (\d+)[._](\d+)(?:[._](\d+))?/)
    if (!match) {
        return false
    }

    const major = Number(match[1] || 0)
    const minor = Number(match[2] || 0)

    if (major > 16) {
        return true
    }

    if (major === 16 && minor >= 4) {
        return true
    }

    return false
}

export function isNativePasskeySupported(mode = 'login') {
    return !!getNativeBridgeHandler(mode === 'register' ? 'register' : 'login')
}

export function isPasskeySupported(mode = 'login') {
    return isBrowserPasskeySupported() || isNativePasskeySupported(mode)
}

export async function createPasskeyCredential(publicKeyOptions = {}) {
    if (isNativePasskeySupported('register')) {
        return invokeNativeHandler('register', publicKeyOptions)
    }

    if (!isBrowserPasskeySupported()) {
        const error = new Error('Passkey is not supported on this device or browser.')
        error.code = 'passkey_not_supported'
        throw error
    }

    const publicKey = preparePublicKeyOptions(publicKeyOptions)
    const credential = await navigator.credentials.create({ publicKey })
    return serializeCredential(credential)
}

export async function getPasskeyAssertion(publicKeyOptions = {}) {
    if (isNativePasskeySupported('login')) {
        return invokeNativeHandler('login', publicKeyOptions)
    }

    if (!isBrowserPasskeySupported()) {
        const error = new Error('Passkey is not supported on this device or browser.')
        error.code = 'passkey_not_supported'
        throw error
    }

    const publicKey = preparePublicKeyOptions(publicKeyOptions)
    const assertion = await navigator.credentials.get({ publicKey })
    return serializeCredential(assertion)
}
