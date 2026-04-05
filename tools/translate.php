<?php
require 'common.php'; // 先走代理判断
require '_base.php';
tool_head('多语言翻译', '
.lang-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px;margin-top:10px}
.lang-item{background:var(--bg3);border:1px solid var(--border);border-radius:8px;padding:9px 11px}
.lang-code{font-size:10px;color:var(--text3);font-weight:700;text-transform:uppercase;letter-spacing:.5px;margin-bottom:3px}
.lang-label{font-size:10px;color:var(--text2);margin-bottom:5px}
.lang-val{font-size:13px;color:var(--text);word-break:break-word;min-height:18px;line-height:1.5}
.lang-item.loading .lang-val{color:var(--text3)}
.lang-item.error .lang-val{color:var(--red);font-size:11px}
.batch-row{background:var(--bg3);border:1px solid var(--border);border-radius:8px;padding:10px 12px;margin-bottom:8px}
.batch-row-header{display:flex;align-items:center;gap:8px;margin-bottom:8px;flex-wrap:wrap}
.batch-tag{font-size:12px;font-weight:700;color:var(--blue);font-family:monospace}
.progress-bar{height:4px;background:var(--bg4);border-radius:2px;overflow:hidden;margin-top:6px}
.progress-fill{height:100%;background:var(--blue);border-radius:2px;transition:width .2s}
.sql-block{background:var(--bg3);border:1px solid var(--border);border-radius:8px;padding:10px;font-family:monospace;font-size:12px;color:var(--text);white-space:pre-wrap;word-break:break-all;overflow-x:auto;margin-bottom:8px}
');
?>

<div class="card">
  <h3>🌐 批量多语言翻译 + SQL 生成</h3>

  <!-- 批量输入 -->
  <div style="margin-bottom:12px">
    <label>批量输入（每行一条，格式：lang_tag|type|中文文本）</label>
    <div style="font-size:11px;color:var(--text3);margin-bottom:6px">例：deposit|1|充值　　或只填中文文本（tag/type 用下面默认值）</div>
    <textarea id="batchInput" style="min-height:120px;width:100%;font-family:monospace;font-size:13px" placeholder="deposit|1|充值
withdraw|1|提现
balance|1|余额
login|2|登录"></textarea>
  </div>

  <div class="row">
    <div>
      <label>默认 lang_tag（单行无|时使用）</label>
      <input id="defTag" type="text" placeholder="lang_key" style="width:130px">
    </div>
    <div>
      <label>默认 type</label>
      <input id="defType" type="number" placeholder="1" value="1" style="width:70px">
    </div>
    <div>
      <label>源语言</label>
      <select id="srcLang">
        <option value="zh-CN" selected>中文</option>
        <option value="en">英文</option>
        <option value="auto">自动</option>
      </select>
    </div>
    <button class="btn btn-blue" id="btnTrans" onclick="doTranslate()">🔄 开始翻译</button>
  </div>

  <div id="progressWrap" style="display:none">
    <div style="display:flex;justify-content:space-between;font-size:12px;color:var(--text2);margin-bottom:4px">
      <span id="progressText">翻译中...</span>
      <span id="progressPct">0%</span>
    </div>
    <div class="progress-bar"><div class="progress-fill" id="progressFill" style="width:0%"></div></div>
  </div>
</div>

<!-- 翻译预览（折叠） -->
<div class="card" id="previewCard" style="display:none">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
    <h3>翻译结果预览</h3>
    <button class="btn btn-blue" style="padding:4px 12px;font-size:12px" onclick="togglePreview()">展开/收起</button>
  </div>
  <div id="previewBody" style="display:none"></div>
</div>

<!-- SQL 汇总 -->
<div class="card" id="sqlCard" style="display:none">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
    <h3>生成 SQL <span class="text2" id="sqlCount"></span></h3>
    <div style="display:flex;gap:8px">
      <button class="btn btn-green" onclick="copyAllSql()">📋 复制全部</button>
      <button class="btn btn-blue" onclick="downloadSql()">⬇️ 下载 .sql</button>
    </div>
  </div>
  <div id="sqlOutput"></div>
</div>

<script>
const PROXY = '../tools/common.php';

const langs = [
  {code:'zh_CN', gt:'zh-CN', label:'简体中文'},
  {code:'zh_HK', gt:'zh-TW', label:'繁体中文'},
  {code:'en',    gt:'en',    label:'English'},
  {code:'ja',    gt:'ja',    label:'日本語'},
  {code:'ko',    gt:'ko',    label:'한국어'},
  {code:'ar',    gt:'ar',    label:'العربية'},
  {code:'fr',    gt:'fr',    label:'Français'},
  {code:'es',    gt:'es',    label:'Español'},
  {code:'ru',    gt:'ru',    label:'Русский'},
  {code:'de',    gt:'de',    label:'Deutsch'},
  {code:'pt',    gt:'pt',    label:'Português'},
  {code:'hi',    gt:'hi',    label:'हिन्दी'},
  {code:'vi',    gt:'vi',    label:'Tiếng Việt'},
  {code:'tl',    gt:'tl',    label:'Filipino'},
  {code:'th',    gt:'th',    label:'ภาษาไทย'},
  {code:'tr',    gt:'tr',    label:'Türkçe'},
  {code:'it',    gt:'it',    label:'Italiano'},
  {code:'id',    gt:'id',    label:'Bahasa Indonesia'},
];

let allSqlLines = [];
let allResults = []; // [{tag, type, text, translations:{code:val}}]

async function translateOne(text, from, toLang) {
  const qs = new URLSearchParams({
    proxy: 'translate', client: 'gtx', sl: from, tl: toLang, dt: 't', q: text
  }).toString();
  const r = await fetch(PROXY + '?' + qs);
  const d = await r.json();
  if (Array.isArray(d) && d[0]) return d[0].map(s => s[0]||'').join('');
  return '';
}

function parseLines(raw) {
  const defTag  = document.getElementById('defTag').value.trim();
  const defType = parseInt(document.getElementById('defType').value) || 1;
  return raw.split('\n').map((line, i) => {
    line = line.trim();
    if (!line) return null;
    const parts = line.split('|');
    if (parts.length >= 3) {
      return { tag: parts[0].trim(), type: parseInt(parts[1])||defType, text: parts.slice(2).join('|').trim() };
    } else if (parts.length === 2) {
      return { tag: parts[0].trim(), type: defType, text: parts[1].trim() };
    } else {
      return { tag: defTag || ('row_'+(i+1)), type: defType, text: line };
    }
  }).filter(Boolean);
}

function esc(s){ return String(s).replace(/\\/g,'\\\\').replace(/'/g,"\\'"); }
function escHtml(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

function buildSql(item) {
  const vals = langs.map(l => `'${esc(item.translations[l.code]||'')}'`);
  return `INSERT INTO static_lang (
  lang_tag, \`type\`,
  ${langs.map(l=>l.code).join(', ')}
) VALUES (
  '${esc(item.tag)}',
  ${item.type},
  ${vals.join(',\n  ')}
);`;
}

async function doTranslate() {
  const raw = document.getElementById('batchInput').value;
  const rows = parseLines(raw);
  if (!rows.length) { alert('请输入待翻译内容'); return; }

  const from = document.getElementById('srcLang').value;
  const btn  = document.getElementById('btnTrans');
  btn.disabled = true;
  btn.textContent = '⏳ 翻译中...';
  document.getElementById('progressWrap').style.display = 'block';

  allResults = [];
  allSqlLines = [];
  const total = rows.length * langs.length;
  let done = 0;

  const updateProgress = () => {
    const pct = Math.round(done / total * 100);
    document.getElementById('progressFill').style.width = pct + '%';
    document.getElementById('progressPct').textContent = pct + '%';
    document.getElementById('progressText').textContent =
      `翻译中 ${done}/${total} (${rows.filter((r,i)=>i < Math.floor(done/langs.length)).length}/${rows.length} 条)`;
  };

  // 逐条翻译（每条并发 18 语言）
  for (const row of rows) {
    row.translations = {};
    await Promise.all(langs.map(async l => {
      try {
        row.translations[l.code] = await translateOne(row.text, from, l.gt);
      } catch(e) {
        row.translations[l.code] = '';
      }
      done++;
      updateProgress();
    }));
    allResults.push(row);
  }

  document.getElementById('progressText').textContent = `✅ 翻译完成，共 ${rows.length} 条`;
  btn.disabled = false;
  btn.textContent = '🔄 开始翻译';

  renderPreview();
  renderSql();
}

function renderPreview() {
  const card = document.getElementById('previewCard');
  const body = document.getElementById('previewBody');
  card.style.display = 'block';

  body.innerHTML = allResults.map(item => {
    const langHtml = langs.map(l => `
      <div class="lang-item">
        <div class="lang-code">${l.code}</div>
        <div class="lang-label">${l.label}</div>
        <div class="lang-val">${escHtml(item.translations[l.code]||'')}</div>
      </div>`).join('');
    return `<div class="batch-row">
      <div class="batch-row-header">
        <span class="batch-tag">${escHtml(item.tag)}</span>
        <span class="tag tag-blue">type: ${item.type}</span>
        <span class="text2">${escHtml(item.text)}</span>
      </div>
      <div class="lang-grid">${langHtml}</div>
    </div>`;
  }).join('');
}

function renderSql() {
  const card = document.getElementById('sqlCard');
  card.style.display = 'block';
  document.getElementById('sqlCount').textContent = `(${allResults.length} 条)`;

  allSqlLines = allResults.map(buildSql);

  document.getElementById('sqlOutput').innerHTML = allSqlLines.map((sql, i) => `
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px">
      <span class="text2" style="font-size:12px"># ${allResults[i].tag} | type ${allResults[i].type} | ${escHtml(allResults[i].text)}</span>
      <button class="btn btn-blue" style="padding:2px 10px;font-size:11px" onclick="copySingle(${i})">复制</button>
    </div>
    <div class="sql-block">${escHtml(sql)}</div>
  `).join('');
}

function togglePreview() {
  const el = document.getElementById('previewBody');
  el.style.display = el.style.display === 'none' ? 'block' : 'none';
}

function copySingle(idx) {
  navigator.clipboard.writeText(allSqlLines[idx]).then(() => {
    event.target.textContent = '✅';
    setTimeout(()=>{ event.target.textContent='复制'; }, 1500);
  });
}

function copyAllSql() {
  const all = allSqlLines.join('\n\n');
  navigator.clipboard.writeText(all).then(() => {
    const btn = event.target;
    btn.textContent = '✅ 已复制';
    setTimeout(()=>{ btn.textContent='📋 复制全部'; }, 2000);
  });
}

function downloadSql() {
  const all = allSqlLines.join('\n\n');
  const blob = new Blob([all], {type:'text/plain;charset=utf-8'});
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = 'translations_' + new Date().toISOString().slice(0,19).replace(/:/g,'-') + '.sql';
  a.click();
}
</script>

<?php tool_foot(); ?>
