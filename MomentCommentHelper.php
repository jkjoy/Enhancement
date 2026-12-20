<?php
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/** Keep comments in Typecho's normal feedback, moderation and notification workflow. */
class Enhancement_MomentCommentHelper
{
    private static $pending;

    public static function prepare($comment, $post)
    {
        self::$pending = null;
        if ($post->template !== 'page-moments.php' || $post->type !== 'page') {
            return;
        }

        $mid = filter_var($_POST['enhancement_moment'] ?? null, FILTER_VALIDATE_INT);
        $db = Typecho_Db::get();
        $moment = $mid > 0 ? $db->fetchRow(Enhancement_MomentsHelper::publicSelect('mid', 'created')
            ->where('mid = ?', $mid)) : null;
        if (!$moment) {
            throw new Typecho_Widget_Exception(_t('该瞬间不存在或不可评论'), 403);
        }
        if (!empty($comment['parent'])) {
            $parent = self::parentMoment($comment['parent'], $comment['cid']);
            if (!$parent || (int)$parent['mid'] !== $mid || (int)$parent['moment_created'] !== (int)$moment['created']) {
                throw new Typecho_Widget_Exception(_t('回复的评论不属于该瞬间'), 403);
            }
        }
        self::$pending = array('mid' => $mid, 'moment_created' => (int)$moment['created']);
    }

    private static function parentMoment($parent, $cid)
    {
        $db = Typecho_Db::get();
        return $db->fetchRow(self::withMapping($db->select('mid', 'moment_created')->from('table.comments'))
            ->where('cid = ? AND coid = ? AND status = ?', $cid, $parent, 'approved'));
    }

    public static function finish($comment)
    {
        $mapping = self::$pending;
        self::$pending = null;
        // Admin replies bypass Widget_Feedback. Inherit the approved parent's moment.
        if (!$mapping && $comment instanceof \Widget\Comments\Edit && $comment->parent) {
            $page = $comment->parentContent;
            $template = is_array($page) ? ($page['template'] ?? '') : $page->template;
            if ($template !== 'page-moments.php') {
                return;
            }
            Enhancement_MomentsHelper::ensureTable();
            $mapping = self::parentMoment($comment->parent, $comment->cid);
        }
        if (!$mapping) {
            return;
        }

        $db = Typecho_Db::get();
        $mapping['comment_id'] = (int)$comment->coid;
        $mapping['comment_created'] = (int)$comment->created;
        // SQLite can reuse the highest deleted row ID.
        $db->query($db->delete('table.moments_comments')->where('comment_id = ?', $mapping['comment_id']));
        $db->query($db->insert('table.moments_comments')->rows($mapping));

        $page = $comment->parentContent;
        $url = is_array($page) ? $page['permalink'] : $page->permalink;
        $url .= (strpos($url, '?') === false ? '?' : '&') . 'moment=' . $mapping['mid'];
        if ($comment->status !== 'approved') {
            $url .= '&pending=1#comment';
        } else {
            $options = Typecho_Widget::widget('Widget_Options');
            if ($options->commentsPageBreak) {
                $url .= '&moment_page=' . self::threadPage($comment, $mapping, $options);
            }
            $url .= '#comment-' . $mapping['comment_id'];
        }
        $comment->permalink = $url;
        // Typecho 1.2 uses goBack() instead of the comment permalink. Keep other
        // finishComment hooks running before correcting the redirect target.
        if (is_array($page) && $comment instanceof \Widget\Feedback) {
            \Typecho\Response::getInstance()->addResponder(static function ($response) use ($url) {
                $response->setHeader('Location', \Typecho\Common::safeUrl($url));
            });
        }
    }

    /** Typecho's default comment permalink counts all threads on the page. */
    private static function threadPage($comment, array $mapping, $options): int
    {
        $db = Typecho_Db::get();
        $rows = $db->fetchAll(self::withMapping($db->select('coid', 'parent')->from('table.comments'))
            ->where('cid = ? AND status = ?', $comment->cid, 'approved')
            ->where('mid = ? AND moment_created = ?', $mapping['mid'], $mapping['moment_created'])
            ->order('coid', Typecho_Db::SORT_ASC));
        $threads = array();
        $count = 0;
        foreach ($rows as $row) {
            $threads[$row['coid']] = $options->commentsThreaded && isset($threads[$row['parent']])
                ? $threads[$row['parent']] : ++$count;
        }
        $position = $threads[$mapping['comment_id']] ?? 1;
        if ($options->commentsOrder === 'DESC') {
            $position = $count + 1 - $position;
        }
        return max(1, (int)ceil($position / max(1, (int)$options->commentsPageSize)));
    }

    public static function withMapping($query)
    {
        return $query->join('table.moments_comments',
            'table.moments_comments.comment_id = table.comments.coid AND table.moments_comments.comment_created = table.comments.created');
    }

    public static function counts($cid, array $mids): array
    {
        if (!$mids) {
            return array();
        }
        $db = Typecho_Db::get();
        $query = self::withMapping($db->select('table.moments_comments.mid', array('COUNT(coid)' => 'num'))
            ->from('table.comments'))
            ->join('table.moments', 'table.moments.mid = table.moments_comments.mid AND table.moments.created = table.moments_comments.moment_created')
            ->where('table.comments.cid = ? AND table.comments.status = ?', $cid, 'approved')
            ->where('table.moments_comments.mid IN ?', $mids)
            ->group('table.moments_comments.mid');
        return array_column($db->fetchAll($query), 'num', 'mid');
    }
}
