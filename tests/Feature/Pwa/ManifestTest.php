<?php

declare(strict_types=1);

it('builds an installable manifest and service worker', function (): void {
    $manifestPath = public_path('build/manifest.webmanifest');

    expect(file_exists($manifestPath))->toBeTrue();

    $manifest = json_decode((string) file_get_contents($manifestPath), true);

    expect($manifest['name'])->toBe('Locha')
        ->and($manifest['short_name'])->toBe('Locha')
        ->and($manifest['display'])->toBe('standalone')
        ->and($manifest['start_url'])->toBe('/')
        ->and(collect($manifest['icons'])->pluck('sizes')->all())->toContain('192x192', '512x512')
        ->and(collect($manifest['icons'])->contains(fn (array $icon): bool => ($icon['purpose'] ?? '') === 'maskable'))->toBeTrue();

    expect(file_exists(public_path('sw.js')))->toBeTrue();
    expect(file_exists(public_path('icons/icon-192.png')))->toBeTrue();
    expect(file_exists(public_path('icons/icon-512.png')))->toBeTrue();
    expect(file_exists(public_path('icons/maskable-512.png')))->toBeTrue();
});
