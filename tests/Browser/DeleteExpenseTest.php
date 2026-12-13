<?php

declare(strict_types=1);

use App\Models\Expense;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Http;

it('keeps the expense when the deletion is cancelled', function (): void {
    $this->seed(CategorySeeder::class);
    Http::fake();
    $user = User::factory()->create();
    $expense = Expense::factory()->for($user)->create(['spent_on' => '2026-12-05']);
    $this->actingAs($user);

    $page = visit('/expenses/'.$expense->id.'/edit')->on()->mobile();

    $page->click('@delete-expense')
        ->assertSee('¿Borrar este gasto?')
        ->click('@cancel-delete')
        ->assertDontSee('¿Borrar este gasto?')
        ->assertNoJavascriptErrors();

    $this->assertDatabaseHas('expenses', ['id' => $expense->id]);
});

it('deletes the expense when the deletion is confirmed', function (): void {
    $this->seed(CategorySeeder::class);
    Http::fake();
    $user = User::factory()->create();
    $expense = Expense::factory()->for($user)->create(['spent_on' => '2026-12-05']);
    $this->actingAs($user);

    $page = visit('/expenses/'.$expense->id.'/edit')->on()->mobile();

    $page->click('@delete-expense')
        ->click('@confirm-delete')
        ->assertSee('Gasto borrado.')
        ->assertNoJavascriptErrors();

    $this->assertDatabaseMissing('expenses', ['id' => $expense->id]);
});
