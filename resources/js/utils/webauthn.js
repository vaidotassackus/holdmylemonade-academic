function ensureUint8Array(value) {
    if (value instanceof Uint8Array) {
        return value
    }
    if (value instanceof ArrayBuffer) {
        return new Uint8Array(value)
    }
    return new Uint8Array([])
}

export function base64UrlToUint8Array(value) {
    if (typeof value !== 'string' || value.length === 0) {
        return new Uint8Array([])
    }

    const base64 = value.replace(/-/g, '+').replace(/_/g, '/')
    const padded = base64 + '='.repeat((4 - (base64.length % 4)) % 4)
    const binary = atob(padded)
    const bytes = new Uint8Array(binary.length)
    for (let i = 0; i < binary.length; i += 1) {
        bytes[i] = binary.charCodeAt(i)
    }
    return bytes
}

export function uint8ArrayToBase64Url(value) {
    const bytes = ensureUint8Array(value)
    let binary = ''
    for (let i = 0; i < bytes.length; i += 1) {
        binary += String.fromCharCode(bytes[i])
    }

    return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/g, '')
}

export function preparePublicKeyOptions(options) {
    const publicKey = { ...(options || {}) }

    if (publicKey.challenge) {
        publicKey.challenge = base64UrlToUint8Array(publicKey.challenge)
    }

    if (publicKey.user?.id) {
        publicKey.user = {
            ...publicKey.user,
            id: base64UrlToUint8Array(publicKey.user.id),
        }
    }

    if (Array.isArray(publicKey.excludeCredentials)) {
        publicKey.excludeCredentials = publicKey.excludeCredentials.map((item) => ({
            ...item,
            id: base64UrlToUint8Array(item.id),
        }))
    }

    if (Array.isArray(publicKey.allowCredentials)) {
        publicKey.allowCredentials = publicKey.allowCredentials.map((item) => ({
            ...item,
            id: base64UrlToUint8Array(item.id),
        }))
    }

    return publicKey
}

export function serializeCredential(credential) {
    if (!credential) {
        return null
    }

    const serialized = {
        id: credential.id,
        rawId: uint8ArrayToBase64Url(credential.rawId),
        type: credential.type,
        response: {
            clientDataJSON: uint8ArrayToBase64Url(credential.response?.clientDataJSON),
        },
    }

    if (credential.response?.attestationObject) {
        serialized.response.attestationObject = uint8ArrayToBase64Url(
            credential.response.attestationObject,
        )
    }

    if (credential.response?.authenticatorData) {
        serialized.response.authenticatorData = uint8ArrayToBase64Url(
            credential.response.authenticatorData,
        )
    }

    if (credential.response?.signature) {
        serialized.response.signature = uint8ArrayToBase64Url(credential.response.signature)
    }

    if (credential.response?.userHandle) {
        serialized.response.userHandle = uint8ArrayToBase64Url(credential.response.userHandle)
    }

    if (typeof credential.response?.getTransports === 'function') {
        serialized.transports = credential.response.getTransports()
    }

    return serialized
}

