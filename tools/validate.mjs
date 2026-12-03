import fs from 'node:fs';
import path from 'node:path';
import {pathToFileURL} from 'node:url';
import assert from 'node:assert/strict';
import {parse,compileScript,compileTemplate,compileStyle} from '@vue/compiler-sfc';
const root=process.cwd();let count=0;
for(const dir of ['resources/js/case-chat','integration'])for(const file of fs.readdirSync(path.join(root,dir))){
 if(!file.endsWith('.vue'))continue;
 const filename=path.join(root,dir,file),source=fs.readFileSync(filename,'utf8');const {descriptor,errors}=parse(source,{filename});assert.equal(errors.length,0,JSON.stringify(errors));
 const script=compileScript(descriptor,{id:file});
 const template=compileTemplate({source:descriptor.template.content,filename,id:file,compilerOptions:{bindingMetadata:script.bindings}});assert.equal(template.errors.length,0,JSON.stringify(template.errors));
 for(const style of descriptor.styles){const c=compileStyle({source:style.content,filename,id:'data-v-test',scoped:style.scoped});assert.equal(c.errors.length,0,JSON.stringify(c.errors));}count++;
}
console.log(`PASS Vue SFC scripts/templates/styles: ${count}`);
globalThis.window={dispatchEvent(){}};globalThis.CustomEvent=class {constructor(t,p){this.detail=p.detail;}};globalThis.sessionStorage={getItem(){return null;},setItem(){}};
const {applySummary,countForCases,draftFor,newToken}=await import(pathToFileURL(path.join(root,'resources/js/case-chat/client.js')));
applySummary({by_case:{1:2,2:3,3:5},total:10});assert.equal(countForCases([1,'1',2]),5);assert.equal(countForCases([]),0);
const d=draftFor(1,1);d.body='draft';assert.equal(draftFor(1,1).body,'draft');assert.notEqual(draftFor(1,2),d);assert.notEqual(draftFor(2,1),d);assert.match(newToken(),/^[a-f0-9-]{36}$/);
console.log('PASS frontend unit checks: unique-case totals, draft isolation, UUID');
