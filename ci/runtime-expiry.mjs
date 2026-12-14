import { readFile } from 'node:fs/promises';

const fetchScript = await readFile(new URL('fetch-core-cli.sh', import.meta.url), 'utf8');
const id = /^artifact_id=(\d+)$/mu.exec(fetchScript)?.[1];
const sha = /^archive_sha256=([a-f0-9]{64})$/mu.exec(fetchScript)?.[1];
const provenance = /Built by huuzart\/kampilo-core at ([a-f0-9]{40}) \(run (\d+)\)\./u.exec(fetchScript);
if (!id || !sha || !provenance) throw new Error('CORE_CLI_PIN_INVALID');

const repository = 'https://api.github.com/repos/huuzart/kampilo-core';
const headers = { Accept: 'application/vnd.github+json' };
if (process.env.GH_TOKEN) headers.Authorization = `Bearer ${process.env.GH_TOKEN}`;
async function get(path) {
    const response = await fetch(repository + path, { headers, redirect: 'error', signal: AbortSignal.timeout(20000) });
    if (!response.ok) throw new Error(`CORE_RUNTIME_METADATA_HTTP_${response.status}`);
    return response.json();
}

const [artifact, run] = await Promise.all([get(`/actions/artifacts/${id}`), get(`/actions/runs/${provenance[2]}`)]);
const artifactRun = artifact.workflow_run;
if (String(artifact.id) !== id || artifact.name !== 'core-cli-8.4.28-ubuntu-24.04-x64' || artifact.digest !== `sha256:${sha}`
    || artifactRun?.head_sha !== provenance[1] || String(artifactRun?.id) !== provenance[2]
    || String(run.id) !== provenance[2] || run.head_sha !== provenance[1] || run.head_branch !== 'main'
    || run.path !== '.github/workflows/runtime.yml' || run.status !== 'completed' || run.conclusion !== 'success') {
    throw new Error('CORE_CLI_METADATA_MISMATCH');
}

const expires = Date.parse(artifact.expires_at);
if (!Number.isFinite(expires)) throw new Error('CORE_CLI_EXPIRY_INVALID');
const remaining = Math.ceil((expires - Date.now()) / 86400000);
console.log(`Pinned Core CLI artifact ${id} expires ${new Date(expires).toISOString()}.`);
if (artifact.expired || expires <= Date.now() || remaining <= 14) {
    const message = 'Renew the pinned Core runtime artifact within the 14-day renewal window.';
    if (process.argv.includes('--require-fresh')) throw new Error(message);
    console.log(`::warning::${message}`);
}
