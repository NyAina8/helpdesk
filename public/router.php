<?php

declare(strict_types=1);

$path = parse_url(
    $_SERVER['REQUEST_URI'],
    PHP_URL_PATH
);

$public = realpath(__DIR__);

$fichier = is_string($path)
    ? realpath(__DIR__ . $path)
    : false;

$extensionsAutorisees = [
    'css',
    'js',
    'png',
    'jpg',
    'jpeg',
    'svg',
    'gif',
    'ico',
    'webp',
    'woff',
    'woff2'
];

if (
    $fichier !== false
    && str_starts_with(
        $fichier,
        $public . DIRECTORY_SEPARATOR
    )
    && is_file($fichier)
    && in_array(
        strtolower(pathinfo($fichier, PATHINFO_EXTENSION)),
        $extensionsAutorisees,
        true
    )
) {
    return false;
}

require __DIR__ . '/index.php';