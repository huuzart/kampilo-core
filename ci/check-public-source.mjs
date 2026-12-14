import { execFileSync } from 'node:child_process';

const allowed = /^(?:\.github\/workflows\/(?:core|runtime)\.yml|\.gitignore|README\.md|package\.json|pnpm-(?:lock|workspace)\.yaml|ci\/(?:build-runtime\.sh|fetch-core-cli\.sh|runtime\.test\.mjs|runtime-expiry\.mjs|check-public-source\.mjs)|tests\/bootstrap\.php|tools\/frontend-tests\/(?:rich-text|public-frontend)\.test\.mjs|apps\/core\/(?:NOTICE|package\.json|tsconfig\.json|vite\.config\.ts|resources\/js\/(?:components\/[^.][\w./-]*\.tsx|hooks\/[\w-]+\.tsx?|lib\/[\w-]+\.ts|pages\/(?:app-launcher|inbox|notification-preferences|workspace)\.tsx|types\/[\w.-]+\.ts|public-ui\.ts)|tests\/Unit\/RichTextDocumentTest\.php)|packages\/core-contracts\/src\/RichText\/RichText(?:Document|Failure|Limits)\.php|packages\/ui\/(?:NOTICE|licenses\/[\w.-]+\.txt|package\.json|tsconfig\.json|vite\.config\.ts|src\/[\w./-]+\.(?:tsx?|svg|css)))$/u;
const sensitive = /-----BEGIN (?:[A-Z]+ )?PRIVATE KEY-----|\b(?:gh[pousr]_[A-Za-z0-9]{36,255}|github_pat_[A-Za-z0-9_]{40,255})\b|\b(?:AKIA|ASIA)[A-Z0-9]{16}\b|\b(?:https?|mysql|postgres(?:ql)?):\/\/[^\s/:"']+:[^\s/@"']+@|[A-Z]:[\\/](?:Users|Documents)[\\/]/u;
const files = execFileSync('git', ['ls-files', '--stage', '-z'], { encoding: 'utf8' }).split('\0').filter(Boolean);

for (const entry of files) {
    const [mode, oid, stage, file] = /^(\d+) ([a-f0-9]{40}) (\d)\t(.+)$/u.exec(entry)?.slice(1) ?? [];
    if (!['100644', '100755'].includes(mode) || stage !== '0' || !allowed.test(file)) {
        throw new Error(`PUBLIC_SOURCE_PATH_REFUSED ${file ?? '(invalid index entry)'}`);
    }
    const bytes = execFileSync('git', ['cat-file', 'blob', oid], { maxBuffer: 2 * 1024 * 1024 });
    if (bytes.includes(0) || sensitive.test(bytes.toString('utf8'))) throw new Error(`PUBLIC_SOURCE_CONTENT_REFUSED ${file}`);
}

console.log(`Public source boundary checked for ${files.length} files.`);
