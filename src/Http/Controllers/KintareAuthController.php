<?php

namespace KintareStudio\KintarePelican\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use KintareStudio\KintarePelican\Models\KintareUserLink;
use KintareStudio\KintarePelican\Services\KintareOidcService;
use Throwable;

class KintareAuthController extends Controller
{
    public function __construct(
        private readonly KintareOidcService $oidc,
    ) {}

    public function redirect(Request $request): RedirectResponse
    {
        if (!$this->oidc->isEnabled()) {
            return redirect('/')->with('error', 'Kintare sign-in is not enabled on this panel.');
        }

        $state = Str::random(40);
        $nonce = Str::random(40);
        $verifier = Str::random(64);

        $request->session()->put('kintare_oidc', [
            'state' => $state,
            'nonce' => $nonce,
            'verifier' => $verifier,
            'link_user' => Auth::id(),
        ]);

        return redirect()->away($this->oidc->buildAuthorizationUrl($state, $nonce, $verifier));
    }

    public function callback(Request $request): RedirectResponse
    {
        $session = $request->session()->pull('kintare_oidc');
        if (!$this->oidc->isEnabled()) {
            return redirect('/')->with('error', 'Kintare sign-in is not enabled on this panel.');
        }
        if ($request->filled('error')) {
            return redirect('/')->with('error', 'Kintare authentication was cancelled or denied.');
        }

        if (!is_array($session) || empty($session['state']) || empty($session['verifier'])) {
            return redirect('/')->with('error', 'Kintare authentication session expired. Please try again.');
        }

        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');
        if ($code === '' || !hash_equals((string) $session['state'], $state)) {
            return redirect('/')->with('error', 'Invalid Kintare authentication state.');
        }

        if (($session['link_user'] ?? null) !== Auth::id()) {
            return redirect('/')->with('error', 'The Pelican session changed. Start Kintare sign-in again.');
        }

        try {
            $identity = $this->oidc->exchangeCode(
                $code,
                (string) $session['verifier'],
                (string) ($session['nonce'] ?? '')
            );

            /** @var ?User $currentUser */
            $currentUser = Auth::check() ? Auth::user() : null;
            $user = $this->oidc->resolveAndSyncUser($identity, $currentUser);

            if ($currentUser === null) {
                Auth::login($user, true);
                $request->session()->regenerate();
            }

            return redirect('/')->with('status', $currentUser === null ? 'Signed in with Kintare.' : 'Kintare account linked.');
        } catch (Throwable $exception) {
            return redirect('/')->with('error', 'Kintare sign-in failed: ' . $exception->getMessage());
        }
    }

    public function unlink(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if ($user !== null) {
            KintareUserLink::query()->where('user_id', $user->id)->delete();
        }

        return redirect()->back()->with('status', 'Kintare account unlinked.');
    }
}
