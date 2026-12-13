<?php

declare(strict_types=1);

it('links between login and registration screens and renders all registration fields', function (): void {
    $page = visit('/login');

    $page->assertSee('Crear cuenta')
        ->click('@register-link')
        ->assertPathIs('/register')
        ->assertSee('Nombre')
        ->assertSee('Correo')
        ->assertSee('Clave')
        ->assertSee('Confirmar clave')
        ->assertVisible('[data-test="register-button"]')
        ->click('@login-link')
        ->assertPathIs('/login')
        ->assertNoJavascriptErrors();
});
