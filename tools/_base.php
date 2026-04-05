<?php
// 公共 HTML head + 主题样式（iframe 内页面通用）
function tool_head(string $title, string $extraCss = '') {
    echo <<<HTML
<!DOCTYPE html>
<html lang="zh">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{$title}</title>
<style>
:root{
  --bg:#0d1117;--bg2:#161b22;--bg3:#21262d;--bg4:#30363d;
  --text:#c9d1d9;--text2:#8b949e;--text3:#6e7681;
  --border:#30363d;--border2:#21262d;
  --green:#3fb950;--yellow:#e3b341;--red:#f85149;--blue:#58a6ff;
  --green-bg:#0d2a0d;--yellow-bg:#2d2200;--red-bg:#3d1c1c;--blue-bg:#0c1e36;
}
[data-theme=light]{
  --bg:#f6f8fa;--bg2:#ffffff;--bg3:#f0f2f5;--bg4:#d0d7de;
  --text:#1f2328;--text2:#57606a;--text3:#8c959f;
  --border:#d0d7de;--border2:#e6eaef;
  --green:#1a7f37;--yellow:#9a6700;--red:#cf222e;--blue:#0969da;
  --green-bg:#dafbe1;--yellow-bg:#fff8c5;--red-bg:#ffebe9;--blue-bg:#ddf4ff;
}
*{box-sizing:border-box;margin:0;padding:0}
body{background:var(--bg);color:var(--text);font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',system-ui,sans-serif;font-size:14px;padding:14px}
h3{font-size:15px;font-weight:700;color:var(--text);margin-bottom:12px}
.card{background:var(--bg2);border:1px solid var(--border);border-radius:10px;padding:14px;margin-bottom:12px}
.row{display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;margin-bottom:10px}
label{font-size:11px;color:var(--text2);display:block;margin-bottom:4px;font-weight:600;text-transform:uppercase;letter-spacing:.4px}
input,select,textarea{background:var(--bg3);border:1px solid var(--border);border-radius:7px;color:var(--text);font-size:13px;padding:7px 10px;outline:none;transition:.15s}
input:focus,select:focus,textarea:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(88,166,255,.1)}
textarea{resize:vertical;width:100%;min-height:80px;font-family:monospace}
.btn{padding:7px 16px;border-radius:7px;border:none;font-size:13px;font-weight:600;cursor:pointer;transition:.15s;white-space:nowrap}
.btn-blue{background:var(--blue-bg);color:var(--blue);border:1px solid var(--blue)}
.btn-green{background:var(--green-bg);color:var(--green);border:1px solid var(--green)}
.btn-red{background:var(--red-bg);color:var(--red);border:1px solid var(--red)}
.btn:active{opacity:.75;transform:scale(.97)}
.btn:disabled{opacity:.4;cursor:not-allowed}
pre.result{background:var(--bg3);border:1px solid var(--border);border-radius:8px;padding:12px;font-size:12px;font-family:monospace;overflow:auto;max-height:500px;white-space:pre-wrap;word-break:break-all;color:var(--text)}
.tag{display:inline-block;padding:2px 7px;border-radius:12px;font-size:11px;font-weight:600}
.tag-ok{background:var(--green-bg);color:var(--green)}
.tag-err{background:var(--red-bg);color:var(--red)}
.tag-warn{background:var(--yellow-bg);color:var(--yellow)}
.tag-blue{background:var(--blue-bg);color:var(--blue)}
.divider{border:none;border-top:1px solid var(--border);margin:14px 0}
.text2{color:var(--text2);font-size:12px}
.mono{font-family:monospace}
.spin{animation:spin 1s linear infinite;display:inline-block}
@keyframes spin{to{transform:rotate(360deg)}}
{$extraCss}
</style>
</head>
<body>
HTML;
}

function tool_foot() {
    // 监听父页面主题切换
    echo <<<HTML
<script>
window.addEventListener('message', function(e){
  if(e.data && e.data.theme) {
    document.documentElement.setAttribute('data-theme', e.data.theme);
  }
});
// 获取父页面当前主题
try {
  var t = window.parent.document.documentElement.getAttribute('data-theme');
  if(t) document.documentElement.setAttribute('data-theme', t);
} catch(e){}
</script>

<!-- AGENT FAB -->
<style>
#agentFab{position:fixed;bottom:16px;right:16px;width:48px;height:48px;border-radius:50%;background:#1f6feb;border:2px solid #388bfd;display:flex;align-items:center;justify-content:center;font-size:22px;cursor:pointer;z-index:9999;box-shadow:0 4px 16px rgba(31,111,235,.5);transition:.2s;user-select:none;-webkit-tap-highlight-color:transparent}
#agentFab:active{transform:scale(.88)}
#agentFab.busy{background:#1a5c2a;border-color:#3fb950;box-shadow:0 4px 16px rgba(63,185,80,.5);animation:agentPulse 2s ease-in-out infinite}
@keyframes agentPulse{0%,100%{box-shadow:0 4px 16px rgba(63,185,80,.5)}50%{box-shadow:0 4px 24px rgba(63,185,80,.9)}}
#agentOverlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:10000}
#agentPanel{display:none;position:fixed;bottom:0;left:0;right:0;max-height:68vh;background:#161b22;border-radius:18px 18px 0 0;border-top:1px solid #30363d;z-index:10001;padding:18px 16px 28px;overflow-y:auto}
#agentOverlay.open,#agentPanel.open{display:block}
</style>
<div id="agentFab" onclick="agentToggle()" title="Agent 状态">🤖</div>
<div id="agentOverlay" onclick="agentToggle()"></div>
<div id="agentPanel">
  <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px">
    <span style="font-size:16px;font-weight:700;color:#f0f6fc">🤖 Agent 实时状态</span>
    <button onclick="agentToggle()" style="background:none;border:none;color:#8b949e;font-size:20px;cursor:pointer;padding:4px;line-height:1">✕</button>
  </div>
  <div id="agentContent"><div style="color:#6e7681;text-align:center;padding:24px 0">加载中...</div></div>
  <div style="margin-top:14px;text-align:center">
    <button onclick="agentRefresh()" style="background:#21262d;border:1px solid #30363d;color:#8b949e;border-radius:8px;padding:7px 18px;font-size:12px;cursor:pointer">🔄 刷新</button>
  </div>
</div>
<script>
let _agentTimer=null;
function agentToggle(){const ov=document.getElementById('agentOverlay'),pn=document.getElementById('agentPanel'),open=!pn.classList.contains('open');ov.classList.toggle('open',open);pn.classList.toggle('open',open);if(open){agentRefresh();_agentTimer=setInterval(agentRefresh,30000);}else{clearInterval(_agentTimer);}}
async function agentRefresh(){const el=document.getElementById('agentContent');try{const d=await fetch('/monitor/agent_status.php?_='+Date.now()).then(r=>r.json());const isIdle=d.status==='idle';document.getElementById('agentFab').classList.toggle('busy',!isIdle);const tc=isIdle?'#8b949e':'#3fb950',ico=isIdle?'💤':'⚡';const busyBar=(!isIdle&&d.busy_until>0)?'<div style="margin-top:8px;font-size:11px;color:#6e7681">预计任务结束：'+new Date(d.busy_until*1000).toLocaleTimeString('zh-CN')+'</div>':'';const noteHtml=d.note?'<div style="margin-top:10px;background:#21262d;border-radius:8px;padding:10px 12px;font-size:12px;color:#8b949e;line-height:1.6">'+d.note+'</div>':'';el.innerHTML='<div style="background:#21262d;border-radius:12px;padding:14px 16px;border-left:3px solid '+(isIdle?'#30363d':'#3fb950')+'"><div style="font-size:17px;font-weight:700;color:'+tc+'">'+ico+' '+(d.task||'未知')+'</div><div style="margin-top:6px;font-size:11px;color:#6e7681">最后更新：'+(d.updated_str||'—')+'</div>'+busyBar+'</div>'+noteHtml;}catch(e){document.getElementById('agentContent').innerHTML='<div style="color:#f85149;font-size:13px;text-align:center">⚠️ 加载失败：'+e.message+'</div>';}}
setInterval(async()=>{try{const d=await fetch('/monitor/agent_status.php?_='+Date.now()).then(r=>r.json());document.getElementById('agentFab').classList.toggle('busy',d.status!=='idle');}catch(e){}},120000);
</script>
</body></html>
HTML;
}
