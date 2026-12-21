<?php
// This file is also accessed directly, so initialize Typecho before checking access.
if (!defined('__TYPECHO_ROOT_DIR__')) {
    $root = dirname(__DIR__, 5);
    if (!is_file($root . '/config.inc.php')) {
        http_response_code(404);
        exit;
    }
    require_once $root . '/config.inc.php';
}
Typecho_Widget::widget('Widget_Init');
$user = Typecho_Widget::widget('Widget_User');
if (!$user->hasLogin() || !$user->pass('administrator', true)) {
    Typecho_Response::getInstance()->setStatus(403);
    exit;
}
require_once dirname(__DIR__) . '/TemplateHelper.php';
$theme = isset($_GET['theme']) ? $_GET['theme'] : 'default';
$file = isset($_GET['file']) ? $_GET['file'] : 'owner.html';
try {
    Enhancement_CommentNotifier_TemplateHelper::resolve($theme, $file, true);
} catch (RuntimeException $error) {
    Typecho_Response::getInstance()->setStatus(404);
    exit;
}
Enhancement_CommentNotifier_TemplateHelper::sendPreviewHeaders();
echo Enhancement_CommentNotifier_TemplateHelper::renderPreviewDocument($theme, $file);
