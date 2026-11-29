<?php

declare(strict_types=1);

// Standalone integration fixture; not a production HTTP adapter.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (is_string($path) && str_starts_with($path, '/build/')) {
    $root = realpath(__DIR__ . '/public/build');
    $file = realpath(__DIR__ . '/public' . $path);
    if ($root !== false && $file !== false && str_starts_with($file, $root . DIRECTORY_SEPARATOR) && is_file($file) && in_array(pathinfo($file, PATHINFO_EXTENSION), ['js', 'css', 'woff2', 'svg'], true)) {
        return false;
    }
    http_response_code(404);
    return;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $path === '/tasks') {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    $payload = str_starts_with($contentType, 'application/json')
        ? json_decode((string) file_get_contents('php://input'), true)
        : $_POST;
    $title = is_array($payload) ? ($payload['title'] ?? null) : null;
    if (!is_string($title) || trim($title) === '') {
        http_response_code(422);
        return;
    }
    header('Location: /show', true, 303);
    return;
}
if (!in_array($path, ['/tasks', '/show'], true)) {
    http_response_code(404);
    return;
}
$page = [
    'component' => $path === '/tasks' ? 'Index' : 'Show',
    'props' => $path === '/tasks'
        ? ['title' => 'Task list', 'showUrl' => '/show', 'action' => '/tasks', 'errors' => (object) []]
        : ['title' => 'Task detail', 'backUrl' => '/tasks', 'errors' => (object) []],
    'url' => $path,
    'version' => 'spike-v1',
    'clearHistory' => false,
    'encryptHistory' => false,
];
header('Vary: X-Inertia');
header('Cache-Control: private, no-store');
$json = json_encode($page, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
if (($_SERVER['HTTP_X_INERTIA'] ?? null) === 'true') {
    header('X-Inertia: true');
    header('Content-Type: application/json');
    echo $json;
    return;
}
header('Content-Type: text/html; charset=UTF-8');
$tags = '';
if (getenv('M2_DEV') === '1') {
    $tags = '<script type="module" src="http://127.0.0.1:45173/build/@vite/client"></script><script type="module" src="http://127.0.0.1:45173/build/src/app.ts"></script>';
} else {
    $manifestJson = file_get_contents(__DIR__ . '/public/build/.vite/manifest.json');
    if ($manifestJson === false) {
        throw new RuntimeException('Missing build manifest');
    }
    $manifest = json_decode($manifestJson, true, flags: JSON_THROW_ON_ERROR);
    $entry = $manifest['src/app.ts'];
    foreach ($entry['css'] ?? [] as $css) {
        $tags .= '<link rel="stylesheet" href="/build/' . htmlspecialchars($css, ENT_QUOTES, 'UTF-8') . '">';
    }
    $tags .= '<script type="module" src="/build/' . htmlspecialchars($entry['file'], ENT_QUOTES, 'UTF-8') . '"></script>';
}
echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">' . $tags . '</head><body><script type="application/json" data-page="app">' . $json . '</script><div id="app"></div></body></html>';
