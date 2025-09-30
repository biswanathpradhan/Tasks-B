<?php

namespace LaravelDiscounts\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use LaravelDiscounts\Models\Discount;
use LaravelDiscounts\Models\UserDiscount;
use LaravelDiscounts\Models\DiscountAudit;
use LaravelDiscounts\Events\DiscountAssigned;
use LaravelDiscounts\Events\DiscountRevoked;
use LaravelDiscounts\Events\DiscountApplied;
use Carbon\Carbon;

class DiscountService
{
    protected array $config;

    public function __construct()
    {
        $this->config = config('discounts', []);
    }

    /**
     * Assign a discount to a user
     */
    public function assign(int $userId, int $discountId, array $metadata = []): UserDiscount
    {
        $discount = Discount::findOrFail($discountId);

        if (!$discount->isValid()) {
            throw new \InvalidArgumentException('Discount is not valid or has expired');
        }

        if ($discount->hasReachedGlobalUsageLimit()) {
            throw new \InvalidArgumentException('Discount has reached global usage limit');
        }

        // Check if user already has this discount
        $existingUserDiscount = UserDiscount::where('user_id', $userId)
            ->where('discount_id', $discountId)
            ->first();

        if ($existingUserDiscount) {
            if ($existingUserDiscount->isValid()) {
                return $existingUserDiscount; // Already assigned and valid
            }
            // Revoke the existing one first
            $this->revoke($userId, $discountId, $metadata);
        }

        DB::beginTransaction();
        try {
            $userDiscount = UserDiscount::create([
                'user_id' => $userId,
                'discount_id' => $discountId,
                'assigned_at' => now(),
                'expires_at' => $discount->expires_at,
                'is_active' => true,
                'usage_count' => 0,
                'max_usage' => $discount->max_usage_per_user
            ]);

            // Create audit record
            if ($this->config['audit']['enabled'] ?? true) {
                DiscountAudit::createAssignmentRecord($userId, $discountId, $userDiscount->id, $metadata);
            }

            // Fire event
            Event::dispatch(new DiscountAssigned($discount, $userDiscount, $userId, $metadata));

            DB::commit();

            // Clear cache
            $this->clearUserDiscountCache($userId);

            return $userDiscount;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to assign discount', [
                'user_id' => $userId,
                'discount_id' => $discountId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Revoke a discount from a user
     */
    public function revoke(int $userId, int $discountId, array $metadata = []): bool
    {
        $userDiscount = UserDiscount::where('user_id', $userId)
            ->where('discount_id', $discountId)
            ->where('is_active', true)
            ->first();

        if (!$userDiscount) {
            return false; // Not assigned or already revoked
        }

        DB::beginTransaction();
        try {
            $userDiscount->update(['is_active' => false]);

            // Create audit record
            if ($this->config['audit']['enabled'] ?? true) {
                DiscountAudit::createRevocationRecord($userId, $discountId, $userDiscount->id, $metadata);
            }

            // Fire event
            Event::dispatch(new DiscountRevoked($userDiscount->discount, $userDiscount, $userId, $metadata));

            DB::commit();

            // Clear cache
            $this->clearUserDiscountCache($userId);

            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to revoke discount', [
                'user_id' => $userId,
                'discount_id' => $discountId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Get eligible discounts for a user
     */
    public function eligibleFor(int $userId, float $orderAmount = 0): array
    {
        $cacheKey = $this->getUserDiscountCacheKey($userId);
        
        if ($this->config['cache']['enabled'] ?? true) {
            $cached = Cache::get($cacheKey);
            if ($cached !== null) {
                return $this->filterEligibleDiscounts($cached, $orderAmount);
            }
        }

        $userDiscounts = UserDiscount::with('discount')
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->get()
            ->filter(function ($userDiscount) {
                return $userDiscount->isValid() && !$userDiscount->hasReachedUsageLimit();
            });

        if ($this->config['cache']['enabled'] ?? true) {
            Cache::put($cacheKey, $userDiscounts->toArray(), $this->config['cache']['ttl'] ?? 60);
        }

        return $this->filterEligibleDiscounts($userDiscounts->toArray(), $orderAmount);
    }

    /**
     * Apply discounts to an order amount
     */
    public function apply(int $userId, float $orderAmount, string $orderId = null, array $metadata = []): array
    {
        $eligibleDiscounts = $this->eligibleFor($userId, $orderAmount);
        
        if (empty($eligibleDiscounts)) {
            return [
                'original_amount' => $orderAmount,
                'discount_amount' => 0,
                'final_amount' => $orderAmount,
                'applied_discounts' => []
            ];
        }

        // Sort discounts by stacking order
        $sortedDiscounts = $this->sortDiscountsForStacking($eligibleDiscounts);

        $totalDiscountAmount = 0;
        $appliedDiscounts = [];
        $currentAmount = $orderAmount;

        DB::beginTransaction();
        try {
            foreach ($sortedDiscounts as $userDiscountData) {
                $userDiscount = UserDiscount::find($userDiscountData['id']);
                $discount = $userDiscount->discount;

                if (!$userDiscount->isValid() || $userDiscount->hasReachedUsageLimit()) {
                    continue;
                }

                if (!$discount->meetsMinimumOrderAmount($currentAmount)) {
                    continue;
                }

                $discountAmount = $discount->calculateDiscountAmount($currentAmount);
                
                if ($discountAmount <= 0) {
                    continue;
                }

                // Apply max percentage cap if configured
                $maxPercentageCap = $this->config['stacking']['max_percentage_cap'] ?? null;
                if ($maxPercentageCap && $discount->type === 'percentage') {
                    $maxAllowedDiscount = ($orderAmount * $maxPercentageCap) / 100;
                    if ($totalDiscountAmount + $discountAmount > $maxAllowedDiscount) {
                        $discountAmount = max(0, $maxAllowedDiscount - $totalDiscountAmount);
                    }
                }

                if ($discountAmount > 0) {
                    // Atomically increment usage count
                    $updated = DB::table('user_discounts')
                        ->where('id', $userDiscount->id)
                        ->where('usage_count', $userDiscount->usage_count)
                        ->update([
                            'usage_count' => $userDiscount->usage_count + 1,
                            'updated_at' => now()
                        ]);

                    if ($updated === 0) {
                        // Concurrency conflict, skip this discount
                        continue;
                    }

                    $totalDiscountAmount += $discountAmount;
                    $currentAmount -= $discountAmount;

                    $appliedDiscounts[] = [
                        'discount_id' => $discount->id,
                        'discount_code' => $discount->code,
                        'discount_name' => $discount->name,
                        'discount_amount' => $discountAmount,
                        'discount_type' => $discount->type,
                        'discount_value' => $discount->value
                    ];

                    // Create audit record
                    if ($this->config['audit']['enabled'] ?? true) {
                        DiscountAudit::createApplicationRecord(
                            $userId,
                            $discount->id,
                            $userDiscount->id,
                            $orderAmount,
                            $discountAmount,
                            $orderAmount - $totalDiscountAmount,
                            $orderId,
                            $metadata
                        );
                    }

                    // Fire event
                    Event::dispatch(new DiscountApplied(
                        $discount,
                        $userDiscount,
                        $userId,
                        $orderAmount,
                        $discountAmount,
                        $orderAmount - $totalDiscountAmount,
                        $orderId,
                        $metadata
                    ));
                }
            }

            DB::commit();

            // Clear cache
            $this->clearUserDiscountCache($userId);

            $finalAmount = $orderAmount - $totalDiscountAmount;

            return [
                'original_amount' => $orderAmount,
                'discount_amount' => $this->roundAmount($totalDiscountAmount),
                'final_amount' => $this->roundAmount($finalAmount),
                'applied_discounts' => $appliedDiscounts
            ];

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to apply discounts', [
                'user_id' => $userId,
                'order_amount' => $orderAmount,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Filter eligible discounts based on order amount
     */
    protected function filterEligibleDiscounts(array $userDiscounts, float $orderAmount): array
    {
        return array_filter($userDiscounts, function ($userDiscountData) use ($orderAmount) {
            $discount = $userDiscountData['discount'];
            return $discount['min_order_amount'] === null || $orderAmount >= $discount['min_order_amount'];
        });
    }

    /**
     * Sort discounts for stacking based on configuration
     */
    protected function sortDiscountsForStacking(array $discounts): array
    {
        $order = $this->config['stacking']['order'] ?? 'priority';

        switch ($order) {
            case 'priority':
                usort($discounts, function ($a, $b) {
                    return $b['discount']['priority'] <=> $a['discount']['priority'];
                });
                break;
            case 'value':
                usort($discounts, function ($a, $b) {
                    return $b['discount']['value'] <=> $a['discount']['value'];
                });
                break;
            case 'percentage_first':
                usort($discounts, function ($a, $b) {
                    if ($a['discount']['type'] === $b['discount']['type']) {
                        return $b['discount']['value'] <=> $a['discount']['value'];
                    }
                    return $a['discount']['type'] === 'percentage' ? -1 : 1;
                });
                break;
            case 'fixed_first':
                usort($discounts, function ($a, $b) {
                    if ($a['discount']['type'] === $b['discount']['type']) {
                        return $b['discount']['value'] <=> $a['discount']['value'];
                    }
                    return $a['discount']['type'] === 'fixed' ? -1 : 1;
                });
                break;
        }

        return $discounts;
    }

    /**
     * Round amount based on configuration
     */
    protected function roundAmount(float $amount): float
    {
        $rounding = $this->config['stacking']['rounding'] ?? 'nearest';
        $precision = $this->config['stacking']['rounding_precision'] ?? 2;

        switch ($rounding) {
            case 'up':
                return ceil($amount * pow(10, $precision)) / pow(10, $precision);
            case 'down':
                return floor($amount * pow(10, $precision)) / pow(10, $precision);
            case 'nearest':
                return round($amount, $precision);
            case 'none':
            default:
                return $amount;
        }
    }

    /**
     * Get cache key for user discounts
     */
    protected function getUserDiscountCacheKey(int $userId): string
    {
        $prefix = $this->config['cache']['prefix'] ?? 'discounts';
        return "{$prefix}:user:{$userId}:discounts";
    }

    /**
     * Clear user discount cache
     */
    protected function clearUserDiscountCache(int $userId): void
    {
        if ($this->config['cache']['enabled'] ?? true) {
            Cache::forget($this->getUserDiscountCacheKey($userId));
        }
    }
}
