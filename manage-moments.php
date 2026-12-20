<?php

include 'manage-init.php';
$user->pass('administrator');
include 'manage-page-start.php';

$momentsPanelPath = 'extending.php?panel=' . urlencode('Enhancement/manage-moments.php');
$momentsStatusFilter = strtolower(trim((string)$request->get('status', '')));
if (!in_array($momentsStatusFilter, array('public', 'private'), true)) {
    $momentsStatusFilter = '';
}
$momentsSourceFilter = strtolower(trim((string)$request->get('source', '')));
if (!in_array($momentsSourceFilter, array('web', 'mobile', 'api', 'qq', 'weixin'), true)) {
    $momentsSourceFilter = '';
}
$momentsTagFilter = trim((string)$request->get('tag', ''));
if (Typecho_Common::strLen($momentsTagFilter) > 64) {
    $momentsTagFilter = Typecho_Common::subStr($momentsTagFilter, 0, 64, '');
}
$momentsSort = strtolower(trim((string)$request->get('sort', 'newest')));
if (!in_array($momentsSort, array('newest', 'oldest', 'likes'), true)) {
    $momentsSort = 'newest';
}
$momentsKeywords = trim((string)$request->get('keywords', ''));
$momentsPage = max(1, intval($request->get('page', 1)));
$momentsPageSize = 20;
$momentsEditingMid = isset($request->mid) ? intval($request->mid) : 0;
$momentsTimezoneOffset = (int)$options->timezone;
$momentsJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

$momentsUrl = function (array $params = array()) use (
    $options,
    $momentsPanelPath,
    $momentsStatusFilter,
    $momentsSourceFilter,
    $momentsTagFilter,
    $momentsSort,
    $momentsKeywords
) {
    $query = array_merge(array(
        'status' => $momentsStatusFilter,
        'source' => $momentsSourceFilter,
        'tag' => $momentsTagFilter,
        'sort' => $momentsSort === 'newest' ? '' : $momentsSort,
        'keywords' => $momentsKeywords
    ), $params);
    if (isset($query['sort']) && $query['sort'] === 'newest') {
        $query['sort'] = '';
    }
    if (isset($query['page']) && intval($query['page']) <= 1) {
        $query['page'] = '';
    }
    $query = array_filter($query, function ($value) {
        return $value !== '' && $value !== null;
    });

    return $options->adminUrl($momentsPanelPath . (empty($query) ? '' : '&' . http_build_query($query)), true);
};

$momentsApplySqlFilters = function ($select) use ($momentsStatusFilter, $momentsSourceFilter, $momentsKeywords) {
    if ($momentsStatusFilter === 'private') {
        $select->where('status = ?', 'private');
    } elseif ($momentsStatusFilter === 'public') {
        $select->where('(status IS NULL OR status <> ?)', 'private');
    }
    if ($momentsSourceFilter !== '') {
        $select->where('source = ?', $momentsSourceFilter);
    }
    if ($momentsKeywords !== '') {
        $like = '%' . $momentsKeywords . '%';
        $select->where('(content LIKE ? OR tags LIKE ? OR location_address LIKE ?)', $like, $like, $like);
    }

    return $select;
};

$momentsApplyOrder = function ($select, $tableName) use ($momentsSort) {
    if ($momentsSort === 'oldest') {
        return $select->order($tableName . '.mid', Typecho_Db::SORT_ASC);
    }
    if ($momentsSort === 'likes') {
        return $select->order($tableName . '.likes', Typecho_Db::SORT_DESC)
            ->order($tableName . '.mid', Typecho_Db::SORT_DESC);
    }

    return $select->order($tableName . '.mid', Typecho_Db::SORT_DESC);
};

$momentsEscape = function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};

$momentsToLower = function ($value) {
    $value = (string)$value;
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
};

Enhancement_Plugin::ensureMomentsTable();
$prefix = $db->getPrefix();
$momentsTable = $prefix . 'moments';
$moments = array();
$momentsError = '';
$momentsNotice = '';
$momentsTotal = 0;
$momentsCounts = array('all' => 0, 'public' => 0, 'private' => 0, 'likes' => 0);
$momentsPopularTags = array();
$momentsCommentCounts = array();
$editingMoment = null;

try {
    $momentsCountSql = function () use ($db, $momentsTable) {
        return $db->select(array('COUNT(mid)' => 'num'))->from($momentsTable);
    };
    $momentsCounts['all'] = intval($db->fetchObject($momentsCountSql())->num);
    $momentsCounts['private'] = intval($db->fetchObject($momentsCountSql()->where('status = ?', 'private'))->num);
    $momentsCounts['public'] = max(0, $momentsCounts['all'] - $momentsCounts['private']);

    $likesSummary = $db->fetchRow($db->select(array('SUM(likes)' => 'total_likes'))->from($momentsTable));
    $momentsCounts['likes'] = is_array($likesSummary) && isset($likesSummary['total_likes'])
        ? max(0, intval($likesSummary['total_likes']))
        : 0;

    // Collect popular tags cleanly across JSON & comma-separated storage.
    $tagRows = $db->fetchAll(
        $db->select('tags')
            ->from($momentsTable)
            ->where('tags IS NOT NULL AND tags <> ?', '')
    );
    $tagFreq = array();
    $tagDisplay = array();
    foreach ((array)$tagRows as $tagRow) {
        foreach (Enhancement_MomentsHelper::parseTags(isset($tagRow['tags']) ? $tagRow['tags'] : '') as $tagItem) {
            $tagKey = $momentsToLower($tagItem);
            if (!isset($tagFreq[$tagKey])) {
                $tagFreq[$tagKey] = 0;
                $tagDisplay[$tagKey] = $tagItem;
            }
            $tagFreq[$tagKey]++;
        }
    }
    arsort($tagFreq);
    foreach (array_slice($tagFreq, 0, 18, true) as $tagKey => $tagCount) {
        $momentsPopularTags[] = array(
            'name' => $tagDisplay[$tagKey],
            'count' => $tagCount
        );
    }

    if ($momentsTagFilter !== '') {
        $candidateQuery = $momentsApplyOrder(
            $momentsApplySqlFilters(
                $db->select('mid', 'tags')->from($momentsTable)
            ),
            $momentsTable
        );
        $candidateRows = $db->fetchAll($candidateQuery);
        $needleLower = $momentsToLower($momentsTagFilter);
        $matchedMids = array();
        foreach ((array)$candidateRows as $candidate) {
            $rowTags = Enhancement_MomentsHelper::parseTags(isset($candidate['tags']) ? $candidate['tags'] : '');
            foreach ($rowTags as $tagItem) {
                if ($momentsToLower($tagItem) === $needleLower) {
                    $matchedMids[] = intval($candidate['mid']);
                    break;
                }
            }
        }
        $momentsTotal = count($matchedMids);
        $momentsTotalPages = max(1, (int)ceil($momentsTotal / $momentsPageSize));
        $momentsPage = min($momentsPage, $momentsTotalPages);
        $pageMids = array_slice($matchedMids, ($momentsPage - 1) * $momentsPageSize, $momentsPageSize);
        if (!empty($pageMids)) {
            $fetchedRows = $db->fetchAll(
                $db->select()->from($momentsTable)->where('mid IN ?', $pageMids)
            );
            $byMid = array();
            foreach ((array)$fetchedRows as $row) {
                $byMid[intval($row['mid'])] = $row;
            }
            foreach ($pageMids as $midKey) {
                if (isset($byMid[$midKey])) {
                    $moments[] = $byMid[$midKey];
                }
            }
        }
    } else {
        $momentsTotal = intval($db->fetchObject($momentsApplySqlFilters($momentsCountSql()))->num);
        $momentsTotalPages = max(1, (int)ceil($momentsTotal / $momentsPageSize));
        $momentsPage = min($momentsPage, $momentsTotalPages);
        $moments = $db->fetchAll(
            $momentsApplyOrder(
                $momentsApplySqlFilters($db->select()->from($momentsTable)),
                $momentsTable
            )->page($momentsPage, $momentsPageSize)
        );
    }

    if (!empty($moments)) {
        $visibleMids = array();
        foreach ($moments as $row) {
            $visibleMids[] = intval($row['mid']);
        }
        $momentsCommentCounts = Enhancement_MomentsHelper::commentCounts($visibleMids);
    }

    if ($momentsEditingMid > 0) {
        $found = $db->fetchRow(
            $db->select()->from($momentsTable)->where('mid = ?', $momentsEditingMid)->limit(1)
        );
        if (is_array($found) && !empty($found)) {
            $editingMoment = $found;
        } else {
            $momentsNotice = _t('未找到编号为 #%d 的瞬间，已切换为发布模式。', $momentsEditingMid);
            $momentsEditingMid = 0;
        }
    }
} catch (Exception $e) {
    $momentsError = $e->getMessage();
    $momentsTotalPages = 1;
}

if (!isset($momentsTotalPages)) {
    $momentsTotalPages = max(1, (int)ceil($momentsTotal / $momentsPageSize));
}

$momentsSourceLabels = Enhancement_MomentsHelper::sourceLabels();
$momentsFiltered = $momentsStatusFilter !== '' || $momentsSourceFilter !== '' || $momentsTagFilter !== '' || $momentsKeywords !== '';
$momentsFormAction = $security->getIndex('/action/enhancement-moments-edit');
$momentsUploadAction = $security->getIndex('/action/enhancement-edit?do=upload-moment-media');
$momentsDeleteAction = $security->getIndex('/action/enhancement-moments-edit?do=delete');
$momentsPublicAction = $security->getIndex('/action/enhancement-moments-edit?do=public');
$momentsPrivateAction = $security->getIndex('/action/enhancement-moments-edit?do=private');
$momentsToggleAction = $security->getIndex('/action/enhancement-moments-edit?do=toggle-status');
$tencentMapKey = Enhancement_Plugin::tencentMapKey();
$mapKeyConfigured = $tencentMapKey !== '';
$s3UploadActive = Enhancement_Plugin::s3UploadEnabled();

$editorContent = $editingMoment ? (string)$editingMoment['content'] : '';
$editorTags = $editingMoment ? Enhancement_MomentsHelper::formatTagsForInput(isset($editingMoment['tags']) ? $editingMoment['tags'] : '') : '';
$editorMedia = $editingMoment ? Enhancement_MomentsHelper::parseMedia(isset($editingMoment['media']) ? $editingMoment['media'] : '') : array();
$editorStatus = $editingMoment
    ? Enhancement_Plugin::normalizeMomentStatus(isset($editingMoment['status']) ? $editingMoment['status'] : '', 'public')
    : 'public';
$editorAddress = $editingMoment && isset($editingMoment['location_address']) ? trim((string)$editingMoment['location_address']) : '';
$editorLatitude = $editingMoment && isset($editingMoment['latitude']) ? trim((string)$editingMoment['latitude']) : '';
$editorLongitude = $editingMoment && isset($editingMoment['longitude']) ? trim((string)$editingMoment['longitude']) : '';
$editorCreated = ($editingMoment && isset($editingMoment['created']) && is_numeric($editingMoment['created']) && intval($editingMoment['created']) > 0)
    ? Enhancement_MomentsHelper::formatDateTimeLocal(intval($editingMoment['created']), $momentsTimezoneOffset)
    : '';
$editorMediaJson = !empty($editorMedia) ? json_encode($editorMedia, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
$returnFields = array(
    'return_status' => $momentsStatusFilter,
    'return_source' => $momentsSourceFilter,
    'return_tag' => $momentsTagFilter,
    'return_sort' => $momentsSort === 'newest' ? '' : $momentsSort,
    'return_keywords' => $momentsKeywords,
    'return_page' => $momentsPage > 1 ? (string)$momentsPage : ''
);
?>
<style>
.body.container:has(.enh-moments-app),
.body.container.enh-moments-container{
    max-width:1380px;
    width:100%;
    box-sizing:border-box;
}
.body.container:has(.enh-moments-app) > .typecho-page-main,
.body.container.enh-moments-container > .typecho-page-main{
    width:auto;
    max-width:100%;
    margin-left:0;
    margin-right:0;
}
.enh-moments-col{
    width:100%;
    padding-left:0!important;
    padding-right:0!important;
    box-sizing:border-box;
}
.enh-moments-app{
    --enh-accent:#2563eb;
    --enh-accent-hover:#1d4ed8;
    --enh-accent-soft:#eff6ff;
    --enh-accent-ring:rgba(37,99,235,.18);
    --enh-surface:#ffffff;
    --enh-surface-subtle:#f8fafc;
    --enh-border:rgba(15,23,42,.09);
    --enh-border-strong:rgba(15,23,42,.15);
    --enh-text:#0f172a;
    --enh-body:#334155;
    --enh-muted:#64748b;
    --enh-subtle:#94a3b8;
    --enh-emerald:#059669;
    --enh-emerald-soft:#ecfdf5;
    --enh-amber:#b45309;
    --enh-amber-soft:#fffbeb;
    --enh-danger:#dc2626;
    --enh-danger-soft:#fef2f2;
    --enh-shadow-card:0 1px 2px rgba(15,23,42,.04),0 4px 12px rgba(15,23,42,.03);
    --enh-shadow-pop:0 12px 32px rgba(15,23,42,.12),0 2px 6px rgba(15,23,42,.06);
    margin-top:12px;
    color:var(--enh-text);
    box-sizing:border-box;
    -webkit-font-smoothing:antialiased;
    -moz-osx-font-smoothing:grayscale;
    font-variant-numeric:tabular-nums;
}
.enh-moments-app *,
.enh-moments-app *::before,
.enh-moments-app *::after{
    box-sizing:border-box;
}
.enh-moments-alert{
    display:flex;
    align-items:center;
    gap:10px;
    margin:0 0 16px;
    padding:12px 16px;
    border-radius:12px;
    font-size:13px;
    line-height:1.6;
}
.enh-moments-alert.is-error{
    background:var(--enh-danger-soft);
    border:1px solid rgba(220,38,38,.22);
    color:#991b1b;
}
.enh-moments-alert.is-notice{
    background:var(--enh-amber-soft);
    border:1px solid rgba(180,83,9,.22);
    color:#92400e;
}
.enh-moments-hero{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:18px;
    flex-wrap:wrap;
    margin:0 0 20px;
    padding:18px 22px;
    background:var(--enh-surface);
    border:1px solid var(--enh-border);
    border-radius:14px;
    box-shadow:var(--enh-shadow-card);
}
.enh-moments-hero-brand{
    display:flex;
    align-items:center;
    gap:14px;
    min-width:0;
}
.enh-moments-hero-icon{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    width:42px;
    height:42px;
    border-radius:12px;
    background:linear-gradient(135deg,#eff6ff 0%,#dbeafe 100%);
    color:var(--enh-accent);
    flex:0 0 42px;
}
.enh-moments-hero-icon svg{width:20px;height:20px;display:block;}
.enh-moments-hero-text{min-width:0;}
.enh-moments-hero-text h2{
    margin:0;
    font-size:18px;
    font-weight:700;
    line-height:1.35;
    color:var(--enh-text);
}
.enh-moments-hero-text p{
    margin:3px 0 0;
    font-size:13px;
    line-height:1.5;
    color:var(--enh-muted);
}
.enh-moments-hero-right{
    display:flex;
    align-items:center;
    gap:10px;
    flex-wrap:wrap;
}
.enh-moments-stats{
    display:flex;
    align-items:center;
    gap:8px;
    flex-wrap:wrap;
}
.enh-moments-stat{
    display:inline-flex;
    align-items:center;
    gap:6px;
    padding:6px 12px;
    border-radius:10px;
    background:var(--enh-surface-subtle);
    border:1px solid var(--enh-border);
    font-size:12px;
    color:var(--enh-muted);
    line-height:1.2;
}
.enh-moments-stat strong{
    font-size:14px;
    font-weight:700;
    color:var(--enh-text);
}
.enh-moments-stat.is-public strong{color:var(--enh-emerald);}
.enh-moments-stat.is-private strong{color:var(--enh-amber);}
.enh-moments-stat.is-likes strong{color:#e11d48;}
.enh-btn{
    appearance:none;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
    height:34px;
    padding:0 13px;
    border:1px solid var(--enh-border-strong);
    border-radius:8px;
    background:var(--enh-surface);
    color:var(--enh-body);
    font-family:inherit;
    font-size:13px;
    font-weight:500;
    line-height:1;
    text-decoration:none!important;
    cursor:pointer;
    white-space:nowrap;
    transition:background-color .15s ease,border-color .15s ease,color .15s ease,box-shadow .15s ease,transform .12s cubic-bezier(.2,0,0,1);
}
.enh-btn svg{width:15px;height:15px;flex:0 0 15px;display:block;}
.enh-btn:hover{
    background:var(--enh-surface-subtle);
    border-color:rgba(15,23,42,.24);
    color:var(--enh-text);
}
.enh-btn:focus-visible{
    outline:none;
    box-shadow:0 0 0 3px var(--enh-accent-ring);
}
.enh-btn:active{transform:scale(.97);}
.enh-btn:disabled{
    opacity:.48;
    cursor:not-allowed;
    transform:none;
}
.enh-btn.is-primary{
    border-color:var(--enh-accent);
    background:var(--enh-accent);
    color:#fff;
    font-weight:600;
    box-shadow:0 2px 8px rgba(37,99,235,.22);
}
.enh-btn.is-primary:hover{
    background:var(--enh-accent-hover);
    border-color:var(--enh-accent-hover);
    color:#fff;
}
.enh-btn.is-soft{
    border-color:rgba(37,99,235,.18);
    background:var(--enh-accent-soft);
    color:var(--enh-accent);
}
.enh-btn.is-soft:hover{
    background:#dbeafe;
    border-color:rgba(37,99,235,.32);
    color:var(--enh-accent-hover);
}
.enh-btn.is-danger{
    border-color:rgba(220,38,38,.22);
    background:#fff;
    color:var(--enh-danger);
}
.enh-btn.is-danger:hover{
    background:var(--enh-danger-soft);
    border-color:rgba(220,38,38,.38);
    color:#b91c1c;
}
.enh-btn.is-sm{
    height:30px;
    padding:0 10px;
    font-size:12px;
    border-radius:7px;
}
.enh-mobile-compose-btn{display:none;}

.enh-moments-grid{
    display:grid;
    grid-template-columns:minmax(0,1fr) 416px;
    gap:22px;
    align-items:start;
}

/* Feed card */
.enh-moments-feed-card{
    background:var(--enh-surface);
    border:1px solid var(--enh-border);
    border-radius:14px;
    box-shadow:var(--enh-shadow-card);
    overflow:hidden;
    min-width:0;
}
.enh-feed-toolbar{
    padding:16px 20px;
    border-bottom:1px solid var(--enh-border);
    background:linear-gradient(180deg,#fcfcfd 0%,#f8fafc 100%);
    display:flex;
    flex-direction:column;
    gap:12px;
}
.enh-feed-toolbar-top{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    flex-wrap:wrap;
}
.enh-status-tabs{
    display:inline-flex;
    align-items:center;
    gap:4px;
    padding:3px;
    margin:0;
    list-style:none;
    border-radius:10px;
    background:rgba(15,23,42,.05);
}
.enh-status-tabs li{margin:0;padding:0;list-style:none;}
.enh-status-tabs a{
    display:inline-flex;
    align-items:center;
    gap:6px;
    height:30px;
    padding:0 12px;
    border-radius:7px;
    font-size:13px;
    font-weight:500;
    color:var(--enh-muted);
    text-decoration:none!important;
    transition:background-color .15s ease,color .15s ease,box-shadow .15s ease;
}
.enh-status-tabs a:hover{color:var(--enh-text);}
.enh-status-tabs .current a{
    background:var(--enh-surface);
    color:var(--enh-accent);
    font-weight:600;
    box-shadow:0 1px 2px rgba(15,23,42,.08);
}
.enh-status-tabs .num{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-width:18px;
    height:18px;
    padding:0 5px;
    border-radius:999px;
    background:rgba(15,23,42,.06);
    color:var(--enh-muted);
    font-size:11px;
    font-weight:600;
}
.enh-status-tabs .current .num{
    background:var(--enh-accent-soft);
    color:var(--enh-accent);
}
.enh-filter-form{
    display:flex;
    align-items:center;
    gap:8px;
    flex-wrap:wrap;
    margin:0;
}
.enh-select{
    height:34px;
    padding:0 28px 0 10px;
    border:1px solid var(--enh-border-strong);
    border-radius:8px;
    background:var(--enh-surface) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E") no-repeat right 9px center;
    appearance:none;
    color:var(--enh-body);
    font-size:13px;
    line-height:1;
    cursor:pointer;
}
.enh-select:focus{
    outline:none;
    border-color:#93c5fd;
    box-shadow:0 0 0 3px var(--enh-accent-ring);
}
.enh-search-box{
    display:inline-flex;
    align-items:center;
    gap:7px;
    height:34px;
    width:220px;
    padding:0 10px;
    border:1px solid var(--enh-border-strong);
    border-radius:8px;
    background:var(--enh-surface);
    transition:border-color .15s ease,box-shadow .15s ease;
}
.enh-search-box:focus-within{
    border-color:#93c5fd;
    box-shadow:0 0 0 3px var(--enh-accent-ring);
}
.enh-search-box svg{width:14px;height:14px;color:var(--enh-subtle);flex:0 0 14px;}
.enh-search-box input{
    width:100%;
    min-width:0;
    border:0!important;
    background:transparent!important;
    padding:0!important;
    margin:0!important;
    outline:0!important;
    box-shadow:none!important;
    font-size:13px;
    color:var(--enh-text);
}
.enh-search-clear{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    width:18px;
    height:18px;
    border-radius:999px;
    background:rgba(15,23,42,.08);
    color:var(--enh-muted);
    font-size:12px;
    line-height:1;
    text-decoration:none!important;
    flex-shrink:0;
}
.enh-search-clear:hover{background:rgba(15,23,42,.15);color:var(--enh-text);}

.enh-popular-tags{
    display:flex;
    align-items:center;
    gap:6px;
    flex-wrap:wrap;
}
.enh-popular-tags-label{
    font-size:12px;
    font-weight:600;
    color:var(--enh-subtle);
    margin-right:2px;
}
.enh-tag-chip{
    display:inline-flex;
    align-items:center;
    gap:4px;
    padding:3px 10px;
    border-radius:999px;
    border:1px solid var(--enh-border);
    background:var(--enh-surface);
    color:var(--enh-body);
    font-size:12px;
    line-height:18px;
    text-decoration:none!important;
    transition:all .15s ease;
}
.enh-tag-chip:hover{
    border-color:rgba(37,99,235,.35);
    background:var(--enh-accent-soft);
    color:var(--enh-accent);
}
.enh-tag-chip.is-active{
    border-color:var(--enh-accent);
    background:var(--enh-accent);
    color:#fff;
    font-weight:600;
}
.enh-tag-chip .cnt{opacity:.65;font-size:11px;}

.enh-active-filters{
    display:flex;
    align-items:center;
    gap:8px;
    flex-wrap:wrap;
    padding-top:4px;
    font-size:12px;
    color:var(--enh-muted);
}
.enh-active-pill{
    display:inline-flex;
    align-items:center;
    gap:5px;
    padding:2px 9px;
    border-radius:6px;
    background:var(--enh-accent-soft);
    color:var(--enh-accent);
    font-weight:500;
}
.enh-active-pill a{
    color:var(--enh-accent);
    font-weight:700;
    text-decoration:none!important;
    margin-left:2px;
}
.enh-reset-link{
    color:var(--enh-muted);
    text-decoration:none!important;
    font-weight:500;
}
.enh-reset-link:hover{color:var(--enh-accent);}

/* Bulk action bar */
.enh-bulkbar{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    flex-wrap:wrap;
    padding:10px 20px;
    border-bottom:1px solid var(--enh-border);
    background:#fff;
}
.enh-bulkbar-left{
    display:flex;
    align-items:center;
    gap:12px;
    flex-wrap:wrap;
}
.enh-check-label{
    display:inline-flex;
    align-items:center;
    gap:7px;
    font-size:13px;
    color:var(--enh-body);
    cursor:pointer;
    user-select:none;
    margin:0;
}
.enh-checkbox{
    width:16px;
    height:16px;
    margin:0!important;
    accent-color:var(--enh-accent);
    cursor:pointer;
}
.enh-selected-badge{
    display:inline-flex;
    align-items:center;
    padding:2px 8px;
    border-radius:999px;
    background:var(--enh-accent-soft);
    color:var(--enh-accent);
    font-size:12px;
    font-weight:600;
    opacity:0;
    transform:scale(.95);
    transition:opacity .15s ease,transform .15s ease;
    pointer-events:none;
}
.enh-selected-badge.is-visible{
    opacity:1;
    transform:scale(1);
}
.enh-bulkbar-actions{
    display:flex;
    align-items:center;
    gap:6px;
    flex-wrap:wrap;
}

/* Moments Feed List */
.enh-feed-list{
    margin:0;
    padding:0;
    list-style:none;
}
.enh-moment-item{
    position:relative;
    display:flex;
    gap:14px;
    padding:18px 20px;
    border-bottom:1px solid rgba(15,23,42,.07);
    background:var(--enh-surface);
    transition:background-color .15s ease;
}
.enh-moment-item:last-child{border-bottom:0;}
.enh-moment-item:hover{background:#fafcff;}
.enh-moment-item.is-editing{
    background:#f0f7ff;
    box-shadow:inset 3px 0 0 var(--enh-accent);
}
.enh-moment-item.is-selected{
    background:#fffdf4;
}
.enh-moment-check{
    padding-top:3px;
    flex:0 0 18px;
}
.enh-moment-main{
    flex:1 1 auto;
    min-width:0;
}
.enh-moment-head{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    flex-wrap:wrap;
    margin-bottom:8px;
}
.enh-moment-badges{
    display:flex;
    align-items:center;
    gap:7px;
    flex-wrap:wrap;
    min-width:0;
}
.enh-mid-tag{
    font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;
    font-size:12px;
    font-weight:600;
    color:var(--enh-muted);
    background:rgba(15,23,42,.05);
    padding:2px 7px;
    border-radius:6px;
}
.enh-status-pill{
    display:inline-flex;
    align-items:center;
    gap:5px;
    padding:2px 8px;
    border-radius:999px;
    font-size:12px;
    font-weight:600;
    line-height:18px;
}
.enh-status-pill.is-public{
    background:var(--enh-emerald-soft);
    color:var(--enh-emerald);
}
.enh-status-pill.is-public::before{
    content:"";
    width:6px;
    height:6px;
    border-radius:999px;
    background:var(--enh-emerald);
}
.enh-status-pill.is-private{
    background:var(--enh-amber-soft);
    color:var(--enh-amber);
}
.enh-status-pill.is-private svg{width:11px;height:11px;}
.enh-source-pill{
    display:inline-flex;
    align-items:center;
    gap:4px;
    padding:2px 8px;
    border-radius:6px;
    font-size:11px;
    font-weight:600;
    line-height:18px;
    background:#f1f5f9;
    color:#475569;
}
.enh-source-pill.src-qq{background:#eff6ff;color:#1d4ed8;}
.enh-source-pill.src-weixin{background:#ecfdf5;color:#047857;}
.enh-source-pill.src-api{background:#f5f3ff;color:#6d28d9;}
.enh-source-pill.src-mobile{background:#f0f9ff;color:#0369a1;}
.enh-time-text{
    font-size:12px;
    color:var(--enh-subtle);
}
.enh-moment-actions{
    display:flex;
    align-items:center;
    gap:4px;
    flex-shrink:0;
}
.enh-icon-action{
    appearance:none;
    display:inline-flex;
    align-items:center;
    gap:4px;
    height:28px;
    padding:0 9px;
    border:1px solid transparent;
    border-radius:7px;
    background:transparent;
    color:var(--enh-muted);
    font-family:inherit;
    font-size:12px;
    font-weight:500;
    text-decoration:none!important;
    cursor:pointer;
    transition:all .14s ease;
}
.enh-icon-action svg{width:13px;height:13px;display:block;}
.enh-icon-action:hover{
    background:rgba(15,23,42,.05);
    color:var(--enh-text);
}
.enh-icon-action.is-edit:hover,
.enh-moment-item.is-editing .enh-icon-action.is-edit{
    background:var(--enh-accent-soft);
    color:var(--enh-accent);
}
.enh-icon-action.is-delete:hover{
    background:var(--enh-danger-soft);
    color:var(--enh-danger);
}

.enh-moment-content-wrap{
    margin:0 0 10px;
}
.enh-moment-content{
    margin:0;
    color:var(--enh-text);
    font-size:14px;
    line-height:1.75;
    white-space:pre-wrap;
    word-break:break-word;
    overflow-wrap:anywhere;
}
.enh-moment-content.is-clamped{
    display:-webkit-box;
    -webkit-line-clamp:4;
    -webkit-box-orient:vertical;
    overflow:hidden;
}
.enh-moment-content.is-empty{
    color:var(--enh-subtle);
    font-style:italic;
}
.enh-expand-btn{
    appearance:none;
    border:0;
    background:transparent;
    padding:2px 0 0;
    color:var(--enh-accent);
    font-size:12px;
    font-weight:500;
    cursor:pointer;
}
.enh-expand-btn:hover{text-decoration:underline;}

.enh-moment-media{
    display:flex;
    flex-wrap:wrap;
    gap:8px;
    margin:0 0 10px;
}
.enh-media-tile{
    position:relative;
    display:block;
    width:78px;
    height:78px;
    border-radius:10px;
    overflow:hidden;
    border:1px solid var(--enh-border);
    background:var(--enh-surface-subtle);
    text-decoration:none!important;
    cursor:pointer;
    padding:0;
    transition:transform .16s ease,box-shadow .16s ease,border-color .16s ease;
}
.enh-media-tile:hover{
    transform:translateY(-1px);
    border-color:rgba(37,99,235,.35);
    box-shadow:0 4px 12px rgba(15,23,42,.1);
}
.enh-media-tile img{
    display:block;
    width:100%;
    height:100%;
    object-fit:cover;
}
.enh-media-tile.is-video{
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    gap:4px;
    background:linear-gradient(135deg,#1e293b 0%,#0f172a 100%);
    color:#fff;
    font-size:11px;
    font-weight:600;
}
.enh-media-tile.is-more{
    display:flex;
    align-items:center;
    justify-content:center;
    background:#eef2ff;
    color:var(--enh-accent);
    font-size:14px;
    font-weight:700;
}

.enh-moment-footer{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    flex-wrap:wrap;
}
.enh-moment-tags{
    display:flex;
    flex-wrap:wrap;
    align-items:center;
    gap:5px;
}
.enh-moment-tag{
    display:inline-flex;
    align-items:center;
    padding:2px 9px;
    border-radius:999px;
    background:var(--enh-accent-soft);
    color:var(--enh-accent);
    font-size:12px;
    font-weight:500;
    line-height:18px;
    text-decoration:none!important;
    transition:background-color .14s ease,color .14s ease;
}
.enh-moment-tag:hover{
    background:var(--enh-accent);
    color:#fff;
}
.enh-moment-meta-right{
    display:flex;
    align-items:center;
    gap:12px;
    flex-wrap:wrap;
    color:var(--enh-muted);
    font-size:12px;
}
.enh-meta-chip{
    display:inline-flex;
    align-items:center;
    gap:4px;
    max-width:260px;
}
.enh-meta-chip svg{width:13px;height:13px;flex:0 0 13px;color:var(--enh-subtle);}
.enh-meta-chip span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.enh-meta-chip.is-likes svg{color:#f43f5e;}
.enh-meta-chip.is-comments svg{color:#3b82f6;}

/* Empty state & Pager */
.enh-empty-state{
    padding:56px 24px;
    text-align:center;
    color:var(--enh-muted);
}
.enh-empty-icon{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    width:52px;
    height:52px;
    margin:0 auto 14px;
    border-radius:16px;
    background:var(--enh-surface-subtle);
    border:1px solid var(--enh-border);
    color:var(--enh-subtle);
}
.enh-empty-icon svg{width:24px;height:24px;}
.enh-empty-state h4{
    margin:0 0 6px;
    font-size:15px;
    font-weight:600;
    color:var(--enh-text);
}
.enh-empty-state p{
    margin:0 0 16px;
    font-size:13px;
    color:var(--enh-muted);
}
.enh-pager-bar{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    flex-wrap:wrap;
    padding:14px 20px;
    border-top:1px solid var(--enh-border);
    background:var(--enh-surface-subtle);
    font-size:12px;
    color:var(--enh-muted);
}
.enh-pager-bar .typecho-pager{
    margin:0!important;
    display:flex;
    align-items:center;
    gap:4px;
    flex-wrap:wrap;
}
.enh-pager-bar .typecho-pager li{margin:0!important;float:none!important;}
.enh-pager-bar .typecho-pager a{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-width:30px;
    height:30px;
    padding:0 9px;
    border:1px solid var(--enh-border-strong);
    border-radius:7px;
    background:var(--enh-surface);
    color:var(--enh-body);
    font-size:12px;
    font-weight:500;
    text-decoration:none!important;
}
.enh-pager-bar .typecho-pager a:hover{
    border-color:rgba(37,99,235,.4);
    color:var(--enh-accent);
    background:var(--enh-accent-soft);
}
.enh-pager-bar .typecho-pager .current a{
    border-color:var(--enh-accent);
    background:var(--enh-accent);
    color:#fff;
    font-weight:600;
}

/* Composer Card */
.enh-composer-card{
    position:sticky;
    top:52px;
    background:var(--enh-surface);
    border:1px solid var(--enh-border);
    border-radius:14px;
    box-shadow:var(--enh-shadow-card);
    overflow:hidden;
}
.enh-composer-head{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    padding:15px 18px;
    border-bottom:1px solid var(--enh-border);
    background:linear-gradient(180deg,#fcfcfd 0%,#f8fafc 100%);
}
.enh-composer-card.is-editing .enh-composer-head{
    background:linear-gradient(180deg,#eff6ff 0%,#e0edff 100%);
    border-bottom-color:rgba(37,99,235,.18);
}
.enh-composer-title{
    display:flex;
    align-items:center;
    gap:9px;
    min-width:0;
}
.enh-composer-title-icon{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    width:28px;
    height:28px;
    border-radius:8px;
    background:var(--enh-accent-soft);
    color:var(--enh-accent);
    flex:0 0 28px;
}
.enh-composer-card.is-editing .enh-composer-title-icon{
    background:var(--enh-accent);
    color:#fff;
}
.enh-composer-title-icon svg{width:15px;height:15px;}
.enh-composer-title h3{
    margin:0;
    font-size:15px;
    font-weight:700;
    color:var(--enh-text);
}
.enh-composer-body{
    padding:16px 18px 18px;
    display:flex;
    flex-direction:column;
    gap:14px;
}
.enh-composer-box{
    border:1px solid var(--enh-border-strong);
    border-radius:11px;
    background:var(--enh-surface);
    overflow:hidden;
    transition:border-color .15s ease,box-shadow .15s ease,background-color .15s ease;
}
.enh-composer-box:focus-within{
    border-color:#93c5fd;
    box-shadow:0 0 0 3px var(--enh-accent-ring);
}
.enh-composer-box.is-dragover{
    border-color:var(--enh-accent);
    background:#f0f7ff;
    box-shadow:0 0 0 3px var(--enh-accent-ring);
}
.enh-md-toolbar{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:6px;
    padding:7px 10px;
    border-bottom:1px solid rgba(15,23,42,.06);
    background:var(--enh-surface-subtle);
}
.enh-md-btns{
    display:flex;
    align-items:center;
    gap:2px;
    flex-wrap:wrap;
}
.enh-md-btn{
    appearance:none;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-width:26px;
    height:26px;
    padding:0 6px;
    border:0;
    border-radius:6px;
    background:transparent;
    color:var(--enh-muted);
    font-family:inherit;
    font-size:12px;
    font-weight:600;
    cursor:pointer;
    transition:background-color .14s ease,color .14s ease;
}
.enh-md-btn:hover{
    background:rgba(15,23,42,.07);
    color:var(--enh-text);
}
.enh-char-count{
    font-size:11px;
    color:var(--enh-subtle);
    white-space:nowrap;
}
.enh-composer-textarea{
    display:block;
    width:100%!important;
    min-height:132px;
    max-height:360px;
    padding:12px 13px!important;
    border:0!important;
    outline:0!important;
    box-shadow:none!important;
    background:transparent!important;
    color:var(--enh-text);
    font-family:inherit;
    font-size:14px;
    line-height:1.7;
    resize:vertical;
}
.enh-composer-textarea::placeholder{color:var(--enh-subtle);}

/* Composer Media Manager */
.enh-media-manager{
    padding:0 12px 10px;
    display:none;
}
.enh-media-manager.has-items{display:block;}
.enh-media-preview-grid{
    display:grid;
    grid-template-columns:repeat(4,minmax(0,1fr));
    gap:8px;
}
.enh-media-preview-item{
    position:relative;
    aspect-ratio:1 / 1;
    border-radius:9px;
    overflow:hidden;
    border:1px solid var(--enh-border);
    background:var(--enh-surface-subtle);
}
.enh-media-preview-item img{
    display:block;
    width:100%;
    height:100%;
    object-fit:cover;
    cursor:pointer;
}
.enh-media-preview-video{
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    gap:3px;
    width:100%;
    height:100%;
    background:#0f172a;
    color:#fff;
    font-size:11px;
    font-weight:600;
}
.enh-media-preview-controls{
    position:absolute;
    left:4px;
    right:4px;
    bottom:4px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:3px;
    opacity:0;
    transition:opacity .15s ease;
}
.enh-media-preview-item:hover .enh-media-preview-controls,
.enh-media-preview-item:focus-within .enh-media-preview-controls{opacity:1;}
.enh-media-ctrl-btn{
    appearance:none;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    width:22px;
    height:22px;
    padding:0;
    border:0;
    border-radius:6px;
    background:rgba(15,23,42,.74);
    color:#fff;
    font-size:12px;
    line-height:1;
    cursor:pointer;
}
.enh-media-ctrl-btn:hover{background:rgba(15,23,42,.92);}
.enh-media-ctrl-remove{
    position:absolute;
    top:4px;
    right:4px;
    width:21px;
    height:21px;
    border-radius:999px;
    background:rgba(15,23,42,.74);
    color:#fff;
    border:0;
    font-size:13px;
    line-height:1;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    cursor:pointer;
}
.enh-media-ctrl-remove:hover{background:var(--enh-danger);}

.enh-composer-media-bar{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:8px;
    flex-wrap:wrap;
    padding:8px 10px;
    border-top:1px solid rgba(15,23,42,.06);
    background:var(--enh-surface-subtle);
}
.enh-composer-media-btns{
    display:flex;
    align-items:center;
    gap:6px;
    flex-wrap:wrap;
}
.enh-media-status{
    font-size:11px;
    color:var(--enh-muted);
}
.enh-media-status.is-error{color:var(--enh-danger);}
.enh-media-status.is-ok{color:var(--enh-emerald);}
.enh-media-url-drawer{
    display:none;
    padding:10px;
    border-top:1px solid rgba(15,23,42,.06);
    background:#fff;
    gap:6px;
}
.enh-media-url-drawer.is-open{
    display:flex;
    align-items:center;
}
.enh-media-url-drawer input{
    flex:1 1 auto;
    min-width:0;
    height:32px;
    padding:0 10px!important;
    border:1px solid var(--enh-border-strong)!important;
    border-radius:7px!important;
    font-size:12px!important;
}

/* Form fields */
.enh-field{
    display:flex;
    flex-direction:column;
    gap:6px;
}
.enh-field-head{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:8px;
}
.enh-field label{
    margin:0;
    font-size:12px;
    font-weight:600;
    color:var(--enh-body);
}
.enh-field-hint{
    font-size:11px;
    color:var(--enh-subtle);
}
.enh-input{
    width:100%;
    height:36px;
    padding:0 11px!important;
    border:1px solid var(--enh-border-strong)!important;
    border-radius:8px!important;
    background:var(--enh-surface)!important;
    color:var(--enh-text)!important;
    font-size:13px!important;
    line-height:1.4;
    transition:border-color .15s ease,box-shadow .15s ease;
}
.enh-input:focus{
    outline:none!important;
    border-color:#93c5fd!important;
    box-shadow:0 0 0 3px var(--enh-accent-ring)!important;
}
.enh-quick-tags{
    display:flex;
    flex-wrap:wrap;
    gap:5px;
    margin-top:2px;
}
.enh-quick-tag{
    appearance:none;
    padding:2px 8px;
    border-radius:999px;
    border:1px solid var(--enh-border);
    background:var(--enh-surface-subtle);
    color:var(--enh-muted);
    font-family:inherit;
    font-size:11px;
    line-height:18px;
    cursor:pointer;
    transition:all .14s ease;
}
.enh-quick-tag:hover{
    border-color:rgba(37,99,235,.35);
    color:var(--enh-accent);
    background:var(--enh-accent-soft);
}
.enh-quick-tag.is-picked{
    border-color:var(--enh-accent);
    background:var(--enh-accent-soft);
    color:var(--enh-accent);
    font-weight:600;
}

/* Segmented Visibility */
.enh-segmented{
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:8px;
}
.enh-seg-option{
    position:relative;
    display:flex;
    align-items:center;
    gap:8px;
    padding:9px 11px;
    border:1px solid var(--enh-border-strong);
    border-radius:9px;
    background:var(--enh-surface);
    cursor:pointer;
    transition:all .15s ease;
    margin:0;
}
.enh-seg-option input{
    position:absolute;
    opacity:0;
    pointer-events:none;
}
.enh-seg-dot{
    width:8px;
    height:8px;
    border-radius:999px;
    flex:0 0 8px;
    background:var(--enh-subtle);
}
.enh-seg-option[data-status="public"] .enh-seg-dot{background:var(--enh-emerald);}
.enh-seg-option[data-status="private"] .enh-seg-dot{background:var(--enh-amber);}
.enh-seg-label{
    display:flex;
    flex-direction:column;
    gap:1px;
    min-width:0;
}
.enh-seg-label strong{
    font-size:13px;
    font-weight:600;
    color:var(--enh-text);
    line-height:1.25;
}
.enh-seg-label span{
    font-size:11px;
    color:var(--enh-muted);
    line-height:1.25;
}
.enh-seg-option:hover{
    background:var(--enh-surface-subtle);
}
.enh-seg-option.is-checked{
    border-color:var(--enh-accent);
    background:var(--enh-accent-soft);
    box-shadow:0 0 0 2px var(--enh-accent-ring);
}
.enh-seg-option.is-checked[data-status="private"]{
    border-color:#d97706;
    background:var(--enh-amber-soft);
    box-shadow:0 0 0 2px rgba(217,119,6,.16);
}

/* Location row */
.enh-input-group{
    display:flex;
    align-items:center;
    gap:6px;
}
.enh-input-group .enh-input{
    flex:1 1 auto;
    min-width:0;
}
.enh-locate-meta{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:8px;
    flex-wrap:wrap;
    font-size:11px;
    color:var(--enh-muted);
    min-height:16px;
}
.enh-locate-coords{
    font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;
    font-size:11px;
    color:var(--enh-subtle);
}
.enh-composer-submit-wrap{
    display:flex;
    flex-direction:column;
    gap:7px;
    padding-top:4px;
}
.enh-submit-btn{
    width:100%;
    height:40px;
    font-size:14px;
    border-radius:10px;
}
.enh-shortcut-hint{
    text-align:center;
    font-size:11px;
    color:var(--enh-subtle);
}

/* Lightbox modal */
.enh-lightbox{
    position:fixed;
    inset:0;
    z-index:10050;
    display:none;
    align-items:center;
    justify-content:center;
    padding:24px;
    background:rgba(15,23,42,.82);
    backdrop-filter:blur(4px);
}
.enh-lightbox.is-open{display:flex;}
.enh-lightbox-inner{
    position:relative;
    max-width:min(92vw,980px);
    max-height:88vh;
    display:flex;
    flex-direction:column;
    align-items:center;
    gap:12px;
}
.enh-lightbox-img{
    max-width:100%;
    max-height:calc(88vh - 54px);
    border-radius:12px;
    box-shadow:0 20px 50px rgba(0,0,0,.45);
    background:#0f172a;
}
.enh-lightbox-bar{
    display:flex;
    align-items:center;
    gap:10px;
    padding:6px 14px;
    border-radius:999px;
    background:rgba(15,23,42,.75);
    border:1px solid rgba(255,255,255,.15);
    color:#e2e8f0;
    font-size:12px;
}
.enh-lightbox-bar a,
.enh-lightbox-bar button{
    appearance:none;
    border:0;
    background:transparent;
    color:#fff;
    font-size:12px;
    font-weight:500;
    cursor:pointer;
    padding:2px 6px;
    border-radius:6px;
    text-decoration:none!important;
}
.enh-lightbox-bar a:hover,
.enh-lightbox-bar button:hover{
    background:rgba(255,255,255,.14);
}
.enh-lightbox-close{
    position:fixed;
    top:18px;
    right:20px;
    width:38px;
    height:38px;
    border-radius:999px;
    border:1px solid rgba(255,255,255,.22);
    background:rgba(15,23,42,.68);
    color:#fff;
    font-size:20px;
    line-height:1;
    cursor:pointer;
}
.enh-lightbox-close:hover{background:rgba(15,23,42,.95);}

@media (max-height: 760px){
    .enh-composer-card{position:static;}
}
@media (max-width: 1120px){
    .enh-moments-grid{grid-template-columns:minmax(0,1fr) 364px;gap:18px;}
}
@media (max-width: 920px){
    .enh-moments-grid{grid-template-columns:minmax(0,1fr);}
    .enh-composer-card{position:static;}
    .enh-moments-grid.is-editing-mode .enh-composer-col{order:-1;}
    .enh-mobile-compose-btn{display:inline-flex;}
}
@media (max-width: 640px){
    .enh-moments-hero{padding:14px 16px;}
    .enh-feed-toolbar{padding:14px 14px;}
    .enh-bulkbar{padding:10px 14px;}
    .enh-moment-item{padding:14px;}
    .enh-search-box{width:100%;}
    .enh-filter-form{width:100%;}
    .enh-filter-form .enh-select{flex:1 1 auto;}
    .enh-media-tile{width:68px;height:68px;}
    .enh-media-preview-grid{grid-template-columns:repeat(3,minmax(0,1fr));}
    .enh-media-preview-controls{opacity:1;}
}
@media (prefers-reduced-motion: reduce){
    .enh-moments-app *,
    .enh-moments-app *::before,
    .enh-moments-app *::after{
        transition:none!important;
        animation:none!important;
    }
}
</style>

<?php include 'manage-layout-start.php'; ?>
            <div class="col-mb-12 enh-moments-col">
                <?php
                $enhancementCurrentTab = 'moments';
                $enhancementTabPreset = 'core';
                include 'manage-tabs.php';
                ?>
            </div>

            <div class="col-mb-12 enh-moments-col">
                <div class="enh-moments-app" id="enh-moments-app">
                    <?php if ($momentsError !== ''): ?>
                    <div class="enh-moments-alert is-error" role="alert">
                        <span><?php echo $momentsEscape(_t('瞬间数据读取失败：') . $momentsError); ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if ($momentsNotice !== ''): ?>
                    <div class="enh-moments-alert is-notice" role="status">
                        <span><?php echo $momentsEscape($momentsNotice); ?></span>
                    </div>
                    <?php endif; ?>

                    <header class="enh-moments-hero">
                        <div class="enh-moments-hero-brand">
                            <span class="enh-moments-hero-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.9 4.7L19 9.5l-4.2 3.1 1.4 5-4.2-2.7-4.2 2.7 1.4-5L5 9.5l5.1-1.8L12 3z"/></svg>
                            </span>
                            <div class="enh-moments-hero-text">
                                <h2><?php _e('瞬间管理'); ?></h2>
                                <p><?php _e('支持图片上传、拖拽粘贴、话题标签、定时回溯与公开/私密快捷切换'); ?></p>
                            </div>
                        </div>
                        <div class="enh-moments-hero-right">
                            <div class="enh-moments-stats">
                                <span class="enh-moments-stat"><span><?php _e('总计'); ?></span><strong><?php echo $momentsCounts['all']; ?></strong></span>
                                <span class="enh-moments-stat is-public"><span><?php _e('公开'); ?></span><strong><?php echo $momentsCounts['public']; ?></strong></span>
                                <span class="enh-moments-stat is-private"><span><?php _e('私密'); ?></span><strong><?php echo $momentsCounts['private']; ?></strong></span>
                                <span class="enh-moments-stat is-likes"><span><?php _e('获赞'); ?></span><strong><?php echo $momentsCounts['likes']; ?></strong></span>
                            </div>
                            <a class="enh-btn is-soft enh-mobile-compose-btn" href="#enh-moment-composer">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>
                                <span><?php echo $momentsEditingMid > 0 ? _t('回到编辑') : _t('写瞬间'); ?></span>
                            </a>
                            <a class="enh-btn" href="<?php $options->adminUrl('options-plugin.php?config=Enhancement'); ?>">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.6.85 1 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                                <span><?php _e('插件设置'); ?></span>
                            </a>
                        </div>
                    </header>

                    <div class="enh-moments-grid<?php if ($momentsEditingMid > 0): ?> is-editing-mode<?php endif; ?>">
                        <section class="enh-moments-feed-card" role="main">
                            <div class="enh-feed-toolbar">
                                <div class="enh-feed-toolbar-top">
                                    <ul class="enh-status-tabs">
                                        <?php foreach (array('' => _t('全部'), 'public' => _t('公开'), 'private' => _t('私密')) as $filterKey => $filterLabel): ?>
                                        <li<?php if ($momentsStatusFilter === $filterKey): ?> class="current"<?php endif; ?>>
                                            <a href="<?php echo $momentsEscape($momentsUrl(array('status' => $filterKey, 'page' => ''))); ?>">
                                                <span><?php echo $filterLabel; ?></span>
                                                <span class="num"><?php echo $momentsCounts[$filterKey === '' ? 'all' : $filterKey]; ?></span>
                                            </a>
                                        </li>
                                        <?php endforeach; ?>
                                    </ul>

                                    <form class="enh-filter-form" method="get" action="<?php $options->adminUrl('extending.php'); ?>" role="search" id="enh-moments-filter-form">
                                        <input type="hidden" name="panel" value="Enhancement/manage-moments.php" />
                                        <?php if ($momentsStatusFilter !== ''): ?>
                                        <input type="hidden" name="status" value="<?php echo $momentsEscape($momentsStatusFilter); ?>" />
                                        <?php endif; ?>
                                        <?php if ($momentsTagFilter !== ''): ?>
                                        <input type="hidden" name="tag" value="<?php echo $momentsEscape($momentsTagFilter); ?>" />
                                        <?php endif; ?>

                                        <select name="source" class="enh-select" aria-label="<?php _e('按来源筛选'); ?>" onchange="this.form.submit()">
                                            <option value=""><?php _e('全部来源'); ?></option>
                                            <?php foreach ($momentsSourceLabels as $srcKey => $srcLabel): ?>
                                            <option value="<?php echo $momentsEscape($srcKey); ?>"<?php if ($momentsSourceFilter === $srcKey): ?> selected<?php endif; ?>><?php echo $momentsEscape($srcLabel); ?></option>
                                            <?php endforeach; ?>
                                        </select>

                                        <select name="sort" class="enh-select" aria-label="<?php _e('排序方式'); ?>" onchange="this.form.submit()">
                                            <option value="newest"<?php if ($momentsSort === 'newest'): ?> selected<?php endif; ?>><?php _e('最新优先'); ?></option>
                                            <option value="oldest"<?php if ($momentsSort === 'oldest'): ?> selected<?php endif; ?>><?php _e('最早优先'); ?></option>
                                            <option value="likes"<?php if ($momentsSort === 'likes'): ?> selected<?php endif; ?>><?php _e('最多点赞'); ?></option>
                                        </select>

                                        <div class="enh-search-box">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                                            <input type="text" name="keywords" placeholder="<?php _e('搜索正文、标签或位置…'); ?>" value="<?php echo $momentsEscape($momentsKeywords); ?>" />
                                            <?php if ($momentsKeywords !== ''): ?>
                                            <a class="enh-search-clear" href="<?php echo $momentsEscape($momentsUrl(array('keywords' => '', 'page' => ''))); ?>" title="<?php _e('清空搜索'); ?>">&times;</a>
                                            <?php endif; ?>
                                        </div>
                                        <button type="submit" class="enh-btn"><?php _e('搜索'); ?></button>
                                    </form>
                                </div>

                                <?php if (!empty($momentsPopularTags)): ?>
                                <div class="enh-popular-tags">
                                    <span class="enh-popular-tags-label"><?php _e('标签'); ?></span>
                                    <?php foreach ($momentsPopularTags as $tagMeta): ?>
                                    <?php $isTagActive = $momentsTagFilter !== '' && $momentsToLower($momentsTagFilter) === $momentsToLower($tagMeta['name']); ?>
                                    <a class="enh-tag-chip<?php if ($isTagActive): ?> is-active<?php endif; ?>" href="<?php echo $momentsEscape($momentsUrl(array('tag' => $isTagActive ? '' : $tagMeta['name'], 'page' => ''))); ?>">
                                        <span>#<?php echo $momentsEscape($tagMeta['name']); ?></span>
                                        <span class="cnt"><?php echo intval($tagMeta['count']); ?></span>
                                    </a>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>

                                <?php if ($momentsFiltered): ?>
                                <div class="enh-active-filters">
                                    <span><?php _e('当前筛选：'); ?></span>
                                    <?php if ($momentsStatusFilter !== ''): ?>
                                    <span class="enh-active-pill"><?php echo $momentsStatusFilter === 'private' ? _t('私密') : _t('公开'); ?> <a href="<?php echo $momentsEscape($momentsUrl(array('status' => '', 'page' => ''))); ?>">&times;</a></span>
                                    <?php endif; ?>
                                    <?php if ($momentsSourceFilter !== '' && isset($momentsSourceLabels[$momentsSourceFilter])): ?>
                                    <span class="enh-active-pill"><?php echo $momentsEscape(_t('来源：') . $momentsSourceLabels[$momentsSourceFilter]); ?> <a href="<?php echo $momentsEscape($momentsUrl(array('source' => '', 'page' => ''))); ?>">&times;</a></span>
                                    <?php endif; ?>
                                    <?php if ($momentsTagFilter !== ''): ?>
                                    <span class="enh-active-pill">#<?php echo $momentsEscape($momentsTagFilter); ?> <a href="<?php echo $momentsEscape($momentsUrl(array('tag' => '', 'page' => ''))); ?>">&times;</a></span>
                                    <?php endif; ?>
                                    <?php if ($momentsKeywords !== ''): ?>
                                    <span class="enh-active-pill"><?php echo $momentsEscape(_t('关键词：') . $momentsKeywords); ?> <a href="<?php echo $momentsEscape($momentsUrl(array('keywords' => '', 'page' => ''))); ?>">&times;</a></span>
                                    <?php endif; ?>
                                    <a class="enh-reset-link" href="<?php echo $momentsEscape($momentsUrl(array('status' => '', 'source' => '', 'tag' => '', 'keywords' => '', 'sort' => 'newest', 'page' => ''))); ?>"><?php _e('重置全部'); ?></a>
                                </div>
                                <?php endif; ?>
                            </div>

                            <form method="post" name="manage_moments" id="enh-manage-moments-form" class="operate-form" action="<?php echo $momentsEscape($momentsDeleteAction); ?>">
                                <?php foreach ($returnFields as $rk => $rv): ?>
                                    <?php if ($rv !== ''): ?>
                                    <input type="hidden" name="<?php echo $momentsEscape($rk); ?>" value="<?php echo $momentsEscape($rv); ?>" />
                                    <?php endif; ?>
                                <?php endforeach; ?>

                                <div class="enh-bulkbar">
                                    <div class="enh-bulkbar-left">
                                        <label class="enh-check-label">
                                            <input type="checkbox" class="enh-checkbox" id="enh-select-all" />
                                            <span><?php _e('全选本页'); ?></span>
                                        </label>
                                        <span class="enh-selected-badge" id="enh-selected-badge"></span>
                                    </div>
                                    <div class="enh-bulkbar-actions">
                                        <button type="button" class="enh-btn is-sm" data-bulk-action="<?php echo $momentsEscape($momentsPublicAction); ?>" disabled><?php _e('设为公开'); ?></button>
                                        <button type="button" class="enh-btn is-sm" data-bulk-action="<?php echo $momentsEscape($momentsPrivateAction); ?>" disabled><?php _e('设为私密'); ?></button>
                                        <button type="button" class="enh-btn is-sm is-danger" data-bulk-action="<?php echo $momentsEscape($momentsDeleteAction); ?>" data-bulk-confirm="<?php _e('确定要删除选中的瞬间吗？删除后不可恢复。'); ?>" disabled><?php _e('删除'); ?></button>
                                    </div>
                                </div>

                                <?php if (!empty($moments)): ?>
                                <ul class="enh-feed-list" id="enh-feed-list">
                                    <?php foreach ($moments as $moment): ?>
                                    <?php
                                        $mid = intval($moment['mid']);
                                        $editUrl = $momentsUrl(array('mid' => $mid, 'page' => $momentsPage > 1 ? $momentsPage : ''));
                                        $rawText = trim((string)$moment['content']);
                                        $tags = Enhancement_MomentsHelper::parseTags(isset($moment['tags']) ? $moment['tags'] : '');
                                        $media = Enhancement_MomentsHelper::parseMedia(isset($moment['media']) ? $moment['media'] : '');
                                        $status = Enhancement_Plugin::normalizeMomentStatus(isset($moment['status']) ? $moment['status'] : '', 'public');
                                        $source = Enhancement_Plugin::normalizeMomentSource(isset($moment['source']) ? $moment['source'] : '', 'web');
                                        $address = isset($moment['location_address']) ? trim((string)$moment['location_address']) : '';
                                        $latitude = isset($moment['latitude']) ? trim((string)$moment['latitude']) : '';
                                        $longitude = isset($moment['longitude']) ? trim((string)$moment['longitude']) : '';
                                        $location = $address !== '' ? $address : (($latitude !== '' && $longitude !== '') ? $latitude . ', ' . $longitude : '');
                                        $created = isset($moment['created']) && is_numeric($moment['created']) ? intval($moment['created']) : 0;
                                        $likes = isset($moment['likes']) && is_numeric($moment['likes']) ? max(0, intval($moment['likes'])) : 0;
                                        $commentCount = isset($momentsCommentCounts[$mid]) ? intval($momentsCommentCounts[$mid]) : 0;
                                        $isLongText = Typecho_Common::strLen($rawText) > 220 || substr_count($rawText, "\n") >= 4;
                                        $photoUrls = array();
                                        foreach ($media as $mItem) {
                                            if ($mItem['type'] !== 'VIDEO') {
                                                $photoUrls[] = $mItem['url'];
                                            }
                                        }
                                    ?>
                                    <li class="enh-moment-item<?php if ($mid === $momentsEditingMid): ?> is-editing<?php endif; ?>" id="moment-<?php echo $mid; ?>">
                                        <div class="enh-moment-check">
                                            <input type="checkbox" class="enh-checkbox enh-row-check" value="<?php echo $mid; ?>" name="mid[]" aria-label="<?php echo $momentsEscape(_t('选择瞬间 #%d', $mid)); ?>" />
                                        </div>
                                        <div class="enh-moment-main">
                                            <div class="enh-moment-head">
                                                <div class="enh-moment-badges">
                                                    <span class="enh-mid-tag">#<?php echo $mid; ?></span>
                                                    <?php if ($status === 'private'): ?>
                                                    <span class="enh-status-pill is-private">
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                                        <span><?php _e('私密'); ?></span>
                                                    </span>
                                                    <?php else: ?>
                                                    <span class="enh-status-pill is-public"><?php _e('公开'); ?></span>
                                                    <?php endif; ?>
                                                    <span class="enh-source-pill src-<?php echo $momentsEscape($source); ?>"><?php echo $momentsEscape($momentsSourceLabels[$source]); ?></span>
                                                    <?php if ($created > 0): ?>
                                                    <time class="enh-time-text" datetime="<?php echo $momentsEscape(date('c', $created)); ?>"><?php echo (new Typecho_Date($created))->format('Y-m-d H:i'); ?></time>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="enh-moment-actions">
                                                    <button type="button" class="enh-icon-action" data-single-action="<?php echo $momentsEscape($momentsToggleAction); ?>" data-mid="<?php echo $mid; ?>" title="<?php echo $status === 'private' ? _t('切换为公开') : _t('切换为私密'); ?>">
                                                        <?php if ($status === 'private'): ?>
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                                        <span><?php _e('公开'); ?></span>
                                                        <?php else: ?>
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                                        <span><?php _e('私密'); ?></span>
                                                        <?php endif; ?>
                                                    </button>
                                                    <a class="enh-icon-action is-edit" href="<?php echo $momentsEscape($editUrl); ?>">
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 1 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                                        <span><?php _e('编辑'); ?></span>
                                                    </a>
                                                    <button type="button" class="enh-icon-action is-delete" data-single-action="<?php echo $momentsEscape($momentsDeleteAction); ?>" data-mid="<?php echo $mid; ?>" data-confirm="<?php _e('你确认要删除这条瞬间吗?'); ?>">
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                                        <span><?php _e('删除'); ?></span>
                                                    </button>
                                                </div>
                                            </div>

                                            <div class="enh-moment-content-wrap">
                                                <?php if ($rawText !== ''): ?>
                                                <div class="enh-moment-content<?php if ($isLongText): ?> is-clamped<?php endif; ?>"><?php echo $momentsEscape($rawText); ?></div>
                                                <?php if ($isLongText): ?>
                                                <button type="button" class="enh-expand-btn" data-toggle-expand><?php _e('展开全文'); ?></button>
                                                <?php endif; ?>
                                                <?php else: ?>
                                                <div class="enh-moment-content is-empty"><?php _e('（无文字内容）'); ?></div>
                                                <?php endif; ?>
                                            </div>

                                            <?php if (!empty($media)): ?>
                                            <div class="enh-moment-media" data-gallery="<?php echo $momentsEscape(json_encode($photoUrls, $momentsJsonFlags)); ?>">
                                                <?php
                                                    $maxThumbs = 6;
                                                    $photoIndex = 0;
                                                ?>
                                                <?php foreach (array_slice($media, 0, $maxThumbs) as $mediaIndex => $item): ?>
                                                    <?php if ($mediaIndex === ($maxThumbs - 1) && count($media) > $maxThumbs): ?>
                                                    <a class="enh-media-tile is-more" href="<?php echo $momentsEscape($editUrl); ?>">+<?php echo count($media) - ($maxThumbs - 1); ?></a>
                                                    <?php elseif ($item['type'] === 'VIDEO'): ?>
                                                    <a class="enh-media-tile is-video" href="<?php echo $momentsEscape($item['url']); ?>" target="_blank" rel="noopener noreferrer">
                                                        <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><polygon points="6 4 20 12 6 20 6 4"/></svg>
                                                        <span><?php _e('视频'); ?></span>
                                                    </a>
                                                    <?php else: ?>
                                                    <button type="button" class="enh-media-tile" data-lightbox-index="<?php echo $photoIndex; ?>" title="<?php _e('点击查看大图'); ?>">
                                                        <img src="<?php echo $momentsEscape($item['url']); ?>" alt="" loading="lazy" referrerpolicy="no-referrer" />
                                                    </button>
                                                    <?php $photoIndex++; ?>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php endif; ?>

                                            <div class="enh-moment-footer">
                                                <div class="enh-moment-tags">
                                                    <?php foreach ($tags as $tag): ?>
                                                    <a class="enh-moment-tag" href="<?php echo $momentsEscape($momentsUrl(array('tag' => $tag, 'page' => ''))); ?>">#<?php echo $momentsEscape($tag); ?></a>
                                                    <?php endforeach; ?>
                                                </div>
                                                <div class="enh-moment-meta-right">
                                                    <?php if ($location !== ''): ?>
                                                    <span class="enh-meta-chip" title="<?php echo $momentsEscape($location); ?>">
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                                        <span><?php echo $momentsEscape($location); ?></span>
                                                    </span>
                                                    <?php endif; ?>
                                                    <span class="enh-meta-chip is-likes" title="<?php _e('点赞数'); ?>">
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                                                        <span><?php echo $likes; ?></span>
                                                    </span>
                                                    <?php if ($commentCount > 0): ?>
                                                    <span class="enh-meta-chip is-comments" title="<?php _e('评论数'); ?>">
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                                                        <span><?php echo $commentCount; ?></span>
                                                    </span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </li>
                                    <?php endforeach; ?>
                                </ul>
                                <?php else: ?>
                                <div class="enh-empty-state">
                                    <div class="enh-empty-icon">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                                    </div>
                                    <?php if ($momentsFiltered): ?>
                                    <h4><?php _e('没有符合条件的瞬间'); ?></h4>
                                    <p><?php _e('尝试放宽筛选条件，或清空关键词重新查找'); ?></p>
                                    <a class="enh-btn is-soft" href="<?php echo $momentsEscape($momentsUrl(array('status' => '', 'source' => '', 'tag' => '', 'keywords' => '', 'sort' => 'newest', 'page' => ''))); ?>"><?php _e('查看全部瞬间'); ?></a>
                                    <?php else: ?>
                                    <h4><?php _e('还没有任何瞬间'); ?></h4>
                                    <p><?php _e('在右侧编辑器写下第一条日常动态吧，支持文字、图片与定位'); ?></p>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                            </form>

                            <?php if ($momentsTotal > 0): ?>
                            <div class="enh-pager-bar">
                                <span><?php echo _t('第 %d / %d 页 · 共 %d 条瞬间', $momentsPage, $momentsTotalPages, $momentsTotal); ?></span>
                                <?php if ($momentsTotal > $momentsPageSize): ?>
                                <ul class="typecho-pager">
                                    <?php
                                    $momentsNav = new Typecho_Widget_Helper_PageNavigator_Box($momentsTotal, $momentsPage, $momentsPageSize, $momentsUrl(array('page' => '{page}')));
                                    $momentsNav->render(_t('&laquo;'), _t('&raquo;'));
                                    ?>
                                </ul>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </section>

                        <aside class="enh-composer-col" role="form" id="enh-moment-composer">
                            <div class="enh-composer-card<?php if ($momentsEditingMid > 0): ?> is-editing<?php endif; ?>">
                                <div class="enh-composer-head">
                                    <div class="enh-composer-title">
                                        <span class="enh-composer-title-icon" aria-hidden="true">
                                            <?php if ($momentsEditingMid > 0): ?>
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 1 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                            <?php else: ?>
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 2 11 13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                                            <?php endif; ?>
                                        </span>
                                        <h3><?php echo $momentsEditingMid > 0 ? _t('编辑瞬间 #%d', $momentsEditingMid) : _t('发布瞬间'); ?></h3>
                                    </div>
                                    <?php if ($momentsEditingMid > 0): ?>
                                    <a class="enh-btn is-sm" href="<?php echo $momentsEscape($momentsUrl(array('page' => $momentsPage > 1 ? $momentsPage : ''))); ?>"><?php _e('取消编辑'); ?></a>
                                    <?php endif; ?>
                                </div>

                                <form method="post" action="<?php echo $momentsEscape($momentsFormAction); ?>" id="enh-moment-form" class="enh-composer-body">
                                    <input type="hidden" name="do" value="<?php echo $momentsEditingMid > 0 ? 'update' : 'insert'; ?>" />
                                    <input type="hidden" name="mid" value="<?php echo $momentsEditingMid > 0 ? $momentsEditingMid : ''; ?>" />
                                    <input type="hidden" name="media" id="enh-moment-media-input" value="<?php echo $momentsEscape($editorMediaJson); ?>" />
                                    <input type="hidden" name="latitude" id="enh-moment-lat" value="<?php echo $momentsEscape($editorLatitude); ?>" />
                                    <input type="hidden" name="longitude" id="enh-moment-lng" value="<?php echo $momentsEscape($editorLongitude); ?>" />
                                    <?php foreach ($returnFields as $rk => $rv): ?>
                                        <?php if ($rv !== ''): ?>
                                        <input type="hidden" name="<?php echo $momentsEscape($rk); ?>" value="<?php echo $momentsEscape($rv); ?>" />
                                        <?php endif; ?>
                                    <?php endforeach; ?>

                                    <div class="enh-composer-box" id="enh-composer-dropzone">
                                        <div class="enh-md-toolbar">
                                            <div class="enh-md-btns">
                                                <button type="button" class="enh-md-btn" data-md-wrap="**|**" title="<?php _e('加粗'); ?>"><strong>B</strong></button>
                                                <button type="button" class="enh-md-btn" data-md-wrap="*|*" title="<?php _e('斜体'); ?>"><em>I</em></button>
                                                <button type="button" class="enh-md-btn" data-md-wrap="`|`" title="<?php _e('行内代码'); ?>">&lt;/&gt;</button>
                                                <button type="button" class="enh-md-btn" data-md-prefix="> " title="<?php _e('引用'); ?>">&ldquo;&rdquo;</button>
                                                <button type="button" class="enh-md-btn" data-md-wrap="[|](https://)" title="<?php _e('链接'); ?>"><?php _e('链接'); ?></button>
                                                <button type="button" class="enh-md-btn" data-md-wrap="#|" title="<?php _e('插入话题标签'); ?>">#</button>
                                            </div>
                                            <span class="enh-char-count" id="enh-char-count">0 字</span>
                                        </div>

                                        <textarea name="content" id="enh-moment-content" class="enh-composer-textarea" placeholder="<?php _e('记录此刻的想法、见闻或生活片段… 支持拖拽或粘贴图片直接上传'); ?>"><?php echo $momentsEscape($editorContent); ?></textarea>

                                        <div class="enh-media-manager<?php if (!empty($editorMedia)): ?> has-items<?php endif; ?>" id="enh-media-manager">
                                            <div class="enh-media-preview-grid" id="enh-media-preview-grid"></div>
                                        </div>

                                        <div class="enh-media-url-drawer" id="enh-media-url-drawer">
                                            <input type="url" id="enh-media-url-input" placeholder="<?php _e('输入图片或视频链接（https://...）'); ?>" />
                                            <button type="button" class="enh-btn is-sm is-soft" id="enh-media-url-add"><?php _e('添加'); ?></button>
                                        </div>

                                        <div class="enh-composer-media-bar">
                                            <div class="enh-composer-media-btns">
                                                <button type="button" class="enh-btn is-sm" id="enh-media-upload-btn">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                                                    <span><?php _e('上传图片'); ?></span>
                                                </button>
                                                <button type="button" class="enh-btn is-sm" id="enh-media-url-toggle">
                                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
                                                    <span><?php _e('外链'); ?></span>
                                                </button>
                                                <input type="file" id="enh-media-file-input" accept="image/jpeg,image/png,image/gif,image/webp" multiple style="display:none;" />
                                            </div>
                                            <span class="enh-media-status" id="enh-media-status"><?php echo $s3UploadActive ? _t('S3 对象存储 · 最多 20 项') : _t('本地上传 · 最多 20 项'); ?></span>
                                        </div>
                                    </div>

                                    <div class="enh-field">
                                        <div class="enh-field-head">
                                            <label for="enh-moment-tags"><?php _e('标签'); ?></label>
                                            <span class="enh-field-hint"><?php _e('逗号分隔，留空自动提取 #话题'); ?></span>
                                        </div>
                                        <input type="text" id="enh-moment-tags" name="tags" class="enh-input" maxlength="200" placeholder="<?php _e('如：生活, 随记, 摄影'); ?>" value="<?php echo $momentsEscape($editorTags); ?>" />
                                        <?php if (!empty($momentsPopularTags)): ?>
                                        <div class="enh-quick-tags" id="enh-quick-tags">
                                            <?php foreach (array_slice($momentsPopularTags, 0, 10) as $tagMeta): ?>
                                            <button type="button" class="enh-quick-tag" data-quick-tag="<?php echo $momentsEscape($tagMeta['name']); ?>">#<?php echo $momentsEscape($tagMeta['name']); ?></button>
                                            <?php endforeach; ?>
                                        </div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="enh-field">
                                        <div class="enh-field-head">
                                            <label><?php _e('可见状态'); ?></label>
                                        </div>
                                        <div class="enh-segmented" id="enh-status-segmented">
                                            <label class="enh-seg-option<?php if ($editorStatus === 'public'): ?> is-checked<?php endif; ?>" data-status="public">
                                                <input type="radio" name="status" value="public"<?php if ($editorStatus === 'public'): ?> checked<?php endif; ?> />
                                                <span class="enh-seg-dot"></span>
                                                <span class="enh-seg-label">
                                                    <strong><?php _e('公开'); ?></strong>
                                                    <span><?php _e('前台与公开 API 可见'); ?></span>
                                                </span>
                                            </label>
                                            <label class="enh-seg-option<?php if ($editorStatus === 'private'): ?> is-checked<?php endif; ?>" data-status="private">
                                                <input type="radio" name="status" value="private"<?php if ($editorStatus === 'private'): ?> checked<?php endif; ?> />
                                                <span class="enh-seg-dot"></span>
                                                <span class="enh-seg-label">
                                                    <strong><?php _e('私密'); ?></strong>
                                                    <span><?php _e('仅后台与 Token 可见'); ?></span>
                                                </span>
                                            </label>
                                        </div>
                                    </div>

                                    <div class="enh-field">
                                        <div class="enh-field-head">
                                            <label for="enh-moment-address"><?php _e('定位位置'); ?></label>
                                            <span class="enh-field-hint"><?php echo $mapKeyConfigured ? _t('腾讯地图逆地址解析') : _t('仅获取经纬度'); ?></span>
                                        </div>
                                        <div class="enh-input-group">
                                            <input type="text" id="enh-moment-address" name="location_address" class="enh-input" maxlength="255" placeholder="<?php _e('可选，如：上海 · 静安'); ?>" value="<?php echo $momentsEscape($editorAddress); ?>" />
                                            <button type="button" class="enh-btn" id="enhancement-moment-locate-btn" data-map-key="<?php echo $momentsEscape($tencentMapKey); ?>" data-map-key-ready="<?php echo $mapKeyConfigured ? '1' : '0'; ?>">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                                <span><?php _e('定位'); ?></span>
                                            </button>
                                            <button type="button" class="enh-btn" id="enh-moment-locate-clear" title="<?php _e('清除定位'); ?>" style="<?php echo ($editorAddress === '' && $editorLatitude === '' && $editorLongitude === '') ? 'display:none;' : ''; ?>">&times;</button>
                                        </div>
                                        <div class="enh-locate-meta">
                                            <span id="enhancement-moment-locate-status"></span>
                                            <span class="enh-locate-coords" id="enh-locate-coords"><?php echo ($editorLatitude !== '' && $editorLongitude !== '') ? $momentsEscape($editorLatitude . ', ' . $editorLongitude) : ''; ?></span>
                                        </div>
                                    </div>

                                    <div class="enh-field">
                                        <div class="enh-field-head">
                                            <label for="enh-moment-created"><?php _e('发布时间'); ?></label>
                                            <span class="enh-field-hint"><?php _e('留空默认使用当前时间'); ?></span>
                                        </div>
                                        <div class="enh-input-group">
                                            <input type="datetime-local" id="enh-moment-created" name="created" class="enh-input" value="<?php echo $momentsEscape($editorCreated); ?>" />
                                            <button type="button" class="enh-btn" id="enh-created-clear" title="<?php _e('恢复默认当前时间'); ?>"><?php _e('重置'); ?></button>
                                        </div>
                                    </div>

                                    <div class="enh-composer-submit-wrap">
                                        <button type="submit" class="enh-btn is-primary enh-submit-btn" id="enh-moment-submit-btn">
                                            <?php echo $momentsEditingMid > 0 ? _t('保存修改') : _t('发布瞬间'); ?>
                                        </button>
                                        <div class="enh-shortcut-hint"><?php _e('快捷键 Ctrl / ⌘ + Enter 提交'); ?></div>
                                    </div>
                                </form>
                            </div>
                        </aside>
                    </div>
                </div>
            </div>

            <div class="enh-lightbox" id="enh-lightbox" role="dialog" aria-modal="true" aria-label="<?php _e('图片预览'); ?>">
                <button type="button" class="enh-lightbox-close" id="enh-lightbox-close" aria-label="<?php _e('关闭'); ?>">&times;</button>
                <div class="enh-lightbox-inner">
                    <img src="" alt="" class="enh-lightbox-img" id="enh-lightbox-img" referrerpolicy="no-referrer" />
                    <div class="enh-lightbox-bar">
                        <button type="button" id="enh-lightbox-prev">&lsaquo; <?php _e('上一张'); ?></button>
                        <span id="enh-lightbox-counter">1 / 1</span>
                        <button type="button" id="enh-lightbox-next"><?php _e('下一张'); ?> &rsaquo;</button>
                        <a href="#" target="_blank" rel="noopener noreferrer" id="enh-lightbox-open"><?php _e('查看原图'); ?></a>
                    </div>
                </div>
            </div>
<?php include 'manage-layout-end.php'; ?>

<?php
include 'manage-page-assets.php';
?>
<script type="text/javascript">
(function ($) {
    var CONFIG = <?php echo json_encode(array(
        'uploadUrl' => $momentsUploadAction,
        'initialMedia' => $editorMedia,
        'maxMedia' => 20,
        'editingMid' => $momentsEditingMid
    ), $momentsJsonFlags); ?>;

    $(document).ready(function () {
        var $app = $('#enh-moments-app');
        $app.closest('.body.container').addClass('enh-moments-container');

        // 1. Bulk selection & single row POST actions
        var $manageForm = $('#enh-manage-moments-form');
        var $selectAll = $('#enh-select-all');
        var $rowChecks = $('.enh-row-check');
        var $selectedBadge = $('#enh-selected-badge');
        var $bulkButtons = $('[data-bulk-action]');

        function refreshSelectionState() {
            var total = $rowChecks.length;
            var checked = $rowChecks.filter(':checked').length;
            $rowChecks.each(function () {
                $(this).closest('.enh-moment-item').toggleClass('is-selected', this.checked);
            });
            $selectAll.prop('checked', total > 0 && checked === total);
            $selectAll.prop('indeterminate', checked > 0 && checked < total);
            $bulkButtons.prop('disabled', checked === 0);
            if (checked > 0) {
                $selectedBadge.text('已选 ' + checked + ' 条').addClass('is-visible');
            } else {
                $selectedBadge.text('').removeClass('is-visible');
            }
        }

        $selectAll.on('change', function () {
            $rowChecks.prop('checked', this.checked);
            refreshSelectionState();
        });

        $rowChecks.on('change', refreshSelectionState);
        refreshSelectionState();

        $bulkButtons.on('click', function () {
            var checked = $rowChecks.filter(':checked').length;
            if (!checked) {
                return;
            }
            var confirmText = $(this).attr('data-bulk-confirm');
            if (confirmText && !window.confirm(confirmText)) {
                return;
            }
            $manageForm.attr('action', $(this).attr('data-bulk-action')).trigger('submit');
        });

        $(document).on('click', '[data-single-action]', function () {
            var $btn = $(this);
            var confirmText = $btn.attr('data-confirm');
            if (confirmText && !window.confirm(confirmText)) {
                return;
            }
            var mid = $btn.attr('data-mid');
            var actionUrl = $btn.attr('data-single-action');
            var $tmpForm = $('<form>', { method: 'post', action: actionUrl, style: 'display:none;' });
            $tmpForm.append($('<input>', { type: 'hidden', name: 'mid[]', value: mid }));
            $manageForm.find('input[type="hidden"][name^="return_"]').each(function () {
                $tmpForm.append($('<input>', { type: 'hidden', name: this.name, value: this.value }));
            });
            $('body').append($tmpForm);
            $tmpForm.trigger('submit');
        });

        // 2. Expand / collapse long moment text
        $(document).on('click', '[data-toggle-expand]', function () {
            var $btn = $(this);
            var $content = $btn.prev('.enh-moment-content');
            var expanded = !$content.hasClass('is-clamped');
            $content.toggleClass('is-clamped', expanded);
            $btn.text(expanded ? '展开全文' : '收起');
        });

        // 3. Lightbox modal
        var $lightbox = $('#enh-lightbox');
        var $lbImg = $('#enh-lightbox-img');
        var $lbCounter = $('#enh-lightbox-counter');
        var $lbOpen = $('#enh-lightbox-open');
        var $lbPrev = $('#enh-lightbox-prev');
        var $lbNext = $('#enh-lightbox-next');
        var lbList = [];
        var lbIndex = 0;

        function renderLightbox() {
            if (!lbList.length) {
                return;
            }
            lbIndex = (lbIndex + lbList.length) % lbList.length;
            var url = lbList[lbIndex];
            $lbImg.attr('src', url);
            $lbOpen.attr('href', url);
            $lbCounter.text((lbIndex + 1) + ' / ' + lbList.length);
            var multi = lbList.length > 1;
            $lbPrev.toggle(multi);
            $lbNext.toggle(multi);
        }

        function openLightbox(urls, startIndex) {
            if (!Array.isArray(urls) || !urls.length) {
                return;
            }
            lbList = urls;
            lbIndex = Math.max(0, Math.min(startIndex || 0, urls.length - 1));
            renderLightbox();
            $lightbox.addClass('is-open');
        }

        function closeLightbox() {
            $lightbox.removeClass('is-open');
            $lbImg.attr('src', '');
        }

        $(document).on('click', '[data-lightbox-index]', function () {
            var $gallery = $(this).closest('[data-gallery]');
            var raw = $gallery.attr('data-gallery') || '[]';
            var idx = parseInt($(this).attr('data-lightbox-index'), 10) || 0;
            try {
                openLightbox(JSON.parse(raw), idx);
            } catch (e) {}
        });

        $lbPrev.on('click', function () { lbIndex--; renderLightbox(); });
        $lbNext.on('click', function () { lbIndex++; renderLightbox(); });
        $('#enh-lightbox-close').on('click', closeLightbox);
        $lightbox.on('click', function (e) {
            if (e.target === this) {
                closeLightbox();
            }
        });
        $(document).on('keydown', function (e) {
            if (!$lightbox.hasClass('is-open')) {
                return;
            }
            if (e.key === 'Escape') {
                closeLightbox();
            } else if (e.key === 'ArrowLeft' && lbList.length > 1) {
                lbIndex--;
                renderLightbox();
            } else if (e.key === 'ArrowRight' && lbList.length > 1) {
                lbIndex++;
                renderLightbox();
            }
        });

        // 4. Composer: character counter, Markdown helpers & Ctrl+Enter submit
        var $form = $('#enh-moment-form');
        var $textarea = $('#enh-moment-content');
        var $charCount = $('#enh-char-count');

        function updateCharCount() {
            var len = ($textarea.val() || '').length;
            $charCount.text(len + ' 字');
        }
        $textarea.on('input', updateCharCount);
        updateCharCount();

        $('[data-md-wrap]').on('click', function () {
            var parts = ($(this).attr('data-md-wrap') || '').split('|');
            var before = parts[0] || '';
            var after = parts[1] || '';
            var el = $textarea.get(0);
            if (!el) return;
            var start = el.selectionStart || 0;
            var end = el.selectionEnd || 0;
            var val = el.value;
            var selected = val.substring(start, end);
            var insert = before + selected + after;
            el.value = val.substring(0, start) + insert + val.substring(end);
            var cursor = selected ? (start + insert.length) : (start + before.length);
            el.focus();
            el.setSelectionRange(cursor, cursor);
            updateCharCount();
        });

        $('[data-md-prefix]').on('click', function () {
            var prefix = $(this).attr('data-md-prefix') || '';
            var el = $textarea.get(0);
            if (!el) return;
            var start = el.selectionStart || 0;
            var val = el.value;
            var lineStart = val.lastIndexOf('\n', start - 1) + 1;
            el.value = val.substring(0, lineStart) + prefix + val.substring(lineStart);
            var cursor = start + prefix.length;
            el.focus();
            el.setSelectionRange(cursor, cursor);
            updateCharCount();
        });

        $textarea.on('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                e.preventDefault();
                $form.trigger('submit');
            }
        });

        // 5. Composer: Media upload, drag & drop, paste, external URL & reorder
        var mediaList = Array.isArray(CONFIG.initialMedia) ? CONFIG.initialMedia.slice() : [];
        var $mediaInput = $('#enh-moment-media-input');
        var $mediaManager = $('#enh-media-manager');
        var $mediaGrid = $('#enh-media-preview-grid');
        var $mediaStatus = $('#enh-media-status');
        var $fileInput = $('#enh-media-file-input');
        var $dropzone = $('#enh-composer-dropzone');
        var $urlDrawer = $('#enh-media-url-drawer');
        var $urlInput = $('#enh-media-url-input');
        var uploadingCount = 0;

        function setMediaStatus(text, state) {
            $mediaStatus.text(text || '');
            $mediaStatus.removeClass('is-error is-ok');
            if (state === 'error') {
                $mediaStatus.addClass('is-error');
            } else if (state === 'ok') {
                $mediaStatus.addClass('is-ok');
            }
        }

        function syncMediaInput() {
            $mediaInput.val(mediaList.length ? JSON.stringify(mediaList) : '');
        }

        function detectMediaType(url) {
            return /\.(mp4|webm|ogg|m4v|mov)(?:$|[?#])/i.test(url) ? 'VIDEO' : 'PHOTO';
        }

        function renderMediaList() {
            syncMediaInput();
            $mediaGrid.empty();
            $mediaManager.toggleClass('has-items', mediaList.length > 0);
            mediaList.forEach(function (item, idx) {
                var $card = $('<div>', { 'class': 'enh-media-preview-item' });
                if (item.type === 'VIDEO') {
                    var $vid = $('<a>', {
                        'class': 'enh-media-preview-video',
                        href: item.url,
                        target: '_blank',
                        rel: 'noopener noreferrer',
                        title: item.url
                    }).text('VIDEO');
                    $card.append($vid);
                } else {
                    var $img = $('<img>', {
                        src: item.url,
                        alt: '',
                        referrerpolicy: 'no-referrer'
                    }).on('click', function () {
                        var photos = mediaList.filter(function (m) { return m.type !== 'VIDEO'; }).map(function (m) { return m.url; });
                        var pIdx = photos.indexOf(item.url);
                        openLightbox(photos, pIdx >= 0 ? pIdx : 0);
                    });
                    $card.append($img);
                }

                $card.append(
                    $('<button>', { type: 'button', 'class': 'enh-media-ctrl-remove', title: '移除' })
                        .html('&times;')
                        .on('click', function () {
                            mediaList.splice(idx, 1);
                            renderMediaList();
                        })
                );

                if (mediaList.length > 1) {
                    var $ctrls = $('<div>', { 'class': 'enh-media-preview-controls' });
                    $ctrls.append(
                        $('<button>', { type: 'button', 'class': 'enh-media-ctrl-btn', title: '前移', disabled: idx === 0 })
                            .html('&lsaquo;')
                            .on('click', function () {
                                if (idx <= 0) return;
                                var tmp = mediaList[idx - 1];
                                mediaList[idx - 1] = mediaList[idx];
                                mediaList[idx] = tmp;
                                renderMediaList();
                            }),
                        $('<button>', { type: 'button', 'class': 'enh-media-ctrl-btn', title: '后移', disabled: idx === mediaList.length - 1 })
                            .html('&rsaquo;')
                            .on('click', function () {
                                if (idx >= mediaList.length - 1) return;
                                var tmp = mediaList[idx + 1];
                                mediaList[idx + 1] = mediaList[idx];
                                mediaList[idx] = tmp;
                                renderMediaList();
                            })
                    );
                    $card.append($ctrls);
                }

                $mediaGrid.append($card);
            });
        }

        renderMediaList();

        function addMediaItem(item) {
            if (!item || !item.url) {
                return false;
            }
            var exists = mediaList.some(function (existing) { return existing.url === item.url; });
            if (exists) {
                setMediaStatus('该媒体链接已存在', 'error');
                return false;
            }
            if (mediaList.length >= CONFIG.maxMedia) {
                setMediaStatus('最多可添加 ' + CONFIG.maxMedia + ' 个媒体项', 'error');
                return false;
            }
            mediaList.push({
                type: item.type === 'VIDEO' ? 'VIDEO' : 'PHOTO',
                url: item.url
            });
            renderMediaList();
            return true;
        }

        function uploadFiles(files) {
            if (!files || !files.length) {
                return;
            }
            var queue = [];
            for (var i = 0; i < files.length; i++) {
                if (files[i] && files[i].type && files[i].type.indexOf('image/') === 0) {
                    queue.push(files[i]);
                }
            }
            if (!queue.length) {
                setMediaStatus('仅支持上传图片文件（JPG/PNG/GIF/WebP）', 'error');
                return;
            }
            if (mediaList.length + queue.length > CONFIG.maxMedia) {
                queue = queue.slice(0, Math.max(0, CONFIG.maxMedia - mediaList.length));
                if (!queue.length) {
                    setMediaStatus('已达到最多 ' + CONFIG.maxMedia + ' 项限制', 'error');
                    return;
                }
            }

            var index = 0;
            function nextUpload() {
                if (index >= queue.length) {
                    if (uploadingCount <= 0) {
                        setMediaStatus('已上传完成，当前共 ' + mediaList.length + ' 项媒体', 'ok');
                    }
                    return;
                }
                var file = queue[index++];
                var fd = new FormData();
                fd.append('file', file);
                uploadingCount++;
                setMediaStatus('正在上传图片 (' + index + '/' + queue.length + ')…', '');

                $.ajax({
                    url: CONFIG.uploadUrl,
                    method: 'POST',
                    data: fd,
                    processData: false,
                    contentType: false,
                    dataType: 'json',
                    headers: { 'Accept': 'application/json' }
                }).done(function (res) {
                    if (res && res.success && res.item && res.item.url) {
                        addMediaItem(res.item);
                    } else {
                        setMediaStatus((res && res.message) ? res.message : '图片上传失败', 'error');
                    }
                }).fail(function (xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : '图片上传失败（HTTP ' + xhr.status + '）';
                    setMediaStatus(msg, 'error');
                }).always(function () {
                    uploadingCount = Math.max(0, uploadingCount - 1);
                    nextUpload();
                });
            }
            nextUpload();
        }

        $('#enh-media-upload-btn').on('click', function () {
            $fileInput.trigger('click');
        });
        $fileInput.on('change', function () {
            if (this.files && this.files.length) {
                uploadFiles(this.files);
                this.value = '';
            }
        });

        $dropzone.on('dragenter dragover', function (e) {
            e.preventDefault();
            e.stopPropagation();
            $dropzone.addClass('is-dragover');
        }).on('dragleave drop', function (e) {
            e.preventDefault();
            e.stopPropagation();
            $dropzone.removeClass('is-dragover');
        }).on('drop', function (e) {
            var dt = e.originalEvent && e.originalEvent.dataTransfer;
            if (dt && dt.files && dt.files.length) {
                uploadFiles(dt.files);
            }
        });

        $textarea.on('paste', function (e) {
            var clipboard = e.originalEvent && e.originalEvent.clipboardData;
            if (!clipboard || !clipboard.items) {
                return;
            }
            var pastedImages = [];
            for (var i = 0; i < clipboard.items.length; i++) {
                var item = clipboard.items[i];
                if (item && item.kind === 'file' && item.type && item.type.indexOf('image/') === 0) {
                    var f = item.getAsFile();
                    if (f) {
                        pastedImages.push(f);
                    }
                }
            }
            if (pastedImages.length) {
                e.preventDefault();
                uploadFiles(pastedImages);
            }
        });

        $('#enh-media-url-toggle').on('click', function () {
            $urlDrawer.toggleClass('is-open');
            if ($urlDrawer.hasClass('is-open')) {
                $urlInput.trigger('focus');
            }
        });

        function addExternalUrl() {
            var url = $.trim($urlInput.val() || '');
            if (!url) return;
            if (!/^(https?:\/\/|\/\/|\/(?!\/))/i.test(url)) {
                setMediaStatus('请输入有效的 http(s):// 或站内相对路径链接', 'error');
                return;
            }
            if (addMediaItem({ type: detectMediaType(url), url: url })) {
                $urlInput.val('');
                setMediaStatus('已添加外链媒体，当前共 ' + mediaList.length + ' 项', 'ok');
            }
        }
        $('#enh-media-url-add').on('click', addExternalUrl);
        $urlInput.on('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                addExternalUrl();
            }
        });

        // 6. Quick tag chips
        var $tagsInput = $('#enh-moment-tags');
        var $quickTagBtns = $('[data-quick-tag]');

        function parseTagList(raw) {
            return String(raw || '').split(/[,，]/).map(function (s) { return s.replace(/^#/, '').trim(); }).filter(Boolean);
        }

        function syncQuickTagHighlights() {
            var current = parseTagList($tagsInput.val()).map(function (s) { return s.toLowerCase(); });
            $quickTagBtns.each(function () {
                var tag = String($(this).attr('data-quick-tag') || '');
                $(this).toggleClass('is-picked', current.indexOf(tag.toLowerCase()) !== -1);
            });
        }
        $tagsInput.on('input', syncQuickTagHighlights);
        syncQuickTagHighlights();

        $quickTagBtns.on('click', function () {
            var tag = String($(this).attr('data-quick-tag') || '').trim();
            if (!tag) return;
            var current = parseTagList($tagsInput.val());
            var idx = -1;
            for (var i = 0; i < current.length; i++) {
                if (current[i].toLowerCase() === tag.toLowerCase()) {
                    idx = i;
                    break;
                }
            }
            if (idx >= 0) {
                current.splice(idx, 1);
            } else {
                current.push(tag);
            }
            $tagsInput.val(current.join(', '));
            syncQuickTagHighlights();
        });

        // 7. Visibility segmented radio styling
        var $segOptions = $('#enh-status-segmented .enh-seg-option');
        $segOptions.find('input[type="radio"]').on('change', function () {
            $segOptions.each(function () {
                $(this).toggleClass('is-checked', $(this).find('input[type="radio"]').is(':checked'));
            });
        });

        // 8. Created time reset
        $('#enh-created-clear').on('click', function () {
            $('#enh-moment-created').val('');
        });

        // 9. Prevent empty submission on client side
        $form.on('submit', function (e) {
            if (uploadingCount > 0) {
                e.preventDefault();
                setMediaStatus('图片仍在上传中，请稍候再提交', 'error');
                return false;
            }
            syncMediaInput();
            if ($.trim($textarea.val() || '') === '' && mediaList.length === 0) {
                e.preventDefault();
                setMediaStatus('请填写瞬间内容或添加至少一张图片', 'error');
                $textarea.trigger('focus');
                return false;
            }
        });

        // 10. Location (Browser Geolocation + Tencent Map Reverse Geocode / IP Fallback + Clear)
        var locateBtn = $('#enhancement-moment-locate-btn');
        var locateClearBtn = $('#enh-moment-locate-clear');
        var locateStatus = $('#enhancement-moment-locate-status');
        var locateCoords = $('#enh-locate-coords');
        var latitudeInput = $('#enh-moment-lat');
        var longitudeInput = $('#enh-moment-lng');
        var addressInput = $('#enh-moment-address');

        function refreshLocateControls() {
            var hasAny = $.trim(addressInput.val() || '') !== '' || $.trim(latitudeInput.val() || '') !== '' || $.trim(longitudeInput.val() || '') !== '';
            locateClearBtn.toggle(hasAny);
            var lat = $.trim(latitudeInput.val() || '');
            var lng = $.trim(longitudeInput.val() || '');
            locateCoords.text((lat && lng) ? (lat + ', ' + lng) : '');
        }
        addressInput.on('input', refreshLocateControls);
        locateClearBtn.on('click', function () {
            addressInput.val('');
            latitudeInput.val('');
            longitudeInput.val('');
            setLocateStatus('已清除定位信息', false);
            refreshLocateControls();
        });

        function setLocateStatus(text, isError) {
            if (!locateStatus.length) {
                return;
            }
            locateStatus.text(text || '');
            locateStatus.css('color', isError ? '#dc2626' : '#64748b');
        }

        function reverseGeocode(latitude, longitude) {
            if (!locateBtn.length) {
                return;
            }

            var mapKey = (locateBtn.data('map-key') || '').toString().trim();
            if (mapKey === '') {
                setLocateStatus('已获取经纬度（未配置腾讯地图 API Key，跳过地址解析）', false);
                return;
            }

            setLocateStatus('已获取经纬度，正在解析详细地址…', false);
            $.ajax({
                url: 'https://apis.map.qq.com/ws/geocoder/v1/',
                method: 'GET',
                dataType: 'jsonp',
                jsonp: 'callback',
                timeout: 10000,
                cache: false,
                data: {
                    location: latitude + ',' + longitude,
                    key: mapKey,
                    get_poi: 0,
                    output: 'jsonp'
                }
            }).done(function (response) {
                if (response && Number(response.status) === 0) {
                    var result = response.result || {};
                    var address = '';
                    if (result.formatted_addresses && result.formatted_addresses.recommend) {
                        address = String(result.formatted_addresses.recommend || '').trim();
                    }
                    if (!address && result.address) {
                        address = String(result.address || '').trim();
                    }
                    if (!address && result.address_component) {
                        var c = result.address_component;
                        address = [c.province || '', c.city || '', c.district || '', c.street || ''].join('').trim();
                    }
                    if (addressInput.length && address) {
                        addressInput.val(address);
                    }
                    refreshLocateControls();
                    setLocateStatus(address ? '定位成功：已自动填充地址' : '定位成功：已获取经纬度', false);
                    return;
                }
                var statusCode = response && typeof response.status !== 'undefined' ? String(response.status) : '';
                var errorMessage = (response && response.message) ? String(response.message) : '地址解析失败，已保留经纬度';
                if (statusCode !== '') {
                    errorMessage = '腾讯地图解析失败（status ' + statusCode + '）：' + errorMessage;
                }
                setLocateStatus(errorMessage, true);
            }).fail(function () {
                setLocateStatus('地址解析失败，已保留经纬度', true);
            });
        }

        function locateByIp() {
            if (!locateBtn.length) {
                return;
            }

            var mapKey = (locateBtn.data('map-key') || '').toString().trim();
            if (mapKey === '') {
                locateBtn.prop('disabled', false);
                setLocateStatus('定位失败：未配置腾讯地图 API Key，无法使用 IP 兜底', true);
                return;
            }

            setLocateStatus('浏览器定位不可用，正在尝试 IP 定位…', false);
            $.ajax({
                url: 'https://apis.map.qq.com/ws/location/v1/ip',
                method: 'GET',
                dataType: 'jsonp',
                jsonp: 'callback',
                timeout: 8000,
                cache: false,
                data: {
                    key: mapKey,
                    output: 'jsonp'
                }
            }).done(function (response) {
                if (response && Number(response.status) === 0 && response.result && response.result.location) {
                    var ipLat = Number(response.result.location.lat || 0).toFixed(7);
                    var ipLng = Number(response.result.location.lng || 0).toFixed(7);
                    latitudeInput.val(ipLat);
                    longitudeInput.val(ipLng);
                    refreshLocateControls();
                    locateBtn.prop('disabled', false);
                    reverseGeocode(ipLat, ipLng);
                    return;
                }
                locateBtn.prop('disabled', false);
                var statusCode = response && typeof response.status !== 'undefined' ? String(response.status) : '';
                var errorMessage = (response && response.message) ? String(response.message) : 'IP 定位失败';
                if (statusCode !== '') {
                    errorMessage = '腾讯地图 IP 定位失败（status ' + statusCode + '）：' + errorMessage;
                }
                setLocateStatus(errorMessage, true);
            }).fail(function () {
                locateBtn.prop('disabled', false);
                setLocateStatus('IP 定位请求失败，请检查网络后重试', true);
            });
        }

        if (locateBtn.length) {
            locateBtn.on('click', function () {
                if (!navigator.geolocation) {
                    locateByIp();
                    return;
                }

                locateBtn.prop('disabled', true);
                setLocateStatus('正在获取当前位置…', false);

                function handlePositionSuccess(position) {
                    var latitude = Number(position.coords.latitude || 0).toFixed(7);
                    var longitude = Number(position.coords.longitude || 0).toFixed(7);
                    latitudeInput.val(latitude);
                    longitudeInput.val(longitude);
                    refreshLocateControls();
                    locateBtn.prop('disabled', false);
                    reverseGeocode(latitude, longitude);
                }

                function handlePositionError(error, retried) {
                    if (!retried && error && error.code === 3) {
                        setLocateStatus('定位超时，正在重试精准定位…', false);
                        requestPosition(true);
                        return;
                    }
                    locateByIp();
                }

                function requestPosition(retried) {
                    navigator.geolocation.getCurrentPosition(function (position) {
                        handlePositionSuccess(position);
                    }, function (error) {
                        handlePositionError(error, retried);
                    }, retried ? {
                        enableHighAccuracy: true,
                        timeout: 6000,
                        maximumAge: 0
                    } : {
                        enableHighAccuracy: false,
                        timeout: 6000,
                        maximumAge: 180000
                    });
                }

                requestPosition(false);
            });
        }
    });
})(jQuery);
</script>
<?php include 'footer.php'; ?>

<?php /** Enhancement */ ?>
