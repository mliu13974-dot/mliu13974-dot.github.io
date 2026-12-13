/**
 * 短视频解析 - 桌面版主进程
 * 启动内置 PHP 服务（双实例），再用原生窗口加载界面。
 */
const { app, BrowserWindow, shell, dialog, Menu, session } = require('electron');
const path = require('path');
const fs = require('fs');
const net = require('net');
const http = require('http');
const { spawn, spawnSync } = require('child_process');

const ROOT = path.resolve(__dirname, '..');
const LOG_DIR = path.join(ROOT, 'logs');
const APP_TITLE = 'ShortParse';
const ICON = path.join(ROOT, 'build', 'icon.ico');

/* 随安装包分发的 PHP 运行时（安装后免装 PHP，换机也能直接用） */
const BUILTIN_PHP_DIR = path.join(ROOT, 'runtime', 'php');
const BUILTIN_PHP = path.join(BUILTIN_PHP_DIR, 'php.exe');

/* 部分机器的 GPU 进程会间歇崩溃（exit_code=5）并直接把主进程带走，
   表现为窗口闪退、内网服务一起断。把 GPU 收进主进程内并关闭合成器，
   可以避开独立 GPU 进程崩溃导致的 FATAL 退出。 */
app.commandLine.appendSwitch('in-process-gpu');
app.commandLine.appendSwitch('disable-gpu-compositing');
app.commandLine.appendSwitch('disable-software-rasterizer');

let mainWindow = null;
let phpProcs = [];
let publicPort = 0;
let relaunching = false;

/* 渲染进程曾在 GPU 上崩溃过：直接以软件渲染启动，避免反复崩溃。
   一旦触发即长期生效——GPU 崩溃往往是驱动层面的老问题，
   反复自动恢复会让用户每隔几天又白屏一次。*/
const GPU_FLAG = path.join(app.getPath('userData'), 'gpu-crash.flag');
try {
  if (fs.existsSync(GPU_FLAG)) {
    const ts = parseInt(fs.readFileSync(GPU_FLAG, 'utf8'), 10) || 0;
    if (Date.now() - ts < 365 * 24 * 3600 * 1000) {
      app.disableHardwareAcceleration();
      app.commandLine.appendSwitch('disable-gpu');
      logLine('gpu: 使用软件渲染模式');
    }
  }
} catch (_) { /* ignore */ }

/* ------------------------------------------------------------------ */
/* 工具                                                                */
/* ------------------------------------------------------------------ */

function logLine(msg) {
  try {
    if (!fs.existsSync(LOG_DIR)) fs.mkdirSync(LOG_DIR, { recursive: true });
    fs.appendFileSync(
      path.join(LOG_DIR, 'desktop.log'),
      `[${new Date().toISOString()}] ${msg}\n`
    );
  } catch (_) { /* ignore */ }
  try {
    if (!fs.existsSync(LOG_DIR)) fs.mkdirSync(LOG_DIR, { recursive: true });
    fs.appendFileSync(
      path.join(LOG_DIR, 'boot.log'),
      `[${new Date().toISOString()}] ${msg}\n`
    );
  } catch (_) { /* ignore */ }
}

function fileExists(p) {
  try { return !!p && fs.existsSync(p); } catch (_) { return false; }
}

/** 在 WinGet 包目录里找 php.exe */
function scanWingetPhp() {
  const base = path.join(process.env.LOCALAPPDATA || '', 'Microsoft', 'WinGet', 'Packages');
  if (!fileExists(base)) return null;
  let dirs = [];
  try { dirs = fs.readdirSync(base); } catch (_) { return null; }
  const hits = dirs.filter((d) => /^PHP\.PHP/i.test(d)).sort().reverse();
  for (const d of hits) {
    const exe = path.join(base, d, 'php.exe');
    if (fileExists(exe)) return exe;
  }
  return null;
}

/**
 * 定位 PHP：优先使用安装包自带的 runtime/php，其次是系统已装的 PHP。
 * 返回 { exe, dir, builtin } 或 null。
 */
function findPhp() {
  if (fileExists(BUILTIN_PHP)) {
    return { exe: BUILTIN_PHP, dir: BUILTIN_PHP_DIR, builtin: true };
  }
  const candidates = [
    process.env.SV_PHP,
    path.join(process.env.LOCALAPPDATA || '', 'Microsoft', 'WinGet', 'Links', 'php.exe'),
    scanWingetPhp(),
    'C:\\php\\php.exe',
    'C:\\xampp\\php\\php.exe',
    'C:\\wamp64\\bin\\php\\php.exe'
  ];
  for (const c of candidates) {
    if (fileExists(c)) return { exe: c, dir: path.dirname(c), builtin: false };
  }
  const r = spawnSync('where', ['php'], { windowsHide: true, encoding: 'utf8' });
  if (r.status === 0 && r.stdout) {
    const first = r.stdout.split(/\r?\n/).map((s) => s.trim()).filter(Boolean)[0];
    if (fileExists(first)) return { exe: first, dir: path.dirname(first), builtin: false };
  }
  return null;
}

/** 内置 PHP 需要显式指定 ini 与扩展目录（系统 PHP 则沿用其自身配置） */
function phpBaseArgs(php) {
  if (!php || !php.builtin) return [];
  return [
    '-c', path.join(php.dir, 'php.ini'),
    '-d', 'extension_dir=' + path.join(php.dir, 'ext')
  ];
}

function findYtDlp() {
  const candidates = [
    process.env.YT_DLP,
    path.join(process.env.USERPROFILE || '', 'bin', 'yt-dlp.exe'),
    path.join(ROOT, 'bin', 'yt-dlp.exe'),
    path.join(ROOT, 'tools', 'yt-dlp.exe')
  ];
  for (const c of candidates) {
    if (fileExists(c)) return c;
  }
  return '';
}

function portFree(port) {
  return new Promise((resolve) => {
    const srv = net.createServer();
    srv.once('error', () => resolve(false));
    srv.once('listening', () => srv.close(() => resolve(true)));
    srv.listen(port, '127.0.0.1');
  });
}

async function pickPort(start) {
  for (let p = start; p < start + 60; p++) {
    if (await portFree(p)) return p;
  }
  return start;
}

function probeHttp(port) {
  return new Promise((resolve) => {
    const req = http.get(
      { host: '127.0.0.1', port, path: '/', timeout: 1200 },
      (res) => {
        let body = '';
        res.setEncoding('utf8');
        res.on('data', (c) => { if (body.length < 4000) body += c; });
        res.on('end', () => resolve(res.statusCode === 200 && /短视频|short-?videos/i.test(body)));
      }
    );
    req.on('error', () => resolve(false));
    req.on('timeout', () => { req.destroy(); resolve(false); });
  });
}

function waitPort(port, timeoutMs) {
  const deadline = Date.now() + timeoutMs;
  return new Promise((resolve) => {
    const tick = () => {
      const sock = net.connect(port, '127.0.0.1');
      sock.setTimeout(600);
      sock.once('connect', () => { sock.destroy(); resolve(true); });
      const fail = () => {
        sock.destroy();
        if (Date.now() > deadline) resolve(false);
        else setTimeout(tick, 250);
      };
      sock.once('error', fail);
      sock.once('timeout', fail);
    };
    tick();
  });
}

/* ------------------------------------------------------------------ */
/* PHP 服务                                                            */
/* ------------------------------------------------------------------ */

/**
 * 构造 PHP 子进程环境。
 * 注意：Windows 环境变量名大小写不敏感，但 JS 对象的键大小写敏感。
 * 若直接 Object.assign 复制后写 env.PATH，而原键名其实是 "Path"，
 * env.PATH 就是 undefined —— 结果把整个 PATH 覆盖成只剩内置目录，
 * PHP 里的 exec('chcp ...')、yt-dlp 等系统命令全部找不到，表现为解析卡死。
 */
function buildEnv(innerPort, pubPort, phpDir) {
  const env = Object.assign({}, process.env);

  // 定位真实存在的 PATH 键并统一，删掉其它大小写变体
  const pathKey = Object.keys(env).find((k) => k.toUpperCase() === 'PATH') || 'PATH';
  for (const k of Object.keys(env)) {
    if (k.toUpperCase() === 'PATH' && k !== pathKey) delete env[k];
  }
  const oldPath = env[pathKey] || '';

  const sysRoot = process.env.SystemRoot || process.env.windir || 'C:\\Windows';
  const parts = [phpDir];
  if (process.env.USERPROFILE) parts.push(path.join(process.env.USERPROFILE, 'bin'));
  parts.push(...oldPath.split(';'));
  // 兜底：无论原 PATH 是否完整，保证系统目录在列
  parts.push(path.join(sysRoot, 'System32'), path.join(sysRoot, 'System32', 'Wbem'), sysRoot);

  const seen = new Set();
  const merged = [];
  for (const p of parts) {
    const s = String(p || '').trim();
    if (!s) continue;
    const key = s.replace(/[\\/]+$/, '').toLowerCase();
    if (seen.has(key)) continue;
    seen.add(key);
    merged.push(s);
  }
  env[pathKey] = merged.join(';');

  env.SV_BASE_URL = `http://127.0.0.1:${innerPort}`;
  env.SV_PUBLIC_PORT = String(pubPort);
  env.SV_UNLIMITED = '1';
  const ytdlp = findYtDlp();
  if (ytdlp) env.YT_DLP = ytdlp;
  return env;
}

function startPhp(php, port, env, logName) {
  if (!fs.existsSync(LOG_DIR)) fs.mkdirSync(LOG_DIR, { recursive: true });
  const out = fs.createWriteStream(path.join(LOG_DIR, logName), { flags: 'a' });
  out.write(`\n===== ${new Date().toISOString()} listen ${port} =====\n`);
  const child = spawn(
    php.exe,
    phpBaseArgs(php).concat(['-S', `127.0.0.1:${port}`, '-t', ROOT]),
    {
      cwd: ROOT,
      env,
      windowsHide: true,
      stdio: ['ignore', 'pipe', 'pipe']
    }
  );
  child.stdout.pipe(out);
  child.stderr.pipe(out);
  child.on('error', (e) => logLine(`php spawn error: ${e.message}`));
  child.on('exit', (code) => logLine(`php ${port} exited code=${code}`));
  phpProcs.push(child);
  return child;
}

function killPhp() {
  for (const c of phpProcs) {
    if (!c || !c.pid) continue;
    try {
      spawnSync('taskkill', ['/PID', String(c.pid), '/T', '/F'], { windowsHide: true });
    } catch (_) { /* ignore */ }
    try { c.kill(); } catch (_) { /* ignore */ }
  }
  phpProcs = [];
}

async function bootServer() {
  // 打包后首次运行：准备好运行所需目录
  for (const d of ['data', 'storage', 'storage/yt', 'logs']) {
    const p = path.join(ROOT, d);
    try { if (!fs.existsSync(p)) fs.mkdirSync(p, { recursive: true }); } catch (_) { /* ignore */ }
  }

  const php = findPhp();
  if (!php) {
    throw new Error(
      '未找到内置的 PHP 运行时（runtime\\php\\php.exe）。\n\n' +
      '安装包可能不完整，请重新安装本软件。'
    );
  }
  logLine(`php = ${php.exe}${php.builtin ? ' (内置)' : ' (系统)'}`);

  // 每次启动都使用自己的服务实例（单实例锁已保证只有一个窗口）
  const dbFile = path.join(ROOT, 'data', 'keys.db');
  if (!fs.existsSync(dbFile)) {
    logLine('init database...');
    const r = spawnSync(php.exe, phpBaseArgs(php).concat([path.join(ROOT, 'init_db.php')]), {
      cwd: ROOT, windowsHide: true, encoding: 'utf8'
    });
    logLine(`init_db rc=${r.status} ${(r.stdout || '').slice(0, 300)}`);
  }

  publicPort = await pickPort(8090);
  let innerPort = await pickPort(8092);
  if (innerPort === publicPort) innerPort = await pickPort(innerPort + 1);

  const env = buildEnv(innerPort, publicPort, php.dir);

  startPhp(php, innerPort, env, 'internal.log');
  startPhp(php, publicPort, env, 'server.log');

  const ok = await waitPort(publicPort, 25000);
  if (!ok) {
    throw new Error(
      `本地服务启动超时（端口 ${publicPort}）。\n\n请查看日志：\n${path.join(LOG_DIR, 'server.log')}`
    );
  }
  logLine(`service ready on ${publicPort} (inner ${innerPort})`);
}

/* ------------------------------------------------------------------ */
/* 窗口                                                                */
/* ------------------------------------------------------------------ */

function errorPage(message) {
  const html = `<!doctype html><html><head><meta charset="utf-8"><title>${APP_TITLE}</title>
  <style>
    body{margin:0;height:100vh;display:flex;align-items:center;justify-content:center;
      background:#0e1116;color:#e8eaf0;font:14px/1.9 "Microsoft YaHei",system-ui,sans-serif}
    .box{max-width:560px;padding:32px 36px;background:#171b22;border:1px solid #262c36;border-radius:14px}
    h1{margin:0 0 14px;font-size:18px;color:#ff6b6b}
    pre{margin:0;white-space:pre-wrap;font:inherit;color:#b9c0cc}
  </style></head><body><div class="box"><h1>启动失败</h1><pre>${String(message)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;')}</pre></div></body></html>`;
  return 'data:text/html;charset=utf-8,' + encodeURIComponent(html);
}

function createWindow() {
  mainWindow = new BrowserWindow({
    width: 1200,
    height: 860,
    minWidth: 960,
    minHeight: 660,
    show: false,
    title: APP_TITLE,
    backgroundColor: '#0e1116',
    icon: fileExists(ICON) ? ICON : undefined,
    autoHideMenuBar: true,
    webPreferences: {
      contextIsolation: true,
      nodeIntegration: false,
      sandbox: true,
      spellcheck: false,
      autoplayPolicy: 'no-user-gesture-required'
    }
  });

  mainWindow.setMenuBarVisibility(false);
  // 保持软件名，不被网页 title 覆盖
  mainWindow.on('page-title-updated', (e) => {
    e.preventDefault();
    mainWindow.setTitle(APP_TITLE);
  });

  // 外部链接交给系统浏览器，站内链接留在窗口内
  mainWindow.webContents.setWindowOpenHandler(({ url }) => {
    if (/^https?:/i.test(url) && url.indexOf(`127.0.0.1:${publicPort}`) === -1) {
      shell.openExternal(url);
      return { action: 'deny' };
    }
    return { action: 'allow' };
  });
  mainWindow.webContents.on('will-navigate', (e, url) => {
    if (/^https?:/i.test(url) && url.indexOf(`127.0.0.1:${publicPort}`) === -1) {
      e.preventDefault();
      shell.openExternal(url);
    }
  });

  mainWindow.once('ready-to-show', () => {
    mainWindow.show();
    mainWindow.focus();
  });

  mainWindow.on('closed', () => { mainWindow = null; });

  mainWindow.webContents.on('did-fail-load', (_e, code, desc) => {
    logLine(`did-fail-load ${code} ${desc}`);
  });

  return mainWindow;
}

function buildMenu() {
  const template = [
    {
      label: '编辑',
      submenu: [
        { role: 'undo', label: '撤销' },
        { role: 'redo', label: '重做' },
        { type: 'separator' },
        { role: 'cut', label: '剪切' },
        { role: 'copy', label: '复制' },
        { role: 'paste', label: '粘贴' },
        { role: 'selectAll', label: '全选' }
      ]
    },
    {
      label: '查看',
      submenu: [
        { role: 'reload', label: '刷新' },
        { role: 'resetZoom', label: '实际大小' },
        { role: 'zoomIn', label: '放大' },
        { role: 'zoomOut', label: '缩小' },
        { role: 'togglefullscreen', label: '全屏' }
      ]
    }
  ];
  Menu.setApplicationMenu(Menu.buildFromTemplate(template));
}

/* ------------------------------------------------------------------ */
/* 生命周期                                                            */
/* ------------------------------------------------------------------ */

const gotLock = app.requestSingleInstanceLock();
logLine(`boot: pid=${process.pid} lock=${gotLock} argv=${process.argv.join(' ')} root=${ROOT}`);
if (!gotLock) {
  logLine('boot: another instance is running, quit');
  app.quit();
} else {
  app.on('second-instance', () => {
    if (mainWindow) {
      if (mainWindow.isMinimized()) mainWindow.restore();
      mainWindow.show();
      mainWindow.focus();
    }
  });

  app.whenReady().then(async () => {
    logLine('boot: app ready');
    buildMenu();
    const win = createWindow();
    try {
      await bootServer();
      win.loadURL(`http://127.0.0.1:${publicPort}/`);
    } catch (err) {
      logLine('boot failed: ' + (err && err.stack ? err.stack : err));
      win.loadURL(errorPage(err && err.message ? err.message : String(err)));
      win.show();
    }
  }).catch((e) => logLine('ready error: ' + (e && e.stack ? e.stack : e)));
}

app.on('window-all-closed', () => {
  logLine('window-all-closed');
  killPhp();
  if (!relaunching) app.quit();
});

app.on('before-quit', () => { logLine('before-quit'); killPhp(); });
app.on('render-process-gone', (_e, _wc, d) => {
  logLine('render gone: ' + JSON.stringify(d));
  // 极少数机器（虚拟机 / 无 GPU / 远程桌面）会让渲染进程崩溃，
  // 记录标记并以软件渲染方式重启一次。
  if (!d || d.reason !== 'crashed') return;
  try { fs.writeFileSync(GPU_FLAG, String(Date.now())); } catch (_) { /* ignore */ }
  if (process.argv.includes('--disable-gpu')) return;
  try {
    relaunching = true;
    app.relaunch({ args: process.argv.slice(1).concat(['--disable-gpu']) });
    app.exit(0);
  } catch (err) {
    logLine('relaunch failed: ' + err.message);
  }
});
process.on('uncaughtException', (e) => logLine('uncaught: ' + (e && e.stack ? e.stack : e)));
process.on('exit', killPhp);
process.on('SIGINT', () => { killPhp(); process.exit(0); });
