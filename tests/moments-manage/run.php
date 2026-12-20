<?php
/** Isolated Typecho/SQLite checks for enhanced moments capabilities and Memos API filters. */
declare(strict_types=1);

if (PHP_SAPI === 'cli-server') {
    $directory = getenv('ENHANCEMENT_MOMENTS_MANAGE_DIR');
    $root = getenv('ENHANCEMENT_MOMENTS_MANAGE_ROOT');
    if (!$directory || !$root || !is_file($directory . '/fixture.sqlite')) {
        http_response_code(404);
        exit;
    }
    date_default_timezone_set('UTC');
    define('__TYPECHO_ROOT_DIR__', $root);
    define('__TYPECHO_PLUGIN_DIR__', '/usr/plugins');
    define('__TYPECHO_THEME_DIR__', '/usr/themes');
    define('__TYPECHO_ADMIN_DIR__', '/admin/');
    define('__TYPECHO_DEBUG__', true);
    $_SERVER['SCRIPT_NAME'] = '/fixture.php';
    require_once $root . '/var/Typecho/Common.php';
    Typecho\Common::init();
    $db = new Typecho\Db('Pdo_SQLite', 'typecho_');
    $db->addServer(['file' => $directory . '/fixture.sqlite'], Typecho\Db::READ | Typecho\Db::WRITE);
    Typecho\Db::set($db);
    Typecho\Widget::widget('Widget_Init');
    require_once dirname(__DIR__, 2) . '/Plugin.php';
    require_once dirname(__DIR__, 2) . '/Memos/Action.php';
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if ($path === '/api/v1/memos') {
        Typecho_Widget::widget('Enhancement_Memos_Action')->action();
        exit;
    }
    if ($path === '/admin/extending.php') {
        define('__TYPECHO_ADMIN__', true);
        $_SERVER['SCRIPT_NAME'] = '/admin/extending.php';
        Typecho_Widget::widget('Widget_User')->simpleLogin(1, true);
        set_include_path(get_include_path() . PATH_SEPARATOR . $root . '/admin');
        $db = Typecho_Db::get();
        include dirname(__DIR__, 2) . '/manage-moments.php';
        exit;
    }
    if ($path === '/action/enhancement-moments-edit' || $path === '/action/enhancement-edit') {
        Typecho_Widget::widget('Widget_User')->simpleLogin(1, true);
        require_once dirname(__DIR__, 2) . '/Action.php';
        if ($path === '/action/enhancement-moments-edit') {
            $_GET['action'] = 'enhancement-moments-edit';
        }
        Typecho_Widget::widget('Enhancement_Action')->action();
        exit;
    }
    http_response_code(404);
    exit;
}

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('ENHANCEMENT_QQ_FIXTURE_LIBRARY', true);
require dirname(__DIR__) . '/qq-notify/run.php';

try {
    $address = qqAddress();
    $base = 'http://' . $address;
    $pdo = fixtureDatabase($root, $directory, $base);
    $token = 'isolated-moments-manage-token';
    $pdo->prepare("UPDATE typecho_options SET value=? WHERE name='plugin:Enhancement' AND user=0")
        ->execute([serialize(['moments_token' => $token, 'moments_image_text' => '分享图片'])]);
    $pdo->prepare("UPDATE typecho_options SET value=? WHERE name='timezone' AND user=0")
        ->execute(['28800']);

    // Direct helper checks in-process against the isolated SQLite fixture.
    define('__TYPECHO_ROOT_DIR__', $root);
    define('__TYPECHO_PLUGIN_DIR__', '/usr/plugins');
    define('__TYPECHO_THEME_DIR__', '/usr/themes');
    define('__TYPECHO_ADMIN_DIR__', '/admin/');
    require_once $root . '/var/Typecho/Common.php';
    Typecho\Common::init();
    $db = new Typecho\Db('Pdo_SQLite', 'typecho_');
    $db->addServer(['file' => $directory . '/fixture.sqlite'], Typecho\Db::READ | Typecho\Db::WRITE);
    Typecho\Db::set($db);
    require_once dirname(__DIR__, 2) . '/FormHelper.php';
    require_once dirname(__DIR__, 2) . '/MomentsHelper.php';

    // 1. Tag parsing, formatting, and hashtag extraction
    qqCheck(
        Enhancement_MomentsHelper::parseTags('生活， #随记, 生活, "摄影"') === ['生活', '随记', '"摄影"'],
        'parseTags handles Chinese/ASCII commas, leading #, and deduplicates'
    );
    qqCheck(
        Enhancement_MomentsHelper::parseTags('["生活","摄影","生活"]') === ['生活', '摄影'],
        'parseTags decodes JSON arrays cleanly'
    );
    qqCheck(
        Enhancement_MomentsHelper::formatTagsForInput('["生活","随记"]') === '生活, 随记',
        'formatTagsForInput formats JSON tags for input display'
    );
    $extractedTags = Enhancement_MomentsHelper::extractHashtagsFromContent(
        "# 标题不是标签\n今天天气不错 #生活 #摄影 颜色 #2563eb `#代码不算`\n```\n#代码块不算\n```\nhttps://example.com/#anchor"
    );
    qqCheck(
        $extractedTags === ['生活', '摄影'],
        'extractHashtagsFromContent extracts valid hashtags and ignores headings/hex/code/anchors',
        $extractedTags
    );

    // 2. Media parsing, validation, and merging
    $valid = true;
    $parsedMedia = Enhancement_MomentsHelper::parseMedia([
        ['url' => 'https://example.com/a.jpg', 'type' => 'PHOTO'],
        ['url' => 'https://example.com/b.mp4'],
        ['url' => '/usr/uploads/c.webp'],
        ['url' => 'https://example.com/a.jpg']
    ], true, $valid);
    qqCheck(
        $valid === true
            && count($parsedMedia) === 3
            && $parsedMedia[0]['type'] === 'PHOTO'
            && $parsedMedia[1]['type'] === 'VIDEO'
            && $parsedMedia[2]['url'] === '/usr/uploads/c.webp',
        'parseMedia validates, classifies video/photo, allows relative paths, and deduplicates',
        $parsedMedia
    );

    $badValid = true;
    Enhancement_MomentsHelper::parseMedia([['url' => 'javascript:alert(1)']], true, $badValid);
    qqCheck($badValid === false, 'parseMedia rejects javascript: URLs');

    $merged = Enhancement_MomentsHelper::mergeMedia(
        [['type' => 'PHOTO', 'url' => 'https://example.com/1.jpg']],
        [['type' => 'PHOTO', 'url' => 'https://example.com/1.jpg'], ['type' => 'PHOTO', 'url' => 'https://example.com/2.jpg']]
    );
    qqCheck(count($merged) === 2, 'mergeMedia preserves existing items and appends new unique ones');

    // 3. Timestamp parsing & datetime-local formatting
    $ts = Enhancement_MomentsHelper::parseTimestamp('2026-12-20T14:35', 28800);
    qqCheck(
        $ts !== null && Enhancement_MomentsHelper::formatDateTimeLocal($ts, 28800) === '2026-12-20T14:35',
        'parseTimestamp and formatDateTimeLocal round-trip in site timezone',
        ['ts' => $ts]
    );

    // 4. Image upload validation rejects invalid files
    $badFile = tempnam($directory, 'badimg-');
    file_put_contents($badFile, 'not a real image');
    $rejectedBadImage = false;
    try {
        Enhancement_MomentsHelper::storeUploadedImage([
            'error' => UPLOAD_ERR_OK,
            'tmp_name' => $badFile,
            'name' => 'fake.png',
            'size' => 16
        ]);
    } catch (RuntimeException $e) {
        $rejectedBadImage = true;
    }
    qqCheck($rejectedBadImage, 'storeUploadedImage rejects non-image payloads');

    // 5. HTTP tests against /api/v1/memos
    $env = getenv();
    $env['ENHANCEMENT_MOMENTS_MANAGE_DIR'] = $directory;
    $env['ENHANCEMENT_MOMENTS_MANAGE_ROOT'] = $root;
    qqStartServer($address, __FILE__, $env, $directory . '/typecho.log');

    $authHeaders = ['Authorization: Bearer ' . $token];

    // 5a. Empty content & empty media rejected
    $emptyResp = fixtureRequest($base, '/api/v1/memos', 'POST', ['content' => '   '], $authHeaders);
    qqCheck($emptyResp['status'] === 400 && empty($emptyResp['json']['success']), 'Empty content without media returns 400', $emptyResp);

    // 5b. Media-only moment succeeds with configured fallback text
    $mediaOnlyResp = fixtureRequest($base, '/api/v1/memos', 'POST', [
        'content' => '',
        'media' => [['type' => 'PHOTO', 'url' => 'https://example.com/only.jpg']],
        'source' => 'mobile',
        'location_address' => '上海 · 静安'
    ], $authHeaders);
    qqCheck($mediaOnlyResp['status'] === 200 && !empty($mediaOnlyResp['json']['success']), 'Media-only moment publishes via API', $mediaOnlyResp);

    // 5c. Hashtag auto-extraction on API publish + private moment
    $hashResp = fixtureRequest($base, '/api/v1/memos', 'POST', [
        'content' => '傍晚散步 #散步 #城市',
        'source' => 'qq',
        'status' => 'public',
        'location_address' => '北京 · 朝阳'
    ], $authHeaders);
    qqCheck($hashResp['status'] === 200 && !empty($hashResp['json']['success']), 'Public moment with inline hashtags publishes', $hashResp);
    $hashMid = (int)($hashResp['json']['id'] ?? 0);

    $privateResp = fixtureRequest($base, '/api/v1/memos', 'POST', [
        'content' => '私密日记 #秘密',
        'source' => 'weixin',
        'status' => 'private'
    ], $authHeaders);
    qqCheck($privateResp['status'] === 200 && !empty($privateResp['json']['success']), 'Private moment publishes', $privateResp);

    // Seed likes on the public hashtag moment
    $pdo->prepare('UPDATE typecho_moments SET likes = 7 WHERE mid = ?')->execute([$hashMid]);

    // 5d. Verify GET listing includes location_address, likes, auto-extracted tags, and fallback text
    $listPublic = fixtureRequest($base, '/api/v1/memos?limit=20');
    qqCheck($listPublic['status'] === 200 && count($listPublic['json'] ?? []) === 2, 'Public listing hides private moments', $listPublic);
    $byId = array_column($listPublic['json'] ?? [], null, 'id');
    $hashItem = $byId[(string)$hashMid] ?? [];
    qqCheck(
        ($hashItem['tags'] ?? []) === ['散步', '城市']
            && ($hashItem['location_address'] ?? '') === '北京 · 朝阳'
            && ($hashItem['likes'] ?? -1) === 7,
        'GET /api/v1/memos returns extracted tags, location_address, and likes',
        $hashItem
    );

    $mediaOnlyMid = (string)($mediaOnlyResp['json']['id'] ?? '');
    qqCheck(
        ($byId[$mediaOnlyMid]['content'] ?? '') === '分享图片'
            && ($byId[$mediaOnlyMid]['location_address'] ?? '') === '上海 · 静安',
        'Media-only moment stores configured moments_image_text fallback',
        $byId[$mediaOnlyMid] ?? null
    );

    // 5e. Verify tag, source, keyword, and status filters
    $byTag = fixtureRequest($base, '/api/v1/memos?tag=' . rawurlencode('散步'));
    qqCheck(count($byTag['json'] ?? []) === 1 && ($byTag['json'][0]['id'] ?? '') === (string)$hashMid, 'Tag filter matches exact tag', $byTag);

    $bySource = fixtureRequest($base, '/api/v1/memos?source=mobile');
    qqCheck(count($bySource['json'] ?? []) === 1 && ($bySource['json'][0]['id'] ?? '') === $mediaOnlyMid, 'Source filter matches mobile moments', $bySource);

    $byQuery = fixtureRequest($base, '/api/v1/memos?q=' . rawurlencode('静安'));
    qqCheck(count($byQuery['json'] ?? []) === 1 && ($byQuery['json'][0]['id'] ?? '') === $mediaOnlyMid, 'Keyword filter matches location_address', $byQuery);

    // Unauthenticated status=private must NOT leak private moments
    $unauthPrivate = fixtureRequest($base, '/api/v1/memos?status=private');
    $unauthIds = array_column($unauthPrivate['json'] ?? [], 'id');
    qqCheck(!in_array((string)($privateResp['json']['id'] ?? ''), $unauthIds, true), 'Unauthenticated status=private cannot leak private moments', $unauthPrivate);

    // Authenticated status=private returns only private moments
    $authPrivate = fixtureRequest($base, '/api/v1/memos?status=private', 'GET', null, $authHeaders);
    qqCheck(
        $authPrivate['status'] === 200
            && count($authPrivate['json'] ?? []) === 1
            && ($authPrivate['json'][0]['status'] ?? '') === 'private',
        'Authenticated status=private filters to private moments',
        $authPrivate
    );

    // Register Enhancement/manage-moments.php panel in fixture panelTable so Widget_Menu initializes cleanly
    $panelTable = [
        'parent' => [],
        'child' => [3 => [['瞬间', '瞬间管理', 'extending.php?panel=Enhancement%2Fmanage-moments.php', 'administrator', false]]],
        'file' => ['Enhancement%2Fmanage-moments.php']
    ];
    $pdo->prepare("UPDATE typecho_options SET value=? WHERE name='panelTable' AND user=0")
        ->execute([serialize($panelTable)]);

    // 5f. Render manage-moments.php and test full admin CRUD + status toggle + edit media preservation
    $adminPagePath = '/admin/extending.php?panel=' . urlencode('Enhancement/manage-moments.php');
    $adminPageUrl = $base . $adminPagePath;
    $pageResp = fixtureRequest($base, $adminPagePath);
    $pageBody = (string)($pageResp['body'] ?? '');
    qqCheck(
        $pageResp['status'] === 200
            && strpos($pageBody, 'enh-moments-app') !== false
            && strpos($pageBody, '傍晚散步') !== false
            && strpos($pageBody, '分享图片') !== false,
        'manage-moments.php renders refactored UI with moments list',
        ['status' => $pageResp['status'], 'len' => strlen($pageBody), 'sample' => substr($pageBody, 0, 600)]
    );

    // Extract CSRF security token from the rendered form action
    $csrfToken = '';
    if (preg_match('/action="[^"]*enhancement-moments-edit\?_=([a-f0-9]+)"/i', $pageBody, $m)) {
        $csrfToken = $m[1];
    }
    qqCheck($csrfToken !== '', 'manage-moments.php embeds valid Typecho CSRF token');

    $adminPostHeaders = [
        'Content-Type: application/x-www-form-urlencoded',
        'Referer: ' . $adminPageUrl
    ];

    // Insert moment with media + custom created time + inline hashtag
    $insertResp = fixtureRequest(
        $base,
        '/action/enhancement-moments-edit?_=' . $csrfToken,
        'POST',
        http_build_query([
            'do' => 'insert',
            'content' => '后台测试发布 #开发日志',
            'tags' => '',
            'media' => json_encode([['type' => 'PHOTO', 'url' => 'https://example.com/backend.jpg']]),
            'status' => 'public',
            'location_address' => '深圳 · 南山',
            'latitude' => '22.5333',
            'longitude' => '113.9304',
            'created' => '2026-12-19T09:30'
        ]),
        $adminPostHeaders
    );
    $insertedRow = $pdo->query("SELECT * FROM typecho_moments WHERE content LIKE '%后台测试发布%' ORDER BY mid DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    qqCheck(
        is_array($insertedRow)
            && strpos((string)($insertedRow['media'] ?? ''), 'backend.jpg') !== false
            && strpos((string)($insertedRow['tags'] ?? ''), '开发日志') !== false
            && (string)($insertedRow['location_address'] ?? '') === '深圳 · 南山'
            && (int)($insertedRow['created'] ?? 0) === Enhancement_MomentsHelper::parseTimestamp('2026-12-19T09:30', 28800),
        'Admin insertMoment saves media, auto-extracted tag, location, and custom created timestamp',
        $insertedRow
    );
    $adminMid = (int)($insertedRow['mid'] ?? 0);
    $oldCreated = (int)($insertedRow['created'] ?? 0);

    // Seed a moments_comments mapping row to verify created-time sync & delete cleanup
    $pdo->prepare('INSERT INTO typecho_moments_comments (comment_id, mid, moment_created, comment_created) VALUES (?, ?, ?, ?)')
        ->execute([9001, $adminMid, $oldCreated, $oldCreated + 10]);

    // Render edit mode page for this moment
    $editPagePath = $adminPagePath . '&mid=' . $adminMid;
    $editPageUrl = $base . $editPagePath;
    $editPageResp = fixtureRequest($base, $editPagePath);
    $editBody = (string)($editPageResp['body'] ?? '');
    qqCheck(
        $editPageResp['status'] === 200
            && strpos($editBody, '编辑瞬间 #' . $adminMid) !== false
            && strpos($editBody, 'backend.jpg') !== false
            && strpos($editBody, '2026-12-19T09:30') !== false,
        'manage-moments.php edit mode pre-fills media, content, and created timestamp',
        ['status' => $editPageResp['status']]
    );

    $editCsrf = '';
    if (preg_match('/action="[^"]*enhancement-moments-edit\?_=([a-f0-9]+)"/i', $editBody, $m)) {
        $editCsrf = $m[1];
    }

    // Update moment: keep existing media, append markdown image, change created time
    fixtureRequest(
        $base,
        '/action/enhancement-moments-edit?_=' . $editCsrf,
        'POST',
        http_build_query([
            'do' => 'update',
            'mid' => (string)$adminMid,
            'content' => "后台更新正文\n![新图](https://example.com/added.png)",
            'tags' => '开发日志, 迭代',
            'media' => json_encode([['type' => 'PHOTO', 'url' => 'https://example.com/backend.jpg']]),
            'status' => 'public',
            'created' => '2026-12-19T10:15'
        ]),
        [
            'Content-Type: application/x-www-form-urlencoded',
            'Referer: ' . $editPageUrl
        ]
    );
    $updatedRow = $pdo->query('SELECT * FROM typecho_moments WHERE mid=' . $adminMid)->fetch(PDO::FETCH_ASSOC);
    $updatedMedia = Enhancement_MomentsHelper::parseMedia($updatedRow['media'] ?? '');
    $syncedCommentCreated = $pdo->query('SELECT moment_created FROM typecho_moments_comments WHERE comment_id=9001')->fetchColumn();
    $expectedNewCreated = Enhancement_MomentsHelper::parseTimestamp('2026-12-19T10:15', 28800);
    qqCheck(
        is_array($updatedRow)
            && count($updatedMedia) === 2
            && $updatedMedia[0]['url'] === 'https://example.com/backend.jpg'
            && $updatedMedia[1]['url'] === 'https://example.com/added.png'
            && (int)$updatedRow['created'] === $expectedNewCreated
            && (int)$syncedCommentCreated === $expectedNewCreated,
        'Admin updateMoment preserves existing media, merges inline images, and syncs moments_comments timestamp',
        ['row' => $updatedRow, 'synced' => $syncedCommentCreated]
    );

    // Toggle status (public -> private) via AJAX JSON
    $toggleResp = fixtureRequest(
        $base,
        '/action/enhancement-moments-edit?do=toggle-status&_=' . $csrfToken,
        'POST',
        http_build_query(['mid' => [$adminMid]]),
        array_merge($adminPostHeaders, ['X-Requested-With: XMLHttpRequest', 'Accept: application/json'])
    );
    $toggledStatus = $pdo->query('SELECT status FROM typecho_moments WHERE mid=' . $adminMid)->fetchColumn();
    qqCheck(
        $toggleResp['status'] === 200 && !empty($toggleResp['json']['success']) && $toggledStatus === 'private',
        'toggle-status switches public moment to private',
        ['resp' => $toggleResp, 'status' => $toggledStatus]
    );

    // Batch set back to public
    fixtureRequest(
        $base,
        '/action/enhancement-moments-edit?do=public&_=' . $csrfToken,
        'POST',
        http_build_query(['mid' => [$adminMid]]),
        $adminPostHeaders
    );
    $publicStatus = $pdo->query('SELECT status FROM typecho_moments WHERE mid=' . $adminMid)->fetchColumn();
    qqCheck($publicStatus === 'public', 'Batch do=public restores moment to public');

    // Delete moment and verify moments_comments row is cleaned up
    fixtureRequest(
        $base,
        '/action/enhancement-moments-edit?do=delete&_=' . $csrfToken,
        'POST',
        http_build_query(['mid' => [$adminMid]]),
        $adminPostHeaders
    );
    $deletedMoment = $pdo->query('SELECT COUNT(*) FROM typecho_moments WHERE mid=' . $adminMid)->fetchColumn();
    $deletedCommentMap = $pdo->query('SELECT COUNT(*) FROM typecho_moments_comments WHERE mid=' . $adminMid)->fetchColumn();
    qqCheck(
        (int)$deletedMoment === 0 && (int)$deletedCommentMap === 0,
        'deleteMoment removes moment and cleans moments_comments mapping'
    );

    // Filter view render checks (tag, source, sort=likes, keywords)
    $filteredResp = fixtureRequest($base, $adminPagePath . '&status=public&source=qq&tag=' . rawurlencode('散步') . '&sort=likes&keywords=' . rawurlencode('散步'));
    qqCheck(
        $filteredResp['status'] === 200 && strpos((string)($filteredResp['body'] ?? ''), '傍晚散步') !== false,
        'manage-moments.php renders combined status/source/tag/sort/keyword filters cleanly',
        ['status' => $filteredResp['status']]
    );

    // 6. Check server log has no PHP errors/warnings/notices
    $log = file_get_contents($directory . '/typecho.log');
    qqCheck(
        preg_match('/PHP (?:Warning|Fatal error|Parse error|Deprecated|Notice)/i', (string)$log) !== 1,
        'Requests produce no PHP errors or warnings',
        $log
    );
} catch (Throwable $exception) {
    qqCheck(false, 'Runner exception', $exception->getMessage());
} finally {
    foreach ($processes as $process) {
        if (is_resource($process)) {
            proc_terminate($process);
            proc_close($process);
        }
    }
    $db = null;
    $pdo = null;
    if (!$failures) {
        foreach (glob($directory . '/*') as $file) {
            @unlink($file);
        }
        @rmdir($directory);
    }
}

echo $passed . ' assertions passed; ' . count($failures) . " failed.\n";
if ($failures) {
    echo 'Fixture logs retained: ' . $directory . "\n";
}
exit($failures ? 1 : 0);
