<?php

it('shows branded error pages', function (string $url, int $status, string $text) {
    $this->get($url)->assertStatus($status)->assertSee($text, false);
})->with([
    ['/courses/does-not-exist', 404, 'Page not found'],
    ['/privacy', 200, 'Privacy policy'],
    ['/terms', 200, 'Terms of use'],
]);

it('renders the 403 page', function () {
    $this->actingAs(userWithRole('student'))->get('/admin')->assertForbidden()->assertSee("You don't have access to this page");
});
