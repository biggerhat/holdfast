<?php

it('sends the security headers, so a seat link in the address bar is not passed to other sites', function () {
    $this->get('/')
        ->assertOk()
        ->assertHeader('Referrer-Policy', 'same-origin')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
});
