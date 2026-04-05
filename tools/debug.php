<?php
require 'common.php';
require '_base.php';
tool_head('现货调试工具');
?>

<!-- 查询用户 -->
<div class="card">
  <h3>🔍 现货查问题</h3>
  <div class="row">
    <div>
      <label>channel_user_id</label>
      <input id="d_cuid" type="text" placeholder="34752575" style="width:130px">
    </div>
    <div>
      <label>channel_id</label>
      <input id="d_cid" type="text" placeholder="201" style="width:90px">
    </div>
    <button class="btn btn-blue" onclick="queryUser()">查询</button>
  </div>
  <pre class="result" id="r_user" style="display:none"></pre>
</div>

<!-- 对账 -->
<div class="card">
  <h3>📋 现货用户对账</h3>
  <div class="row">
    <div>
      <label>user_id</label>
      <input id="d_uid" type="text" placeholder="1000006" style="width:130px">
    </div>
    <button class="btn btn-blue" onclick="queryUserLoad()">对账</button>
  </div>
  <pre class="result" id="r_load" style="display:none"></pre>
</div>

<script>
async function apiFetch(url, params) {
  const qs = new URLSearchParams(params).toString();
  const res = await fetch(url + '?' + qs);
  const text = await res.text();
  try { return JSON.stringify(JSON.parse(text), null, 2); } catch(e) { return text; }
}

async function queryUser() {
  const el = document.getElementById('r_user');
  el.style.display = 'block';
  el.textContent = '⏳ 查询中...';
  try {
    el.textContent = await apiFetch('https://app.nn88zl.com/spot/read/debug/user', {
      channel_user_id: document.getElementById('d_cuid').value || '34752575',
      channel_id: document.getElementById('d_cid').value || '201'
    });
  } catch(e) { el.textContent = '❌ ' + e.message; }
}

async function queryUserLoad() {
  const el = document.getElementById('r_load');
  el.style.display = 'block';
  el.textContent = '⏳ 对账中...';
  try {
    el.textContent = await apiFetch('https://app.nn88zl.com/spot/read/debug/userLoad', {
      user_id: document.getElementById('d_uid').value || '1000006'
    });
  } catch(e) { el.textContent = '❌ ' + e.message; }
}
</script>

<?php tool_foot(); ?>
