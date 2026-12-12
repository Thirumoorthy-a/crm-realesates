const fs=require('fs'), path=require('path');
const root=path.resolve(__dirname,'..','lib');
const destinations={login:'auth',dashboard:'dashboard',leads:'leads',forms:'leads',schedule:'followups',inbox:'notifications',settings:'settings'};
const mappings=new Map(Object.entries(destinations).map(([name,feature])=>[path.join(root,'screens',name+'.dart'),path.join(root,'features',feature,'presentation',name+'.dart')]));
for(const [oldFile,newFile] of mappings){
 const source=fs.readFileSync(oldFile,'utf8');if(source.startsWith('export ')||source.startsWith('// Compatibility export'))continue;
 const updated=source.replace(/(import|export) '([^']+)'/g,(all,keyword,target)=>{
  if(target.startsWith('package:')||target.startsWith('dart:'))return all;
  const oldTarget=path.resolve(path.dirname(oldFile),target);
  const resolved=mappings.get(oldTarget)||oldTarget;
  let rel=path.relative(path.dirname(newFile),resolved).replaceAll('\\','/');if(!rel.startsWith('.'))rel='./'+rel;
  return `${keyword} '${rel}'`;
 });
 fs.mkdirSync(path.dirname(newFile),{recursive:true});fs.writeFileSync(newFile,updated);
 fs.writeFileSync(oldFile,`// Compatibility export for existing imports.\nexport '../features/${destinations[path.basename(oldFile,'.dart')]}/presentation/${path.basename(oldFile)}';\n`);
}
console.log('Feature presentation folders prepared; existing imports remain compatible.');
