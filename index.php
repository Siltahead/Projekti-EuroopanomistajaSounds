<?php
$db=new PDO('sqlite:'.__DIR__.'/data.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
$db->exec("CREATE TABLE IF NOT EXISTS sounds(id INTEGER PRIMARY KEY,name TEXT,type TEXT,src TEXT,cat TEXT DEFAULT 'music',vol REAL DEFAULT 1,fin REAL DEFAULT 0,fout REAL DEFAULT 0,lp INTEGER DEFAULT 0);
CREATE TABLE IF NOT EXISTS playlists(id INTEGER PRIMARY KEY,name TEXT,mode TEXT DEFAULT 'seq');
CREATE TABLE IF NOT EXISTS items(id INTEGER PRIMARY KEY,pid INTEGER,sid INTEGER,pos INTEGER DEFAULT 0);
CREATE TABLE IF NOT EXISTS actions(id INTEGER PRIMARY KEY,sid INTEGER,ev TEXT,act TEXT,target INTEGER,delay REAL DEFAULT 0);");
function q($sql,$a=[]){global $db;$st=$db->prepare($sql);$st->execute($a);return $st;}
if(isset($_GET['api'])){
    header('Content-Type: application/json');
    $p=$_POST;
    try{
        switch($_GET['api']){
            case 'add':
                $type=$p['type'];$src=trim($p['src']??'');$name=trim($p['name']??'');
                if($type==='file'){
                    $f=$_FILES['file']??null;
                    if(!$f||$f['error'])throw new Exception('Tiedoston lataus epäonnistui (tarkista upload_max_filesize)');
                    $ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));
                    if(!in_array($ext,['mp3','wav','ogg','m4a','aac','flac','webm','opus']))throw new Exception('Tiedostotyyppi ei sallittu');
                    if(!is_dir(__DIR__.'/uploads'))mkdir(__DIR__.'/uploads',0775,true);
                    $n=bin2hex(random_bytes(8)).'.'.$ext;
                    move_uploaded_file($f['tmp_name'],__DIR__.'/uploads/'.$n);
                    $src='uploads/'.$n;
                    if($name==='')$name=pathinfo($f['name'],PATHINFO_FILENAME);
                }elseif($type==='youtube'){
                    if(!preg_match('~(?:v=|youtu\.be/|embed/|shorts/)([\w-]{11})~',$src,$m))throw new Exception('Virheellinen YouTube-osoite');
                    $src=$m[1];
                }elseif($type==='spotify'){
                    if(!preg_match('~open\.spotify\.com/(?:intl-\w+/)?(track|album|playlist|episode|show|artist)/(\w+)~',$src,$m))throw new Exception('Virheellinen Spotify-osoite');
                    $src='spotify:'.$m[1].':'.$m[2];
                }elseif($type==='url'){
                    if(!preg_match('~^https?://~',$src))throw new Exception('Virheellinen osoite');
                }else{$type='func';$src='';}
                if($name==='')$name=$type==='func'?'Toiminto':$src;
                q("INSERT INTO sounds(name,type,src,cat,vol,fin,fout,lp) VALUES(?,?,?,?,?,?,?,?)",[$name,$type,$src,$p['cat']==='sfx'?'sfx':'music',(float)($p['vol']??1),(float)($p['fin']??0),(float)($p['fout']??0),isset($p['lp'])?1:0]);
                break;
            case 'upd':
                q("UPDATE sounds SET name=?,cat=?,vol=?,fin=?,fout=?,lp=? WHERE id=?",[$p['name'],$p['cat'],(float)$p['vol'],(float)$p['fin'],(float)$p['fout'],(int)$p['lp'],(int)$p['id']]);
                break;
            case 'del':
                $s=q("SELECT * FROM sounds WHERE id=?",[(int)$p['id']])->fetch();
                if($s&&$s['type']==='file'&&strpos($s['src'],'uploads/')===0&&is_file(__DIR__.'/'.$s['src']))unlink(__DIR__.'/'.$s['src']);
                q("DELETE FROM sounds WHERE id=?",[(int)$p['id']]);
                q("DELETE FROM items WHERE sid=?",[(int)$p['id']]);
                q("DELETE FROM actions WHERE sid=? OR target=?",[(int)$p['id'],(int)$p['id']]);
                break;
            case 'pl_add':
                q("INSERT INTO playlists(name,mode) VALUES(?,?)",[trim($p['name'])?:'Soittolista','seq']);
                break;
            case 'pl_upd':
                q("UPDATE playlists SET name=?,mode=? WHERE id=?",[$p['name'],$p['mode']==='layer'?'layer':'seq',(int)$p['id']]);
                break;
            case 'pl_del':
                q("DELETE FROM playlists WHERE id=?",[(int)$p['id']]);
                q("DELETE FROM items WHERE pid=?",[(int)$p['id']]);
                break;
            case 'it_add':
                $pos=(int)q("SELECT COALESCE(MAX(pos),0)+1 FROM items WHERE pid=?",[(int)$p['pid']])->fetchColumn();
                q("INSERT INTO items(pid,sid,pos) VALUES(?,?,?)",[(int)$p['pid'],(int)$p['sid'],$pos]);
                break;
            case 'it_del':
                q("DELETE FROM items WHERE id=?",[(int)$p['id']]);
                break;
            case 'ac_add':
                q("INSERT INTO actions(sid,ev,act,target,delay) VALUES(?,?,?,?,?)",[(int)$p['sid'],$p['ev'],$p['act'],(int)$p['target'],(float)$p['delay']]);
                break;
            case 'ac_del':
                q("DELETE FROM actions WHERE id=?",[(int)$p['id']]);
                break;
        }
        echo json_encode([
            'sounds'=>q("SELECT * FROM sounds ORDER BY id")->fetchAll(),
            'playlists'=>q("SELECT * FROM playlists ORDER BY id")->fetchAll(),
            'items'=>q("SELECT * FROM items ORDER BY pid,pos,id")->fetchAll(),
            'actions'=>q("SELECT * FROM actions ORDER BY id")->fetchAll()
        ]);
    }catch(Exception $e){
        echo json_encode(['error'=>$e->getMessage()]);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="fi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Soundboard</title>
<style>
:root{--bg:#11131a;--pn:#1a1d27;--cd:#232734;--tx:#e8eaf2;--mu:#8a90a6;--ac:#6c8cff;--dg:#e5566d;--ok:#3ecf8e}
@media(prefers-color-scheme:light){:root{--bg:#eef0f6;--pn:#fff;--cd:#f2f4fa;--tx:#1a1d27;--mu:#6a7088}}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--tx);font:14px system-ui,sans-serif}
header{display:flex;gap:16px;align-items:center;flex-wrap:wrap;padding:12px 20px;background:var(--pn);position:sticky;top:0;z-index:5;border-bottom:1px solid var(--cd)}
header h1{font-size:18px;margin:0}
main{display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px;padding:16px;align-items:start}
section{background:var(--pn);border-radius:12px;padding:14px}
h2{font-size:15px;margin:0 0 10px}
h4{margin:12px 0 6px;font-size:13px;color:var(--mu)}
.card{background:var(--cd);border-radius:8px;padding:10px;margin-bottom:8px}
.row{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
.sp{flex:1}
small{color:var(--mu)}
button{background:var(--ac);color:#fff;border:0;border-radius:6px;padding:6px 10px;cursor:pointer;font:inherit}
button.dg{background:var(--dg)}
button.gh{background:transparent;color:var(--tx);border:1px solid var(--mu)}
input,select{background:var(--bg);color:var(--tx);border:1px solid var(--cd);border-radius:6px;padding:6px;font:inherit;max-width:100%}
input[type=range]{width:100%;padding:0}
label{display:flex;flex-direction:column;gap:3px;font-size:12px;color:var(--mu)}
label.ck{flex-direction:row;align-items:center;gap:6px}
.g{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:8px 0}
.pads{display:grid;grid-template-columns:repeat(auto-fill,minmax(100px,1fr));gap:8px}
.pads button{height:64px;background:var(--cd);color:var(--tx);border:1px solid var(--ac)}
.pads button:active{background:var(--ac)}
.bar{height:5px;background:var(--bg);border-radius:3px;margin-top:6px;overflow:hidden}
.bar i{display:block;height:100%;background:var(--ok);width:0}
#yt{position:fixed;left:-500px;top:0;width:200px;height:200px}
summary{cursor:pointer;color:var(--mu)}
</style>
</head>
<body>
<header>
<h1>🎛 Soundboard</h1>
<label class="ck" style="flex:1;min-width:200px">Master<input type="range" min="0" max="1" step="0.01" value="1" oninput="master=+this.value"></label>
<button onclick="stopAll(1)">Häivytä kaikki</button>
<button class="dg" onclick="stopAll(0)">Pysäytä kaikki</button>
</header>
<main>
<section>
<h2>Lisää ääni</h2>
<form id="addf" onsubmit="event.preventDefault();api('add',new FormData(this));this.reset();typeSel()">
<div class="g">
<label>Nimi<input name="name"></label>
<label>Tyyppi<select name="type" id="atype" onchange="typeSel()">
<option value="file">Tiedosto (upload)</option>
<option value="url">Ääni-URL</option>
<option value="youtube">YouTube</option>
<option value="spotify">Spotify</option>
<option value="func">Toimintopainike</option>
</select></label>
<label id="fl" style="grid-column:1/3">Tiedosto<input type="file" name="file" accept="audio/*"></label>
<label id="sl" style="grid-column:1/3;display:none">Osoite<input name="src" placeholder="https://..."></label>
<label>Luokka<select name="cat"><option value="music">Musiikki</option><option value="sfx">Tehoste</option></select></label>
<label>Voimakkuus (0–1)<input type="number" name="vol" value="1" min="0" max="1" step="0.05"></label>
<label>Fade in (s)<input type="number" name="fin" value="0" min="0" step="0.5"></label>
<label>Fade out (s)<input type="number" name="fout" value="0" min="0" step="0.5"></label>
<label class="ck"><input type="checkbox" name="lp">Silmukka</label>
</div>
<button>Lisää</button>
</form>
</section>
<section>
<h2>Soitin / mikseri</h2>
<div id="mix"></div>
<div id="sp"></div>
<small>Spotify-upotuksen voimakkuutta ja fadeja ei voi ohjata selaimesta.</small>
</section>
<section>
<h2>Tehostepadit</h2>
<div class="pads" id="pads"></div>
</section>
<section>
<h2>Soittolistat</h2>
<form class="row" style="margin-bottom:10px" onsubmit="event.preventDefault();api('pl_add',{name:this.n.value});this.reset()">
<input name="n" placeholder="Uusi soittolista" style="flex:1"><button>Luo</button>
</form>
<div id="pls"></div>
</section>
<section style="grid-column:1/-1">
<h2>Äänikirjasto</h2>
<div id="lib" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:8px"></div>
</section>
</main>
<div id="yt"></div>
<script>
const $=s=>document.querySelector(s);
const esc=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
let D={sounds:[],playlists:[],items:[],actions:[]};
let master=1,uid=0;
const inst=new Map();
const opened=new Set();
const sd=id=>D.sounds.find(s=>s.id==id);
const ACT={stop:'Pysäytä',fadeout:'Häivytä',play:'Soita',stopall:'Pysäytä kaikki'};

async function api(a,data){
  let fd=data instanceof FormData?data:new FormData();
  if(!(data instanceof FormData))for(const k in data||{})fd.append(k,data[k]);
  try{
    const r=await fetch('?api='+a,{method:'POST',body:fd});
    const j=await r.json();
    if(j.error){alert(j.error);return}
    D=j;render();
  }catch(e){alert('Yhteysvirhe')}
}

function typeSel(){
  const t=$('#atype').value;
  $('#fl').style.display=t=='file'?'flex':'none';
  $('#sl').style.display=(t=='file'||t=='func')?'none':'flex';
}

let ytp,spp;
function loadYT(){
  return ytp||(ytp=new Promise(r=>{
    if(window.YT&&YT.Player)return r();
    window.onYouTubeIframeAPIReady=r;
    const t=document.createElement('script');t.src='https://www.youtube.com/iframe_api';document.head.append(t);
  }));
}
function loadSP(){
  return spp||(spp=new Promise(r=>{
    window.onSpotifyIframeApiReady=r;
    const t=document.createElement('script');t.src='https://open.spotify.com/embed/iframe-api/v1';t.async=1;document.head.append(t);
  }));
}

function fire(s,ev){
  D.actions.filter(a=>a.sid==s.id&&a.ev==ev).forEach(a=>setTimeout(()=>run(a),a.delay*1000));
}
function run(a){
  if(a.act=='stop')stopSound(a.target,0);
  if(a.act=='fadeout')stopSound(a.target,1);
  if(a.act=='play')play(a.target);
  if(a.act=='stopall')stopAll(1);
}

function play(id){
  const s=sd(id);
  if(!s)return null;
  fire(s,'start');
  if(s.type=='func')return null;
  if(s.cat=='music')stopSound(id,0);
  const i={uid:++uid,s,t0:performance.now(),stopAt:0,fo:0,base:+s.vol,h:null,mute:0,prog:0,next:null};
  inst.set(i.uid,i);
  if(s.type=='file'||s.type=='url'){
    const a=new Audio(s.src);
    a.loop=!!+s.lp;a.volume=0;
    a.play().catch(()=>end(i,false));
    a.onended=()=>end(i,true);
    i.h={set:v=>{a.volume=Math.max(0,Math.min(1,v))},pos:()=>a.currentTime,dur:()=>isFinite(a.duration)?a.duration:0,kill:()=>{a.pause();a.removeAttribute('src');a.load()}};
  }else if(s.type=='youtube'){
    loadYT().then(()=>{
      if(!inst.has(i.uid))return;
      const d=document.createElement('div');$('#yt').append(d);
      const p=new YT.Player(d,{width:200,height:200,videoId:s.src,playerVars:{autoplay:1,playsinline:1},events:{
        onReady:e=>{e.target.setVolume(0);e.target.playVideo()},
        onStateChange:e=>{
          if(e.data===0){
            if(+s.lp){e.target.seekTo(0);e.target.playVideo()}else end(i,true);
          }
        }
      }});
      i.h={set:v=>{if(p.setVolume)p.setVolume(Math.round(Math.max(0,Math.min(1,v))*100))},pos:()=>p.getCurrentTime?p.getCurrentTime():0,dur:()=>p.getDuration?p.getDuration():0,kill:()=>{try{p.destroy()}catch(e){}}};
    });
  }else if(s.type=='spotify'){
    const d=document.createElement('div');$('#sp').append(d);
    let c=null;
    i.h={set(){},pos:()=>0,dur:()=>0,kill:()=>{try{c&&c.pause()}catch(e){}d.remove()}};
    loadSP().then(A=>{
      if(!inst.has(i.uid))return;
      A.createController(d,{uri:s.src,width:'100%',height:80},C=>{
        c=C;
        C.addListener('playback_update',e=>{
          const x=e.data;
          if(x&&x.duration&&x.isPaused&&x.position>=x.duration-300)end(i,true);
        });
        C.play();
      });
    });
  }
  mix();
  return i;
}

function stopInst(i,fade){
  if(!i)return;
  i.next=fade==='keep'?i.next:i.next;
  if(fade){
    i.fo=+i.s.fout>0?+i.s.fout:1;
    i.stopAt=performance.now();
  }else end(i,false);
}
function stopSound(id,fade){
  inst.forEach(i=>{if(i.s.id==id){i.next=null;stopInst(i,fade)}});
}
function stopAll(fade){
  inst.forEach(i=>{i.next=null;stopInst(i,fade)});
}
function end(i,natural){
  if(!inst.has(i.uid))return;
  inst.delete(i.uid);
  if(i.h)i.h.kill();
  if(natural)fire(i.s,'end');
  if(natural&&i.next)i.next();
  mix();
}

function playPl(pid){
  const pl=D.playlists.find(p=>p.id==pid);
  const its=D.items.filter(x=>x.pid==pid);
  if(!pl||!its.length)return;
  if(pl.mode=='layer'){its.forEach(x=>play(x.sid));return}
  let k=0;
  const step=()=>{
    if(k>=its.length)return;
    const i=play(its[k++].sid);
    if(i)i.next=step;else step();
  };
  step();
}

setInterval(()=>{
  const n=performance.now();
  inst.forEach(i=>{
    if(!i.h)return;
    const s=i.s;
    let f=1;
    const fi=+s.fin*1000;
    if(fi>0)f=Math.min(1,(n-i.t0)/fi);
    const d=i.h.dur(),p=i.h.pos();
    if(!i.stopAt&&!+s.lp&&+s.fout>0&&d>0&&p>0&&d-p<=+s.fout)f=Math.min(f,Math.max(0,(d-p)/+s.fout));
    if(i.stopAt){
      const g=1-(n-i.stopAt)/(i.fo*1000);
      if(g<=0){end(i,false);return}
      f=Math.min(f,g);
    }
    i.h.set(i.base*master*f*(i.mute?0:1));
    i.prog=d>0?p/d:0;
    const b=document.getElementById('b'+i.uid);
    if(b)b.style.width=(i.prog*100)+'%';
  });
},100);

function mix(){
  $('#mix').innerHTML=[...inst.values()].map(i=>`<div class="card">
<div class="row"><b>${esc(i.s.name)}</b><small>${i.s.type}</small><span class="sp"></span>
<button class="gh" onclick="const x=inst.get(${i.uid});if(x)x.mute=!x.mute">Mute</button>
<button class="gh" onclick="stopInst(inst.get(${i.uid}),1)">Häivytä</button>
<button class="dg" onclick="stopInst(inst.get(${i.uid}),0)">■</button></div>
<input type="range" min="0" max="1" step="0.01" value="${i.base}" oninput="const x=inst.get(${i.uid});if(x)x.base=+this.value">
<div class="bar"><i id="b${i.uid}"></i></div></div>`).join('')||'<small>Ei soivia ääniä</small>';
}

function opts(sel,skip){
  return D.sounds.filter(s=>s.id!=skip).map(s=>`<option value="${s.id}" ${s.id==sel?'selected':''}>${esc(s.name)}</option>`).join('');
}

function lib(){
  $('#lib').innerHTML=D.sounds.map(s=>{
    const acts=D.actions.filter(a=>a.sid==s.id);
    return `<div class="card">
<div class="row"><b>${esc(s.name)}</b><small>${s.type} / ${s.cat}</small><span class="sp"></span>
<button onclick="play(${s.id})">▶</button><button class="gh" onclick="stopSound(${s.id},1)">■</button></div>
<details ${opened.has(s.id)?'open':''} ontoggle="this.open?opened.add(${s.id}):opened.delete(${s.id})"><summary>Asetukset</summary>
<div class="g">
<label>Nimi<input data-f="name" value="${esc(s.name)}"></label>
<label>Luokka<select data-f="cat"><option value="music" ${s.cat=='music'?'selected':''}>Musiikki</option><option value="sfx" ${s.cat=='sfx'?'selected':''}>Tehoste</option></select></label>
<label>Voimakkuus<input data-f="vol" type="number" min="0" max="1" step="0.05" value="${s.vol}"></label>
<label>Fade in (s)<input data-f="fin" type="number" min="0" step="0.5" value="${s.fin}"></label>
<label>Fade out (s)<input data-f="fout" type="number" min="0" step="0.5" value="${s.fout}"></label>
<label class="ck"><input data-f="lp" type="checkbox" ${+s.lp?'checked':''}>Silmukka</label>
</div>
<div class="row"><button onclick="saveS(${s.id},this)">Tallenna</button><button class="dg" onclick="if(confirm('Poistetaanko?'))api('del',{id:${s.id}})">Poista</button></div>
<h4>Toiminnot (triggerit)</h4>
${acts.map(a=>{const t=sd(a.target);return `<div class="row"><small>${a.ev=='start'?'Alussa':'Lopussa'}: ${ACT[a.act]} ${a.act=='stopall'||!t?'':esc(t.name)} (${a.delay}s)</small><span class="sp"></span><button class="gh" onclick="api('ac_del',{id:${a.id}})">✕</button></div>`}).join('')}
<div class="row" data-box>
<select data-a="ev"><option value="start">Alussa</option><option value="end">Lopussa</option></select>
<select data-a="act">${Object.entries(ACT).map(([k,v])=>`<option value="${k}">${v}</option>`).join('')}</select>
<select data-a="target">${opts(0,s.id)}</select>
<input data-a="delay" type="number" min="0" step="0.5" value="0" style="width:70px" title="Viive (s)">
<button onclick="addA(${s.id},this)">+</button>
</div>
</details></div>`;
  }).join('')||'<small>Ei ääniä vielä</small>';
}

function saveS(id,el){
  const fd={id};
  el.closest('details').querySelectorAll('[data-f]').forEach(x=>{fd[x.dataset.f]=x.type=='checkbox'?(x.checked?1:0):x.value});
  api('upd',fd);
}
function addA(sid,el){
  const fd={sid};
  el.closest('[data-box]').querySelectorAll('[data-a]').forEach(x=>{fd[x.dataset.a]=x.value});
  api('ac_add',fd);
}

function pads(){
  $('#pads').innerHTML=D.sounds.filter(s=>s.cat=='sfx').map(s=>`<button onclick="play(${s.id})">${esc(s.name)}</button>`).join('')||'<small>Merkitse ääni luokkaan Tehoste</small>';
}

function pls(){
  $('#pls').innerHTML=D.playlists.map(p=>{
    const its=D.items.filter(x=>x.pid==p.id);
    return `<div class="card">
<div class="row"><input value="${esc(p.name)}" style="flex:1" onchange="api('pl_upd',{id:${p.id},name:this.value,mode:'${p.mode}'})">
<select onchange="api('pl_upd',{id:${p.id},name:'${esc(p.name).replace(/'/g,'')}',mode:this.value})"><option value="seq" ${p.mode=='seq'?'selected':''}>Peräkkäin</option><option value="layer" ${p.mode=='layer'?'selected':''}>Päällekkäin</option></select>
<button onclick="playPl(${p.id})">▶</button><button class="dg" onclick="api('pl_del',{id:${p.id}})">✕</button></div>
${its.map((x,k)=>{const s=sd(x.sid);return `<div class="row"><small>${k+1}. ${s?esc(s.name):'?'}</small><span class="sp"></span><button class="gh" onclick="api('it_del',{id:${x.id}})">✕</button></div>`}).join('')}
<div class="row" style="margin-top:6px"><select style="flex:1">${opts(0,0)}</select><button onclick="api('it_add',{pid:${p.id},sid:this.previousElementSibling.value})">Lisää</button></div>
</div>`;
  }).join('')||'<small>Ei soittolistoja</small>';
}

function render(){lib();pads();pls();mix()}
api('all');
</script>
</body>
</html>
