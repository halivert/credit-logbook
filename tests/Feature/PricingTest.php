<?php

namespace Tests\Feature;

use App\Enums\Subscription;
use App\Models\User;
use App\Plans\LifetimeOffer;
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

    /** Lifetime bought at the founder price */
    private function founderLifetimes(int $count): void
    {
        User::factory()->subscribed(Subscription::Lifetime)->count($count)->create(['lifetime_founder' => true]);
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
        $this->founderLifetimes(3);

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
        $this->founderLifetimes(49);

        $this->get(route('pricing'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('lifetime', ['price' => 999, 'founder' => true, 'seats' => 50, 'seatsLeft' => 1]));
    }

    #[Test]
    public function with_50_sold_lifetime_is_1499_without_the_count(): void
    {
        $this->founderLifetimes(50);

        $this->get(route('pricing'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('lifetime', ['price' => 1499, 'founder' => false, 'seats' => 50, 'seatsLeft' => null]));
    }

    #[Test]
    public function only_founder_priced_lifetimes_take_a_seat(): void
    {
        config(['plans.lifetime_founder_seats' => 2]);
        $this->founderLifetimes(1);
        // At the regular price, or a founder price refunded back to free
        User::factory()->subscribed(Subscription::Lifetime)->create();
        User::factory()->create(['lifetime_founder' => true]);

        $this->assertSame(1, LifetimeOffer::seatsLeft());
    }

    #[Test]
    public function the_first_seats_get_the_founder_price_and_the_rest_the_regular_one(): void
    {
        config(['plans.lifetime_founder_seats' => 1]);
        [$first, $second] = User::factory()->count(2)->create();

        $this->assertTrue(LifetimeOffer::grant($first));
        $this->assertFalse(LifetimeOffer::grant($second));

        $this->assertSame(Subscription::Lifetime, $first->fresh()->plan());
        $this->assertTrue($first->fresh()->lifetime_founder);
        $this->assertSame(Subscription::Lifetime, $second->fresh()->plan());
        $this->assertFalse($second->fresh()->lifetime_founder);

        // Granting it again keeps what they had
        $this->assertTrue(LifetimeOffer::grant($first->fresh()));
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

        $this->actingAs(User::factory()->subscribed(Subscription::Lifetime)->create(['lifetime_founder' => true]))
            ->get(route('pricing'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('currentPlan', 'Lifetime')
                ->where('lifetimeFounder', true));
    }
}
