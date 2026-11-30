<?php

test('the home page sends visitors to the generate page', function () {
    $response = $this->get(route('home'));

    $response->assertRedirect(route('generations.create'));
});
