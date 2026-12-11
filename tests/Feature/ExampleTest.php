<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_home_page_sends_a_guest_to_the_login_page()
    {
        User::factory()->create();

        $this->get(route('home'))->assertRedirect(route('login'));
    }
}
