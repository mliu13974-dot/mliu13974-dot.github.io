<?php
/**
 * 本地合并成品下载/播放接口
 *
 * 为什么需要它：
 *   PHP 内置服务器静态托管 mp4 时忽略 Range 请求头，浏览器无法拖动进度条。
 *   这里自己实现 206 Partial Content，播放器可以边下边播、任意 seek。
 *
 * 用法：
 *   GET /api/youtube/file.php?f=<video_id>          在浏览器里播放
 *   GET /api/youtube/file.php?f=<video_id>&dl=1     作为附件下载
 */

$id = (string)($_GET['f'] ?? '');
$id = preg_replace('/[^A-Za-z0-9_-]/', '', $id);

$dir  = dirname(__DIR__, 2) . '/storage/yt';
$path = $dir . '/' . $id . '.mp4';

if ($id === '' || !@is_file($path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '文件不存在或缓存已过期，请重新解析一次。';
    exit;
}

$meta = [];
$metaFile = $dir . '/' . $id . '.json';
if (@is_file($metaFile)) {
    $meta = json_decode((string)@file_get_contents($metaFile), true) ?: [];
}
$title = trim((string)($meta['title'] ?? '')) ?: $id;
// 文件名去掉 Windows 不允许的字符
$title = preg_replace('/[\\\\\/:*?"<>|\r\n]+/u', '_', $title);
$title = mb_substr($title, 0, 80);
$filename = $title . '.mp4';
$asciiName = preg_replace('/[^A-Za-z0-9._-]/', '_', $id) . '.mp4';

$size  = (int)@filesize($path);
$start = 0;
$end   = $size - 1;
$partial = false;

if (!empty($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/i', $_SERVER['HTTP_RANGE'], $m)) {
    if ($m[1] === '' && $m[2] !== '') {
        // bytes=-N：末尾 N 字节
        $start = max(0, $size - (int)$m[2]);
    } else {
        $start = (int)$m[1];
        if ($m[2] !== '') {
            $end = min((int)$m[2], $size - 1);
        }
    }
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }
    $partial = true;
}

$length = $end - $start + 1;

if (function_exists('set_time_limit')) {
    @set_time_limit(0);
}
while (ob_get_level() > 0) {
    @ob_end_clean();
}

if ($partial) {
    http_response_code(206);
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
}
header('Content-Type: video/mp4');
header('Accept-Ranges: bytes');
header('Content-Length: ' . $length);
header('Cache-Control: public, max-age=3600');
header(
    'Content-Disposition: ' . (isset($_GET['dl']) ? 'attachment' : 'inline')
    . '; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($filename)
);

$fp = @fopen($path, 'rb');
if (!$fp) {
    http_response_code(500);
    exit;
}
fseek($fp, $start);

$chunk = 256 * 1024;
$sent  = 0;
while ($sent < $length && !feof($fp)) {
    $read = fread($fp, min($chunk, $length - $sent));
    if ($read === false || $read === '') {
        break;
    }
    echo $read;
    $sent += strlen($read);
    flush();
}
fclose($fp);
