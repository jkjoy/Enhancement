<?php

class Enhancement_CommentNotifier_TemplateHelper
{
    public static function directory($theme)
    {
        if (!is_string($theme) || !preg_match('/^[A-Za-z0-9_-]+$/D', $theme)) {
            throw new RuntimeException('邮件模板名称无效');
        }
        $base = realpath(__DIR__ . '/template');
        $path = $base . DIRECTORY_SEPARATOR . $theme;
        if ($base === false || is_link($path) || !is_dir($path) || dirname((string)realpath($path)) !== $base) {
            throw new RuntimeException('邮件模板不存在');
        }
        return $path;
    }

    public static function resolve($theme, $file, $fallback = false)
    {
        if (!is_string($file) || !preg_match('/^[A-Za-z0-9_ .-]+\.html$/Di', $file) || basename($file) !== $file) {
            throw new RuntimeException('邮件模板文件无效');
        }
        $directory = self::directory($theme);
        $path = $directory . DIRECTORY_SEPARATOR . $file;
        if (!is_file($path) && $fallback && $theme !== 'default') {
            return self::resolve('default', $file);
        }
        if (is_link($path) || !is_file($path) || dirname((string)realpath($path)) !== realpath($directory)) {
            throw new RuntimeException('邮件模板文件不存在');
        }
        return $path;
    }

    public static function read($theme, $file, $fallback = false)
    {
        $path = self::resolve($theme, $file, $fallback);
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('无法读取邮件模板');
        }
        return $content;
    }

    public static function write($theme, $file, $content)
    {
        $path = self::resolve($theme, $file);
        if (!is_string($content) || strlen($content) > 1048576) {
            throw new RuntimeException('邮件模板内容过大或格式无效');
        }
        if (file_put_contents($path, $content, LOCK_EX) !== strlen($content)) {
            throw new RuntimeException('无法保存邮件模板');
        }
    }

    public static function sendPreviewHeaders()
    {
        header("Content-Security-Policy: sandbox; default-src 'none'; img-src https: http: data:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'");
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
    }

    public static function renderPreviewBody($templateDir = 'default', $template = 'owner.html', $templateAssetUrl = '')
    {
        $content = self::read($templateDir, $template, true);
        $content = preg_replace('#<\?php#', '<!--', $content);
        $content = preg_replace('#\?>#', '-->', $content);
        $demouser = array(
            array('name' => '月宅', 'md5' => 'bf413cdf4570464b971cb6e0f0a0437a'),
            array('name' => '念', 'md5' => '138be792998aef019362d52276290752'),
            array('name' => 'Jochen', 'md5' => '076176b67617855818a00f3e5f963262'),
            array('name' => '吃猫的鱼', 'md5' => 'e2909ce0b9d612c601733aea588c0097'),
            array('name' => '清酒', 'md5' => '60dfa69a58fae040fb0feb753bef1535'),
            array('name' => '凡涛', 'md5' => 'b8f7b5a08bcba93c2c3eff7b1c5a7c32'),
        );

        $index1 = rand(0, count($demouser) - 1);
        $index2 = array_rand(array_diff_key($demouser, array($index1 => '')));
        $avatarUrl = 'https://cn.cravatar.com/avatar/' . $demouser[$index1]['md5'] . '?d=monsterid&s=40';
        $PavatarUrl = 'https://cn.cravatar.com/avatar/' . $demouser[$index2]['md5'] . '?d=monsterid&s=40';
        $assetUrl = trim((string)$templateAssetUrl);
        if ($assetUrl === '') {
            $assetUrl = './' . rawurlencode((string)$templateDir) . '/';
        }

        $search = array(
            '{title}',
            '{PostAuthor}',
            '{time}',
            '{commentText}',
            '{author}',
            '{mail}',
            '{md5}',
            '{avatar}',
            '{ip}',
            '{permalink}',
            '{siteUrl}',
            '{siteTitle}',
            '{Pname}',
            '{Ptext}',
            '{Pmail}',
            '{Pmd5}',
            '{Pavatar}',
            '{url}',
            '{manageurl}',
            '{status}',
        );
        $replace = array(
            'CommentNotifier邮件提醒插件',
            '泽泽社长',
            date('Y-m-d H:i:s'),
            '这个插件真好用！',
            $demouser[$index1]['name'],
            'bssf@qq.com',
            $demouser[$index1]['md5'],
            $avatarUrl,
            '192.168.1.1',
            'https://github.com/jrotty/CommentNotifier',
            'https://typecho.work',
            '泽泽社',
            $demouser[$index2]['name'],
            '这个插件真好用!',
            'zezeshe@foxmail.com',
            $demouser[$index2]['md5'],
            $PavatarUrl,
            $assetUrl,
            'https://typecho.work',
            '通过'
        );

        return str_replace($search, $replace, $content);
    }

    public static function renderPreviewDocument($templateDir = 'default', $template = 'owner.html', $templateAssetUrl = '')
    {
        $title = htmlspecialchars((string)$template, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $body = self::renderPreviewBody($templateDir, $template, $templateAssetUrl);
        return '<!DOCTYPE html>'
            . '<html lang="zh-CN">'
            . '<head>'
            . '<meta charset="UTF-8">'
            . '<meta name="renderer" content="webkit">'
            . '<meta name="viewport" content="width=device-width,user-scalable=no,viewport-fit=cover,initial-scale=1, maximum-scale=1">'
            . '<title>预览' . $title . '</title>'
            . '</head>'
            . '<body>' . $body . '</body>'
            . '</html>';
    }
}
