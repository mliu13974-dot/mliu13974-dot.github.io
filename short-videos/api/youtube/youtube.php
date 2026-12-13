<?php
/**
 * YouTube 解析接口（本地部署补充）
 *
 * 说明：
 *   项目原版不支持 YouTube，链接会被转发到作者的线上聚合接口，
 *   由对方返回 501「YouTube 需签名流或受限」。
 *   YouTube 的视频流需要 nsig 签名解密 + PO Token，普通网页抓取无法获得直链，
 *   因此这里改为调用本机 yt-dlp（已安装）解析，输出与原项目一致的 JSON 结构。
 *
 * 依赖：yt-dlp（PATH 中可用或通过 YT_DLP 环境变量指定）
 *      需能访问 youtube.com（本机若受限需开启代理 / WARP）
 *
 * 用法：GET /api/youtube/youtube.php?url=https://youtube.com/shorts/xxxx
 */

header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf-8');

/** 统一输出 */
function outputJson($code, $msg, $data = [])
{
    echo json_encode([
        'code' => $code,
        'msg'  => $msg,
        'data' => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** 定位 yt-dlp 可执行文件（优先绝对路径，避免受服务进程 PATH 影响） */
function findYtDlp()
{
    $env = getenv('YT_DLP');
    if ($env && @is_file($env)) {
        return $env;
    }
    $home = getenv('USERPROFILE');
    $local = getenv('LOCALAPPDATA');
    $known = [
        $home . '\\bin\\yt-dlp.exe',
        $home . '\\bin\\yt-dlp',
        $local . '\\Programs\\yt-dlp\\yt-dlp.exe',
        $home . '\\scoop\\shims\\yt-dlp.exe',
        'C:\\ProgramData\\chocolatey\\bin\\yt-dlp.exe',
        '/usr/local/bin/yt-dlp',
        '/usr/bin/yt-dlp',
    ];
    foreach ($known as $p) {
        if ($p && @is_file($p)) {
            return $p;
        }
    }
    // 最后再尝试 PATH
    foreach (['yt-dlp.exe', 'yt-dlp'] as $name) {
        $out = [];
        $rc = 1;
        @exec('where ' . $name . ' 2>NUL', $out, $rc);
        if ($rc === 0 && !empty($out[0]) && @is_file(trim($out[0]))) {
            return trim($out[0]);
        }
    }
    return null;
}

/** 缓存目录（合并后的成品放在项目内 storage/yt） */
function cacheDir()
{
    $dir = dirname(__DIR__, 2) . '/storage/yt';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    return $dir;
}

/** 清理超过 24h 的缓存，避免磁盘堆积（不碰 cookies.txt / .cookie 这类配置） */
function cleanupCache($dir)
{
    foreach ((array)@glob($dir . '/*') as $f) {
        $base = basename($f);
        if ($base === 'cookies.txt' || $base === '.cookie') {
            continue;
        }
        if (!preg_match('/\.(mp4|json)$/i', $base)) {
            continue;
        }
        if (@is_file($f) && (time() - @filemtime($f)) > 86400) {
            @unlink($f);
        }
    }
}

/**
 * 用 yt-dlp + ffmpeg 下载并合并音视频，输出单个 mp4
 * @return string|null 成功返回本地文件路径
 */
function mergeToLocal($ytdlp, $ffmpeg, $url, $dir, $vid, $cookieArgs, &$err)
{
    if (!$ffmpeg) {
        $err = '未找到 ffmpeg，无法合并音视频';
        return null;
    }
    $out = $dir . '/' . $vid . '.mp4';
    // 限制最高 1080p + 单文件 500M，避免拉一个超大文件把请求拖死
    $format = 'bv*[height<=1080][ext=mp4]+ba[ext=m4a]/bv*[height<=1080]+ba/b[height<=1080]/b';
    $cmd = 'chcp 65001 >nul & set PYTHONIOENCODING=utf-8 & ' . escapeshellarg($ytdlp)
        . ' --no-warnings --no-playlist --no-check-certificate --no-progress'
        . ' --socket-timeout 20 --retries 2'
        . ($cookieArgs !== '' ? ' ' . $cookieArgs : '')
        . ' --ffmpeg-location ' . escapeshellarg($ffmpeg)
        . ' -f ' . escapeshellarg($format)
        . ' --merge-output-format mp4 --remux-video mp4 --no-part --max-filesize 500M'
        . ' -o ' . escapeshellarg($out)
        . ' ' . escapeshellarg($url) . ' 2>&1';

    $lines = [];
    $rc = 0;
    exec($cmd, $lines, $rc);

    clearstatcache(true, $out);
    if ($rc === 0 && @is_file($out) && @filesize($out) > 20480) {
        return $out;
    }
    // 失败时清掉半成品，避免下次被当成有效缓存
    if (@is_file($out)) {
        @unlink($out);
    }
    $msg = implode("\n", $lines);
    if ($msg !== '' && !mb_check_encoding($msg, 'UTF-8')) {
        $msg = mb_convert_encoding($msg, 'UTF-8', 'GB18030');
    }
    $pick = '';
    foreach (array_reverse(preg_split('/\r?\n/', $msg)) as $l) {
        $l = trim($l);
        if ($l !== '' && strcasecmp($l, 'null') !== 0) {
            $pick = $l;
            break;
        }
    }
    $err = preg_replace('/^ERROR:\s*\[[^\]]+\]\s*[^:]*:\s*/i', '', $pick) ?: '合并失败';
    return null;
}

/** 定位 ffmpeg（仅用于可选合并，找不到不影响合流格式解析） */
function findFfmpeg()
{
    $home = getenv('USERPROFILE');
    $known = [
        $home . '\\bin\\ffmpeg.exe',
        'C:\\ffmpeg\\bin\\ffmpeg.exe',
        'C:\\ProgramData\\chocolatey\\bin\\ffmpeg.exe',
    ];
    foreach ($known as $p) {
        if ($p && @is_file($p)) {
            return $p;
        }
    }
    $out = [];
    $rc = 1;
    @exec('where ffmpeg 2>NUL', $out, $rc);
    if ($rc === 0 && !empty($out[0]) && @is_file(trim($out[0]))) {
        return trim($out[0]);
    }
    return null;
}

/**
 * 生成 Cookie 参数候选（按优先级）
 * YouTube 现在对机房/新 IP 普遍启用人机校验（Sign in to confirm you're not a bot），
 * 只有带上「已登录账号」的 Cookie 才能稳定解析。
 * 支持三种来源：cookies.txt 文件、从浏览器读取、无 Cookie。
 */
function cookieCandidates($root)
{
    $list = [];
    $seen = [];
    $add = function ($label, $args) use (&$list, &$seen) {
        if (isset($seen[$label])) {
            return;
        }
        $seen[$label] = true;
        $list[] = ['label' => $label, 'args' => $args];
    };

    // 上次成功的方式优先，省掉重复试探的时间
    $memo = $root . '/storage/yt/.cookie';
    if (@is_file($memo)) {
        $saved = trim((string)@file_get_contents($memo));
        if ($saved !== '') {
            $add('saved', $saved);
        }
    }

    // 1) 环境变量指定的 cookies.txt
    $env = getenv('YT_COOKIES');
    if ($env && @is_file($env)) {
        $add('env-file', '--cookies ' . escapeshellarg($env));
    }
    // 2) 项目内固定位置：storage/yt/cookies.txt（推荐手动导出后放这里）
    $local = $root . '/storage/yt/cookies.txt';
    if (@is_file($local)) {
        $add('local-file', '--cookies ' . escapeshellarg($local));
    }
    // 3) 环境变量指定浏览器
    $browser = trim((string)getenv('YT_COOKIES_FROM_BROWSER'));
    if ($browser !== '') {
        $add('browser:' . $browser, '--cookies-from-browser ' . escapeshellarg($browser));
    }
    // 4) 自动探测本机已安装的浏览器
    $profiles = [
        'edge'    => getenv('LOCALAPPDATA') . '\\Microsoft\\Edge\\User Data',
        'chrome'  => getenv('LOCALAPPDATA') . '\\Google\\Chrome\\User Data',
        'brave'   => getenv('LOCALAPPDATA') . '\\BraveSoftware\\Brave-Browser\\User Data',
        'firefox' => getenv('APPDATA') . '\\Mozilla\\Firefox\\Profiles',
    ];
    foreach ($profiles as $name => $dir) {
        if ($dir && @is_dir($dir)) {
            $add('browser:' . $name, '--cookies-from-browser ' . escapeshellarg($name));
        }
    }
    // 5) 无 Cookie 时换播放客户端（部分视频用嵌入式 / TV 客户端可绕过人机校验）
    $add('client:web_embedded', '--extractor-args ' . escapeshellarg('youtube:player_client=web_embedded'));
    $add('client:tv', '--extractor-args ' . escapeshellarg('youtube:player_client=tv'));
    // 6) 最后再试无任何附加参数（部分视频不触发校验）
    $add('none', '');

    return $list;
}

$url = trim($_GET['url'] ?? $_POST['url'] ?? '');
if ($url === '') {
    outputJson(400, '缺少参数: url (YouTube 视频链接)');
}
if (!filter_var($url, FILTER_VALIDATE_URL)) {
    outputJson(400, '请提供有效的 URL');
}
if (stripos($url, 'youtube.com') === false && stripos($url, 'youtu.be') === false) {
    outputJson(400, '该接口仅支持 YouTube 链接');
}

$ytdlp = findYtDlp();
if (!$ytdlp) {
    outputJson(500, '未找到 yt-dlp，请先安装：winget install yt-dlp.yt-dlp');
}

// 说明：不向 yt-dlp 传 -f，格式在下方 PHP 中自行挑选（见 $muxed / $videoOnly）
$root = dirname(__DIR__, 2);
$baseCmd = 'chcp 65001 >nul & set PYTHONIOENCODING=utf-8 & ' . escapeshellarg($ytdlp)
    . ' --dump-single-json --no-warnings --no-playlist --no-check-certificate'
    . ' --socket-timeout 20 --retries 2';

$ffmpeg = findFfmpeg();
if ($ffmpeg) {
    $baseCmd .= ' --ffmpeg-location ' . escapeshellarg($ffmpeg);
}

// 逐个 Cookie 方案尝试，直到拿到格式清单为止
$start = microtime(true);
$json = null;
$raw = '';
$cookieArgs = '';
$lastErrRaw = '';
$cookieErrNote = '';
$browserLocked = false;

foreach (cookieCandidates($root) as $cand) {
    // 浏览器 Cookie 库被锁时，其它浏览器方案必然同样失败，直接跳过省时间
    if ($browserLocked && (strpos($cand['label'], 'browser:') === 0
        || strpos($cand['args'], '--cookies-from-browser') !== false)) {
        continue;
    }

    $output = [];
    $rc = 0;
    $cmd = $baseCmd . ($cand['args'] !== '' ? ' ' . $cand['args'] : '')
        . ' ' . escapeshellarg($url) . ' 2>&1';
    exec($cmd, $output, $rc);

    $raw = implode("\n", $output);
    // yt-dlp 的错误输出可能是 GBK（跟随控制台代码页），统一转成 UTF-8
    if ($raw !== '' && !mb_check_encoding($raw, 'UTF-8')) {
        $raw = mb_convert_encoding($raw, 'UTF-8', 'GB18030');
    }
    $parsed = json_decode($raw, true);
    if ($rc === 0 && is_array($parsed)) {
        $json = $parsed;
        $cookieArgs = $cand['args'];
        // 记住这次生效的方式，下次直接用它
        if (!is_dir($root . '/storage/yt')) {
            @mkdir($root . '/storage/yt', 0777, true);
        }
        @file_put_contents($root . '/storage/yt/.cookie', $cand['args']);
        break;
    }

    // 记录「浏览器 Cookie 读不出来」的原因，最后提示用户
    if ($cookieErrNote === '') {
        if (preg_match('/Could not copy Chrome cookie database/i', $raw)) {
            $browserLocked = true;
            $cookieErrNote = '无法读取浏览器 Cookie：Edge/Chrome 正在运行会锁住数据库。请完全退出浏览器后重试，'
                . '或用扩展导出 cookies.txt 放到 short-videos\\storage\\yt\\cookies.txt';
        } elseif (preg_match('/Failed to decrypt|DPAPI|Unable to decrypt/i', $raw)) {
            $cookieErrNote = '浏览器 Cookie 无法解密，请改用扩展导出 cookies.txt 放到 short-videos\\storage\\yt\\cookies.txt';
        }
    }
    // Cookie 相关的失败（读不到、解密失败）可以换下一个方案；
    // 网络不通 / 视频不存在这类问题换 Cookie 也没用，直接结束
    if (!preg_match('/cookie|decrypt|DPAPI|database is locked|Permission denied/i', $raw)) {
        if (preg_match('/SSL|WinError|Connection|timed out|RemoteDisconnected|handshake|Tunnel|Video unavailable|Private video|removed/i', $raw)) {
            break;
        }
    }
    if (preg_match('/Sign in to confirm|not a bot|login required/i', $raw) && $lastErrRaw === '') {
        $lastErrRaw = $raw; // 优先展示「人机校验」这条，信息量最大
    }
}

$elapsed = round(microtime(true) - $start, 2);

if (!is_array($json)) {
    $raw = $lastErrRaw !== '' ? $lastErrRaw : $raw;
    // yt-dlp 在失败时会在 stdout 末尾打印一个 null，需要跳过
    $lines = array_values(array_filter(array_map('trim', $output), function ($l) {
        return $l !== '' && strcasecmp($l, 'null') !== 0;
    }));
    $err = $lines ? end($lines) : 'yt-dlp 执行失败';
    // 去掉 "ERROR: [youtube] xxxx: " 前缀，便于直接展示
    $err = preg_replace('/^ERROR:\s*\[[^\]]+\]\s*[^:]*:\s*/i', '', $err);
    $hint = '';
    if ($cookieErrNote !== '') {
        $hint = '（' . $cookieErrNote . '）';
    } elseif (preg_match('/Sign in to confirm|not a bot|login required/i', $raw)) {
        $hint = '（YouTube 要求账号校验：请先在浏览器登录 YouTube，然后① 把导出的 cookies.txt 放到 '
            . 'short-videos\\storage\\yt\\cookies.txt，或② 在启动脚本里加 set YT_COOKIES_FROM_BROWSER=edge）';
    } elseif (preg_match('/SSL|EOF|Connection|WinError|远程主机|timed out|RemoteDisconnected|handshake|Tunnel/i', $raw)) {
        $hint = '（YouTube 网络不可达：本机与该站点的连接被重置，请开启代理 / Cloudflare WARP 后重试）';
    } elseif (preg_match('/Video unavailable|Private video|removed/i', $raw)) {
        $hint = '（视频不存在或不可公开访问）';
    }
    outputJson(501, 'YouTube 解析失败：' . mb_substr($err, 0, 180) . $hint);
}

// ---- 从格式清单里挑选可用直链 ----
// 优先级：音视频合一的 mp4 > 音视频合一的其它容器 > 纯视频（另附音频直链）
$muxed = [];
$videoOnly = [];
$audioOnly = [];

foreach (($json['formats'] ?? []) as $f) {
    if (empty($f['url'])) {
        continue;
    }
    $proto = $f['protocol'] ?? '';
    // 只保留可直接访问的 http(s) 直链，跳过 m3u8 / dash 清单
    if (stripos($proto, 'm3u8') !== false || stripos($proto, 'dash') !== false) {
        continue;
    }
    if (stripos($f['url'], 'manifest.googlevideo.com') !== false) {
        continue;
    }
    $hasV = isset($f['vcodec']) && $f['vcodec'] !== 'none';
    $hasA = isset($f['acodec']) && $f['acodec'] !== 'none';
    $entry = [
        'url'    => $f['url'],
        'ext'    => $f['ext'] ?? '',
        'height' => (int)($f['height'] ?? 0),
        'tbr'    => (float)($f['tbr'] ?? 0),
        'vcodec' => $f['vcodec'] ?? '',
    ];
    if ($hasV && $hasA) {
        $muxed[] = $entry;
    } elseif ($hasV) {
        $videoOnly[] = $entry;
    } elseif ($hasA) {
        $audioOnly[] = $entry;
    }
}

// 排序：先按分辨率，再按码率
$sorter = function ($a, $b) {
    if ($a['height'] !== $b['height']) {
        return $b['height'] <=> $a['height'];
    }
    return $b['tbr'] <=> $a['tbr'];
};
usort($muxed, $sorter);
usort($videoOnly, $sorter);
usort($audioOnly, function ($a, $b) {
    return $b['tbr'] <=> $a['tbr'];
});

$videoUrl = null;
$backup = [];
$audioUrl = '';
$notice = '';

// 本地合并成品（音画合一）的访问基地址
$publicBase = rtrim(getenv('SV_PUBLIC_BASE') ?: ('http://127.0.0.1:' . (getenv('SV_PUBLIC_PORT') ?: '8090')), '/');
$baseUrl = $publicBase . '/api/youtube/file.php';

$vid = preg_replace('/[^A-Za-z0-9_-]/', '', (string)($json['id'] ?? ''));
if ($vid === '') {
    $vid = substr(md5($url), 0, 12);
}

$bestMuxedH = !empty($muxed) ? (int)$muxed[0]['height'] : 0;
$bestVideoH = !empty($videoOnly) ? (int)$videoOnly[0]['height'] : 0;

// 合流格式已经自带音轨，且画质不低于分离流时，直接给直链即可
$useMuxedDirect = !empty($muxed) && (empty($videoOnly) || $bestMuxedH >= $bestVideoH);

if ($useMuxedDirect) {
    $videoUrl = $muxed[0]['url'];
    foreach (array_slice($muxed, 1, 3) as $m) {
        $backup[] = $m['url'];
    }
} else {
    // 只有分离流（或合流画质更低）：在本机下载并用 ffmpeg 合成单个 mp4，做到音画合一
    $dir = cacheDir();
    cleanupCache($dir);
    $cached = $dir . '/' . $vid . '.mp4';

    $ok = null;
    if (@is_file($cached) && @filesize($cached) > 20480) {
        $ok = $cached; // 已有缓存，直接复用
    } else {
        $mergeErr = '';
        @set_time_limit(600);
        $ok = mergeToLocal($ytdlp, $ffmpeg, $url, $dir, $vid, $cookieArgs, $mergeErr);
    }

    if ($ok) {
        @file_put_contents(
            $dir . '/' . $vid . '.json',
            json_encode([
                'id'    => $vid,
                'title' => $json['title'] ?? $vid,
                'ts'    => time(),
            ], JSON_UNESCAPED_UNICODE)
        );
        $videoUrl = $baseUrl . '?f=' . rawurlencode($vid) . '&dl=1';
        $notice = '（已在本机自动合并音视频，输出为单个 mp4，可直接播放/下载）';
        $audioUrl = '';
    } elseif (!empty($muxed)) {
        // 合并失败但存在合流格式：退回合流直链
        $videoUrl = $muxed[0]['url'];
        $notice = '（音视频合并失败，已跳过，改用较低画质的合流直链：' . ($mergeErr ?? '') . '）';
    } elseif (!empty($videoOnly)) {
        // 彻底无法合并：退回分离流（画面 + 音频）
        $videoUrl = $videoOnly[0]['url'];
        foreach (array_slice($videoOnly, 1, 3) as $v) {
            $backup[] = $v['url'];
        }
        if (!empty($audioOnly)) {
            $audioUrl = $audioOnly[0]['url'];
        }
        $notice = '（音视频合并失败：' . ($mergeErr ?? '未知原因') . '；画面直链已返回，音频见 music.url）';
    }
}

if (!$videoUrl) {
    outputJson(501, '未找到可直接播放的直链（yt-dlp 返回的格式均为清单流或受限）');
}

// 组装与原项目一致的数据结构
$duration = isset($json['duration']) ? (int) round($json['duration'] * 1000) : null;

$data = [
    'type'         => 'video',
    'title'        => $json['title'] ?? '',
    'desc'         => $json['description'] ?? ($json['title'] ?? ''),
    'author'       => [
        'name'   => $json['uploader'] ?? '',
        'id'     => $json['uploader_id'] ?? ($json['channel_id'] ?? ''),
        'avatar' => $json['thumbnail'] ?? '',
    ],
    'cover'        => $json['thumbnail'] ?? '',
    'url'          => $videoUrl,
    'duration'     => $duration,
    'video_backup' => $backup,
    'images'       => [],
    'live_photo'   => [],
    'music'        => [
        'title'  => $json['track'] ?? ($json['title'] ?? ''),
        'author' => $json['artist'] ?? ($json['uploader'] ?? ''),
        'url'    => $audioUrl,
        'cover'  => $json['thumbnail'] ?? '',
    ],
    'video_id'     => $json['id'] ?? '',
];

outputJson(200, '解析成功！' . $notice, $data);
