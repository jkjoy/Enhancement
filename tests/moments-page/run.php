<?php
/** Isolated Typecho/SQLite checks for public moments. No installed config is loaded. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

define('__TYPECHO_ROOT_DIR__', realpath($argv[1] ?? dirname(__DIR__, 5)));
define('__TYPECHO_PLUGIN_DIR__', '/usr/plugins');
require_once __TYPECHO_ROOT_DIR__ . '/var/Typecho/Common.php';
require_once dirname(__DIR__, 2) . '/MomentsHelper.php';
require_once dirname(__DIR__, 2) . '/MomentCommentHelper.php';
Typecho_Cookie::setPrefix('https://fixture.invalid/blog/');

$passed = 0;
function checkMoment(bool $ok, string $label): void
{
    global $passed;
    if (!$ok) { throw new RuntimeException('FAIL: ' . $label); }
    $passed++;
}

$fresh = new PDO('sqlite::memory:');
$fresh->exec(file_get_contents(dirname(__DIR__, 2) . '/sql/SQLite.sql'));
$fresh->exec("INSERT INTO typecho_moments (content) VALUES ('first')");
checkMoment($fresh->query('SELECT likes FROM typecho_moments')->fetchColumn() === 0, 'Fresh install defaults to zero likes');

$file = tempnam(sys_get_temp_dir(), 'enhancement-moments-');
try {
    $db = new Typecho_Db('Pdo_SQLite', 'demo_');
    $db->addServer(['file' => $file], Typecho_Db::READ | Typecho_Db::WRITE);
    Typecho_Db::set($db);
    $pdo = $db->selectDb(Typecho_Db::WRITE);
    $pdo->exec("CREATE TABLE demo_options (name TEXT PRIMARY KEY, user INTEGER, value TEXT);
        INSERT INTO demo_options VALUES ('enh:moments_schema', 0, 'v2');
        CREATE TABLE demo_moments (mid INTEGER PRIMARY KEY, content TEXT, tags TEXT, media TEXT,
            source TEXT, status TEXT, latitude TEXT, longitude TEXT, location_address TEXT, created INTEGER);
        INSERT INTO demo_moments (mid, content, status) VALUES
            (1, 'visible', 'public'), (2, 'hidden', 'private'), (3, 'old', NULL), (4, 'legacy', ''), (5, 'invalid', 'other')");

    // A blocked index creation must leave the upgrade retryable.
    $pdo->exec('CREATE VIEW demo_moments_comments AS SELECT mid FROM demo_moments');
    Enhancement_MomentsHelper::ensureTable();
    checkMoment(Enhancement_SettingsHelper::getInternalOption($db, 'enh:moments_schema') === 'v2', 'Failed migration is not marked complete');
    $pdo->exec('DROP VIEW demo_moments_comments');

    $query = Enhancement_MomentsHelper::publicSelect('mid', 'content', 'likes');
    checkMoment(!$query->getAttribute('order'), 'Caller controls ordering');
    $rows = $db->fetchAll($query->order('mid', Typecho_Db::SORT_DESC));
    checkMoment(array_column($rows, 'mid') === [4, 3, 1], 'Only public and legacy public rows are listed');
    checkMoment($rows[2]['content'] === 'visible' && $rows[2]['likes'] === 0, 'Upgrade preserves data and initializes likes');
    checkMoment(Enhancement_SettingsHelper::getInternalOption($db, 'enh:moments_schema') === 'v3', 'Upgrade recorded');
    checkMoment(!$db->fetchRow(Enhancement_MomentsHelper::publicSelect()->where('mid = ?', 2)), 'Extra filters cannot reveal private moments');
    $mapping = $pdo->query('PRAGMA table_info(demo_moments_comments)')->fetchAll(PDO::FETCH_ASSOC);
    checkMoment(array_column($mapping, 'name') === ['comment_id', 'mid', 'moment_created', 'comment_created']
        && $mapping[0]['pk'] === 1, 'Comment mapping uses the core comment ID as primary key');
    checkMoment($pdo->query('PRAGMA index_info(demo_idx_moments_comments_mid)')->fetch(PDO::FETCH_ASSOC)['name'] === 'mid',
        'Comment mapping indexed by moment');

    foreach ([2, 5, 999, 0, -1, '1x', [1]] as $invalid) {
        checkMoment(Enhancement_MomentsHelper::likePublic($invalid) === null, 'Invalid, hidden or missing moment rejected');
    }
    checkMoment(Enhancement_MomentsHelper::likedPublicIds() === [] && $pdo->query('SELECT SUM(likes) FROM demo_moments')->fetchColumn() === 0,
        'No cookie or counter change on rejection');
    checkMoment(Enhancement_MomentsHelper::likePublic('1') === 1 && Enhancement_MomentsHelper::likePublic(1) === 1,
        'Repeated likes in the same browser do not increment twice');
    $first = $_COOKIE;
    $_COOKIE = [];
    checkMoment(Enhancement_MomentsHelper::likePublic(1) === 2, 'New browser increments existing count');
    $_COOKIE = $first;
    checkMoment(Enhancement_MomentsHelper::likePublic(1) === 2, 'Original browser gets current count');
    $pdo->exec("UPDATE demo_moments SET status = 'private' WHERE mid = 1");
    checkMoment(Enhancement_MomentsHelper::likePublic(1) === null, 'Old cookie cannot expose a now private count');
    checkMoment(Enhancement_MomentsHelper::likePublic(3) === 1 && Enhancement_MomentsHelper::likePublic(4) === 1,
        'Legacy public statuses can receive likes');
    $pdo->exec("INSERT INTO demo_moments (mid, status) VALUES (106, 'public')");
    $_COOKIE[array_key_first($first)] = implode('.', range(6, 105));
    checkMoment(Enhancement_MomentsHelper::likePublic(106) === 1 && Enhancement_MomentsHelper::likedPublicIds() === range(7, 106),
        'Cookie keeps only the latest 100 liked IDs');

    $pdo->exec("CREATE TABLE demo_comments (coid INTEGER PRIMARY KEY, cid INTEGER, created INTEGER, status TEXT);
        INSERT INTO demo_comments VALUES (11, 7, 12, 'approved'), (12, 7, 13, 'waiting'), (13, 8, 14, 'approved');
        UPDATE demo_moments SET created = 10 WHERE mid IN (3, 4);
        INSERT INTO demo_moments_comments VALUES (11, 3, 10, 12), (12, 3, 10, 13), (13, 4, 10, 14)");
    checkMoment(Enhancement_MomentCommentHelper::counts(7, [3, 4]) === [3 => 1],
        'Only approved comments on this page count');
    $page = (object)['template' => 'page-moments.php', 'type' => 'page'];
    $_POST['enhancement_moment'] = 3;
    Enhancement_MomentCommentHelper::prepare(['cid' => 7, 'parent' => 11], $page);
    foreach ([2, 4, 999] as $mid) {
        $_POST['enhancement_moment'] = $mid;
        $rejected = false;
        try {
            Enhancement_MomentCommentHelper::prepare(['cid' => 7, 'parent' => 11], $page);
        } catch (Typecho_Widget_Exception $e) {
            $rejected = $e->getCode() === 403;
        }
        checkMoment($rejected, 'Private, unrelated and missing moments reject replies');
    }
    $pdo->exec('UPDATE demo_comments SET created = 99 WHERE coid = 11;
        UPDATE demo_moments SET created = 99 WHERE mid = 4');
    checkMoment(!Enhancement_MomentCommentHelper::counts(7, [3]) && !Enhancement_MomentCommentHelper::counts(8, [4]),
        'Reused comment and moment IDs do not inherit old associations');
    echo "$passed moments-page checks passed.\n";
} finally {
    unlink($file);
}
