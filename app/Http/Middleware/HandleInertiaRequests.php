<?php

namespace App\Http\Middleware;

use App\Models\Store;
use App\Support\CurrentStore;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function handle(Request $request, \Closure $next): \Symfony\Component\HttpFoundation\Response
    {
        // Force HTTPS for ngrok (the phone camera only works on https pages)
        if ($request->header('x-forwarded-proto') === 'https') {
            \URL::forceScheme('https');
        }

        // remember when staff were last active, for the owner's live view
        $user = $request->user();
        if ($user && (!$user->last_seen_at || $user->last_seen_at->lt(now()->subMinute()))) {
            $user->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        return parent::handle($request, $next);
    }

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $store = $user ? CurrentStore::get() : null;

        return array_merge(parent::share($request), [
            'auth' => [
                'user' => $user ? [
                    'id'       => $user->id,
                    'name'     => $user->name,
                    'email'    => $user->email,
                    'role'     => $user->isOwner() ? 'owner' : 'tindera',
                    'is_owner' => $user->isOwner(),
                ] : null,
            ],
            'store'  => $store ? ['id' => $store->id, 'name' => $store->name, 'emoji' => $store->emoji, 'color' => $store->color] : null,
            'stores' => $user && $user->isOwner()
                ? Store::where('is_active', true)->orderBy('id')->get(['id', 'name', 'emoji', 'color'])
                : [],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error'   => fn () => $request->session()->get('error'),
                'sale'    => fn () => $request->session()->get('sale'), // the sale that was just saved
                'product' => fn () => $request->session()->get('product'), // id of the product that was just added
            ],
        ]);
    }
}
