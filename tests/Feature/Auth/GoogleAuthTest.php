<?php

use App\Enums\UserRole;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;

uses(RefreshDatabase::class);

function fakeGoogleUser(array $overrides = []): SocialiteUser
{
    $user = new SocialiteUser;
    $user->id = $overrides['id'] ?? 'google-123456';
    $user->name = $overrides['name'] ?? 'Amina Putri';
    $user->email = $overrides['email'] ?? 'amina@example.com';
    $user->avatar = $overrides['avatar'] ?? 'https://lh3.googleusercontent.com/a/default-user';
    $user->user = array_merge([
        'sub' => $user->id,
        'name' => $user->name,
        'given_name' => 'Amina',
        'family_name' => 'Putri',
        'email' => $user->email,
        'email_verified' => true,
    ], $overrides['raw'] ?? []);

    return $user;
}

test('google redirect endpoint redirects to google oauth and stores safe intended path', function (): void {
    Socialite::fake('google');

    $response = $this->get(route('auth.google.redirect', ['intended' => '/id/checkout']));

    $response->assertRedirect();
    expect(session('url.intended'))->toBe('/id/checkout');
});

test('google redirect ignores unsafe external intended urls', function (): void {
    Socialite::fake('google');

    $this->get(route('auth.google.redirect', ['intended' => 'https://evil.example/phish']))
        ->assertRedirect();

    expect(session('url.intended'))->toBeNull();
});

test('new customer can register and authenticate via google callback', function (): void {
    Socialite::fake('google', fakeGoogleUser([
        'id' => 'google-new-1',
        'name' => 'Zahra Karim',
        'email' => 'Zahra@Example.com',
    ]));

    $response = $this->get(route('auth.google.callback'));

    $response->assertRedirect(route('storefront.account', ['lang' => app()->getLocale()], absolute: false));
    $this->assertAuthenticated('customer');

    $customer = Customer::query()->where('email', 'zahra@example.com')->first();
    expect($customer)->not->toBeNull()
        ->and($customer->google_id)->toBe('google-new-1')
        ->and($customer->has_password)->toBeFalse()
        ->and($customer->email_verified_at)->not->toBeNull()
        ->and($customer->role)->toBe(UserRole::Customer);
});

test('existing customer links google account without overwriting existing profile data', function (): void {
    $existing = Customer::factory()->create([
        'name' => 'Siti Aminah',
        'email' => 'siti@example.com',
        'phone' => '081234567890',
        'has_password' => true,
        'email_verified_at' => null,
    ]);
    $originalPassword = $existing->password;

    Socialite::fake('google', fakeGoogleUser([
        'id' => 'google-existing-1',
        'name' => 'Different Google Name',
        'email' => 'siti@example.com',
    ]));

    $response = $this->get(route('auth.google.callback'));

    $response->assertRedirect(route('storefront.account', ['lang' => 'id'], absolute: false));
    $this->assertAuthenticatedAs($existing, 'customer');

    $existing->refresh();
    expect($existing->google_id)->toBe('google-existing-1')
        ->and($existing->name)->toBe('Siti Aminah')
        ->and($existing->phone)->toBe('081234567890')
        ->and($existing->password)->toBe($originalPassword)
        ->and($existing->has_password)->toBeTrue()
        ->and($existing->email_verified_at)->not->toBeNull();
});

test('guest cart is merged into customer cart on google login and redirects to intended checkout', function (): void {
    $product = Product::query()->create([
        'slug' => 'gamis-google-cart',
        'name' => ['id' => 'Gamis Google Cart'],
        'weight' => 400,
    ]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'GOOGLE-CART-001',
        'name' => ['id' => 'Default'],
        'price' => 250000,
        'stock_on_hand' => 10,
        'weight' => 400,
        'is_enabled' => true,
    ]);

    $cartToken = 'guest-cart-token-123';
    $guestCart = Cart::query()->create(['session_id' => $cartToken]);
    CartItem::query()->create([
        'cart_id' => $guestCart->id,
        'product_variant_id' => $variant->id,
        'quantity' => 2,
    ]);

    Socialite::fake('google', fakeGoogleUser([
        'id' => 'google-cart-1',
        'email' => 'buyer@example.com',
    ]));

    $checkoutUrl = route('storefront.checkout', ['lang' => 'id'], absolute: false);

    $response = $this->withSession([
        CartService::SESSION_KEY => $cartToken,
        'url.intended' => $checkoutUrl,
    ])->get(route('auth.google.callback'));

    $response->assertRedirect($checkoutUrl);
    $this->assertAuthenticated('customer');

    $customer = Customer::query()->where('email', 'buyer@example.com')->firstOrFail();
    $userCart = Cart::query()->where('user_id', $customer->id)->first();

    expect($userCart)->not->toBeNull()
        ->and($userCart->items()->where('product_variant_id', $variant->id)->value('quantity'))->toBe(2)
        ->and(Cart::query()->where('id', $guestCart->id)->exists())->toBeFalse();
});

test('staff admin cannot authenticate through storefront google oauth', function (): void {
    $admin = User::factory()->create([
        'role' => UserRole::Admin,
        'email' => 'admin@example.com',
    ]);

    Socialite::fake('google', fakeGoogleUser([
        'id' => 'google-admin-1',
        'email' => $admin->email,
    ]));

    $response = $this->get(route('auth.google.callback'));

    $response->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    $this->assertGuest('customer');
    $this->assertGuest('web');
});

test('google callback handles cancelled login and invalid state gracefully', function (): void {
    $this->get(route('auth.google.callback', ['error' => 'access_denied']))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    $driver = Mockery::mock();
    $driver->shouldReceive('user')->once()->andThrow(new InvalidStateException);
    Socialite::shouldReceive('driver')->with('google')->once()->andReturn($driver);

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    $this->assertGuest('customer');
});

test('social-only customer without password can set password without current_password', function (): void {
    $customer = Customer::factory()->create([
        'has_password' => false,
    ]);

    $response = $this->actingAs($customer)
        ->from(route('storefront.account', ['lang' => 'id']))
        ->put(route('storefront.account.password.update', ['lang' => 'id']), [
            'password' => 'NewStrongPassword!123',
            'password_confirmation' => 'NewStrongPassword!123',
        ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('storefront.account', ['lang' => 'id']));

    $customer->refresh();
    expect($customer->has_password)->toBeTrue()
        ->and(Hash::check('NewStrongPassword!123', $customer->password))->toBeTrue();
});
