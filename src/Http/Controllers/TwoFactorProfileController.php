<?php

namespace Renderbit\Backpack2fa\Http\Controllers;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;
use Illuminate\Routing\Controller;
use PragmaRX\Google2FA\Google2FA;
use Renderbit\Backpack2fa\TwoFactorVerification;

class TwoFactorProfileController extends Controller
{
    private const PENDING_SETUP = 'auth.two_factor_pending_setup';

    public function index(Request $request)
    {
        $user = backpack_user();

        if (!$user) {
            return redirect()->route('backpack.auth.login');
        }

        return view('backpack-2fa::auth.twofactor', [
            'enabled' => !is_null($user->two_factor_secret),
        ]);
    }

    public function disable(Request $request, DisableTwoFactorAuthentication $disable)
    {
        $user = backpack_user();
        $this->requireTwoFactorAndPassword($request, $user);

        $disable($user);

        return redirect()->back()->with('status', '2FA disabled successfully.');
    }

    public function regenerateRecoveryCodes(Request $request, GenerateNewRecoveryCodes $generate)
    {
        $user = backpack_user();
        $this->requireTwoFactorAndPassword($request, $user);

        $generate($user);

        return redirect()->back()->with('status', 'Recovery codes regenerated.');
    }

    public function downloadRecoveryCodes(Request $request)
    {
        $user = backpack_user();
        $this->requireTwoFactorAndPassword($request, $user);

        $codes = json_decode(Fortify::currentEncrypter()->decrypt($user->two_factor_recovery_codes ?? ''), true) ?? [];

        return response()->streamDownload(function () use ($codes) {
            foreach ($codes as $code) {
                echo $code . PHP_EOL;
            }
        }, 'recovery-codes.txt');
    }

    /** Shows the QR code of a pending setup, or a button that starts one. */
    public function showSetup(Request $request)
    {
        $user = backpack_user();

        if ($user->two_factor_secret) {
            return $this->alreadyEnabled();
        }

        $secret = $this->pendingSecret($request, $user);

        return $secret
            ? view('backpack-2fa::auth.twofactor-confirm', ['qrCode' => $this->getQrCode($user, $secret)])
            : view('backpack-2fa::auth.twofactor-setup');
    }

    /**
     * Keeps the new secret in the session only. The account changes once the
     * user enters a code, so an unfinished setup cannot lock them out.
     */
    public function startSetup(Request $request, TwoFactorAuthenticationProvider $provider)
    {
        $user = backpack_user();

        if ($user->two_factor_secret) {
            return $this->alreadyEnabled();
        }

        // Keep a secret that the user may have scanned already.
        if (!$this->pendingSecret($request, $user)) {
            $request->session()->put(self::PENDING_SETUP, [
                'user_id' => (string) $user->getAuthIdentifier(),
                'secret' => Fortify::currentEncrypter()->encrypt($provider->generateSecretKey()),
            ]);
        }

        return redirect()->route('two-factor.setup');
    }

    public function confirmSetup(Request $request, TwoFactorAuthenticationProvider $provider)
    {
        $user = backpack_user();

        if ($user->two_factor_secret) {
            return $this->alreadyEnabled();
        }

        $secret = $this->pendingSecret($request, $user);

        if (!$secret) {
            return redirect()->route('two-factor.setup');
        }

        // Many apps show the code as "123 456".
        $code = preg_replace('/\s+/', '', $request->string('code')->toString());

        if ($code === '' || !$provider->verify($secret, $code)) {
            return redirect()->route('two-factor.setup')->withErrors([
                'code' => __('The provided two factor authentication code was invalid.'),
            ]);
        }

        $user->forceFill([
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
            'two_factor_recovery_codes' => $this->newRecoveryCodes(),
            'two_factor_confirmed_at' => now(),
        ])->save();

        // Fortify's own actions would save the secret before the first code.
        TwoFactorAuthenticationEnabled::dispatch($user);
        TwoFactorAuthenticationConfirmed::dispatch($user);

        $request->session()->forget(self::PENDING_SETUP);
        $request->session()->regenerate();
        TwoFactorVerification::store($request, $user);

        return redirect()->route('admin.twofactor.index')
            ->with('status', '2FA is now on. Download your recovery codes and keep them in a safe place.');
    }

    public function cancelSetup(Request $request)
    {
        $cancelled = $request->session()->pull(self::PENDING_SETUP) !== null;

        return redirect()->route('admin.twofactor.index')->with(
            'status',
            $cancelled ? '2FA setup cancelled.' : 'There is no unfinished 2FA setup to cancel.'
        );
    }

    /**
     * An open session is not enough to weaken 2FA or to read the recovery
     * codes. The password is checked each time and never remembered.
     */
    private function requireTwoFactorAndPassword(Request $request, $user): void
    {
        if (!$user->two_factor_secret) {
            throw new HttpResponseException(
                redirect()->route('admin.twofactor.index')->with('error', '2FA is not enabled.')
            );
        }

        // Counted per user, for all actions together.
        $key = "backpack-2fa:password:{$user->getAuthIdentifier()}";

        // Count first, so requests sent at the same time cannot pass the limit.
        $attempts = RateLimiter::hit($key, config('backpack-2fa.lock_minutes') * 60);

        if ($attempts > config('backpack-2fa.max_attempts')) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            $this->refusePassword(
                "Too many attempts. Please try again in {$minutes} ".str('minute')->plural($minutes).'.',
                429
            );
        }

        $password = $request->input('current_password');

        if (!is_string($password)
            || !backpack_auth()->getProvider()->validateCredentials($user, ['password' => $password])) {
            $this->refusePassword(__('validation.current_password'), 422);
        }

        RateLimiter::clear($key);
    }

    private function refusePassword(string $message, int $status): never
    {
        throw ValidationException::withMessages(['current_password' => $message])
            ->status($status)
            ->redirectTo(route('admin.twofactor.index'));
    }

    private function pendingSecret(Request $request, $user): ?string
    {
        $pending = $request->session()->get(self::PENDING_SETUP);

        if (!$pending || (string) $pending['user_id'] !== (string) $user->getAuthIdentifier()) {
            return null;
        }

        return Fortify::currentEncrypter()->decrypt($pending['secret']);
    }

    private function alreadyEnabled()
    {
        return redirect()->route('admin.twofactor.index')->with('status', '2FA is already enabled.');
    }

    private function newRecoveryCodes(): string
    {
        $codes = Collection::times(8, fn () => RecoveryCode::generate())->all();

        return Fortify::currentEncrypter()->encrypt(json_encode($codes));
    }

    private function getQrCode($user, string $secret): string
    {
        $qrCodeUrl = (new Google2FA())->getQRCodeUrl(config('app.name'), $user->email, $secret);

        $renderer = new \BaconQrCode\Renderer\ImageRenderer(
            new \BaconQrCode\Renderer\RendererStyle\RendererStyle(200),
            new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
        );

        $svg = (new \BaconQrCode\Writer($renderer))->writeString($qrCodeUrl);

        // Leave out the XML declaration, which is not valid inside HTML.
        return substr($svg, strpos($svg, '<svg'));
    }
}
