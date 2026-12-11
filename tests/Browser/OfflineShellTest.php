<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Http;

it('opens Anotar from cache when offline', function (): void {
    $this->seed(CategorySeeder::class);
    Http::fake();
    $this->actingAs(User::factory()->create());

    $page = visit('/');

    $page->assertSee('Guardar');
    $page->assertScript('async function() { await navigator.serviceWorker.ready; for (let i = 0; i < 50; i++) { if (navigator.serviceWorker.controller) { return true; } await new Promise(function (resolve) { setTimeout(resolve, 100); }); } return false; }', true);

    // Second navigation is intercepted by the active SW and warms the pages cache.
    $page->navigate('/');
    $page->assertSee('Guardar');

    $page->offline();
    $page->navigate('/');
    $page->assertSee('Guardar');
    $page->assertSee('Mercado');
    $page->online();

    $page->navigate('/expenses');
    $page->assertSee('CSV');

    $cachedPaths = $page->script('(async () => { const cache = await caches.open("pages"); return (await cache.keys()).map(function (request) { return new URL(request.url).pathname; }).join(","); })()');

    expect($cachedPaths)->toBe('/');
});
