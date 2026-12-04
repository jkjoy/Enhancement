<?php

require_once __DIR__ . '/ReplyAccessHelper.php';

class Enhancement_CommentWorkflowHelper
{
    public static function finishComment($comment)
    {
        Enhancement_ReplyAccessHelper::rememberComment($comment);
        $settings = Enhancement_Plugin::runtimeSettings();
        $user = Typecho_Widget::widget('Widget_User');
        $commentUrl = isset($comment->url) ? trim((string)$comment->url) : '';

        if (!isset($settings->enable_comment_sync) || $settings->enable_comment_sync == '1') {
            self::syncCommentIdentity($comment, $user, $commentUrl);
        }

        Enhancement_Plugin::commentByQQ($comment);

        if (isset($settings->enable_comment_notifier) && $settings->enable_comment_notifier == '1') {
            Enhancement_Plugin::commentNotifierRefinishComment($comment);
        }

        return $comment;
    }

    private static function syncCommentIdentity($comment, $user, $commentUrl)
    {
        $db = Typecho_Db::get();

        if (!$user->hasLogin()) {
            $status = isset($comment->status) ? trim((string)$comment->status) : '';
            $ip = isset($comment->ip) ? trim((string)$comment->ip) : '';
            $mail = isset($comment->mail) ? trim((string)$comment->mail) : '';
            if ($status === 'approved'
                && $ip !== ''
                && $mail !== ''
                && filter_var($mail, FILTER_VALIDATE_EMAIL)
                && $commentUrl !== ''
                && Enhancement_Plugin::validateHttpUrl($commentUrl)
            ) {
                $update = $db->update('table.comments')
                    ->rows(array('url' => $commentUrl))
                    ->where('ip = ? AND mail = ? AND authorId = ? AND url <> ?', $ip, $mail, '0', $commentUrl);
                $db->query($update);
            }
            return;
        }

        $uid = isset($user->uid) ? intval($user->uid) : 0;
        if ($uid <= 0) {
            return;
        }
        $userUrl = isset($user->url) ? trim((string)$user->url) : '';
        $userMail = isset($user->mail) ? trim((string)$user->mail) : '';
        $screenName = isset($user->screenName) ? trim((string)$user->screenName) : '';
        $update = $db->update('table.comments')
            ->rows(array('url' => $userUrl, 'mail' => $userMail, 'author' => $screenName))
            ->where('authorId = ? AND (url <> ? OR mail <> ? OR author <> ?)', $uid, $userUrl, $userMail, $screenName);
        $db->query($update);
    }
}
