<?php

class Enhancement_MomentsHelper
{
    private const LIKES_COOKIE = 'enh_moment_likes';
    private const LIKE_HISTORY = 100;
    private const MAX_MEDIA_ITEMS = 20;
    private const MAX_UPLOAD_BYTES = 10485760;
    private const MAX_UPLOAD_PIXELS = 20000000;

    public static function imageFallbackText(): string
    {
        if (class_exists('Enhancement_Plugin')) {
            try {
                $settings = Enhancement_Plugin::runtimeSettings();
                $fallback = isset($settings->moments_image_text) ? trim((string)$settings->moments_image_text) : '';
                if ($fallback !== '') {
                    return $fallback;
                }
            } catch (Throwable $e) {
            }
        }

        return '图片';
    }

    public static function sourceLabels(): array
    {
        return array(
            'web' => _t('Web端'),
            'mobile' => _t('手机端'),
            'api' => 'API',
            'qq' => 'QQ',
            'weixin' => _t('微信')
        );
    }

    public static function parseTags($raw): array
    {
        $items = array();
        if (is_array($raw)) {
            $items = $raw;
        } elseif (is_scalar($raw)) {
            $text = trim((string)$raw);
            if ($text !== '') {
                $decoded = json_decode($text, true);
                if (is_array($decoded)) {
                    $items = $decoded;
                } else {
                    $parts = preg_split('/\s*[,，]\s*/u', $text);
                    $items = is_array($parts) ? $parts : array($text);
                }
            }
        }

        $tags = array();
        $seen = array();
        foreach ($items as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $tag = trim((string)$item);
            $tag = ltrim($tag, "# \t\n\r\0\x0B");
            if ($tag === '') {
                continue;
            }
            $key = function_exists('mb_strtolower') ? mb_strtolower($tag, 'UTF-8') : strtolower($tag);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $tags[] = $tag;
        }

        return $tags;
    }

    public static function formatTagsForInput($raw): string
    {
        return implode(', ', self::parseTags($raw));
    }

    public static function extractHashtagsFromContent($content): array
    {
        if (!is_string($content) || trim($content) === '') {
            return array();
        }

        // Remove code blocks and inline code so code tokens are not mistaken for tags.
        $cleaned = preg_replace('/```[\s\S]*?```/u', ' ', $content);
        $cleaned = preg_replace('/`[^`\n]+`/u', ' ', (string)$cleaned);

        if (!preg_match_all(
            '/(?:^|\s)#((?![0-9a-fA-F]{3}(?:\s|$)|[0-9a-fA-F]{6}(?:\s|$))[^\s#<>\/\\\\,，。！？!?：:;；"\'()\[\]{}]{1,24})/u',
            (string)$cleaned,
            $matches
        )) {
            return array();
        }

        return self::parseTags($matches[1]);
    }

    public static function encodeTags($raw, int $maxLength = 200): ?string
    {
        $tags = self::parseTags($raw);
        if (empty($tags)) {
            return null;
        }

        $encoded = json_encode($tags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($encoded) && Typecho_Common::strLen($encoded) <= $maxLength) {
            return $encoded;
        }

        $joined = implode(', ', $tags);
        if (Typecho_Common::strLen($joined) > $maxLength) {
            $joined = Typecho_Common::subStr($joined, 0, $maxLength, '');
        }
        $joined = rtrim($joined, ", \t");

        return $joined === '' ? null : $joined;
    }

    public static function isSafeMediaUrl($url, bool $allowRelative = true): bool
    {
        if (!is_scalar($url)) {
            return false;
        }

        $url = trim((string)$url);
        if ($url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f<>\\\\]/', $url)) {
            return false;
        }

        if ($allowRelative && preg_match('#^/(?!/)#', $url)) {
            return true;
        }

        if ($allowRelative && strncmp($url, '//', 2) === 0) {
            $url = 'https:' . $url;
        }

        if (class_exists('Enhancement_FormHelper')) {
            return Enhancement_FormHelper::validateHttpUrl($url);
        }

        $parts = @parse_url($url);
        if (!is_array($parts)) {
            return false;
        }
        $scheme = isset($parts['scheme']) ? strtolower((string)$parts['scheme']) : '';
        $host = isset($parts['host']) ? trim((string)$parts['host']) : '';

        return in_array($scheme, array('http', 'https'), true)
            && $host !== ''
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }

    public static function detectMediaTypeByUrl(string $url, string $hint = ''): string
    {
        $hintUpper = strtoupper(trim($hint));
        if ($hintUpper === 'VIDEO' || strpos(strtolower($hint), 'video') === 0) {
            return 'VIDEO';
        }

        $path = parse_url($url, PHP_URL_PATH);
        $ext = is_string($path) ? strtolower(pathinfo($path, PATHINFO_EXTENSION)) : '';
        if (in_array($ext, array('mp4', 'webm', 'ogg', 'm4v', 'mov'), true)) {
            return 'VIDEO';
        }

        return 'PHOTO';
    }

    public static function parseMedia($raw, bool $allowRelative = true, ?bool &$valid = null): array
    {
        $valid = true;
        if ($raw === null || $raw === '' || $raw === array()) {
            return array();
        }

        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '') {
                return array();
            }
            $decoded = json_decode($trimmed, true);
            if (!is_array($decoded)) {
                $valid = false;
                return array();
            }
            $raw = $decoded;
        }

        if (!is_array($raw)) {
            $valid = false;
            return array();
        }

        if (!empty($raw) && !array_key_exists(0, $raw) && isset($raw['url'])) {
            $raw = array($raw);
        }

        $media = array();
        $seen = array();
        foreach (array_slice($raw, 0, self::MAX_MEDIA_ITEMS) as $entry) {
            if (is_string($entry)) {
                $url = trim($entry);
                if (!self::isSafeMediaUrl($url, $allowRelative)) {
                    $valid = false;
                    return array();
                }
                if (isset($seen[$url])) {
                    continue;
                }
                $seen[$url] = true;
                $media[] = array(
                    'type' => self::detectMediaTypeByUrl($url),
                    'url' => $url
                );
                continue;
            }

            if (!is_array($entry)) {
                $valid = false;
                return array();
            }

            $url = isset($entry['url']) && is_scalar($entry['url']) ? trim((string)$entry['url']) : '';
            if ($url === '' || !self::isSafeMediaUrl($url, $allowRelative)) {
                $valid = false;
                return array();
            }
            if (isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;

            $typeHint = isset($entry['type']) && is_scalar($entry['type']) ? trim((string)$entry['type']) : '';
            $item = array(
                'type' => self::detectMediaTypeByUrl($url, $typeHint),
                'url' => $url
            );

            foreach (array('name', 'title', 'alt', 'mime') as $textKey) {
                if (isset($entry[$textKey]) && is_scalar($entry[$textKey])) {
                    $val = trim((string)$entry[$textKey]);
                    if ($val !== '') {
                        $item[$textKey] = substr($val, 0, 255);
                    }
                }
            }
            foreach (array('width', 'height', 'size') as $intKey) {
                if (isset($entry[$intKey]) && is_numeric($entry[$intKey]) && (int)$entry[$intKey] >= 0) {
                    $item[$intKey] = (int)$entry[$intKey];
                }
            }

            $media[] = $item;
        }

        return $media;
    }

    public static function mergeMedia(array ...$lists): array
    {
        $merged = array();
        $seen = array();

        foreach ($lists as $list) {
            foreach ($list as $item) {
                if (!is_array($item) || empty($item['url'])) {
                    continue;
                }
                $url = trim((string)$item['url']);
                if ($url === '' || isset($seen[$url])) {
                    continue;
                }
                $seen[$url] = true;
                $merged[] = $item;
                if (count($merged) >= self::MAX_MEDIA_ITEMS) {
                    return $merged;
                }
            }
        }

        return $merged;
    }

    public static function encodeMedia(array $items): ?string
    {
        if (empty($items)) {
            return null;
        }

        $encoded = json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return is_string($encoded) ? $encoded : null;
    }

    public static function parseTimestamp($value, $timezoneOffset = null): ?int
    {
        if ($value === null || !is_scalar($value)) {
            return null;
        }

        $raw = trim((string)$value);
        if ($raw === '') {
            return null;
        }

        $isCompactCalendarDate = preg_match(
            '/^(?:19|20)\d{2}(?:0[1-9]|1[0-2])(?:0[1-9]|[12]\d|3[01])(?:\d{6})?$/',
            $raw
        ) === 1;

        if (!$isCompactCalendarDate && is_numeric($raw)) {
            $ts = intval($raw);
            return $ts >= 0 ? $ts : null;
        }

        if ($timezoneOffset === null) {
            try {
                $timezoneOffset = (int)Typecho_Widget::widget('Widget_Options')->timezone;
            } catch (Throwable $e) {
                $timezoneOffset = 0;
            }
        } else {
            $timezoneOffset = (int)$timezoneOffset;
        }

        $timezone = new DateTimeZone(($timezoneOffset < 0 ? '-' : '+') . gmdate('H:i', abs($timezoneOffset)));
        try {
            return (new DateTimeImmutable($raw, $timezone))->getTimestamp();
        } catch (Exception $e) {
            return null;
        }
    }

    public static function formatDateTimeLocal(int $timestamp, $timezoneOffset = null): string
    {
        if ($timestamp <= 0) {
            return '';
        }

        if ($timezoneOffset === null) {
            try {
                $timezoneOffset = (int)Typecho_Widget::widget('Widget_Options')->timezone;
            } catch (Throwable $e) {
                $timezoneOffset = 0;
            }
        } else {
            $timezoneOffset = (int)$timezoneOffset;
        }

        return gmdate('Y-m-d\TH:i', $timestamp + $timezoneOffset);
    }

    public static function storeUploadedImage(array $file): array
    {
        $errorCode = isset($file['error']) ? intval($file['error']) : UPLOAD_ERR_NO_FILE;
        if ($errorCode !== UPLOAD_ERR_OK) {
            throw new RuntimeException(_t('图片上传失败，请重试'));
        }

        $tmpName = isset($file['tmp_name']) ? (string)$file['tmp_name'] : '';
        if ($tmpName === '' || !is_file($tmpName) || !is_readable($tmpName)) {
            throw new RuntimeException(_t('无效的上传文件'));
        }

        $bytes = @file_get_contents($tmpName);
        if (!is_string($bytes) || $bytes === '') {
            throw new RuntimeException(_t('图片内容为空'));
        }

        $size = strlen($bytes);
        if ($size > self::MAX_UPLOAD_BYTES) {
            throw new RuntimeException(_t('单张图片不能超过 10 MB'));
        }

        $info = @getimagesizefromstring($bytes);
        $allowedTypes = array(
            IMAGETYPE_JPEG => array('image/jpeg', 'jpg'),
            IMAGETYPE_PNG => array('image/png', 'png'),
            IMAGETYPE_GIF => array('image/gif', 'gif'),
            IMAGETYPE_WEBP => array('image/webp', 'webp')
        );
        if (
            !is_array($info)
            || !isset($allowedTypes[$info[2]])
            || $info[0] < 1
            || $info[1] < 1
            || $info[0] > 10000
            || $info[1] > 10000
            || ($info[0] * $info[1]) > self::MAX_UPLOAD_PIXELS
        ) {
            throw new RuntimeException(_t('仅支持 JPG、PNG、GIF、WebP 格式的有效图片'));
        }

        if (function_exists('imagecreatefromstring')) {
            $decoded = @imagecreatefromstring($bytes);
            if ($decoded === false) {
                throw new RuntimeException(_t('图片解析失败，请确认文件未损坏'));
            }
            if (PHP_VERSION_ID < 80000) {
                imagedestroy($decoded);
            }
            unset($decoded);
        }

        $mime = $allowedTypes[$info[2]][0];
        $ext = $allowedTypes[$info[2]][1];
        $generatedName = 'moment-' . bin2hex(random_bytes(10)) . '.' . $ext;
        $uploadPayload = array(
            'name' => $generatedName,
            'type' => $mime,
            'size' => $size,
            'tmp_name' => $tmpName,
            'bytes' => $bytes
        );

        $url = '';
        if (class_exists('Enhancement_S3Helper') && Enhancement_S3Helper::enabled()) {
            $stored = Enhancement_S3Helper::uploadHandle($uploadPayload);
            if (!is_array($stored)) {
                throw new RuntimeException(_t('图片上传到对象存储失败'));
            }
            $url = isset($stored['url']) && is_string($stored['url']) && $stored['url'] !== ''
                ? $stored['url']
                : Enhancement_S3Helper::resolveAttachmentUrl($stored);
        } else {
            if (!class_exists('Widget_Upload')) {
                throw new RuntimeException(_t('站点上传组件不可用'));
            }
            $localPayload = $uploadPayload;
            unset($localPayload['tmp_name']);
            $stored = Widget_Upload::uploadHandle($localPayload);
            if (!is_array($stored)) {
                throw new RuntimeException(_t('本地保存图片失败，请检查 usr/uploads 目录权限'));
            }
            if (isset($stored['url']) && is_string($stored['url']) && $stored['url'] !== '') {
                $url = $stored['url'];
            } elseif (isset($stored['path']) && is_string($stored['path']) && $stored['path'] !== '') {
                $url = Enhancement_AttachmentResolverHelper::buildLocalAttachmentUrlByPath($stored['path']);
            }
        }

        $url = trim((string)$url);
        if ($url === '' || !self::isSafeMediaUrl($url, true)) {
            throw new RuntimeException(_t('无法生成有效的图片访问地址'));
        }

        return array(
            'type' => 'PHOTO',
            'url' => $url,
            'width' => (int)$info[0],
            'height' => (int)$info[1],
            'size' => $size,
            'mime' => $mime
        );
    }

    public static function commentCounts(array $mids): array
    {
        $cleanMids = array();
        foreach ($mids as $mid) {
            $mid = intval($mid);
            if ($mid > 0) {
                $cleanMids[$mid] = $mid;
            }
        }
        if (empty($cleanMids)) {
            return array();
        }

        try {
            $db = Typecho_Db::get();
            $query = $db->select('table.moments_comments.mid', array('COUNT(table.comments.coid)' => 'num'))
                ->from('table.comments')
                ->join(
                    'table.moments_comments',
                    'table.moments_comments.comment_id = table.comments.coid AND table.moments_comments.comment_created = table.comments.created'
                )
                ->join(
                    'table.moments',
                    'table.moments.mid = table.moments_comments.mid AND table.moments.created = table.moments_comments.moment_created'
                )
                ->where('table.comments.status = ?', 'approved')
                ->where('table.moments_comments.mid IN ?', array_values($cleanMids))
                ->group('table.moments_comments.mid');

            $rows = $db->fetchAll($query);
            $counts = array();
            if (is_array($rows)) {
                foreach ($rows as $row) {
                    $mid = isset($row['mid']) ? intval($row['mid']) : 0;
                    if ($mid > 0) {
                        $counts[$mid] = isset($row['num']) ? intval($row['num']) : 0;
                    }
                }
            }
            return $counts;
        } catch (Throwable $e) {
            return array();
        }
    }

    private static function publicOnly($query)
    {
        return $query->where(
            '(table.moments.status = ? OR table.moments.status IS NULL OR table.moments.status = ?)',
            'public', ''
        );
    }

    public static function publicSelect(...$fields)
    {
        self::ensureTable();
        return self::publicOnly(Typecho_Db::get()->select(...$fields)->from('table.moments'));
    }

    /** Recent browser likes are a UI hint, never an access check. */
    public static function likedPublicIds(): array
    {
        $ids = array();
        $values = explode('.', (string)Typecho_Cookie::get(self::LIKES_COOKIE, ''));
        foreach (array_slice($values, -self::LIKE_HISTORY) as $value) {
            if (ctype_digit($value) && (int)$value > 0) {
                $ids[] = (int)$value;
            }
        }
        return $ids;
    }

    public static function likePublic($mid): ?int
    {
        if ((!is_int($mid) && !is_string($mid)) || !ctype_digit((string)$mid) || (int)$mid < 1) {
            return null;
        }

        $mid = (int)$mid;
        $db = Typecho_Db::get();
        $count = self::publicSelect('likes')->where('mid = ?', $mid);
        $ids = self::likedPublicIds();
        if (!in_array($mid, $ids, true)) {
            $update = self::publicOnly($db->update('table.moments'))
                ->expression('likes', 'likes + 1')
                ->where('mid = ?', $mid);
            if (!$db->query($update)) {
                return null;
            }
            $ids[] = $mid;
            Typecho_Cookie::set(self::LIKES_COOKIE, implode('.', array_slice($ids, -self::LIKE_HISTORY)), time() + 31536000);
        }

        $row = $db->fetchRow($count);
        return $row ? (int)$row['likes'] : null;
    }

    public static function extractMediaFromContent($content, &$cleanedContent = null)
    {
        if (!is_string($content) || $content === '') {
            $cleanedContent = is_string($content) ? $content : '';
            return array();
        }

        $cleanedContent = $content;
        $media = array();
        $seen = array();

        $addUrl = function ($url) use (&$media, &$seen) {
            $url = trim((string)$url);
            if ($url === '' || isset($seen[$url])) {
                return;
            }
            $seen[$url] = true;

            $path = parse_url($url, PHP_URL_PATH);
            $ext = $path ? strtolower(pathinfo($path, PATHINFO_EXTENSION)) : '';
            $type = in_array($ext, array('mp4', 'webm', 'ogg', 'm4v', 'mov'), true) ? 'VIDEO' : 'PHOTO';

            $media[] = array(
                'type' => $type,
                'url' => $url
            );
        };

        if (preg_match_all('/!\\[[^\\]]*\\]\\(([^)]+)\\)/i', $content, $matches)) {
            foreach ($matches[1] as $raw) {
                $raw = trim($raw);
                if ($raw === '') {
                    continue;
                }
                if ($raw[0] === '<' && substr($raw, -1) === '>') {
                    $raw = substr($raw, 1, -1);
                }
                $parts = preg_split('/\\s+/', $raw);
                $url = trim($parts[0], "\"'");
                $addUrl($url);
            }
            $cleanedContent = preg_replace('/!\\[[^\\]]*\\]\\(([^)]+)\\)/i', '', $cleanedContent);
        }

        if (preg_match_all('/<img[^>]+src=[\'"]?([^\'"\\s>]+)[\'"]?/i', $content, $matches)) {
            foreach ($matches[1] as $url) {
                $addUrl($url);
            }
            $cleanedContent = preg_replace('/<img[^>]*>/i', '', $cleanedContent);
        }

        if (preg_match_all('/<video[^>]+src=[\'"]?([^\'"\\s>]+)[\'"]?/i', $content, $matches)) {
            foreach ($matches[1] as $url) {
                $addUrl($url);
            }
        }

        if (preg_match_all('/<source[^>]+src=[\'"]?([^\'"\\s>]+)[\'"]?/i', $content, $matches)) {
            foreach ($matches[1] as $url) {
                $addUrl($url);
            }
        }

        if (is_string($cleanedContent)) {
            $cleanedContent = str_replace(array("\r\n", "\r"), "\n", $cleanedContent);
            $cleanedContent = preg_replace("/[ \\t]+\\n/", "\n", $cleanedContent);
            $cleanedContent = preg_replace("/\\n{3,}/", "\n\n", $cleanedContent);
            $cleanedContent = trim($cleanedContent);
            if ($cleanedContent === '' && !empty($media)) {
                $cleanedContent = self::imageFallbackText();
            }
        }

        return $media;
    }

    public static function tencentMapKey(): string
    {
        $settings = Enhancement_Plugin::runtimeSettings();
        return isset($settings->tencent_map_key) ? trim((string)$settings->tencent_map_key) : '';
    }

    private static function normalizeCoordinate($coordinate, $limit)
    {
        $coordinate = trim((string)$coordinate);
        if ($coordinate === '' || !is_numeric($coordinate)) {
            return null;
        }

        $value = floatval($coordinate);
        if ($value < -$limit || $value > $limit) {
            return null;
        }

        return rtrim(rtrim(sprintf('%.7F', $value), '0'), '.');
    }

    public static function normalizeLatitude($latitude)
    {
        return self::normalizeCoordinate($latitude, 90);
    }

    public static function normalizeLongitude($longitude)
    {
        return self::normalizeCoordinate($longitude, 180);
    }

    public static function normalizeLocationAddress($address, $maxLength = 255)
    {
        $address = trim((string)$address);
        if ($address === '') {
            return null;
        }

        $maxLength = intval($maxLength);
        if ($maxLength <= 0) {
            $maxLength = 255;
        }

        if (Typecho_Common::strLen($address) > $maxLength) {
            $address = Typecho_Common::subStr($address, 0, $maxLength, '');
        }

        return $address;
    }

    public static function validateLatitude($latitude)
    {
        return trim((string)$latitude) === '' || self::normalizeLatitude($latitude) !== null;
    }

    public static function validateLongitude($longitude)
    {
        return trim((string)$longitude) === '' || self::normalizeLongitude($longitude) !== null;
    }

    private static function normalizeEnum($value, $default, array $allowed)
    {
        foreach (array($value, $default) as $candidate) {
            $candidate = strtolower(trim((string)$candidate));
            if (in_array($candidate, $allowed, true)) {
                return $candidate;
            }
        }

        return $allowed[0];
    }

    public static function normalizeStatus($status, $default = 'public')
    {
        return self::normalizeEnum($status, $default, array('public', 'private'));
    }

    public static function validateStatus($status)
    {
        $status = strtolower(trim((string)$status));
        return in_array($status, array('public', 'private'), true);
    }

    public static function normalizeSource($source, $default = 'web')
    {
        return self::normalizeEnum($source, $default, array('web', 'mobile', 'api', 'qq', 'weixin'));
    }

    public static function detectSourceByUserAgent($userAgent = null)
    {
        if ($userAgent === null) {
            $userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? (string)$_SERVER['HTTP_USER_AGENT'] : '';
        }

        $userAgent = strtolower(trim((string)$userAgent));
        return preg_match('/mobile|android|iphone|ipad|ipod|windows phone|mobi/i', $userAgent) ? 'mobile' : 'web';
    }

    public static function ensureSourceColumn()
    {
        return self::ensureColumns(array(
            array(
                'name' => 'source',
                'Mysql' => "`source` varchar(20) DEFAULT 'web' AFTER `media`",
                'Pgsql' => "\"source\" varchar(20) DEFAULT 'web'",
                'SQLite' => "`source` varchar(20) DEFAULT 'web'"
            )
        ));
    }

    public static function ensureStatusColumn()
    {
        return self::ensureColumns(array(
            array(
                'name' => 'status',
                'Mysql' => "`status` varchar(20) DEFAULT 'public' AFTER `source`",
                'Pgsql' => "\"status\" varchar(20) DEFAULT 'public'",
                'SQLite' => "`status` varchar(20) DEFAULT 'public'"
            )
        ));
    }

    public static function ensureLocationColumns()
    {
        return self::ensureColumns(array(
            array(
                'name' => 'latitude',
                'Mysql' => "`latitude` varchar(20) DEFAULT NULL AFTER `status`",
                'Pgsql' => "\"latitude\" varchar(20) DEFAULT NULL",
                'SQLite' => "`latitude` varchar(20) DEFAULT NULL"
            ),
            array(
                'name' => 'longitude',
                'Mysql' => "`longitude` varchar(20) DEFAULT NULL AFTER `latitude`",
                'Pgsql' => "\"longitude\" varchar(20) DEFAULT NULL",
                'SQLite' => "`longitude` varchar(20) DEFAULT NULL"
            ),
            array(
                'name' => 'location_address',
                'Mysql' => "`location_address` varchar(255) DEFAULT NULL AFTER `longitude`",
                'Pgsql' => "\"location_address\" varchar(255) DEFAULT NULL",
                'SQLite' => "`location_address` varchar(255) DEFAULT NULL"
            )
        ));
    }

    private const SCHEMA_VERSION = 'v3';

    public static function ensureTable()
    {
        static $ensured = false;
        if ($ensured) {
            return;
        }

        $db = Typecho_Db::get();
        if (!class_exists('Enhancement_SettingsHelper') && is_file(__DIR__ . '/SettingsHelper.php')) {
            require_once __DIR__ . '/SettingsHelper.php';
        }
        $schemaOptionName = 'enh:moments_schema';
        if (class_exists('Enhancement_SettingsHelper')
            && Enhancement_SettingsHelper::getInternalOption($db, $schemaOptionName) === self::SCHEMA_VERSION) {
            $ensured = true;
            return;
        }

        $type = explode('_', $db->getAdapterName());
        $type = array_pop($type);
        if ($type === 'Mysqli') {
            $type = 'Mysql';
        }
        $prefix = $db->getPrefix();

        $scripts = @file_get_contents(__DIR__ . '/sql/' . $type . '.sql');
        if (!$scripts) {
            return;
        }
        $scripts = str_replace('typecho_', $prefix, $scripts);
        $charset = ('Mysql' === $type && class_exists('Enhancement_LifecycleHelper'))
            ? Enhancement_LifecycleHelper::resolveMysqlCharset($db)
            : 'utf8';
        $scripts = str_replace('%charset%', $charset, $scripts);
        $scripts = explode(';', $scripts);

        $schemaReady = true;
        foreach ($scripts as $script) {
            $script = trim($script);
            if ($script && stripos($script, $prefix . 'moments') !== false) {
                try {
                    $db->query($script, Typecho_Db::WRITE);
                } catch (Exception $e) {
                    $schemaReady = false;
                }
            }
        }

        $schemaReady = self::ensureSourceColumn() && $schemaReady;
        $schemaReady = self::ensureStatusColumn() && $schemaReady;
        $schemaReady = self::ensureLocationColumns() && $schemaReady;
        $schemaReady = self::ensureColumns(array(
            array(
                'name' => 'likes',
                'Mysql' => "`likes` int(10) UNSIGNED NOT NULL DEFAULT 0",
                'Pgsql' => "\"likes\" integer NOT NULL DEFAULT 0",
                'SQLite' => "`likes` integer NOT NULL DEFAULT 0"
            )
        )) && $schemaReady;

        if (!$schemaReady) {
            return;
        }

        if (!class_exists('Enhancement_SettingsHelper')
            || Enhancement_SettingsHelper::setInternalOption($db, $schemaOptionName, self::SCHEMA_VERSION)) {
            $ensured = true;
        }
    }

    private static function columnExists($db, $type, $table, $column, &$sqliteColumns = null)
    {
        if ('Mysql' === $type) {
            $row = $db->fetchRow('SHOW COLUMNS FROM `' . $table . '` LIKE \'' . $column . '\'');
            return is_array($row) && !empty($row);
        }

        if ('Pgsql' === $type) {
            $row = $db->fetchRow(
                $db->select('column_name')
                    ->from('information_schema.columns')
                    ->where('table_name = ?', $table)
                    ->where('column_name = ?', $column)
                    ->limit(1)
            );
            return is_array($row) && !empty($row);
        }

        if ('SQLite' === $type) {
            if (!is_array($sqliteColumns)) {
                $sqliteColumns = array();
                $rows = $db->fetchAll('PRAGMA table_info(`' . $table . '`)');
                if (is_array($rows)) {
                    foreach ($rows as $row) {
                        $name = isset($row['name']) ? strtolower((string)$row['name']) : '';
                        if ($name !== '') {
                            $sqliteColumns[$name] = true;
                        }
                    }
                }
            }

            return isset($sqliteColumns[strtolower((string)$column)]);
        }

        return false;
    }

    private static function ensureColumns(array $definitions): bool
    {
        $db = Typecho_Db::get();
        $type = explode('_', $db->getAdapterName());
        $type = array_pop($type);
        if ($type === 'Mysqli') {
            $type = 'Mysql';
        }
        $table = $db->getPrefix() . 'moments';
        $quotedTable = ('Pgsql' === $type) ? '"' . $table . '"' : '`' . $table . '`';

        try {
            $sqliteColumns = null;

            foreach ($definitions as $definition) {
                $column = isset($definition['name']) ? trim((string)$definition['name']) : '';
                if ($column === '' || self::columnExists($db, $type, $table, $column, $sqliteColumns)) {
                    continue;
                }

                $columnSql = isset($definition[$type]) ? trim((string)$definition[$type]) : '';
                if ($columnSql === '') {
                    return false;
                }

                $db->query('ALTER TABLE ' . $quotedTable . ' ADD COLUMN ' . $columnSql, Typecho_Db::WRITE);

                if ('SQLite' === $type && is_array($sqliteColumns)) {
                    $sqliteColumns[strtolower($column)] = true;
                }
            }
        } catch (Exception $e) {
            // Leave the schema version unchanged so a later request can retry.
            return false;
        }
        return true;
    }
}
