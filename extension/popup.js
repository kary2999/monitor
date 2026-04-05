// 获取 Agent 状态
async function fetchStatus() {
  try {
    const resp = await fetch('http://34.84.1.127/monitor/agent_status.php?_=' + Date.now());
    const data = await resp.json();
    
    const dot = document.getElementById('statusDot');
    const text = document.getElementById('statusText');
    const task = document.getElementById('statusTask');
    
    if (data.status === 'idle') {
      dot.classList.remove('busy');
      text.textContent = '🟢 Agent 空闲';
      task.textContent = data.task || '等待任务...';
    } else {
      dot.classList.add('busy');
      text.textContent = '🟠 Agent 工作中';
      task.textContent = data.task || '执行任务中...';
    }
  } catch (e) {
    document.getElementById('statusText').textContent = '⚠️ 无法连接服务器';
    document.getElementById('statusTask').textContent = e.message;
  }
}

// 页面加载时获取状态
document.addEventListener('DOMContentLoaded', fetchStatus);
