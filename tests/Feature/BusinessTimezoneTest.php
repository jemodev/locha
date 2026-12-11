<?php

declare(strict_types=1);

it('uses the America/Caracas business timezone', function (): void {
    expect(now()->timezone->getName())->toBe('America/Caracas');
});
