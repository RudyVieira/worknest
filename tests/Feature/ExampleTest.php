<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * The home page leads to the public catalogue.
     */
    public function test_the_home_page_redirects_to_the_spaces_list(): void
    {
        $response = $this->get('/');

        $response->assertRedirect(route('spaces.index'));
    }
}
