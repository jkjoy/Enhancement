<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

/**
 * 工具类
 * 
 * @package S3Upload
 * @author jkjoy
 * @version 1.0.0
 */
class Enhancement_S3Upload_Utils
{
    /**
     * 记录日志
     * 
     * @param string $message 日志信息
     * @param string $level 日志级别 [info, warning, error]
     */
    public static function log($message, $level = 'info')
    {
        $date = date('Y-m-d H:i:s');
        $logMessage = "[{$date}] [{$level}] {$message}\n";

        $logFiles = array(
            __TYPECHO_ROOT_DIR__ . '/usr/logs/enhancement-s3upload.log',
            rtrim((string)sys_get_temp_dir(), '/\\') . '/enhancement-s3upload-' . substr(hash('sha256', __TYPECHO_ROOT_DIR__), 0, 12) . '.log'
        );

        foreach ($logFiles as $logFile) {
            $logDir = dirname($logFile);
            if (!is_dir($logDir)) {
                @mkdir($logDir, 0755, true);
            }

            if (is_dir($logDir) && is_writable($logDir) && @error_log($logMessage, 3, $logFile)) {
                return;
            }
        }

        error_log('[Enhancement S3Upload] ' . trim($logMessage));
    }

    /**
     * 获取文件MIME类型
     * 
     * @param string $file 文件路径
     * @return string
     */
    public static function getMimeType($file)
    {
        if (function_exists('mime_content_type')) {
            return mime_content_type($file);
        }
        
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $file);
            if (PHP_VERSION_ID < 80000 && is_resource($finfo)) {
                finfo_close($finfo);
            }
            return $mime;
        }
        
        return 'application/octet-stream';
    }
}
