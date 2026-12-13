<?php
/**
 * 本地部署辅助脚本：初始化 data/keys.db
 * 项目原版依赖服务器上已存在的数据库，仓库中未包含 schema，
 * 此脚本按代码中实际使用的字段建表，可重复执行（幂等）。
 *
 * 用法： php init_db.php
 */

$dbDir = __DIR__ . '/data';
if (!is_dir($dbDir)) {
    mkdir($dbDir, 0755, true);
}

$db = new SQLite3($dbDir . '/keys.db');
$db->exec('PRAGMA journal_mode=WAL');
$db->exec('PRAGMA foreign_keys=ON');

$statements = [
    // 身份码
    "CREATE TABLE IF NOT EXISTS identities (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        code TEXT UNIQUE NOT NULL,
        is_active INTEGER DEFAULT 1,
        created_at TEXT,
        created_ip TEXT,
        last_ip TEXT,
        last_used_at TEXT,
        fingerprint TEXT
    )",

    // 身份权益（套餐/免费额度）
    "CREATE TABLE IF NOT EXISTS identity_benefits (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        identity_id INTEGER NOT NULL REFERENCES identities(id),
        type TEXT NOT NULL,
        total_count INTEGER DEFAULT 0,
        used_count INTEGER DEFAULT 0,
        expires_at TEXT,
        daily_limit INTEGER DEFAULT 0,
        frozen_remain INTEGER DEFAULT 0,
        note TEXT,
        created_at TEXT
    )",

    // 每日用量（parse.php 以 identity_id + benefit_id + date 为唯一键）
    "CREATE TABLE IF NOT EXISTS daily_usage (
        identity_id INTEGER NOT NULL,
        benefit_id INTEGER DEFAULT 0,
        date TEXT NOT NULL,
        used_count INTEGER DEFAULT 0,
        PRIMARY KEY (identity_id, benefit_id, date)
    )",

    // 传统 API Key
    "CREATE TABLE IF NOT EXISTS api_keys (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        key_string TEXT UNIQUE NOT NULL,
        type TEXT DEFAULT 'count',
        total_count INTEGER DEFAULT 0,
        used_count INTEGER DEFAULT 0,
        expires_at TEXT,
        is_active INTEGER DEFAULT 1,
        is_test INTEGER DEFAULT 0,
        daily_limit INTEGER DEFAULT 0,
        note TEXT,
        created_at TEXT
    )",

    // 每个 key/身份的每日用量（parse.php 用 key_id + date 作为唯一键）
    "CREATE TABLE IF NOT EXISTS key_daily_usage (
        key_id INTEGER NOT NULL,
        date TEXT NOT NULL,
        used_count INTEGER DEFAULT 0,
        PRIMARY KEY (key_id, date)
    )",

    // 测试密钥每 IP 每日用量
    "CREATE TABLE IF NOT EXISTS test_ip_usage (
        key_id INTEGER NOT NULL,
        ip_address TEXT NOT NULL,
        date TEXT NOT NULL,
        used_count INTEGER DEFAULT 0,
        PRIMARY KEY (key_id, ip_address, date)
    )",

    // 调用日志
    "CREATE TABLE IF NOT EXISTS usage_log (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        key_id INTEGER,
        url TEXT,
        platform TEXT,
        ip TEXT,
        status TEXT,
        created_at TEXT DEFAULT (datetime('now'))
    )",

    // 订单（支付模块使用）
    "CREATE TABLE IF NOT EXISTS orders (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        order_id TEXT UNIQUE,
        plan_type TEXT,
        plan_name TEXT,
        amount REAL DEFAULT 0,
        total_count INTEGER DEFAULT 0,
        expires_days INTEGER DEFAULT 0,
        key_type TEXT,
        daily_limit INTEGER DEFAULT 0,
        note TEXT,
        status TEXT DEFAULT 'pending',
        identity_code TEXT,
        created_at TEXT DEFAULT (datetime('now'))
    )",

    // 身份码变更记录
    "CREATE TABLE IF NOT EXISTS code_change_log (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        identity_id INTEGER NOT NULL,
        old_code TEXT NOT NULL,
        new_code TEXT NOT NULL,
        ip TEXT,
        user_agent TEXT,
        created_at TEXT
    )",

    // 60 秒去重计费
    "CREATE TABLE IF NOT EXISTS request_dedup (
        dedup_key TEXT PRIMARY KEY,
        counted_at INTEGER
    )",
];

foreach ($statements as $sql) {
    $db->exec($sql);
}

// 索引（提升查询性能）
$db->exec('CREATE INDEX IF NOT EXISTS idx_benefits_identity ON identity_benefits(identity_id)');
$db->exec('CREATE INDEX IF NOT EXISTS idx_usage_log_key ON usage_log(key_id)');

$tables = [];
$res = $db->query("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name");
while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
    $tables[] = $row['name'];
}

echo "数据库已初始化: " . $dbDir . DIRECTORY_SEPARATOR . "keys.db\n";
echo "数据表(" . count($tables) . "): " . implode(', ', $tables) . "\n";
