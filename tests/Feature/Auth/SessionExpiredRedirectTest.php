<?php

use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;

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
