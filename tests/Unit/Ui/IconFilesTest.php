<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

// SEC9-10: the vendored Lucide files are inlined unescaped by x-alt.icon, so each must contain plain drawing elements
// only: a tampered upstream package (after `make icons`) fails here, not in a browser.

test('every vendored icon contains only drawing elements and safe attributes', function () {
    $files = Finder::create()->files()->name('*.svg')->in(dirname(__DIR__, 3).'/resources/icons/lucide');
    expect(iterator_count($files))->toBeGreaterThan(50);

    foreach ($files as $file) {
        $svg = (string) preg_replace('/<!--.*?-->/s', '', $file->getContents());
        preg_match_all('/<([a-zA-Z][\\w:-]*)/', $svg, $tags);
        expect(array_diff(array_unique($tags[1]), ['svg', 'path', 'circle', 'rect', 'line', 'polyline', 'polygon', 'ellipse', 'g']))->toBe([], $file->getFilename());

        preg_match_all('/\\s([a-zA-Z:-]+)\\s*=/', $svg, $attributes);
        expect(array_diff(array_unique($attributes[1]), ['class', 'xmlns', 'width', 'height', 'viewBox', 'fill', 'stroke', 'stroke-width',
            'stroke-linecap', 'stroke-linejoin', 'd', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'x2', 'y1', 'y2', 'points', 'transform']))->toBe([], $file->getFilename());
    }
});
