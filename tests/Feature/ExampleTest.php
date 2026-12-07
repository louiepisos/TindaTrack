<?php

namespace Tests\Feature;

use Tests\StoreTestCase;

class ExampleTest extends StoreTestCase
{
    public function test_the_first_page_depends_on_who_is_logged_in(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->actingAs($this->owner)->get('/')->assertRedirect('/dashboard');
        $this->actingAs($this->tindera)->get('/')->assertRedirect('/pos');
    }
}
