import { describe, test } from 'node:test'
import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { mkdtemp, rm } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join, dirname } from 'node:path'
import { fileURLToPath } from 'node:url'

const docsDir = dirname(dirname(fileURLToPath(import.meta.url)))
const buildDeadline = 120_000

function run(command, args, cwd, deadline) {
  return new Promise((resolve, reject) => {
    const child = spawn(command, args, { cwd, env: { ...process.env, CI: 'true', NO_COLOR: '1' } })
    let output = ''
    child.stdout.on('data', (chunk) => { output += chunk })
    child.stderr.on('data', (chunk) => { output += chunk })
    const timer = setTimeout(() => {
      child.kill('SIGKILL')
      reject(new Error(`vitepress build did not finish within ${deadline} ms\n${output}`))
    }, deadline)
    child.on('error', (error) => { clearTimeout(timer); reject(error) })
    child.on('close', (code) => { clearTimeout(timer); resolve({ code, output }) })
  })
}

describe('documentation', () => {
  test('DOC_04', { timeout: buildDeadline + 30_000 }, async () => {
    const outDir = await mkdtemp(join(tmpdir(), 'vereinshafen-docs-'))
    try {
      const vitepress = join(docsDir, 'node_modules', 'vitepress', 'bin', 'vitepress.js')
      const { code, output } = await run(process.execPath, [vitepress, 'build', '--outDir', outDir], docsDir, buildDeadline)

      assert.equal(code, 0, `vitepress build failed:\n${output}`)
      const warnings = output.split('\n').filter((line) => /\bwarn(ing)?s?\b|\(!\)/i.test(line))
      assert.deepEqual(warnings, [], `vitepress build printed warnings:\n${output}`)
    } finally {
      await rm(outDir, { recursive: true, force: true })
    }
  })
})
