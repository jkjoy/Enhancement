<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

class Enhancement_Memos_Action extends Typecho_Widget implements Widget_Interface_Do
{
    private $db;
    private $options;
    private $prefix;

    private function configuredToken(): string
    {
        $settings = Enhancement_Plugin::runtimeSettings();
        return isset($settings->moments_token) ? trim((string)$settings->moments_token) : '';
    }

    private function validateToken($incomingToken): bool
    {
        $token = $this->configuredToken();
        $incomingToken = trim((string)$incomingToken);
        if ($token === '' || $incomingToken === '') {
            return false;
        }

        return hash_equals($token, $incomingToken);
    }

    private function fail($status, $message)
    {
        if (class_exists('Enhancement_SettingsHelper')) {
            $status = Enhancement_SettingsHelper::httpStatusCode($status);
        }
        $this->sendPrivacyHeaders();
        $this->response->setStatus($status)->throwJson(array('success' => false, 'message' => $message));
    }

    private function sendPrivacyHeaders()
    {
        $this->response->setHeader('Vary', 'Authorization');
        $this->response->setHeader('Cache-Control', 'private, no-store');
    }

    private function clientIp(): string
    {
        if (class_exists('Enhancement_CommentGuardHelper')) {
            try {
                return Enhancement_CommentGuardHelper::clientIp($this->request, Enhancement_Plugin::runtimeSettings());
            } catch (Throwable $e) {
            }
        }
        return trim((string)$this->request->getServer('REMOTE_ADDR', 'unknown'));
    }

    private function updateAuthFailures($recordNewFailure, $window = 60, $limit = 20): bool
    {
        $path = rtrim(sys_get_temp_dir(), '/\\') . '/enhancement-memos-auth-' . hash('sha256', __DIR__) . '.json';
        if (is_link($path)) {
            return false;
        }
        $handle = @fopen($path, 'c+');
        if (!$handle) {
            return true;
        }
        try {
            @chmod($path, 0600);
            if (!@flock($handle, LOCK_EX) || !rewind($handle)) {
                return true;
            }
            $raw = stream_get_contents($handle, 524289);
            $records = ($raw === '' || $raw === false) ? array() : json_decode((string)$raw, true);
            if (!is_array($records)) {
                $records = array();
            }
            $now = time();
            foreach ($records as $key => $stamps) {
                if (!is_array($stamps)) {
                    unset($records[$key]);
                    continue;
                }
                $records[$key] = array_values(array_filter($stamps, static function ($ts) use ($now, $window) {
                    return is_numeric($ts) && (int)$ts > $now - $window && (int)$ts <= $now;
                }));
                if (!$records[$key]) {
                    unset($records[$key]);
                }
            }
            $ipKey = hash('sha256', $this->clientIp());
            $current = isset($records[$ipKey]) ? $records[$ipKey] : array();
            $blocked = count($current) >= $limit;
            if ($recordNewFailure && count($records) < 2048) {
                $records[$ipKey][] = $now;
            }
            $encoded = json_encode($records);
            if (is_string($encoded) && strlen($encoded) <= 524288 && rewind($handle) && ftruncate($handle, 0)) {
                fwrite($handle, $encoded);
                fflush($handle);
            }
            return !$blocked;
        } finally {
            @flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function encodeTags($value)
    {
        if (is_array($value)) {
            $cleaned = array();
            foreach ($value as $item) {
                if (!is_scalar($item)) {
                    continue;
                }
                $item = trim((string)$item);
                if ($item !== '') {
                    $cleaned[] = $item;
                }
            }
            return empty($cleaned) ? null : json_encode($cleaned, JSON_UNESCAPED_UNICODE);
        }
        if (!is_scalar($value) && $value !== null) {
            return null;
        }
        $value = $value === null ? '' : trim((string)$value);
        if ($value === '') {
            return null;
        }
        $decoded = json_decode($value, true);
        if (is_array($decoded)) {
            return $this->encodeTags($decoded);
        }
        return $value;
    }

    private function sanitizeMedia($value, &$valid)
    {
        $valid = true;
        if ($value === null || $value === array()) {
            return null;
        }
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return null;
            }
            $value = json_decode($trimmed, true);
        }
        if (!is_array($value)) {
            $valid = false;
            return null;
        }

        $sanitized = array();
        foreach (array_slice($value, 0, 20) as $entry) {
            if (is_string($entry)) {
                $url = trim($entry);
                if (!Enhancement_Plugin::validateHttpUrl($url)) {
                    $valid = false;
                    return null;
                }
                $sanitized[] = array('type' => 'image', 'url' => $url);
                continue;
            }
            if (!is_array($entry)) {
                $valid = false;
                return null;
            }
            $url = isset($entry['url']) && is_scalar($entry['url']) ? trim((string)$entry['url']) : '';
            if ($url === '' || !Enhancement_Plugin::validateHttpUrl($url)) {
                $valid = false;
                return null;
            }
            $item = array('url' => $url);
            if (isset($entry['type']) && is_scalar($entry['type'])) {
                $type = trim((string)$entry['type']);
                if (preg_match('/^[a-zA-Z0-9_\/-]{1,32}$/', $type)) {
                    $item['type'] = $type;
                }
            }
            foreach (array('name', 'title', 'alt', 'mime') as $textKey) {
                if (isset($entry[$textKey]) && is_scalar($entry[$textKey])) {
                    $item[$textKey] = substr(trim((string)$entry[$textKey]), 0, 255);
                }
            }
            foreach (array('width', 'height', 'size') as $intKey) {
                if (isset($entry[$intKey]) && is_numeric($entry[$intKey]) && (int)$entry[$intKey] >= 0) {
                    $item[$intKey] = (int)$entry[$intKey];
                }
            }
            $sanitized[] = $item;
        }

        return empty($sanitized) ? null : json_encode($sanitized, JSON_UNESCAPED_UNICODE);
    }

    private function getBearerToken(): ?string
    {
        $headers = array(
            $this->request->getHeader('Authorization'),
            $this->request->getServer('REDIRECT_HTTP_AUTHORIZATION'),
            $this->request->getServer('HTTP_AUTHORIZATION'),
            $this->request->getServer('AUTHORIZATION')
        );

        foreach ($headers as $header) {
            if (!empty($header) && preg_match('/^Bearer\\s+(.+)$/i', $header, $matches)) {
                return trim($matches[1]);
            }
        }

        return null;
    }

    public function action()
    {
        $this->db = Typecho_Db::get();
        $this->prefix = $this->db->getPrefix();
        $this->options = Typecho_Widget::widget('Widget_Options');

        if ($this->request->isPost()) {
            $this->createMoment();
        } else {
            $this->listing();
        }
    }

    private function listing()
    {
        $incomingToken = $this->getBearerToken();
        if ($incomingToken !== null) {
            if (!$this->updateAuthFailures(false)) {
                $this->fail(429, _t('尝试次数过多，请稍后再试'));
                return;
            }
            if (!$this->validateToken($incomingToken)) {
                $this->updateAuthFailures(true);
                $this->fail(403, _t('Token 无效'));
                return;
            }
            $showAll = true;
        } else {
            $showAll = false;
        }

        Enhancement_Plugin::ensureMomentsTable();

        $limit = intval($this->request->get('limit', 20));
        $limit = $limit <= 0 ? 20 : min(100, $limit);
        $page = max(1, intval($this->request->get('page', 1)));
        $offset = ($page - 1) * $limit;

        $statusFilter = strtolower(trim((string)$this->request->get('status', '')));
        if (!in_array($statusFilter, array('public', 'private'), true)) {
            $statusFilter = '';
        }
        $sourceFilter = strtolower(trim((string)$this->request->get('source', '')));
        if (!in_array($sourceFilter, array('web', 'mobile', 'api', 'qq', 'weixin'), true)) {
            $sourceFilter = '';
        }
        $tagFilter = trim((string)$this->request->get('tag', ''));
        $keywordFilter = trim((string)$this->request->get('q', $this->request->get('keywords', '')));

        $sql = $this->db->select()->from($this->prefix . 'moments')
            ->order($this->prefix . 'moments.mid', Typecho_Db::SORT_DESC);
        if (!$showAll) {
            $sql->where('(status = ? OR status IS NULL OR status = ?)', 'public', '');
        } elseif ($statusFilter === 'private') {
            $sql->where('status = ?', 'private');
        } elseif ($statusFilter === 'public') {
            $sql->where('(status = ? OR status IS NULL OR status = ?)', 'public', '');
        }
        if ($sourceFilter !== '') {
            $sql->where('source = ?', $sourceFilter);
        }
        if ($keywordFilter !== '') {
            $like = '%' . $keywordFilter . '%';
            $sql->where('(content LIKE ? OR tags LIKE ? OR location_address LIKE ?)', $like, $like, $like);
        }
        if ($tagFilter === '') {
            $sql->limit($limit)->offset($offset);
        }

        try {
            $rows = $this->db->fetchAll($sql);
        } catch (Exception $e) {
            if (!$showAll) {
                try {
                    $fallbackSql = $this->db->select()->from($this->prefix . 'moments')
                        ->order($this->prefix . 'moments.mid', Typecho_Db::SORT_DESC)
                        ->limit($limit)
                        ->offset($offset);
                    $rows = $this->db->fetchAll($fallbackSql);
                } catch (Exception $e2) {
                    $this->sendPrivacyHeaders();
                    $this->response->throwJson(array());
                    return;
                }
            } else {
                $this->sendPrivacyHeaders();
                $this->response->throwJson(array());
                return;
            }
        }

        $tagFilterLower = $tagFilter !== ''
            ? (function_exists('mb_strtolower') ? mb_strtolower($tagFilter, 'UTF-8') : strtolower($tagFilter))
            : '';

        $items = array();
        $matchedIndex = 0;
        foreach ($rows as $row) {
            $momentStatus = Enhancement_Plugin::normalizeMomentStatus(isset($row['status']) ? $row['status'] : '', 'public');
            if (!$showAll && $momentStatus !== 'public') {
                continue;
            }

            $tags = Enhancement_MomentsHelper::parseTags(isset($row['tags']) ? $row['tags'] : '');
            if ($tagFilterLower !== '') {
                $hasTag = false;
                foreach ($tags as $tagItem) {
                    $tagLower = function_exists('mb_strtolower') ? mb_strtolower($tagItem, 'UTF-8') : strtolower($tagItem);
                    if ($tagLower === $tagFilterLower) {
                        $hasTag = true;
                        break;
                    }
                }
                if (!$hasTag) {
                    continue;
                }
                $matchedIndex++;
                if ($matchedIndex <= $offset) {
                    continue;
                }
                if (count($items) >= $limit) {
                    break;
                }
            }

            $mediaRaw = isset($row['media']) ? trim($row['media']) : '';
            $media = array();
            if ($mediaRaw !== '') {
                $decodedMedia = json_decode($mediaRaw, true);
                if (is_array($decodedMedia)) {
                    $media = $decodedMedia;
                }
            }

            $created = isset($row['created']) ? $row['created'] : 0;
            if (is_numeric($created)) {
                $timestamp = intval($created);
            } else {
                $parsed = strtotime((string)$created);
                $timestamp = $parsed ? $parsed : 0;
            }
            $timeString = $timestamp > 0 ? (new Typecho_Date($timestamp))->format('Y-m-d H:i') : '';

            $latitude = Enhancement_Plugin::normalizeMomentLatitude(isset($row['latitude']) ? $row['latitude'] : '');
            $longitude = Enhancement_Plugin::normalizeMomentLongitude(isset($row['longitude']) ? $row['longitude'] : '');
            if ($latitude === null || $longitude === null) {
                $latitude = null;
                $longitude = null;
            }

            $items[] = array(
                'id' => (string)$row['mid'],
                'content' => (string)$row['content'],
                'time' => $timeString,
                'tags' => $tags,
                'media' => $media,
                'status' => $momentStatus,
                'source' => Enhancement_Plugin::normalizeMomentSource(isset($row['source']) ? $row['source'] : '', 'web'),
                'latitude' => $latitude,
                'longitude' => $longitude,
                'location_address' => isset($row['location_address']) ? trim((string)$row['location_address']) : '',
                'likes' => isset($row['likes']) && is_numeric($row['likes']) ? max(0, intval($row['likes'])) : 0
            );
        }

        $this->sendPrivacyHeaders();
        $this->response->throwJson($items);
    }

    private function createMoment()
    {
        if (!$this->updateAuthFailures(false)) {
            $this->fail(429, _t('尝试次数过多，请稍后再试'));
            return;
        }

        $token = $this->configuredToken();

        if ($token === '') {
            $this->fail(403, _t('未设置 API Token'));
            return;
        }

        $incomingToken = $this->getBearerToken();

        if (empty($incomingToken)) {
            $this->fail(403, _t('缺少 Authorization Token'));
            return;
        }

        if (!$this->validateToken($incomingToken)) {
            $this->updateAuthFailures(true);
            $this->fail(403, _t('Token 无效'));
            return;
        }

        Enhancement_Plugin::ensureMomentsTable();

        $payload = $this->request->get('@json');
        if (is_array($payload)) {
            $content = $payload['content'] ?? '';
            $tagsValue = $payload['tags'] ?? null;
            $mediaValue = $payload['media'] ?? null;
            $createdValue = $payload['created'] ?? null;
            $sourceValue = $payload['source'] ?? null;
            $statusValue = $payload['status'] ?? null;
            $latitudeValue = isset($payload['latitude']) ? $payload['latitude'] : (isset($payload['lat']) ? $payload['lat'] : null);
            $longitudeValue = isset($payload['longitude']) ? $payload['longitude'] : (isset($payload['lng']) ? $payload['lng'] : null);
            $locationAddressValue = isset($payload['location_address']) ? $payload['location_address'] : (isset($payload['address']) ? $payload['address'] : null);
        } else {
            $content = $this->request->get('content');
            $tagsValue = $this->request->get('tags');
            $mediaValue = $this->request->get('media');
            $createdValue = $this->request->get('created');
            $sourceValue = $this->request->get('source');
            $statusValue = $this->request->get('status');
            $latitudeValue = $this->request->get('latitude', $this->request->get('lat'));
            $longitudeValue = $this->request->get('longitude', $this->request->get('lng'));
            $locationAddressValue = $this->request->get('location_address', $this->request->get('address'));
        }

        if (!is_scalar($content) && $content !== null) {
            $this->fail(400, _t('内容格式无效'));
            return;
        }

        $content = trim((string)$content);
        $mediaValid = true;
        $media = $this->sanitizeMedia($mediaValue, $mediaValid);
        if (!$mediaValid) {
            $this->fail(400, _t('媒体参数格式无效'));
            return;
        }
        if ($content === '' && $media === null) {
            $this->fail(400, _t('内容不能为空'));
            return;
        }
        if ($media === null) {
            $cleanedContent = $content;
            $mediaItems = Enhancement_Plugin::extractMediaFromContent($content, $cleanedContent);
            if (!empty($mediaItems)) {
                $media = json_encode($mediaItems, JSON_UNESCAPED_UNICODE);
                $content = $cleanedContent;
            }
        } elseif ($content === '') {
            $content = Enhancement_MomentsHelper::imageFallbackText();
        }

        $tags = $this->encodeTags($tagsValue);
        if ($tags === null) {
            $extractedTags = Enhancement_MomentsHelper::extractHashtagsFromContent($content);
            if (!empty($extractedTags)) {
                $tags = json_encode($extractedTags, JSON_UNESCAPED_UNICODE);
            }
        }

        $parsedCreated = Enhancement_MomentsHelper::parseTimestamp($createdValue, (int)$this->options->timezone);
        $created = $parsedCreated !== null ? $parsedCreated : $this->options->time;

        $source = Enhancement_Plugin::normalizeMomentSource($sourceValue, 'api');
        $status = Enhancement_Plugin::normalizeMomentStatus($statusValue, 'public');
        $latitude = Enhancement_Plugin::normalizeMomentLatitude($latitudeValue);
        $longitude = Enhancement_Plugin::normalizeMomentLongitude($longitudeValue);
        if ($latitude === null || $longitude === null) {
            $latitude = null;
            $longitude = null;
        }
        $locationAddress = Enhancement_Plugin::normalizeMomentLocationAddress($locationAddressValue);

        $moment = array(
            'content' => $content,
            'tags' => $tags,
            'media' => $media,
            'source' => $source,
            'status' => $status,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'location_address' => $locationAddress,
            'created' => $created
        );

        try {
            $mid = $this->db->query($this->db->insert($this->prefix . 'moments')->rows($moment));
        } catch (Exception $e) {
            $this->fail(500, _t('数据库写入失败'));
            return;
        }

        $this->sendPrivacyHeaders();
        $this->response->throwJson(array(
            'success' => true,
            'id' => (string)$mid
        ));
    }
}
