<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// pages only the owner may open (prices, costs, profit, staff, stores)
class EnsureOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user() || !$request->user()->isOwner()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Only the owner can do that.'], 403);
            }
            return redirect()->route('pos')->with('error', 'Only the owner can open that page.');
        }

        return $next($request);
    }
}
