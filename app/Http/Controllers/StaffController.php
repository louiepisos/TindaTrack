<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Models\User;
use App\Support\PinGuard;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

// StaffController - the owner adds tinderas, sets their store and pin, and deactivates them
class StaffController extends Controller
{
    public function index()
    {
        return Inertia::render('Staff/Index', [
            'staff' => User::with('store')
                ->where('role', 'tindera')
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get()
                ->map(fn ($u) => [
                    'id'        => $u->id,
                    'name'      => $u->name,
                    'store_id'  => $u->store_id,
                    'store'     => $u->store ? $u->store->emoji . ' ' . $u->store->name . ($u->store->is_active ? '' : ' (not active)') : null,
                    'has_pin'   => $u->pin !== null,
                    'is_active' => $u->is_active,
                    'last_seen' => $u->last_seen_at?->diffForHumans(),
                ]),
        ]);
    }

    public function store(Request $request)
    {
        $user = User::create([
            ...$request->validate($this->rules() + ['pin' => 'required|digits:4']),
            'role' => 'tindera',
        ]);

        return back()->with('success', "{$user->name} added. She can log in with her name and PIN.");
    }

    public function update(Request $request, User $user)
    {
        abort_if($user->isOwner(), 404); // owners are not edited here

        $data = $request->validate($this->rules() + ['pin' => 'nullable|digits:4']);
        // empty pin = keep the old one
        if (empty($data['pin'])) {
            unset($data['pin']);
        } else {
            PinGuard::unlock($user);
        }
        $user->update($data);

        return back()->with('success', "{$user->name} saved.");
    }

    private function rules(): array
    {
        return [
            'name'      => 'required|string|max:100',
            'store_id'  => ['nullable', Rule::exists(Store::class, 'id')],
            'is_active' => 'required|boolean',
        ];
    }

    // the owner's own name, email and password
    public function updateAccount(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name'             => 'required|string|max:100',
            'email'            => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => 'required|current_password',
            'password'         => 'nullable|string|min:8|max:72|confirmed',
        ]);

        $user->fill(['name' => $data['name'], 'email' => $data['email']]);
        if (!empty($data['password'])) {
            $user->password = $data['password'];
        }
        $user->save();

        return back()->with('success', 'Your account is saved.');
    }
}
