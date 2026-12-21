<?php
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

include 'manage-init.php';
include 'manage-page-start.php';
?>

<style>
.enh-upload-card {
    margin-top: 20px;
    padding: 20px;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    background: linear-gradient(180deg, #fbfcff 0%, #f7f9fc 100%);
}
.enh-upload-title {
    margin: 0 0 8px;
    font-size: 18px;
    font-weight: 600;
    color: #1f2937;
}
.enh-upload-subtitle {
    margin: 0 0 14px;
    color: #6b7280;
    font-size: 12px;
}
.enh-upload-drop {
    border: 1px dashed #9ca3af;
    border-radius: 8px;
    background: #fff;
    padding: 14px;
    margin-bottom: 10px;
    transition: all .15s ease;
    cursor: pointer;
}
.enh-upload-drop.is-hover {
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, .08);
}
.enh-upload-drop strong {
    display: block;
    margin-bottom: 4px;
    color: #111827;
}
.enh-upload-drop span {
    color: #6b7280;
    font-size: 12px;
}
.enh-upload-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
.enh-upload-status {
    font-size: 12px;
}
.enh-upload-status.success { color: #059669; }
.enh-upload-status.error { color: #dc2626; }
.enh-upload-status.loading { color: #2563eb; }
</style>

<?php include 'manage-layout-start.php'; ?>
            <div class="col-mb-12 col-tb-12" role="main">
                <div class="enh-upload-card">
                    <h3 class="enh-upload-title"><?php _e('上传插件 / 主题'); ?></h3>
                    <p class="enh-upload-subtitle"><?php _e('支持 ZIP 格式压缩包，自动识别为插件或主题并安装到对应目录。需保证打开 PHP 的 ZIP 扩展, zip压缩包内的文件名与插件/主题名保持一致,否则容易出现错误。'); ?></p>
                    <form id="upload-form" method="post" enctype="multipart/form-data">
                        <div class="enh-upload-drop" id="upload-drop">
                            <strong><?php _e('点击选择 ZIP 文件，或拖拽到此区域'); ?></strong>
                            <span id="upload-file-hint"><?php _e('未选择文件'); ?></span>
                        </div>
                        <input type="file" name="pluginzip" id="pluginzip" accept=".zip,application/zip" required style="display:none;" />
                        <div class="enh-upload-actions">
                            <button type="submit" class="btn primary" id="upload-btn"><?php _e('上传并安装'); ?></button>
                            <span id="upload-status" class="enh-upload-status"></span>
                        </div>
                    </form>
                </div>

                <?php Typecho_Widget::widget('Widget_Plugins_List@unactivated', 'activated=0')->to($deactivatedPlugins); ?>
                <h4 class="typecho-list-table-title" style="margin-top:20px;"><?php _e('可删除的插件'); ?></h4>
                <div class="typecho-table-wrap">
                    <table class="typecho-list-table">
                        <colgroup>
                            <col width="25%"/>
                            <col width="45%"/>
                            <col width="8%"/>
                            <col width="10%"/>
                            <col width=""/>
                        </colgroup>
                        <thead>
                            <tr>
                                <th><?php _e('名称'); ?></th>
                                <th><?php _e('描述'); ?></th>
                                <th><?php _e('版本'); ?></th>
                                <th><?php _e('作者'); ?></th>
                                <th><?php _e('操作'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($deactivatedPlugins->have()): ?>
                                <?php while ($deactivatedPlugins->next()): $pluginName = (string)$deactivatedPlugins->name; $safePluginName = htmlspecialchars($pluginName, ENT_QUOTES, 'UTF-8'); $safePluginAuthor = htmlspecialchars((string)$deactivatedPlugins->author, ENT_QUOTES, 'UTF-8'); $pluginHomepage = trim((string)$deactivatedPlugins->homepage); $safePluginConfirm = htmlspecialchars(_t('你确认要删除 %s 插件吗?', $pluginName), ENT_QUOTES, 'UTF-8'); ?>
                                <tr id="plugin-<?php echo $safePluginName; ?>">
                                    <td><?php echo htmlspecialchars((string)$deactivatedPlugins->title, ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((string)$deactivatedPlugins->description, ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((string)$deactivatedPlugins->version, ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo Enhancement_Plugin::validateHttpUrl($pluginHomepage) ? '<a href="' . htmlspecialchars($pluginHomepage, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer">' . $safePluginAuthor . '</a>' : $safePluginAuthor; ?></td>
                                    <td>
                                        <a lang="<?php echo $safePluginConfirm; ?>" href="<?php echo htmlspecialchars($security->getIndex('/action/enhancement-edit?do=delete-plugin-package&name=' . rawurlencode($pluginName)), ENT_QUOTES, 'UTF-8'); ?>" class="operate-delete"><?php _e('删除'); ?></a>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5"><h6 class="typecho-list-table-title"><?php _e('没有可以删除的插件'); ?></h6></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="col-mb-12 col-tb-12" role="main">
                <h4 class="typecho-list-table-title"><?php _e('可删除的主题'); ?></h4>
                <div class="typecho-table-wrap">
                    <table class="typecho-list-table">
                        <colgroup>
                            <col width="25%"/>
                            <col width="45%"/>
                            <col width="8%"/>
                            <col width="10%"/>
                            <col width=""/>
                        </colgroup>
                        <thead>
                            <tr>
                                <th><?php _e('名称'); ?></th>
                                <th><?php _e('描述'); ?></th>
                                <th><?php _e('版本'); ?></th>
                                <th><?php _e('作者'); ?></th>
                                <th><?php _e('操作'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php Typecho_Widget::widget('Widget_Themes_List')->to($themes); ?>
                            <?php if ($themes->length >= 2): ?>
                                <?php while ($themes->next()): ?>
                                    <?php if ($themes->activated) continue; $themeName = (string)$themes->name; $safeThemeName = htmlspecialchars($themeName, ENT_QUOTES, 'UTF-8'); $safeThemeAuthor = htmlspecialchars((string)$themes->author, ENT_QUOTES, 'UTF-8'); $themeHomepage = trim((string)$themes->homepage); $safeThemeConfirm = htmlspecialchars(_t('你确认要删除 %s 主题吗?', $themeName), ENT_QUOTES, 'UTF-8'); ?>
                                    <tr id="theme-<?php echo $safeThemeName; ?>">
                                        <td><?php echo $safeThemeName; ?></td>
                                        <td><?php echo nl2br(htmlspecialchars((string)$themes->description, ENT_QUOTES, 'UTF-8')); ?></td>
                                        <td><?php echo htmlspecialchars((string)$themes->version, ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td><?php echo Enhancement_Plugin::validateHttpUrl($themeHomepage) ? '<a href="' . htmlspecialchars($themeHomepage, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer">' . $safeThemeAuthor . '</a>' : $safeThemeAuthor; ?></td>
                                        <td>
                                            <a lang="<?php echo $safeThemeConfirm; ?>" class="operate-delete" href="<?php echo htmlspecialchars($security->getIndex('/action/enhancement-edit?do=delete-theme-package&name=' . rawurlencode($themeName)), ENT_QUOTES, 'UTF-8'); ?>"><?php _e('删除'); ?></a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5"><h6 class="typecho-list-table-title"><?php _e('没有可以删除的主题'); ?></h6></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
<?php include 'manage-layout-end.php'; ?>

<?php
include 'manage-page-assets.php';
?>

<script>
(function() {
    var form = document.getElementById('upload-form');
    var btn = document.getElementById('upload-btn');
    var status = document.getElementById('upload-status');
    var fileInput = document.getElementById('pluginzip');
    var drop = document.getElementById('upload-drop');
    var fileHint = document.getElementById('upload-file-hint');

    function setStatus(text, type) {
        status.textContent = text || '';
        status.className = 'enh-upload-status' + (type ? (' ' + type) : '');
    }

    function updateFileHint(file) {
        if (!file) {
            fileHint.textContent = '未选择文件';
            return;
        }
        var sizeKb = Math.max(1, Math.round(file.size / 1024));
        fileHint.textContent = file.name + '（' + sizeKb + ' KB）';
    }

    if (drop && fileInput) {
        drop.addEventListener('click', function() {
            fileInput.click();
        });

        fileInput.addEventListener('change', function() {
            updateFileHint(fileInput.files && fileInput.files[0] ? fileInput.files[0] : null);
        });

        ['dragenter', 'dragover'].forEach(function(eventName) {
            drop.addEventListener(eventName, function(e) {
                e.preventDefault();
                e.stopPropagation();
                drop.classList.add('is-hover');
            });
        });
        ['dragleave', 'drop'].forEach(function(eventName) {
            drop.addEventListener(eventName, function(e) {
                e.preventDefault();
                e.stopPropagation();
                drop.classList.remove('is-hover');
            });
        });
        drop.addEventListener('drop', function(e) {
            if (!e.dataTransfer || !e.dataTransfer.files || !e.dataTransfer.files[0]) {
                return;
            }
            fileInput.files = e.dataTransfer.files;
            updateFileHint(e.dataTransfer.files[0]);
        });
    }

    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();

            if (!fileInput.files || !fileInput.files[0]) {
                alert('请选择要上传的文件');
                return;
            }

            var file = fileInput.files[0];
            if (!file.name.toLowerCase().endsWith('.zip')) {
                alert('仅支持 ZIP 格式文件');
                return;
            }

            var formData = new FormData();
            formData.append('pluginzip', file);

            btn.disabled = true;
            setStatus('上传中...', 'loading');

            var xhr = new XMLHttpRequest();
            xhr.open('POST', '<?php $security->index('/action/enhancement-edit?do=upload-package'); ?>', true);
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.setRequestHeader('Accept', 'application/json');

            xhr.onload = function() {
                var response = null;
                try {
                    response = JSON.parse(xhr.responseText);
                } catch (e) {
                    response = null;
                }

                if (xhr.status >= 200 && xhr.status < 300) {
                    if (response && response.success) {
                        setStatus(response.message || '上传成功', 'success');
                        setTimeout(function() {
                            window.location.reload();
                        }, 1200);
                    } else if (response && response.message) {
                        setStatus(response.message, 'error');
                        btn.disabled = false;
                    } else {
                        var rawText = (xhr.responseText || '').replace(/\s+/g, ' ').trim();
                        if (rawText.length > 120) {
                            rawText = rawText.substring(0, 120) + '...';
                        }
                        setStatus('上传失败：服务端响应异常' + (rawText ? ('（' + rawText + '）') : ''), 'error');
                        btn.disabled = false;
                    }
                } else {
                    if (response && response.message) {
                        setStatus('上传失败：' + response.message, 'error');
                    } else {
                        setStatus('上传失败：HTTP ' + xhr.status, 'error');
                    }
                    btn.disabled = false;
                }
            };

            xhr.onerror = function() {
                setStatus('上传失败：网络错误', 'error');
                btn.disabled = false;
            };

            xhr.send(formData);
        });
    }

    var deleteLinks = document.querySelectorAll('.operate-delete');
    for (var i = 0; i < deleteLinks.length; i++) {
        deleteLinks[i].addEventListener('click', function(e) {
            if (!confirm(this.getAttribute('lang'))) {
                e.preventDefault();
                return false;
            }
        });
    }
})();
</script>

<?php include 'footer.php'; ?>

<?php /** Enhancement */ ?>
