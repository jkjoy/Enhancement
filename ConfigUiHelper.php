<?php

class Enhancement_ConfigUiHelper
{
    public static function renderConfigChrome($pluginVersion)
    {
        $pluginVersionJson = json_encode((string)$pluginVersion, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($pluginVersionJson) || $pluginVersionJson === '') {
            $pluginVersionJson = '""';
        }

        echo '<style type="text/css">
    #enhancement-links-help table,
    .enhancement-settings-app #enhancement-links-help table {
        background: #FFF;
        border: 2px solid #e3e3e3;
        color: #666;
        font-size: .92857em;
        width: 452px;
    }

    #enhancement-links-help th,
    .enhancement-settings-app #enhancement-links-help th {
        border: 2px solid #e3e3e3;
        padding: 5px;
    }

    #enhancement-links-help table td,
    .enhancement-settings-app #enhancement-links-help table td {
        border-top: 1px solid #e3e3e3;
        padding: 3px;
        text-align: center;
        border-right: 2px solid #e3e3e3;
    }

    #enhancement-links-help .field,
    .enhancement-settings-app #enhancement-links-help .field {
        color: #467B96;
        font-weight: bold;
    }
    .enhancement-title{
        margin:24px 0 8px;
        font-size: 1.2em;
        font-weight: bold;
        color: #270b5b;
    }    
    .enhancement-title::before {
        content: "# ";
        font-size:1em;
        color: #c82609;
    }
    .enhancement-backup-box{
        margin-top: 12px;
        padding: 12px;
        border: 1px solid #e3e3e3;
        border-radius: 6px;
        background: #fafbff;
    }
    .enhancement-backup-actions{
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        align-items: center;
        margin-top: 8px;
    }
    .enhancement-backup-list{
        margin-top: 10px;
        padding-left: 18px;
    }
    .enhancement-backup-list li{
        margin-bottom: 8px;
    }
    .enhancement-backup-item-actions{
        display: inline-flex;
        gap: 6px;
        margin-left: 8px;
        vertical-align: middle;
    }
    .enhancement-backup-inline-btn{
        display: inline-block;
        padding: 2px 8px;
        font-size: 12px;
        line-height: 1.6;
        border: 1px solid #c9d3f5;
        border-radius: 4px;
        background: #fff;
        color: #334155;
        text-decoration: none;
        cursor: pointer;
    }
    .enhancement-backup-inline-btn:hover{
        background: #f1f5ff;
    }
    .enhancement-backup-inline-btn.danger{
        border-color: #f3c2c2;
        color: #b42318;
    }
    .enhancement-backup-inline-btn.danger:hover{
        background: #fff1f1;
    }
    .enhancement-action-row{
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
        margin-top: 6px;
    }
    .enhancement-action-btn{
        display: inline-flex !important;
        align-items: center;
        justify-content: center;
        height: 32px;
        line-height: 32px;
        padding: 0 14px;
        box-sizing: border-box;
        text-decoration: none !important;
        vertical-align: middle;
    }
    .enhancement-action-btn:hover,
    .enhancement-action-btn:focus{
        text-decoration: none !important;
    }
    .enhancement-update-upgrade.is-hidden{
        display: none !important;
    }
    .enhancement-action-note{
        color: #666;
        line-height: 1.6;
    }
    .enhancement-option-no-bullet,
    .enhancement-option-no-bullet li{
        list-style: none !important;
        margin: 0;
        padding: 0;
    }
    .enhancement-option-no-bullet .description{
        margin: 0;
    }
    .enhancement-option-no-bullet .description:before{
        content: none !important;
        display: none !important;
    }
</style>';

        echo str_replace('__ENHANCEMENT_PLUGIN_VERSION_JSON__', $pluginVersionJson, <<<'HTML'
<style type="text/css">
.body.container.enhancement-settings-container{max-width:1400px;width:100%;box-sizing:border-box;}
.body.container.enhancement-settings-container > .typecho-page-main{width:auto;flex:1 1 100%;max-width:calc(100% + 20px);min-width:0;}
.typecho-page-main > .enhancement-settings-page{flex:0 0 100%;max-width:100%;min-width:0;margin-left:0;}
.enhancement-settings-app{
    --enh-accent:#2563eb;
    --enh-accent-hover:#1d4ed8;
    --enh-accent-soft:#eff6ff;
    --enh-accent-ring:rgba(37,99,235,.18);
    --enh-surface:#ffffff;
    --enh-surface-subtle:#f8fafc;
    --enh-border:rgba(15,23,42,.09);
    --enh-border-strong:rgba(15,23,42,.15);
    --enh-muted:#64748b;
    --enh-text:#0f172a;
    --enh-shadow-card:0 1px 2px rgba(15,23,42,.04),0 4px 12px rgba(15,23,42,.03);
    margin-top:14px;
    box-sizing:border-box;
    -webkit-font-smoothing:antialiased;
    -moz-osx-font-smoothing:grayscale;
    font-variant-numeric:tabular-nums;
}
.enhancement-settings-header{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:16px;
    margin:0 0 20px;
    padding:18px 22px;
    background:var(--enh-surface);
    border:1px solid var(--enh-border);
    border-radius:14px;
    box-shadow:var(--enh-shadow-card);
}
.enhancement-settings-brand{min-width:0;}
.enhancement-settings-brand h2{margin:0;font-size:18px;line-height:1.35;color:var(--enh-text);font-weight:700;text-wrap:balance;}
.enhancement-settings-brand p{margin:4px 0 0;font-size:13px;line-height:1.6;color:var(--enh-muted);}
.enhancement-settings-version{display:inline-block;margin-left:6px;padding:2px 9px;border-radius:999px;background:var(--enh-accent-soft);color:var(--enh-accent);font-size:12px;font-weight:600;vertical-align:middle;}
.enhancement-settings-tools{display:flex;align-items:center;justify-content:flex-end;gap:8px;flex-wrap:wrap;}
.enhancement-settings-search{
    display:inline-flex;
    align-items:center;
    gap:8px;
    height:36px;
    min-width:260px;
    padding:0 12px;
    border:1px solid var(--enh-border-strong);
    border-radius:8px;
    background:var(--enh-surface);
    box-sizing:border-box;
    transition:border-color .15s ease,box-shadow .15s ease;
}
.enhancement-settings-search:focus-within{border-color:#93c5fd;box-shadow:0 0 0 3px var(--enh-accent-ring);}
.enhancement-settings-search-icon{display:inline-flex;align-items:center;justify-content:center;width:16px;height:16px;color:#94a3b8;font-size:14px;line-height:1;}
.enhancement-settings-search input{width:100%;border:0;background:transparent;outline:0;box-shadow:none;padding:0;color:var(--enh-text);font-size:13px;}
.enhancement-settings-toolbar-btn{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    height:36px;
    padding:0 14px;
    border-radius:8px;
    border:1px solid var(--enh-border-strong);
    background:var(--enh-surface);
    color:#334155;
    cursor:pointer;
    box-sizing:border-box;
    font-size:13px;
    font-weight:500;
    line-height:1;
    transition:background-color .15s ease,border-color .15s ease,color .15s ease,transform .12s cubic-bezier(.2,0,0,1);
}
.enhancement-settings-toolbar-btn:hover,.enhancement-settings-toolbar-btn:focus-visible{background:var(--enh-surface-subtle);text-decoration:none;border-color:rgba(15,23,42,.24);color:var(--enh-text);outline:none;}
.enhancement-settings-toolbar-btn:focus-visible{box-shadow:0 0 0 3px var(--enh-accent-ring);}
.enhancement-settings-toolbar-btn:active{transform:scale(.96);}
.enhancement-settings-body{display:grid;grid-template-columns:244px minmax(0,1fr);gap:24px;align-items:start;}
.enhancement-settings-tabs{position:sticky;top:52px;z-index:20;min-width:0;}
.enhancement-settings-tabs-row{position:relative;}
.enhancement-settings-nav-header{display:none;}
.enhancement-settings-nav{
    display:flex;
    flex-direction:column;
    padding:8px;
    background:var(--enh-surface);
    border:1px solid var(--enh-border);
    border-radius:16px;
    box-shadow:var(--enh-shadow-card);
    max-height:calc(100vh - 68px);
    overflow-y:auto;
    overscroll-behavior:contain;
    scrollbar-width:thin;
    scrollbar-color:rgba(100,116,139,.28) transparent;
}
.enhancement-settings-nav::-webkit-scrollbar{width:5px;height:5px;}
.enhancement-settings-nav::-webkit-scrollbar-track{background:transparent;}
.enhancement-settings-nav::-webkit-scrollbar-thumb{background:rgba(100,116,139,.28);border-radius:999px;}
.enhancement-settings-nav::-webkit-scrollbar-thumb:hover{background:rgba(100,116,139,.45);}
.enhancement-settings-nav-group{display:flex;flex-direction:column;gap:2px;}
.enhancement-settings-nav-group + .enhancement-settings-nav-group{margin-top:6px;padding-top:6px;border-top:1px solid rgba(15,23,42,.06);}
.enhancement-settings-nav-group-title{
    padding:2px 10px 3px;
    font-size:11px;
    font-weight:700;
    line-height:1.4;
    letter-spacing:.04em;
    color:#94a3b8;
    user-select:none;
}
.enhancement-settings-nav-items{display:flex;flex-direction:column;gap:2px;}
.enhancement-settings-nav-item{
    position:relative;
    appearance:none;
    display:flex;
    align-items:center;
    gap:9px;
    width:100%;
    min-height:34px;
    margin:0;
    padding:6px 10px 6px 12px;
    border:1px solid transparent;
    border-radius:8px;
    background:transparent;
    color:#475569;
    font-family:inherit;
    font-size:13px;
    font-weight:500;
    line-height:1.25;
    text-align:left;
    white-space:nowrap;
    cursor:pointer;
    box-sizing:border-box;
    box-shadow:none;
    transition:background-color .16s ease,color .16s ease,border-color .16s ease,transform .12s cubic-bezier(.2,0,0,1);
}
.enhancement-settings-nav-item::before{
    content:"";
    position:absolute;
    left:3px;
    top:50%;
    width:3px;
    height:16px;
    border-radius:999px;
    background:var(--enh-accent);
    opacity:0;
    transform:translateY(-50%) scaleY(.35);
    transition:opacity .16s ease,transform .16s cubic-bezier(.2,0,0,1);
}
.enhancement-settings-nav-item:hover{background:var(--enh-surface-subtle);color:var(--enh-text);text-decoration:none;}
.enhancement-settings-nav-item:focus{outline:none;text-decoration:none;}
.enhancement-settings-nav-item:focus-visible{box-shadow:0 0 0 3px var(--enh-accent-ring);}
.enhancement-settings-nav-item:active{transform:scale(.98);}
.enhancement-settings-nav-item.is-active,
.enhancement-settings-nav-item.is-search-focus{
    background:var(--enh-accent-soft);
    border-color:rgba(37,99,235,.14);
    color:var(--enh-accent);
    font-weight:600;
}
.enhancement-settings-nav-item.is-active::before,
.enhancement-settings-nav-item.is-search-focus::before{
    opacity:1;
    transform:translateY(-50%) scaleY(1);
}
.enhancement-settings-nav-icon{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    width:16px;
    height:16px;
    flex:0 0 16px;
    color:#94a3b8;
    transition:color .16s ease;
}
.enhancement-settings-nav-icon svg{display:block;width:16px;height:16px;}
.enhancement-settings-nav-item:hover .enhancement-settings-nav-icon{color:#64748b;}
.enhancement-settings-nav-item.is-active .enhancement-settings-nav-icon,
.enhancement-settings-nav-item.is-search-focus .enhancement-settings-nav-icon{color:var(--enh-accent);}
.enhancement-settings-nav-label{display:block;flex:1 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;}
.enhancement-settings-nav-short{display:none;flex:1 1 auto;min-width:0;}
.enhancement-settings-nav-badge{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-width:20px;
    height:20px;
    padding:0 6px;
    border-radius:999px;
    background:rgba(15,23,42,.05);
    color:#64748b;
    font-size:11px;
    font-weight:600;
    line-height:1;
    flex-shrink:0;
    transition:background-color .16s ease,color .16s ease;
}
.enhancement-settings-nav-badge.is-empty{display:none;}
.enhancement-settings-nav-item.is-active .enhancement-settings-nav-badge,
.enhancement-settings-app.is-searching .enhancement-settings-nav-badge:not(.is-empty){
    background:rgba(37,99,235,.12);
    color:var(--enh-accent);
}
.enhancement-settings-nav-dot{
    display:none;
    width:7px;
    height:7px;
    border-radius:999px;
    background:#16a34a;
    box-shadow:0 0 0 2px #fff;
    flex-shrink:0;
}
.enhancement-settings-nav-item.has-update .enhancement-settings-nav-dot{display:inline-block;}
.enhancement-settings-content-wrap{min-width:0;padding:0 0 88px;}
form.enhancement-settings-form{margin:0;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option-submit{display:flex!important;align-items:center;justify-content:flex-end;position:fixed!important;right:24px!important;bottom:24px!important;z-index:1000!important;margin:0!important;padding:0!important;border:0!important;background:transparent!important;box-shadow:none!important;width:auto!important;list-style:none!important;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option-submit li{display:block!important;margin:0!important;padding:0!important;list-style:none!important;width:auto!important;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option-submit input[type="submit"],
form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option-submit button[type="submit"]{
    appearance:none;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    height:42px;
    min-width:112px;
    padding:0 20px;
    border:1px solid var(--enh-accent);
    border-radius:10px;
    background:var(--enh-accent);
    color:#fff;
    box-sizing:border-box;
    font-size:14px;
    font-weight:600;
    line-height:1;
    cursor:pointer;
    box-shadow:0 6px 16px rgba(37,99,235,.28);
    transition:background-color .15s ease,border-color .15s ease,transform .12s cubic-bezier(.2,0,0,1);
}
form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option-submit input[type="submit"]:hover,
form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option-submit input[type="submit"]:focus-visible,
form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option-submit button[type="submit"]:hover,
form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option-submit button[type="submit"]:focus-visible{background:var(--enh-accent-hover);border-color:var(--enh-accent-hover);outline:none;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option-submit input[type="submit"]:active,
form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option-submit button[type="submit"]:active{transform:scale(.96);}
.enhancement-settings-main{display:block;}
.enhancement-settings-panel{
    display:none;
    background:var(--enh-surface);
    border:1px solid var(--enh-border);
    border-radius:14px;
    box-shadow:var(--enh-shadow-card);
    overflow:hidden;
}
.enhancement-settings-panel.is-active{display:block;}
.enhancement-settings-panel + .enhancement-settings-panel{margin-top:20px;}
.enhancement-settings-panel-head{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    padding:16px 24px;
    border-bottom:1px solid var(--enh-border);
    background:linear-gradient(180deg,#fcfcfd 0%,#f8fafc 100%);
}
.enhancement-settings-panel-title{display:flex;align-items:center;gap:10px;min-width:0;}
.enhancement-settings-panel-icon{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    width:30px;
    height:30px;
    border-radius:8px;
    background:var(--enh-accent-soft);
    color:var(--enh-accent);
    flex:0 0 30px;
}
.enhancement-settings-panel-icon svg{display:block;width:16px;height:16px;}
.enhancement-settings-panel-head h3{margin:0;font-size:16px;line-height:1.4;font-weight:700;color:var(--enh-text);text-wrap:balance;}
.enhancement-settings-panel-meta{
    display:inline-flex;
    align-items:center;
    gap:6px;
    padding:3px 10px;
    border-radius:999px;
    background:#ffffff;
    border:1px solid var(--enh-border);
    color:var(--enh-muted);
    font-size:12px;
    font-weight:500;
    white-space:nowrap;
    flex-shrink:0;
}
form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option{margin:0;padding:18px 24px;border-top:1px solid #f1f5f9;background:transparent;width:auto;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-settings-panel-head + .typecho-option{border-top:0;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option li{list-style:none;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field{display:grid;grid-template-columns:minmax(200px,32%) minmax(0,1fr);gap:8px 32px;align-items:start;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field-meta{min-width:0;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field-meta .typecho-label{margin:0;padding-top:7px;color:var(--enh-text);font-size:14px;font-weight:600;line-height:1.5;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field-meta .description{margin:6px 0 0;color:var(--enh-muted);font-size:12px;line-height:1.65;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field-control{min-width:0;display:flex;flex-wrap:wrap;align-items:center;gap:8px 18px;min-height:34px;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field-control > input.text,
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field-control > input[type="text"],
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field-control > input[type="password"],
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field-control > textarea,
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field-control > select{flex:1 1 100%;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field-control > span{display:inline-flex;align-items:center;gap:6px;margin:0;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field-control > span label{margin:0;cursor:pointer;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field-control > span input{margin:0;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field-control > .multiline{flex:1 1 100%;display:flex;align-items:center;gap:6px;margin:0;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field-control > .description{flex:1 1 100%;margin:0;color:var(--enh-muted);font-size:12px;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field-control > p.description:empty{display:none;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-option-no-bullet .description:empty{display:none;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-option-no-bullet > li{display:grid;grid-template-columns:minmax(200px,32%) minmax(0,1fr);column-gap:32px;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-option-no-bullet > li > *{grid-column:2;}
form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-action-row{margin:0;}
form.enhancement-settings-form.enhancement-settings-form--enhanced input[type="text"],
form.enhancement-settings-form.enhancement-settings-form--enhanced input[type="password"],
form.enhancement-settings-form.enhancement-settings-form--enhanced input[type="number"],
form.enhancement-settings-form.enhancement-settings-form--enhanced input[type="url"],
form.enhancement-settings-form.enhancement-settings-form--enhanced textarea,
form.enhancement-settings-form.enhancement-settings-form--enhanced select{width:100%;max-width:100%;min-height:34px;padding:6px 10px;border:1px solid #cfd8e3;border-radius:6px;background:#fff;box-sizing:border-box;font-size:13px;line-height:1.5;transition:border-color .15s ease,box-shadow .15s ease;}
form.enhancement-settings-form.enhancement-settings-form--enhanced textarea{min-height:96px;resize:vertical;}
form.enhancement-settings-form.enhancement-settings-form--enhanced input[type="text"]:focus,
form.enhancement-settings-form.enhancement-settings-form--enhanced input[type="password"]:focus,
form.enhancement-settings-form.enhancement-settings-form--enhanced input[type="number"]:focus,
form.enhancement-settings-form.enhancement-settings-form--enhanced input[type="url"]:focus,
form.enhancement-settings-form.enhancement-settings-form--enhanced textarea:focus,
form.enhancement-settings-form.enhancement-settings-form--enhanced select:focus{border-color:#93c5fd;box-shadow:0 0 0 3px var(--enh-accent-ring);outline:none;}
.enhancement-settings-app table{width:100%;max-width:100%;box-sizing:border-box;}
.enhancement-settings-app th,.enhancement-settings-app td,.enhancement-settings-app p,.enhancement-settings-app code{overflow-wrap:anywhere;word-break:break-word;}
.enhancement-settings-app code{white-space:normal;}
.enhancement-settings-app .enhancement-title{margin:0 0 12px;font-size:16px;line-height:1.4;font-weight:700;color:var(--enh-text);}
.enhancement-settings-app .enhancement-title::before{content:none !important;display:none !important;}
.enhancement-settings-app .enhancement-backup-box,.enhancement-settings-app .enhancement-update-box{margin-top:0;padding:0;border:0;border-radius:0;background:transparent;}
.enhancement-settings-app .enhancement-action-note{color:var(--enh-muted);}
.enhancement-settings-app .enhancement-smtp-test-status.is-success{color:#15803d;}
.enhancement-settings-app .enhancement-smtp-test-status.is-error{color:#b42318;}
.enhancement-settings-empty{display:none;padding:40px 16px;text-align:center;font-size:14px;line-height:1.8;color:var(--enh-muted);background:#fff;border:1px dashed #d8e2f0;border-radius:14px;}
.enhancement-settings-app.is-searching .enhancement-settings-empty.is-visible{display:block;}
@media (min-width: 992px) and (max-width: 1120px){
    .enhancement-settings-body{grid-template-columns:224px minmax(0,1fr);gap:18px;}
}
@media (min-width: 992px) and (max-height: 800px){
    .enhancement-settings-tabs{position:static;top:auto;}
    .enhancement-settings-nav{max-height:none;overflow:visible;}
}
@media (max-width: 991px){
    .enhancement-settings-body{grid-template-columns:minmax(0,1fr);gap:14px;}
    .enhancement-settings-tabs{
        position:static;
        top:auto;
        z-index:20;
        margin:0;
        padding:0;
        background:transparent;
        width:100%;
        min-width:0;
    }
    .enhancement-settings-tabs-row{
        background:var(--enh-surface);
        border:1px solid var(--enh-border);
        border-radius:14px;
        box-shadow:var(--enh-shadow-card);
        overflow:visible;
    }
    .enhancement-settings-nav-header{
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:10px;
        padding:10px 12px;
        border-bottom:1px solid var(--enh-border);
    }
    .enhancement-settings-tabs-row.is-collapsed .enhancement-settings-nav-header{
        border-bottom-color:transparent;
    }
    .enhancement-settings-nav-current{
        display:inline-flex;
        align-items:center;
        gap:8px;
        min-width:0;
        color:var(--enh-text);
        font-size:13px;
        font-weight:600;
    }
    .enhancement-settings-nav-current-icon{
        display:inline-flex;
        align-items:center;
        justify-content:center;
        width:24px;
        height:24px;
        border-radius:6px;
        background:var(--enh-accent-soft);
        color:var(--enh-accent);
        flex:0 0 24px;
    }
    .enhancement-settings-nav-current-icon svg{display:block;width:14px;height:14px;}
    .enhancement-settings-nav-current-text{
        min-width:0;
        overflow:hidden;
        text-overflow:ellipsis;
        white-space:nowrap;
    }
    .enhancement-settings-nav-toggle{
        appearance:none;
        display:inline-flex;
        align-items:center;
        justify-content:center;
        gap:4px;
        min-height:32px;
        padding:0 11px;
        margin:0;
        border:1px solid var(--enh-border-strong);
        border-radius:8px;
        background:var(--enh-surface);
        color:#334155;
        font-family:inherit;
        font-size:12px;
        font-weight:500;
        line-height:1;
        white-space:nowrap;
        cursor:pointer;
        flex-shrink:0;
        transition:background-color .15s ease,border-color .15s ease,color .15s ease,transform .12s cubic-bezier(.2,0,0,1);
    }
    .enhancement-settings-nav-toggle:hover,
    .enhancement-settings-nav-toggle:focus-visible{
        background:var(--enh-surface-subtle);
        border-color:rgba(15,23,42,.24);
        color:var(--enh-text);
        outline:none;
    }
    .enhancement-settings-nav-toggle:focus-visible{box-shadow:0 0 0 3px var(--enh-accent-ring);}
    .enhancement-settings-nav-toggle:active{transform:scale(.96);}
    .enhancement-settings-tabs-row.is-collapsed .enhancement-settings-nav{display:none;}
    .enhancement-settings-nav{
        display:flex;
        flex-direction:column;
        gap:10px;
        padding:10px;
        border:0;
        border-radius:0 0 14px 14px;
        background:transparent;
        box-shadow:none;
        max-height:none;
        overflow:visible;
    }
    .enhancement-settings-nav-group{display:flex;flex-direction:column;gap:6px;}
    .enhancement-settings-nav-group + .enhancement-settings-nav-group{margin-top:0;padding-top:10px;border-top:1px solid rgba(15,23,42,.06);}
    .enhancement-settings-nav-group-title{display:block;padding:0 2px;}
    .enhancement-settings-nav-items{
        display:grid;
        grid-template-columns:repeat(4,minmax(0,1fr));
        gap:6px;
    }
    .enhancement-settings-nav-item{
        width:100%;
        min-width:0;
        min-height:40px;
        padding:8px 10px;
        gap:6px;
        border:1px solid rgba(15,23,42,.08);
        background:var(--enh-surface-subtle);
        border-radius:8px;
    }
    .enhancement-settings-nav-item:hover{
        background:#f1f5f9;
        border-color:rgba(15,23,42,.14);
    }
    .enhancement-settings-nav-item.is-active,
    .enhancement-settings-nav-item.is-search-focus{
        background:var(--enh-accent-soft);
        border-color:rgba(37,99,235,.28);
    }
    .enhancement-settings-nav-item:active{transform:scale(.96);}
    .enhancement-settings-nav-item::before{display:none;}
    .enhancement-settings-nav-label{display:none;}
    .enhancement-settings-nav-short{
        display:block;
        flex:1 1 auto;
        min-width:0;
        overflow:hidden;
        text-overflow:ellipsis;
    }
    .enhancement-settings-nav-badge{min-width:18px;height:18px;padding:0 5px;font-size:10px;}
    form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field,
    form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-option-no-bullet > li{grid-template-columns:minmax(0,1fr);}
    form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-option-no-bullet > li > *{grid-column:1;}
    form.enhancement-settings-form.enhancement-settings-form--enhanced .enhancement-field-meta .typecho-label{padding-top:0;}
}
@media (max-width: 767px){
    .enhancement-settings-header{flex-direction:column;align-items:stretch;padding:14px 16px;}
    .enhancement-settings-tools{justify-content:stretch;}
    .enhancement-settings-search{flex:1 1 auto;min-width:0;}
    .enhancement-settings-nav-items{grid-template-columns:repeat(3,minmax(0,1fr));}
    .enhancement-settings-panel-head{padding:14px 16px;}
    .enhancement-settings-panel-meta{display:none;}
    form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option{padding:16px;}
    .enhancement-settings-content-wrap{padding-bottom:24px;}
    form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option-submit{position:static!important;justify-content:stretch;margin:16px 0 0!important;}
    form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option-submit li{width:100%!important;}
    form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option-submit input[type="submit"],
    form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option-submit button[type="submit"]{width:100%;min-width:0;box-shadow:none;}
}
@media (max-width: 519px){
    .enhancement-settings-nav-items{grid-template-columns:repeat(2,minmax(0,1fr));}
    .enhancement-settings-nav-item{padding:8px 8px;}
}
@media (max-width: 420px){
    .enhancement-settings-nav-badge{display:none;}
    .enhancement-settings-app.is-searching .enhancement-settings-nav-badge:not(.is-empty){display:inline-flex;}
}
@media (prefers-reduced-motion: reduce){
    .enhancement-settings-search,
    .enhancement-settings-toolbar-btn,
    .enhancement-settings-nav-toggle,
    .enhancement-settings-nav-item,
    .enhancement-settings-nav-item::before,
    .enhancement-settings-nav-icon,
    .enhancement-settings-nav-badge,
    form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option-submit input[type="submit"],
    form.enhancement-settings-form.enhancement-settings-form--enhanced .typecho-option-submit button[type="submit"]{
        transition:none!important;
    }
    .enhancement-settings-nav-item:active,
    .enhancement-settings-nav-toggle:active,
    .enhancement-settings-toolbar-btn:active{transform:none!important;}
}
</style>
<script>
(function () {
    var booted = false;

    function boot() {
        var $ = window.jQuery;
        if (booted) {
            return true;
        }
        if (!$) {
            return false;
        }

        booted = true;
        $(function () {
        var pluginVersion = __ENHANCEMENT_PLUGIN_VERSION_JSON__ || '';
        var $page = $('.typecho-page-main .col-mb-12.col-tb-8.col-tb-offset-2').first();
        if (!$page.length) {
            return;
        }

        var $form = $page.children('form').first();
        if (!$form.length || !$form.find('.enhancement-title').length || $form.data('enhancementConfigLayout')) {
            return;
        }

        $form.data('enhancementConfigLayout', '1');

        var $looseBlocks = $page.children('.typecho-option').detach();
        var $configForm = $form.detach();
        var $submits = $configForm.find('.typecho-option-submit');
        var $submit = $submits.first().detach();
        $submits.slice(1).remove();
        var $options = $configForm.children('.typecho-option').not('.typecho-option-submit').detach();

        var $introBlocks = $looseBlocks.filter(function () {
            return $(this).find('#enhancement-links-help').length > 0;
        });
        var $backupBlocks = $looseBlocks.filter(function () {
            return $(this).find('.enhancement-backup-box').length > 0;
        });
        var $updateBlocks = $looseBlocks.filter(function () {
            return $(this).find('.enhancement-update-box').length > 0;
        });
        var $miscBlocks = $looseBlocks.not($introBlocks).not($backupBlocks).not($updateBlocks);

        $introBlocks.find('#enhancement-links-help-toggle').remove();
        $introBlocks.find('#enhancement-links-help').show();

        var $app = $('<div class="enhancement-settings-app"></div>');
        var $header = $('<div class="enhancement-settings-header"></div>');
        var $brand = $('<div class="enhancement-settings-brand"><h2>Enhancement <span class="enhancement-settings-version"></span></h2><p>按功能分组管理插件设置，支持关键词筛选、键盘切换与当前分组记忆。</p></div>');
        var $tools = $('<div class="enhancement-settings-tools"></div>');
        var $search = $('<label class="enhancement-settings-search"><span class="enhancement-settings-search-icon" aria-hidden="true">⌕</span><input type="search" id="enhancement-settings-search-input" placeholder="搜索设置项"></label>');
        var $toggleBtn = $('<button type="button" class="enhancement-settings-toolbar-btn">展开全部</button>');
        var $body = $('<div class="enhancement-settings-body"></div>');
        var $tabs = $('<div class="enhancement-settings-tabs"><div class="enhancement-settings-tabs-row"><div class="enhancement-settings-nav-header"><div class="enhancement-settings-nav-current"><span class="enhancement-settings-nav-current-icon" aria-hidden="true"></span><span class="enhancement-settings-nav-current-text"></span></div><button type="button" class="enhancement-settings-nav-toggle" aria-expanded="true">收起菜单</button></div><div class="enhancement-settings-nav" role="tablist" aria-label="插件设置分组"></div></div></div>');
        var $tabsRow = $tabs.find('.enhancement-settings-tabs-row');
        var $navCurrentIcon = $tabs.find('.enhancement-settings-nav-current-icon');
        var $navCurrentText = $tabs.find('.enhancement-settings-nav-current-text');
        var $navToggle = $tabs.find('.enhancement-settings-nav-toggle');
        var $nav = $tabs.find('.enhancement-settings-nav');
        var $contentWrap = $('<div class="enhancement-settings-content-wrap"></div>');
        var $main = $('<div class="enhancement-settings-main"></div>');
        var $empty = $('<div class="enhancement-settings-empty">没有找到匹配的设置项，请换个关键词试试。</div>');

        $brand.find('.enhancement-settings-version').text('v' + pluginVersion);
        $tools.append($search).append($toggleBtn);
        $header.append($brand).append($tools);
        $body.append($tabs).append($contentWrap);
        $app.append($header).append($body);
        $page.append($app);
        $page.addClass('enhancement-settings-page');
        $page.closest('.body.container').addClass('enhancement-settings-container');

        $configForm.addClass('enhancement-settings-form enhancement-settings-form--enhanced');
        $contentWrap.append($configForm);
        $configForm.prepend($main);
        $main.append($empty);
        if ($submit.length) {
            var $submitControl = $submit.find('input[type="submit"], button[type="submit"]').first();
            if ($submitControl.length) {
                if ($submitControl.is('input')) {
                    $submitControl.val('保存设置');
                } else {
                    $submitControl.text('保存设置');
                }
            }
            $configForm.append($submit);
        } else {
            $submit = $('<ul class="typecho-option typecho-option-submit"><li><button type="submit" class="primary">保存设置</button></li></ul>');
            $configForm.append($submit);
        }

        var iconPaths = {
            sliders: '<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>',
            link: '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
            rss: '<path d="M4 11a9 9 0 0 1 9 9"/><path d="M4 4a16 16 0 0 1 16 16"/><circle cx="5" cy="19" r="1"/>',
            moment: '<circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/>',
            shield: '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
            filter: '<polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>',
            api: '<polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/>',
            spark: '<path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9L12 3z"/><path d="M5 18l.9 2.1L8 21l-2.1.9L5 24l-.9-2.1L2 21l2.1-.9L5 18z" transform="translate(0 -3)"/>',
            qq: '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
            wechat: '<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>',
            mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><polyline points="3 7 12 13 21 7"/>',
            cloud: '<path d="M18 10h-1.26A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z"/>',
            wrench: '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
            backup: '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>',
            update: '<polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>',
            help: '<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
            folder: '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>'
        };

        function buildIconSvg(name) {
            var body = iconPaths[name] || iconPaths.folder;
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + body + '</svg>';
        }

        var groupDefs = [
            { id: 'core', label: '内容与功能' },
            { id: 'security', label: '安全与接口' },
            { id: 'notify', label: 'AI 与消息通知' },
            { id: 'system', label: '存储与维护' },
            { id: 'other', label: '其他设置' }
        ];

        var sectionMetaRules = [
            { keys: ['版本更新', '更新', '升级'], key: 'update', group: 'system', order: 14, short: '版本更新', icon: 'update', showBadge: false },
            { keys: ['功能开关', '开关'], key: 'features', group: 'core', order: 1, short: '功能开关', icon: 'sliders', showBadge: true },
            { keys: ['友链'], key: 'links', group: 'core', order: 2, short: '友链输出', icon: 'link', showBadge: true },
            { keys: ['朋友文章'], key: 'friend-posts', group: 'core', order: 3, short: '朋友文章', icon: 'rss', showBadge: true },
            { keys: ['瞬间'], key: 'moments', group: 'core', order: 4, short: '瞬间设置', icon: 'moment', showBadge: true },
            { keys: ['安全', 'Turnstile'], key: 'security', group: 'security', order: 5, short: '安全设置', icon: 'shield', showBadge: true },
            { keys: ['评论防御'], key: 'comment-guard', group: 'security', order: 6, short: '评论防御', icon: 'filter', showBadge: true },
            { keys: ['REST'], key: 'rest-api', group: 'security', order: 7, short: 'REST API', icon: 'api', showBadge: true },
            { keys: ['AI', '摘要'], key: 'ai', group: 'notify', order: 8, short: 'AI 设置', icon: 'spark', showBadge: true },
            { keys: ['QQ'], key: 'qq', group: 'notify', order: 9, short: 'QQ 通知', icon: 'qq', showBadge: true },
            { keys: ['微信'], key: 'weixin', group: 'notify', order: 10, short: '微信通知', icon: 'wechat', showBadge: true },
            { keys: ['邮件', 'SMTP'], key: 'smtp', group: 'notify', order: 11, label: '邮件提醒（SMTP）', short: 'SMTP 邮件', icon: 'mail', showBadge: true },
            { keys: ['附件', '上传', 'S3'], key: 's3', group: 'system', order: 12, short: 'S3 上传', icon: 'cloud', showBadge: true },
            { keys: ['维护'], key: 'maintenance', group: 'system', order: 13, short: '维护设置', icon: 'wrench', showBadge: true },
            { keys: ['备份'], key: 'backup', group: 'system', order: 15, short: '设置备份', icon: 'backup', showBadge: false },
            { keys: ['帮助', '概览'], key: 'help', group: 'system', order: 16, short: '使用帮助', icon: 'help', showBadge: false }
        ];

        var usedSectionKeys = {};
        function resolveSectionMeta(title, fallbackOrder) {
            var heading = $.trim(title || '') || '其他';
            var compact = heading.replace(/\s+/g, '');
            var matched = null;
            for (var i = 0; i < sectionMetaRules.length; i++) {
                var rule = sectionMetaRules[i];
                for (var j = 0; j < rule.keys.length; j++) {
                    if (compact.indexOf(rule.keys[j]) >= 0) {
                        matched = rule;
                        break;
                    }
                }
                if (matched) {
                    break;
                }
            }

            var key = matched ? matched.key : ('section-' + fallbackOrder);
            if (usedSectionKeys[key]) {
                key = key + '-' + fallbackOrder;
            }
            usedSectionKeys[key] = true;

            return {
                key: key,
                group: matched ? matched.group : 'other',
                order: matched ? matched.order : (100 + fallbackOrder),
                heading: heading,
                label: (matched && matched.label) ? matched.label : heading,
                title: matched ? matched.short : compact.slice(0, 4),
                icon: matched ? matched.icon : 'folder',
                showBadge: matched ? matched.showBadge : true
            };
        }

        var sections = [];
        function pushSection(title, nodes) {
            if (!nodes || !nodes.length) {
                return;
            }
            var meta = resolveSectionMeta(title, sections.length);
            sections.push({
                meta: meta,
                key: meta.key,
                group: meta.group,
                order: meta.order,
                label: meta.label,
                title: meta.title,
                heading: meta.heading,
                icon: meta.icon,
                showBadge: meta.showBadge,
                nodes: nodes
            });
        }

        if ($updateBlocks.length) {
            pushSection('版本更新', $.makeArray($updateBlocks));
        }

        var currentTitle = '';
        var currentNodes = [];
        $options.each(function () {
            var $item = $(this);
            var $title = $item.find('.enhancement-title:first');
            if ($title.length) {
                pushSection(currentTitle, currentNodes);
                currentTitle = $.trim($title.text()) || '未分类';
                currentNodes = [this];
            } else {
                if (!currentTitle) {
                    currentTitle = '未分类';
                }
                currentNodes.push(this);
            }
        });
        pushSection(currentTitle, currentNodes);

        if ($backupBlocks.length) {
            pushSection('设置备份', $.makeArray($backupBlocks));
        }

        if ($introBlocks.length || $miscBlocks.length) {
            pushSection('使用帮助', $.makeArray($introBlocks).concat($.makeArray($miscBlocks)));
        }

        if (!sections.length) {
            return;
        }

        sections.sort(function (a, b) {
            return a.order - b.order;
        });

        function splitField(node) {
            var $option = $(node);
            if (!$option.is('ul.typecho-option') || $option.hasClass('enhancement-option-no-bullet')) {
                return;
            }

            var $li = $option.children('li').first();
            var $label = $li.children('label.typecho-label').first();
            if (!$label.length) {
                return;
            }

            $label.children('.enhancement-title').remove();
            $label.children('hr').remove();

            var $meta = $('<div class="enhancement-field-meta"></div>');
            var $control = $('<div class="enhancement-field-control"></div>');
            $meta.append($label).append($li.children('p.description'));
            $control.append($li.contents());
            $li.addClass('enhancement-field').append($meta).append($control);
        }

        var groupMap = {};
        var navGroups = [];
        $.each(groupDefs, function (_, def) {
            var $groupEl = $('<div class="enhancement-settings-nav-group"></div>').attr('data-group', def.id);
            var $itemsWrap = $('<div class="enhancement-settings-nav-items"></div>');
            $groupEl.append($('<div class="enhancement-settings-nav-group-title"></div>').text(def.label));
            $groupEl.append($itemsWrap);
            groupMap[def.id] = {
                id: def.id,
                label: def.label,
                el: $groupEl,
                itemsWrap: $itemsWrap,
                items: []
            };
        });

        var panels = [];
        var panelsByKey = {};
        $.each(sections, function (_, section) {
            var sectionId = 'enhancement-settings-section-' + section.key;
            var groupObj = groupMap[section.group] || groupMap.other;
            var iconSvg = buildIconSvg(section.icon);

            var $navItem = $('<button type="button" class="enhancement-settings-nav-item" role="tab" aria-selected="false" tabindex="-1"></button>')
                .attr('data-section', sectionId)
                .attr('data-section-key', section.key)
                .attr('aria-controls', sectionId)
                .attr('title', section.heading);
            $navItem.append($('<span class="enhancement-settings-nav-icon" aria-hidden="true"></span>').html(iconSvg));
            $navItem.append($('<span class="enhancement-settings-nav-label"></span>').text(section.label));
            $navItem.append($('<span class="enhancement-settings-nav-short"></span>').text(section.title));
            if (section.key === 'update') {
                $navItem.append($('<span class="enhancement-settings-nav-dot" title="发现新版本" aria-hidden="true"></span>'));
            }
            var $badge = $('<span class="enhancement-settings-nav-badge is-empty"></span>');
            $navItem.append($badge);
            groupObj.itemsWrap.append($navItem);

            var $panel = $('<section class="enhancement-settings-panel" role="tabpanel"></section>')
                .attr('data-section', sectionId)
                .attr('data-section-key', section.key)
                .attr('id', sectionId);
            var $panelHead = $('<div class="enhancement-settings-panel-head"></div>');
            var $panelTitle = $('<div class="enhancement-settings-panel-title"></div>')
                .append($('<span class="enhancement-settings-panel-icon" aria-hidden="true"></span>').html(iconSvg))
                .append($('<h3></h3>').text(section.heading));
            var $panelMeta = $('<span class="enhancement-settings-panel-meta"></span>').text(groupObj.label);
            $panelHead.append($panelTitle).append($panelMeta);
            $panel.append($panelHead);

            $.each(section.nodes, function (_, node) {
                var $node = $(node);
                $node.children('.enhancement-title').remove();
                if ($node.find('input, textarea, select').length && !$node.find('input:not([type="hidden"]), textarea, select').length) {
                    $configForm.append($node.hide());
                    return;
                }
                splitField(node);
                $panel.append(node);
            });

            var totalCount = $panel.children('.typecho-option').length;
            if (section.showBadge && totalCount > 0) {
                $panelMeta.text(groupObj.label + ' · ' + totalCount + ' 项');
            }
            if ($panel.find('.enhancement-update-upgrade:not(.is-hidden)').length > 0) {
                $navItem.addClass('has-update');
            }

            $main.append($panel);
            var panelItem = {
                id: sectionId,
                key: section.key,
                heading: section.heading,
                iconSvg: iconSvg,
                group: groupObj,
                showBadge: section.showBadge,
                totalCount: totalCount,
                nav: $navItem,
                badge: $badge,
                panel: $panel
            };
            groupObj.items.push(panelItem);
            panels.push(panelItem);
            panelsByKey[section.key] = panelItem;
        });

        $.each(groupDefs, function (_, def) {
            var g = groupMap[def.id];
            if (g && g.items.length) {
                $nav.append(g.el);
                navGroups.push(g);
            }
        });

        var storageKey = 'enhancement_settings_active_tab';
        function readSavedSectionKey() {
            var hash = window.location.hash || '';
            var m = hash.match(/enh-tab=([a-z0-9-]+)/i);
            if (m && m[1] && panelsByKey[m[1]]) {
                return m[1];
            }
            try {
                var stored = window.sessionStorage ? window.sessionStorage.getItem(storageKey) : '';
                if (stored && panelsByKey[stored]) {
                    return stored;
                }
            } catch (e) {
            }
            return panels[0].key;
        }

        function persistSectionKey(key) {
            if (!key) {
                return;
            }
            try {
                if (window.sessionStorage) {
                    window.sessionStorage.setItem(storageKey, key);
                }
            } catch (e) {
            }
            try {
                if (window.history && window.history.replaceState) {
                    window.history.replaceState(null, '', '#enh-tab=' + encodeURIComponent(key));
                }
            } catch (e) {
            }
        }

        var initialKey = readSavedSectionKey();
        var currentSectionId = panelsByKey[initialKey] ? panelsByKey[initialKey].id : panels[0].id;
        var showAll = false;
        var $searchInput = $search.find('input');

        function escapeHtml(value) {
            return $('<div></div>').text(value == null ? '' : String(value)).html();
        }

        function renderUpdateState(state, fallbackMessage) {
            state = state || {};
            var $box = $app.find('.enhancement-update-box').first();
            if (!$box.length) {
                return;
            }

            var remoteVersion = $.trim(state.remote_version || '');
            var error = $.trim(state.error || '');
            var hasUpdate = !!state.has_update;
            var html = '';

            if (error) {
                html = '<p class="enhancement-action-note" style="margin:8px 0 0;color:#b42318;">上次检查失败：' + escapeHtml(error) + '</p>';
            } else if (remoteVersion) {
                html = '<p class="enhancement-action-note" style="margin:8px 0 0;">远程版本：<strong>' + escapeHtml(remoteVersion) + '</strong></p>';
                html += '<p class="enhancement-action-note" style="margin:6px 0 0;color:' + (hasUpdate ? '#1a7f37' : '#64748b') + ';">'
                    + (hasUpdate ? '检测结果：发现新版本，可在线升级。' : '检测结果：当前已是最新版本。')
                    + '</p>';
            } else {
                html = '<p class="enhancement-action-note" style="margin:8px 0 0;">' + escapeHtml(fallbackMessage || '检查更新失败，请稍后重试。') + '</p>';
            }

            $box.find('.enhancement-update-status').html(html);
            $box.find('.enhancement-update-upgrade').toggleClass('is-hidden', !hasUpdate);
            if (panelsByKey.update) {
                panelsByKey.update.nav.toggleClass('has-update', hasUpdate);
            }
        }

        $app.on('click', '[data-enhancement-post-url]', function (event) {
            event.preventDefault();
            var $button = $(this);
            var url = $button.attr('data-enhancement-post-url') || '';
            if (!url || $button.prop('disabled')) {
                return;
            }
            var confirmText = $button.attr('data-enhancement-confirm') || '';
            if (confirmText && !window.confirm(confirmText)) {
                return;
            }
            var postForm = document.createElement('form');
            postForm.method = 'POST';
            postForm.action = url;
            postForm.style.display = 'none';
            document.body.appendChild(postForm);
            postForm.submit();
        });

        $app.on('click', '.enhancement-smtp-test', function (event) {
            event.preventDefault();

            var $button = $(this);
            var url = $button.attr('href') || '';
            if (!url || $button.data('loading')) {
                return;
            }

            var fieldNames = ['SMTPHost', 'SMTPUserName', 'SMTPPassword', 'from', 'fromName', 'adminfrom', 'SMTPSecure', 'SMTPPort'];
            var selector = $.map(fieldNames, function (name) {
                return '[name="' + name + '"]';
            }).join(',');
            var originalText = $button.text();
            var $status = $button.closest('.enhancement-action-row').find('.enhancement-smtp-test-status');

            $button.data('loading', '1').text('发送中...');
            $status.removeClass('is-success is-error').text('正在连接 SMTP 服务器并发送测试邮件...');

            $.ajax({
                url: url,
                type: 'POST',
                dataType: 'json',
                data: $form.find(selector).serialize(),
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            }).done(function (response) {
                var success = !!(response && response.success);
                $status
                    .toggleClass('is-success', success)
                    .toggleClass('is-error', !success)
                    .text(response && response.message ? response.message : (success ? '测试邮件发送成功。' : '测试邮件发送失败。'));
            }).fail(function (xhr) {
                var response = xhr && xhr.responseJSON ? xhr.responseJSON : null;
                $status
                    .removeClass('is-success')
                    .addClass('is-error')
                    .text(response && response.message ? response.message : '测试邮件发送失败，请检查 SMTP 设置和服务器网络。');
            }).always(function () {
                $button.data('loading', '').text(originalText);
            });
        });

        $app.on('click', '.enhancement-update-check', function (event) {
            event.preventDefault();

            var $button = $(this);
            var url = $button.attr('href') || '';
            if (!url || $button.data('loading')) {
                return;
            }

            var originalText = $button.text();
            $button.data('loading', '1').text('检查中...');
            $.ajax({
                url: url,
                type: 'GET',
                dataType: 'json',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            }).done(function (response) {
                renderUpdateState(response && response.update_state ? response.update_state : {}, response && response.message ? response.message : '');
            }).fail(function (xhr, textStatus) {
                var response = xhr && xhr.responseJSON ? xhr.responseJSON : null;
                if (!response && xhr && typeof xhr.responseText === 'string' && xhr.responseText) {
                    try {
                        response = JSON.parse(xhr.responseText);
                    } catch (e) {
                        response = null;
                    }
                }
                if (response && response.update_state) {
                    renderUpdateState(response.update_state, response.message || '');
                } else {
                    var fallbackError = '检查更新失败，请稍后重试。';
                    if (response && response.message) {
                        fallbackError = response.message;
                    } else if (textStatus === 'timeout') {
                        fallbackError = '检查更新超时，请稍后重试。';
                    } else if (textStatus === 'parsererror') {
                        fallbackError = '检查更新返回格式异常，请刷新页面后重试。';
                    } else if (xhr && xhr.status) {
                        fallbackError = '检查更新请求失败（HTTP ' + xhr.status + '），请稍后重试。';
                    }
                    renderUpdateState({ error: fallbackError });
                }
            }).always(function () {
                $button.data('loading', '').text(originalText);
            });
        });

        function setMobileMenuCollapsed(collapsed) {
            $tabsRow.toggleClass('is-collapsed', !!collapsed);
            $navToggle.attr('aria-expanded', collapsed ? 'false' : 'true').text(collapsed ? '展开菜单' : '收起菜单');
        }

        $navToggle.on('click', function () {
            setMobileMenuCollapsed(!$tabsRow.hasClass('is-collapsed'));
        });

        function updateLayout() {
            var keyword = $.trim(($searchInput.val() || '').toLowerCase());
            var isSearching = keyword !== '';
            var visibleCount = 0;
            var firstVisibleTab = null;
            var activeItem = null;

            $app.toggleClass('is-searching', isSearching);
            if (isSearching && $tabsRow.hasClass('is-collapsed')) {
                setMobileMenuCollapsed(false);
            }

            $.each(panels, function (_, item) {
                var matchCount = 0;
                item.panel.children('.typecho-option').each(function () {
                    var $option = $(this);
                    var matched = true;
                    if (isSearching) {
                        matched = ($option.text() || '').toLowerCase().indexOf(keyword) >= 0;
                    }
                    $option.toggle(matched);
                    if (matched) {
                        matchCount++;
                    }
                });

                var navVisible = !isSearching || matchCount > 0;
                item.navVisible = navVisible;
                item.nav.toggle(navVisible).prop('hidden', !navVisible);
                if (!navVisible) {
                    item.nav.removeClass('is-search-focus');
                }
                if (navVisible && !firstVisibleTab) {
                    firstVisibleTab = item;
                }

                if (isSearching) {
                    if (matchCount > 0) {
                        item.badge.text(String(matchCount)).removeClass('is-empty');
                    } else {
                        item.badge.text('').addClass('is-empty');
                    }
                } else if (item.showBadge && item.totalCount > 0) {
                    item.badge.text(String(item.totalCount)).removeClass('is-empty');
                } else {
                    item.badge.text('').addClass('is-empty');
                }

                var isActive = !isSearching && item.id === currentSectionId;
                if (isActive) {
                    activeItem = item;
                }
                var shouldShow = isSearching ? (matchCount > 0) : (showAll || isActive);
                item.panel.toggle(shouldShow);
                item.panel.prop('hidden', !shouldShow);
                item.panel.toggleClass('is-active', isActive);
                item.nav.toggleClass('is-active', isActive);
                item.nav.attr('aria-selected', isActive ? 'true' : 'false');
                if (!isSearching) {
                    item.nav.removeClass('is-search-focus');
                    item.nav.attr('tabindex', isActive ? '0' : '-1');
                } else {
                    item.nav.attr('tabindex', navVisible && firstVisibleTab === item ? '0' : '-1');
                }

                if (shouldShow) {
                    visibleCount++;
                }
            });

            if (isSearching) {
                $navCurrentIcon.html(buildIconSvg('sliders'));
                $navCurrentText.text(visibleCount > 0 ? ('搜索匹配 · ' + visibleCount + ' 个分组') : '搜索无匹配项');
            } else if (activeItem) {
                $navCurrentIcon.html(activeItem.iconSvg);
                $navCurrentText.text('当前：' + activeItem.heading);
            }

            $.each(navGroups, function (_, group) {
                var groupVisible = false;
                $.each(group.items, function (_, item) {
                    if (item.navVisible) {
                        groupVisible = true;
                        return false;
                    }
                });
                group.el.toggle(groupVisible).prop('hidden', !groupVisible);
            });

            $empty.toggleClass('is-visible', isSearching && visibleCount === 0);

            if (isSearching) {
                $toggleBtn.text('清空搜索');
            } else {
                $toggleBtn.text(showAll ? '收起分组' : '展开全部');
            }
        }

        function activateSectionByNav($btn, focusButton) {
            var sectionId = $btn.attr('data-section') || '';
            var sectionKey = $btn.attr('data-section-key') || '';
            if (!sectionId) {
                return;
            }

            if ($app.hasClass('is-searching')) {
                $nav.find('.enhancement-settings-nav-item').removeClass('is-search-focus').attr('tabindex', '-1');
                $btn.addClass('is-search-focus').attr('tabindex', '0');
                var $target = $main.find('.enhancement-settings-panel[data-section="' + sectionId + '"]');
                if ($target.length && $target.is(':visible') && $target.get(0).scrollIntoView) {
                    $target.get(0).scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
                if (focusButton) {
                    $btn.trigger('focus');
                }
                return;
            }

            currentSectionId = sectionId;
            persistSectionKey(sectionKey);
            updateLayout();
            if (focusButton) {
                $btn.trigger('focus');
            }
        }

        $nav.on('click', '.enhancement-settings-nav-item', function () {
            activateSectionByNav($(this), false);
        });

        $nav.on('keydown', '.enhancement-settings-nav-item', function (event) {
            var key = event.key || '';
            if (key !== 'ArrowDown' && key !== 'ArrowUp' && key !== 'ArrowLeft' && key !== 'ArrowRight' && key !== 'Home' && key !== 'End') {
                return;
            }
            var $visibleItems = $nav.find('.enhancement-settings-nav-item').filter(function () {
                return !this.hidden && this.style.display !== 'none';
            });
            if (!$visibleItems.length) {
                return;
            }
            event.preventDefault();
            var idx = $visibleItems.index(this);
            var nextIdx = idx;
            if (key === 'Home') {
                nextIdx = 0;
            } else if (key === 'End') {
                nextIdx = $visibleItems.length - 1;
            } else if (key === 'ArrowDown' || key === 'ArrowRight') {
                nextIdx = (idx + 1) % $visibleItems.length;
            } else {
                nextIdx = (idx - 1 + $visibleItems.length) % $visibleItems.length;
            }
            activateSectionByNav($visibleItems.eq(nextIdx), true);
        });

        $toggleBtn.on('click', function () {
            if ($app.hasClass('is-searching')) {
                $searchInput.val('');
                updateLayout();
                return;
            }

            showAll = !showAll;
            updateLayout();
        });

        $searchInput.on('input', function () {
            updateLayout();
        }).on('keydown', function (event) {
            if (event.key === 'Escape' && $.trim($searchInput.val() || '') !== '') {
                event.preventDefault();
                $searchInput.val('');
                updateLayout();
            }
        });

        $(window).on('hashchange', function () {
            var nextKey = readSavedSectionKey();
            if (panelsByKey[nextKey] && panelsByKey[nextKey].id !== currentSectionId) {
                currentSectionId = panelsByKey[nextKey].id;
                updateLayout();
            }
        });

            updateLayout();
        });

        return true;
    }

    if (boot()) {
        return;
    }

    var attempts = 0;
    var timer = window.setInterval(function () {
        attempts++;
        if (boot() || attempts > 200) {
            window.clearInterval(timer);
        }
    }, 50);
})();
</script>
HTML
        );
    }

    public static function renderLinksHelp()
    {
        echo '<div class="typecho-option" style="margin-top:12px;">
            <button type="button" class="btn enhancement-action-btn" id="enhancement-links-help-toggle" style="display:none;">帮助</button>
            <div id="enhancement-links-help" style="display:none; margin-top:10px;">
                <p>【管理】→【友情链接】进入审核页面。</p>
                <p>友链支持后台审核与前台提交。</p>
                <p>前台提交表单：</p>
                <p>前台可使用 <code>Enhancement_Plugin::publicForm()->render();</code> 输出提交表单。</p>
                <p>或自定义表单提交到 <code>/action/enhancement-submit</code>（需带安全 token）。</p>
                <p>文章内容可用标签 <code>&lt;links 0 sort 32&gt;SHOW_TEXT&lt;/links&gt;</code> 输出友链。</p>
                <p>模板可使用 <code>&lt;?php $this-&gt;enhancement(&quot;SHOW_TEXT&quot;, 0, null, 32); ?&gt;</code> 输出。</p>
                <p>仅审核通过（state=1）的友链会被输出。</p>
                <div style="margin-top:10px;">
                    <table>
                        <colgroup>
                            <col width="30%" />
                            <col width="70%" />
                        </colgroup>
                        <thead>
                            <tr>
                                <th>字段</th>
                                <th>对应数据</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="field">{url}</td>
                                <td>友链地址</td>
                            </tr>
                            <tr>
                                <td class="field">{title}<br />{description}</td>
                                <td>友链描述</td>
                            </tr>
                            <tr>
                                <td class="field">{name}</td>
                                <td>友链名称</td>
                            </tr>
                            <tr>
                                <td class="field">{image}</td>
                                <td>友链图片</td>
                            </tr>
                            <tr>
                                <td class="field">{size}</td>
                                <td>图片尺寸</td>
                            </tr>
                            <tr>
                                <td class="field">{sort}</td>
                                <td>友链分类</td>
                            </tr>
                            <tr>
                                <td class="field">{user}</td>
                                <td>自定义数据</td>
                            </tr>
                            <tr>
                                <td class="field">{lid}</td>
                                <td>链接的数据表ID</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div style="margin-top:10px;">
                    <p>扩展功能：</p>
                    <p>评论同步：游客/登录用户评论时自动同步历史评论中的网址/昵称/邮箱。</p>
                    <p>标签助手：后台写文章时显示标签快捷选择列表。</p>
                    <p>Sitemap：访问 <code>/sitemap.xml</code>。</p>
                </div>
            </div>
        </div>
        <script>
        (function () {
            var btn = document.getElementById("enhancement-links-help-toggle");
            var panel = document.getElementById("enhancement-links-help");
            if (!btn || !panel) return;
            btn.addEventListener("click", function () {
                panel.style.display = panel.style.display === "none" ? "block" : "none";
            });
        })();
        </script>';
    }

    public static function renderBackupActions($backupUrl)
    {
        echo '<div class="typecho-option">'
            . '<h3 class="enhancement-title">设置备份</h3>'
            . '<div class="enhancement-backup-box">'
            . '<p style="margin:0;">备份本插件的设置内容,将直接保存到数据库。方便下次启用插件时快速恢复设置。</p>'
            . '<div class="enhancement-backup-actions">'
            . '<button type="button" class="btn enhancement-action-btn" data-enhancement-post-url="' . htmlspecialchars($backupUrl, ENT_QUOTES, 'UTF-8') . '">' . _t('备份插件设置') . '</button>'
            . '</div>'
            . '</div>'
            . '</div>';
    }

    public static function renderBackupHistory(array $backupRows)
    {
        if (empty($backupRows)) {
            return;
        }

        echo '<div class="typecho-option">'
            . '<div class="enhancement-backup-box">'
            . '<p style="margin:0 0 8px;"><strong>' . _t('最近 5 条备份') . '</strong></p>'
            . '<ol class="enhancement-backup-list">';

        foreach ($backupRows as $row) {
            $backupName = isset($row['name']) ? trim((string)$row['name']) : '';
            if ($backupName === '') {
                continue;
            }

            $timeText = $backupName;
            if (preg_match('/(?:^enh:bak:|backup:)(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})-/', $backupName, $matches)) {
                $timeText = $matches[1] . '-' . $matches[2] . '-' . $matches[3] . ' ' . $matches[4] . ':' . $matches[5] . ':' . $matches[6];
            }

            $restoreByNameUrl = Helper::security()->getIndex('/action/enhancement-edit?do=restore-settings&backup_name=' . rawurlencode($backupName));
            $deleteByNameUrl = Helper::security()->getIndex('/action/enhancement-edit?do=delete-backup&backup_name=' . rawurlencode($backupName));

            echo '<li>'
                . '<code>' . htmlspecialchars($timeText, ENT_QUOTES, 'UTF-8') . '</code>'
                . '<span class="enhancement-backup-item-actions">'
                . '<button type="button" class="enhancement-backup-inline-btn" data-enhancement-post-url="' . htmlspecialchars($restoreByNameUrl, ENT_QUOTES, 'UTF-8') . '" data-enhancement-confirm="' . htmlspecialchars('确定要恢复这份备份吗？当前设置将被覆盖。', ENT_QUOTES, 'UTF-8') . '">' . _t('恢复此份') . '</button>'
                . '<button type="button" class="enhancement-backup-inline-btn danger" data-enhancement-post-url="' . htmlspecialchars($deleteByNameUrl, ENT_QUOTES, 'UTF-8') . '" data-enhancement-confirm="' . htmlspecialchars('确定要删除这份备份吗？', ENT_QUOTES, 'UTF-8') . '">' . _t('删除') . '</button>'
                . '</span>'
                . '</li>';
        }

        echo '</ol>'
            . '</div>'
            . '</div>';
    }

    public static function renderUpdateActions($currentVersion, $checkUrl, $upgradeUrl, array $updateState = array())
    {
        $currentVersion = trim((string)$currentVersion);
        if ($currentVersion === '') {
            $currentVersion = _t('未知');
        }

        $remoteVersion = isset($updateState['remote_version']) ? trim((string)$updateState['remote_version']) : '';
        $checkedAt = isset($updateState['checked_at']) ? intval($updateState['checked_at']) : 0;
        $checkError = isset($updateState['error']) ? trim((string)$updateState['error']) : '';
        $hasUpdate = $remoteVersion !== ''
            && $currentVersion !== _t('未知')
            && !empty($updateState['has_update'])
            && version_compare(preg_replace('/^[vV]\s*/', '', $remoteVersion), preg_replace('/^[vV]\s*/', '', $currentVersion), '>');
        if ($checkError !== '') {
            $updateHint = '<p class="enhancement-action-note" style="margin:8px 0 0;color:#b42318;">' . _t('上次检查失败：%s', htmlspecialchars($checkError, ENT_QUOTES, 'UTF-8')) . '</p>';
        } elseif ($checkedAt > 0 && $remoteVersion !== '') {
            $resultText = $hasUpdate
                ? _t('检测结果：发现新版本，可在线升级。')
                : _t('检测结果：当前已是最新版本。');
            $resultColor = $hasUpdate ? '#1a7f37' : '#64748b';
            $updateHint = '<p class="enhancement-action-note" style="margin:8px 0 0;">' . _t('远程版本：%s', '<strong>' . htmlspecialchars($remoteVersion, ENT_QUOTES, 'UTF-8') . '</strong>') . '</p>'
                . '<p class="enhancement-action-note" style="margin:6px 0 0;color:' . $resultColor . ';">' . $resultText . '</p>';
        } else {
            $updateHint = '<p class="enhancement-action-note" style="margin:8px 0 0;">' . _t('点击“检查更新”后，会在这里显示远程版本和检测结果。') . '</p>';
        }
        $upgradeButton = '<button type="button" class="btn enhancement-action-btn primary enhancement-update-upgrade' . ($hasUpdate ? '' : ' is-hidden') . '" data-enhancement-post-url="' . htmlspecialchars($upgradeUrl, ENT_QUOTES, 'UTF-8') . '" data-enhancement-confirm="' . htmlspecialchars('确定要从远程仓库下载并覆盖当前 Enhancement 插件目录吗？建议先备份插件文件。', ENT_QUOTES, 'UTF-8') . '">' . _t('在线升级') . '</button>';

        echo '<div class="typecho-option">'
            . '<h3 class="enhancement-title">版本更新</h3>'
            . '<div class="enhancement-update-box">'
            . '<p style="margin:0;">' . _t('当前版本：%s', '<strong>' . htmlspecialchars($currentVersion, ENT_QUOTES, 'UTF-8') . '</strong>') . '</p>'
            . '<p class="enhancement-action-note" style="margin:8px 0 0;">' . _t('远程仓库：%s', '<code>github.com/jkjoy/Enhancement</code>') . '</p>'
            . '<div class="enhancement-update-status">' . $updateHint . '</div>'
            . '<div class="enhancement-backup-actions">'
            . '<a class="btn enhancement-action-btn enhancement-update-check" href="' . htmlspecialchars($checkUrl, ENT_QUOTES, 'UTF-8') . '">' . _t('检查更新') . '</a>'
            . $upgradeButton
            . '</div>'
            . '</div>'
            . '</div>';
    }
}
