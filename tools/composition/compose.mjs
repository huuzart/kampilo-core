import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { loadCompositionCatalogue, validateCompatibility, requiresAtLeast } from './catalogue.mjs';
import { normalizeRolePresets } from './role-presets.mjs';
import { normalizeContactExtensions, componentRegistry } from './contact-extensions.mjs';

const markerName = '.kampilo-generated.json';
const schema = 'kampilo.composition/1';
const copyPaths = ['src', 'routes', 'database', 'manifest.json', 'openapi.json'];

function fail(code) { throw new Error(code); }
function within(root, candidate) {
    const relative = path.relative(root, candidate);
    return relative !== '' && !relative.startsWith(`..${path.sep}`) && relative !== '..' && !path.isAbsolute(relative);
}
function assertUnlinked(root, candidate) {
    if (candidate !== root && !within(root, candidate)) fail('COMPOSITION_PATH_OUTSIDE_ROOT');
    const relative = path.relative(root, candidate);
    const parts = relative === '' ? [] : relative.split(path.sep);
    let current = root;
    for (const part of ['', ...parts]) {
        if (part) current = path.join(current, part);
        const information = fs.lstatSync(current, { throwIfNoEntry: false });
        if (!information) break;
        if (information.isSymbolicLink()) fail('COMPOSITION_LINK_REFUSED');
    }
}
function jsonFile(file, max = 65536) {
    if (!fs.existsSync(file) || fs.lstatSync(file).isSymbolicLink() || !fs.statSync(file).isFile() || fs.statSync(file).size > max) fail('COMPOSITION_INVALID_JSON_FILE');
    try { return JSON.parse(fs.readFileSync(file, 'utf8')); } catch { fail('COMPOSITION_INVALID_JSON'); }
}
function walk(root, candidate, files = []) {
    assertUnlinked(root, candidate);
    const stat = fs.lstatSync(candidate);
    if (stat.isDirectory()) {
        for (const name of fs.readdirSync(candidate).sort()) walk(root, path.join(candidate, name), files);
    } else if (stat.isFile()) {
        if (files.length >= 500 || stat.nlink !== 1 || stat.size > 2 * 1024 * 1024) fail('COMPOSITION_SIZE_LIMIT');
        files.push(candidate);
    } else fail('COMPOSITION_SPECIAL_FILE_REFUSED');
    return files;
}
function validateGenerated(root, target, kind) {
    assertUnlinked(root, target);
    if (!fs.existsSync(target)) return;
    if (!fs.statSync(target).isDirectory()) fail('COMPOSITION_TARGET_NOT_DIRECTORY');
    const marker = jsonFile(path.join(target, markerName));
    if (marker.schema !== schema || marker.target !== kind || !Array.isArray(marker.files) || marker.files.some((file) => typeof file !== 'string')) fail('COMPOSITION_UNOWNED_TARGET');
    const names = walk(root, target).map((file) => path.relative(target, file).replaceAll(path.sep, '/')).filter((file) => file !== markerName).sort();
    if (JSON.stringify(names) !== JSON.stringify([...marker.files].sort())) fail('COMPOSITION_UNEXPECTED_GENERATED_FILES');
}
function writeMarker(root, target, kind) {
    const files = walk(root, target).map((file) => path.relative(target, file).replaceAll(path.sep, '/')).sort();
    fs.writeFileSync(path.join(target, markerName), `${JSON.stringify({ schema, target: kind, files }, null, 2)}\n`);
}
function validateManifest(value, approved) {
    for (const field of ['permissions','operations']) {
        const items=value?.[field];
        if (!Array.isArray(items) || items.length>200 || items.some(item=>typeof item!=='string' || item.length>150 || !/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)+$/.test(item)) || new Set(items).size!==items.length) fail('COMPOSITION_INVALID_REGISTRATIONS');
    }
    if (value?.manifest_schema !== 'kampilo.app/1' || value.id !== approved.id || value.name !== approved.name || value.source !== 'src' || value.pages !== 'resources/js/pages'
        || !/^Kampilo\\[A-Z][A-Za-z0-9]*\\$/.test(value.namespace) || ['Kampilo\\Contracts\\','Kampilo\\Core\\','Kampilo\\Control\\'].includes(value.namespace)
        || value.provider !== value.namespace+value.namespace.split('\\')[1]+'ServiceProvider'
        || !/^\d+\.\d+\.\d+$/.test(value.version) || value.openapi !== 'openapi.json'
        || value.code_installation_scope !== 'instance' || value.activation_scope !== 'organisation'
        || !value.navigation || value.navigation.path !== '/organisations/{organisation}/'+approved.directory
        || typeof value.navigation.title!=='string' || typeof value.navigation.permission!=='string' || typeof value.navigation.icon!=='string'
        || (Object.hasOwn(value.navigation,'directAccess') && (value.navigation.directAccess!==true || !value.permissions.includes(value.navigation.permission)))) fail('COMPOSITION_INVALID_MANIFEST');
    return normalizeRolePresets(value.id, value.role_presets, value.permissions);
}

export function compose(rootDirectory, appset, {referenceFixture = false} = {}) {
    if(typeof appset!=='string' || !/^(?:core|[a-z][a-z0-9-]*(?:,[a-z][a-z0-9-]*)*)$/.test(appset)) fail('COMPOSITION_UNKNOWN_APPSET');
    const root = path.resolve(rootDirectory);
    if (!fs.existsSync(root) || fs.lstatSync(root).isSymbolicLink()) fail('COMPOSITION_INVALID_REPOSITORY');
    if (jsonFile(path.join(root, 'package.json')).name !== 'kampilo-core') fail('COMPOSITION_INVALID_REPOSITORY');
    const core = path.join(root, 'apps', 'core');
    const packages = path.join(core, 'packages');
    const pages = path.join(core, 'resources', 'js', 'composition-pages');
    assertUnlinked(root, core);
    if (!fs.existsSync(path.join(core, 'resources', 'js', 'public-ui.ts')) || !fs.existsSync(path.join(core, 'public', 'index.php'))) fail('COMPOSITION_INVALID_CORE');
    if (!within(core, packages) || !within(core, pages)) fail('COMPOSITION_TARGET_OUTSIDE_CORE');
    validateGenerated(root, packages, 'packages');
    validateGenerated(root, pages, 'pages');

    const catalogue = loadCompositionCatalogue(root, referenceFixture);
    const selected = appset === 'core' ? [] : appset.split(',');
    if(selected.length>20 || new Set(selected).size!==selected.length || selected.some(name=>!catalogue.some(app=>app.directory===name))) fail('COMPOSITION_UNKNOWN_APPSET');
    const bundles=[];
    for(const name of selected) {
        const approved=catalogue.find(app=>app.directory===name);
        const source=path.join(root,'packages',name);
        assertUnlinked(root,source);
        const manifest=jsonFile(path.join(source,'manifest.json'));
        const rolePresets=validateManifest(manifest,approved);
        const contactExtensions=normalizeContactExtensions(manifest.id,manifest.contact_extensions,manifest.permissions);
        if(manifest.contact_extensions!==undefined && (!requiresAtLeast(manifest.requires?.core,'2.0.0-alpha.49') || !requiresAtLeast(manifest.requires?.contracts,'1.9.0'))) fail('COMPOSITION_CONTACT_EXTENSION_PLATFORM_MINIMUM');
        const sourceFiles=[];
        for(const entry of copyPaths) {
            const input=path.join(source,entry);
            if(!fs.existsSync(input)) fail('COMPOSITION_INCOMPLETE_PACKAGE');
            sourceFiles.push(...walk(root,input));
        }
        const frontendFiles=walk(root,path.join(source,'resources/js/pages'));
        if(!frontendFiles.some(file=>path.basename(file)==='index.tsx')) fail('COMPOSITION_INCOMPLETE_FRONTEND');
        if(sourceFiles.some(file=>!/\.(?:php|json)$/.test(file)) || frontendFiles.some(file=>!/\.(?:ts|tsx)$/.test(file))) fail('COMPOSITION_UNEXPECTED_SOURCE_FILE');
        if(contactExtensions.some(extension=>!frontendFiles.includes(path.join(source,'resources/js/pages',extension.component+'.tsx')))) fail('COMPOSITION_CONTACT_EXTENSION_COMPONENT_MISSING');
        if([...sourceFiles,...frontendFiles].reduce((sum,file)=>sum+fs.statSync(file).size,0)>10*1024*1024) fail('COMPOSITION_SIZE_LIMIT');
        bundles.push({name,source,manifest,rolePresets,contactExtensions,sourceFiles,frontendFiles});
    }
    validateCompatibility(bundles.map(b=>b.manifest),jsonFile(path.join(core,'version.json')).version,jsonFile(path.join(root,'packages/core-contracts/composer.json')).version);
    const permissions=bundles.flatMap(b=>b.manifest.permissions??[]);
    const operations=bundles.flatMap(b=>b.manifest.operations??[]);
    if(new Set(permissions).size!==permissions.length || new Set(operations).size!==operations.length) fail('COMPOSITION_REGISTRATION_CONFLICT');
    const presetIds=bundles.flatMap(bundle=>bundle.rolePresets.map(preset=>preset.id));
    if(new Set(presetIds).size!==presetIds.length) fail('COMPOSITION_ROLE_PRESET_IDENTIFIER_CONFLICT');
    const namespaces=bundles.map(b=>b.manifest.namespace);
    if(new Set(namespaces).size!==namespaces.length) fail('COMPOSITION_NAMESPACE_CONFLICT');
    // Only the two exact, checked, marked generated directories may be removed.
    for (const target of [packages, pages]) {
        assertUnlinked(root, target);
        if (!within(core, target)) fail('COMPOSITION_TARGET_OUTSIDE_CORE');
        if (fs.existsSync(target)) fs.rmSync(target, { recursive: true });
    }
    if (appset === 'core') return { appset, files: 0 };
    const installed=[];
    let files=0;
    for(const {name,source,manifest,rolePresets,contactExtensions,sourceFiles,frontendFiles} of bundles) {
        fs.mkdirSync(path.join(packages,name),{recursive:true}); fs.mkdirSync(path.join(pages,name),{recursive:true});
        for(const file of sourceFiles) { const destination=path.join(packages,name,path.relative(source,file)); fs.mkdirSync(path.dirname(destination),{recursive:true}); fs.copyFileSync(file,destination); }
        const frontend=path.join(source,'resources/js/pages');
        for(const file of frontendFiles) { const destination=path.join(pages,name,path.relative(frontend,file)); fs.mkdirSync(path.dirname(destination),{recursive:true}); fs.copyFileSync(file,destination); }
        installed.push({id:manifest.id,name:manifest.name,version:manifest.version,namespace:manifest.namespace,provider:manifest.provider,directory:name,navigation:manifest.navigation,dependencies:manifest.dependencies??{},...(manifest.role_presets!==undefined?{role_presets:rolePresets}:{}),...(manifest.contact_extensions!==undefined?{contact_extensions:contactExtensions}:{})});
        files+=sourceFiles.length+frontendFiles.length;
    }
    if(bundles.some(bundle=>bundle.contactExtensions.length>0)) {
        fs.writeFileSync(path.join(pages,'contact-extensions.ts'),componentRegistry(bundles));
        files++;
    }
    fs.writeFileSync(path.join(packages,'installed.json'),JSON.stringify(installed,null,2)+'\n');
    writeMarker(root, packages, 'packages'); writeMarker(root, pages, 'pages');
    return { appset, files };

}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const args = process.argv.slice(2);
    try {
        if ((args.length !== 2 && !(args.length === 3 && args[2] === '--reference-fixture')) || args[0] !== '--appset') fail('COMPOSITION_USAGE');
        const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
        process.stdout.write(`${JSON.stringify(compose(root, args[1], {referenceFixture:args[2] === '--reference-fixture'}))}\n`);
    } catch (error) {
        process.stderr.write(`${error instanceof Error && /^COMPOSITION_[A-Z_]+$/.test(error.message) ? error.message : 'COMPOSITION_FAILED'}\n`);
        process.exitCode = 1;
    }
}
