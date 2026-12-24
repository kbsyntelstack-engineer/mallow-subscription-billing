<?php

namespace Tests\Feature\Web;

use App\Models\Merchant;
use App\Models\User;
use Tests\BillingTestCase;

class DashboardPageTest extends BillingTestCase
{
    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_a_user_can_sign_in_and_out(): void
    {
        $user = User::factory()->create(['merchant_id' => $this->merchant->id]);

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_repeated_failed_logins_are_throttled(): void
    {
        foreach (range(1, 5) as $_) {
            $this->post('/login', ['email' => 'a@b.test', 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => 'a@b.test', 'password' => 'wrong'])->assertTooManyRequests();
    }

    public function test_it_shows_the_dashboard_and_invoices_of_the_users_merchant(): void
    {
        $customer = $this->subscriber($this->plan(), '<b>Beta</b> Retail');
        $this->subscriber($this->plan(merchant: Merchant::factory()->create()), 'Foreign Customer');
        $this->usage($customer, '2026-04-02', 3100);
        $this->travelToLocal('2026-04-02 13:00');
        $this->artisan('usage:aggregate', ['--now' => true]);
        $this->actingAs(User::factory()->create(['merchant_id' => $this->merchant->id]));

        $this->get('/dashboard')->assertOk()->assertSee('<b>Beta</b> Retail')->assertSee('3,100')->assertDontSee('Foreign Customer');

        $this->travelToLocal('2026-05-02 00:05');
        $this->artisan('billing:run', ['--now' => true]);

        $this->get('/invoices')->assertOk()->assertSee('₹3,050.00')->assertDontSee('Foreign Customer');
        $this->get('/invoices/'.$this->merchant->invoices()->sole()->id)->assertOk()->assertSee('100 over at 0.5 each');
        $this->get('/invoices/999999')->assertNotFound();
    }

    public function test_a_user_without_a_merchant_is_refused(): void
    {
        $this->actingAs(User::factory()->create(['merchant_id' => null]))->get('/dashboard')->assertForbidden();
    }
}
