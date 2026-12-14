import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, readFile, writeFile, mkdir, rm } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import os from 'node:os';
import path from 'node:path';

test('CLI download distinguishes unavailable artifacts from tampered bytes', { skip: process.platform !== 'linux' }, async () => {
    const root = await mkdtemp(path.join(os.tmpdir(), 'core-cli-check-'));
    const script = path.join(import.meta.dirname, 'fetch-core-cli.sh');
    try {
        await writeFile(path.join(root, 'gh'), '#!/bin/sh\nif [ "$MODE" = offline ]; then exit 1; fi\necho altered\n', { mode: 0o700 });
        for (const [mode, expected] of [['offline', 75], ['tampered', 1]]) {
            const runtime = path.join(root, mode);
            await mkdir(runtime);
            const result = spawnSync('bash', [script, runtime], {
                encoding: 'utf8',
                env: { PATH: root + path.delimiter + process.env.PATH, MODE: mode },
            });
            assert.equal(result.status, expected, result.stderr);
            if (mode === 'tampered') assert.match(result.stderr, /CORE_CLI_DIGEST_MISMATCH/);
            await assert.rejects(readFile(path.join(runtime, 'bin/php')), { code: 'ENOENT' });
        }
    } finally {
        await rm(root, { recursive: true, force: true });
    }
});
