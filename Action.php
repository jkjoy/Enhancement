<?php

require_once __DIR__ . '/PublicApiHelper.php';

class Enhancement_Action extends Typecho_Widget implements Widget_Interface_Do
{
    use Enhancement_PublicApiHelper;
    private $db;
    private $options;
    private $prefix;
    private static $metingCache = array();
    private $metingOutputBaseLevel = 0;
    private $metingDisplayErrorsBackup = null;
    private $metingErrorReportingBackup = null;

    private function normalizePluginSettings(array $settings)
    {
        $normalized = array();

        foreach ($settings as $key => $value) {
            $key = trim((string)$key);
            if ($key === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $key)) {
                continue;
            }

            if (is_bool($value)) {
                $value = $value ? '1' : '0';
            } elseif (is_null($value)) {
                $value = '';
            } elseif (is_scalar($value)) {
                $value = (string)$value;
            } elseif (is_array($value)) {
                $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $value = ($encoded === false) ? '' : $encoded;
            } else {
                continue;
            }

            $normalized[$key] = $value;
        }

        if (array_key_exists('SMTPHost', $normalized)) {
            $normalized['STMPHost'] = $normalized['SMTPHost'];
        } elseif (array_key_exists('STMPHost', $normalized)) {
            $normalized['SMTPHost'] = $normalized['STMPHost'];
        }

        return $normalized;
    }

    private function collectPluginSettings()
    {
        $settings = array();

        try {
            $row = $this->db->fetchRow(
                $this->db->select('value')
                    ->from('table.options')
                    ->where('name = ?', 'plugin:Enhancement')
                    ->where('user = ?', 0)
                    ->limit(1)
            );

            if (is_array($row) && isset($row['value'])) {
                $decoded = Enhancement_SettingsHelper::decodePluginConfigValue((string)$row['value']);
                if (is_array($decoded)) {
                    $settings = $decoded;
                }
            }
        } catch (Exception $e) {
            // ignore db fallback errors
        }

        if (empty($settings)) {
            if (class_exists('Enhancement_Plugin') && method_exists('Enhancement_Plugin', 'runtimeSettings')) {
                $plugin = Enhancement_Plugin::runtimeSettings();
                if (is_object($plugin) && method_exists($plugin, 'toArray')) {
                    $settings = $plugin->toArray();
                }
            }
        }

        return $this->normalizePluginSettings($settings);
    }

    private function parseBackupSettingsPayload($rawPayload, &$errorMessage = '')
    {
        $errorMessage = '';
        $rawPayload = trim((string)$rawPayload);
        if ($rawPayload === '') {
            $errorMessage = _t('备份内容为空');
            return null;
        }

        $decoded = json_decode($rawPayload, true);
        if (!is_array($decoded)) {
            $errorMessage = _t('备份文件不是有效的 JSON');
            return null;
        }

        if (isset($decoded['plugin'])) {
            $pluginName = trim((string)$decoded['plugin']);
            if ($pluginName !== '' && strcasecmp($pluginName, 'Enhancement') !== 0) {
                $errorMessage = _t('该备份文件不是 Enhancement 插件配置');
                return null;
            }
        }

        $settings = $decoded;
        if (isset($decoded['settings'])) {
            if (!is_array($decoded['settings'])) {
                $errorMessage = _t('备份文件 settings 字段格式错误');
                return null;
            }
            $settings = $decoded['settings'];
        }

        $settings = $this->normalizePluginSettings($settings);
        if (empty($settings)) {
            $errorMessage = _t('备份文件中没有可恢复的配置项');
            return null;
        }

        return $settings;
    }

    private function savePluginSettings(array $settings)
    {
        $settings = $this->normalizePluginSettings($settings);
        if (empty($settings)) {
            throw new Typecho_Widget_Exception(_t('没有可保存的配置项'));
        }

        Enhancement_ConfigStorageHelper::replaceSettings($settings);
    }

    private function getSettingsBackupSnapshotRows($withValue = false)
    {
        $rows = array();
        $fields = $withValue ? array('name', 'value') : array('name');

        foreach (Enhancement_SettingsHelper::settingsBackupNamePrefixes() as $prefix) {
            $currentRows = $this->db->fetchAll(
                $this->db->select(...$fields)
                    ->from('table.options')
                    ->where('name LIKE ?', $prefix . '%')
                    ->where('user = ?', 0)
                    ->order('name', Typecho_Db::SORT_DESC)
            );

            if (is_array($currentRows)) {
                $rows = array_merge($rows, $currentRows);
            }
        }

        usort($rows, array('Enhancement_SettingsHelper', 'compareSettingsBackupRows'));
        return $rows;
    }

    private function createSettingsBackupSnapshot(array $settings)
    {
        $settings = $this->normalizePluginSettings($settings);
        if (empty($settings)) {
            throw new Typecho_Widget_Exception(_t('没有可备份的配置项'));
        }

        $payload = array(
            'plugin' => 'Enhancement',
            'exported_at' => date('c'),
            'settings' => $settings
        );

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new Typecho_Widget_Exception(_t('插件设置备份失败：JSON 编码异常'));
        }

        $snapshotName = Enhancement_SettingsHelper::BACKUP_NAME_PREFIX . date('YmdHis') . '-' . Typecho_Common::randString(6);
        $this->db->query(
            $this->db->insert('table.options')->rows(array(
                'name' => $snapshotName,
                'value' => $json,
                'user' => 0
            ))
        );

        $this->pruneSettingsBackupSnapshots();
        return $snapshotName;
    }

    private function pruneSettingsBackupSnapshots()
    {
        foreach (array_slice($this->getSettingsBackupSnapshotRows(false), 20) as $row) {
            $name = isset($row['name']) ? trim((string)$row['name']) : '';
            if ($name === '') {
                continue;
            }

            $this->db->query(
                $this->db->delete('table.options')
                    ->where('name = ?', $name)
                    ->where('user = ?', 0)
            );
        }
    }

    private function getLatestSettingsBackupSnapshot()
    {
        $rows = $this->getSettingsBackupSnapshotRows(true);
        return isset($rows[0]) ? $rows[0] : null;
    }

    private function countSettingsBackupSnapshots()
    {
        return count($this->getSettingsBackupSnapshotRows(false));
    }

    private function isValidSettingsBackupName($name)
    {
        return Enhancement_SettingsHelper::extractSettingsBackupTimestamp($name) !== '';
    }

    private function getSettingsBackupSnapshotByName($name)
    {
        $name = trim((string)$name);
        if (!$this->isValidSettingsBackupName($name)) {
            return null;
        }

        return $this->db->fetchRow(
            $this->db->select('name', 'value')
                ->from('table.options')
                ->where('name = ?', $name)
                ->where('user = ?', 0)
                ->limit(1)
        );
    }

    private function actionResponse($success, $message, $statusCode = 200, array $extra = array(), $json = null)
    {
        $statusCode = $this->resolveHttpStatusCode($statusCode);
        if ($statusCode > 0) {
            $this->response->setStatus($statusCode);
        }

        if ($json === null ? $this->request->isAjax() : $json) {
            $this->response->throwJson(array_merge(array(
                'success' => (bool)$success,
                'message' => (string)$message
            ), $extra));
            return;
        }

        $this->widget('Widget_Notice')->set(
            (string)$message,
            null,
            $success ? 'success' : 'error'
        );
        $this->response->goBack();
    }

    private function shouldUseJsonUploadResponse()
    {
        if ($this->request->isAjax()) {
            return true;
        }

        $accept = strtolower((string)$this->request->getHeader('Accept', ''));
        if (strpos($accept, 'application/json') !== false) {
            return true;
        }

        $contentType = strtolower((string)$this->request->getHeader('Content-Type', ''));
        if (strpos($contentType, 'application/json') !== false) {
            return true;
        }

        return $this->request->is('do=upload-package') && isset($_FILES['pluginzip']);
    }

    private function uploadResponse($success, $message, $statusCode = 200)
    {
        $this->actionResponse($success, $message, $statusCode, array(), $this->shouldUseJsonUploadResponse());
    }

    private function removeDirectoryRecursively($path)
    {
        // Never traverse a link, including a link passed as the root of a cleanup.
        if (is_link($path)) {
            return @unlink($path);
        }
        if (!is_dir($path)) {
            return false;
        }

        $items = @scandir($path);
        if (!is_array($items)) {
            return false;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $current = $path . DIRECTORY_SEPARATOR . $item;
            if (is_dir($current) && !is_link($current)) {
                if (!$this->removeDirectoryRecursively($current)) {
                    return false;
                }
            } else {
                if (!@unlink($current)) {
                    return false;
                }
            }
        }

        return @rmdir($path);
    }

    private function isZipFile($file)
    {
        $fp = @fopen($file, 'rb');
        if (!$fp) {
            return false;
        }

        $bin = fread($fp, 4);
        fclose($fp);

        return strtolower(bin2hex($bin)) === '504b0304';
    }

    private function parseUploadPluginInfo($content)
    {
        $info = array('name' => '', 'title' => '', 'version' => '', 'author' => '');

        $tokens = token_get_all($content);
        $isDoc = false;
        $isClass = false;
        $inNamespace = false;
        $namespaceName = '';

        foreach ($tokens as $token) {
            if (!$isDoc && is_array($token) && $token[0] == T_DOC_COMMENT) {
                $lines = preg_split('/\r\n|\r|\n/', $token[1]);
                foreach ($lines as $line) {
                    $line = trim($line, " \t/*");
                    if (preg_match('/@package\s+(.+)/', $line, $matches)) {
                        $info['title'] = trim($matches[1]);
                    } else if (preg_match('/@version\s+(.+)/', $line, $matches)) {
                        $info['version'] = trim($matches[1]);
                    } else if (preg_match('/@author\s+(.+)/', $line, $matches)) {
                        $info['author'] = trim($matches[1]);
                    }
                }
                $isDoc = true;
            }

            if (is_array($token) && $token[0] == T_NAMESPACE) {
                $inNamespace = true;
                $namespaceName = '';
                continue;
            }
            if ($inNamespace) {
                if (is_string($token) && ($token === ';' || $token === '{')) {
                    $inNamespace = false;
                } elseif (is_array($token) && in_array($token[0], array(T_STRING, T_NS_SEPARATOR, defined('T_NAME_QUALIFIED') ? T_NAME_QUALIFIED : T_STRING), true)) {
                    $namespaceName .= $token[1];
                }
                continue;
            }

            if (!$isClass && is_array($token) && $token[0] == T_CLASS) {
                $isClass = true;
                continue;
            }

            if ($isClass && is_array($token) && $token[0] == T_STRING) {
                $className = $token[1];
                if (strcasecmp($className, 'Plugin') === 0 && preg_match('/^\\\\?TypechoPlugin\\\\([a-zA-Z0-9_]+)/i', $namespaceName, $nsMatches)) {
                    $info['name'] = $nsMatches[1];
                } else {
                    $parts = explode('_', $className);
                    $info['name'] = $parts[0];
                }
                break;
            }
        }

        return $info;
    }

    private function isSafePackageDirName($name)
    {
        $name = trim((string)$name);
        return $name !== ''
            && strpos($name, '..') === false
            && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/', $name) === 1;
    }

    private function findPackageEntryIndex(ZipArchive $zip, $targetFileName)
    {
        $bestIndex = false;
        $bestDepth = PHP_INT_MAX;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = ltrim(str_replace('\\', '/', (string)$zip->getNameIndex($i)), '/');
            if ($entry === '' || substr($entry, -1) === '/') {
                continue;
            }
            $parts = array_values(array_filter(explode('/', $entry), 'strlen'));
            if (empty($parts) || strcasecmp($parts[0], '__MACOSX') === 0) {
                continue;
            }
            $base = $parts[count($parts) - 1];
            if (strcasecmp($base, (string)$targetFileName) !== 0) {
                continue;
            }
            $depth = count($parts);
            if ($depth < $bestDepth) {
                $bestDepth = $depth;
                $bestIndex = $i;
                if ($bestDepth === 1) {
                    break;
                }
            }
        }

        return $bestIndex;
    }

    private function formatUploadErrorMessage($errorCode)
    {
        switch (intval($errorCode)) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return _t(
                    '上传文件超过服务器限制（upload_max_filesize=%s，post_max_size=%s）',
                    (string)ini_get('upload_max_filesize'),
                    (string)ini_get('post_max_size')
                );
            case UPLOAD_ERR_PARTIAL:
                return _t('文件仅部分上传，请重试');
            case UPLOAD_ERR_NO_FILE:
                return _t('请选择要上传的 ZIP 文件');
            case UPLOAD_ERR_NO_TMP_DIR:
            case UPLOAD_ERR_CANT_WRITE:
            case UPLOAD_ERR_EXTENSION:
                return _t('服务器临时目录不可写或被扩展拦截，请检查 PHP 上传配置');
            default:
                return _t('文件上传失败（错误码 %d）', intval($errorCode));
        }
    }

    private function isThemeIndexFile($content)
    {
        $tokens = token_get_all($content);
        foreach ($tokens as $token) {
            if (is_array($token) && $token[0] == T_DOC_COMMENT) {
                return (strpos($token[1], '@package') !== false);
            }
        }
        return false;
    }

    private function quotedOrderColumn(): string
    {
        $type = explode('_', (string)$this->db->getAdapterName());
        return strcasecmp((string)array_pop($type), 'Pgsql') === 0 ? '"order"' : '`order`';
    }

    private function requirePostRequest(): bool
    {
        if ($this->request->isPost()) {
            return true;
        }
        $this->response->setHeader('Allow', 'POST');
        $this->actionResponse(false, _t('请使用 POST 请求执行该操作'), 405);
        return false;
    }

    private function isActivePluginPackageName(string $name): bool
    {
        $plugins = $this->options->plugins;
        $activated = is_array($plugins) && isset($plugins['activated']) && is_array($plugins['activated'])
            ? $plugins['activated']
            : array();
        foreach (array_merge(array('Enhancement'), array_keys($activated)) as $activeName) {
            if (strcasecmp($name, (string)$activeName) === 0) {
                return true;
            }
        }
        return false;
    }

    private function installedPackagePath($baseDir, $name)
    {
        $rootDir = defined('__TYPECHO_ROOT_DIR__') ? __TYPECHO_ROOT_DIR__ : dirname(dirname(dirname(__FILE__)));
        return rtrim($rootDir . $baseDir, '/\\') . DIRECTORY_SEPARATOR . $name;
    }

    private function deleteInstalledPackage($name, $typeLabel, $baseDir, $allowSingleFile = false)
    {
        $name = is_string($name) ? trim($name) : '';
        if ($name === '' || !preg_match('/^[a-zA-Z0-9_-]+$/', $name)) {
            $this->uploadResponse(false, _t('%s名称不合法', $typeLabel), 400);
            return;
        }

        if ($allowSingleFile) {
            if ($this->isActivePluginPackageName($name)) {
                $this->uploadResponse(false, _t('不能删除已启用的插件或 Enhancement 自身，请先停用其他插件后再删除'), 400);
                return;
            }
        } elseif (strcasecmp($name, (string)$this->options->theme) === 0) {
            $this->uploadResponse(false, _t('不能删除当前使用的主题，请先切换到其他主题'), 400);
            return;
        }

        $path = $this->installedPackagePath($baseDir, $name);
        if (is_link($path)) {
            $this->uploadResponse(false, _t('不能在线删除符号链接部署的%s，请手动移除链接', $typeLabel), 400);
            return;
        }
        if (!is_dir($path)) {
            if ($allowSingleFile) {
                $file = $path . '.php';
                if (is_file($file) && @unlink($file)) {
                    $this->uploadResponse(true, _t('%s已删除：%s', $typeLabel, $name), 200);
                    return;
                }
            }

            $this->uploadResponse(false, _t('%s不存在：%s', $typeLabel, $name), 404);
            return;
        }

        if ($this->removeDirectoryRecursively($path)) {
            $this->uploadResponse(true, _t('%s已删除：%s', $typeLabel, $name), 200);
            return;
        }

        $this->uploadResponse(false, _t('%s删除失败：%s', $typeLabel, $name), 500);
    }

    public function uploadPackage()
    {
        $this->widget('Widget_User')->pass('administrator');

        if (!class_exists('ZipArchive')) {
            $this->uploadResponse(false, _t('当前环境不支持 ZipArchive，无法上传安装'), 500);
            return;
        }

        if (!isset($_FILES['pluginzip'])) {
            $contentLength = isset($_SERVER['CONTENT_LENGTH']) ? intval($_SERVER['CONTENT_LENGTH']) : 0;
            $message = $contentLength > 0
                ? _t('未接收到上传文件，可能超过服务器 post_max_size 限制（当前 %s）', (string)ini_get('post_max_size'))
                : _t('未接收到上传文件，请选择 ZIP 压缩包');
            $this->uploadResponse(false, $message, 400);
            return;
        }
        if (intval($_FILES['pluginzip']['error']) !== UPLOAD_ERR_OK) {
            $this->uploadResponse(false, $this->formatUploadErrorMessage($_FILES['pluginzip']['error']), 400);
            return;
        }

        $file = $_FILES['pluginzip'];
        $tmp = isset($file['tmp_name']) ? (string)$file['tmp_name'] : '';
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            $this->uploadResponse(false, _t('无效的上传文件'), 400);
            return;
        }

        if (!$this->isZipFile($tmp)) {
            $this->uploadResponse(false, _t('上传文件不是有效ZIP压缩包'), 400);
            return;
        }

        $zip = new ZipArchive();
        if ($zip->open($tmp) !== true) {
            $this->uploadResponse(false, _t('无法打开ZIP文件，可能已损坏'), 400);
            return;
        }

        $pluginDir = defined('__TYPECHO_PLUGIN_DIR__') ? __TYPECHO_PLUGIN_DIR__ : '/usr/plugins';
        $themeDir = defined('__TYPECHO_THEME_DIR__') ? __TYPECHO_THEME_DIR__ : '/usr/themes';
        $rootDir = defined('__TYPECHO_ROOT_DIR__') ? __TYPECHO_ROOT_DIR__ : dirname(dirname(dirname(__FILE__)));
        $pluginRoot = rtrim($rootDir . $pluginDir, '/\\');
        $themeRoot = rtrim($rootDir . $themeDir, '/\\');

        $isThemePackage = false;
        $pathError = '';
        if (!$this->validateZipArchivePaths($zip, $pathError)) {
            $zip->close();
            $this->uploadResponse(false, $pathError, 400);
            return;
        }

        $pluginIndex = $this->findPackageEntryIndex($zip, 'Plugin.php');
        if ($pluginIndex !== false) {
            $typeLabel = _t('插件');
            $fileName = ltrim(str_replace('\\', '/', (string)$zip->getNameIndex($pluginIndex)), '/');
            $pathParts = array_values(array_filter(explode('/', $fileName), 'strlen'));
            $mainFileInZip = $fileName;

            if (count($pathParts) < 1 || count($pathParts) > 2) {
                $zip->close();
                $this->uploadResponse(false, _t('压缩包目录层级过深，无法安装'), 400);
                return;
            }

            $contents = ltrim((string)$zip->getFromIndex($pluginIndex), "\xEF\xBB\xBF");
            $pluginInfo = $this->parseUploadPluginInfo($contents);
            $parsedPluginName = isset($pluginInfo['name']) ? trim((string)$pluginInfo['name']) : '';
            $parsedPluginVersion = isset($pluginInfo['version']) ? trim((string)$pluginInfo['version']) : '';

            if (strcasecmp($parsedPluginName, 'Enhancement') === 0) {
                $zip->close();
                $installMessage = '';
                $targetVersion = $parsedPluginVersion !== '' ? $parsedPluginVersion : _t('新版本');
                $ok = $this->installDownloadedEnhancementPackage($tmp, $targetVersion, $installMessage);
                if ($ok) {
                    Enhancement_SettingsHelper::clearPluginUpdateState();
                }
                $this->uploadResponse($ok, $ok ? $installMessage : _t('Enhancement 升级失败：%s', $installMessage), $ok ? 200 : 500);
                return;
            }

            if (count($pathParts) == 2) {
                $packageName = trim((string)$pathParts[0]);
                if (!$this->isSafePackageDirName($packageName)) {
                    $zip->close();
                    $this->uploadResponse(false, _t('插件目录名不合法，仅允许字母、数字、点、下划线和连字符'), 400);
                    return;
                }

                $targetBase = $pluginRoot . DIRECTORY_SEPARATOR;
                $targetPackageDir = $pluginRoot . DIRECTORY_SEPARATOR . $packageName;
            } else {
                if ($parsedPluginName === '') {
                    $zip->close();
                    $this->uploadResponse(false, _t('无法识别插件信息'), 400);
                    return;
                }

                $packageName = $parsedPluginName;
                if (!$this->isSafePackageDirName($packageName)) {
                    $zip->close();
                    $this->uploadResponse(false, _t('插件标识名不合法'), 400);
                    return;
                }
                $mainFileInZip = 'Plugin.php';
                $targetBase = $pluginRoot . DIRECTORY_SEPARATOR . $packageName . DIRECTORY_SEPARATOR;
                $targetPackageDir = rtrim($targetBase, '/\\');
            }

            if ($this->isActivePluginPackageName($packageName)
                || ($parsedPluginName !== '' && $this->isActivePluginPackageName($parsedPluginName))) {
                $zip->close();
                $this->uploadResponse(false, _t('不能直接覆盖已启用的插件，请先停用对应插件后再安装'), 400);
                return;
            }
        } else {
            $themeIndex = $this->findPackageEntryIndex($zip, 'index.php');
            if ($themeIndex === false) {
                $zip->close();
                $this->uploadResponse(false, _t('上传文件不是有效Typecho插件或主题'), 400);
                return;
            }

            $typeLabel = _t('主题');
            $isThemePackage = true;
            $fileName = ltrim(str_replace('\\', '/', (string)$zip->getNameIndex($themeIndex)), '/');
            $pathParts = array_values(array_filter(explode('/', $fileName), 'strlen'));
            $mainFileInZip = $fileName;

            if (count($pathParts) < 1 || count($pathParts) > 2) {
                $zip->close();
                $this->uploadResponse(false, _t('压缩包目录层级过深，无法安装'), 400);
                return;
            }

            $contents = $zip->getFromIndex($themeIndex);
            if (!$this->isThemeIndexFile((string)$contents)) {
                $zip->close();
                $this->uploadResponse(false, _t('无法识别主题信息'), 400);
                return;
            }

            if (count($pathParts) == 2) {
                $packageName = trim((string)$pathParts[0]);
                if (!$this->isSafePackageDirName($packageName)) {
                    $zip->close();
                    $this->uploadResponse(false, _t('主题目录名不合法，仅允许字母、数字、点、下划线和连字符'), 400);
                    return;
                }

                $targetBase = $themeRoot . DIRECTORY_SEPARATOR;
                $targetPackageDir = $themeRoot . DIRECTORY_SEPARATOR . $packageName;
            } else {
                $themeName = pathinfo(isset($file['name']) ? (string)$file['name'] : 'theme', PATHINFO_FILENAME);
                $themeName = preg_replace('/[^a-zA-Z0-9_-]/', '', $themeName);
                if ($themeName === '') {
                    $themeName = 'theme';
                }

                $packageName = $themeName;
                $mainFileInZip = 'index.php';
                $targetBase = $themeRoot . DIRECTORY_SEPARATOR . $themeName . DIRECTORY_SEPARATOR;
                $targetPackageDir = rtrim($targetBase, '/\\');
            }

            if (strcasecmp($packageName, (string)$this->options->theme) === 0) {
                $zip->close();
                $this->uploadResponse(false, _t('不能直接覆盖当前正在使用的主题，请先切换其他主题后再安装'), 400);
                return;
            }
        }

        $packageDirExisted = is_dir($targetPackageDir);

        // Extracting into existing links can overwrite files outside the package.
        if (is_link($targetPackageDir)) {
            $zip->close();
            $this->uploadResponse(false, _t('目标目录是符号链接，请手动更新该插件或主题'), 400);
            return;
        }
        $checkedLinkPaths = array();
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $destination = rtrim($targetBase, '/\\');
            foreach (explode('/', rtrim(str_replace('\\', '/', (string)$zip->getNameIndex($index)), '/')) as $segment) {
                if ($segment === '') {
                    continue;
                }
                $destination .= DIRECTORY_SEPARATOR . $segment;
                if (isset($checkedLinkPaths[$destination])) {
                    continue;
                }
                $checkedLinkPaths[$destination] = true;
                if (is_link($destination)) {
                    $zip->close();
                    $this->uploadResponse(false, _t('安装目标包含符号链接，请手动更新该插件或主题'), 400);
                    return;
                }
            }
        }

        if (!is_dir($targetBase)) {
            @mkdir($targetBase, 0755, true);
        }
        if (!is_dir($targetBase) || !is_writable($targetBase)) {
            $zip->close();
            $this->uploadResponse(false, _t('目标目录不可写，请检查权限：%s', $targetBase), 500);
            return;
        }

        if (!$zip->extractTo($targetBase)) {
            $zip->close();
            $this->uploadResponse(false, _t('解压失败，请检查目录写入权限'), 500);
            return;
        }

        $installedMainFile = rtrim($targetBase, '/\\')
            . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, ltrim($mainFileInZip, '/'));

        if (!is_file($installedMainFile)) {
            $zip->close();

            if (!$packageDirExisted && is_dir($targetPackageDir)) {
                $this->removeDirectoryRecursively($targetPackageDir);
            }

            $this->uploadResponse(false, _t('安装不完整，缺少入口文件：%s', $mainFileInZip), 500);
            return;
        }

        if ($isThemePackage) {
            $installedThemeIndex = @file_get_contents($installedMainFile);
            if ($installedThemeIndex === false || !$this->isThemeIndexFile((string)$installedThemeIndex)) {
                $zip->close();

                if (!$packageDirExisted && is_dir($targetPackageDir)) {
                    $this->removeDirectoryRecursively($targetPackageDir);
                }

                $this->uploadResponse(false, _t('主题入口文件校验失败，请检查 ZIP 结构是否正确'), 400);
                return;
            }
        }

        $zip->close();
        $this->uploadResponse(true, _t('%s安装成功，请到控制台启用', $typeLabel), 200);
    }

    public function deletePluginPackage()
    {
        $this->widget('Widget_User')->pass('administrator');
        $pluginDir = defined('__TYPECHO_PLUGIN_DIR__') ? __TYPECHO_PLUGIN_DIR__ : '/usr/plugins';
        $this->deleteInstalledPackage($this->request->get('name'), _t('插件'), $pluginDir, true);
    }

    public function deleteThemePackage()
    {
        $this->widget('Widget_User')->pass('administrator');
        $themeDir = defined('__TYPECHO_THEME_DIR__') ? __TYPECHO_THEME_DIR__ : '/usr/themes';
        $this->deleteInstalledPackage($this->request->get('name'), _t('主题'), $themeDir, false);
    }

    private function resolveCurlCaInfoPath()
    {
        static $resolved = null;
        if ($resolved !== null) {
            return $resolved;
        }

        $candidates = array(
            ini_get('curl.cainfo'),
            ini_get('openssl.cafile'),
            dirname(__FILE__) . DIRECTORY_SEPARATOR . 'cacert.pem'
        );

        $rootDir = defined('__TYPECHO_ROOT_DIR__') ? __TYPECHO_ROOT_DIR__ : dirname(dirname(dirname(__FILE__)));
        $rootDir = rtrim((string)$rootDir, '/\\');
        if ($rootDir !== '') {
            $coreDir = dirname(dirname($rootDir));
            $candidates[] = $rootDir . DIRECTORY_SEPARATOR . 'cacert.pem';
            $candidates[] = dirname($rootDir) . DIRECTORY_SEPARATOR . 'cacert.pem';
            $candidates[] = $coreDir . DIRECTORY_SEPARATOR . 'etc' . DIRECTORY_SEPARATOR . 'cacert.pem';
            $candidates[] = $coreDir . DIRECTORY_SEPARATOR . 'childApp' . DIRECTORY_SEPARATOR . 'tool' . DIRECTORY_SEPARATOR . 'phpMyAdmin' . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'composer' . DIRECTORY_SEPARATOR . 'ca-bundle' . DIRECTORY_SEPARATOR . 'res' . DIRECTORY_SEPARATOR . 'cacert.pem';
        }

        foreach ($candidates as $candidate) {
            $candidate = trim((string)$candidate);
            if ($candidate === '' || !is_file($candidate) || !is_readable($candidate)) {
                continue;
            }

            $real = realpath($candidate);
            $resolved = $real ? $real : $candidate;
            return $resolved;
        }

        $resolved = '';
        return $resolved;
    }

    private function applyCurlSslOptions($ch)
    {
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

        $caInfo = $this->resolveCurlCaInfoPath();
        if ($caInfo !== '') {
            curl_setopt($ch, CURLOPT_CAINFO, $caInfo);
        }
    }

    private function httpGetText($url, &$errorMessage, $timeout = 20)
    {
        $errorMessage = '';
        if (!function_exists('curl_init')) {
            $errorMessage = _t('当前环境不支持 cURL，无法访问远程仓库');
            return false;
        }

        $ch = curl_init();
        curl_setopt_array($ch, array(
            CURLOPT_URL => (string)$url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => intval($timeout),
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => array(
                'Accept: application/vnd.github+json, application/json, text/plain, */*',
                'User-Agent: Enhancement-Updater'
            )
        ));
        $this->applyCurlSslOptions($ch);

        $body = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (curl_errno($ch)) {
            $errorMessage = curl_error($ch);
            if (stripos($errorMessage, 'SSL certificate') !== false || stripos($errorMessage, 'local issuer certificate') !== false) {
                $errorMessage .= _t('。请确认服务器存在可读的 cacert.pem，或在 php.ini 配置 curl.cainfo / openssl.cafile。');
            }
            if (PHP_VERSION_ID < 80000) { curl_close($ch); }
            unset($ch);
            return false;
        }
        if (PHP_VERSION_ID < 80000) { curl_close($ch); }
        unset($ch);

        if ($httpCode < 200 || $httpCode >= 300) {
            $errorMessage = _t('远程仓库响应异常（HTTP %d）', $httpCode);
            return false;
        }

        if (!is_string($body) || $body === '') {
            $errorMessage = _t('远程仓库返回内容为空');
            return false;
        }

        return $body;
    }

    private function downloadRemoteFile($url, $targetFile, &$errorMessage)
    {
        $errorMessage = '';
        if (!function_exists('curl_init')) {
            $errorMessage = _t('当前环境不支持 cURL，无法下载更新包');
            return false;
        }

        $fp = @fopen($targetFile, 'wb');
        if (!$fp) {
            $errorMessage = _t('无法创建临时下载文件');
            return false;
        }

        $ch = curl_init();
        curl_setopt_array($ch, array(
            CURLOPT_URL => (string)$url,
            CURLOPT_FILE => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 180,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => array(
                'Accept: application/zip, application/octet-stream, */*',
                'User-Agent: Enhancement-Updater'
            )
        ));
        $this->applyCurlSslOptions($ch);

        $ok = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_errno($ch) ? curl_error($ch) : '';
        if (PHP_VERSION_ID < 80000) { curl_close($ch); }
        unset($ch);
        fclose($fp);

        if (!$ok || $curlError !== '') {
            @unlink($targetFile);
            if (stripos($curlError, 'SSL certificate') !== false || stripos($curlError, 'local issuer certificate') !== false) {
                $curlError .= _t('。请确认服务器存在可读的 cacert.pem，或在 php.ini 配置 curl.cainfo / openssl.cafile。');
            }
            $errorMessage = $curlError !== '' ? $curlError : _t('更新包下载失败');
            return false;
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            @unlink($targetFile);
            $errorMessage = _t('更新包下载失败（HTTP %d）', $httpCode);
            return false;
        }

        if (!is_file($targetFile) || filesize($targetFile) <= 0) {
            @unlink($targetFile);
            $errorMessage = _t('更新包为空');
            return false;
        }

        if (!$this->isZipFile($targetFile)) {
            @unlink($targetFile);
            $errorMessage = _t('下载内容不是有效 ZIP 更新包');
            return false;
        }

        return true;
    }

    private function normalizeUpdateVersion($version)
    {
        return preg_replace('/^[vV]\s*/', '', trim((string)$version));
    }

    private function fetchRemoteEnhancementInfo(&$errorMessage)
    {
        $raw = $this->httpGetText('https://raw.githubusercontent.com/jkjoy/Enhancement/main/Plugin.php', $errorMessage, 15);
        if ($raw !== false) {
            $raw = ltrim((string)$raw, "\xEF\xBB\xBF");
            $info = $this->parseUploadPluginInfo($raw);
            $name = isset($info['name']) ? trim((string)$info['name']) : '';
            $version = isset($info['version']) ? trim((string)$info['version']) : '';
            if (strcasecmp($name, 'Enhancement') === 0 && $version !== '') {
                return array(
                    'version' => $version,
                    'zip_url' => 'https://github.com/jkjoy/Enhancement/archive/refs/heads/main.zip',
                    'source_url' => 'https://github.com/jkjoy/Enhancement'
                );
            }
            $errorMessage = _t('远程仓库 Plugin.php 校验失败，无法识别 Enhancement 版本');
        }

        $primaryError = trim((string)$errorMessage);
        $fallbackError = '';
        $releaseRaw = $this->httpGetText('https://api.github.com/repos/jkjoy/Enhancement/releases/latest', $fallbackError, 12);
        if ($releaseRaw !== false) {
            $releaseData = json_decode((string)$releaseRaw, true);
            $tagName = is_array($releaseData) && isset($releaseData['tag_name']) ? trim((string)$releaseData['tag_name']) : '';
            $version = $this->normalizeUpdateVersion($tagName);
            if ($version !== '' && preg_match('/^\d+(?:\.\d+)+(?:-[0-9A-Za-z.-]+)?$/', $version)) {
                $errorMessage = '';
                return array(
                    'version' => $version,
                    'zip_url' => 'https://github.com/jkjoy/Enhancement/archive/refs/heads/main.zip',
                    'source_url' => 'https://github.com/jkjoy/Enhancement'
                );
            }
        }

        $errorMessage = $primaryError !== ''
            ? $primaryError
            : ($fallbackError !== '' ? $fallbackError : _t('无法获取远程仓库版本信息'));
        return false;
    }

    private function validateZipArchivePaths(ZipArchive $zip, &$errorMessage)
    {
        $errorMessage = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = str_replace('\\', '/', (string)$zip->getNameIndex($i));
            if ($entry === '') {
                continue;
            }

            if ($entry[0] === '/' || in_array('..', explode('/', $entry), true)
                || preg_match('/^[a-zA-Z]:/', $entry) || strpos($entry, "\0") !== false) {
                $errorMessage = _t('压缩包包含非法路径，已拒绝安装');
                return false;
            }
            $operatingSystem = 0;
            $attributes = 0;
            if ($zip->getExternalAttributesIndex($i, $operatingSystem, $attributes)
                && (($attributes >> 16) & 0170000) === 0120000) {
                $errorMessage = _t('压缩包包含符号链接，已拒绝安装');
                return false;
            }
        }

        return true;
    }

    private function findExtractedEnhancementSource($extractDir, &$errorMessage)
    {
        $errorMessage = '';
        $candidates = array($extractDir);
        $items = @scandir($extractDir);
        if (is_array($items)) {
            foreach ($items as $item) {
                if ($item === '.' || $item === '..' || strcasecmp($item, '__MACOSX') === 0) {
                    continue;
                }
                $path = $extractDir . DIRECTORY_SEPARATOR . $item;
                if (is_dir($path)) {
                    $candidates[] = $path;
                }
            }
        }

        foreach ($candidates as $candidate) {
            $pluginFile = rtrim($candidate, '/\\') . DIRECTORY_SEPARATOR . 'Plugin.php';
            if (!is_file($pluginFile)) {
                continue;
            }

            $content = @file_get_contents($pluginFile);
            if ($content === false) {
                continue;
            }

            $info = $this->parseUploadPluginInfo(ltrim((string)$content, "\xEF\xBB\xBF"));
            $name = isset($info['name']) ? trim((string)$info['name']) : '';
            if (strcasecmp($name, 'Enhancement') === 0) {
                return $candidate;
            }
        }

        $errorMessage = _t('更新包中没有找到有效的 Enhancement/Plugin.php');
        return false;
    }

    private function buildPluginUpdateTempPath($pluginRoot, $prefix)
    {
        for ($i = 0; $i < 8; $i++) {
            $path = rtrim($pluginRoot, '/\\') . DIRECTORY_SEPARATOR . $prefix . date('YmdHis') . '-' . mt_rand(1000, 9999);
            if (!file_exists($path)) {
                return $path;
            }
        }

        return '';
    }

    private function installDownloadedEnhancementPackage($zipFile, $remoteVersion, &$message)
    {
        $message = '';
        if (!class_exists('ZipArchive')) {
            $message = _t('当前环境不支持 ZipArchive，无法在线升级');
            return false;
        }

        $pluginDir = defined('__TYPECHO_PLUGIN_DIR__') ? __TYPECHO_PLUGIN_DIR__ : '/usr/plugins';
        $rootDir = defined('__TYPECHO_ROOT_DIR__') ? __TYPECHO_ROOT_DIR__ : dirname(dirname(dirname(__FILE__)));
        $pluginRoot = rtrim($rootDir . $pluginDir, '/\\');
        $targetDir = $pluginRoot . DIRECTORY_SEPARATOR . 'Enhancement';
        $currentDir = dirname(__FILE__);
        $pluginRootReal = realpath($pluginRoot);
        $currentReal = realpath($currentDir);
        $targetReal = realpath($targetDir);

        if (is_link($targetDir)) {
            $message = _t('Enhancement 使用符号链接部署，请在源目录通过 Git 或手动更新，在线升级已取消');
            return false;
        }

        if (!$pluginRootReal || !$currentReal || !$targetReal || strcasecmp($currentReal, $targetReal) !== 0) {
            $message = _t('当前插件目录不是 usr/plugins/Enhancement，已取消在线升级');
            return false;
        }

        if (!is_writable($pluginRoot) || !is_writable($targetDir)) {
            $message = _t('插件目录不可写，请检查权限：%s', $targetDir);
            return false;
        }

        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            $message = _t('无法打开更新包，可能已损坏');
            return false;
        }

        $pathError = '';
        if (!$this->validateZipArchivePaths($zip, $pathError)) {
            $zip->close();
            $message = $pathError;
            return false;
        }

        $extractDir = $this->buildPluginUpdateTempPath($pluginRoot, '.enhancement-update-');
        if ($extractDir === '' || !@mkdir($extractDir, 0755, true)) {
            $zip->close();
            $message = _t('无法创建更新临时目录');
            return false;
        }

        if (!$zip->extractTo($extractDir)) {
            $zip->close();
            $this->removeDirectoryRecursively($extractDir);
            $message = _t('更新包解压失败，请检查目录权限');
            return false;
        }
        $zip->close();

        $sourceError = '';
        $sourceDir = $this->findExtractedEnhancementSource($extractDir, $sourceError);
        if ($sourceDir === false) {
            $this->removeDirectoryRecursively($extractDir);
            $message = $sourceError;
            return false;
        }

        $backupDir = $this->buildPluginUpdateTempPath($pluginRoot, '.Enhancement-backup-');
        if ($backupDir === '') {
            $this->removeDirectoryRecursively($extractDir);
            $message = _t('无法创建当前插件备份目录名');
            return false;
        }

        if (!@rename($targetDir, $backupDir)) {
            $this->removeDirectoryRecursively($extractDir);
            $message = _t('无法备份当前插件目录，在线升级已取消');
            return false;
        }

        if (!@rename($sourceDir, $targetDir)) {
            @rename($backupDir, $targetDir);
            $this->removeDirectoryRecursively($extractDir);
            $message = _t('无法将新版本目录重命名为 Enhancement，已尝试恢复旧版本');
            return false;
        }

        $this->removeDirectoryRecursively($extractDir);
        $cleanupOk = $this->removeDirectoryRecursively($backupDir);
        $message = _t('Enhancement 已升级到 %s。', $remoteVersion);
        if (!$cleanupOk && is_dir($backupDir)) {
            $message .= _t(' 旧版本备份目录未能自动删除：%s', $backupDir);
        }

        return true;
    }

    public function checkPluginUpdate()
    {
        $isAjax = $this->request->isAjax();
        $obLevel = ob_get_level();
        if ($isAjax) {
            @ob_start();
            $this->response->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate');
        }

        try {
            $errorMessage = '';
            $remoteInfo = $this->fetchRemoteEnhancementInfo($errorMessage);
            if ($remoteInfo === false) {
                $state = array(
                    'current_version' => (string)Enhancement_Plugin::getPluginVersion(),
                    'remote_version' => '',
                    'has_update' => false,
                    'error' => (string)$errorMessage,
                    'checked_at' => time()
                );
                Enhancement_SettingsHelper::savePluginUpdateState($state);
                if ($isAjax) {
                    while (ob_get_level() > $obLevel) {
                        @ob_end_clean();
                    }
                    $this->actionResponse(false, _t('检查更新失败：%s', $errorMessage), 200, array('update_state' => $state), true);
                    return;
                }
                $this->actionResponse(false, _t('检查更新失败：%s', $errorMessage), 500, array('update_state' => $state));
                return;
            }

            $currentVersion = Enhancement_Plugin::getPluginVersion();
            $remoteVersion = $remoteInfo['version'];
            $hasUpdate = version_compare($this->normalizeUpdateVersion($remoteVersion), $this->normalizeUpdateVersion($currentVersion)) > 0;
            $state = array(
                'current_version' => (string)$currentVersion,
                'remote_version' => $remoteVersion,
                'has_update' => $hasUpdate,
                'error' => '',
                'zip_url' => $remoteInfo['zip_url'],
                'source_url' => $remoteInfo['source_url'],
                'checked_at' => time()
            );
            Enhancement_SettingsHelper::savePluginUpdateState($state);
            if ($isAjax) {
                while (ob_get_level() > $obLevel) {
                    @ob_end_clean();
                }
            }
            $this->actionResponse(true, $hasUpdate
                ? _t('发现新版本：当前 %s，远程 %s。已显示“在线升级”按钮。', $currentVersion, $remoteVersion)
                : _t('当前已是最新版本：%s（远程仓库版本：%s）', $currentVersion, $remoteVersion), 200, array('update_state' => $state));
        } catch (Throwable $e) {
            $errorMessage = trim((string)$e->getMessage());
            if ($errorMessage === '') {
                $errorMessage = _t('检查更新时发生内部错误');
            }
            $state = array(
                'current_version' => (string)Enhancement_Plugin::getPluginVersion(),
                'remote_version' => '',
                'has_update' => false,
                'error' => $errorMessage,
                'checked_at' => time()
            );
            Enhancement_SettingsHelper::savePluginUpdateState($state);
            if ($isAjax) {
                while (ob_get_level() > $obLevel) {
                    @ob_end_clean();
                }
                $this->actionResponse(false, _t('检查更新失败：%s', $errorMessage), 200, array('update_state' => $state), true);
                return;
            }
            $this->actionResponse(false, _t('检查更新失败：%s', $errorMessage), 500, array('update_state' => $state));
        }
    }

    public function upgradePlugin()
    {
        if (!$this->requirePostRequest()) {
            return;
        }
        $updateState = Enhancement_SettingsHelper::readPluginUpdateState();
        $stateVersion = isset($updateState['remote_version']) ? trim((string)$updateState['remote_version']) : '';
        $stateHasUpdate = !empty($updateState['has_update']);
        $currentVersion = Enhancement_Plugin::getPluginVersion();
        if (!$stateHasUpdate || $stateVersion === '' || version_compare($this->normalizeUpdateVersion($stateVersion), $this->normalizeUpdateVersion($currentVersion)) <= 0) {
            $this->actionResponse(false, _t('请先检查更新，检测到新版本后才可以在线升级。'), 400);
            return;
        }

        $errorMessage = '';
        $remoteInfo = $this->fetchRemoteEnhancementInfo($errorMessage);
        if ($remoteInfo === false) {
            $this->actionResponse(false, _t('获取远程版本失败：%s', $errorMessage), 500);
            return;
        }

        $remoteVersion = $remoteInfo['version'];
        if (version_compare($this->normalizeUpdateVersion($remoteVersion), $this->normalizeUpdateVersion($currentVersion)) <= 0) {
            Enhancement_SettingsHelper::clearPluginUpdateState();
            $this->actionResponse(true, _t('当前已是最新版本：%s，无需升级。', $currentVersion), 200);
            return;
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'enhancement-update-');
        if ($tmpFile === false || $tmpFile === '') {
            $this->actionResponse(false, _t('无法创建更新临时文件'), 500);
            return;
        }

        if (!$this->downloadRemoteFile($remoteInfo['zip_url'], $tmpFile, $errorMessage)) {
            @unlink($tmpFile);
            $this->actionResponse(false, _t('下载更新包失败：%s', $errorMessage), 500);
            return;
        }

        $installMessage = '';
        $ok = $this->installDownloadedEnhancementPackage($tmpFile, $remoteVersion, $installMessage);
        @unlink($tmpFile);
        if ($ok) {
            Enhancement_SettingsHelper::clearPluginUpdateState();
        }
        $this->actionResponse($ok, $ok ? $installMessage : _t('在线升级失败：%s', $installMessage), $ok ? 200 : 500);
    }

    public function retryQqNotifyQueue()
    {
        try {
            $table = $this->prefix . 'qq_notify_queue';
            $rows = $this->db->fetchAll($this->db->select('qid', 'message')->from($table)->where('status = ?', 2)
                ->where('SUBSTR(message, 1, ?) = ?',
                    strlen(Enhancement_QqNotifyHelper::OFFICIAL_QUEUE_PREFIX), Enhancement_QqNotifyHelper::OFFICIAL_QUEUE_PREFIX));
            $affected = 0;
            foreach ($rows as $row) {
                $envelope = json_decode(substr((string)$row['message'], strlen(Enhancement_QqNotifyHelper::OFFICIAL_QUEUE_PREFIX)), true);
                if (!is_array($envelope) || ($envelope['provider'] ?? '') !== 'official') { continue; }
                $affected += (int)$this->db->query($this->db->update($table)
                    ->rows(array('status' => 0, 'retries' => 0, 'updated' => time()))
                    ->where('qid = ?', $row['qid'])->where('status = ?', 2));
            }

            $this->actionResponse(true, _t('已将 %d 条失败记录标记为待重试', intval($affected)), 200);
        } catch (Exception $e) {
            $this->actionResponse(false, _t('重试失败：%s', $e->getMessage()), 500);
        }
    }

    public function clearQqNotifyQueue()
    {
        try {
            $table = $this->prefix . 'qq_notify_queue';
            $this->db->query($this->db->delete($table));
            $this->actionResponse(true, _t('QQ通知队列已清空'), 200);
        } catch (Exception $e) {
            $this->actionResponse(false, _t('清空失败：%s', $e->getMessage()), 500);
        }
    }

    public function sendQqTestNotify()
    {
        $settings = $this->collectPluginSettings();
        $siteUrl = isset($this->options->siteUrl) ? trim((string)$this->options->siteUrl) : '';
        $message = sprintf(
            "【QQ通知测试】\n"
            . "站点：%s\n"
            . "时间：%s\n"
            . "如果收到此消息，说明 QQ 通知配置可用。",
            $siteUrl !== '' ? $siteUrl : 'unknown',
            date('Y-m-d H:i:s')
        );
        $result = Enhancement_QqNotifyHelper::sendTestMessage($message, $settings);
        if (!empty($result['success'])) {
            $message = _t('QQ 官方接口已接受测试通知，消息 ID：%s，请检查 QQ 是否收到。', $result['id']);
            $this->actionResponse(true, $message, 200);
            return;
        }
        $error = isset($result['error']) && $result['error'] !== '' ? $result['error'] : _t('发送失败');
        $this->actionResponse(false, _t('QQ通知测试失败：%s', $error), 500);
    }

    public function notificationChannelAction()
    {
        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
            $this->response->setStatus(405);
            $this->response->throwJson(array('success' => false, 'message' => _t('请使用 POST 请求')));
            return;
        }
        try {
            switch ((string)$this->request->get('do')) {
                case 'qq-binding-start':
                    $type = $this->request->get('target_type', $this->request->get('type', 'c2c'));
                    if (!is_string($type)) { throw new RuntimeException(_t('QQ 绑定类型无效')); }
                    $data = Enhancement_QqOfficialHelper::startBinding($type);
                    break;
                case 'qq-binding-cancel':
                    $data = Enhancement_QqOfficialHelper::cancelBinding();
                    break;
                case 'qq-binding-status':
                    $data = Enhancement_QqOfficialHelper::status();
                    break;
                case 'qq-disconnect':
                    $data = Enhancement_QqOfficialHelper::disconnect();
                    break;
                case 'qq-retry-replies':
                    $data = Enhancement_QqOfficialHelper::retryReplies();
                    $data['message'] = !empty($data['success'])
                        ? _t('已重新发送 %d 条发布结果回复，请在 QQ 核对接收结果', (int)$data['sent'])
                        : _t('QQ 正在处理消息，请稍后重试回复');
                    break;
                case 'weixin-login-start':
                    $data = Enhancement_WeixinNotifyHelper::startLogin();
                    break;
                case 'weixin-login-poll':
                    $code = $this->request->get('verify_code', '');
                    if (!is_scalar($code)) { throw new RuntimeException(_t('微信验证码格式无效')); }
                    $data = Enhancement_WeixinNotifyHelper::pollLogin((string)$code);
                    break;
                case 'weixin-sync':
                    $data = Enhancement_WeixinNotifyHelper::sync();
                    break;
                case 'weixin-bind':
                    $userId = $this->request->get('user_id', '');
                    if (!is_scalar($userId)) { throw new RuntimeException(_t('微信接收 ID 格式无效')); }
                    $data = Enhancement_WeixinNotifyHelper::bind((string)$userId);
                    break;
                case 'weixin-disconnect':
                    $data = Enhancement_WeixinNotifyHelper::disconnect();
                    break;
                case 'weixin-status':
                    $data = Enhancement_WeixinNotifyHelper::status();
                    break;
                case 'weixin-test-notify':
                    $data = Enhancement_WeixinNotifyHelper::send("【微信通知测试】\n站点：" . (string)$this->options->title
                        . "\n时间：" . date('Y-m-d H:i:s') . "\n如果收到此消息，说明微信通知配置可用。");
                    if (empty($data['success'])) { throw new RuntimeException((string)($data['error'] ?? _t('微信通知发送失败'))); }
                    $data['message'] = _t('微信接口已接受测试通知，请检查接收端。');
                    break;
                default:
                    throw new RuntimeException(_t('通知操作无效'));
            }
        } catch (Throwable $e) {
            $this->response->setStatus(400);
            $this->response->throwJson(array('success' => false, 'message' => get_class($e) === 'RuntimeException'
                ? $e->getMessage() : _t('通知操作失败，请检查数据库和服务器环境')));
            return;
        }
        $this->response->throwJson(array('success' => true, 'message' => (string)($data['message'] ?? _t('状态已更新')), 'data' => $data));
    }

    private function qqOfficialWebhook()
    {
        ini_set('display_errors', '0');
        $this->response->setHeader('Cache-Control', 'no-store');
        if (!$this->request->isPost()) {
            $this->response->setStatus(405);
            $this->response->setHeader('Allow', 'POST');
            $this->response->throwJson(array('op' => 12, 'd' => 1));
            return;
        }
        $headers = array();
        foreach (array('X-Bot-Appid', 'X-Signature-Timestamp', 'X-Signature-Ed25519') as $header) {
            $value = $this->request->getHeader($header, '');
            if ($value !== '') { $headers[$header] = $value; }
        }
        $body = file_get_contents('php://input', false, null, 0, 65537);
        $result = Enhancement_QqOfficialHelper::webhook(is_string($body) ? $body : '', $headers);
        $this->response->setStatus($result['status']);
        $this->response->throwJson($result['body']);
    }

    private function botMomentsCron()
    {
        ini_set('display_errors', '0');
        $bufferLevel = ob_get_level();
        ob_start(static function () { return ''; });
        $claim = null;
        try {
            $token = $this->request->getHeader('X-Enhancement-Cron-Token', '');
            $claim = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST'
                && is_string($token) && preg_match('/\A[0-9a-f]{64}\z/D', $token)
                ? Enhancement_BotMomentsSchedulerHelper::claim($token) : null;
            $this->response->setStatus($claim === null ? 403 : 204);
            $this->response->setHeader('Content-Length', '0');
            $this->response->setHeader('Cache-Control', 'no-store');
            if ($claim === null) { return; }

            ignore_user_abort(true);
            if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
            @set_time_limit(120);
            Typecho_Response::getInstance()->sendHeaders();
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
                ob_start(static function () { return ''; });
            } else {
                echo '';
            }
            Enhancement_BotMomentsSchedulerHelper::run($claim);
        } catch (Throwable $exception) {
            if (!headers_sent()) {
                $this->response->setStatus($claim === null ? 403 : 204);
                $this->response->setHeader('Content-Length', '0');
                $this->response->setHeader('Cache-Control', 'no-store');
            }
        } finally {
            while (ob_get_level() > $bufferLevel) { ob_end_clean(); }
        }
    }

    public function sendSmtpTestMail()
    {
        $host = trim((string)$this->request->get('SMTPHost', $this->request->get('STMPHost')));
        $username = trim((string)$this->request->get('SMTPUserName'));
        $password = (string)$this->request->get('SMTPPassword');
        $from = trim((string)$this->request->get('from'));
        $fromName = trim((string)$this->request->get('fromName'));
        $adminFrom = trim((string)$this->request->get('adminfrom'));
        $secure = strtolower(trim((string)$this->request->get('SMTPSecure')));
        $portValue = trim((string)$this->request->get('SMTPPort'));

        if ($password === '') {
            $savedSettings = $this->collectPluginSettings();
            $savedHost = isset($savedSettings['SMTPHost']) ? trim((string)$savedSettings['SMTPHost']) : '';
            $savedUser = isset($savedSettings['SMTPUserName']) ? trim((string)$savedSettings['SMTPUserName']) : '';
            $savedPass = isset($savedSettings['SMTPPassword']) ? (string)$savedSettings['SMTPPassword'] : '';
            if ($savedPass !== '' && $host === $savedHost && $username === $savedUser) {
                $password = $savedPass;
            }
        }

        if ($host === '' || $username === '' || $password === '' || $from === '' || $portValue === '') {
            $this->actionResponse(false, _t('SMTP 测试失败：请完整填写服务器地址、登录用户、登录密码、SMTP 邮箱地址和端口'), 400);
            return;
        }

        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $this->actionResponse(false, _t('SMTP 测试失败：SMTP 邮箱地址格式不正确'), 400);
            return;
        }

        if ($adminFrom !== '' && !filter_var($adminFrom, FILTER_VALIDATE_EMAIL)) {
            $this->actionResponse(false, _t('SMTP 测试失败：站长收件邮箱格式不正确'), 400);
            return;
        }

        $port = filter_var($portValue, FILTER_VALIDATE_INT, array(
            'options' => array('min_range' => 1, 'max_range' => 65535)
        ));
        if ($port === false) {
            $this->actionResponse(false, _t('SMTP 测试失败：端口必须是 1 到 65535 之间的整数'), 400);
            return;
        }

        if (!in_array($secure, array('', 'ssl', 'tls'), true)) {
            $this->actionResponse(false, _t('SMTP 测试失败：不支持所选加密模式'), 400);
            return;
        }

        $recipient = $adminFrom !== '' ? $adminFrom : $from;
        if ($fromName === '') {
            $fromName = 'Enhancement';
        }

        try {
            $mail = Enhancement_MailHelper::createMailer(array(
                'SMTPHost' => $host,
                'SMTPUserName' => $username,
                'SMTPPassword' => $password,
                'SMTPPort' => $port,
                'SMTPSecure' => $secure,
                'from' => $from,
                'fromName' => $fromName
            ));

            $siteUrl = isset($this->options->siteUrl) ? trim((string)$this->options->siteUrl) : '';
            $safeSiteUrl = htmlspecialchars($siteUrl !== '' ? $siteUrl : 'unknown', ENT_QUOTES, 'UTF-8');
            $sentAt = date('Y-m-d H:i:s');

            $mail->addAddress($recipient);
            $mail->Subject = _t('Enhancement SMTP 发信测试');
            $mail->Body = '<p>这是一封 Enhancement SMTP 测试邮件。</p>'
                . '<p>站点：' . $safeSiteUrl . '<br>发送时间：' . htmlspecialchars($sentAt, ENT_QUOTES, 'UTF-8') . '</p>'
                . '<p>如果收到此邮件，说明当前 SMTP 配置可以正常发信。</p>';
            $mail->AltBody = "这是一封 Enhancement SMTP 测试邮件。\n站点："
                . ($siteUrl !== '' ? $siteUrl : 'unknown')
                . "\n发送时间：" . $sentAt
                . "\n如果收到此邮件，说明当前 SMTP 配置可以正常发信。";

            if (!$mail->send()) {
                $error = trim((string)$mail->ErrorInfo);
                if ($error === '') {
                    $error = _t('SMTP 服务器未返回具体错误');
                }
                $this->actionResponse(false, _t('SMTP 测试失败：%s', $error), 500);
                return;
            }

            $this->actionResponse(true, _t('测试邮件发送成功，已发送到 %s，请检查收件箱。', $recipient), 200);
        } catch (Throwable $e) {
            $this->actionResponse(false, _t('SMTP 测试失败：%s', $e->getMessage()), 500);
        }
    }

    public function backupPluginSettings()
    {
        if (!$this->requirePostRequest()) {
            return;
        }
        $settings = $this->collectPluginSettings();
        try {
            $snapshotName = $this->createSettingsBackupSnapshot($settings);
            $total = $this->countSettingsBackupSnapshots();
            $this->actionResponse(true, _t('插件设置已备份到数据库（%s），当前共有 %d 份备份', $snapshotName, $total), 200);
        } catch (Exception $e) {
            $this->actionResponse(false, _t('插件设置备份失败：%s', $e->getMessage()), 500);
        }
    }

    public function restorePluginSettings()
    {
        if (!$this->requirePostRequest()) {
            return;
        }
        $backupName = trim((string)$this->request->get('backup_name'));
        if ($backupName !== '' && !$this->isValidSettingsBackupName($backupName)) {
            $this->actionResponse(false, _t('备份标识格式不正确'), 400);
            return;
        }

        $backupRow = $backupName !== ''
            ? $this->getSettingsBackupSnapshotByName($backupName)
            : $this->getLatestSettingsBackupSnapshot();
        if (!is_array($backupRow) || empty($backupRow)) {
            $this->actionResponse(false, $backupName !== ''
                ? _t('数据库中没有找到指定备份，请先执行一次备份')
                : _t('数据库中暂无可恢复的设置备份，请先执行一次备份'), 400);
            return;
        }

        $rawPayload = isset($backupRow['value']) ? (string)$backupRow['value'] : '';
        $errorMessage = '';
        $settings = $this->parseBackupSettingsPayload($rawPayload, $errorMessage);
        if (!is_array($settings)) {
            $this->actionResponse(false, $errorMessage !== '' ? $errorMessage : _t('数据库备份内容解析失败'), 400);
            return;
        }

        try {
            $this->savePluginSettings($settings);
        } catch (Exception $e) {
            $this->actionResponse(false, _t('恢复失败：%s', $e->getMessage()), 500);
            return;
        }

        if ($backupName === '') {
            $backupName = isset($backupRow['name']) ? (string)$backupRow['name'] : '';
        }
        $this->actionResponse(true, _t('已从数据库备份恢复成功（%s），共恢复 %d 项配置', $backupName, count($settings)), 200);
    }

    public function deletePluginSettingsBackup()
    {
        if (!$this->requirePostRequest()) {
            return;
        }
        $backupName = trim((string)$this->request->get('backup_name'));
        if (!$this->isValidSettingsBackupName($backupName)) {
            $this->actionResponse(false, _t('备份标识格式不正确'), 400);
            return;
        }

        $backupRow = $this->getSettingsBackupSnapshotByName($backupName);
        if (!is_array($backupRow) || empty($backupRow)) {
            $this->actionResponse(false, _t('未找到要删除的备份记录'), 404);
            return;
        }

        try {
            $this->db->query(
                $this->db->delete('table.options')
                    ->where('name = ?', $backupName)
                    ->where('user = ?', 0)
            );
            $total = $this->countSettingsBackupSnapshots();
            $this->actionResponse(true, _t('备份已删除（%s），当前剩余 %d 份', $backupName, $total), 200);
        } catch (Exception $e) {
            $this->actionResponse(false, _t('删除备份失败：%s', $e->getMessage()), 500);
        }
    }

    private function normalizeUrl($url)
    {
        $url = trim((string)$url);
        if ($url === '') {
            return '';
        }

        $parts = @parse_url($url);
        if ($parts === false || !is_array($parts) || empty($parts['host'])) {
            return $url;
        }

        $scheme = isset($parts['scheme']) ? strtolower((string)$parts['scheme']) : 'http';
        $host = strtolower((string)$parts['host']);
        $port = isset($parts['port']) ? (int)$parts['port'] : null;
        $path = isset($parts['path']) ? (string)$parts['path'] : '/';
        $query = isset($parts['query']) ? (string)$parts['query'] : '';

        if ($path === '') {
            $path = '/';
        }
        if (strlen($path) > 1) {
            $path = rtrim($path, '/');
            if ($path === '') {
                $path = '/';
            }
        }

        $normalized = $scheme . '://' . $host;
        if ($port && !(($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443))) {
            $normalized .= ':' . $port;
        }
        $normalized .= $path;
        if ($query !== '') {
            $normalized .= '?' . $query;
        }

        return $normalized;
    }

    private function getClientIpAddress()
    {
        // Typecho otherwise accepts client supplied forwarding headers by default.
        $ip = defined('__TYPECHO_IP_SOURCE__')
            ? trim((string)$this->request->getIp())
            : trim((string)$this->request->getServer('REMOTE_ADDR'));
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    private function getRateLimitStorePath()
    {
        return $this->publicStorageDirectory() . '/rate-limit-links.json';
    }

    private function checkSubmitRateLimit(&$retryAfter = 0)
    {
        return $this->consumePublicRateLimit(
            $this->getRateLimitStorePath(),
            array($this->getClientIpAddress() => 5),
            300,
            $retryAfter,
            __DIR__ . '/runtime/rate-limit-links.json'
        );
    }

    private function denySubmission($message, $statusCode = 400, $retryAfter = 0)
    {
        if ($retryAfter > 0) {
            $this->response->setHeader('Retry-After', (string)(int)$retryAfter);
        }
        $this->actionResponse(false, $message, $statusCode);
    }

    private function sanitizePublicLinkItem(array $item)
    {
        $item['url'] = $this->normalizeUrl(isset($item['url']) ? $item['url'] : '');
        $item['image'] = $this->normalizeUrl(isset($item['image']) ? $item['image'] : '');
        $item['email'] = trim((string)(isset($item['email']) ? $item['email'] : ''));
        $item['name'] = trim((string)(isset($item['name']) ? $item['name'] : ''));
        $item['sort'] = trim((string)(isset($item['sort']) ? $item['sort'] : ''));
        $item['description'] = trim((string)(isset($item['description']) ? $item['description'] : ''));
        $item['user'] = trim((string)(isset($item['user']) ? $item['user'] : ''));

        return $item;
    }

    private function findExistingLinkByUrl($url)
    {
        $url = trim((string)$url);
        if ($url === '') {
            return null;
        }

        return $this->db->fetchRow(
            $this->db->select('lid', 'state')
                ->from($this->prefix . 'links')
                ->where('url = ?', $url)
                ->limit(1)
        );
    }

    private function getLinkByLid($lid)
    {
        $lid = intval($lid);
        if ($lid <= 0) {
            return null;
        }

        $row = $this->db->fetchRow(
            $this->db->select('lid', 'name', 'url', 'email', 'state')
                ->from($this->prefix . 'links')
                ->where('lid = ?', $lid)
                ->limit(1)
        );

        return is_array($row) ? $row : null;
    }

    private function canUseLinkNotificationMail(array $settings): bool
    {
        $settings = Enhancement_SettingsHelper::normalizeSmtpAlias($settings);
        $required = array('SMTPHost', 'SMTPUserName', 'SMTPPassword', 'SMTPPort', 'from');
        foreach ($required as $key) {
            $value = isset($settings[$key]) ? trim((string)$settings[$key]) : '';
            if ($value === '') {
                return false;
            }
        }

        return true;
    }

    private function getLinkAdminMailRecipient(array $settings)
    {
        $email = isset($settings['adminfrom']) ? trim((string)$settings['adminfrom']) : '';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $email = isset($settings['from']) ? trim((string)$settings['from']) : '';
        }

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $name = isset($settings['fromName']) ? trim((string)$settings['fromName']) : '';
        if ($name === '') {
            $name = trim((string)$this->options->title);
        }
        if ($name === '') {
            $name = '管理员';
        }

        return array(
            'email' => $email,
            'name' => $name
        );
    }

    private function canSendLinkSubmitAdminMail(array $settings): bool
    {
        $enabled = isset($settings['enable_link_submit_admin_mail_notifier'])
            ? trim((string)$settings['enable_link_submit_admin_mail_notifier'])
            : '0';
        if ($enabled !== '1') {
            return false;
        }

        if (!$this->canUseLinkNotificationMail($settings)) {
            return false;
        }

        return is_array($this->getLinkAdminMailRecipient($settings));
    }

    private function sendLinkNotificationMail($email, $toName, $subject, $html, array $settings): bool
    {
        $email = trim((string)$email);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        if (!$this->canUseLinkNotificationMail($settings)) {
            return false;
        }

        $siteTitle = trim((string)$this->options->title);
        if ($siteTitle === '') {
            $siteTitle = '网站';
        }

        $fromName = isset($settings['fromName']) ? trim((string)$settings['fromName']) : '';
        if ($fromName === '') {
            $fromName = $siteTitle;
        }

        try {
            $settings['fromName'] = $fromName;
            $mail = Enhancement_MailHelper::createMailer($settings);
            $mail->addAddress($email, trim((string)$toName));
            $mail->Subject = (string)$subject;
            $mail->Body = (string)$html;

            return (bool)$mail->send();
        } catch (Throwable $e) {
            return false;
        }
    }

    private function sendLinkSubmissionAdminMail(array $link, array $settings): bool
    {
        if (!$this->canSendLinkSubmitAdminMail($settings)) {
            return false;
        }

        $recipient = $this->getLinkAdminMailRecipient($settings);

        $siteTitle = trim((string)$this->options->title);
        if ($siteTitle === '') {
            $siteTitle = '网站';
        }
        $siteUrl = trim((string)$this->options->siteUrl);
        $reviewUrl = Typecho_Common::url('extending.php?panel=Enhancement%2Fmanage-enhancement.php', $this->options->adminUrl);

        $linkName = isset($link['name']) ? trim((string)$link['name']) : '';
        $linkUrl = isset($link['url']) ? trim((string)$link['url']) : '';
        $linkEmail = isset($link['email']) ? trim((string)$link['email']) : '';
        $linkDescription = isset($link['description']) ? trim((string)$link['description']) : '';
        $submittedAt = date('Y-m-d H:i:s');

        $safeSiteTitle = htmlspecialchars($siteTitle, ENT_QUOTES, 'UTF-8');
        $safeLinkName = htmlspecialchars($linkName !== '' ? $linkName : '-', ENT_QUOTES, 'UTF-8');
        $safeLinkUrl = htmlspecialchars($linkUrl !== '' ? $linkUrl : '-', ENT_QUOTES, 'UTF-8');
        $safeLinkEmail = htmlspecialchars($linkEmail !== '' ? $linkEmail : '-', ENT_QUOTES, 'UTF-8');
        $safeSubmittedAt = htmlspecialchars($submittedAt, ENT_QUOTES, 'UTF-8');
        $safeReviewUrl = htmlspecialchars($reviewUrl, ENT_QUOTES, 'UTF-8');

        $html = '<p>您好，<strong>' . $safeSiteTitle . '</strong> 收到一条新的友情链接申请，请及时审核。</p>'
            . '<p>友链名称：' . $safeLinkName
            . '<br>友链地址：' . $safeLinkUrl
            . '<br>申请邮箱：' . $safeLinkEmail
            . '<br>提交时间：' . $safeSubmittedAt . '</p>';

        if ($linkDescription !== '') {
            $html .= '<p>网站描述：' . nl2br(htmlspecialchars($linkDescription, ENT_QUOTES, 'UTF-8')) . '</p>';
        }

        $html .= '<p>审核地址：<a href="' . $safeReviewUrl . '" target="_blank" rel="noopener noreferrer">' . $safeReviewUrl . '</a></p>';
        if ($siteUrl !== '') {
            $safeSiteUrl = htmlspecialchars($siteUrl, ENT_QUOTES, 'UTF-8');
            $html .= '<p>站点地址：<a href="' . $safeSiteUrl . '" target="_blank" rel="noopener noreferrer">' . $safeSiteUrl . '</a></p>';
        }

        return $this->sendLinkNotificationMail(
            $recipient['email'],
            $recipient['name'],
            '新的友情链接申请待审核 - ' . $siteTitle,
            $html,
            $settings
        );
    }

    private function canSendLinkApprovalMail(array $settings): bool
    {
        $enableLinkApprovalMail = isset($settings['enable_link_approval_mail_notifier'])
            ? trim((string)$settings['enable_link_approval_mail_notifier'])
            : '1';
        if ($enableLinkApprovalMail !== '1') {
            return false;
        }

        return $this->canUseLinkNotificationMail($settings);
    }

    private function sendLinkApprovalMail(array $link, ?array $settings = null): bool
    {
        $email = isset($link['email']) ? trim((string)$link['email']) : '';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        if ($settings === null) {
            $settings = $this->collectPluginSettings();
        }

        if (!$this->canSendLinkApprovalMail($settings)) {
            return false;
        }

        $siteTitle = trim((string)$this->options->title);
        if ($siteTitle === '') {
            $siteTitle = '网站';
        }
        $siteUrl = trim((string)$this->options->siteUrl);

        $linkName = isset($link['name']) ? trim((string)$link['name']) : '';
        $linkUrl = isset($link['url']) ? trim((string)$link['url']) : '';
        $toName = $linkName !== '' ? $linkName : $email;

        $safeSiteTitle = htmlspecialchars($siteTitle, ENT_QUOTES, 'UTF-8');
        $safeSiteUrl = htmlspecialchars($siteUrl, ENT_QUOTES, 'UTF-8');
        $safeLinkName = htmlspecialchars($linkName !== '' ? $linkName : '-', ENT_QUOTES, 'UTF-8');
        $safeLinkUrl = htmlspecialchars($linkUrl !== '' ? $linkUrl : '-', ENT_QUOTES, 'UTF-8');
        $subject = '您的友情链接申请已审核通过 - ' . $siteTitle;
        $html = '<p>您好，您在 <strong>' . $safeSiteTitle . '</strong> 提交的友情链接已审核通过。</p>'
            . '<p>友链名称：' . $safeLinkName . '<br>友链地址：' . $safeLinkUrl . '</p>'
            . '<p>站点地址：<a href="' . $safeSiteUrl . '" target="_blank" rel="noopener noreferrer">' . $safeSiteUrl . '</a></p>'
            . '<p>感谢支持。</p>';

        return $this->sendLinkNotificationMail($email, $toName, $subject, $html, $settings);
    }

    public function insertEnhancement()
    {
        if (Enhancement_Plugin::form('insert')->validate()) {
            $this->response->goBack();
        }
        /** 取出数据 */
        $item = $this->request->from('email', 'image', 'url', 'state');

        /** 过滤XSS */
        $item['name'] = $this->request->filter('xss')->name;
        $item['sort'] = $this->request->filter('xss')->sort;
        $item['description'] = $this->request->filter('xss')->description;
        $item['user'] = $this->request->filter('xss')->user;

        $orderCol = $this->quotedOrderColumn();
        $maxOrder = $this->db->fetchObject(
            $this->db->select(array('MAX(' . $orderCol . ')' => 'maxOrder'))->from($this->prefix . 'links')
        )->maxOrder;
        $item['order'] = intval($maxOrder) + 1;

        /** 插入数据 */
        $item_lid = $this->db->query($this->db->insert($this->prefix . 'links')->rows($item));

        /** 设置高亮 */
        $this->widget('Widget_Notice')->highlight('enhancement-' . $item_lid);

        /** 提示信息 */
        $this->widget('Widget_Notice')->set(_t(
            '友链 <a href="%s">%s</a> 已经被增加',
            htmlspecialchars((string)$item['url'], ENT_QUOTES, 'UTF-8'),
            htmlspecialchars((string)$item['name'], ENT_QUOTES, 'UTF-8')
        ), null, 'success');

        /** 转向原页 */
        $this->response->redirect(Typecho_Common::url('extending.php?panel=Enhancement%2Fmanage-enhancement.php', $this->options->adminUrl));
    }

    public function submitEnhancement()
    {
        if (Enhancement_Plugin::publicForm()->validate()) {
            $this->response->goBack();
        }

        $honeypot = trim((string)$this->request->get('homepage'));
        if ($honeypot !== '') {
            $this->denySubmission(_t('提交失败，请重试'), 400);
            return;
        }

        $retryAfter = 0;
        try {
            if (!$this->checkSubmitRateLimit($retryAfter)) {
                $this->denySubmission(_t('提交过于频繁，请稍后再试'), 429, $retryAfter);
                return;
            }
        } catch (RuntimeException $error) {
            $this->denySubmission(_t('友链申请暂时不可用，请稍后重试'), 503);
            return;
        }

        if (Enhancement_Plugin::turnstileEnabled()) {
            $turnstileToken = $this->request->get('cf-turnstile-response');
            $verify = Enhancement_Plugin::turnstileVerify($turnstileToken, $this->request->getIp());
            if (empty($verify['success'])) {
                $message = isset($verify['message']) ? (string)$verify['message'] : _t('人机验证失败');
                $this->denySubmission($message, 403);
                return;
            }
        }

        /** 取出数据 */
        $item = $this->request->from('email', 'image', 'url');

        /** 过滤XSS */
        $item['name'] = $this->request->filter('xss')->name;
        $item['sort'] = '';
        $item['description'] = $this->request->filter('xss')->description;
        $item['user'] = '';
        $item = $this->sanitizePublicLinkItem($item);

        if (!Enhancement_Plugin::validateHttpUrl($item['url'])) {
            $this->denySubmission(_t('友链地址仅支持 http:// 或 https://'));
            return;
        }
        if (!Enhancement_Plugin::validateOptionalHttpUrl($item['image'])) {
            $this->denySubmission(_t('友链图片仅支持 http:// 或 https://'));
            return;
        }

        $exists = $this->findExistingLinkByUrl($item['url']);
        if ($exists) {
            $message = ((string)$exists['state'] === '1')
                ? _t('该友链已存在，无需重复提交')
                : _t('该友链已提交，正在审核中');

            if ($this->request->isAjax()) {
                $this->response->throwJson(array(
                    'success' => true,
                    'message' => $message,
                    'duplicate' => true,
                    'lid' => (int)$exists['lid']
                ));
            } else {
                $this->widget('Widget_Notice')->set($message, null, 'notice');
                $this->response->goBack('?enhancement_submitted=1');
            }
            return;
        }

        $orderCol = $this->quotedOrderColumn();
        $maxOrder = $this->db->fetchObject(
            $this->db->select(array('MAX(' . $orderCol . ')' => 'maxOrder'))->from($this->prefix . 'links')
        )->maxOrder;
        $item['order'] = intval($maxOrder) + 1;
        $item['state'] = '0';

        /** 插入数据 */
        $item_lid = $this->db->query($this->db->insert($this->prefix . 'links')->rows($item));

        $this->sendLinkSubmissionAdminMail($item, $this->collectPluginSettings());
        Enhancement_Plugin::notifyLinkSubmissionByQQ(array_merge($item, array('lid' => (int)$item_lid)));

        if ($this->request->isAjax()) {
            $this->response->throwJson(array(
                'success' => true,
                'message' => _t('提交成功，等待审核'),
                'lid' => $item_lid
            ));
        } else {
            $this->response->goBack('?enhancement_submitted=1');
        }
    }

    public function updateEnhancement()
    {
        if (Enhancement_Plugin::form('update')->validate()) {
            $this->response->goBack();
        }

        /** 取出数据 */
        $item = $this->request->from('email', 'image', 'url', 'state');
        $item_lid = intval($this->request->get('lid'));
        $before = $this->getLinkByLid($item_lid);

        /** 过滤XSS */
        $item['name'] = $this->request->filter('xss')->name;
        $item['sort'] = $this->request->filter('xss')->sort;
        $item['description'] = $this->request->filter('xss')->description;
        $item['user'] = $this->request->filter('xss')->user;

        /** 更新数据 */
        $updated = $this->db->query($this->db->update($this->prefix . 'links')->rows($item)->where('lid = ?', $item_lid));

        $oldState = is_array($before) && isset($before['state']) ? trim((string)$before['state']) : '';
        $newState = isset($item['state']) ? trim((string)$item['state']) : '';
        if ($updated && $oldState !== '1' && $newState === '1') {
            $notifyLink = array(
                'name' => isset($item['name']) ? (string)$item['name'] : (is_array($before) && isset($before['name']) ? (string)$before['name'] : ''),
                'url' => isset($item['url']) ? (string)$item['url'] : (is_array($before) && isset($before['url']) ? (string)$before['url'] : ''),
                'email' => isset($item['email']) ? (string)$item['email'] : (is_array($before) && isset($before['email']) ? (string)$before['email'] : '')
            );
            $this->sendLinkApprovalMail($notifyLink);
        }

        /** 设置高亮 */
        $this->widget('Widget_Notice')->highlight('enhancement-' . $item_lid);

        /** 提示信息 */
        $this->widget('Widget_Notice')->set(_t(
            '友链 <a href="%s">%s</a> 已经被更新',
            htmlspecialchars((string)$item['url'], ENT_QUOTES, 'UTF-8'),
            htmlspecialchars((string)$item['name'], ENT_QUOTES, 'UTF-8')
        ), null, 'success');

        /** 转向原页 */
        $this->response->redirect(Typecho_Common::url('extending.php?panel=Enhancement%2Fmanage-enhancement.php', $this->options->adminUrl));
    }

    public function deleteEnhancement()
    {
        $lids = $this->request->filter('int')->getArray('lid');
        $deleteCount = 0;
        if ($lids && is_array($lids)) {
            foreach ($lids as $lid) {
                if ($this->db->query($this->db->delete($this->prefix . 'links')->where('lid = ?', $lid))) {
                    $deleteCount++;
                }
            }
        }
        /** 提示信息 */
        $this->widget('Widget_Notice')->set(
            $deleteCount > 0 ? _t('记录已经删除') : _t('没有记录被删除'),
            null,
            $deleteCount > 0 ? 'success' : 'notice'
        );

        /** 转向原页 */
        $this->response->redirect(Typecho_Common::url('extending.php?panel=Enhancement%2Fmanage-enhancement.php', $this->options->adminUrl));
    }

    public function approveEnhancement()
    {
        $lids = $this->request->filter('int')->getArray('lid');
        $approveCount = 0;
        $pluginSettings = $this->collectPluginSettings();
        $canSendMail = $this->canSendLinkApprovalMail($pluginSettings);
        if ($lids && is_array($lids)) {
            foreach ($lids as $lid) {
                $current = $this->getLinkByLid($lid);
                $wasApproved = is_array($current) && isset($current['state']) && trim((string)$current['state']) === '1';

                if ($this->db->query($this->db->update($this->prefix . 'links')->rows(array('state' => '1'))->where('lid = ?', $lid))) {
                    $approveCount++;
                    if ($canSendMail && !$wasApproved && is_array($current)) {
                        $this->sendLinkApprovalMail($current, $pluginSettings);
                    }
                }
            }
        }
        /** 提示信息 */
        $this->widget('Widget_Notice')->set(
            $approveCount > 0 ? _t('已通过审核') : _t('没有记录被通过'),
            null,
            $approveCount > 0 ? 'success' : 'notice'
        );

        /** 转向原页 */
        $this->response->redirect(Typecho_Common::url('extending.php?panel=Enhancement%2Fmanage-enhancement.php', $this->options->adminUrl));
    }

    public function rejectEnhancement()
    {
        $lids = $this->request->filter('int')->getArray('lid');
        $rejectCount = 0;
        if ($lids && is_array($lids)) {
            foreach ($lids as $lid) {
                if ($this->db->query($this->db->update($this->prefix . 'links')->rows(array('state' => '0'))->where('lid = ?', $lid))) {
                    $rejectCount++;
                }
            }
        }
        /** 提示信息 */
        $this->widget('Widget_Notice')->set(
            $rejectCount > 0 ? _t('已驳回') : _t('没有记录被驳回'),
            null,
            $rejectCount > 0 ? 'success' : 'notice'
        );

        /** 转向原页 */
        $this->response->redirect(Typecho_Common::url('extending.php?panel=Enhancement%2Fmanage-enhancement.php', $this->options->adminUrl));
    }

    public function sortEnhancement()
    {
        $items = $this->request->filter('int')->getArray('lid');
        if ($items && is_array($items)) {
            foreach ($items as $sort => $lid) {
                $this->db->query($this->db->update($this->prefix . 'links')->rows(array('order' => $sort + 1))->where('lid = ?', $lid));
            }
        }
    }

    public function emailLogo()
    {
        /* 邮箱头像解API接口 by 懵仙兔兔 */
        $type = $this->request->type;
        $email = trim((string)$this->request->email);

        if ($email == null || $email == '') {
            $this->response->throwJson('请提交邮箱链接 [email=abc@abc.com]');
            exit;
        } else if ($type == null || $type == '' || ($type != 'txt' && $type != 'json')) {
            $this->response->throwJson('请提交type类型 [type=txt, type=json]');
            exit;
        } else {
            $lower = strtolower($email);
            $qqNumber = null;
            if (is_numeric($email)) {
                $qqNumber = $email;
            } elseif (substr($lower, -7) === '@qq.com') {
                $qqNumber = substr($lower, 0, -7);
            }

            if ($qqNumber !== null && is_numeric($qqNumber) && strlen($qqNumber) < 11 && strlen($qqNumber) > 4) {
                $context = stream_context_create(array(
                    'http' => array('timeout' => 5, 'follow_location' => 0),
                    'ssl' => array('verify_peer' => true, 'verify_peer_name' => true)
                ));
                $geturl = 'https://s.p.qq.com/pub/get_face?img_type=3&uin=' . $qqNumber;
                $headers = @get_headers($geturl, true, $context);
                if (is_array($headers) && !empty($headers['Location'])) {
                    $loc = is_array($headers['Location']) ? end($headers['Location']) : $headers['Location'];
                    $g = str_replace('http:', 'https:', (string)$loc);
                } else {
                    $g = 'https://q.qlogo.cn/g?b=qq&nk=' . $qqNumber . '&s=100';
                }
            } else {
                $g = Enhancement_Plugin::buildAvatarUrl($email, 100, null);
            }
            $r = array('url' => $g);
            if ($type == 'txt') {
                $this->response->throwJson($g);
                exit;
            } else if ($type == 'json') {
                $this->response->throwJson($r);
                exit;
            }
        }
    }

    private function momentsRedirectUrl(): string
    {
        $query = array(
            'panel' => 'Enhancement/manage-moments.php'
        );

        $status = strtolower(trim((string)$this->request->get('return_status', '')));
        if (in_array($status, array('public', 'private'), true)) {
            $query['status'] = $status;
        }

        $source = strtolower(trim((string)$this->request->get('return_source', '')));
        if (in_array($source, array('web', 'mobile', 'api', 'qq', 'weixin'), true)) {
            $query['source'] = $source;
        }

        $tag = trim((string)$this->request->get('return_tag', ''));
        if ($tag !== '' && Typecho_Common::strLen($tag) <= 64) {
            $query['tag'] = $tag;
        }

        $sort = strtolower(trim((string)$this->request->get('return_sort', '')));
        if (in_array($sort, array('oldest', 'likes'), true)) {
            $query['sort'] = $sort;
        }

        $keywords = trim((string)$this->request->get('return_keywords', ''));
        if ($keywords !== '' && Typecho_Common::strLen($keywords) <= 120) {
            $query['keywords'] = $keywords;
        }

        $page = intval($this->request->get('return_page', 0));
        if ($page > 1) {
            $query['page'] = $page;
        }

        return Typecho_Common::url('extending.php?' . http_build_query($query), $this->options->adminUrl);
    }

    private function buildMomentPayload($includeSource = false, $includeCreated = false, ?array $existing = null)
    {
        $moment = array();
        $rawContent = trim((string)$this->request->get('content'));
        $moment['status'] = Enhancement_Plugin::normalizeMomentStatus($this->request->get('status'), 'public');
        $moment['latitude'] = Enhancement_Plugin::normalizeMomentLatitude($this->request->get('latitude'));
        $moment['longitude'] = Enhancement_Plugin::normalizeMomentLongitude($this->request->get('longitude'));

        if ($moment['latitude'] === null || $moment['longitude'] === null) {
            $moment['latitude'] = null;
            $moment['longitude'] = null;
        }

        $moment['location_address'] = Enhancement_Plugin::normalizeMomentLocationAddress($this->request->filter('xss')->location_address);

        if ($includeSource) {
            $moment['source'] = Enhancement_Plugin::detectMomentSourceByUserAgent($this->request->getServer('HTTP_USER_AGENT'));
        }

        $timezoneOffset = (int)$this->options->timezone;
        $createdRaw = trim((string)$this->request->get('created', ''));
        $parsedCreated = $createdRaw !== '' ? Enhancement_MomentsHelper::parseTimestamp($createdRaw, $timezoneOffset) : null;
        if ($includeCreated) {
            $moment['created'] = $parsedCreated !== null ? $parsedCreated : $this->options->time;
        } elseif ($parsedCreated !== null) {
            $existingCreated = is_array($existing) && isset($existing['created']) && is_numeric($existing['created'])
                ? intval($existing['created'])
                : 0;
            $existingFormatted = $existingCreated > 0
                ? Enhancement_MomentsHelper::formatDateTimeLocal($existingCreated, $timezoneOffset)
                : '';
            if ($existingFormatted === '' || $createdRaw !== $existingFormatted) {
                $moment['created'] = $parsedCreated;
            }
        }

        $mediaValid = true;
        $submittedMedia = Enhancement_MomentsHelper::parseMedia($this->request->get('media'), true, $mediaValid);
        $cleanedContent = $rawContent;
        $extractedRaw = Enhancement_Plugin::extractMediaFromContent($rawContent, $cleanedContent);
        $extractedMedia = array();
        foreach ($extractedRaw as $item) {
            $url = is_array($item) && isset($item['url']) ? trim((string)$item['url']) : '';
            if ($url !== '' && Enhancement_MomentsHelper::isSafeMediaUrl($url, true)) {
                $extractedMedia[] = array(
                    'type' => Enhancement_MomentsHelper::detectMediaTypeByUrl($url, isset($item['type']) ? (string)$item['type'] : ''),
                    'url' => $url
                );
            }
        }
        $mergedMedia = Enhancement_MomentsHelper::mergeMedia($submittedMedia, $extractedMedia);

        if ($cleanedContent === '' && !empty($mergedMedia)) {
            $cleanedContent = Enhancement_MomentsHelper::imageFallbackText();
        }
        $moment['content'] = $cleanedContent;
        $moment['media'] = Enhancement_MomentsHelper::encodeMedia($mergedMedia);

        $rawTags = (string)$this->request->filter('xss')->tags;
        $tagsList = Enhancement_MomentsHelper::parseTags($rawTags);
        if (empty($tagsList) && $includeCreated) {
            $tagsList = Enhancement_MomentsHelper::extractHashtagsFromContent($cleanedContent);
        }
        $moment['tags'] = Enhancement_MomentsHelper::encodeTags($tagsList, 200);

        return $moment;
    }

    public function insertMoment()
    {
        if (Enhancement_Plugin::momentsForm('insert')->validate()) {
            $this->response->goBack();
        }

        Enhancement_Plugin::ensureMomentsTable();

        $moment = $this->buildMomentPayload(true, true);

        try {
            $mid = $this->db->query($this->db->insert($this->prefix . 'moments')->rows($moment));
        } catch (Exception $e) {
            $this->widget('Widget_Notice')->set(_t('瞬间发布失败，可能是数据表不存在'), null, 'error');
            $this->response->goBack();
        }

        $this->widget('Widget_Notice')->highlight('moment-' . $mid);
        $this->widget('Widget_Notice')->set(_t('瞬间已发布'), null, 'success');
        $this->response->redirect($this->momentsRedirectUrl());
    }

    public function updateMoment()
    {
        if (Enhancement_Plugin::momentsForm('update')->validate()) {
            $this->response->goBack();
        }

        Enhancement_Plugin::ensureMomentsTable();

        $mid = intval($this->request->get('mid'));
        $existing = $this->db->fetchRow(
            $this->db->select('mid', 'created')
                ->from($this->prefix . 'moments')
                ->where('mid = ?', $mid)
                ->limit(1)
        );
        $moment = $this->buildMomentPayload(false, false, is_array($existing) ? $existing : null);

        try {
            $this->db->query($this->db->update($this->prefix . 'moments')->rows($moment)->where('mid = ?', $mid));
            if (
                is_array($existing)
                && isset($moment['created'], $existing['created'])
                && intval($moment['created']) !== intval($existing['created'])
            ) {
                try {
                    $this->db->query(
                        $this->db->update($this->prefix . 'moments_comments')
                            ->rows(array('moment_created' => intval($moment['created'])))
                            ->where('mid = ?', $mid)
                            ->where('moment_created = ?', intval($existing['created']))
                    );
                } catch (Exception $e) {
                    // Ignore when moments_comments mapping table is absent.
                }
            }
        } catch (Exception $e) {
            $this->widget('Widget_Notice')->set(_t('瞬间更新失败，可能是数据表不存在'), null, 'error');
            $this->response->goBack();
        }

        $this->widget('Widget_Notice')->highlight('moment-' . $mid);
        $this->widget('Widget_Notice')->set(_t('瞬间已更新'), null, 'success');
        $this->response->redirect($this->momentsRedirectUrl());
    }

    public function updateMomentStatus($targetStatus = null)
    {
        Enhancement_Plugin::ensureMomentsTable();

        $mids = $this->request->filter('int')->getArray('mid');
        if (empty($mids)) {
            $singleMid = intval($this->request->get('mid', 0));
            if ($singleMid > 0) {
                $mids = array($singleMid);
            }
        }

        $cleanMids = array();
        foreach ((array)$mids as $mid) {
            $mid = intval($mid);
            if ($mid > 0) {
                $cleanMids[$mid] = $mid;
            }
        }

        $updatedCount = 0;
        $lastStatus = '';
        if (!empty($cleanMids)) {
            foreach ($cleanMids as $mid) {
                try {
                    if ($targetStatus === null) {
                        $row = $this->db->fetchRow(
                            $this->db->select('status')
                                ->from($this->prefix . 'moments')
                                ->where('mid = ?', $mid)
                                ->limit(1)
                        );
                        if (!$row) {
                            continue;
                        }
                        $current = Enhancement_Plugin::normalizeMomentStatus(isset($row['status']) ? $row['status'] : '', 'public');
                        $nextStatus = $current === 'private' ? 'public' : 'private';
                    } else {
                        $nextStatus = Enhancement_Plugin::normalizeMomentStatus($targetStatus, 'public');
                    }

                    $this->db->query(
                        $this->db->update($this->prefix . 'moments')
                            ->rows(array('status' => $nextStatus))
                            ->where('mid = ?', $mid)
                    );
                    $updatedCount++;
                    $lastStatus = $nextStatus;
                } catch (Exception $e) {
                    // Continue processing remaining records.
                }
            }
        }

        if ($this->shouldUseJsonUploadResponse() || $this->request->isAjax()) {
            $this->response->throwJson(array(
                'success' => $updatedCount > 0,
                'updated' => $updatedCount,
                'status' => $lastStatus,
                'message' => $updatedCount > 0
                    ? ($lastStatus === 'private' ? _t('已设为私密') : _t('已设为公开'))
                    : _t('未更新任何瞬间状态')
            ));
            return;
        }

        if ($updatedCount > 0) {
            $label = $targetStatus === 'private'
                ? _t('已将 %d 条瞬间设为私密', $updatedCount)
                : ($targetStatus === 'public'
                    ? _t('已将 %d 条瞬间设为公开', $updatedCount)
                    : ($lastStatus === 'private' ? _t('瞬间已设为私密') : _t('瞬间已设为公开')));
            $this->widget('Widget_Notice')->set($label, null, 'success');
        } else {
            $this->widget('Widget_Notice')->set(_t('没有瞬间状态被更新'), null, 'notice');
        }

        $this->response->redirect($this->momentsRedirectUrl());
    }

    public function uploadMomentMedia()
    {
        if (!$this->request->isPost()) {
            $this->response->setStatus(405);
            $this->response->setHeader('Allow', 'POST');
            $this->response->throwJson(array('success' => false, 'message' => _t('请使用 POST 请求上传图片')));
            return;
        }

        $file = null;
        if (isset($_FILES['file']) && is_array($_FILES['file'])) {
            $file = $_FILES['file'];
        } elseif (isset($_FILES['image']) && is_array($_FILES['image'])) {
            $file = $_FILES['image'];
        }

        if (!is_array($file)) {
            $this->response->setStatus(400);
            $this->response->throwJson(array('success' => false, 'message' => _t('请选择要上传的图片')));
            return;
        }

        $tmpName = isset($file['tmp_name']) ? (string)$file['tmp_name'] : '';
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            $this->response->setStatus(400);
            $this->response->throwJson(array('success' => false, 'message' => _t('无效的上传文件')));
            return;
        }

        try {
            $item = Enhancement_MomentsHelper::storeUploadedImage($file);
            $this->response->throwJson(array(
                'success' => true,
                'item' => $item,
                'url' => $item['url']
            ));
        } catch (Throwable $e) {
            $this->response->setStatus(400);
            $this->response->throwJson(array(
                'success' => false,
                'message' => $e->getMessage() ?: _t('图片上传失败')
            ));
        }
    }

    public function deleteMoment()
    {
        $mids = $this->request->filter('int')->getArray('mid');
        if (empty($mids)) {
            $singleMid = intval($this->request->get('mid', 0));
            if ($singleMid > 0) {
                $mids = array($singleMid);
            }
        }
        $deleteCount = 0;
        if ($mids && is_array($mids)) {
            foreach ($mids as $mid) {
                $mid = intval($mid);
                if ($mid <= 0) {
                    continue;
                }
                try {
                    if ($this->db->query($this->db->delete($this->prefix . 'moments')->where('mid = ?', $mid))) {
                        $deleteCount++;
                        try {
                            $this->db->query($this->db->delete($this->prefix . 'moments_comments')->where('mid = ?', $mid));
                        } catch (Exception $e) {
                            // ignore when moments_comments table is absent
                        }
                    }
                } catch (Exception $e) {
                    // ignore delete errors
                }
            }
        }
        $this->widget('Widget_Notice')->set(
            $deleteCount > 0 ? _t('已删除 %d 条瞬间', $deleteCount) : _t('没有瞬间被删除'),
            null,
            $deleteCount > 0 ? 'success' : 'notice'
        );
        $this->response->redirect($this->momentsRedirectUrl());
    }

    public function batchGenerateAiSummary()
    {
        $redirectQuery = array(
            'panel' => 'Enhancement/manage-ai-summary.php'
        );
        $status = trim((string)$this->request->get('status'));
        if (in_array($status, array('publish', 'private', 'waiting', 'hidden'), true)) {
            $redirectQuery['status'] = $status;
        }
        $redirectPage = intval($this->request->get('page'));
        if ($redirectPage > 1) {
            $redirectQuery['page'] = $redirectPage;
        }
        $redirect = Typecho_Common::url('extending.php?' . http_build_query($redirectQuery), $this->options->adminUrl);

        if (!Enhancement_Plugin::aiSummaryEnabled()) {
            $this->widget('Widget_Notice')->set(_t('AI 摘要功能未启用，请先在插件设置中开启'), null, 'notice');
            $this->response->redirect($redirect);
            return;
        }

        $cids = $this->request->filter('int')->getArray('cid');
        $cleanCids = array();
        if (is_array($cids)) {
            foreach ($cids as $cid) {
                $cid = intval($cid);
                if ($cid > 0 && !in_array($cid, $cleanCids, true)) {
                    $cleanCids[] = $cid;
                }
            }
        }

        if (empty($cleanCids)) {
            $this->widget('Widget_Notice')->set(_t('请先选择需要生成摘要的文章'), null, 'notice');
            $this->response->redirect($redirect);
            return;
        }

        $force = $this->request->get('force') == '1';
        $posts = $this->db->fetchAll(
            $this->db->select('cid', 'title', 'text')
                ->from('table.contents')
                ->where('type = ?', 'post')
                ->where('cid IN ?', $cleanCids)
                ->order('created', Typecho_Db::SORT_DESC)
        );

        if (!is_array($posts) || empty($posts)) {
            $this->widget('Widget_Notice')->set(_t('未找到可处理的文章'), null, 'notice');
            $this->response->redirect($redirect);
            return;
        }

        if (count($posts) > 50) {
            $posts = array_slice($posts, 0, 50);
        }
        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }
        if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) {
            @session_write_close();
        }

        $generated = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($posts as $post) {
            $cid = isset($post['cid']) ? intval($post['cid']) : 0;
            if ($cid <= 0) {
                $failed++;
                continue;
            }

            $edit = (object) array(
                'cid' => $cid,
                'title' => isset($post['title']) ? (string)$post['title'] : '',
                'text' => isset($post['text']) ? (string)$post['text'] : '',
            );

            $result = Enhancement_Plugin::autoGeneratePostSummary($post, $edit, $force);
            $status = is_array($result) && isset($result['status']) ? (string)$result['status'] : 'skipped';
            if ($status === 'generated') {
                $generated++;
            } elseif ($status === 'error') {
                $failed++;
            } else {
                $skipped++;
            }
        }

        $message = _t('AI摘要批量处理完成：生成 %d 篇，跳过 %d 篇，失败 %d 篇', $generated, $skipped, $failed);
        $level = 'success';
        if ($generated <= 0 && $failed > 0) {
            $level = 'error';
        } elseif ($failed > 0 || $generated <= 0) {
            $level = 'notice';
        }

        $this->widget('Widget_Notice')->set($message, null, $level);
        $this->response->redirect($redirect);
    }

    public function previewAiSlug()
    {
        $title = trim((string)$this->request->get('title'));
        $cid = intval($this->request->get('cid'));

        if ($title === '') {
            $this->response->throwJson(array(
                'success' => false,
                'message' => _t('标题不能为空')
            ));
            return;
        }

        $result = Enhancement_Plugin::previewAiSlug($title, $cid);

        $this->response->throwJson(array(
            'success' => !empty($result['success']),
            'slug' => isset($result['slug']) ? (string)$result['slug'] : '',
            'message' => isset($result['message']) ? (string)$result['message'] : ''
        ));
    }

    public function resolveAttachmentUrls()
    {
        $cidList = $this->request->getArray('cid');
        if (empty($cidList)) {
            $rawCid = trim((string)$this->request->get('cid'));
            if ($rawCid !== '') {
                $cidList = preg_split('/\s*,\s*/', $rawCid);
            }
        }

        $cleanCids = array();
        foreach ((array)$cidList as $cid) {
            $cid = intval($cid);
            if ($cid > 0) {
                $cleanCids[$cid] = $cid;
            }
        }

        if (empty($cleanCids)) {
            $this->response->throwJson(array(
                'success' => true,
                'urls' => array()
            ));
            return;
        }

        $rows = $this->db->fetchAll(
            $this->db->select('cid', 'text')
                ->from('table.contents')
                ->where('type = ?', 'attachment')
                ->where('cid IN ?', array_values($cleanCids))
        );

        $urls = array();
        foreach ((array)$rows as $row) {
            $content = json_decode(isset($row['text']) ? (string)$row['text'] : '', true);
            if (!is_array($content) || empty($content)) {
                continue;
            }

            $url = Enhancement_Plugin::resolveAttachmentUrl($content);
            if ($url !== '') {
                $urls[(string)intval($row['cid'])] = $url;
            }
        }

        $this->response->throwJson(array(
            'success' => true,
            'urls' => $urls
        ));
    }

    public function goRedirect()
    {
        require_once __DIR__ . '/Go/Renderer.php';
        Enhancement_Go_Renderer::respond($this->request->get('target'), $this->response, true);
    }

    public function refreshFriendPosts()
    {
        if (!$this->request->isPost()) {
            $this->response->setStatus(405);
            $this->response->setHeader('Allow', 'POST');
            $this->response->throwJson(array('success' => false, 'message' => _t('请使用 POST 请求。')));
            return;
        }
        $requestedLid = $this->request->get('lid');
        $lid = is_scalar($requestedLid) && preg_match('/^\d+$/D', (string)$requestedLid) ? (int)$requestedLid : 0;
        if ($lid <= 0) {
            $this->response->setStatus(400);
            $this->response->throwJson(array('success' => false, 'message' => _t('请选择要刷新的友链。')));
            return;
        }
        try {
            $result = Enhancement_FriendPostsHelper::refresh(1, $lid);
            $result = array_merge(Enhancement_FriendPostsHelper::status(), $result);
        } catch (Throwable $error) {
            $this->response->setStatus(500);
            $result = array('success' => false, 'message' => _t('朋友文章刷新失败，请检查缓存目录权限与订阅设置。'));
        }
        $this->response->throwJson($result);
    }

    private function isValidAdminSecurityToken($security, $token)
    {
        $token = trim((string)$token);
        if ($token === '' || !is_object($security) || !method_exists($security, 'getToken')) {
            return false;
        }

        $candidates = array();
        $referer = trim((string)$this->request->getReferer());
        if ($referer !== '') {
            $candidates[] = $referer;
            if (stripos($referer, 'https://') === 0) {
                $candidates[] = 'http://' . substr($referer, 8);
            } elseif (stripos($referer, 'http://') === 0) {
                $candidates[] = 'https://' . substr($referer, 7);
            }
        }

        if (is_object($this->options) && isset($this->options->adminUrl)) {
            $panelPaths = array(
                'options-plugin.php?config=Enhancement',
                'extending.php?panel=Enhancement%2Fmanage-upload.php',
                'extending.php?panel=Enhancement/manage-upload.php'
            );
            foreach ($panelPaths as $panelPath) {
                $panelUrl = Typecho_Common::url($panelPath, (string)$this->options->adminUrl);
                if ($panelUrl === '') {
                    continue;
                }
                $candidates[] = $panelUrl;
                if (stripos($panelUrl, 'https://') === 0) {
                    $candidates[] = 'http://' . substr($panelUrl, 8);
                } elseif (stripos($panelUrl, 'http://') === 0) {
                    $candidates[] = 'https://' . substr($panelUrl, 7);
                }
            }
        }

        foreach (array_unique($candidates) as $candidate) {
            $expected = (string)$security->getToken($candidate);
            if ($expected !== '' && hash_equals($expected, $token)) {
                return true;
            }
        }

        return false;
    }

    private function protectRequest($requireAdministrator = false)
    {
        $isAjax = $this->request->isAjax();

        if ($requireAdministrator && $isAjax) {
            if (!Typecho_Widget::widget('Widget_User')->pass('administrator', true)) {
                $this->actionResponse(false, _t('登录状态已失效或权限不足，请刷新页面后重试。'), 403, array(), true);
                return false;
            }
            if (!$this->isValidAdminSecurityToken(Helper::security(), $this->request->get('_'))) {
                $this->actionResponse(false, _t('安全校验失败，请刷新页面后重试。'), 403, array(), true);
                return false;
            }
            return true;
        }

        if (!$requireAdministrator || !$this->isValidAdminSecurityToken(Helper::security(), $this->request->get('_'))) {
            Helper::security()->protect();
        }

        if ($requireAdministrator) {
            Typecho_Widget::widget('Widget_User')->pass('administrator');
        }

        return true;
    }

    private function dispatchRequestAction($method, $requireAdministrator = false)
    {
        if (!$this->protectRequest($requireAdministrator)) {
            return;
        }
        $this->{$method}();
    }

    public function action()
    {
        $this->db = Typecho_Db::get();
        $this->prefix = $this->db->getPrefix();
        $this->options = Typecho_Widget::widget('Widget_Options');

        if ($this->request->is('do=qq-webhook')) {
            $this->qqOfficialWebhook();
            return;
        }

        if ($this->request->is('do=bot-moments-cron')) {
            $this->botMomentsCron();
            return;
        }

        $action = $this->request->get('action');
        $pathInfo = $this->request->getPathInfo();
        $hasContent = false;
        $this->request->get('content', null, $hasContent);
        $hasMid = false;
        $this->request->get('mid', null, $hasMid);
        $hasMidArray = !empty($this->request->getArray('mid'));
        $administratorActions = array(
            'backup-settings' => 'backupPluginSettings',
            'restore-settings' => 'restorePluginSettings',
            'delete-backup' => 'deletePluginSettingsBackup',
            'qq-test-notify' => 'sendQqTestNotify',
            'qq-binding-start' => 'notificationChannelAction',
            'qq-binding-cancel' => 'notificationChannelAction',
            'qq-binding-status' => 'notificationChannelAction',
            'qq-disconnect' => 'notificationChannelAction',
            'qq-retry-replies' => 'notificationChannelAction',
            'weixin-login-start' => 'notificationChannelAction',
            'weixin-login-poll' => 'notificationChannelAction',
            'weixin-sync' => 'notificationChannelAction',
            'weixin-bind' => 'notificationChannelAction',
            'weixin-disconnect' => 'notificationChannelAction',
            'weixin-status' => 'notificationChannelAction',
            'weixin-test-notify' => 'notificationChannelAction',
            'smtp-test-mail' => 'sendSmtpTestMail',
            'qq-queue-retry' => 'retryQqNotifyQueue',
            'qq-queue-clear' => 'clearQqNotifyQueue',
            'upload-package' => 'uploadPackage',
            'delete-plugin-package' => 'deletePluginPackage',
            'delete-theme-package' => 'deleteThemePackage',
            'check-plugin-update' => 'checkPluginUpdate',
            'upgrade-plugin' => 'upgradePlugin',
            'ai-summary-batch' => 'batchGenerateAiSummary',
            'ai-slug-translate' => 'previewAiSlug',
            'refresh-friend-posts' => 'refreshFriendPosts',
            'resolve-attachment-urls' => 'resolveAttachmentUrls',
            'upload-moment-media' => 'uploadMomentMedia'
        );

        if ($action === 'enhancement-submit' || $this->request->is('do=submit')) {
            $this->dispatchRequestAction('submitEnhancement');
            return;
        }

        if ($this->request->is('do=meting-api')) {
            $this->metingApi();
            return;
        }

        foreach ($administratorActions as $requestAction => $method) {
            if ($this->request->is('do=' . $requestAction)) {
                $this->dispatchRequestAction($method, true);
                return;
            }
        }

        $isMomentsAction = ($action === 'enhancement-moments-edit')
            || (is_string($pathInfo) && strpos($pathInfo, 'enhancement-moments-edit') !== false)
            || $hasContent
            || $hasMid
            || $hasMidArray;

        if ($isMomentsAction) {
            if (!$this->protectRequest(true)) {
                return;
            }

            $this->on($this->request->is('do=insert'))->insertMoment();
            $this->on($this->request->is('do=update'))->updateMoment();
            $this->on($this->request->is('do=delete'))->deleteMoment();
            $this->on($this->request->is('do=public'))->updateMomentStatus('public');
            $this->on($this->request->is('do=private'))->updateMomentStatus('private');
            $this->on($this->request->is('do=toggle-status'))->updateMomentStatus(null);
            $this->response->redirect($this->momentsRedirectUrl());
            return;
        }

        if (!$this->protectRequest(true)) {
            return;
        }

        $this->on($this->request->is('do=insert'))->insertEnhancement();
        $this->on($this->request->is('do=update'))->updateEnhancement();
        $this->on($this->request->is('do=delete'))->deleteEnhancement();
        $this->on($this->request->is('do=approve'))->approveEnhancement();
        $this->on($this->request->is('do=reject'))->rejectEnhancement();
        $this->on($this->request->is('do=sort'))->sortEnhancement();
        $this->on($this->request->is('do=email-logo'))->emailLogo();
        $this->response->redirect($this->options->adminUrl);
    }
}
