<?php

namespace App\Support;

use App\Models\Store;

// which store the screens are working on right now:
// a tindera always works in her own store; the owner picks one (kept in the session)
class CurrentStore
{
    // null = no open store (a tindera without a store, or her store was deactivated)
    public static function id(): ?int
    {
        $user = auth()->user();
        if (!$user) {
            return null;
        }

        $wanted = (int) ($user->isOwner() ? session('store_id') : $user->store_id);
        if ($wanted && Store::whereKey($wanted)->where('is_active', true)->exists()) {
            return $wanted;
        }

        return $user->isOwner() ? Store::where('is_active', true)->orderBy('id')->value('id') : null;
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
        if ($user && $user->isOwner()) {
            return;
        }
        if (!$user || !$storeId || $storeId !== self::id()) {
            abort(403, 'That belongs to another store.');
        }
    }
}
