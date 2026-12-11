<?php

declare(strict_types=1);

test('guests are redirected to login from the home page', function () {
    $response = $this->get(route('expenses.record'));

    $response->assertRedirect(route('login'));
});
