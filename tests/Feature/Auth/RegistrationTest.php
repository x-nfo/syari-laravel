<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());
    }

    public function test_registration_screen_can_be_rendered()
    {
        $response = $this->get(route('register'));

        $response->assertOk();
    }

    public function test_new_users_can_register()
    {
        $response = $this->post(route('register.store'), [
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertDatabaseHas('users', [
            'name' => 'Test User',
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'test@example.com',
        ]);
        $this->assertAuthenticated();
        $response->assertRedirect(route('storefront.account', ['lang' => 'id'], absolute: false));
    }

    public function test_new_customers_with_intended_checkout_url_are_redirected_to_checkout_after_register()
    {
        $intended = route('storefront.checkout', ['lang' => 'id'], absolute: false);

        $response = $this->withSession(['url.intended' => $intended])
            ->post(route('register.store'), [
                'first_name' => 'Checkout',
                'last_name' => 'Customer',
                'email' => 'checkout@example.com',
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

        $this->assertAuthenticated();
        $response->assertRedirect($intended);
    }
}
