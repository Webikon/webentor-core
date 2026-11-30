<?php

/**
 * Regression self-check for CloudinaryClient::getCloudinaryFetchUrl().
 * Run: php packages/webentor-core/tests/cloudinary-fetch-url.php
 */

namespace Webentor\Core;

define('CLOUDINARY_CLOUD_NAME', 'demo');

require __DIR__ . '/../app/CloudinaryClient.php';

// The source comma is deliberate: the source URL must pass through untouched (out of scope).
$src = 'https://example.com/uploads/x,y.jpg';
$base = 'https://res.cloudinary.com/demo/image/fetch/';

$cases = [
    'default args' => [[960, 0], 'auto', [], 'c_auto%2Cq_auto:good%2Cw_960/f_auto'],
    'h only' => [[0, 120], 'auto', [], 'c_auto%2Cq_auto:good%2Ch_120/f_auto'],
    'w+h fill' => [[480, 700], 'fill', [], 'c_fill%2Cq_auto:good%2Cw_480%2Ch_700/f_auto'],
    'f overridden' => [[480, 0], 'fill', ['f' => 'png'], 'c_fill%2Cq_auto:good%2Cw_480/f_png'],
    'g option added' => [[480, 480], 'thumb', ['g' => 'face'], 'c_thumb%2Cq_auto:good%2Cg_face%2Cw_480%2Ch_480/f_auto'],
    'f empty' => [[480, 0], 'fill', ['f' => ''], 'c_fill%2Cq_auto:good%2Cw_480'],
];

// Explicit check, not assert(): zend.assertions=-1 would compile asserts out and pass silently.
$check = function (bool $ok, string $message) {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

foreach ($cases as $name => [$size, $crop, $options, $expected]) {
    $url = CloudinaryClient::getCloudinaryFetchUrl($src, $size, $crop, $options);
    $transformation = substr($url, strlen($base), -strlen($src) - 1);

    $check(str_starts_with($url, $base) && str_ends_with($url, "/{$src}"), "{$name}: source URL changed: {$url}");
    $check($transformation === $expected, "{$name}: got {$transformation}, expected {$expected}");
    $check(!str_contains($transformation, ','), "{$name}: literal comma in {$transformation}");
}

echo 'OK: ' . count($cases) . " cases\n";
