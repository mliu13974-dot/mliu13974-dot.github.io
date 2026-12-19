# ShortParse · 短视频解析

> 粘贴一条分享链接，解析出**无水印视频直链、封面、背景音乐**，直接下载保存。
> 有 **Windows 桌面版** 和 **安卓版** 两个客户端，桌面版已内置运行环境（含 PHP 与 yt-dlp），**不用装 PHP、不用装浏览器插件**。

支持的平台：抖音 · 哔哩哔哩 · 快手 · 微博 · 小红书 · YouTube · TikTok · X · Instagram · 今日头条 · 最右 · 即梦AI · 豆包AI · 皮皮虾 · 皮皮搞笑

**[⬇️ 立即下载 Windows 版 / 安卓版](#十附录安装包下载与校验)**　·　[📋 v1.4.1 更新说明]# ShortParse v1.4.1 更新说明

> 发布日期：2026-12-19　|　上一版：v1.4.0　|　安装包：`ShortParse-Setup-1.4.1.exe`、`ShortParse-Android-1.4.1.apk`

## 一、这一版做了什么

1. **新增「画质选择」按钮**：桌面版解析卡片里新增一排画质按钮 —— `自动 / 4K / 1080P / 720P / 480P / 360P`，点一下切换，选择会被记住（下次打开仍生效）。
2. **画质参数真实生效**：
   - YouTube：按所选高度上限下载并合并 mp4（自动模式沿用 720P 上限；不同清晰度分开缓存，互不覆盖）。
   - TikTok / X / Instagram（yt-dlp 管线）：从格式清单里挑「不超过所选高度的最高档」，竖屏视频按短边计算（1080×1920 记为 1080P）。
   - 哔哩哔哩：把所选画质换算成 B 站 `qn`（2160→4K、1080→1080P、720→720P、480→480P、360→360P）。
   - 抖音：在清晰度档位列表里挑选不超过目标高度的最高档。
   - 其他平台（快手 / 微博 / 小红书 / 头条 / 最右 / 即梦 / 豆包 / 皮皮虾 / 皮皮搞笑等）接口本身只给单一最高画质，按钮不生效，仍返回平台默认画质（不会报错）。
3. **新增英文界面**：桌面版网页与安卓 App 都加了语言切换按钮（右上角 `EN` / `中文`），一键在中英文之间切换并记住选择；页面标题、按钮、进度提示、结果卡片、下载进度、Cookies 弹窗、刷视频界面等全部文案均已翻译。
4. **版本号 1.4.1**：桌面 `package.json`、NSIS 脚本；安卓 `versionName` 1.4.1 / `versionCode` 4、APK 文件名均已更新。
5. 顺手修复了桌面端粘贴整段分享文案时 `doParse()` 给 `const` 变量重新赋值会导致报错的问题（改为 `let`）。

## 二、画质选择说明

| 平台 | 桌面版是否生效 | 说明 |
|---|:---:|---|
| YouTube | ✅ | 按所选高度合并 mp4；4K/1080P 源文件较大，合并耗时更长，如遇超时/失败会自动退回合流直链 |
| TikTok / X / Instagram | ✅ | 从 yt-dlp 返回的格式里选对应档位；X 走 fxtwitter 快速通道时只返回单一高清源，不受画质按钮影响 |
| 哔哩哔哩 | ✅ | 换算为 B 站 `qn` 参数；未登录时 B 站本身通常最高只给到 720P，1080P 需登录 Cookie |
| 抖音 | ✅ | 从 `bitRateList` 中按高度筛选档位 |
| 其余平台 | — | 接口仅提供单一最高画质，按钮保留但不起作用 |

> 安卓版本版仅新增英文界面，未加画质按钮（手机端各平台解析器为直连接口，仅返回单一最高画质源）。

## 三、改动的文件

| 文件 | 改动 |
|---|---|
| `api/parse.php` | 新增 `q` 参数（期望画质，短边高度，如 1080/720/480/360；空或 0 为自动），透传给匹配到的平台解析器 |
| `api/ytdlp.php` | 新增 `yt_eff_h()` / `yt_pick_format()`；`ytdlp_build()` 增加画质上限参数，按短边高度挑选「不超过目标高度的最高档」，无满足档位时取最低档 |
| `api/youtube/youtube.php` | 读取 `q` 并按目标高度筛选合流 / 分离流；`mergeToLocal()` 支持画质上限与分段缓存（`<id>-q<高度>.mp4`）；竖屏按短边计算高度；返回值新增 `quality` |
| `api/bilibili/bilibili.php` | 读取 `q` 并换算为 `qn` 请求 B 站 playurl |
| `api/douyin/DouyinParser.php`、`api/douyin/douyin.php` | 读取 `q` 传入全局目标高度；新增 `rateHeight()`，在 `bitRateList` 中按目标高度筛选档位 |
| `index.html` | 工具卡片新增画质按钮组（自动/4K/1080P/720P/480P/360P），选择存 `localStorage`；结果卡片显示后端返回的画质标签；新增完整中英文语言包与 `EN` / `中文` 切换按钮 |
| `android/app/assets/www/index.html`、`css/app.css`、`js/app.js` | 顶栏新增语言切换按钮；新增中英文语言包，全部界面与提示文案接入 `T()`；版本号显示 1.4.1 |
| `android/app/AndroidManifest.xml`、`android/build.sh`、`android/app/java/com/shortparse/app/Bridge.java` | `versionCode=4`、`versionName=1.4.1`，APK 输出 `ShortParse-1.4.1.apk`，版本兜底 1.4.1 |
| `package.json`、`installer/ShortParse.nsi` | 版本号 → 1.4.1（含 `VIProductVersion` / `FileVersion` → 1.4.1.0） |

## 四、验证记录

| 项目 | 验证方式 | 结果 |
|---|---|---|
| B站画质参数 | 经本地双实例服务 `api/parse.php` 请求 `BV1GJ411x7h7`，分别带 `q=360` 与 `q=1080` | ✅ 分别返回 360P（`da2-1-16.mp4`）与 1080P 档位直链，`code=200` |
| yt-dlp 画质筛选 | 用模拟的竖屏格式清单（1080×1920 / 720×1280 / 480×854）单测 `ytdlp_build()` | ✅ `q=0/1080` → 1080p，`q=720` → 720p，`q=360` → 回退最低档 480p |
| 桌面页面界面 | Edge 无头截图：中文默认界面、英文界面（画质选中项高亮保持）、真实解析 B站展示结果卡片 | ✅ 画质按钮、英文文案、结果渲染均正常；英文模式下 `q=360` 选中并实际返回 360P 直链 |
| i18n 完整性 | 脚本校验 `data-i18n` 与 `T('key')` 引用的键在中英文语言包中全部存在 | ✅ 桌面 126 键、安卓 60+ 键一一对应，无缺失 |
| 安卓解析引擎 | `node tools/test_parser.js` 离线回归 | ✅ 通过（B站真实解析 550ms，`code` 正常） |
| 打包产物 | 逐文件 SHA-256 对比打包目录与源码；`aapt2 dump badging` 检查 APK 版本与内置资源 | ✅ 桌面打包内 `index.html` 与 6 个改动 PHP 文件哈希一致；APK `versionCode=4` / `versionName=1.4.1`，assets 含新版 `index.html`、`app.js`、`app.css` |

## 五、安装包与校验

| 文件 | 大小 | SHA-256 |
|---|---|---|
| `ShortParse-Setup-1.4.1.exe` | 111,762,479 B（约 106.6 MB） | `ba57020b2806e64e2200b148bda0b206462a6ea93506de16684a4c9e5643a474` |
| `ShortParse-Android-1.4.1.apk` | 140,848 B（约 137.5 KB） | `53f1b1609d42552e8ead1403f72e3ff7309a3e9e21862d44b52ed5f418934925` |

校验命令（Windows）：

```bat
certutil -hashfile "ShortParse-Setup-1.4.1.exe" SHA256
certutil -hashfile "ShortParse-Android-1.4.1.apk" SHA256
```

## 六、升级建议

- 桌面版直接运行 `ShortParse-Setup-1.4.1.exe` 覆盖安装即可（用户级安装，无需卸载旧版）；已有 `storage/yt/cookies.txt`、设置会保留。
- 安卓版安装 `ShortParse-Android-1.4.1.apk` 覆盖安装即可（签名一致），旧版可一并卸载。
[Uploading 更新说明-v1.4.1.md…]()


---

## 目录

- [一、选哪个版本](#一选哪个版本)
- [二、Windows 桌面版：安装与使用](#二windows-桌面版安装与使用)
- [三、安卓版：安装与使用](#三安卓版安装与使用)
- [四、支持平台对照表](#四支持平台对照表)
- [五、导入自己的 Cookie（重点）](#五导入自己的-cookie重点)
- [六、常见问题](#六常见问题)
- [七、目录结构](#七目录结构)
- [八、开发者：本地跑网页版](#八开发者本地跑网页版)
- [九、免责声明](#九免责声明)
- [十、附录：安装包下载与校验](#十附录安装包下载与校验)

---

## 一、选哪个版本

| | Windows 桌面版 | 安卓版 |
|---|---|---|
| 安装包 | `ShortParse-Setup-1.4.1.exe`（106.6 MB） | `ShortParse-Android-1.4.1.apk`（约 137.5 KB） |
| 需要电脑 | 需要 | **不需要**，手机自己解析 |
| 运行环境 | 已内置 PHP 8.3，装完即用 | 不需要任何环境 |
| 支持的平台 | 15 个（见第四节） | 14 个（抖音 / B站 / 快手 / 微博 / 小红书 / 最右 / 即梦AI / 豆包AI / 头条 / 皮皮搞笑 / 皮皮虾 / TikTok / X / Instagram） |
| 下载方式 | 点链接后由浏览器下载 | 应用内下载，带**进度条**，自动进相册 |
| "刷视频"连播 | 有 | 无 |

两个版本互不依赖，可以只装一个。

---

## 二、Windows 桌面版：安装与使用

### 2.1 安装

1. 双击刚下载的 `ShortParse-Setup-1.4.1.exe`（下载地址见[文末](#十附录安装包下载与校验)）
2. 若弹出「Windows 已保护你的电脑」→ 点 **更多信息** → **仍要运行**（本程序没有购买代码签名证书，属于正常提示）
3. 一路「下一步」。安装位置默认是：

   ```
   %LOCALAPPDATA%\Programs\ShortParse
   ```

   想装到别的盘（比如 `D:\ShortParse`）在这一步改掉即可。
4. 安装是**用户级**的，不需要管理员权限，也不会写系统目录。
5. 装完桌面和开始菜单都会出现 **ShortParse** 图标。

> 想卸载：`设置 → 应用 → 已安装的应用 → ShortParse → 卸载`，或开始菜单里的「卸载 ShortParse」。

### 2.2 打开就能用（不需要额外启动任何服务）

双击图标后，程序会**自动**在本机启动解析服务：

```
对外界面  http://127.0.0.1:8090
内部调用  http://127.0.0.1:8092
```

- 两个端口只绑定 `127.0.0.1`，**同一个 WiFi 下的其他人也连不上**，数据不出本机。
- 端口被别的软件占用时会自动顺延（8090 → 8091 → …），不用手动处理。
- 关掉窗口，服务自动停止；再次打开自动重启。

### 2.3 解析一条视频

1. 在抖音/B站等 App 里点「分享 → 复制链接」，会得到类似这样的文字：
   `7.68 复制打开抖音，看看【xxx的作品】 https://v.douyin.com/xxxxxx/`
2. 整段粘进输入框（**不用手动删文字**，程序会自动把网址挑出来）
3. 点 **🚀 解析**。下方「📊 解析进度」会实时显示百分比、当前阶段（识别链接 → 连接本地服务 → 解析视频信息 → 生成直链）和已用时间
4. 结果卡片里会出现三个按钮：

   | 按钮 | 得到什么 |
   |---|---|
   | ⬇️ 下载视频 | 无水印 MP4 直链 |
   | 🖼️ 下载封面 | 封面图 |
   | 🎵 下载音乐 | 背景音乐 / 原声 |

5. 点按钮后，**软件内直接开始下载，带实时进度条**：

   ```
   ⬇️ 下载视频                             67%
   ████████████████████░░░░░░░░
   12.8 MB / 19.1 MB              3.2 MB/s
   ```

   - 文件默认保存到 `C://Users//<用户名>//Downloads//ShortParse//`，同名自动加序号，不会覆盖
   - 下完可以点 **📂 打开文件夹**（直接在资源管理器里选中该文件）或 **💾 另存为** 存到别处
   - 下载中随时可以点 **✕ 取消下载**
   - 若提示 403 或下载失败，多半是该平台限制了直链时效，重新解析一次即可

### 2.4 「刷视频」连播

点 **🎬 刷视频** → 把多个链接**一行一个**粘进文本框（也可以直接粘整段分享文案）→ **开始刷**：

- 全屏竖向播放，**上滑 / 下滑**（或 `↑` `↓`）切换上一条/下一条
- `ESC` 或右上角「关闭」退出

### 2.5 小技巧

- 解析历史不会上传，全部只存在本机。
- 想解析 4K / 高码率，B站这类平台通常会给出多个清晰度，取到的是其中可匿名访问的最高一档。

---

## 三、安卓版：安装与使用

### 3.1 安装

1. 把 `ShortParse-Android-1.4.1.apk` 传到手机（微信文件传输、数据线、网盘都行）
2. 点击安装，系统会提示「未知来源应用」→ 允许本次安装
3. 首次打开会申请两个权限，建议都允许：
   - **通知**（Android 13 及以上）：下载完成后提示
   - **存储**（Android 12 及以下）：用于把视频写进相册

### 3.2 解析与下载

1. 复制分享链接 → 打开 App → 点 **粘贴**（自动读剪贴板）或直接长按输入框粘贴
2. 点 **开始解析**
   - B站/快手/微博/小红书：一般 1~3 秒
   - **抖音：约 10~20 秒**。抖音网页端有反爬，App 会用一个隐藏的内置浏览器真实加载页面再把视频地址取回来，所以慢一点是正常现象，别中途退出。
3. 出现结果后点 **下载**，屏幕底部会弹出进度条：

   ```
   ↓  视频标题              62%
   █████████████░░░░░░░░
   12.4 MB / 20.1 MB    2.3 MB/s
   ```

4. 下载完成提示里会写明保存位置：

   | 类型 | 相册路径 |
   |---|---|
   | 视频 | `Movies/ShortParse/` |
   | 图片 / 封面 | `Pictures/ShortParse/` |

   在系统相册或文件管理器里按这个路径就能找到。

### 3.3 高级设置

右上角 **⚙** 可以填**小红书 Cookie**（详见 5.5）。这个值只保存在手机本地，卸载 App 即清除。

---

## 四、支持平台对照表

| 平台 | Windows 桌面版 | 安卓版 | 需要 Cookie？ |
|---|:---:|:---:|---|
| 抖音 | ✅ | ✅ | 一般不需要；桌面版解析异常时可填（见 5.3） |
| 哔哩哔哩 | ✅ | ✅ | 不需要 |
| 快手 | ✅ | ✅ | 不需要 |
| 微博 | ✅ | ✅ | 一般不需要 |
| 小红书 | ✅ | ✅ | **必须**（见 5.2 / 5.5） |
| YouTube | ✅ | — | 出现「确认你不是机器人」时需要（见 5.4） |
| 今日头条 | ✅ | ✅ | 不需要 |
| TikTok | ✅ | ✅ | 不需要（网络无法直连时需代理） |
| X（Twitter） | ✅ | ✅ | 不需要（优先走公开接口，网络无法直连时需代理） |
| Instagram | ✅ | ✅ | 一般不需要；部分帖子需登录（桌面版可配 cookies.txt，网络无法直连时需代理） |
| 最右 | ✅ | ✅ | 不需要 |
| 即梦AI | ✅ | ✅ | 不需要 |
| 豆包AI | ✅ | ✅ | 不需要 |
| 皮皮虾 | ✅ | ✅ | 不需要 |
| 皮皮搞笑 | ✅ | ✅ | 不需要 |

> 1.4.0 起：桌面版与安卓版同步新增 TikTok、X（Twitter）、Instagram，桌面版共 15 个平台、安卓版共 14 个平台。
> 1.4.1 起：桌面版新增「画质选择」按钮（自动 / 4K / 1080P / 720P / 480P / 360P，对 YouTube、TikTok、X、Instagram、哔哩哔哩、抖音生效）；桌面版与安卓版均支持中英文界面切换（右上角 `EN` / `中文`）。
> 1.3.0 起：桌面版新增最右、即梦AI、豆包AI，修复今日头条并重写皮皮虾 / 皮皮搞笑；安卓版同步新增最右、即梦AI、豆包AI、今日头条、皮皮搞笑、皮皮虾。

---

## 五、导入自己的 Cookie（重点）

### 5.0 什么时候需要

| 情况 | 是否需要 |
|---|---|
| 解析小红书，返回「解析失败 / 拿不到地址」 | **必须填** |
| YouTube 提示 `Sign in to confirm you're not a bot` | **必须填** |
| 抖音只返回图片、或返回的地址打不开 | 建议填 |
| 其他平台日常使用 | 不需要 |

### 5.1 第一步：拿到自己的 Cookie 字符串

以 Chrome / Edge 为例：

1. **在浏览器里登录**目标网站（比如 `xiaohongshu.com`）
2. 按 `F12` 打开开发者工具，切到 **Network（网络）** 面板
3. 按 `F5` 刷新页面，在请求列表里点**第一条**发往该网站的请求（一般是最上边那个 `www.xxx.com`）
4. 右侧选 **Headers（标头）** → 往下找 **Request Headers（请求标头）**
5. 找到以 `Cookie:` 开头的那一行，**右键 → Copy value（复制值）**

你会得到一长串用分号隔开的内容：

```
a1=19xxxxxxxxxx; web_session=040069xxxxxxxx; xsecappid=xhs-pc-web; ...
```

> ⚠️ 一定要用 **Request Headers 里的 `Cookie`**，不是 Response 里的 `Set-Cookie`。
> ⚠️ 别用「复制整行」把 `Cookie:` 这几个字也带上，只要冒号后面的值。

### 5.2 桌面版 · 小红书 Cookie

1. 打开安装目录下的这个文件（记事本即可，**建议用 VSCode/Notepad++**）：

   ```
   <安装目录>\resources\app\api\xiaohongshu\xhsjx.php
   ```

   默认安装位置就是：

   ```
   %LOCALAPPDATA%\Programs\ShortParse\resources\app\api\xiaohongshu\xhsjx.php
   ```

2. 找到**第 34 行**：

   ```php
   // 配置Cookie
   $cookie = "";
   ```

3. 把整串 Cookie 粘到两个引号中间：

   ```php
   $cookie = "a1=19xxxx; web_session=040069xxxx; xscclient=...;";
   ```

4. **保存文件** → 关闭 ShortParse 再重新打开（服务需要重启才读新值）→ 重新解析。

> 注意：Cookie 里如果有英文双引号 `"`，会和 PHP 字符串冲突。这时把整串改用**单引号**包起来：
> `$cookie = '...带"的cookie...';`

### 5.3 桌面版 · 抖音 Cookie

完全一样的操作，文件换成：

```
<安装目录>\resources\app\api\douyin\douyin.php
```

同样是**第 34 行**的 `$cookie = "";`，粘进去、保存、重启软件。

只有桌面版解析抖音异常（比如总是拿不到 mp4 地址）时才需要。安卓版不需要——它用内置浏览器自己取地址。

### 5.4 桌面版 · YouTube Cookie

YouTube 的 Cookie 是给本机的 `yt-dlp` 用的，放在固定文件里：`<安装目录>\resources\app\storage\yt\cookies.txt`

> ✅ **1.2.2 起可以直接在页面里导入**：打开 ShortParse，点「🔧 在线解析」标题右侧的 **🍪 添加 Cookies** 按钮，
> 选择扩展导出的 `cookies.txt` 或把内容粘贴进去，点 **保存并检测**。
> 检测到登录态并保存成功后**按钮会自动隐藏**；没有登录态的匿名文件会被拒绝保存（原文件不动），按钮保留。
> 如果页面上一开始就没有这个按钮，说明 `storage\yt\cookies.txt` 已经是带登录态的有效文件，无需再导入。

> ⚠️ **1.2.1 起带登录态自检**：cookies.txt 里没有 `SAPISID` / `LOGIN_INFO` 这类登录 Cookie 时，解析报错会直接写明「cookies.txt 里没有登录态」。原因是 **Chrome / Edge 127+ 启用了 App-Bound 加密**，`export-cookies.bat` 从浏览器导出的文件经常只剩匿名 Cookie（`PREF`、`VISITOR_INFO1_LIVE`、`__Secure-3PSIDTS`…），yt-dlp 会被 YouTube 当成没登录。遇到这种情况请走方法 A。

#### 方法 A：扩展导出（最稳，推荐）

1. 浏览器装扩展 **Get cookies.txt LOCALLY**（Chrome 应用商店 / Edge 加载项里搜名字）
2. 打开 youtube.com，**确认右上角显示你的头像（真的登录了）**
3. 点扩展图标 → **Export As → Netscape 格式**（不要选 JSON），下载得到 `cookies.txt`
4. 在 ShortParse 页面点 **🍪 添加 Cookies** → 选择刚下载的 `cookies.txt` → 点 **保存并检测**。
   看到绿色提示「已检测到 YouTube 登录态…已保存」、按钮自动隐藏，就完成了。

   > 也可以手动放到 `<安装目录>\resources\app\storage\yt\cookies.txt`，
   > 或双击 `<安装目录>\resources\app\import-cookies.bat`（自动取「下载」文件夹里最新的 `cookies*.txt`），
   > 或把那个 txt **直接拖到 `import-cookies.bat` 图标上**。脚本会检查登录 Cookie，显示 `[OK] YouTube login cookies found` 才算成功。
   > 手动放完文件后刷新一下页面（或重开软件），按钮会根据检测结果自动隐藏。

#### 方法 B：一键从浏览器导出（Chrome/Edge 127+ 可能只剩匿名 Cookie）

1. **不用装 yt-dlp**：安装包里已内置（`<安装目录>\resources\app\runtime\yt-dlp.exe`），`export-cookies.bat` 会优先用它
2. **把浏览器完全关掉**（所有窗口，包括后台进程），否则读不到 Cookie 数据库
3. 在浏览器里登录 youtube.com
4. 双击：

   ```
   <安装目录>\resources\app\export-cookies.bat
   ```

   默认读 **Edge**；要读别的浏览器，在命令行里带参数：

   ```
   export-cookies.bat chrome
   export-cookies.bat firefox
   ```

5. 显示 `[OK] Contains YouTube login cookies` 才算成功；若显示 `[WARN] NO YouTube login cookies`，说明被 App-Bound 加密挡住了或浏览器没登录 —— **改用方法 A**。

#### 怎么自己确认文件带不带登录态

用记事本打开 `cookies.txt`，`Ctrl+F` 搜 `SAPISID` 或 `LOGIN_INFO`：

- 搜得到 → 带登录态，正常
- 搜不到（只有 `PREF`、`VISITOR_INFO1_LIVE`、`DEVICE_INFO`、`YouTube 未登录`）→ 匿名 Cookie，YouTube 必弹「Sign in to confirm you're not a bot」

> `storage\yt\` 目录不存在的话，第一次解析时程序会自动创建；想自己先建也可以。
> `cookies.txt` 等同于登录凭据：别发给别人、别传网盘；退出登录或改密码后要重新导出。

### 5.5 安卓版 · 小红书 Cookie

1. 打开 ShortParse → 右上角 **⚙ 高级设置**
2. 把 5.1 复制的 Cookie 粘进输入框
3. 点 **保存** → 关闭面板 → 重新解析

- 只保存在手机本地的应用私有目录，不上传任何服务器
- 点 **清空** 即可删除
- Cookie 会过期（一般几周到几个月），失效后重新复制一次

### 5.6 安全须知（务必看）

- **Cookie 等于你的登录凭证**。别人拿到这一串，可以不用密码就登进你的账号。
- 不要把 Cookie 发到群里、不要截图发出去、不要提交到 GitHub——**这是最常见的泄露方式**。
- 桌面版的 Cookie 是**明文**写在 php 文件里的。如果你要把软件文件夹打包发给别人，**发之前先把那两处 `$cookie` 清空**。
- 安卓版存在应用私有存储，卸载 App 就一起删掉了。
- 建议用小号登录小红书/抖音再取 Cookie。

---

## 六、常见问题

**Q1：双击图标没反应 / 窗口闪一下就没了**
看日志：

```
<安装目录>\resources\app\logs\boot.log
```

正常应该能看到 `service ready on 8090`。如果日志里出现 GPU 相关崩溃，程序会自动降级为软件渲染并重启一次，属于已知的显卡驱动兼容问题。

**Q2：界面白屏**
同上，多半是显卡驱动。关闭软件重开一次通常就好；仍不行把 `boot.log` 发出来。

**Q3：解析一直转圈、最后超时**
说明本机服务没起来，或者被杀毒软件拦了。检查：
- 任务管理器里是否有 `php.exe` 在跑
- 浏览器打开 `http://127.0.0.1:8090/` 能不能看到界面
- 安全软件是否把 `ShortParse.exe` / `runtime\php\php.exe` 隔离了（加到信任列表后重装）

**Q4：小红书一直失败**
99% 是 Cookie 没填或已过期，按第五节重新取一次。

**Q5：YouTube 报「确认你不是机器人（Sign in to confirm you're not a bot）」**
先看报错末尾的诊断：

- 写着「**cookies.txt 里没有登录态**」→ 文件是匿名 Cookie（Chrome/Edge 127+ App-Bound 加密导致命令行导不出来，或导出时没登录）。按 5.4 **方法 A** 用扩展重新导出，确认报错消失。
- 没写这句、或写「已有登录 Cookie 但可能已过期/被风控」→ 用扩展重新导出一次；仍然不行多半是代理出口 IP 被 YouTube 风控，换一个节点再试。

**Q5-0：小红书 / YouTube 的 Cookie 明明放进去了，还是报错**
1.2.1 起打开 `cookies.txt` 搜 `SAPISID` / `LOGIN_INFO`：搜不到就是「放了但没放对」（未登录的匿名 Cookie），重新导出即可。
1.2.2 起更简单：点页面上的 **🍪 添加 Cookies**，重新选择扩展导出的文件，保存时会直接告诉你这是不是带登录态的文件。

**Q5-1：YouTube 提示「网络不可达 / SSL EOF / 502 Bad Gateway / ModuleNotFoundError」**
YouTube 在国内必须走代理。**1.1.0 起软件已内置 yt-dlp，不再是「没装 yt-dlp」的问题**，剩下的基本都是代理。

软件会自动探测本机代理并交给 yt-dlp，顺序是：系统代理 → `HTTPS_PROXY` 等环境变量 → 常见客户端端口（65532 / 7890 / 7897 / 10809 / 10808 / 1080 / 8080）。探测时会实际请求一次 YouTube，**只认真正能翻墙的那个**，所以只要你的代理软件开着，通常什么都不用配置。

如果仍然失败：

- 确认代理软件正在运行，且开了「系统代理」或 TUN 模式
- 纯 SOCKS5 端口不做深度验证，只做端口探活，可能有误判；优先用 HTTP 代理端口
- 别同时开多个代理工具，失效的那个可能被先探测到（程序会自动跳过，但会多花 1~2 秒）

**Q5-2：YouTube 解析出来只有低画质**
高清画质是音视频分离的两条流，需要 ffmpeg 合并成单个 mp4。软件按顺序查找：
`<安装目录>\resources\app\runtime\ffmpeg.exe` → `%USERPROFILE%\bin\ffmpeg.exe` → PATH。
找不到 ffmpeg 时会退回平台自带的合流直链（画质较低但能直接播/下载）。想要 1080p，把 `ffmpeg.exe` 放到上述任一位置即可。

**Q6：抖音解析很慢**
桌面版一般 2~5 秒；安卓版 10~20 秒是正常的（内置浏览器真实加载页面）。

**Q7：下载的视频打不开 / 403**
平台直链有**时效性**（通常几小时）。重新解析拿新链接再下载。

**Q8：卸载后还有残留吗**
程序本体在 `<安装目录>`，卸载时会一起删；另外 `%APPDATA%\ShortParse`（窗口缓存、显卡降级标记）要手动删，体积很小。

**Q9：杀毒软件报毒**
没有代码签名证书的自编译程序常被误报，加白名单即可。软件不联网上传任何内容，解析请求只发往对应视频平台。

---

## 七、目录结构

```
short-videos-清理版/
├─ release/                     ← 安装包本机留档（发布时传到 GitHub Releases）
│  ├─ ShortParse-Setup-1.4.1.exe    Windows 安装包
│  ├─ ShortParse-Android-1.4.1.apk  安卓安装包
│  └─ （旧版本安装包留档）
├─ index.html                   网页界面（桌面版就是把它装进窗口）
├─ api/                         解析器（各平台一个目录）
│  ├─ douyin/                   抖音
│  ├─ bilibili/                 B站
│  ├─ xiaohongshu/              小红书
│  ├─ youtube/                  YouTube（调 yt-dlp）
│  └─ …
├─ desktop/                     Electron 主进程（窗口 + 启动本地服务）
├─ installer/                   NSIS 安装脚本
├─ data/                        本地数据库目录（第一次运行由 init_db.php 生成）
├─ start-short-videos.bat       直接跑网页版（需自备 PHP）
├─ import-cookies.bat           导入 YouTube cookies.txt
├─ export-cookies.bat           从浏览器导出 YouTube Cookie
├─ init_db.php                  初始化数据库
└─ README-原项目文档.md          上游项目原始说明（API 文档、致谢）
```

> 本副本为**清理后的源码**，不包含 `runtime/`（内置 PHP 运行时，约 39 MB）、`node_modules/`、`dist/` 这些可重新生成的产物——它们只在打包安装包时才需要，且容易夹带旧数据。

安装后的软件目录形态：

```
<安装目录>\
├─ ShortParse.exe               主程序
├─ Uninstall.exe                卸载程序
└─ resources\
   └─ app\                       ← 上面这些源码都在这里
      ├─ runtime\php\php.exe       内置 PHP
      ├─ api\                      解析器（Cookie 填在这里）
      ├─ storage\yt\               YouTube Cookie 放这里
      └─ logs\                     日志
```

---

## 八、开发者：本地跑网页版

不想装桌面版、只想在浏览器里用，或者要改代码：

1. 装 PHP 8.0+（`winget install PHP.PHP.NTS.8.3`），确保 `php -v` 能用
2. 初始化数据库（只需一次）：

   ```
   php init_db.php
   ```

3. 双击 `start-short-videos.bat`（会起两个 PHP 实例：8090 对外 / 8091 内部）
4. 浏览器打开 `http://127.0.0.1:8090/`
5. 停止：双击 `stop-short-videos.bat`

> 为什么要两个实例：PHP 内置服务器是单线程的，而 `parse.php` 会通过 HTTP 回调本机其他解析器，单实例会自己把自己堵死。

---

## 九、免责声明

- 本项目仅用于**个人学习**和**备份自己有权访问的内容**。
- 请遵守各平台用户协议与《著作权法》，**不要**用于商业用途、二次分发他人作品或任何侵权场景。
- 解析结果来自平台公开接口，版权归原作者所有。
- 使用本工具产生的一切后果由使用者自行承担。

---

## 十、附录：安装包下载与校验

### ⬇️ 直接下载

| 文件 | 适用 | 大小 | 下载 |
|---|---|---|---|
| **ShortParse-Setup-1.4.1.exe** | Windows 10 / 11（64 位） | 106.6 MB | [**点此下载**](https://github.com/mliu13974-dot/mliu13974-dot.github.io/releases/latest/download/ShortParse-Setup-1.4.1.exe) |
| **ShortParse-Android-1.4.1.apk** | Android 6.0 及以上 | 137.5 KB | [**点此下载**](https://github.com/mliu13974-dot/mliu13974-dot.github.io/releases/latest/download/ShortParse-Android-1.4.1.apk) |

> 上面两个是 GitHub Releases 的直链，永远指向最新版。也可以打开
> [Releases 页面](https://github.com/mliu13974-dot/mliu13974-dot.github.io/releases) 手动挑版本。
> 如果你是直接把本目录拷到电脑上用的，`release/` 文件夹里就有这两个文件，双击即可。

### 文件校验（可选，确认没被篡改）

| 文件 | SHA-256 |
|---|---|
| `ShortParse-Setup-1.4.1.exe` | `ba57020b2806e64e2200b148bda0b206462a6ea93506de16684a4c9e5643a474` |
| `ShortParse-Android-1.4.1.apk` | `53f1b1609d42552e8ead1403f72e3ff7309a3e9e21862d44b52ed5f418934925` |

Windows 命令行：

```bat
certutil -hashfile "ShortParse-Setup-1.4.1.exe" SHA256
```

输出应该和上表中的那一长串**完全一致**。

### 版本信息

| | 版本 | 说明 |
|---|---|---|
| 桌面版 | 1.4.1 | 新增画质选择按钮（自动/4K/1080P/720P/480P/360P）；新增中英文界面切换；其余同 1.4.0 |
| 安卓版 | 1.4.1 | 新增中英文界面切换；其余同 1.4.0 |
| 桌面版 | 1.4.0 | 15 个平台（新增 TikTok / X / Instagram，走内置 yt-dlp 与公开接口）；更换新版红青双环图标；内置 PHP 8.3 + yt-dlp；页面内「添加 Cookies」按钮 |
| 安卓版 | 1.4.0 | 14 个平台（新增 TikTok / X / Instagram）；更换新版红青双环图标；单文件，签名 `CN=ShortParse` |

### 维护者：怎么让上面的下载链接生效

链接用的是 `releases/latest/download/<文件名>` 形式，**只要 Release 里的资产文件名和上面完全一致**，链接就永久有效，以后更新版本也不用改 README。

1. 打开仓库的 Releases 页 → **Draft a new release**
2. Tag 填 `v1.4.1`，标题填 `ShortParse 1.4.1`
3. 把 `release/` 里这两个文件拖进去上传（**不要改文件名**）：

   ```
   ShortParse-Setup-1.4.1.exe
   ShortParse-Android-1.4.1.apk
   ```

4. 点 **Publish release**

> ⚠️ 常见的坑：把安装包当普通文件提交进仓库（`.exe` 超过 GitHub 网页上传的 25 MB 限制，失败），或者上传时改成了 `ShortParse-Setup.exe` 之类的名字 —— 链接就会 404。**走 Releases，并且文件名一字不差**，就不会出问题。
>
> 如果 Release 建在了别的仓库，把上面两个链接里的 `mliu13974-dot/mliu13974-dot.github.io` 换成那个仓库即可。
