<?php require '_base.php'; tool_head('WebSocket 工具'); ?>
<script src="../assets/pako.min.js"></script>

<div class="card">
  <h3>🔌 WebSocket 调试工具</h3>
  <div class="row">
    <div style="flex:1;min-width:200px">
      <label>WebSocket URL</label>
      <input id="wsUrl" type="text" style="width:100%" value="wss://mx-wsv3.hxexchge.com/?m=DtwRNPydXvc7RuRWDW/YdrYHIZetp9H29xqeXWsWQI5pY3n1VKUTsI1zVZ39qo6/W809GTTi3k7xMsCXIA26Aftzew==&k=VABXqC42ZiVrz8reUwSW">
    </div>
  </div>
  <div class="row">
    <div>
      <label>收包解压</label>
      <select id="wsCompress">
        <option value="0">不解压</option>
        <option value="gzip" selected>gzip (1f 8b)</option>
        <option value="zlib">zlib (78 9c)</option>
        <option value="deflate">deflate-raw</option>
      </select>
    </div>
    <div>
      <label>消息格式</label>
      <select id="wsMsgType">
        <option value="text">Text</option>
        <option value="binary">Binary (hex)</option>
      </select>
    </div>
    <button class="btn btn-green" id="btnConnect" onclick="wsConnect()">连接</button>
    <button class="btn btn-red" id="btnDisconnect" onclick="wsDisconnect()" disabled>断开</button>
    <button class="btn btn-blue" onclick="wsClear()">清空</button>
  </div>
  <div style="display:flex;gap:6px;align-items:center;margin-bottom:8px">
    <span id="wsStatus" class="tag tag-err">● 未连接</span>
    <span class="text2" id="wsStatInfo"></span>
  </div>
</div>

<div class="card">
  <h3>发送消息</h3>
  <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px">
    <button class="btn btn-blue" style="font-size:12px;padding:4px 10px" onclick="$('wsMsg').value=templates[0]">订阅 marketM</button>
    <button class="btn btn-blue" style="font-size:12px;padding:4px 10px" onclick="$('wsMsg').value=templates[1]">订阅深度</button>
    <button class="btn btn-blue" style="font-size:12px;padding:4px 10px" onclick="$('wsMsg').value=templates[2]">ping</button>
    <button class="btn btn-blue" style="font-size:12px;padding:4px 10px" onclick="$('wsMsg').value=templates[3]">深度(MX格式)</button>
  </div>
  <textarea id="wsMsg" style="min-height:60px">{"action":"Topic.sub","data":{"type":"marketM","app_id":"AwyOTFRlsfQ5mRkqwCNaEd5T"}}</textarea>
  <div class="row" style="margin-top:8px;margin-bottom:0">
    <button class="btn btn-blue" onclick="wsSend()" id="btnSend" disabled>发送</button>
    <label style="margin:0;display:flex;align-items:center;gap:4px;font-size:12px;text-transform:none;letter-spacing:0">
      <input type="checkbox" id="autoSend"> 自动发送间隔(ms)
    </label>
    <input id="autoInterval" type="number" value="3000" style="width:80px">
  </div>
</div>

<div class="card" style="padding:10px">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
    <h3 style="margin:0">消息日志 <span class="text2" id="msgCount">(0)</span></h3>
    <div style="display:flex;gap:6px">
      <label style="margin:0;display:flex;align-items:center;gap:4px;font-size:12px;text-transform:none;letter-spacing:0">
        <input type="checkbox" id="autoScroll" checked> 自动滚动
      </label>
      <label style="margin:0;display:flex;align-items:center;gap:4px;font-size:12px;text-transform:none;letter-spacing:0">
        <input type="checkbox" id="showSent" checked> 显示发送
      </label>
    </div>
  </div>
  <div id="wsLog" style="background:var(--bg3);border:1px solid var(--border);border-radius:8px;padding:10px;
    height:320px;overflow-y:auto;font-family:monospace;font-size:12px;line-height:1.6"></div>
</div>

<script>
let ws = null, msgCount = 0, autoTimer = null;

const $ = id => document.getElementById(id);

function wsLog(msg, type) {
  const log = $('wsLog');
  const t = new Date().toISOString().substring(11,23);
  const colors = {recv:'#3fb950',send:'#58a6ff',sys:'#8b949e',err:'#f85149'};
  const labels = {recv:'◀ RECV',send:'▶ SEND',sys:'ℹ SYS',err:'✕ ERR'};
  const div = document.createElement('div');
  div.style.cssText = `color:${colors[type]||'#c9d1d9'};margin-bottom:3px;border-bottom:1px solid var(--border2);padding-bottom:3px`;
  div.innerHTML = `<span style="color:var(--text3)">[${t}]</span> <b>${labels[type]||type}</b> ${escHtml(msg)}`;
  log.appendChild(div);
  if ($('autoScroll').checked) log.scrollTop = log.scrollHeight;
  msgCount++;
  $('msgCount').textContent = `(${msgCount})`;
}

function escHtml(s) {
  return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

function wsConnect() {
  const url = $('wsUrl').value.trim();
  if (!url) { alert('请输入 WebSocket URL'); return; }
  if (ws) ws.close();
  wsLog('正在连接 ' + url, 'sys');
  $('wsStatus').textContent = '● 连接中';
  $('wsStatus').className = 'tag tag-warn';
  try {
    // 注意：permessage-deflate 需服务端支持，浏览器 WebSocket 不能手动指定
    ws = new WebSocket(url);
    ws.binaryType = 'arraybuffer';
    ws.onopen = () => {
      wsLog('连接成功', 'sys');
      $('wsStatus').textContent = '● 已连接';
      $('wsStatus').className = 'tag tag-ok';
      $('btnConnect').disabled = true;
      $('btnDisconnect').disabled = false;
      $('btnSend').disabled = false;
      // 尝试读取 permessage-deflate 扩展
      const ext = ws.extensions || '';
      $('wsStatInfo').textContent = ext ? '扩展: ' + ext : '';
      startAutoSend();
    };
    ws.onmessage = e => {
      let data = e.data;
      const compress = $('wsCompress').value;
      if (data instanceof ArrayBuffer) {
        const arr = new Uint8Array(data);
        if (compress !== '0') {
          try {
            let decoded;
            if (compress === 'gzip') {
              decoded = pako.ungzip(arr, {to: 'string'});
            } else if (compress === 'zlib') {
              decoded = pako.inflate(arr, {to: 'string'});
            } else {
              decoded = pako.inflateRaw(arr, {to: 'string'});
            }
            wsLog(tryPrettyJson(decoded), 'recv');
            return;
          } catch(err) {
            wsLog('[解压失败: ' + err.message + '] raw hex: ' + Array.from(arr.slice(0,40)).map(b=>b.toString(16).padStart(2,'0')).join(' '), 'err');
            return;
          }
        }
        // 不解压，直接显示 hex
        data = '[Binary ' + arr.length + 'B] ' + Array.from(arr.slice(0,40)).map(b=>b.toString(16).padStart(2,'0')).join(' ') + (arr.length>40?'...':'');
      }
      wsLog(tryPrettyJson(data), 'recv');
    };
    ws.onerror = e => wsLog('连接错误', 'err');
    ws.onclose = e => {
      wsLog(`连接关闭 code=${e.code} reason=${e.reason||'无'}`, 'sys');
      $('wsStatus').textContent = '● 已断开';
      $('wsStatus').className = 'tag tag-err';
      $('btnConnect').disabled = false;
      $('btnDisconnect').disabled = true;
      $('btnSend').disabled = true;
      stopAutoSend();
    };
  } catch(e) {
    wsLog('创建连接失败: ' + e.message, 'err');
  }
}

function tryPrettyJson(s) {
  try { return JSON.stringify(JSON.parse(s), null, 2); } catch(e) { return s; }
}

function wsDisconnect() { if(ws) ws.close(1000, 'manual close'); }

function wsSend() {
  if (!ws || ws.readyState !== 1) { wsLog('未连接', 'err'); return; }
  const msg = $('wsMsg').value;
  try {
    ws.send(msg);
    if ($('showSent').checked) wsLog(msg, 'send');
  } catch(e) { wsLog('发送失败: ' + e.message, 'err'); }
}

function startAutoSend() {
  stopAutoSend();
  if (!$('autoSend').checked) return;
  const ms = parseInt($('autoInterval').value) || 3000;
  autoTimer = setInterval(wsSend, ms);
}

$('autoSend').addEventListener('change', () => {
  if ($('autoSend').checked) startAutoSend(); else stopAutoSend();
});

function stopAutoSend() { if(autoTimer){ clearInterval(autoTimer); autoTimer=null; } }

function wsClear() { $('wsLog').innerHTML = ''; msgCount = 0; $('msgCount').textContent='(0)'; }

// 快速模板
const templates = [
  '{"action":"Topic.sub","data":{"type":"marketM","app_id":"AwyOTFRlsfQ5mRkqwCNaEd5T"}}',
  '{"action":"Topic.sub","data":{"type":"depth","app_id":"AwyOTFRlsfQ5mRkqwCNaEd5T","symbol":"btc_usdt"}}',
  '{"type":"ping"}',
  '{"op":"subscribe","args":["spot@depth@symbol=btc_usdt"]}',
];
</script>



<?php tool_foot(); ?>
