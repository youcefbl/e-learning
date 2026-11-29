<?php

use App\Filament\Resources\HostingAccounts\HostingAccountResource;
use App\Filament\Resources\HostingAccounts\Pages\CreateHostingAccount;
use App\Filament\Resources\HostingAccounts\Pages\EditHostingAccount;
use App\Filament\Resources\HostingAccounts\Pages\ListHostingAccounts;
use App\Filament\Resources\LiveClasses\LiveClassResource;
use App\Models\HostingAccount;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

it('lets admins add a Zoom account with secrets stored encrypted', function () {
    $this->actingAs(userWithRole(User::ROLE_ADMIN));

    Livewire::test(CreateHostingAccount::class)
        ->fillForm(['provider' => 'zoom', 'label' => 'Zoom 1', 'capacity' => 100, 'host' => 'prof@ecole.dz',
            'credentials' => ['account_id' => 'a', 'client_id' => 'c', 'client_secret' => 's3cret']])
        ->call('create')->assertHasNoFormErrors();

    $account = HostingAccount::query()->firstOrFail();
    expect($account->credential('client_secret'))->toBe('s3cret')
        ->and(DB::table('hosting_accounts')->value('credentials'))->not->toContain('s3cret');
});

it('keeps saved secrets when the field is left empty', function () {
    $account = HostingAccount::query()->create(['provider' => 'zoom', 'label' => 'Z', 'credentials' => ['account_id' => 'a', 'client_id' => 'c', 'client_secret' => 'keep']]);
    $this->actingAs(userWithRole(User::ROLE_ADMIN));

    Livewire::test(EditHostingAccount::class, ['record' => $account->id])
        ->assertSchemaStateSet(['credentials.client_secret' => null])
        ->fillForm(['label' => 'Zoom renamed'])->call('save')->assertHasNoFormErrors();

    expect($account->fresh())->label->toBe('Zoom renamed')->and($account->fresh()->credential('client_secret'))->toBe('keep');
});

it('tests the connection and shows the error', function () {
    Http::fake(['zoom.us/oauth/token' => Http::response(['reason' => 'Invalid client_id or client_secret', 'error' => 'invalid_client'], 400)]);
    $account = HostingAccount::query()->create(['provider' => 'zoom', 'label' => 'Z', 'credentials' => ['account_id' => 'a', 'client_id' => 'c', 'client_secret' => 'x']]);
    $this->actingAs(userWithRole(User::ROLE_ADMIN));

    Livewire::test(ListHostingAccounts::class)->callTableAction('test', $account);

    expect($account->fresh())->status->toBe('error')->last_error->toContain('invalid_client');
});

it('hides hosting accounts from staff but shows the class overview', function () {
    $this->actingAs(userWithRole(User::ROLE_STAFF));

    $this->get(HostingAccountResource::getUrl())->assertForbidden();
    $this->get(LiveClassResource::getUrl())->assertOk();
});
