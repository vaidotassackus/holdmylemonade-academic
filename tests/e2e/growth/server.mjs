import { spawn, spawnSync } from 'node:child_process'
import { existsSync, mkdirSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'
import { adminRoot, environment, helper, php, runtime, webRoot } from './environment.mjs'

const app = process.argv[2]
if (!['web', 'admin'].includes(app)) throw new Error('Expected web or admin.')
const cwd = app === 'web' ? webRoot : adminRoot
const env = environment(app)
if (!existsSync(join(cwd, 'vendor/autoload.php'))) throw new Error(`Install Composer dependencies in ${cwd} first.`)
mkdirSync(join(runtime, `${app}-sessions`), { recursive: true })
mkdirSync(join(runtime, `${app}-views`), { recursive: true })

const build = spawnSync('npm', ['run', 'build'], { cwd, env, stdio: 'inherit' })
if (build.status !== 0) process.exit(build.status || 1)
if (app === 'web') {
    writeFileSync(join(runtime, 'database.sqlite'), '')
    const setup = spawnSync(php, [helper, 'reset'], { cwd, env, stdio: 'inherit' })
    if (setup.status !== 0) process.exit(setup.status || 1)
    writeFileSync(join(runtime, 'ready'), '')
} else {
    const deadline = Date.now() + 90_000
    while (!existsSync(join(runtime, 'ready'))) {
        if (Date.now() > deadline) throw new Error('Web QA database was not prepared.')
        await new Promise(resolve => setTimeout(resolve, 200))
    }
}

const port = app === 'web' ? 8022 : 8023
const server = spawn(php, ['-d', 'error_reporting=8191', '-S', `127.0.0.1:${port}`, '-t', 'public', join(webRoot, 'tests/e2e/growth/router.php')], { cwd, env, stdio: 'inherit' })
for (const signal of ['SIGTERM', 'SIGINT']) process.on(signal, () => server.kill(signal))
server.on('exit', code => process.exit(code || 0))
