<?php

declare(strict_types=1);

arch('strict types everywhere')
    ->expect('App')
    ->toUseStrictTypes();

arch('no debug functions')
    ->expect(['dd', 'dump', 'var_dump', 'ray'])
    ->not->toBeUsed();

arch('env() only in config files')
    ->expect('env')
    ->not->toBeUsedIn('App');

arch('actions are final, readonly, invokable and suffixed')
    ->expect('App\Actions')
    ->toBeFinal()
    ->toBeReadonly()->ignoring('App\\Actions\\Fortify')
    ->toBeInvokable()->ignoring('App\\Actions\\Fortify')
    ->toHaveSuffix('Action')->ignoring('App\\Actions\\Fortify');

arch('dtos are final and readonly')
    ->expect('App\DataTransferObjects')
    ->toBeFinal()
    ->toBeReadonly();

arch('controllers are final and do not use eloquent builder directly')
    ->expect('App\Http\Controllers')
    ->toBeFinal()
    ->ignoring(App\Http\Controllers\Controller::class)
    ->not->toUse(Illuminate\Database\Eloquent\Builder::class);

arch('models and builders are final')
    ->expect('App\Models')
    ->toBeFinal()
    ->ignoring('App\Models\Concerns');

arch('filters extend the base filter')
    ->expect('App\Filters')
    ->toExtend('App\Filters\Filter')
    ->ignoring(['App\Filters\Filter', 'App\Filters\SorterFilter', 'App\Filters\FilterValue']);

arch('policies are final and suffixed')
    ->expect('App\Policies')
    ->toBeFinal()
    ->toHaveSuffix('Policy');

arch('services are final, readonly and suffixed')
    ->expect('App\Services')
    ->toBeFinal()
    ->toBeReadonly()
    ->toHaveSuffix('Service');

arch('resources are final and suffixed')
    ->expect('App\Http\Resources')
    ->toBeFinal()
    ->toHaveSuffix('Resource');

arch('jobs are final, queued and suffixed')
    ->expect('App\Jobs')
    ->toBeFinal()
    ->toImplement(Illuminate\Contracts\Queue\ShouldQueue::class)
    ->toHaveSuffix('Job');

arch('notifications are final and suffixed')
    ->expect('App\Notifications')
    ->toBeFinal()
    ->toHaveSuffix('Notification');

arch('validation rules are final')
    ->expect('App\Rules')
    ->toBeFinal();

arch('providers are final')
    ->expect('App\Providers')
    ->toBeFinal();

arch('receipt extractors are final, readonly and implement ReceiptExtractor')
    ->expect('App\Receipts\Extractors')
    ->toBeFinal()
    ->toBeReadonly()
    ->toImplement(App\Receipts\ReceiptExtractor::class);

// Livewire (gated): inerte si livewire/livewire no está instalado.
if (class_exists(Livewire\Component::class)) {
    arch('livewire components are final and extend Component')
        ->expect('App\Livewire')
        ->toBeFinal()
        ->toExtend(Livewire\Component::class)
        ->ignoring('App\Livewire\Forms');

    arch('livewire forms are final and extend Form')
        ->expect('App\Livewire\Forms')
        ->toBeFinal()
        ->toExtend(Livewire\Form::class);

    arch('livewire components do not use http layer nor DB facade')
        ->expect('App\Livewire')
        ->not->toUse(['Illuminate\Http', Illuminate\Support\Facades\DB::class]);
}
