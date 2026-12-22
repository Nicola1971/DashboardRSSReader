<?php
/**
 * DashboardRSS - widget RSS per la dashboard di Evolution CMS
 * Compatibile PHP 7.4 - 8.4, Evo 1.4.x e 3.x (SimplePie, dg/rss-php o lettore interno)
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
// Lettori supportati, nell'ordine:
//  - SimplePie (Evo 1.4.x, Evo 3.0-3.3)
//  - dg/rss-php, classe \Feed (Evo 3.5+)
//  - lettore interno con SimpleXML (Evo 3.1.x CE e ogni installazione senza librerie RSS)
$feedCache = MODX_BASE_PATH . 'assets/cache/rss';
if (!is_dir($feedCache)) {
    $perms = octdec((string)($modx->getConfig('new_folder_permissions') ?: '0755'));
    @mkdir($feedCache, $perms ?: 0755, true);
}
$cacheOk = is_dir($feedCache) && is_writable($feedCache);
// Impedisce l'elenco dei file della cartella, come le altre cartelle di assets/cache
if ($cacheOk && !is_file($feedCache . '/index.html')) {
    @file_put_contents($feedCache . '/index.html', "<h2>Unauthorized access</h2>\nYou're not allowed to access file folder");
}

$entries = null;   // array di ['href','title','ts','content'], null = nessuna libreria
$feedError = false;

if ($FeedUrl === '') {
    $rssoutput = '<p class="p-2">No feed URL configured.</p>';
} else {
    if (!class_exists('SimplePie\SimplePie') && !class_exists('Feed')) {
        $autoload = MODX_MANAGER_PATH . 'media/rss/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
    }

    if (class_exists('SimplePie\SimplePie')) {
        $entries = array();
        $feed = new SimplePie\SimplePie();
        if ($cacheOk) {
            $feed->set_cache_location($feedCache);
        } else {
            $feed->enable_cache(false);
        }
        $feed->set_feed_url($FeedUrl);
        $feed->init();
        foreach ((array)$feed->get_items(0, $itemsNumber) as $item) {
            $entries[] = array(
                'href'    => (string)$item->get_link(),
                'title'   => (string)$item->get_title(),
                'ts'      => (int)$item->get_date('U'),
                'content' => (string)$item->get_content(),
            );
        }
    } elseif (class_exists('Feed')) {
        $entries = array();
        try {
            if (!filter_var($FeedUrl, FILTER_VALIDATE_URL)
                || !in_array(strtolower((string)parse_url($FeedUrl, PHP_URL_SCHEME)), array('http', 'https'), true)) {
                throw new \InvalidArgumentException('Invalid feed URL.');
            }
            if ($cacheOk) {
                \Feed::$cacheDir = $feedCache;
                \Feed::$cacheExpire = 3600;
            }
            $feed = \Feed::load($FeedUrl);
            $list = count($feed->item) ? $feed->item : $feed->entry;
            foreach ($list as $item) {
                if (count($entries) >= $itemsNumber) {
                    break;
                }
                $link = (string)$item->url;
                // Atom: preferisce il link "alternate" al link "self"
                if (isset($item->link)) {
                    foreach ($item->link as $itemLink) {
                        if (isset($itemLink['href'])
                            && (!isset($itemLink['rel']) || (string)$itemLink['rel'] === 'alternate')) {
                            $link = (string)$itemLink['href'];
                            break;
                        }
                    }
                }
                $content = '';
                foreach (array('content:encoded', 'content', 'description', 'summary') as $tag) {
                    if (isset($item->{$tag}) && trim((string)$item->{$tag}) !== '') {
                        $content = (string)$item->{$tag};
                        break;
                    }
                }
                $entries[] = array(
                    'href'    => $link,
                    'title'   => (string)$item->title,
                    'ts'      => (int)$item->timestamp,
                    'content' => $content,
                );
            }
        } catch (\Throwable $ex) {
            $feedError = true;
        } finally {
            error_clear_last();
        }
    } else {
        // --- Lettore interno (nessuna libreria RSS disponibile) ---
        $entries = array();
        try {
            if (!filter_var($FeedUrl, FILTER_VALIDATE_URL)
                || !in_array(strtolower((string)parse_url($FeedUrl, PHP_URL_SCHEME)), array('http', 'https'), true)) {
                throw new \InvalidArgumentException('Invalid feed URL.');
            }
            $maxBytes  = 5 * 1024 * 1024;
            $cacheFile = $feedCache . '/dashboardrss_' . md5($FeedUrl) . '.xml';
            $xmlString = '';
            $fromCache = false;

            if ($cacheOk && is_file($cacheFile) && (time() - filemtime($cacheFile)) < 3600) {
                $xmlString = (string)file_get_contents($cacheFile);
                $fromCache = true;
            }

            if ($xmlString === '') {
                $ua = 'Mozilla/5.0 (compatible; DashboardRSSReader; Evolution CMS)';
                if (class_exists('GuzzleHttp\Client')) {
                    $client = new \GuzzleHttp\Client(array(
                        'timeout' => 10, 'connect_timeout' => 5,
                        'headers' => array('User-Agent' => $ua, 'Accept' => 'application/rss+xml, application/atom+xml, application/xml, text/xml, */*'),
                        'http_errors' => false,
                    ));
                    $res = $client->request('GET', $FeedUrl);
                    if ($res->getStatusCode() === 200) {
                        $xmlString = (string)$res->getBody()->read($maxBytes);
                    }
                } elseif (function_exists('curl_init')) {
                    $ch = curl_init($FeedUrl);
                    curl_setopt_array($ch, array(
                        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
                        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                        CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_USERAGENT => $ua,
                    ));
                    $body = curl_exec($ch);
                    if ($body !== false && (int)curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200) {
                        $xmlString = substr((string)$body, 0, $maxBytes);
                    }
                    curl_close($ch);
                } elseif (ini_get('allow_url_fopen')) {
                    $ctx = stream_context_create(array('http' => array('timeout' => 10, 'user_agent' => $ua)));
                    $body = @file_get_contents($FeedUrl, false, $ctx, 0, $maxBytes);
                    $xmlString = ($body === false) ? '' : $body;
                }
                // Download fallito: usa la copia scaduta, se c'è
                if ($xmlString === '' && $cacheOk && is_file($cacheFile)) {
                    $xmlString = (string)file_get_contents($cacheFile);
                    $fromCache = true;
                }
            }

            if (trim($xmlString) === '') {
                throw new \RuntimeException('Empty feed.');
            }

            $prevLibxml = libxml_use_internal_errors(true);
            $xml = simplexml_load_string($xmlString, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($prevLibxml);
            if ($xml === false) {
                throw new \RuntimeException('Invalid XML.');
            }

            $nsContent = 'http://purl.org/rss/1.0/modules/content/';
            $nsDc      = 'http://purl.org/dc/elements/1.1/';
            $root      = strtolower($xml->getName());

            if ($root === 'feed') {
                // Atom
                foreach ($xml->entry as $item) {
                    if (count($entries) >= $itemsNumber) { break; }
                    $link = '';
                    foreach ($item->link as $l) {
                        $a = $l->attributes();
                        if (isset($a['href']) && (!isset($a['rel']) || (string)$a['rel'] === 'alternate')) {
                            $link = (string)$a['href'];
                            break;
                        }
                    }
                    $date = (string)($item->published ?: $item->updated);
                    $content = trim((string)$item->content) !== '' ? (string)$item->content : (string)$item->summary;
                    $entries[] = array(
                        'href' => $link, 'title' => (string)$item->title,
                        'ts' => $date !== '' ? (int)strtotime($date) : 0, 'content' => $content,
                    );
                }
            } else {
                // RSS 2.0 (rss > channel > item) o RSS 1.0 / RDF (rdf:RDF > item)
                if ($root === 'rss') {
                    $items = $xml->channel->item;
                } else {
                    $items = $xml->children('http://purl.org/rss/1.0/')->item;
                }
                foreach ($items as $item) {
                    if (count($entries) >= $itemsNumber) { break; }
                    $encoded = (string)$item->children($nsContent)->encoded;
                    $date    = (string)$item->pubDate;
                    if ($date === '') {
                        $date = (string)$item->children($nsDc)->date;
                    }
                    $entries[] = array(
                        'href'    => trim((string)$item->link),
                        'title'   => (string)$item->title,
                        'ts'      => $date !== '' ? (int)strtotime($date) : 0,
                        'content' => trim($encoded) !== '' ? $encoded : (string)$item->description,
                    );
                }
            }

            if (!empty($entries) && !$fromCache && $cacheOk) {
                @file_put_contents($cacheFile, $xmlString, LOCK_EX);
            }
        } catch (\Throwable $ex) {
            $feedError = true;
            $entries = array();
        }
    }

    if ($entries === null) {
        $rssoutput = '<p class="p-2">No RSS reader available.</p>';
    } elseif ($feedError || empty($entries)) {
        $rssoutput = '<p class="p-2">Failed to retrieve ' . $esc($FeedUrl) . '</p>';
    } else {
        $rssoutput = '<ul>';
        foreach ($entries as $en) {
            $href = $en['href'];
            if (!in_array(strtolower((string)parse_url($href, PHP_URL_SCHEME)), array('http', 'https'), true)) {
                $href = '#';
            }
            $title = html_entity_decode(strip_tags($en['title']), ENT_QUOTES, $charset);
            $pubdate = $en['ts'] > 0 ? $modx->toDateFormat($en['ts']) : '';

            $description = trim(strip_tags($en['content']));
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
