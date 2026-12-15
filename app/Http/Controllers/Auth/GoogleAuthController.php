<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\User;
use App\Services\CartService;
use App\Support\AuthRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class GoogleAuthController extends Controller
{
    public function redirect(Request $request): Response
    {
        $intended = $request->query('intended');
        if (is_string($intended) && $this->isSafeInternalPath($intended)) {
            $request->session()->put('url.intended', $intended);
        }

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request, CartService $cartService): Response
    {
        if ($request->filled('error')) {
            return $this->failedRedirect(__('Google sign-in was cancelled.'));
        }

        try {
            /** @var SocialiteUser $googleUser */
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable) {
            return $this->failedRedirect(__('Unable to sign in with Google. Please try again.'));
        }

        $googleId = trim((string) $googleUser->getId());
        $email = Str::lower(trim((string) $googleUser->getEmail()));
        $rawUser = $googleUser->user;
        $emailVerified = $rawUser['email_verified'] ?? true;

        if ($googleId === '' || $email === '' || $emailVerified === false) {
            return $this->failedRedirect(__('Google account must have a verified email address.'));
        }

        $existingUser = User::query()
            ->where('google_id', $googleId)
            ->orWhereRaw('LOWER(email) = ?', [$email])
            ->first();

        if ($existingUser !== null && ($existingUser->role === UserRole::Admin || $existingUser->isAdmin())) {
            return $this->failedRedirect(__('These credentials do not match our records.'));
        }

        $customer = $existingUser !== null
            ? $this->linkExistingCustomer($existingUser, $googleUser, $googleId)
            : $this->createCustomer($googleUser, $googleId, $email, $rawUser);

        $guestCartToken = $request->hasSession() ? $request->session()->get(CartService::SESSION_KEY) : null;

        Auth::guard('customer')->login($customer, remember: true);
        $request->session()->regenerate();

        if (is_string($guestCartToken) && $guestCartToken !== '') {
            $cartService->mergeGuestCartIntoUser($guestCartToken, $customer);
        }

        return AuthRedirect::intendedResponse($request, $customer);
    }

    private function linkExistingCustomer(User $existingUser, SocialiteUser $googleUser, string $googleId): Customer
    {
        $customer = Customer::query()->findOrFail($existingUser->id);

        $updates = [];

        if ($customer->google_id === null) {
            $updates['google_id'] = $googleId;
        }

        $avatar = $this->sanitizeAvatar($googleUser->getAvatar());
        if ($avatar !== null && $customer->avatar !== $avatar) {
            $updates['avatar'] = $avatar;
        }

        if ($customer->email_verified_at === null) {
            $updates['email_verified_at'] = now();
        }

        if ($updates !== []) {
            $customer->forceFill($updates)->save();
        }

        return $customer;
    }

    /**
     * @param  array<string, mixed>  $rawUser
     */
    private function createCustomer(SocialiteUser $googleUser, string $googleId, string $email, array $rawUser): Customer
    {
        $givenName = is_string($rawUser['given_name'] ?? null) ? trim($rawUser['given_name']) : '';
        $familyName = is_string($rawUser['family_name'] ?? null) ? trim($rawUser['family_name']) : '';
        $displayName = trim((string) ($googleUser->getName() ?: "{$givenName} {$familyName}"));

        if ($displayName === '') {
            $displayName = Str::before($email, '@');
        }

        if ($givenName === '') {
            $givenName = Str::before($displayName, ' ') ?: $displayName;
        }

        $locale = app()->getLocale();

        $customer = new Customer([
            'name' => $displayName,
            'first_name' => $givenName !== '' ? $givenName : null,
            'last_name' => $familyName !== '' ? $familyName : null,
            'email' => $email,
            'locale' => in_array($locale, ['id', 'en'], true) ? $locale : 'id',
            'password' => Str::password(32),
        ]);

        $customer->forceFill([
            'role' => UserRole::Customer,
            'has_password' => false,
            'google_id' => $googleId,
            'avatar' => $this->sanitizeAvatar($googleUser->getAvatar()),
            'email_verified_at' => now(),
        ])->save();

        return $customer;
    }

    private function sanitizeAvatar(?string $avatar): ?string
    {
        if (! is_string($avatar)) {
            return null;
        }

        $trimmed = trim($avatar);

        return $trimmed !== '' && Str::startsWith($trimmed, ['https://', 'http://']) ? Str::limit($trimmed, 255, '') : null;
    }

    private function isSafeInternalPath(string $path): bool
    {
        return str_starts_with($path, '/') && ! str_starts_with($path, '//') && ! str_contains($path, "\r") && ! str_contains($path, "\n");
    }

    private function failedRedirect(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
