<?php
if (!defined('__TYPECHO_ROOT_DIR__')) exit;

class Enhancement_Sitemap_Action extends Typecho_Widget implements Widget_Interface_Do
{
    public function action()
    {
        $settings = Enhancement_Plugin::runtimeSettings();
        $options = Typecho_Widget::widget('Widget_Options');
        if (isset($settings->enable_sitemap) && $settings->enable_sitemap != '1') {
            $this->response->setStatus(404);
            $this->response->setContentType('text/plain');
            echo 'Not Found';
            return;
        }

        $db = Typecho_Db::get();
        $now = isset($options->time) ? intval($options->time) : time();
        $contentColumns = array('cid', 'slug', 'type', 'status', 'created', 'modified', 'authorId');

        $pages = $db->fetchAll($db->select(...$contentColumns)->from('table.contents')
            ->where('table.contents.status = ?', 'publish')
            ->where('table.contents.created < ?', $now)
            ->where('(table.contents.password IS NULL OR table.contents.password = ?)', '')
            ->where('table.contents.type = ?', 'page')
            ->order('table.contents.created', Typecho_Db::SORT_DESC));

        $articles = $db->fetchAll($db->select(...$contentColumns)->from('table.contents')
            ->where('table.contents.status = ?', 'publish')
            ->where('table.contents.created < ?', $now)
            ->where('(table.contents.password IS NULL OR table.contents.password = ?)', '')
            ->where('table.contents.type = ?', 'post')
            ->order('table.contents.created', Typecho_Db::SORT_DESC));

        Typecho_Widget::widget('Widget_Metas_Category_List@cate')->to($cates);

        $tags = $db->fetchAll($db->select('mid', 'slug', 'type')->from('table.metas')
            ->where('table.metas.type = ?', 'tag')
            ->order('table.metas.mid', Typecho_Db::SORT_DESC));

        $this->response->setContentType('application/xml');
        $xmlEscape = static function ($value) {
            return htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        };
        echo "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n";
        $xslUrl = Enhancement_Plugin::appendVersionToAssetUrl($options->pluginUrl . "/Enhancement/sitemap.xsl");
        echo "<?xml-stylesheet type='text/xsl' href='" . $xmlEscape($xslUrl) . "'?>\n";
        echo "<urlset xmlns:xsi=\"http://www.w3.org/2001/XMLSchema-instance\"\n";
        echo "xsi:schemaLocation=\"http://www.sitemaps.org/schemas/sitemap/0.9 http://www.sitemaps.org/schemas/sitemap/0.9/sitemap.xsd\"\n";
        echo "xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        echo "\t<url>\n";
        echo "\t\t<loc>" . $xmlEscape($options->siteUrl) . "</loc>\n";
        echo "\t\t<changefreq>daily</changefreq>\n";
        echo "\t\t<priority>1.0</priority>\n";
        echo "\t</url>\n";

        $permalink = static function ($row) use ($options) {
            $pathinfo = (NULL != Typecho_Router::get($row['type'])) ? Typecho_Router::url($row['type'], $row) : '#';
            return Typecho_Common::url($pathinfo, $options->index);
        };
        $emit = static function ($loc, $timestamp, $changefreq, $priority) use ($xmlEscape) {
            echo "\t<url>\n";
            echo "\t\t<loc>" . $xmlEscape($loc) . "</loc>\n";
            $ts = intval($timestamp);
            if ($ts > 0) {
                echo "\t\t<lastmod>" . $xmlEscape((new Typecho_Date($ts))->format('Y-m-d')) . "</lastmod>\n";
            }
            echo "\t\t<changefreq>" . $xmlEscape($changefreq) . "</changefreq>\n";
            echo "\t\t<priority>" . $xmlEscape($priority) . "</priority>\n";
            echo "\t</url>\n";
        };
        $rowTimestamp = static function ($row) {
            if (!is_array($row)) {
                return 0;
            }
            $modified = isset($row['modified']) ? intval($row['modified']) : 0;
            $created = isset($row['created']) ? intval($row['created']) : 0;
            return $modified > 0 ? $modified : $created;
        };

        foreach ($pages as $page) {
            $page['slug'] = urlencode((string)$page['slug']);
            $emit($permalink($page), $rowTimestamp($page), 'always', '0.6');
        }

        $categoriesByCid = array();
        if (!empty($articles)) {
            $articleCids = array();
            foreach ($articles as $article) {
                $cid = intval($article['cid']);
                if ($cid > 0) {
                    $articleCids[$cid] = $cid;
                }
            }
            if (!empty($articleCids)) {
                $placeholders = implode(',', array_fill(0, count($articleCids), '?'));
                $catRows = $db->fetchAll(
                    $db->select('table.relationships.cid', 'table.metas.mid', 'table.metas.slug', 'table.metas.name', 'table.metas.type')
                        ->from('table.metas')
                        ->join('table.relationships', 'table.relationships.mid = table.metas.mid')
                        ->where('table.relationships.cid IN (' . $placeholders . ')', ...array_values($articleCids))
                        ->where('table.metas.type = ?', 'category')
                        ->order('table.metas.order', Typecho_Db::SORT_ASC)
                );
                foreach (is_array($catRows) ? $catRows : array() as $catRow) {
                    $cid = intval($catRow['cid']);
                    $categoriesByCid[$cid][] = $catRow;
                }
            }
        }

        foreach ($articles as $article) {
            $cid = intval($article['cid']);
            $article['categories'] = isset($categoriesByCid[$cid]) ? $categoriesByCid[$cid] : array();
            $firstCategorySlug = !empty($article['categories']) && isset($article['categories'][0]['slug'])
                ? (string)$article['categories'][0]['slug']
                : '';
            $article['category'] = $firstCategorySlug !== '' ? urlencode($firstCategorySlug) : '';
            $article['slug'] = urlencode((string)$article['slug']);
            $article['date'] = new Typecho_Date($article['created']);
            $article['year'] = $article['date']->year;
            $article['month'] = $article['date']->month;
            $article['day'] = $article['date']->day;
            $emit($permalink($article), $rowTimestamp($article), 'always', '0.8');
        }

        $termTimestamps = array();
        $termRows = $db->fetchAll(
            $db->select(
                'table.relationships.mid',
                array('MAX(table.contents.modified)' => 'latest_modified'),
                array('MAX(table.contents.created)' => 'latest_created')
            )
                ->from('table.relationships')
                ->join('table.contents', 'table.contents.cid = table.relationships.cid')
                ->where('table.contents.status = ?', 'publish')
                ->where('table.contents.created < ?', $now)
                ->where('(table.contents.password IS NULL OR table.contents.password = ?)', '')
                ->group('table.relationships.mid')
        );
        foreach (is_array($termRows) ? $termRows : array() as $termRow) {
            $mid = intval($termRow['mid']);
            $ts = intval($termRow['latest_modified']) > 0
                ? intval($termRow['latest_modified'])
                : intval($termRow['latest_created']);
            if ($mid > 0 && $ts > 0) {
                $termTimestamps[$mid] = $ts;
            }
        }

        while ($cates->next()) {
            $mid = intval($cates->mid);
            $emit($cates->permalink, isset($termTimestamps[$mid]) ? $termTimestamps[$mid] : 0, 'daily', '0.5');
        }

        foreach ($tags as $tag) {
            $mid = intval($tag['mid']);
            $tag['slug'] = urlencode((string)$tag['slug']);
            $emit($permalink($tag), isset($termTimestamps[$mid]) ? $termTimestamps[$mid] : 0, 'daily', '0.5');
        }
        echo "</urlset>";
    }
}
