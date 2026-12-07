<?php

namespace App\Support;

use App\Models\Store;

// which store the screens are working on right now:
// a tindera always works in her own store; the owner picks one (kept in the session)
class CurrentStore
{
    public static function id(): ?int
    {
        $user = auth()->user();
        if (!$user) {
            return null;
        }
        if (!$user->isOwner()) {
            return $user->store_id;
        }

        $chosen = (int) session('store_id');
        if ($chosen && Store::whereKey($chosen)->where('is_active', true)->exists()) {
            return $chosen;
        }

        return Store::where('is_active', true)->orderBy('id')->value('id');
    }

    public static function get(): ?Store
    {
        $id = self::id();
        return $id ? Store::find($id) : null;
    }

    // stop a tindera from touching another store's records
    public static function guard(?int $storeId): void
    {
        $user = auth()->user();
        if ($user && !$user->isOwner() && $storeId !== null && $storeId !== $user->store_id) {
            abort(403, 'That belongs to another store.');
        }
    }
}
