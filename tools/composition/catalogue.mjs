import fs from 'node:fs';
import path from 'node:path';
const fail = code => { throw new Error(code); };
const exact = (v,keys) => v && typeof v==='object' && !Array.isArray(v) && Object.keys(v).sort().join('|')===[...keys].sort().join('|');
export function loadCatalogue(root) {
    return readCatalogue(root, 'catalogue.json');
}

// Development compositions can exercise packages before a distribution or
// licence publisher approves them. Release readers use loadCatalogue only.
export function loadReferenceFixtureCatalogue(root) {
    return [...loadCatalogue(root), ...readCatalogue(root, 'reference-fixture.json')];
}

export function loadCompositionCatalogue(root, referenceFixture = false) {
    const released = referenceFixture ? loadReferenceFixtureCatalogue(root) : loadCatalogue(root);
    const development = fs.lstatSync(path.join(root, 'packages/app-catalogue/development.json'), { throwIfNoEntry: false })
        ? readCatalogue(root, 'development.json') : [];
    const combined = [...released, ...development];
    if (combined.length > 50 || new Set(combined.map(app => app.id)).size !== combined.length || new Set(combined.map(app => app.directory)).size !== combined.length) fail('COMPOSITION_INVALID_CATALOGUE');
    return combined;
}

function readCatalogue(root, filename) {
    const file=path.join(root,'packages/app-catalogue',filename);
    for(let current=file; current!==root; current=path.dirname(current)) {
        if(current===path.dirname(current)) fail('COMPOSITION_PATH_OUTSIDE_ROOT');
        if(fs.lstatSync(current).isSymbolicLink()) fail('COMPOSITION_LINK_REFUSED');
    }
    const stat=fs.statSync(file);
    if(!stat.isFile() || stat.size>65536) fail('COMPOSITION_INVALID_CATALOGUE');
    const value=JSON.parse(fs.readFileSync(file,'utf8'));
    if(!exact(value,['schema','apps']) || value.schema!=='kampilo.app-catalogue/1' || !Array.isArray(value.apps) || value.apps.length>50) fail('COMPOSITION_INVALID_CATALOGUE');
    const ids=new Set(),dirs=new Set();
    for(const app of value.apps) {
        if(!exact(app,['id','name','directory']) || !/^[a-z][a-z0-9-]*(?:\.[a-z][a-z0-9-]*)+$/.test(app.id) || typeof app.name!=='string' || !app.name.trim() || app.name.length>100 || !/^[a-z][a-z0-9-]*$/.test(app.directory) || ids.has(app.id) || dirs.has(app.directory)) fail('COMPOSITION_INVALID_CATALOGUE');
        ids.add(app.id); dirs.add(app.directory);
    }
    return value.apps;
}
const versionPattern=/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-(alpha|beta|rc)\.((?:0|[1-9]\d*)(?:\.(?:0|[1-9]\d*))*))?$/;
function version(value) {
    const m=typeof value==='string' && value.trim()===value && versionPattern.exec(value);
    if(!m) fail('COMPOSITION_INVALID_VERSION');
    return [m[1],m[2],m[3],m[4]===undefined?'4':({alpha:'1',beta:'2',rc:'3'}[m[4]]),...(m[5]?.split('.')??[])];
}
// Compare numeric identifiers without Number precision loss; a matching shorter prerelease precedes a longer one.
function compare(a,b) { const x=version(a),y=version(b); for(let i=0;i<Math.min(x.length,y.length);i++) if(x[i]!==y[i]) return x[i].length!==y[i].length?(x[i].length<y[i].length?-1:1):(x[i]<y[i]?-1:1); return Math.sign(x.length-y.length); }
export function satisfies(current,range) {
    version(current);
    if(typeof range!=='string' || range.length>100 || range.trim()!==range || !range) fail('COMPOSITION_INVALID_RANGE');
    if(/^[1-9]\d*$/.test(range)) return version(current)[0]===range;
    return range.split(' ').every(term=>{
        const m=/^(>=|<=|>|<|=)?(.+)$/.exec(term);
        if(!m) fail('COMPOSITION_INVALID_RANGE');
        const delta=compare(current,m[2]);
        return ({'>=':delta>=0,'<=':delta<=0,'>':delta>0,'<':delta<0,'=':delta===0})[m[1]??'='];
    });
}

// Feature declarations must exclude runtimes predating their contract, even when composing on a newer runtime.
export function requiresAtLeast(range, minimum) {
    version(minimum);
    if(typeof range!=='string' || !range || range.trim()!==range) return false;
    if(/^[1-9]\d*$/.test(range)) return compare(`${range}.0.0`,minimum)>=0;
    return range.split(' ').some(term=>{
        const match=/^(>=|>|=)?(.+)$/.exec(term);
        return match!==null && versionPattern.test(match[2]) && compare(match[2],minimum)>=0;
    });
}
export function validateCompatibility(manifests,core,contracts) {
    const apps=new Map(manifests.map(m=>[m.id,m]));
    const visited=new Set(),active=new Set();
    function visit(manifest) {
        if(active.has(manifest.id)) fail('COMPOSITION_DEPENDENCY_CYCLE');
        if(visited.has(manifest.id)) return;
        if(!exact(manifest.requires,['core','contracts']) || !satisfies(core,manifest.requires.core) || !satisfies(contracts,manifest.requires.contracts)) fail('COMPOSITION_INCOMPATIBLE_PLATFORM');
        if(manifest.dependencies!==undefined && (!manifest.dependencies || Array.isArray(manifest.dependencies) || typeof manifest.dependencies!=='object')) fail('COMPOSITION_INVALID_DEPENDENCIES');
        active.add(manifest.id);
        for(const [id,range] of Object.entries(manifest.dependencies??{})) {
            const dependency=apps.get(id);
            if(!dependency) fail('COMPOSITION_DEPENDENCY_MISSING');
            if(!satisfies(dependency.version,range)) fail('COMPOSITION_DEPENDENCY_VERSION');
            visit(dependency);
        }
        active.delete(manifest.id); visited.add(manifest.id);
    }
    for(const manifest of manifests) visit(manifest);
}
