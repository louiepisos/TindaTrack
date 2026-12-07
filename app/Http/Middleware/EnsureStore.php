<?php

namespace App\Http\Middleware;

use App\Support\CurrentStore;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

// pages that work inside one store need an open store
class EnsureStore
{
    public function handle(Request $request, Closure $next): Response
    {
        if (CurrentStore::id()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'You have no store yet.'], 403);
        }
        if ($request->user()->isOwner()) {
            return redirect()->route('stores.index')->with('error', 'Add or open a store first.');
        }
        // a tindera without a store: tell her what to do, also after a form was sent
        return $request->isMethod('get')
            ? Inertia::render('NoStore')->toResponse($request)
            : redirect()->route('pos');
    }
}
