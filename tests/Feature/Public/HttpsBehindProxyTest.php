<?php

use Illuminate\Support\Facades\URL;

// Sans forceHttps, pour vérifier que X-Forwarded-Proto suffit à lui seul.
beforeEach(fn () => URL::forceScheme(null));

test('behind a proxy terminating TLS, the portal never calls itself over http', function () {
    $response = $this->get('http://portail.test/j-ai-un-code', ['X-Forwarded-Proto' => 'https']);

    $response->assertOk();
    $response->assertSee('https://portail.test', false);
    $response->assertDontSee('http://portail.test', false);
    $response->assertDontSee('http:\/\/portail.test', false);
});
