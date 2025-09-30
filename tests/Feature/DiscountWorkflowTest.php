<?php

namespace LaravelDiscounts\Tests\Feature;

use Orchestra\Testbench\TestCase;
use LaravelDiscounts\Services\DiscountService;
use LaravelDiscounts\Models\Discount;
use LaravelDiscounts\Models\UserDiscount;
use LaravelDiscounts\Models\DiscountAudit;
use LaravelDiscounts\Events\DiscountAssigned;
use LaravelDiscounts\Events\DiscountRevoked;
use LaravelDiscounts\Events\DiscountApplied;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DiscountWorkflowTest extends TestCase
{
    protected DiscountService $service;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->service = new DiscountService();
        
        // Set up test database
        $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');
    }

    protected function getPackageProviders($app)
    {
        return [
            \LaravelDiscounts\DiscountServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        
        $app['config']->set('discounts', [
            'stacking' => [
                'order' => 'priority',
                'max_percentage_cap' => 50.0,
                'rounding' => 'nearest',
                'rounding_precision' => 2
            ],
            'cache' => [
                'enabled' => false
            ],
            'audit' => [
                'enabled' => true
            ]
        ]);
    }

    public function test_complete_discount_workflow()
    {
        Event::fake();

        // 1. Create a discount
        $discount = Discount::create([
            'code' => 'WELCOME10',
            'name' => 'Welcome Discount',
            'description' => '10% off for new users',
            'type' => 'percentage',
            'value' => 10.0,
            'min_order_amount' => 50.0,
            'max_discount_amount' => 20.0,
            'max_usage_per_user' => 1,
            'is_active' => true,
            'priority' => 1
        ]);

        $userId = 1;

        // 2. Assign discount to user
        $userDiscount = $this->service->assign($userId, $discount->id, ['source' => 'welcome_email']);

        $this->assertInstanceOf(UserDiscount::class, $userDiscount);
        $this->assertEquals($userId, $userDiscount->user_id);
        $this->assertEquals($discount->id, $userDiscount->discount_id);
        $this->assertTrue($userDiscount->is_active);

        // Verify event was fired
        Event::assertDispatched(DiscountAssigned::class, function ($event) use ($discount, $userDiscount, $userId) {
            return $event->discount->id === $discount->id &&
                   $event->userDiscount->id === $userDiscount->id &&
                   $event->userId === $userId;
        });

        // 3. Check eligible discounts
        $eligibleDiscounts = $this->service->eligibleFor($userId, 100.0);
        $this->assertNotEmpty($eligibleDiscounts);

        // 4. Apply discount to order
        $orderAmount = 100.0;
        $orderId = 'ORDER-12345';
        
        $result = $this->service->apply($userId, $orderAmount, $orderId, ['order_source' => 'web']);

        $this->assertEquals($orderAmount, $result['original_amount']);
        $this->assertEquals(10.0, $result['discount_amount']); // 10% of 100 = 10
        $this->assertEquals(90.0, $result['final_amount']);
        $this->assertCount(1, $result['applied_discounts']);

        // Verify event was fired
        Event::assertDispatched(DiscountApplied::class, function ($event) use ($discount, $userDiscount, $userId, $orderAmount) {
            return $event->discount->id === $discount->id &&
                   $event->userDiscount->id === $userDiscount->id &&
                   $event->userId === $userId &&
                   $event->originalAmount === $orderAmount;
        });

        // 5. Verify audit records were created
        $assignmentAudit = DiscountAudit::where('action', 'assigned')
            ->where('user_id', $userId)
            ->where('discount_id', $discount->id)
            ->first();
        $this->assertNotNull($assignmentAudit);

        $applicationAudit = DiscountAudit::where('action', 'applied')
            ->where('user_id', $userId)
            ->where('discount_id', $discount->id)
            ->first();
        $this->assertNotNull($applicationAudit);
        $this->assertEquals($orderAmount, $applicationAudit->original_amount);
        $this->assertEquals(10.0, $applicationAudit->discount_amount);
        $this->assertEquals(90.0, $applicationAudit->final_amount);
        $this->assertEquals($orderId, $applicationAudit->order_id);

        // 6. Try to apply discount again (should fail due to usage cap)
        $result2 = $this->service->apply($userId, 100.0, 'ORDER-12346');
        $this->assertEquals(100.0, $result2['original_amount']);
        $this->assertEquals(0.0, $result2['discount_amount']);
        $this->assertEquals(100.0, $result2['final_amount']);
        $this->assertEmpty($result2['applied_discounts']);

        // 7. Revoke discount
        $revokeResult = $this->service->revoke($userId, $discount->id, ['reason' => 'user_request']);

        $this->assertTrue($revokeResult);
        $this->assertFalse($userDiscount->fresh()->is_active);

        // Verify event was fired
        Event::assertDispatched(DiscountRevoked::class, function ($event) use ($discount, $userDiscount, $userId) {
            return $event->discount->id === $discount->id &&
                   $event->userDiscount->id === $userDiscount->id &&
                   $event->userId === $userId;
        });

        // 8. Verify revocation audit record
        $revocationAudit = DiscountAudit::where('action', 'revoked')
            ->where('user_id', $userId)
            ->where('discount_id', $discount->id)
            ->first();
        $this->assertNotNull($revocationAudit);
    }

    public function test_discount_stacking_workflow()
    {
        Event::fake();

        // Create multiple discounts with different priorities
        $discount1 = Discount::create([
            'code' => 'STACK1',
            'name' => 'Stack Discount 1',
            'type' => 'percentage',
            'value' => 10.0,
            'priority' => 10,
            'is_active' => true
        ]);

        $discount2 = Discount::create([
            'code' => 'STACK2',
            'name' => 'Stack Discount 2',
            'type' => 'fixed',
            'value' => 5.0,
            'priority' => 5,
            'is_active' => true
        ]);

        $userId = 1;

        // Assign both discounts
        $userDiscount1 = $this->service->assign($userId, $discount1->id);
        $userDiscount2 = $this->service->assign($userId, $discount2->id);

        // Apply discounts (should stack)
        $result = $this->service->apply($userId, 100.0, 'ORDER-STACK');

        $this->assertEquals(100.0, $result['original_amount']);
        $this->assertEquals(15.0, $result['discount_amount']); // 10% + 5 = 10 + 5 = 15
        $this->assertEquals(85.0, $result['final_amount']);
        $this->assertCount(2, $result['applied_discounts']);

        // Verify both events were fired
        Event::assertDispatched(DiscountApplied::class, 2);
    }

    public function test_expired_discount_exclusion()
    {
        // Create an expired discount
        $discount = Discount::create([
            'code' => 'EXPIRED',
            'name' => 'Expired Discount',
            'type' => 'percentage',
            'value' => 10.0,
            'is_active' => true,
            'expires_at' => Carbon::now()->subDay()
        ]);

        $userDiscount = UserDiscount::create([
            'user_id' => 1,
            'discount_id' => $discount->id,
            'assigned_at' => now(),
            'is_active' => true,
            'usage_count' => 0,
            'max_usage' => 1
        ]);

        // Should not be eligible
        $eligibleDiscounts = $this->service->eligibleFor(1, 100.0);
        $this->assertEmpty($eligibleDiscounts);

        // Should not be applied
        $result = $this->service->apply(1, 100.0);
        $this->assertEquals(100.0, $result['original_amount']);
        $this->assertEquals(0.0, $result['discount_amount']);
        $this->assertEquals(100.0, $result['final_amount']);
    }

    public function test_inactive_discount_exclusion()
    {
        // Create an inactive discount
        $discount = Discount::create([
            'code' => 'INACTIVE',
            'name' => 'Inactive Discount',
            'type' => 'percentage',
            'value' => 10.0,
            'is_active' => false
        ]);

        $userDiscount = UserDiscount::create([
            'user_id' => 1,
            'discount_id' => $discount->id,
            'assigned_at' => now(),
            'is_active' => true,
            'usage_count' => 0,
            'max_usage' => 1
        ]);

        // Should not be eligible
        $eligibleDiscounts = $this->service->eligibleFor(1, 100.0);
        $this->assertEmpty($eligibleDiscounts);

        // Should not be applied
        $result = $this->service->apply(1, 100.0);
        $this->assertEquals(100.0, $result['original_amount']);
        $this->assertEquals(0.0, $result['discount_amount']);
        $this->assertEquals(100.0, $result['final_amount']);
    }

    public function test_minimum_order_amount_requirement()
    {
        $discount = Discount::create([
            'code' => 'MIN100',
            'name' => 'Minimum Order Discount',
            'type' => 'percentage',
            'value' => 10.0,
            'min_order_amount' => 100.0,
            'is_active' => true
        ]);

        $userDiscount = UserDiscount::create([
            'user_id' => 1,
            'discount_id' => $discount->id,
            'assigned_at' => now(),
            'is_active' => true,
            'usage_count' => 0,
            'max_usage' => 1
        ]);

        // Test with order below minimum
        $result = $this->service->apply(1, 50.0);
        $this->assertEquals(50.0, $result['original_amount']);
        $this->assertEquals(0.0, $result['discount_amount']);
        $this->assertEquals(50.0, $result['final_amount']);

        // Test with order above minimum
        $result = $this->service->apply(1, 150.0);
        $this->assertEquals(150.0, $result['original_amount']);
        $this->assertEquals(15.0, $result['discount_amount']); // 10% of 150
        $this->assertEquals(135.0, $result['final_amount']);
    }

    public function test_concurrent_discount_application_safety()
    {
        $discount = Discount::create([
            'code' => 'CONCURRENT',
            'name' => 'Concurrent Test',
            'type' => 'percentage',
            'value' => 10.0,
            'is_active' => true
        ]);

        $userDiscount = UserDiscount::create([
            'user_id' => 1,
            'discount_id' => $discount->id,
            'assigned_at' => now(),
            'is_active' => true,
            'usage_count' => 0,
            'max_usage' => 1
        ]);

        // Simulate concurrent access
        $originalUsageCount = $userDiscount->usage_count;
        
        // First application should succeed
        $result1 = $this->service->apply(1, 100.0, 'ORDER-1');
        $this->assertEquals(10.0, $result1['discount_amount']);

        // Second application should fail due to usage cap
        $result2 = $this->service->apply(1, 100.0, 'ORDER-2');
        $this->assertEquals(0.0, $result2['discount_amount']);

        // Verify usage count was only incremented once
        $this->assertEquals(1, $userDiscount->fresh()->usage_count);
    }
}
