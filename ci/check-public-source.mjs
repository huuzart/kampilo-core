import { execFileSync } from 'node:child_process';

const allowed = new Set(JSON.parse(execFileSync('git', ['show', ':ci/paths.json'], { encoding: 'utf8' })));
const icons = new Map([
    ['apps/core/public/pwa/icon-192.png', 'ca96e5700141f71116ed16618c8aff4cce5beb89'],
    ['apps/core/public/pwa/icon-512.png', '05458baa2a0e8187751007e4e23f65dfe6733b9f'],
]);
const restricted = /(?:\bID\d{5,}_|(?:dev|test|control)\.kampilo\.be|(?:^|\/)\.env(?:\.|$)|apps\/control\b|KAMPILO_CONTROL_\w*PRIVATE|^private\/|\bid_rsa\b|\.pfx\b|\.pem\b|\.key$)/imu;
const sensitive = /\bBearer\s+[A-Za-z0-9_=-]{24,}|-----BEGIN (?:[A-Z]+ )?PRIVATE KEY-----|\b(?:gh[pousr]_[A-Za-z0-9]{36,255}|github_pat_[A-Za-z0-9_]{40,255})\b|\b(?:AKIA|ASIA)[A-Z0-9]{16}\b|\b(?:https?|mysql|postgres(?:ql)?):\/\/[^\s/:"']+:[^\s/@"']+@|[A-Z]:[\\/](?:Users|Documents)[\\/]/u;
const files = execFileSync('git', ['ls-files', '--stage', '-z'], { encoding: 'utf8' }).split('\0').filter(Boolean);

for (const entry of files) {
    const [mode, oid, stage, file] = /^(\d+) ([a-f0-9]{40}) (\d)\t(.+)$/u.exec(entry)?.slice(1) ?? [];
    if (!['100644', '100755'].includes(mode) || stage !== '0' || !allowed.delete(file) || restricted.test(file)) {
        throw new Error(`PUBLIC_SOURCE_PATH_REFUSED ${file ?? '(invalid index entry)'}`);
    }
    if (icons.get(file) === oid) continue;
    const bytes = execFileSync('git', ['cat-file', 'blob', oid], { maxBuffer: 2 * 1024 * 1024 });
    if (bytes.includes(0) || sensitive.test(bytes.toString('utf8')) ||
        (file !== process.argv[1].split('/').slice(-2).join('/') && restricted.test(file === '.gitignore' ? bytes.toString('utf8').replace(/^(?:\.env(?:\.\*)?|\*\.(?:pem|key))$/gmu, '') : bytes.toString('utf8')))) throw new Error(`PUBLIC_SOURCE_CONTENT_REFUSED ${file}`);
}

if (allowed.size) throw new Error('Review removed files in ci/paths.json');
console.log(`Public source boundary checked for ${files.length} files.`);
