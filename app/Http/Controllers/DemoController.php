<?php

namespace App\Http\Controllers;

use App\Demo\DemoSandbox;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DemoController extends Controller
{
    public function __construct(private readonly DemoSandbox $demo)
    {
        abort_unless($demo->enabled(), 404);
    }

    /**
     * Sign in with one of the sample accounts, without a password.
     */
    public function login(Request $request, string $account): RedirectResponse
    {
        $email = config("demo.accounts.{$account}.email") ?? abort(404);
        $user = User::firstWhere('email', $email);

        // The visitor may have renamed or suspended the account in their own copy
        if (! $user?->isActive()) {
            return redirect()->route('spaces.index')
                ->with('error', 'Vous avez modifié ce compte dans votre démo. Réinitialisez-la pour le retrouver.');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return $user->hasAnyRole(['admin', 'owner'])
            ? redirect('/admin')
            : redirect()->route('spaces.index')->with('success', 'Vous êtes connecté en tant que client. Choisissez un espace pour essayer une réservation.');
    }

    /**
     * Throw away the visitor's copy and start again from the sample data.
     */
    public function reset(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($id = $this->demo->current()) {
            $this->demo->delete($id);
        }

        return redirect()->route('spaces.index')->with('success', 'La démo est revenue à son état d\'origine.');
    }
}
