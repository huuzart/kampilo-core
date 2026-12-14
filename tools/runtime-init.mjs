import { lstat, mkdir, readFile } from 'node:fs/promises';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

export async function initRuntime(directory) {
  const root = path.resolve(directory);
  const rootInformation = await lstat(root);
  if (!rootInformation.isDirectory() || rootInformation.isSymbolicLink()) throw new Error('UNSAFE_RUNTIME_ROOT');
  const composer = JSON.parse(await readFile(path.join(root, 'composer.json'), 'utf8'));
  if (composer.name !== 'kampilo/core') throw new Error('NOT_KAMPILO_APPLICATION');
  for (const relative of ['bootstrap/cache', 'storage/app/private', 'storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs']) {
    let current = root;
    for (const segment of relative.split('/')) {
      current = path.join(current, segment);
      const before = await lstat(current).catch((error) => { if (error.code !== 'ENOENT') throw error; return null; });
      if (before && (!before.isDirectory() || before.isSymbolicLink())) throw new Error('UNSAFE_RUNTIME_DIRECTORY');
      if (!before) await mkdir(current, { mode: 0o750 });
    }
  }
  return composer.name;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  try {
    if (process.argv.length !== 3) throw new Error('USAGE');
    console.log(JSON.stringify({ status: 'RUNTIME_DIRECTORIES_READY', application: await initRuntime(process.argv[2]) }));
  } catch {
    console.error(JSON.stringify({ status: 'FAIL', category: 'RUNTIME_INIT_FAILED' }));
    process.exitCode = 1;
  }
}
