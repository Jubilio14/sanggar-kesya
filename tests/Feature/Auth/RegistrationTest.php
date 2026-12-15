<?php

use Illuminate\Support\Facades\Route;

test('public registration and email reset routes are disabled', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [])->assertNotFound();
    $this->get('/forgot-password')->assertNotFound();
    $this->post('/forgot-password', [])->assertNotFound();
    $this->post('/reset-password', [])->assertNotFound();
    $this->post('/passkeys/login', [])->assertNotFound();
    $this->get('/email/verify')->assertNotFound();

    foreach (['register', 'register.store', 'password.request', 'password.email', 'verification.notice', 'two-factor.login'] as $route) {
        expect(Route::has($route))->toBeFalse();
    }
});
