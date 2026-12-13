<?php

declare(strict_types=1);

use Illuminate\Mail\Transport\ResendTransport;
use Illuminate\Support\Facades\Mail;

it('resolves the resend symfony transport when mail.default is resend', function (): void {
    config()->set('mail.default', 'resend');
    config()->set('services.resend.key', 're_test_key');

    expect(Mail::mailer()->getSymfonyTransport())->toBeInstanceOf(ResendTransport::class);
});

it('uses Locha as the default sender name in mail config and env example', function (): void {
    $envExample = file_get_contents(base_path('.env.example'));

    expect($envExample)->toContain('MAIL_MAILER=log')
        ->and($envExample)->toContain('RESEND_API_KEY=')
        ->and($envExample)->toContain('MAIL_FROM_NAME=Locha')
        ->and(config('mail.from.name'))->toBe('Locha')
        ->and(config('mail.mailers.resend.transport'))->toBe('resend')
        ->and(config('mail.default'))->toBe('array');
});
