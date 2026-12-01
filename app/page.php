<?php
$projectRoot = realpath(dirname(__DIR__));
$documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
$basePath = '';
if ($projectRoot !== false && $documentRoot !== false) {
    $documentRootPrefix = rtrim($documentRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (strncasecmp($projectRoot, $documentRootPrefix, strlen($documentRootPrefix)) === 0) {
        $relativePath = substr($projectRoot, strlen($documentRootPrefix));
        if ($relativePath !== '') {
            $segments = explode(DIRECTORY_SEPARATOR, $relativePath);
            $basePath = '/' . implode('/', array_map('rawurlencode', $segments));
        }
    }
}

$requestedPage = dirname($_SERVER['SCRIPT_FILENAME'] ?? '');
$htmlFile = $requestedPage . DIRECTORY_SEPARATOR . 'index.html';

if (is_file($htmlFile) && filesize($htmlFile) > 0) {
    $html = file_get_contents($htmlFile);
    if ($html === false) {
        http_response_code(500);
        exit('Halaman tidak dapat dibaca.');
    }
} else {
    $html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>FleetPass Enterprise</title></head><body><main class="page-fallback"><h1>FleetPass Enterprise</h1><p>Konten halaman belum tersedia.</p></main></body></html>';
}

$preservedBodyScripts = [];
$html = preg_replace_callback(
    '/(<body\b[^>]*>)(.*?)(<\/body>)/is',
    static function (array $match) use (&$preservedBodyScripts): string {
        $bodyContent = preg_replace_callback(
            '/<script\b[^>]*>.*?<\/script\s*>/is',
            static function (array $scriptMatch) use (&$preservedBodyScripts): string {
                $placeholder = '<!--FLEETPASS_BODY_SCRIPT_' . count($preservedBodyScripts) . '-->';
                $preservedBodyScripts[$placeholder] = $scriptMatch[0];
                return $placeholder;
            },
            $match[2]
        );
        return $match[1] . ($bodyContent === null ? $match[2] : $bodyContent) . $match[3];
    },
    $html,
    1
);
if ($html === null) {
    http_response_code(500);
    exit('Kerangka script halaman gagal diproses.');
}

$html = preg_replace_callback(
    '/\b(href|src|action)="\/(?!\/)([^"]*)"/i',
    static function (array $match) use ($basePath): string {
        return $match[1] . '="' . $basePath . '/' . $match[2] . '"';
    },
    $html
);
$html = str_replace(
    'onsubmit="event.preventDefault(); alert(\'Pendaftaran berhasil diajukan! Silakan periksa email Anda untuk aktivasi akun.\');"',
    '',
    $html
);

$requestedPagePath = str_replace('\\', '/', realpath($requestedPage) ?: $requestedPage);
$isLandingPage = realpath($requestedPage) === $projectRoot;
$isGuestPage = $isLandingPage || strpos($requestedPagePath, '/auth/') !== false;

if (!class_exists(DOMDocument::class)) {
    http_response_code(500);
    exit('Komponen tata letak membutuhkan ekstensi PHP DOM.');
}

$document = new DOMDocument('1.0', 'UTF-8');
$previousLibxmlState = libxml_use_internal_errors(true);
$documentLoaded = $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NODEFDTD);
libxml_clear_errors();
libxml_use_internal_errors($previousLibxmlState);
$body = $document->getElementsByTagName('body')->item(0);

if (!$documentLoaded || !$body) {
    http_response_code(500);
    exit('Kerangka halaman tidak dapat diproses.');
}

$pageContent = '';
$legacySidebarFound = false;
$mobileShellIds = ['mobile-drawer', 'mobile-overlay', 'mobile-drawer-backdrop'];

foreach ($body->childNodes as $node) {
    if ($node instanceof DOMText && trim($node->textContent) === '') {
        continue;
    }

    if (!$node instanceof DOMElement) {
        $pageContent .= $document->saveHTML($node);
        continue;
    }

    $tagName = strtolower($node->tagName);
    $id = $node->getAttribute('id');
    $classes = preg_split('/\s+/', trim($node->getAttribute('class'))) ?: [];
    $classNames = array_flip($classes);
    $isOldSidebar = isset($classNames['fixed'])
        && isset($classNames['left-0'])
        && (isset($classNames['w-72']) || isset($classNames['w-64']) || isset($classNames['w-[260px]']));

    if ($isLandingPage && $tagName === 'main' && isset($classNames['main-content'])) {
        $landingContent = null;
        foreach ($node->getElementsByTagName('div') as $candidate) {
            if ($candidate->getAttribute('id') === 'page-content') {
                $landingContent = $candidate;
                break;
            }
        }

        if (!$landingContent) {
            http_response_code(500);
            exit('Konten publik halaman awal tidak ditemukan.');
        }

        foreach ($landingContent->childNodes as $child) {
            if ($child instanceof DOMComment) {
                continue;
            }
            if ($child instanceof DOMElement) {
                $childTag = strtolower($child->tagName);
                $childClasses = preg_split('/\s+/', trim($child->getAttribute('class'))) ?: [];
                if ($childTag === 'header' || $childTag === 'footer' || in_array('site-header', $childClasses, true)) {
                    continue;
                }
            }
            $pageContent .= $document->saveHTML($child);
        }
        continue;
    }

    if ($tagName === 'header' || $tagName === 'aside' || $isOldSidebar || in_array($id, $mobileShellIds, true)) {
        if ($isOldSidebar || $tagName === 'aside') {
            $legacySidebarFound = true;
        }
        continue;
    }

    if ($tagName === 'div' && (isset($classNames['pl-72']) || isset($classNames['pl-64']))) {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $childId = $child->getAttribute('id');
                if (strtolower($child->tagName) === 'header' || in_array($childId, $mobileShellIds, true)) {
                    continue;
                }
            }
            $pageContent .= $document->saveHTML($child);
        }
        continue;
    }

    if (
        $legacySidebarFound
        && $tagName === 'div'
        && isset($classNames['p-6'])
        && isset($classNames['bg-surface-container-low'])
        && isset($classNames['flex-col'])
    ) {
        continue;
    }
    $pageContent .= $document->saveHTML($node);
}

foreach ($preservedBodyScripts as $placeholder => $scriptMarkup) {
    $pageContent = str_replace($placeholder, $scriptMarkup, $pageContent);
}

$layoutName = $isGuestPage ? 'guest.php' : 'app.php';
$layoutPath = $projectRoot . DIRECTORY_SEPARATOR . 'layouts' . DIRECTORY_SEPARATOR . $layoutName;
if (!is_file($layoutPath)) {
    http_response_code(500);
    exit('Tata letak halaman tidak ditemukan.');
}

ob_start();
require $layoutPath;
$layoutHtml = ob_get_clean();
if ($layoutHtml === false) {
    http_response_code(500);
    exit('Tata letak halaman gagal dirender.');
}

$html = preg_replace_callback(
    '/(<body\b[^>]*>).*?(<\/body>)/is',
    static function (array $match) use ($layoutHtml, $isGuestPage): string {
        $openingTag = $match[1];
        if ($isGuestPage) {
            $guestOpeningTag = preg_replace('/\sclass=(["\']).*?\1/i', ' class="guest-body"', $openingTag, 1);
            $openingTag = $guestOpeningTag === $openingTag
                ? substr($openingTag, 0, -1) . ' class="guest-body">'
                : $guestOpeningTag;
        }
        return $openingTag . $layoutHtml . $match[2];
    },
    $html,
    1
);
if ($html === null) {
    http_response_code(500);
    exit('Kerangka tata letak halaman gagal diterapkan.');
}

$html = preg_replace_callback(
    '/<\/head>/i',
    static function (array $match) use ($basePath, $projectRoot, $isGuestPage): string {
        $cssFile = $projectRoot . DIRECTORY_SEPARATOR . 'app-shell.css';
        $version = is_file($cssFile) ? (string) filemtime($cssFile) : '1';
        $stylesheets = '<link rel="stylesheet" href="' . $basePath . '/app-shell.css?v=' . $version . '">';
        if ($isGuestPage) {
            $guestCssFile = $projectRoot . DIRECTORY_SEPARATOR . 'guest.css';
            $guestVersion = is_file($guestCssFile) ? (string) filemtime($guestCssFile) : '1';
            $stylesheets .= '<link rel="stylesheet" href="' . $basePath . '/guest.css?v=' . $guestVersion . '">';
        }
        return $stylesheets . $match[0];
    },
    $html,
    1
);

$baseScript = '<script>window.FLEETPASS_BASE=' . json_encode($basePath, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
$appScriptFile = $projectRoot . DIRECTORY_SEPARATOR . 'app.js';
$appScriptVersion = is_file($appScriptFile) ? (string) filemtime($appScriptFile) : '1';
$script = $baseScript . '<script src="' . $basePath . '/app.js?v=' . $appScriptVersion . '" defer></script></body>';
if (stripos($html, '</body>') !== false) {
    $html = preg_replace('/<\/body>/i', $script, $html, 1);
} else {
    $html .= $script . '</html>';
}

header('Content-Type: text/html; charset=utf-8');
echo $html;
