# Android Passkey Bridge (Capacitor): Implementation Skeleton

This skeleton matches the JS bridge expected by:
- `~/Projects/holdmylemonade/resources/js/utils/passkeys.js`

The web app auto-detects these plugin methods:
- `window.Capacitor.Plugins.HMLPasskeys.authenticate(...)`
- `window.Capacitor.Plugins.HMLPasskeys.register(...)`

## 1) Gradle dependencies

Add to your Android app module dependencies:

```gradle
implementation "androidx.credentials:credentials:1.3.0"
implementation "androidx.credentials:credentials-play-services-auth:1.3.0"
implementation "org.jetbrains.kotlinx:kotlinx-coroutines-android:1.8.1"
```

## 2) Capacitor plugin (Kotlin)

Create plugin class (example):
`android/app/src/main/java/com/holdmylemonade/app/HMLPasskeysPlugin.kt`

```kotlin
package com.holdmylemonade.app

import androidx.credentials.CreateCredentialRequest
import androidx.credentials.CreateCredentialResponse
import androidx.credentials.CreatePublicKeyCredentialRequest
import androidx.credentials.CreatePublicKeyCredentialResponse
import androidx.credentials.CredentialManager
import androidx.credentials.GetCredentialRequest
import androidx.credentials.GetCredentialResponse
import androidx.credentials.GetPublicKeyCredentialOption
import androidx.credentials.PublicKeyCredential
import androidx.credentials.exceptions.CreateCredentialCancellationException
import androidx.credentials.exceptions.GetCredentialCancellationException
import com.getcapacitor.JSObject
import com.getcapacitor.Plugin
import com.getcapacitor.PluginCall
import com.getcapacitor.PluginMethod
import com.getcapacitor.annotation.CapacitorPlugin
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch

@CapacitorPlugin(name = "HMLPasskeys")
class HMLPasskeysPlugin : Plugin() {
    private val mainScope = CoroutineScope(Dispatchers.Main)

    @PluginMethod
    fun authenticate(call: PluginCall) {
        val activity = activity
        if (activity == null) {
            call.reject("Activity is not available.", "passkey_no_activity")
            return
        }

        val publicKeyJson = extractPublicKeyJson(call) ?: return
        val credentialManager = CredentialManager.create(context)

        val option = GetPublicKeyCredentialOption(publicKeyJson)
        val request = GetCredentialRequest(listOf(option))

        mainScope.launch {
            try {
                val result: GetCredentialResponse =
                    credentialManager.getCredential(activity, request)
                val credential = result.credential as? PublicKeyCredential
                if (credential == null) {
                    call.reject("Unexpected credential type.", "passkey_invalid_type")
                    return@launch
                }

                val payload = JSObject()
                payload.put("credential", JSObject(credential.authenticationResponseJson))
                call.resolve(payload)
            } catch (e: GetCredentialCancellationException) {
                call.reject("NotAllowedError: cancelled", "NotAllowedError", e)
            } catch (e: Throwable) {
                call.reject(e.message ?: "Passkey authentication failed.", "passkey_auth_error", e)
            }
        }
    }

    @PluginMethod
    fun register(call: PluginCall) {
        val activity = activity
        if (activity == null) {
            call.reject("Activity is not available.", "passkey_no_activity")
            return
        }

        val publicKeyJson = extractPublicKeyJson(call) ?: return
        val credentialManager = CredentialManager.create(context)

        val request: CreateCredentialRequest =
            CreatePublicKeyCredentialRequest(publicKeyJson)

        mainScope.launch {
            try {
                val result: CreateCredentialResponse =
                    credentialManager.createCredential(activity, request)
                val credential = result as? CreatePublicKeyCredentialResponse
                if (credential == null) {
                    call.reject("Unexpected credential type.", "passkey_invalid_type")
                    return@launch
                }

                val payload = JSObject()
                payload.put("credential", JSObject(credential.registrationResponseJson))
                call.resolve(payload)
            } catch (e: CreateCredentialCancellationException) {
                call.reject("NotAllowedError: cancelled", "NotAllowedError", e)
            } catch (e: Throwable) {
                call.reject(e.message ?: "Passkey registration failed.", "passkey_register_error", e)
            }
        }
    }

    private fun extractPublicKeyJson(call: PluginCall): String? {
        val wrapped = call.getObject("publicKey")
        val source = wrapped ?: call.data
        if (source == null || source.length() == 0) {
            call.reject("Missing publicKey options.", "passkey_missing_publickey")
            return null
        }

        return source.toString()
    }
}
```

## 3) Register plugin in MainActivity

If not auto-registered, add:

```kotlin
registerPlugin(HMLPasskeysPlugin::class.java)
```

## 4) Backend/Domain requirements for Android passkeys

1. `assetlinks.json` must include:
   - `delegate_permission/common.handle_all_urls`
   - `delegate_permission/common.get_login_creds`
2. Your server passkey origin allowlist must include Android origin:
   - `android:apk-key-hash:<BASE64URL_SHA256_CERT_HASH>`
3. Keep web origin too:
   - `https://holdmylemonade.com`

Example `.env`:

```env
PASSKEY_ALLOWED_ORIGINS="https://holdmylemonade.com,android:apk-key-hash:YOUR_BASE64URL_CERT_HASH"
```

## 5) Compute Android origin hash (base64url)

Use the signing cert used by distributed build (Play signing cert for Play builds):

```bash
keytool -exportcert -alias YOUR_ALIAS -keystore YOUR_KEYSTORE \
| openssl sha256 -binary \
| openssl base64 \
| tr '+/' '-_' \
| tr -d '='
```

Result value is used after `android:apk-key-hash:`.
