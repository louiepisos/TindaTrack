<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\StoreTestCase;

class LoginTest extends StoreTestCase
{
    private function pin(string $pin, ?User $user = null)
    {
        return $this->from('/login')->post('/login/pin', ['user_id' => ($user ?? $this->tindera)->id, 'pin' => $pin]);
    }

    public function test_owner_logs_in_with_password_and_lands_on_the_dashboard(): void
    {
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->owner);
    }

    public function test_tindera_logs_in_with_pin_and_lands_on_the_pos(): void
    {
        $this->get('/login')->assertInertia(fn ($page) => $page
            ->component('Auth/Login')->has('staff', 1)->where('staff.0.name', 'Ana')->missing('staff.0.pin'));
        $this->pin('1234')->assertRedirect('/pos');
        $this->assertAuthenticatedAs($this->tindera);
    }

    public function test_wrong_pins_lock_the_account_even_for_the_right_pin(): void
    {
        for ($i = 0; $i < 5; $i++) {
            // another IP address each time must not help
            $this->withHeader('X-Forwarded-For', "10.0.0.$i");
            $this->pin('0000')->assertSessionHasErrors('pin');
        }
        $this->pin('1234')->assertSessionHasErrors('pin');
        $this->assertGuest();

        // the lock ends after 15 minutes
        $this->travel(16)->minutes();
        $this->pin('1234')->assertRedirect('/pos');
    }

    public function test_at_most_20_wrong_pins_a_day(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->pin('0000');
            if ($i % 5 === 4) $this->travel(16)->minutes();
        }
        $this->pin('1234')->assertSessionHasErrors('pin');
        $this->assertGuest();
    }

    public function test_a_new_pin_from_the_owner_unlocks_the_account(): void
    {
        for ($i = 0; $i < 6; $i++) $this->pin('0000');

        $this->actingAs($this->owner)->put("/staff/{$this->tindera->id}", [
            'name' => 'Ana', 'store_id' => $this->sari->id, 'is_active' => true, 'pin' => '4321',
        ])->assertSessionHasNoErrors();
        $this->post('/logout');

        $this->pin('4321')->assertRedirect('/pos');
    }

    public function test_wrong_passwords_are_limited(): void
    {
        for ($i = 0; $i < 10; $i++) $this->post('/login', ['email' => $this->owner->email, 'password' => 'wrong']);
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_inactive_accounts_can_not_log_in(): void
    {
        $this->tindera->update(['is_active' => false]);
        $this->owner->update(['is_active' => false]);

        $this->get('/login')->assertInertia(fn ($page) => $page->has('staff', 0));
        $this->pin('1234')->assertSessionHasErrors('pin');
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_deactivated_tindera_is_logged_out_right_away(): void
    {
        $this->actingAs($this->tindera)->get('/pos')->assertOk();
        $this->tindera->update(['is_active' => false]);
        $this->get('/pos')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_the_owner_account_has_no_pin_login(): void
    {
        $this->owner->update(['pin' => '1234']);
        $this->pin('1234', $this->owner)->assertSessionHasErrors('pin');
        $this->assertGuest();
    }

    public function test_a_missing_role_gives_no_owner_access(): void
    {
        $this->assertFalse((new User())->isOwner());
        $this->assertFalse((new User(['role' => 'something']))->isOwner());

        // the database default too
        $id = DB::table('users')->insertGetId(['name' => 'No role']);
        $this->assertFalse(User::find($id)->isOwner());
    }
}
