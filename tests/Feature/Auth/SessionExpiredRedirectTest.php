<?php

use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;

test('standard request encountering 419 token mismatch redirects to login with status message', function () {
    Route::middleware('web')->post('/_test/expired-csrf', function (): void {
        throw new TokenMismatchException('CSRF token mismatch.');
    });

    $response = $this->post('/_test/expired-csrf');

    $response->assertRedirect(route('login'));
    $response->assertSessionHas('status', __('Your session expired due to inactivity. Please log in again.'));
});

test('livewire or json request encountering 419 returns login redirect payload', function () {
    Route::middleware('web')->post('/_test/livewire-expired-csrf', function (): void {
        throw new TokenMismatchException('CSRF token mismatch.');
    });

    $this->withHeaders(['X-Livewire' => 'true'])
        ->post('/_test/livewire-expired-csrf')
        ->assertStatus(419)
        ->assertJson([
            'redirect' => route('login'),
        ]);

    $this->postJson('/_test/livewire-expired-csrf')
        ->assertStatus(419)
        ->assertJson([
            'redirect' => route('login'),
        ]);
});

test('fallback 419 error view contains auto redirect to login', function () {
    $html = view('errors.419')->render();

    expect($html)
        ->toContain(route('login'))
        ->toContain('window.location.replace');
});

test('browser GET request to livewire update endpoint redirects back to same-origin referer instead of 405', function () {
    $updatePath = '/'.ltrim(EndpointResolver::updatePath(), '/');
    $referer = url('/students');

    $this->withHeaders(['Referer' => $referer])
        ->get($updatePath)
        ->assertRedirect($referer);
});

test('browser GET request to livewire update endpoint without safe referer falls back to login', function () {
    $updatePath = '/'.ltrim(EndpointResolver::updatePath(), '/');

    $this->get($updatePath)
        ->assertRedirect(route('login'));

    $this->withHeaders(['Referer' => 'https://evil.example.com/phish'])
        ->get($updatePath)
        ->assertRedirect(route('login'));
});
