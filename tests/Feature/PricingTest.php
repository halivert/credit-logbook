<?php

namespace Tests\Feature;

use App\Enums\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PricingTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function without_the_flag_there_is_no_pricing_page(): void
    {
        config(['plans.pricing_page' => false]);

        $this->get(route('pricing'))->assertNotFound();

        $this->get(route('terms'))
            ->assertInertia(fn (Assert $page) => $page->where('features.pricing', false));
    }

    #[Test]
    public function the_pricing_page_shows_the_plans_and_lifetime_seats_left(): void
    {
        config(['plans.pricing_page' => true, 'plans.lifetime_seats' => 100]);
        User::factory()->subscribed(Subscription::Lifetime)->count(3)->create();

        $this->get(route('pricing'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pricing')
                ->where('features.pricing', true)
                ->where('freeCardLimit', 2)
                ->where('prices', config('plans.prices'))
                ->where('lifetimeSeatsLeft', 97)
                ->where('currentPlan', null));
    }

    #[Test]
    public function lifetime_seats_never_go_below_zero(): void
    {
        config(['plans.pricing_page' => true, 'plans.lifetime_seats' => 2]);
        User::factory()->subscribed(Subscription::Lifetime)->count(3)->create();

        $this->get(route('pricing'))
            ->assertInertia(fn (Assert $page) => $page->where('lifetimeSeatsLeft', 0));
    }

    #[Test]
    public function it_marks_the_plan_of_whoever_is_signed_in(): void
    {
        config(['plans.pricing_page' => true]);

        $this->actingAs(User::factory()->subscribed(Subscription::Founder)->create())
            ->get(route('pricing'))
            ->assertInertia(fn (Assert $page) => $page->where('currentPlan', 'Founder'));
    }
}
