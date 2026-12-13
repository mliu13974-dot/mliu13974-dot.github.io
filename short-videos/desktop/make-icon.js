/**
 * 生成 build/icon.ico（多尺寸，PNG 内嵌）与 build/icon.png(256)
 * 源图：build/icon-src.png（用户提供的图标）
 * 运行：electron desktop/make-icon.js
 */
const { app, BrowserWindow, nativeImage } = require('electron');
const fs = require('fs');
const path = require('path');

const ROOT = path.resolve(__dirname, '..');
const SRC = path.join(ROOT, 'build', 'icon-src.png');

app.disableHardwareAcceleration();
app.commandLine.appendSwitch('disable-gpu');
app.commandLine.appendSwitch('disable-software-rasterizer');

function writeIco(pngs) {
  const count = pngs.length;
  const header = Buffer.alloc(6);
  header.writeUInt16LE(0, 0);
  header.writeUInt16LE(1, 2);
  header.writeUInt16LE(count, 4);

  const entries = [];
  let offset = 6 + count * 16;
  for (const p of pngs) {
    const e = Buffer.alloc(16);
    e.writeUInt8(p.size >= 256 ? 0 : p.size, 0);
    e.writeUInt8(p.size >= 256 ? 0 : p.size, 1);
    e.writeUInt8(0, 2);
    e.writeUInt8(0, 3);
    e.writeUInt16LE(1, 4);
    e.writeUInt16LE(32, 6);
    e.writeUInt32LE(p.buf.length, 8);
    e.writeUInt32LE(offset, 12);
    entries.push(e);
    offset += p.buf.length;
  }
  return Buffer.concat([header, ...entries, ...pngs.map((p) => p.buf)]);
}

app.whenReady().then(async () => {
  if (!fs.existsSync(SRC)) {
    console.error('missing', SRC);
    app.exit(1);
    return;
  }
  const b64 = fs.readFileSync(SRC).toString('base64');
  const html = `<!doctype html><html><head><meta charset="utf-8"></head>
<body style="margin:0;background:#0f1115">
<canvas id="c" width="256" height="256"></canvas>
<script>
const img = new Image();
img.onload = function () {
  const c = document.getElementById('c');
  const x = c.getContext('2d');
  x.fillStyle = '#0f1115';
  x.fillRect(0, 0, 256, 256);
  const s = Math.min(256 / img.width, 256 / img.height) * 0.94;
  const w = img.width * s, h = img.height * s;
  x.imageSmoothingEnabled = true;
  x.imageSmoothingQuality = 'high';
  x.drawImage(img, (256 - w) / 2, (256 - h) / 2, w, h);
  document.title = 'READY';
};
img.onerror = function () { document.title = 'ERR'; };
img.src = 'data:image/png;base64,${b64}';
</script></body></html>`;

  const win = new BrowserWindow({
    width: 256,
    height: 256,
    show: false,
    frame: false,
    webPreferences: { offscreen: true }
  });
  await win.loadURL('data:text/html;charset=utf-8,' + encodeURIComponent(html));

  let state = '';
  for (let i = 0; i < 60; i++) {
    state = await win.webContents.executeJavaScript('document.title');
    if (state === 'READY' || state === 'ERR') break;
    await new Promise((r) => setTimeout(r, 100));
  }
  if (state !== 'READY') {
    console.error('canvas draw failed, state=' + state);
    app.exit(1);
    return;
  }

  const shot = await win.webContents.capturePage({ x: 0, y: 0, width: 256, height: 256 });
  const base = nativeImage.createFromBuffer(shot.toPNG());
  if (base.isEmpty()) {
    console.error('capture empty');
    app.exit(1);
    return;
  }

  const sizes = [16, 24, 32, 48, 64, 128, 256];
  const pngs = sizes.map((s) => ({
    size: s,
    buf: base.resize({ width: s, height: s, quality: 'best' }).toPNG()
  }));

  const out = path.join(ROOT, 'build');
  fs.mkdirSync(out, { recursive: true });
  fs.writeFileSync(path.join(out, 'icon.png'), base.toPNG());
  const ico = writeIco(pngs);
  fs.writeFileSync(path.join(out, 'icon.ico'), ico);
  console.log('icon.ico written', ico.length, 'bytes');

  win.destroy();
  app.exit(0);
});
