<?php

/**
 * Returns the importmap for this application.
 *
 * - "path" is a path inside the asset mapper system. Use the
 *     "debug:asset-map" command to see the full list of paths.
 *
 * - "entrypoint" (JavaScript only) set to true for any module that will
 *     be used as an "entrypoint" (and passed to the importmap() Twig function).
 *
 * The "importmap:require" command can be used to add new entries to this file.
 */
return [
    'app' => [
        'path' => './assets/app.js',
        'entrypoint' => true,
    ],
    '@hotwired/stimulus' => [
        'version' => '3.2.2',
    ],
    '@symfony/stimulus-bundle' => [
        'path' => './vendor/symfony/stimulus-bundle/assets/dist/loader.js',
    ],
    '@hotwired/turbo' => [
        'version' => '8.0.23',
    ],
    'chart.js' => [
        'version' => '4.6.3',
    ],
    '@kurkle/color' => [
        'version' => '0.6.6',
    ],
    'three' => [
        'version' => '0.187.0',
    ],
    'sortablejs' => [
        'version' => '1.15.7',
    ],
    'three/examples/jsm/controls/OrbitControls.js' => [
        'version' => '0.187.0',
    ],
    '@fontsource-variable/inter/index.css' => [
        'version' => '5.3.2',
        'type' => 'css',
    ],
    '@fontsource-variable/jetbrains-mono/index.css' => [
        'version' => '5.3.1',
        'type' => 'css',
    ],
];
