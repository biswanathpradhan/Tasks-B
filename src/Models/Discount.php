<?php

namespace LaravelDiscounts\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Carbon\Carbon;

class Discount extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'type',
        'value',
        'min_order_amount',
        'max_discount_amount',
        'max_usage_count',
        'max_usage_per_user',
        'starts_at',
        'expires_at',
        'is_active',
        'stacking_rules',
        'priority'
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'min_order_amount' => 'decimal:2',
        'max_discount_amount' => 'decimal:2',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'is_active' => 'boolean',
        'stacking_rules' => 'array',
        'priority' => 'integer'
    ];

    /**
     * Get all user discounts for this discount
     */
    public function userDiscounts(): HasMany
    {
        return $this->hasMany(UserDiscount::class);
    }

    /**
     * Get all audit records for this discount
     */
    public function audits(): HasMany
    {
        return $this->hasMany(DiscountAudit::class);
    }

    /**
     * Check if discount is currently valid
     */
    public function isValid(): bool
    {
        if (!$this->is_active) {
            return false;
        }

        $now = Carbon::now();

        if ($this->starts_at && $now->lt($this->starts_at)) {
            return false;
        }

        if ($this->expires_at && $now->gt($this->expires_at)) {
            return false;
        }

        return true;
    }

    /**
     * Check if discount has reached global usage limit
     */
    public function hasReachedGlobalUsageLimit(): bool
    {
        if (!$this->max_usage_count) {
            return false;
        }

        $totalUsage = $this->audits()
            ->where('action', 'applied')
            ->count();

        return $totalUsage >= $this->max_usage_count;
    }

    /**
     * Check if user has reached their usage limit for this discount
     */
    public function hasReachedUserUsageLimit(int $userId): bool
    {
        $userDiscount = $this->userDiscounts()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->first();

        if (!$userDiscount) {
            return false;
        }

        return $userDiscount->usage_count >= $userDiscount->max_usage;
    }

    /**
     * Calculate discount amount for given order amount
     */
    public function calculateDiscountAmount(float $orderAmount): float
    {
        if ($this->type === 'percentage') {
            $discountAmount = ($orderAmount * $this->value) / 100;
        } else {
            $discountAmount = $this->value;
        }

        // Apply max discount amount limit
        if ($this->max_discount_amount && $discountAmount > $this->max_discount_amount) {
            $discountAmount = $this->max_discount_amount;
        }

        return max(0, $discountAmount);
    }

    /**
     * Check if order amount meets minimum requirement
     */
    public function meetsMinimumOrderAmount(float $orderAmount): bool
    {
        if (!$this->min_order_amount) {
            return true;
        }

        return $orderAmount >= $this->min_order_amount;
    }
}
