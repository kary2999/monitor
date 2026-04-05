<?php
require '_base.php';
tool_head('开发者工具', '
body{padding:0;display:flex;height:100vh;overflow:hidden}
.dt-sidebar{width:130px;flex-shrink:0;background:var(--bg2);border-right:1px solid var(--border);
  overflow-y:auto;padding:8px 0}
.dt-cat{padding:4px 10px;font-size:10px;font-weight:700;color:var(--text3);
  text-transform:uppercase;letter-spacing:.5px;margin-top:8px}
.dt-item{padding:7px 14px;font-size:13px;color:var(--text2);cursor:pointer;
  border-left:3px solid transparent;transition:.1s;user-select:none}
.dt-item:hover{background:var(--bg3);color:var(--text)}
.dt-item.active{color:var(--blue);background:var(--blue-bg);border-left-color:var(--blue)}
.dt-main{flex:1;overflow-y:auto;padding:14px 16px}
.dt-panel{display:none}
.dt-panel.active{display:block}
/* 输入输出 */
.io-wrap{display:grid;grid-template-columns:1fr 1fr;gap:10px}
@media(max-width:700px){.io-wrap{grid-template-columns:1fr}}
textarea{width:100%;background:var(--bg3);border:1px solid var(--border);
  border-radius:8px;color:var(--text);font-family:monospace;font-size:13px;
  padding:10px;resize:vertical;outline:none;min-height:180px;line-height:1.5}
textarea:focus{border-color:var(--blue)}
.row{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:8px 0}
.result-box{background:var(--bg3);border:1px solid var(--border);border-radius:8px;
  padding:10px 12px;font-family:monospace;font-size:13px;word-break:break-all;
  min-height:36px;color:var(--text);position:relative;line-height:1.6}
.copy-btn{position:absolute;right:8px;top:8px;font-size:11px;padding:2px 8px}
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.grid3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px}
@media(max-width:600px){.grid2,.grid3{grid-template-columns:1fr}}
.kv-row{display:flex;gap:6px;padding:4px 0;border-bottom:1px solid var(--border2);
  font-size:12px;font-family:monospace}
.kv-k{color:var(--text3);width:100px;flex-shrink:0;font-weight:600}
.kv-v{color:var(--text);word-break:break-all}
.badge-ok{background:var(--green-bg);color:var(--green);padding:2px 8px;border-radius:5px;font-size:12px}
.badge-err{background:var(--red-bg);color:var(--red);padding:2px 8px;border-radius:5px;font-size:12px}
.regex-hl{background:rgba(255,196,0,.3);border-radius:2px}
h4{font-size:14px;font-weight:700;color:var(--text);margin-bottom:10px}
.section{background:var(--bg2);border:1px solid var(--border);border-radius:10px;
  padding:14px;margin-bottom:12px}
.hint{font-size:11px;color:var(--text3);margin-top:4px}
');
?>

<div class="dt-sidebar">
  <div class="dt-cat">常用</div>
  <div class="dt-item active" onclick="showPanel('json')">JSON</div>
  <div class="dt-item" onclick="showPanel('time')">时间戳</div>
  <div class="dt-item" onclick="showPanel('base')">进制转换</div>
  <div class="dt-cat">编码</div>
  <div class="dt-item" onclick="showPanel('encode')">编码/解码</div>
  <div class="dt-item" onclick="showPanel('hash')">哈希/加密</div>
  <div class="dt-cat">字符串</div>
  <div class="dt-item" onclick="showPanel('varname')">变量名</div>
  <div class="dt-item" onclick="showPanel('regex')">正则测试</div>
  <div class="dt-cat">网络</div>
  <div class="dt-item" onclick="showPanel('url')">URL解析</div>
  <div class="dt-item" onclick="showPanel('http')">HTTP状态码</div>
  <div class="dt-cat">数字</div>
  <div class="dt-item" onclick="showPanel('color')">颜色转换</div>
  <div class="dt-item" onclick="showPanel('unit')">精度计算</div>
</div>

<div class="dt-main">

<!-- ══ JSON ══ -->
<div class="dt-panel active" id="panel_json">
  <div class="section">
    <h4>🗂 JSON 工具</h4>
    <textarea id="json_in" rows="10" placeholder='粘贴 JSON...' oninput="jsonAuto()"></textarea>
    <div class="row">
      <button class="btn btn-blue" onclick="jsonFmt()">格式化</button>
      <button class="btn" onclick="jsonMin()">压缩</button>
      <button class="btn" onclick="jsonEsc()">转义</button>
      <button class="btn" onclick="jsonUne()">反转义</button>
      <button class="btn" onclick="jsonSort()">键排序</button>
      <span id="json_status"></span>
    </div>
    <div class="row">
      <input id="json_path" type="text" placeholder="路径查询 $.key.sub[0]" style="flex:1">
      <button class="btn btn-blue" onclick="jsonPath()">查询</button>
    </div>
    <div class="result-box" id="json_out" style="min-height:80px;white-space:pre-wrap">
      <button class="btn copy-btn" onclick="copyEl('json_out')">复制</button>
    </div>
  </div>
</div>

<!-- ══ 时间戳 ══ -->
<div class="dt-panel" id="panel_time">
  <div class="section">
    <h4>⏱ 时间戳转换</h4>
    <div class="row">
      <input id="ts_in" type="text" placeholder="时间戳（秒或毫秒）" style="width:200px">
      <button class="btn btn-blue" onclick="ts2dt()">→ 日期</button>
      <button class="btn" onclick="nowTs()">当前时间戳</button>
    </div>
    <div class="grid2" id="ts_result" style="margin-top:8px"></div>
  </div>
  <div class="section">
    <h4>📅 日期 → 时间戳</h4>
    <div class="row">
      <input id="dt_in" type="datetime-local" style="width:230px">
      <button class="btn btn-blue" onclick="dt2ts()">→ 时间戳</button>
    </div>
    <div id="dt_result" class="result-box" style="margin-top:8px">
      <button class="btn copy-btn" onclick="copyEl('dt_result')">复制</button>
    </div>
  </div>
  <div class="section">
    <h4>🕐 实时时钟</h4>
    <div id="live_clock" style="font-family:monospace;font-size:18px;font-weight:700;color:var(--blue)"></div>
    <div id="live_ts"    style="font-family:monospace;font-size:13px;color:var(--text2);margin-top:4px"></div>
  </div>
</div>

<!-- ══ 进制转换 ══ -->
<div class="dt-panel" id="panel_base">
  <div class="section">
    <h4>🔢 进制转换</h4>
    <div class="grid2">
      <div><label>十进制</label><input id="b10" type="text" oninput="baseConv(this,'10')" placeholder="0"></div>
      <div><label>十六进制</label><input id="b16" type="text" oninput="baseConv(this,'16')" placeholder="0x0"></div>
      <div><label>二进制</label><input id="b2" type="text" oninput="baseConv(this,'2')" placeholder="0b0"></div>
      <div><label>八进制</label><input id="b8" type="text" oninput="baseConv(this,'8')" placeholder="0o0"></div>
    </div>
    <p class="hint">支持大整数（加密数量级）</p>
  </div>
  <div class="section">
    <h4>🔡 Hex ↔ String</h4>
    <div class="row">
      <input id="hs_in" type="text" placeholder="输入..." style="flex:1">
      <button class="btn btn-blue" onclick="str2hex()">→ Hex</button>
      <button class="btn" onclick="hex2str()">→ String</button>
    </div>
    <div class="result-box" id="hs_out">
      <button class="btn copy-btn" onclick="copyEl('hs_out')">复制</button>
    </div>
  </div>
</div>

<!-- ══ 编码 ══ -->
<div class="dt-panel" id="panel_encode">
  <div class="section">
    <h4>🔤 Base64</h4>
    <textarea id="b64_in" rows="4" placeholder="输入文本或 Base64..."></textarea>
    <div class="row">
      <button class="btn btn-blue" onclick="b64enc()">编码</button>
      <button class="btn" onclick="b64dec()">解码</button>
    </div>
    <div class="result-box" id="b64_out"><button class="btn copy-btn" onclick="copyEl('b64_out')">复制</button></div>
  </div>
  <div class="section">
    <h4>🌐 URL 编码</h4>
    <textarea id="url_enc_in" rows="3" placeholder="输入..."></textarea>
    <div class="row">
      <button class="btn btn-blue" onclick="urlEnc()">编码</button>
      <button class="btn" onclick="urlDec()">解码</button>
    </div>
    <div class="result-box" id="url_enc_out"><button class="btn copy-btn" onclick="copyEl('url_enc_out')">复制</button></div>
  </div>
  <div class="section">
    <h4>✏️ Unicode 转义</h4>
    <textarea id="uni_in" rows="3" placeholder="输入..."></textarea>
    <div class="row">
      <button class="btn btn-blue" onclick="uniEsc()">转义</button>
      <button class="btn" onclick="uniUne()">还原</button>
    </div>
    <div class="result-box" id="uni_out"><button class="btn copy-btn" onclick="copyEl('uni_out')">复制</button></div>
  </div>
</div>

<!-- ══ 哈希 ══ -->
<div class="dt-panel" id="panel_hash">
  <div class="section">
    <h4>🔐 哈希 / HMAC</h4>
    <textarea id="hash_in" rows="4" placeholder="输入文本..."></textarea>
    <div class="row">
      <input id="hash_key" type="text" placeholder="HMAC 密钥（可选）" style="flex:1">
    </div>
    <div class="row">
      <button class="btn btn-blue" onclick="doHash('MD5')">MD5</button>
      <button class="btn" onclick="doHash('SHA-1')">SHA1</button>
      <button class="btn" onclick="doHash('SHA-256')">SHA256</button>
      <button class="btn" onclick="doHash('SHA-512')">SHA512</button>
    </div>
    <div id="hash_results" style="margin-top:8px"></div>
  </div>
</div>

<!-- ══ 变量名 ══ -->
<div class="dt-panel" id="panel_varname">
  <div class="section">
    <h4>🏷 变量名转换</h4>
    <input id="vn_in" type="text" placeholder="输入变量名，如 hello_world 或 helloWorld" oninput="varConv()">
    <div class="grid3" id="vn_results" style="margin-top:10px"></div>
  </div>
</div>

<!-- ══ 正则 ══ -->
<div class="dt-panel" id="panel_regex">
  <div class="section">
    <h4>🔍 正则测试</h4>
    <div class="row">
      <span style="font-size:16px;color:var(--text3)">/</span>
      <input id="re_pattern" type="text" placeholder="正则表达式" style="flex:1" oninput="reTest()">
      <span style="font-size:16px;color:var(--text3)">/</span>
      <input id="re_flags" type="text" placeholder="flags" value="g" style="width:55px" oninput="reTest()">
    </div>
    <textarea id="re_text" rows="6" placeholder="测试文本..." oninput="reTest()"></textarea>
    <div class="row"><span id="re_status"></span><span class="text2 text-sm" id="re_cnt"></span></div>
    <div class="result-box" id="re_out" style="white-space:pre-wrap;max-height:200px;overflow-y:auto"></div>
    <div style="margin-top:8px" id="re_matches"></div>
  </div>
</div>

<!-- ══ URL解析 ══ -->
<div class="dt-panel" id="panel_url">
  <div class="section">
    <h4>🔗 URL 解析</h4>
    <input id="url_in" type="text" placeholder="https://example.com/path?a=1&b=2#hash" oninput="parseUrl()">
    <div id="url_result" style="margin-top:10px"></div>
  </div>
  <div class="section">
    <h4>🔧 Query 构建 / 解析</h4>
    <textarea id="qs_in" rows="3" placeholder="key=value&foo=bar  或  {&quot;key&quot;:&quot;value&quot;}"></textarea>
    <div class="row">
      <button class="btn btn-blue" onclick="qs2json()">→ JSON</button>
      <button class="btn" onclick="json2qs()">→ Query</button>
    </div>
    <div class="result-box" id="qs_out"><button class="btn copy-btn" onclick="copyEl('qs_out')">复制</button></div>
  </div>
</div>

<!-- ══ HTTP 状态码 ══ -->
<div class="dt-panel" id="panel_http">
  <div class="section">
    <h4>📡 HTTP 状态码</h4>
    <input id="http_in" type="text" placeholder="输入状态码，如 404" oninput="lookupHttp()">
    <div id="http_result" class="result-box" style="margin-top:8px;min-height:40px"></div>
  </div>
  <div class="section" style="max-height:400px;overflow-y:auto">
    <div id="http_list"></div>
  </div>
</div>

<!-- ══ 颜色 ══ -->
<div class="dt-panel" id="panel_color">
  <div class="section">
    <h4>🎨 颜色转换</h4>
    <div class="row">
      <input type="color" id="color_picker" value="#58a6ff" oninput="colorFromPicker()" style="width:50px;height:36px;border:none;background:none;cursor:pointer">
      <input id="color_hex" type="text" placeholder="#rrggbb" style="width:110px" oninput="colorFromHex()">
      <button class="btn btn-blue" onclick="colorFromHex()">转换</button>
    </div>
    <div class="grid3" id="color_result" style="margin-top:10px"></div>
    <div id="color_preview" style="height:60px;border-radius:10px;border:1px solid var(--border);margin-top:10px;transition:.2s"></div>
  </div>
</div>

<!-- ══ 精度计算 ══ -->
<div class="dt-panel" id="panel_unit">
  <div class="section">
    <h4>🔢 浮点精度计算</h4>
    <div class="row">
      <input id="prec_a" type="text" placeholder="数值 A" style="width:150px">
      <select id="prec_op" style="width:70px">
        <option>+</option><option>-</option><option>×</option><option>÷</option>
      </select>
      <input id="prec_b" type="text" placeholder="数值 B" style="width:150px">
      <button class="btn btn-blue" onclick="precCalc()">计算</button>
    </div>
    <div class="result-box" id="prec_out" style="margin-top:8px">
      <button class="btn copy-btn" onclick="copyEl('prec_out')">复制</button>
    </div>
    <p class="hint">使用字符串精度计算，避免 JS 浮点误差（0.1+0.2 = 0.3 ✓）</p>
  </div>
  <div class="section">
    <h4>📐 数量精度处理</h4>
    <div class="row">
      <input id="qty_in" type="text" placeholder="原始数量，如 0.123456789" style="flex:1">
      <input id="qty_prec" type="number" value="4" placeholder="精度" style="width:60px">
      <select id="qty_mode" style="width:90px">
        <option value="floor">截断</option>
        <option value="round">四舍五入</option>
        <option value="ceil">进位</option>
      </select>
      <button class="btn btn-blue" onclick="qtyCalc()">处理</button>
    </div>
    <div class="result-box" id="qty_out" style="margin-top:8px">
      <button class="btn copy-btn" onclick="copyEl('qty_out')">复制</button>
    </div>
  </div>
</div>

</div><!-- .dt-main -->

<script>
// ── 面板切换 ──
function showPanel(id) {
  document.querySelectorAll('.dt-panel').forEach(p=>p.classList.remove('active'));
  document.querySelectorAll('.dt-item').forEach(i=>i.classList.remove('active'));
  document.getElementById('panel_'+id).classList.add('active');
  event.currentTarget.classList.add('active');
}

// ── 工具函数 ──
function esc(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
function copyEl(id){
  const el=document.getElementById(id);
  const t=el.innerText||el.textContent;
  navigator.clipboard.writeText(t).then(()=>{
    const b=el.querySelector('.copy-btn');
    if(b){b.textContent='✓';setTimeout(()=>b.textContent='复制',1200);}
  });
}
function setOut(id,val,isErr){
  const el=document.getElementById(id);
  const btn=el.querySelector('.copy-btn');
  el.textContent=val;
  if(btn) el.appendChild(btn);
  el.style.color=isErr?'var(--red)':'var(--text)';
}

// ══ JSON ══
function jsonAuto(){ try{ JSON.parse(document.getElementById('json_in').value); document.getElementById('json_status').innerHTML='<span class="badge-ok">✓ 合法</span>'; }catch(e){ document.getElementById('json_status').innerHTML='<span class="badge-err">✗ '+esc(e.message)+'</span>'; }}
function jsonFmt(){ try{ setOut('json_out',JSON.stringify(JSON.parse(document.getElementById('json_in').value),null,2)); }catch(e){setOut('json_out',e.message,1);} }
function jsonMin(){ try{ setOut('json_out',JSON.stringify(JSON.parse(document.getElementById('json_in').value))); }catch(e){setOut('json_out',e.message,1);} }
function jsonEsc(){ setOut('json_out',JSON.stringify(document.getElementById('json_in').value)); }
function jsonUne(){ try{ setOut('json_out',JSON.parse(document.getElementById('json_in').value)); }catch(e){setOut('json_out',e.message,1);} }
function jsonSort(){
  try{
    const sort=(o)=>{ if(typeof o!=='object'||o===null||Array.isArray(o)) return o; return Object.fromEntries(Object.keys(o).sort().map(k=>[k,sort(o[k])])); };
    setOut('json_out',JSON.stringify(sort(JSON.parse(document.getElementById('json_in').value)),null,2));
  }catch(e){setOut('json_out',e.message,1);}
}
function jsonPath(){
  try{
    let obj=JSON.parse(document.getElementById('json_in').value);
    const path=document.getElementById('json_path').value.trim().replace(/^\$\.?/,'');
    if(!path){setOut('json_out',JSON.stringify(obj,null,2));return;}
    path.split(/[\.\[\]]+/).filter(Boolean).forEach(k=>{ obj=obj[isNaN(k)?k:+k]; });
    setOut('json_out',typeof obj==='object'?JSON.stringify(obj,null,2):String(obj));
  }catch(e){setOut('json_out',e.message,1);}
}

// ══ 时间戳 ══
function ts2dt(){
  let v=document.getElementById('ts_in').value.trim();
  if(!v) return;
  let n=Number(v);
  if(n>1e12) n=Math.floor(n); // ms
  else n=n*1000; // s
  const d=new Date(n);
  const zones=[['UTC+8 (北京)',8],['UTC+0',0],['UTC-5 (纽约)',-5]];
  document.getElementById('ts_result').innerHTML = zones.map(([lbl,off])=>{
    const t=new Date(n+off*3600000);
    const fmt=t.toISOString().replace('T',' ').slice(0,19)+` (${lbl})`;
    return `<div class="result-box">${fmt}</div>`;
  }).join('');
}
function nowTs(){
  const now=Date.now();
  document.getElementById('ts_in').value=Math.floor(now/1000);
  document.getElementById('ts_result').innerHTML=`<div class="result-box">秒级: ${Math.floor(now/1000)}</div><div class="result-box">毫秒: ${now}</div>`;
}
function dt2ts(){
  const v=document.getElementById('dt_in').value;
  if(!v) return;
  const d=new Date(v);
  setOut('dt_result',`秒级: ${Math.floor(d.getTime()/1000)}\n毫秒: ${d.getTime()}`);
}
// 实时时钟
setInterval(()=>{
  const n=new Date();
  const el=document.getElementById('live_clock');
  const el2=document.getElementById('live_ts');
  if(el) el.textContent=n.toLocaleString('zh-CN',{timeZone:'Asia/Shanghai',hour12:false});
  if(el2) el2.textContent=`Unix: ${Math.floor(n/1000)}  |  ms: ${n.getTime()}`;
},500);

// ══ 进制 ══
function baseConv(el,from){
  let raw=el.value.trim().replace(/^0[xXbBoO]/,'');
  if(!raw) return;
  try{
    const n=BigInt(from==='16'?'0x'+raw:from==='2'?'0b'+raw:from==='8'?'0o'+raw:raw);
    document.getElementById('b10').value=(from==='10'?el.value:n.toString(10));
    document.getElementById('b16').value=(from==='16'?el.value:n.toString(16).toUpperCase());
    document.getElementById('b2').value =(from==='2' ?el.value:n.toString(2));
    document.getElementById('b8').value =(from==='8' ?el.value:n.toString(8));
  }catch(e){}
}
function str2hex(){
  const s=document.getElementById('hs_in').value;
  setOut('hs_out',[...s].map(c=>c.charCodeAt(0).toString(16).padStart(2,'0')).join(' ').toUpperCase());
}
function hex2str(){
  try{
    const h=document.getElementById('hs_in').value.replace(/\s/g,'');
    setOut('hs_out',h.match(/.{1,2}/g).map(b=>String.fromCharCode(parseInt(b,16))).join(''));
  }catch(e){setOut('hs_out',e.message,1);}
}

// ══ 编码 ══
function b64enc(){ try{setOut('b64_out',btoa(unescape(encodeURIComponent(document.getElementById('b64_in').value))));}catch(e){setOut('b64_out',e.message,1);} }
function b64dec(){ try{setOut('b64_out',decodeURIComponent(escape(atob(document.getElementById('b64_in').value.trim()))));}catch(e){setOut('b64_out',e.message,1);} }
function urlEnc(){ setOut('url_enc_out',encodeURIComponent(document.getElementById('url_enc_in').value)); }
function urlDec(){ try{setOut('url_enc_out',decodeURIComponent(document.getElementById('url_enc_in').value));}catch(e){setOut('url_enc_out',e.message,1);} }
function uniEsc(){ setOut('uni_out',[...document.getElementById('uni_in').value].map(c=>c.charCodeAt(0)>127?'\\u'+c.charCodeAt(0).toString(16).padStart(4,'0'):c).join('')); }
function uniUne(){ try{setOut('uni_out',document.getElementById('uni_in').value.replace(/\\u([0-9a-fA-F]{4})/g,(_,h)=>String.fromCharCode(parseInt(h,16))));}catch(e){setOut('uni_out',e.message,1);} }

// ══ 哈希 ══
async function doHash(algo){
  const txt=document.getElementById('hash_in').value;
  const key=document.getElementById('hash_key').value;
  const enc=new TextEncoder();
  let hex;
  try{
    if(key){
      const k=await crypto.subtle.importKey('raw',enc.encode(key),{name:'HMAC',hash:algo==='MD5'?'SHA-256':algo},{},['sign']);
      const sig=await crypto.subtle.sign('HMAC',k,enc.encode(txt));
      hex=[...new Uint8Array(sig)].map(b=>b.toString(16).padStart(2,'0')).join('');
    } else if(algo==='MD5'){
      hex=md5(txt);
    } else {
      const buf=await crypto.subtle.digest(algo,enc.encode(txt));
      hex=[...new Uint8Array(buf)].map(b=>b.toString(16).padStart(2,'0')).join('');
    }
    const label=key?`HMAC-${algo}`:(algo==='MD5'?'MD5':algo);
    const el=document.getElementById('hash_results');
    const div=document.createElement('div');
    div.className='result-box';div.style.marginBottom='8px';
    div.innerHTML=`<span style="color:var(--text3);font-size:11px">${label}：</span><br>${hex}<button class="btn copy-btn" onclick="navigator.clipboard.writeText('${hex}')">复制</button>`;
    if(!el.querySelector('[data-algo="'+algo+'"]')){div.setAttribute('data-algo',algo);el.prepend(div);}
    else{el.querySelector('[data-algo="'+algo+'"]').innerHTML=div.innerHTML;}
  }catch(e){document.getElementById('hash_results').innerHTML='<span style="color:var(--red)">'+e.message+'</span>';}
}
// MD5 纯 JS 实现
function md5(s){const r=Array.from;function add32(a,b){return(a+b)&0xFFFFFFFF}function cmn(q,a,b,x,s,t){a=add32(add32(a,q),add32(x,t));return add32(a<<s|a>>>(32-s),b)}function ff(a,b,c,d,x,s,t){return cmn(b&c|~b&d,a,b,x,s,t)}function gg(a,b,c,d,x,s,t){return cmn(b&d|c&~d,a,b,x,s,t)}function hh(a,b,c,d,x,s,t){return cmn(b^c^d,a,b,x,s,t)}function ii(a,b,c,d,x,s,t){return cmn(c^(b|~d),a,b,x,s,t)}const n=unescape(encodeURIComponent(s));const l=n.length;const w=[];for(let i=0;i<l;i++)w[i>>2]|=n.charCodeAt(i)<<(i%4)*8;w[l>>2]|=0x80<<(l%4)*8;w[14+((l+8>>6<<4))]|=0;const b=new Array(1+(l+8>>6<<4)).fill(0);for(let i=0;i<b.length;i++)b[i]=w[i]||0;b[14+((l+8>>6)*16)]=l*8;let[a,bv,c,d]=[0x67452301,0xefcdab89,0x98badcfe,0x10325476];for(let i=0;i<b.length;i+=16){let[A,B,C,D]=[a,bv,c,d];a=ff(a,bv,c,d,b[i],7,-680876936);d=ff(d,a,bv,c,b[i+1],12,-389564586);c=ff(c,d,a,bv,b[i+2],17,606105819);bv=ff(bv,c,d,a,b[i+3],22,-1044525330);a=ff(a,bv,c,d,b[i+4],7,-176418897);d=ff(d,a,bv,c,b[i+5],12,1200080426);c=ff(c,d,a,bv,b[i+6],17,-1473231341);bv=ff(bv,c,d,a,b[i+7],22,-45705983);a=ff(a,bv,c,d,b[i+8],7,1770035416);d=ff(d,a,bv,c,b[i+9],12,-1958414417);c=ff(c,d,a,bv,b[i+10],17,-42063);bv=ff(bv,c,d,a,b[i+11],22,-1990404162);a=ff(a,bv,c,d,b[i+12],7,1804603682);d=ff(d,a,bv,c,b[i+13],12,-40341101);c=ff(c,d,a,bv,b[i+14],17,-1502002290);bv=ff(bv,c,d,a,b[i+15],22,1236535329);a=gg(a,bv,c,d,b[i+1],5,-165796510);d=gg(d,a,bv,c,b[i+6],9,-1069501632);c=gg(c,d,a,bv,b[i+11],14,643717713);bv=gg(bv,c,d,a,b[i],20,-373897302);a=gg(a,bv,c,d,b[i+5],5,-701558691);d=gg(d,a,bv,c,b[i+10],9,38016083);c=gg(c,d,a,bv,b[i+15],14,-660478335);bv=gg(bv,c,d,a,b[i+4],20,-405537848);a=gg(a,bv,c,d,b[i+9],5,568446438);d=gg(d,a,bv,c,b[i+14],9,-1019803690);c=gg(c,d,a,bv,b[i+3],14,-187363961);bv=gg(bv,c,d,a,b[i+8],20,1163531501);a=gg(a,bv,c,d,b[i+13],5,-1444681467);d=gg(d,a,bv,c,b[i+2],9,-51403784);c=gg(c,d,a,bv,b[i+7],14,1735328473);bv=gg(bv,c,d,a,b[i+12],20,-1926607734);a=hh(a,bv,c,d,b[i+5],4,-378558);d=hh(d,a,bv,c,b[i+8],11,-2022574463);c=hh(c,d,a,bv,b[i+11],16,1839030562);bv=hh(bv,c,d,a,b[i+14],23,-35309556);a=hh(a,bv,c,d,b[i+1],4,-1530992060);d=hh(d,a,bv,c,b[i+4],11,1272893353);c=hh(c,d,a,bv,b[i+7],16,-155497632);bv=hh(bv,c,d,a,b[i+10],23,-1094730640);a=hh(a,bv,c,d,b[i+13],4,681279174);d=hh(d,a,bv,c,b[i],11,-358537222);c=hh(c,d,a,bv,b[i+3],16,-722521979);bv=hh(bv,c,d,a,b[i+6],23,76029189);a=hh(a,bv,c,d,b[i+9],4,-640364487);d=hh(d,a,bv,c,b[i+12],11,-421815835);c=hh(c,d,a,bv,b[i+15],16,530742520);bv=hh(bv,c,d,a,b[i+2],23,-995338651);a=ii(a,bv,c,d,b[i],6,-198630844);d=ii(d,a,bv,c,b[i+7],10,1126891415);c=ii(c,d,a,bv,b[i+14],15,-1416354905);bv=ii(bv,c,d,a,b[i+5],21,-57434055);a=ii(a,bv,c,d,b[i+12],6,1700485571);d=ii(d,a,bv,c,b[i+3],10,-1894986606);c=ii(c,d,a,bv,b[i+10],15,-1051523);bv=ii(bv,c,d,a,b[i+1],21,-2054922799);a=ii(a,bv,c,d,b[i+8],6,1873313359);d=ii(d,a,bv,c,b[i+15],10,-30611744);c=ii(c,d,a,bv,b[i+6],15,-1560198380);bv=ii(bv,c,d,a,b[i+13],21,1309151649);a=ii(a,bv,c,d,b[i+4],6,-145523070);d=ii(d,a,bv,c,b[i+11],10,-1120210379);c=ii(c,d,a,bv,b[i+2],15,718787259);bv=ii(bv,c,d,a,b[i+9],21,-343485551);a=add32(a,A);bv=add32(bv,B);c=add32(c,C);d=add32(d,D)}return[a,bv,c,d].map(v=>(v>>>0).toString(16).padStart(8,'0').match(/../g).map(x=>x.split('').reverse().join('')).join('')).join('')}

// ══ 变量名 ══
function varConv(){
  const v=document.getElementById('vn_in').value.trim();
  if(!v)return;
  const words=v.replace(/([A-Z])/g,' $1').replace(/[-_]+/g,' ').trim().toLowerCase().split(/\s+/);
  const cases={
    'camelCase':words.map((w,i)=>i?w[0].toUpperCase()+w.slice(1):w).join(''),
    'PascalCase':words.map(w=>w[0].toUpperCase()+w.slice(1)).join(''),
    'snake_case':words.join('_'),
    'SCREAMING_SNAKE':words.join('_').toUpperCase(),
    'kebab-case':words.join('-'),
    'dot.case':words.join('.'),
  };
  document.getElementById('vn_results').innerHTML=Object.entries(cases).map(([k,v])=>
    `<div class="result-box" style="cursor:pointer" onclick="navigator.clipboard.writeText('${v}')">
      <div style="font-size:10px;color:var(--text3);margin-bottom:4px">${k}</div>
      <div style="font-weight:700">${v}</div>
    </div>`).join('');
}

// ══ 正则 ══
function reTest(){
  const pat=document.getElementById('re_pattern').value;
  const flags=document.getElementById('re_flags').value;
  const text=document.getElementById('re_text').value;
  if(!pat){document.getElementById('re_out').textContent=text;return;}
  try{
    const re=new RegExp(pat,flags);
    const matches=[...text.matchAll(new RegExp(pat,flags.includes('g')?flags:flags+'g'))];
    document.getElementById('re_status').innerHTML='<span class="badge-ok">✓ 合法</span>';
    document.getElementById('re_cnt').textContent=`匹配 ${matches.length} 处`;
    const hl=text.replace(new RegExp(pat,flags.includes('g')?flags:flags+'g'),m=>`<mark class="regex-hl">${esc(m)}</mark>`);
    document.getElementById('re_out').innerHTML=hl;
    document.getElementById('re_matches').innerHTML=matches.slice(0,20).map((m,i)=>`<div class="kv-row"><span class="kv-k">#${i+1} [${m.index}]</span><span class="kv-v">${esc(m[0])}</span></div>`).join('');
  }catch(e){
    document.getElementById('re_status').innerHTML='<span class="badge-err">✗ '+esc(e.message)+'</span>';
  }
}

// ══ URL解析 ══
function parseUrl(){
  const v=document.getElementById('url_in').value.trim();
  if(!v){document.getElementById('url_result').innerHTML='';return;}
  try{
    const u=new URL(v);
    const params=[...u.searchParams.entries()];
    const fields=[['协议',u.protocol],['主机',u.hostname],['端口',u.port||'(默认)'],['路径',u.pathname],['Hash',u.hash||'-'],['完整Query',u.search||'-']];
    document.getElementById('url_result').innerHTML=
      fields.map(([k,v])=>`<div class="kv-row"><span class="kv-k">${k}</span><span class="kv-v">${esc(v)}</span></div>`).join('')+
      (params.length?'<div style="margin-top:8px;font-size:11px;color:var(--text3);font-weight:700">Query 参数</div>'+
        params.map(([k,v])=>`<div class="kv-row"><span class="kv-k">${esc(k)}</span><span class="kv-v">${esc(v)}</span></div>`).join(''):'');
  }catch(e){document.getElementById('url_result').innerHTML='<span style="color:var(--red)">'+esc(e.message)+'</span>';}
}
function qs2json(){
  try{const p=Object.fromEntries(new URLSearchParams(document.getElementById('qs_in').value));setOut('qs_out',JSON.stringify(p,null,2));}catch(e){setOut('qs_out',e.message,1);}
}
function json2qs(){
  try{const o=JSON.parse(document.getElementById('qs_in').value);setOut('qs_out',new URLSearchParams(o).toString());}catch(e){setOut('qs_out',e.message,1);}
}

// ══ HTTP状态码 ══
const HTTP_CODES={100:'Continue',101:'Switching Protocols',200:'OK',201:'Created',204:'No Content',301:'Moved Permanently',302:'Found',304:'Not Modified',400:'Bad Request',401:'Unauthorized',403:'Forbidden',404:'Not Found',405:'Method Not Allowed',408:'Request Timeout',409:'Conflict',413:'Payload Too Large',422:'Unprocessable Entity',429:'Too Many Requests',500:'Internal Server Error',502:'Bad Gateway',503:'Service Unavailable',504:'Gateway Timeout'};
function lookupHttp(){
  const v=document.getElementById('http_in').value.trim();
  const el=document.getElementById('http_result');
  if(!v){el.textContent='';return;}
  const code=HTTP_CODES[v];
  el.innerHTML=code?`<span class="badge-ok">${v} ${code}</span>`:`<span class="badge-err">未知状态码 ${v}</span>`;
}
document.getElementById('http_list').innerHTML=Object.entries(HTTP_CODES).map(([c,t])=>`<div class="kv-row"><span class="kv-k">${c}</span><span class="kv-v">${t}</span></div>`).join('');

// ══ 颜色 ══
function colorFromPicker(){document.getElementById('color_hex').value=document.getElementById('color_picker').value;colorFromHex();}
function colorFromHex(){
  const hex=document.getElementById('color_hex').value.trim();
  const m=hex.match(/^#?([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i);
  if(!m) return;
  const[,r,g,b]=[...m].map((x,i)=>i?parseInt(x,16):x);
  const max=Math.max(r,g,b)/255,min=Math.min(r,g,b)/255,l=(max+min)/2;
  const s=max===min?0:(l<.5?(max-min)/(max+min):(max-min)/(2-max-min));
  let h=0;if(max!==min){const d=max-min;if(max===r/255)h=(g-b)/255/d+(g<b?6:0);else if(max===g/255)h=(b-r)/255/d+2;else h=(r-g)/255/d+4;h/=6;}
  const color=`#${m[1]}${m[2]}${m[3]}`.toUpperCase();
  document.getElementById('color_picker').value=color.toLowerCase();
  document.getElementById('color_preview').style.background=color;
  document.getElementById('color_result').innerHTML=[
    ['HEX',color],['RGB',`rgb(${r}, ${g}, ${b})`],
    ['HSL',`hsl(${Math.round(h*360)}, ${Math.round(s*100)}%, ${Math.round(l*100)}%)`],
    ['RGBA',`rgba(${r}, ${g}, ${b}, 1.0)`],
    ['R/G/B',`${r} / ${g} / ${b}`],
    ['HEX(无#)',`${m[1]}${m[2]}${m[3]}`.toUpperCase()],
  ].map(([k,v])=>`<div class="result-box" style="cursor:pointer" onclick="navigator.clipboard.writeText('${v}')"><div style="font-size:10px;color:var(--text3);margin-bottom:3px">${k}</div><div style="font-weight:700">${v}</div></div>`).join('');
}
colorFromHex();

// ══ 精度计算 ══
function precCalc(){
  const a=document.getElementById('prec_a').value.trim();
  const b=document.getElementById('prec_b').value.trim();
  const op=document.getElementById('prec_op').value;
  try{
    const da=a.includes('.')?a.split('.')[1].length:0;
    const db=b.includes('.')?b.split('.')[1].length:0;
    const prec=Math.max(da,db);
    const fa=parseFloat(a),fb=parseFloat(b);
    let r;
    if(op==='+')r=(fa*10**prec+fb*10**prec)/10**prec;
    else if(op==='-')r=(fa*10**prec-fb*10**prec)/10**prec;
    else if(op==='×')r=parseFloat((fa*fb).toFixed(da+db));
    else if(op==='÷'){if(fb===0)throw new Error('除数不能为0');r=parseFloat((fa/fb).toFixed(prec+4));}
    setOut('prec_out',`${a} ${op} ${b} = ${r}`);
  }catch(e){setOut('prec_out',e.message,1);}
}
function qtyCalc(){
  const v=parseFloat(document.getElementById('qty_in').value);
  const p=parseInt(document.getElementById('qty_prec').value);
  const m=document.getElementById('qty_mode').value;
  if(isNaN(v)||isNaN(p)){setOut('qty_out','请输入有效数值',1);return;}
  const factor=10**p;
  let r;
  if(m==='floor')r=Math.floor(v*factor)/factor;
  else if(m==='ceil')r=Math.ceil(v*factor)/factor;
  else r=Math.round(v*factor)/factor;
  setOut('qty_out',r.toFixed(p)+`  (精度${p}位, ${m})`);
}

window.addEventListener('message',e=>{if(e.data?.theme)document.documentElement.setAttribute('data-theme',e.data.theme);});
</script>

<?php tool_foot(); ?>
