const fs=require('fs'),path=require('path');
const root=path.resolve(__dirname,'..','lib');
function walk(dir){for(const ent of fs.readdirSync(dir,{withFileTypes:true})){const p=path.join(dir,ent.name);if(ent.isDirectory())walk(p);else if(p.endsWith('.dart')&&!p.endsWith('.g.dart')&&!p.endsWith('.freezed.dart')&&ent.name!=='language.dart'){
 let s=fs.readFileSync(p,'utf8');
 if(!s.includes('InputDecoration('))continue;
 s=s.replace(/const InputDecoration\(/g,'InputDecoration(').replace(/(labelText|hintText|helperText):\s*('(?:\\.|[^'\\])*'|"(?:\\.|[^"\\])*")/g,'$1: AppLanguage.translate($2)');
 if(!s.includes("language.dart'")){const rel=path.relative(path.dirname(p),path.join(root,'core','language.dart')).replaceAll('\\','/');s=`import '${rel}';\n`+s;}
 fs.writeFileSync(p,s);
}}}walk(root);
console.log('Static field labels use the selected application language.');
