<?php

namespace Renderbit\Backpack2fa\Http\Controllers;

use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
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

    public function enable(Request $request, TwoFactorAuthenticationProvider $provider)
    {
        $user = backpack_user();

        if ($user->two_factor_secret) {
            return redirect()->back()->with('status', '2FA is already enabled.');
        }

        $user->forceFill([
            'two_factor_secret' => encrypt($provider->generateSecretKey()),
            'two_factor_recovery_codes' => encrypt(json_encode(collect(range(1, 8))->map(fn() => str()->random(10))->all())),
        ])->save();

        $this->rememberPendingSetup($request, $user);

        return view('backpack-2fa::auth.twofactor-qr', [
            'qrCode' => $this->getQrCode($user),
        ]);
    }

    public function disable(Request $request)
    {
        $user = backpack_user();

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
        ])->save();

        return redirect()->back()->with('status', '2FA disabled successfully.');
    }

    /**
     * Cancels only a setup that this session started, and only until the user's
     * first accepted code sets two_factor_confirmed_at.
     */
    public function cancel2faFlow(Request $request)
    {
        $cancelled = $this->removePendingSetup($request);

        if (backpack_auth()->check()) {
            return redirect()->route('admin.twofactor.index')->with(
                'status',
                $cancelled ? '2FA setup cancelled.' : 'There is no unfinished 2FA setup to cancel.'
            );
        }

        if ($cancelled) {
            $request->session()->forget(['login.id', 'login.remember']);
        }

        return redirect(backpack_url('login'));
    }

    private function removePendingSetup(Request $request): bool
    {
        $pending = $request->session()->pull(self::PENDING_SETUP);
        // During the forced setup the user is logged out and known by login.id.
        $userId = backpack_auth()->id() ?? $request->session()->get('login.id');

        if (!$pending || $pending['user_id'] !== $userId) {
            return false;
        }

        $user = config('backpack-2fa.user_model')::find($userId);

        // Leave a later setup of the same user alone.
        if (!$user || $user->two_factor_secret !== $pending['secret']) {
            return false;
        }

        // Check again in the UPDATE, in case a code is accepted at the same time.
        return $user->newQuery()
            ->whereKey($userId)
            ->where('two_factor_secret', $pending['secret'])
            ->whereNull('two_factor_confirmed_at')
            ->update([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
            ]) === 1;
    }

    protected function rememberPendingSetup(Request $request, $user)
    {
        // Left over if the user disabled an earlier 2FA setup.
        $user->forceFill(['two_factor_confirmed_at' => null])->save();

        $request->session()->put(self::PENDING_SETUP, [
            'user_id' => $user->getAuthIdentifier(),
            'secret' => $user->two_factor_secret,
        ]);

        // The new secret needs a code of its own.
        TwoFactorVerification::forget($request);
    }

    public function regenerateRecoveryCodes(Request $request)
    {
        $user = backpack_user();

        $user->forceFill([
            'two_factor_recovery_codes' => encrypt(json_encode(collect(range(1, 8))->map(fn() => str()->random(10))->all())),
        ])->save();

        return redirect()->back()->with('status', 'Recovery codes regenerated.');
    }

    protected function getQrCode($user)
    {
        $google2fa = new Google2FA();
        $secret = decrypt($user->two_factor_secret);

        $qrCodeUrl = $google2fa->getQRCodeUrl(
            config('app.name'),
            $user->email,
            $secret
        );

        $renderer = new \BaconQrCode\Renderer\ImageRenderer(
            new \BaconQrCode\Renderer\RendererStyle\RendererStyle(200),
            new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
        );

        $writer = new \BaconQrCode\Writer($renderer);
        return $writer->writeString($qrCodeUrl);
    }

    public function downloadRecoveryCodes()
    {
        $user = backpack_user();

        if (!$user->two_factor_secret) {
            return redirect()->back()->with('error', '2FA is not enabled.');
        }

        $codes = json_decode(decrypt($user->two_factor_recovery_codes ?? ''), true) ?? [];

        return response()->streamDownload(function () use ($codes) {
            foreach ($codes as $code) {
                echo $code . PHP_EOL;
            }
        }, 'recovery-codes.txt');
    }

    /** Only shows a button: a link must not be able to start a setup. */
    public function showSetup()
    {
        if (backpack_user()->two_factor_secret) {
            return $this->alreadyEnabled();
        }

        return view('backpack-2fa::auth.twofactor-setup');
    }

    private function alreadyEnabled()
    {
        return redirect()->route('admin.twofactor.index')->with('status', '2FA is already enabled.');
    }

    public function setupTwoFactorAuthentication(Request $request, TwoFactorAuthenticationProvider $provider)
    {
        $user = backpack_user();
        $userID = $user->id;

        if ($user->two_factor_secret) {
            return $this->alreadyEnabled();
        }

        $user->forceFill([
            'two_factor_secret' => encrypt($provider->generateSecretKey()),
            'two_factor_recovery_codes' => encrypt(json_encode(collect(range(1, 8))->map(fn() => str()->random(10))->all())),
        ])->save();

        $this->rememberPendingSetup($request, $user);

        $twoFactorSecret = $this->getQrCode($user);

        $request->session()->put('login.id', $user->getAuthIdentifier());
        $request->session()->put('login.remember', $request->filled('remember'));

        backpack_auth()->logout();

        return redirect()->route('two-factor.login')
            ->with(['qr_code' => $twoFactorSecret, 'user_id' => $userID]);
    }
}
