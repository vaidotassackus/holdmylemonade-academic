import { realpathSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { basename, dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

export const webRoot = resolve(dirname(fileURLToPath(import.meta.url)), '../../..')
export const adminRoot = resolve(process.env.HML_GROWTH_ADMIN_ROOT || join(webRoot, '../hold-my-lemonade-admin'))
export const runtime = realpathSync(process.env.HML_GROWTH_QA_DIR)
if (dirname(runtime) !== realpathSync(tmpdir()) || !basename(runtime).startsWith('hml-growth-qa-')) {
    throw new Error('Growth QA requires its own temporary directory.')
}
export const php = process.env.HML_GROWTH_PHP || 'php'
export const adminURL = 'http://127.0.0.1:8023'
export const helper = join(webRoot, 'tests/e2e/growth/helper.php')

export function environment(app) {
    return {
        ...process.env,
        HML_GROWTH_APP: app,
        HML_GROWTH_QA_DIR: runtime,
        APP_ENV: 'testing', APP_DEBUG: 'false', APP_NAME: 'Hold My Lemonade',
        APP_KEY: `base64:${Buffer.alloc(32, 71).toString('base64')}`,
        APP_URL: app === 'web' ? 'http://127.0.0.1:8022' : adminURL,
        APP_CONFIG_CACHE: join(runtime, `${app}-config.php`),
        APP_ROUTES_CACHE: join(runtime, `${app}-routes.php`),
        DB_CONNECTION: 'sqlite', DB_DATABASE: join(runtime, 'database.sqlite'), DB_URL: '',
        CACHE_STORE: 'array', QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'array',
        SESSION_DRIVER: 'file', SESSION_COOKIE: `growth_qa_${app}`, SESSION_SECURE_COOKIE: 'false',
        SESSION_DOMAIN: 'null', SESSION_LIFETIME: '43200',
        LOG_CHANNEL: 'stderr', BCRYPT_ROUNDS: '4',
        GROWTH_OWNER_FAMILY_IDS: '', GROWTH_TEST_FAMILY_IDS: '', ADMIN_TIMEZONE: 'Europe/Vilnius',
        FIREBASE_CREDENTIALS: '', META_CAPI_ENABLED: 'false', META_PIXEL_ENABLED: 'false',
    }
}
