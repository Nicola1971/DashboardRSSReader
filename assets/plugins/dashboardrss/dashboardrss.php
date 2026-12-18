<?php
/**
 * DashboardRSS - widget RSS per la dashboard di Evolution CMS
 * Compatibile PHP 7.4 - 8.4, Evo 1.4.x e 3.x
 */
if (!defined('MODX_BASE_PATH')) { die('What are you doing? Get out of here!'); }

global $modx, $_lang;
$e = &$modx->Event;

// ---------------------------------------------------------------
// Configurazione (default per proprietà mancanti nella config salvata)
// ---------------------------------------------------------------
$FeedUrl        = trim((string)($FeedUrl ?? ''));
$itemsNumber    = max(1, (int)($rssitemsnumber ?? 5));
$wdgVisibility  = (string)($wdgVisibility ?? 'All');
$ThisRole       = (string)($ThisRole ?? '');
$ThisUser       = (string)($ThisUser ?? '');
$wdgTitle       = (string)($wdgTitle ?? 'RSS');
$wdgicon        = (string)($wdgicon ?? 'fa-rss');
$wdgposition    = (string)($wdgposition ?? '20');
$wdgsizex       = (string)($wdgsizex ?? '6');
$HeadBG         = trim((string)($HeadBG ?? ''));
$HeadColor      = trim((string)($HeadColor ?? ''));
$BodyBG         = trim((string)($BodyBG ?? ''));
$BodyColor      = trim((string)($BodyColor ?? ''));
$BodyHeight     = (int)($BodyHeight ?? 200);
$EvoEvent       = (string)($EvoEvent ?? 'OnManagerWelcomeHome');

if (!in_array($wdgsizex, array('1','2','3','4','5','6','7','8','9','10','11','12'), true)) {
    $wdgsizex = '6';
}
if ($BodyHeight <= 0) {
    $BodyHeight = 200;
}

// Lavora solo sugli eventi del widget
if (!in_array($e->name, array($EvoEvent, 'OnManagerWelcomePrerender'), true)) {
    return;
}

// ---------------------------------------------------------------
// Visibilità
// ---------------------------------------------------------------
$role = (string)($_SESSION['mgrRole'] ?? '0');
$user = (string)($_SESSION['mgrShortname'] ?? '');

if (
    ($wdgVisibility === 'AdminOnly'     && $role !== '1') ||
    ($wdgVisibility === 'AdminExcluded' && $role === '1') ||
    ($wdgVisibility === 'ThisRoleOnly'  && $role !== $ThisRole) ||
    ($wdgVisibility === 'ThisUserOnly'  && $user !== $ThisUser)
) {
    return;
}

// ---------------------------------------------------------------
// ID del plugin (per id univoco del widget e pulsante configurazione)
// ---------------------------------------------------------------
$pluginName = $modx->db->escape((string)($modx->event->activePlugin ?? ''));
$pluginid   = (int)$modx->db->getValue($modx->db->select(
    'id',
    $modx->getFullTableName('site_plugins'),
    "name='{$pluginName}' AND disabled=0"
));
$widgetId = 'DashboardRSS' . $pluginid;

// ---------------------------------------------------------------
// CSS
// ---------------------------------------------------------------
if ($e->name === 'OnManagerWelcomePrerender') {
    $e->output('
    <style>
    #' . $widgetId . ' .card-body {padding-top:0;}
    #' . $widgetId . ' .card-block ul, #' . $widgetId . ' .card-body ul {padding:0; margin:0; list-style:none;}
    #' . $widgetId . ' .card-block ul li, #' . $widgetId . ' .card-body ul li {
        padding: 0.75rem 0.2rem;
        border-bottom: 1px solid #ebebeb;
    }
    </style>
    ');
    return;
}

// ---------------------------------------------------------------
// Widget (evento $EvoEvent)
// ---------------------------------------------------------------
$charset = $modx->getConfig('modx_charset') ?: 'UTF-8';
$esc = function ($s) use ($charset) {
    return htmlspecialchars((string)$s, ENT_QUOTES, $charset);
};

$button_pl_config = '';
if ($pluginid > 0 && $modx->hasPermission('edit_plugin')) {
    $cfgLabel = addslashes($esc($_lang['settings_config'] ?? 'Configuration'));
    $button_pl_config = '<a data-toggle="tooltip" href="javascript:;" title="' . $esc($_lang['settings_config'] ?? 'Configuration') . '" class="text-muted pull-right float-right" onclick="parent.modx.popup({url:\'' . MODX_MANAGER_URL . '?a=102&id=' . $pluginid . '&tab=1\',title1:\'' . $cfgLabel . '\',icon:\'fa-cog\',iframe:\'iframe\',selector2:\'#tabConfig\',position:\'center center\',width:\'80%\',height:\'80%\',hide:0,hover:0,overlay:1,overlayclose:1})"><i class="fa fa-cog" style="color:' . $esc($HeadColor) . ';"></i></a>';
}
$modx->setPlaceholder('button_pl_config', $button_pl_config);

// --- Feed ---
$rssoutput = '';
if ($FeedUrl === '') {
    $rssoutput = '<p class="p-2">No feed URL configured.</p>';
} else {
    if (!class_exists('SimplePie\SimplePie')) {
        $autoload = MODX_MANAGER_PATH . 'media/rss/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
    }

    if (!class_exists('SimplePie\SimplePie')) {
        $rssoutput = '<p class="p-2">SimplePie library not found.</p>';
    } else {
        $feedCache = MODX_BASE_PATH . 'assets/cache/rss';
        if (!is_dir($feedCache)) {
            $perms = octdec((string)($modx->getConfig('new_folder_permissions') ?: '0755'));
            @mkdir($feedCache, $perms ?: 0755, true);
        }

        $feed = new SimplePie\SimplePie();
        if (is_dir($feedCache) && is_writable($feedCache)) {
            $feed->set_cache_location($feedCache);
        } else {
            $feed->enable_cache(false);
        }
        $feed->set_feed_url($FeedUrl);
        $feed->init();
        $items = $feed->get_items(0, $itemsNumber);

        if (empty($items)) {
            $rssoutput = '<p class="p-2">Failed to retrieve ' . $esc($FeedUrl) . '</p>';
        } else {
            $rssoutput .= '<ul>';
            foreach ($items as $item) {
                $href  = (string)$item->get_link();
                $title = html_entity_decode((string)$item->get_title(), ENT_QUOTES, $charset);
                $ts    = $item->get_date('U');
                $pubdate = $ts ? $modx->toDateFormat((int)$ts) : '';

                $description = trim(strip_tags((string)$item->get_content()));
                $description = html_entity_decode($description, ENT_QUOTES, $charset);
                $descriptionmore = '';
                if (mb_strlen($description) > 300) {
                    if (preg_match('/^\s*+(?:\S++\s*+){1,25}/u', $description, $matches)
                        && mb_strlen($description) !== mb_strlen($matches[0])) {
                        $description = rtrim($matches[0]);
                        $descriptionmore = '...<br />Read <a href="' . $esc($href) . '" target="_blank" rel="noopener">more</a>.';
                    }
                }

                $rssoutput .= '<li><a href="' . $esc($href) . '" target="_blank" rel="noopener">' . $esc($title) . '</a>'
                    . ($pubdate !== '' ? ' - <b>' . $esc($pubdate) . '</b>' : '')
                    . '<br />' . $esc($description) . ' ' . $descriptionmore . '</li>';
            }
            $rssoutput .= '</ul>';
        }
    }
}

// --- Registrazione widget (senza azzerare i widget di sistema) ---
$widgets = (isset($widgets) && is_array($widgets)) ? $widgets : array();
$widgets[$widgetId] = array(
    'menuindex' => $wdgposition,
    'id'        => $widgetId,
    'cols'      => 'col-md-' . $wdgsizex,
    'cardAttr'  => 'style="background-color:' . $esc($BodyBG) . '; color:' . $esc($BodyColor) . '; padding-bottom:0.5rem;"',
    'headAttr'  => 'style="background-color:' . $esc($HeadBG) . '; color:' . $esc($HeadColor) . ';"',
    'bodyAttr'  => 'style="background-color:' . $esc($BodyBG) . '; color:' . $esc($BodyColor) . '; max-height:' . $BodyHeight . 'px; overflow-y:auto; padding:0;"',
    'icon'      => $esc($wdgicon),
    'title'     => $esc($wdgTitle) . ' ' . $button_pl_config,
    'body'      => '<div class="card-body">' . $rssoutput . '</div>',
    'hide'      => '0',
);
$e->output(serialize($widgets));
