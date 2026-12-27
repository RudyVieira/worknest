{{-- Styles autonomes : ce bandeau s'affiche aussi dans Filament, qui ne charge pas app.css --}}
@if (config('demo.enabled'))
    <style>
        .demo-banner { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: .5rem 1rem; padding: .625rem 1rem; background: #1e1b4b; color: #e0e7ff; font: 400 .875rem/1.4 ui-sans-serif, system-ui, sans-serif; }
        .demo-banner strong { color: #fff; font-weight: 600; }
        .demo-banner__actions { display: flex; flex-wrap: wrap; justify-content: center; gap: .5rem; }
        .demo-banner form { display: contents; }
        .demo-banner button { min-height: 2rem; padding: .25rem .75rem; border: 1px solid #818cf8; border-radius: .375rem; background: transparent; color: #fff; font: inherit; font-weight: 500; cursor: pointer; }
        .demo-banner button:hover { background: #3730a3; }
        .demo-banner button:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }
        .demo-banner button[aria-current] { background: #fff; border-color: #fff; color: #1e1b4b; }
        .demo-banner button.demo-banner__reset { border-color: transparent; text-decoration: underline; }
    </style>
    <aside class="demo-banner" aria-label="Démonstration">
        <span><strong>Démo</strong> : essayez tout, vos modifications ne sont visibles que par vous.</span>
        <div class="demo-banner__actions">
            @foreach (config('demo.accounts') as $key => $account)
                <form method="POST" action="{{ route('demo.login', $key) }}">
                    @csrf
                    <button type="submit" @if (auth()->user()?->email === $account['email']) aria-current="true" @endif>{{ $account['label'] }}</button>
                </form>
            @endforeach
            @if (app(\App\Demo\DemoSandbox::class)->current())
                <form method="POST" action="{{ route('demo.reset') }}">
                    @csrf
                    <button type="submit" class="demo-banner__reset">Réinitialiser</button>
                </form>
            @endif
        </div>
    </aside>
@endif
