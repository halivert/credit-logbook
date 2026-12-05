<?php

namespace Tests\Feature;

use App\Enums\Subscription;
use App\Models\User;
use App\Plans\LifetimeOffer;
use App\Plans\LifetimeSale;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['plans.pricing_page' => true]);
    }

    /** Lifetime sold at the founder price (or not) */
    private function sell(int $count, bool $founderPrice = true): void
    {
        User::factory()->subscribed(Subscription::Lifetime)->count($count)->create()
            ->each(fn (User $user) => $user->lifetimeSale()->create(['founder_price' => $founderPrice]));
    }

    #[Test]
    public function without_the_flag_there_is_no_pricing_page(): void
    {
        config(['plans.pricing_page' => false]);

        $this->get(route('pricing'))->assertNotFound();

        $this->get(route('terms'))
            ->assertInertia(fn (Assert $page) => $page->where('features.pricing', false));
    }

    #[Test]
    public function the_prices_and_seats_come_from_config(): void
    {
        config([
            'plans.prices' => ['pro_monthly' => 70, 'pro_yearly' => 600, 'lifetime_founder' => 1100, 'lifetime' => 1700],
            'plans.lifetime_founder_seats' => 10,
        ]);
        $this->sell(3);

        $this->get(route('pricing'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pricing')
                ->where('features.pricing', true)
                ->where('freeCardLimit', 2)
                ->where('pro', ['monthly' => 70, 'yearly' => 600])
                ->where('lifetime', ['price' => 1100, 'founder' => true, 'seats' => 10, 'seatsLeft' => 7])
                ->where('sourceUrl', config('plans.source_url'))
                ->where('currentPlan', null));
    }

    #[Test]
    public function the_plan_is_59_a_month_499_a_year_and_lifetime_999_for_50_then_1499(): void
    {
        $this->assertSame(
            ['pro_monthly' => 59, 'pro_yearly' => 499, 'lifetime_founder' => 999, 'lifetime' => 1499],
            config('plans.prices'),
        );
        $this->assertSame(50, config('plans.lifetime_founder_seats'));
    }

    #[Test]
    public function while_there_are_seats_lifetime_is_the_founder_price_with_the_count(): void
    {
        $this->sell(49);

        $this->get(route('pricing'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('lifetime', ['price' => 999, 'founder' => true, 'seats' => 50, 'seatsLeft' => 1]));
    }

    #[Test]
    public function with_50_sold_lifetime_is_1499_without_the_count(): void
    {
        $this->sell(50);

        $this->get(route('pricing'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('lifetime', ['price' => 1499, 'founder' => false, 'seats' => 50, 'seatsLeft' => null]));
    }

    #[Test]
    public function a_regular_price_sale_takes_no_seat(): void
    {
        config(['plans.lifetime_founder_seats' => 2]);
        $this->sell(1);
        $this->sell(3, founderPrice: false);

        $this->assertSame(1, LifetimeOffer::seatsLeft());
    }

    #[Test]
    public function a_deleted_account_keeps_its_seat_so_the_price_never_goes_down(): void
    {
        $this->sell(50);
        $founder = User::query()->first();
        $founder->forceFill(['delete_at' => now()->subMinute()])->save();

        Artisan::call('accounts:delete');

        $this->assertModelMissing($founder);
        $this->assertSame(50, LifetimeSale::query()->count());
        $this->assertSame(1, LifetimeSale::query()->whereNull('user_id')->count());

        $this->get(route('pricing'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('lifetime', ['price' => 1499, 'founder' => false, 'seats' => 50, 'seatsLeft' => null]));
    }

    #[Test]
    public function a_refund_keeps_the_seat_so_the_price_never_goes_down(): void
    {
        $this->sell(50);
        $refunded = User::query()->first();

        LifetimeOffer::refund($refunded);

        $refunded->refresh();
        $this->assertSame(Subscription::Free, $refunded->plan());
        $this->assertFalse($refunded->isLifetimeFounder());
        $this->assertNull($refunded->lifetimeSale);
        $this->assertSame(1, LifetimeSale::query()->whereNotNull('refunded_at')->count());

        $this->assertSame(0, LifetimeOffer::seatsLeft());
        $this->get(route('pricing'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('lifetime', ['price' => 1499, 'founder' => false, 'seats' => 50, 'seatsLeft' => null]));
    }

    #[Test]
    public function buying_again_after_a_refund_is_a_new_sale_at_the_price_of_then(): void
    {
        config(['plans.lifetime_founder_seats' => 1]);
        $user = User::factory()->create();

        $this->assertTrue(LifetimeOffer::grant($user));
        LifetimeOffer::refund($user->fresh());

        $this->assertFalse(LifetimeOffer::grant($user->fresh()));
        $this->assertSame(Subscription::Lifetime, $user->fresh()->plan());
        $this->assertFalse($user->fresh()->isLifetimeFounder());
        $this->assertSame(2, LifetimeSale::query()->count());
    }

    #[Test]
    public function the_first_seats_get_the_founder_price_and_the_rest_the_regular_one(): void
    {
        config(['plans.lifetime_founder_seats' => 1]);
        [$first, $second] = User::factory()->count(2)->create();

        $this->assertTrue(LifetimeOffer::grant($first));
        $this->assertFalse(LifetimeOffer::grant($second));

        $this->assertSame(Subscription::Lifetime, $first->fresh()->plan());
        $this->assertTrue($first->fresh()->isLifetimeFounder());
        $this->assertSame(Subscription::Lifetime, $second->fresh()->plan());
        $this->assertFalse($second->fresh()->isLifetimeFounder());

        // Granting it again keeps what they had, without another sale
        $this->assertTrue(LifetimeOffer::grant($first->fresh()));
        $this->assertSame(2, LifetimeSale::query()->count());
        $this->assertSame(0, LifetimeOffer::seatsLeft());
    }

    #[Test]
    public function it_marks_the_plan_of_whoever_is_signed_in(): void
    {
        $this->actingAs(User::factory()->subscribed(Subscription::Founder)->create())
            ->get(route('pricing'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentPlan', 'Founder')
                ->where('lifetimeFounder', false));

        $this->sell(1);

        $this->actingAs(User::query()->firstWhere('subscription', Subscription::Lifetime))
            ->get(route('pricing'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentPlan', 'Lifetime')
                ->where('lifetimeFounder', true));
    }
}
