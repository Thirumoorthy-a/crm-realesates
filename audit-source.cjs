const fs=require('fs'),cp=require('child_process');
const files=cp.execFileSync('git',['diff','--cached','--name-only','-z']).toString().split('\0').filter(Boolean);
const findings=[];let bytes=0;
for(const f of files){const b=fs.readFileSync(f);bytes+=b.length;if(/\.(png|ico|wav|jar)$/.test(f))continue;const s=b.toString('utf8');
 const patterns=[/-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----/,/EA[A-Za-z0-9]{70,}/,/gh[pousr]_[A-Za-z0-9]{25,}/,/AIza[A-Za-z0-9_-]{30,}/,/"private_key"\s*:\s*"-----BEGIN/];
 for(const p of patterns)if(p.test(s))findings.push({file:f,type:'credential pattern'});
 for(const line of s.split(/\r?\n/)){const m=line.match(/^\s*(APP_KEY|DB_PASSWORD|MAIL_PASSWORD)\s*=[ \t]*(.*)$/);if(m){const value=m[2].replace(/^["']|["']$/g,'');if(value&&!/REPLACE|YOUR_|CHANGE|COPY_|example|^null$/i.test(value))findings.push({file:f,type:m[1],length:value.length});}}
}
console.log(JSON.stringify({files:files.length,bytes,findings},null,2));if(findings.length)process.exitCode=1;
