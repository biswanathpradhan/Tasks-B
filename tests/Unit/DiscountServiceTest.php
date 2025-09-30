<?php

namespace LaravelDiscounts\Tests\Unit;

use PHPUnit\Framework\TestCase;
use LaravelDiscounts\Services\DiscountService;
use LaravelDiscounts\Models\Discount;
use LaravelDiscounts\Models\UserDiscount;
use LaravelDiscounts\Models\DiscountAudit;
use LaravelDiscounts\Events\DiscountAssigned;
use LaravelDiscounts\Events\DiscountRevoked;
use LaravelDiscounts\Events\DiscountApplied;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;

class DiscountServiceTest extends TestCase
{
    protected DiscountService $service;
    protected array $config;

    protected function setUp(): void
    {
        parent::setUp();
        
        $this->config = [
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
        ];

        $this->service = new DiscountService();
    }

    public function test_assign_discount_to_user()
    {
        // Create a test discount
        $discount = Discount::create([
            'code' => 'TEST10',
            'name' => 'Test Discount',
            'type' => 'percentage',
            'value' => 10.0,
            'is_active' => true,
            'priority' => 1
        ]);

        $userId = 1;

        // Mock the database operations
        $this->mockDatabaseOperations();

        $userDiscount = $this->service->assign($userId, $discount->id);

        $this->assertInstanceOf(UserDiscount::class, $userDiscount);
        $this->assertEquals($userId, $userDiscount->user_id);
        $this->assertEquals($discount->id, $userDiscount->discount_id);
        $this->assertTrue($userDiscount->is_active);
    }

    public function test_assign_expired_discount_throws_exception()
    {
        $discount = Discount::create([
            'code' => 'EXPIRED',
            'name' => 'Expired Discount',
            'type' => 'percentage',
            'value' => 10.0,
            'is_active' => false,
            'expires_at' => Carbon::now()->subDay()
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Discount is not valid or has expired');

        $this->service->assign(1, $discount->id);
    }

    public function test_revoke_discount_from_user()
    {
        $discount = Discount::create([
            'code' => 'REVOKE10',
            'name' => 'Revoke Test',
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

        $result = $this->service->revoke(1, $discount->id);

        $this->assertTrue($result);
        $this->assertFalse($userDiscount->fresh()->is_active);
    }

    public function test_revoke_non_existent_discount_returns_false()
    {
        $result = $this->service->revoke(1, 999);

        $this->assertFalse($result);
    }

    public function test_eligible_discounts_returns_valid_discounts()
    {
        $discount = Discount::create([
            'code' => 'ELIGIBLE10',
            'name' => 'Eligible Discount',
            'type' => 'percentage',
            'value' => 10.0,
            'is_active' => true,
            'min_order_amount' => 50.0
        ]);

        $userDiscount = UserDiscount::create([
            'user_id' => 1,
            'discount_id' => $discount->id,
            'assigned_at' => now(),
            'is_active' => true,
            'usage_count' => 0,
            'max_usage' => 1
        ]);

        $eligibleDiscounts = $this->service->eligibleFor(1, 100.0);

        $this->assertIsArray($eligibleDiscounts);
        $this->assertNotEmpty($eligibleDiscounts);
    }

    public function test_eligible_discounts_filters_by_minimum_order_amount()
    {
        $discount = Discount::create([
            'code' => 'MIN100',
            'name' => 'Minimum Order Discount',
            'type' => 'percentage',
            'value' => 10.0,
            'is_active' => true,
            'min_order_amount' => 100.0
        ]);

        $userDiscount = UserDiscount::create([
            'user_id' => 1,
            'discount_id' => $discount->id,
            'assigned_at' => now(),
            'is_active' => true,
            'usage_count' => 0,
            'max_usage' => 1
        ]);

        // Test with order amount below minimum
        $eligibleDiscounts = $this->service->eligibleFor(1, 50.0);
        $this->assertEmpty($eligibleDiscounts);

        // Test with order amount above minimum
        $eligibleDiscounts = $this->service->eligibleFor(1, 150.0);
        $this->assertNotEmpty($eligibleDiscounts);
    }

    public function test_apply_discounts_calculates_correct_amounts()
    {
        $discount = Discount::create([
            'code' => 'APPLY10',
            'name' => 'Apply Test',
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

        $result = $this->service->apply(1, 100.0);

        $this->assertEquals(100.0, $result['original_amount']);
        $this->assertEquals(10.0, $result['discount_amount']);
        $this->assertEquals(90.0, $result['final_amount']);
        $this->assertCount(1, $result['applied_discounts']);
    }

    public function test_apply_discounts_with_usage_cap_enforcement()
    {
        $discount = Discount::create([
            'code' => 'CAP1',
            'name' => 'Usage Cap Test',
            'type' => 'percentage',
            'value' => 10.0,
            'is_active' => true
        ]);

        $userDiscount = UserDiscount::create([
            'user_id' => 1,
            'discount_id' => $discount->id,
            'assigned_at' => now(),
            'is_active' => true,
            'usage_count' => 1, // Already used once
            'max_usage' => 1     // Max usage is 1
        ]);

        $result = $this->service->apply(1, 100.0);

        $this->assertEquals(100.0, $result['original_amount']);
        $this->assertEquals(0.0, $result['discount_amount']);
        $this->assertEquals(100.0, $result['final_amount']);
        $this->assertEmpty($result['applied_discounts']);
    }

    public function test_apply_discounts_with_concurrency_protection()
    {
        $discount = Discount::create([
            'code' => 'CONCURRENT',
            'name' => 'Concurrency Test',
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

        // Simulate concurrent access by modifying usage_count after service reads it
        $originalUsageCount = $userDiscount->usage_count;
        
        // Mock the database update to simulate concurrency conflict
        DB::shouldReceive('table')
            ->with('user_discounts')
            ->andReturnSelf()
            ->shouldReceive('where')
            ->andReturnSelf()
            ->shouldReceive('update')
            ->andReturn(0); // Simulate no rows updated (concurrency conflict)

        $result = $this->service->apply(1, 100.0);

        $this->assertEquals(100.0, $result['original_amount']);
        $this->assertEquals(0.0, $result['discount_amount']);
        $this->assertEquals(100.0, $result['final_amount']);
        $this->assertEmpty($result['applied_discounts']);
    }

    public function test_apply_discounts_with_percentage_cap()
    {
        $discount = Discount::create([
            'code' => 'CAP50',
            'name' => 'Percentage Cap Test',
            'type' => 'percentage',
            'value' => 60.0, // 60% discount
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

        $result = $this->service->apply(1, 100.0);

        // Should be capped at 50% (config max_percentage_cap)
        $this->assertEquals(100.0, $result['original_amount']);
        $this->assertEquals(50.0, $result['discount_amount']);
        $this->assertEquals(50.0, $result['final_amount']);
    }

    public function test_apply_discounts_with_fixed_amount()
    {
        $discount = Discount::create([
            'code' => 'FIXED20',
            'name' => 'Fixed Amount Test',
            'type' => 'fixed',
            'value' => 20.0,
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

        $result = $this->service->apply(1, 100.0);

        $this->assertEquals(100.0, $result['original_amount']);
        $this->assertEquals(20.0, $result['discount_amount']);
        $this->assertEquals(80.0, $result['final_amount']);
    }

    public function test_apply_discounts_with_max_discount_amount_limit()
    {
        $discount = Discount::create([
            'code' => 'MAX15',
            'name' => 'Max Amount Test',
            'type' => 'percentage',
            'value' => 20.0, // 20% of 100 = 20, but max is 15
            'max_discount_amount' => 15.0,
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

        $result = $this->service->apply(1, 100.0);

        $this->assertEquals(100.0, $result['original_amount']);
        $this->assertEquals(15.0, $result['discount_amount']); // Capped at 15
        $this->assertEquals(85.0, $result['final_amount']);
    }

    public function test_apply_discounts_with_stacking_order_priority()
    {
        // Create two discounts with different priorities
        $discount1 = Discount::create([
            'code' => 'PRIORITY1',
            'name' => 'High Priority',
            'type' => 'percentage',
            'value' => 5.0,
            'priority' => 10,
            'is_active' => true
        ]);

        $discount2 = Discount::create([
            'code' => 'PRIORITY2',
            'name' => 'Low Priority',
            'type' => 'percentage',
            'value' => 10.0,
            'priority' => 5,
            'is_active' => true
        ]);

        $userDiscount1 = UserDiscount::create([
            'user_id' => 1,
            'discount_id' => $discount1->id,
            'assigned_at' => now(),
            'is_active' => true,
            'usage_count' => 0,
            'max_usage' => 1
        ]);

        $userDiscount2 = UserDiscount::create([
            'user_id' => 1,
            'discount_id' => $discount2->id,
            'assigned_at' => now(),
            'is_active' => true,
            'usage_count' => 0,
            'max_usage' => 1
        ]);

        $result = $this->service->apply(1, 100.0);

        // Should apply both discounts (5% + 10% = 15%)
        $this->assertEquals(100.0, $result['original_amount']);
        $this->assertEquals(15.0, $result['discount_amount']);
        $this->assertEquals(85.0, $result['final_amount']);
        $this->assertCount(2, $result['applied_discounts']);
    }

    protected function mockDatabaseOperations()
    {
        // Mock database operations for testing
        DB::shouldReceive('beginTransaction')->andReturn(null);
        DB::shouldReceive('commit')->andReturn(null);
        DB::shouldReceive('rollBack')->andReturn(null);
        DB::shouldReceive('table')->andReturnSelf();
        DB::shouldReceive('where')->andReturnSelf();
        DB::shouldReceive('update')->andReturn(1);
    }
}
