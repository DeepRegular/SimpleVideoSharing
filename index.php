<?php
declare(strict_types=1);

/*
 * フォルダに置いた動画を一覧・再生するだけの、データベース不要の動画サイト。
 * 設定は config.php に書く（見本は config.sample.php）。
 */

chdir(__DIR__);

header('X-Content-Type-Options: nosniff');
header(
    "Content-Security-Policy: "
    . "default-src 'self'; "
    . "img-src 'self' data:; "
    . "media-src 'self'; "
    . "script-src 'self'; "
    . "style-src 'self' 'unsafe-inline'; "
    . "font-src 'self'; "
    . "object-src 'none'; "
    . "base-uri 'self'; "
    . "frame-ancestors 'none';"
);

const ALLOWED_VIDEO_EXTENSIONS = [
    'mp4',
    'webm',
    'mkv',
];

$config = (is_file('config.php') ? require 'config.php' : []) + [
    'site_title'    => '動画ライブラリ',
    'video_dir'     => 'Videos',
    'default_thumb' => null,
];

$movie = trim(preg_replace('#^\./#', '', $config['video_dir']), '/');
$SiteTitle = $config['site_title'];
$DefaultThumb = $config['default_thumb'];
$font = __DIR__ . '/GenShinGothic-Medium.ttf';

$TemplateFile = [
    'index'       => 'index_template.html',
    'menu'        => 'menu_template.html',
    'breadcrumbs' => 'breadcrumbs_template.html',
    'subnav'      => 'subnav_template.html',
    'contents'    => 'contents_template.html',
    'episode'     => 'episode_template.html',
];

$params = [
    'Category'     => getQuery('category'),
    'Series'       => getQuery('series'),
    'Episode'      => getQuery('episode'),
    'File'         => getQuery('file'),
    'Extension'    => '',
    'ThumbnailURL' => '',
    'MimeType'     => '',
];

$route = detectRoute($params);

switch ($route) {

    case 'top':
        renderTopPage($params);
        break;

    case 'series':
        renderSeriesPage($params);
        break;

    case 'episodes':
        renderEpisodeListPage($params);
        break;

    case 'watch_series':
        renderWatchSeriesPage($params);
        break;

    case 'watch_flat':
        renderWatchFlatPage($params);
        break;

    default:
        redirectHome();
}

/* ========================= */

function detectRoute(array $p): string
{
    $hasCategory = isset($p['Category']);
    $hasSeries   = isset($p['Series']);
    $hasEpisode  = isset($p['Episode']);
    $hasFile     = isset($p['File']);

    if (!$hasCategory && !$hasSeries && !$hasEpisode && !$hasFile) {
        return 'top';
    }

    if ($hasCategory && !$hasSeries && !$hasFile) {
        return 'series';
    }

    if ($hasCategory && $hasSeries && !$hasEpisode && !$hasFile) {
        return 'episodes';
    }

    if ($hasCategory && $hasFile) {
        return 'watch_flat';
    }

    if ($hasCategory && $hasSeries && $hasEpisode) {
        return 'watch_series';
    }

    return 'top';
}

/* ========================= */

function renderTopPage(array $params): void
{
    global $movie, $SiteTitle, $TemplateFile;

    [$categories, $thumbs] = categoryPickup("./{$movie}");

    $params['menu'] = menuOutput($params, $categories);
    $params['Breadcrumbs'] = '';
    $params['ContentsList'] = contentsOutput($params, $categories, $thumbs);
    $params['PageTitle'] = h($SiteTitle);

    echo renderTemplate(templatePath($TemplateFile['index']), $params);
}

function renderSeriesPage(array $params): void
{
    global $movie, $SiteTitle, $TemplateFile;

    $params['Category'] = requireName("./{$movie}", $params['Category']);

    [$categories] = categoryPickup("./{$movie}");
    [$series, $thumbs] = seriesPickup("./{$movie}", $params['Category']);

    $params['menu'] = menuOutput($params, $categories);
    $params['Breadcrumbs'] = breadcrumbsOutput($params);
    $params['ContentsList'] = contentsOutput($params, $series, $thumbs);

    $params['PageTitle'] =
    h($params['Category']) . ' | ' . h($SiteTitle);

    echo renderTemplate(templatePath($TemplateFile['index']), $params);
}

function renderEpisodeListPage(array $params): void
{
    global $movie, $SiteTitle, $TemplateFile;

    $params['Category'] = requireName("./{$movie}", $params['Category']);
    $params['Series'] = requireName(
        "./{$movie}/{$params['Category']}",
        $params['Series']
    );

    [$categories] = categoryPickup("./{$movie}");

    [$episodes, $files, $thumbs] =
    episodePickup(
        "./{$movie}",
        $params['Category'],
        $params['Series']
    );

    $params['menu'] = menuOutput($params, $categories);
    $params['Breadcrumbs'] = breadcrumbsOutput($params);
    $params['ContentsList'] = contentsOutput($params, $episodes, $thumbs);

    $params['PageTitle'] =
    h($params['Category']) . ' | ' .
    h($params['Series']) . ' | ' .
    h($SiteTitle);

    echo renderTemplate(templatePath($TemplateFile['index']), $params);
}

function renderWatchSeriesPage(array $params): void
{
    global $movie, $SiteTitle, $TemplateFile;

    $params['Category'] = requireName("./{$movie}", $params['Category']);
    $params['Series'] = requireName(
        "./{$movie}/{$params['Category']}",
        $params['Series']
    );

    [$categories] = categoryPickup("./{$movie}");

    [$episodes, $files, $thumbs] =
    episodePickup(
        "./{$movie}",
        $params['Category'],
        $params['Series']
    );

    $index = findName($params['Episode'], $episodes);

    if ($index === false) {
        redirectHome();
    }

    $params['Episode'] = $episodes[$index];

    // 拡張子の大文字小文字を変えると実ファイルに届かないので、実際の名前を使う
    $file =
    "{$movie}/{$params['Category']}/{$params['Series']}/{$files[$index]}";

    $params['Extension'] = strtolower(
        pathinfo($files[$index], PATHINFO_EXTENSION)
    );
    $params['MimeType'] = videoMime($params['Extension']);
    $params['ThumbnailURL'] = ha($thumbs[$index]);
    $params['MovieURL'] = ha('./' . encodePath($file));

    $params['menu'] = menuOutput($params, $categories);
    $params['Breadcrumbs'] = breadcrumbsOutput($params);
    $params['SubNav'] = subnavOutput($params, $episodes);

    $params['PageTitle'] =
    h($params['Series']) . ' | ' .
    h($params['Episode']) . ' | ' .
    h($SiteTitle);

    echo renderTemplate(
        templatePath($TemplateFile['episode']),
        $params
    );
}

function renderWatchFlatPage(array $params): void
{
    global $movie, $SiteTitle, $TemplateFile;

    $params['Series'] = null;
    $params['Category'] = requireName("./{$movie}", $params['Category']);

    [$categories] = categoryPickup("./{$movie}");

    $dir = "{$movie}/{$params['Category']}";

    $params['File'] = requireName("./{$dir}", $params['File']);

    $filePath = "{$dir}/{$params['File']}";

    if (!is_file("./{$filePath}")) {
        redirectHome();
    }

    $params['Episode'] =
    pathinfo($filePath, PATHINFO_FILENAME);

    $params['Extension'] = strtolower(
        pathinfo($filePath, PATHINFO_EXTENSION)
    );

    if (!isAllowedVideo($params['Extension'])) {
        redirectHome();
    }

    $params['MimeType'] = videoMime($params['Extension']);
    $params['MovieURL'] = ha('./' . encodePath($filePath));

    $params['ThumbnailURL'] = ha(findThumb("./{$dir}", $params['File']));

    $params['menu'] = menuOutput($params, $categories);
    $params['Breadcrumbs'] = breadcrumbsOutput($params);
    $params['SubNav'] = subnavFlatOutput($params);

    $params['PageTitle'] =
    h($params['Category']) . ' | ' .
    h($params['Episode']) . ' | ' .
    h($SiteTitle);

    echo renderTemplate(
        templatePath($TemplateFile['episode']),
        $params
    );
}

/* ========================= */
/* DATA */
/* ========================= */

function categoryPickup(string $dir): array
{
    $items = listVisible($dir);

    $list = [];
    $thumbs = [];

    foreach ($items as $item) {

        if (!is_dir("{$dir}/{$item}")) {
            continue;
        }

        $list[] = $item;
        $thumbs[] = findThumb($dir, $item);
    }

    return [$list, $thumbs];
}

function seriesPickup(string $dir, string $category): array
{
    $path = "{$dir}/{$category}";
    $items = listVisible($path);

    $list = [];
    $thumbs = [];

    foreach ($items as $item) {

        if (str_ends_with($item, '.jpg')) {
            continue;
        }

        $itemPath = "{$path}/{$item}";

        if (is_dir($itemPath)) {

            $list[] = $item;
            $thumbs[] = thumbUrl("{$itemPath}/{$item}.jpg", $item);

        } else {

            $ext = pathinfo($item, PATHINFO_EXTENSION);

            if (!isAllowedVideo($ext)) {
                continue;
            }

            $list[] = $item;
            $thumbs[] = findThumb($path, $item);
        }
    }

    return [$list, $thumbs];
}

function episodePickup(string $dir, string $category, string $series): array
{
    $path = "{$dir}/{$category}/{$series}";
    $items = listVisible($path);

    $episodes = [];
    $files = [];
    $thumbs = [];

    foreach ($items as $item) {

        if (str_ends_with($item, '.jpg')) {
            continue;
        }

        $ext = pathinfo($item, PATHINFO_EXTENSION);

        if (!isAllowedVideo($ext) || !is_file("{$path}/{$item}")) {
            continue;
        }

        // 拡張子だけが違う動画は、2 本目以降をファイル名そのもので区別する
        $name = pathinfo($item, PATHINFO_FILENAME);

        $episodes[] = in_array($name, $episodes, true) ? $item : $name;
        $files[] = $item;
        $thumbs[] = findThumb($path, $item);
    }

    return [$episodes, $files, $thumbs];
}

/* ========================= */
/* SUBNAV */
/* ========================= */

function subnavOutput(array $params, array $episodes): string
{
    global $TemplateFile;

    $cur = array_search($params['Episode'], $episodes, true);

    if ($cur === false) {
        return '';
    }

    $targets = [
        ['label' => $episodes[$cur - 1] ?? null, 'type' => 'prev'],
        ['label' => $params['Series'], 'type' => 'center'],
        ['label' => $episodes[$cur + 1] ?? null, 'type' => 'next'],
    ];

    $html = '';

    foreach ($targets as $t) {

        $d = $params;

        if ($t['type'] !== 'center' && $t['label'] === null) {

            $d['SubNav'] = h($params['Episode']);
            $d['SubNavURL'] = '#';
            $d['SubNavClass'] = 'subnav-link subnav-dummy';

        } else {

            $label = $t['type'] === 'center'
            ? $params['Series']
            : $t['label'];

            $d['SubNav'] = h($label);

            if ($t['type'] === 'center') {

                $d['SubNavURL'] =
                '?category=' . rawurlencode($params['Category']) .
                '&series=' . rawurlencode($params['Series']);

            } else {

                $d['SubNavURL'] =
                '?category=' . rawurlencode($params['Category']) .
                '&series=' . rawurlencode($params['Series']) .
                '&episode=' . rawurlencode($label);
            }

            $d['SubNavURL'] = ha($d['SubNavURL']);
            $d['SubNavClass'] = 'subnav-link';
        }

        $html .= renderTemplate(
            templatePath($TemplateFile['subnav']),
            $d
        );
    }

    return $html;
}

function subnavFlatOutput(array $params): string
{
    global $movie, $TemplateFile;

    $dir = "./{$movie}/{$params['Category']}";
    $items = listVisible($dir);

    $files = [];

    foreach ($items as $item) {

        $path = "{$dir}/{$item}";

        if (is_dir($path)) continue;
        if (str_ends_with($item, '.jpg')) continue;

        $ext = pathinfo($item, PATHINFO_EXTENSION);

        if (!isAllowedVideo($ext)) continue;

        $files[] = $item;
    }

    $cur = array_search($params['File'], $files, true);

    if ($cur === false) {
        return '';
    }

    $targets = [
        ['label' => $files[$cur - 1] ?? null, 'type' => 'prev'],
        ['label' => $params['Category'], 'type' => 'center'],
        ['label' => $files[$cur + 1] ?? null, 'type' => 'next'],
    ];

    $html = '';

    foreach ($targets as $t) {

        $d = $params;

        if ($t['type'] !== 'center' && $t['label'] === null) {

            $d['SubNav'] = h($params['Episode']);
            $d['SubNavURL'] = '#';
            $d['SubNavClass'] = 'subnav-link subnav-dummy';

        } else {

            $label = $t['type'] === 'center'
            ? $params['Category']
            : pathinfo($t['label'], PATHINFO_FILENAME);

            $d['SubNav'] = h($label);

            if ($t['type'] === 'center') {

                $d['SubNavURL'] =
                '?category=' . rawurlencode($params['Category']);

            } else {

                $d['SubNavURL'] =
                '?category=' . rawurlencode($params['Category']) .
                '&file=' . rawurlencode($t['label']);
            }

            $d['SubNavURL'] = ha($d['SubNavURL']);
            $d['SubNavClass'] = 'subnav-link';
        }

        $html .= renderTemplate(
            templatePath($TemplateFile['subnav']),
            $d
        );
    }

    return $html;
}

/* ========================= */
/* UI BUILDERS */
/* ========================= */

function contentsOutput(array $params, array $items, array $thumbs): string
{
    global $TemplateFile, $movie;

    if ($items === []) {
        return '<li class="content-empty">動画がありません。</li>';
    }

    $html = '';

    foreach ($items as $i => $item) {

        $data = $params;

        if (!isset($params['Category'])) {
            $title = $item;
        } elseif (!isset($params['Series'])) {

            $title = is_dir("./{$movie}/{$params['Category']}/{$item}")
            ? $item
            : pathinfo($item, PATHINFO_FILENAME);

        } else {
            $title = $item;
        }

        $data['ContentsList'] = h($title);
        $data['ThumbnailURL'] = ha($thumbs[$i] ?? '');

        $query = [];

        if (!isset($params['Category'])) {

            $query['category'] = $item;

        } elseif (!isset($params['Series'])) {

            $query['category'] = $params['Category'];

            $query[
                is_dir("./{$movie}/{$params['Category']}/{$item}")
                ? 'series'
                : 'file'
            ] = $item;

        } else {

            $query['category'] = $params['Category'];
            $query['series'] = $params['Series'];
            $query['episode'] = $item;
        }

        $data['ContentsURL'] = ha('?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));

        $html .= renderTemplate(
            templatePath($TemplateFile['contents']),
            $data
        );
    }

    return $html;
}

function menuOutput(array $params, array $items): string
{
    global $TemplateFile;

    $html = '';

    foreach ($items as $item) {

        $d = $params;
        $d['CategoryList'] = h($item);
        $d['CategoryURL'] = ha('?category=' . rawurlencode($item));

        $html .= renderTemplate(
            templatePath($TemplateFile['menu']),
            $d
        );
    }

    return $html;
}

function breadcrumbsOutput(array $params): string
{
    global $TemplateFile;

    $html = '';
    $q = [];

    foreach (['Category', 'Series', 'Episode'] as $k) {

        if (!isset($params[$k])) continue;

        // カテゴリー直下の動画は episode ではなく file で開く
        if ($k === 'Episode' && isset($params['File'])) {
            $q['file'] = $params['File'];
        } else {
            $q[strtolower($k)] = $params[$k];
        }

        $d = $params;
        $d['Breadcrumbs'] = h($params[$k]);
        $d['BreadcrumbsURL'] = ha('?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986));

        $html .= renderTemplate(
            templatePath($TemplateFile['breadcrumbs']),
            $d
        );
    }

    return $html;
}

/* ========================= */
/* HELPERS */
/* ========================= */

function renderTemplate(string $file, array $vars): string
{
    static $cache = [];

    if (!isset($cache[$file])) {
        $cache[$file] = file_get_contents($file);
    }

    // 一度に置き換え、差し込んだ値に含まれる {{...}} は触らない
    return preg_replace_callback(
        '/{{(\w+)}}/',
        static fn(array $m): string => (string)($vars[$m[1]] ?? ''),
        $cache[$file]
    );
}

function templatePath(string $file): string
{
    return './template/' . $file;
}

function listVisible(string $dir): array
{
    if (!is_dir($dir)) return [];

    $items = array_filter(scandir($dir) ?: [], static function ($item): bool {

        if ($item === '.' || $item === '..') return false;
        if (str_starts_with($item, '.')) return false;

        if (preg_match('/\.(bak|txt|docx?|ini|log)$/i', $item)) {
            return false;
        }

        return true;
    });

    natcasesort($items);
    return array_values($items);
}

function normalizeName(string $v): string
{
    $v = trim($v);

    if (class_exists('Normalizer')) {
        $n = Normalizer::normalize($v, Normalizer::FORM_C);
        $v = $n === false ? $v : $n;
    }
    return $v;
}

function getQuery(string $k): ?string
{
    $v = $_GET[$k] ?? null;

    // 配列や不正な UTF-8 は受け付けない
    if (!is_string($v) || !preg_match('//u', $v)) {
        return null;
    }

    if (preg_match('/[\x00-\x1F\x7F\/\\\\]/', $v)) {
        return null;
    }

    return trim($v) === '' ? null : $v;
}

/* 一覧の中から名前を探す。NFD（macOS 由来）などの表記の違いは吸収する */
function findName(string $name, array $names): int|false
{
    $index = array_search($name, $names, true);

    if ($index !== false) {
        return $index;
    }

    return array_search(
        normalizeName($name),
        array_map('normalizeName', $names),
        true
    );
}

/* 実在する名前を返す。無ければトップへ戻す */
function requireName(string $dir, string $name): string
{
    $items = listVisible($dir);
    $index = findName($name, $items);

    if ($index === false) {
        redirectHome();
    }

    return $items[$index];
}

function h(string $v): string
{
    return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ha(string $v): string
{
    return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

function redirectHome(): never
{
    header('Location: ./');
    exit;
}

function encodePath(string $p): string
{
    return implode('/', array_map('rawurlencode', explode('/', $p)));
}

function isAllowedVideo(string $ext): bool
{
    return in_array(strtolower($ext), ALLOWED_VIDEO_EXTENSIONS, true);
}

function videoMime(string $ext): string
{
    return match (strtolower($ext)) {
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'mkv' => 'video/x-matroska',
        default => 'application/octet-stream'
    };
}

function findThumb(string $dir, string $item): string
{
    $base = is_dir("{$dir}/{$item}")
    ? $item
    : pathinfo($item, PATHINFO_FILENAME);

    return thumbUrl("{$dir}/{$base}.jpg", $base);
}

function thumbUrl(string $thumb, string $text): string
{
    global $DefaultThumb;

    return is_file($thumb)
    ? encodePath(preg_replace('#^\./#', '', $thumb))
    : ($DefaultThumb ?? thumbnailGenerate($text));
}

function thumbnailGenerate(string $text): string
{
    global $font;

    // GD（FreeType 付き）が無い環境では SVG で代用する
    if (!function_exists('imagettftext') || !is_file($font)) {
        return thumbnailSvg($text);
    }

    $im = imagecreate(640, 360);
    imagecolorallocate($im, 255, 255, 255);
    $fg = imagecolorallocate($im, 90, 90, 90);

    // 濁点が分かれた名前（NFD）は、そのまま描くと濁点が離れる
    [$size, $lines] = fitThumbText(normalizeName($text));

    $lineHeight = $size * 1.8;
    $center = 180 - $lineHeight * (count($lines) - 1) / 2;

    foreach ($lines as $i => $line) {

        $b = imagettfbbox($size, 0, $font, $line);

        $x = (640 - ($b[2] + $b[0])) / 2;
        $y = $center + $lineHeight * $i - ($b[7] + $b[1]) / 2;

        imagettftext($im, $size, 0, (int)$x, (int)$y, $fg, $font, $line);
    }

    ob_start();
    imagepng($im);
    $data = ob_get_clean();

    return 'data:image/png;base64,' . base64_encode($data);
}

function thumbnailSvg(string $text): string
{
    $text = normalizeName($text);

    if (preg_match('/^(.{14}).{2,}$/us', $text, $m)) {
        $text = $m[1] . '…';
    }

    $svg =
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 360">'
    . '<rect width="640" height="360" fill="#fff"/>'
    . '<text x="320" y="180" fill="#5a5a5a" font-size="40"'
    . ' font-family="sans-serif" text-anchor="middle"'
    . ' dominant-baseline="central">'
    . htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_XML1, 'UTF-8')
    . '</text></svg>';

    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

/* 長い名前は字を小さくして折り返す。それでも入らなければ末尾を … にする */
function fitThumbText(string $text): array
{
    foreach ([42 => 1, 34 => 3, 26 => 5] as $size => $max) {

        $lines = wrapThumbText($text, $size);

        if (count($lines) <= $max) {
            return [$size, $lines];
        }
    }

    $lines = array_slice($lines, 0, $max);
    $lines[$max - 1] = preg_replace('/.$/u', '…', $lines[$max - 1]);

    return [$size, $lines];
}

function wrapThumbText(string $text, int $size): array
{
    global $font;

    $lines = [];
    $line = '';

    foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $c) {

        $b = imagettfbbox($size, 0, $font, $line . $c);

        if ($line !== '' && $b[2] - $b[0] > 580) {
            $lines[] = $line;
            $line = $c;
        } else {
            $line .= $c;
        }
    }

    $lines[] = $line;

    return $lines;
}
