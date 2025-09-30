<?php

namespace LaravelDiscounts\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Carbon\Carbon;

class UserDiscount extends Model
{
    protected $fillable = [
        'user_id',
        'discount_id',
        'assigned_at',
        'expires_at',
        'is_active',
        'usage_count',
        'max_usage'
    ];

    protected $casts = [
        'assigned_at' => 'datetime',
        'expires_at' => 'datetime',
        'is_active' => 'boolean',
        'usage_count' => 'integer',
        'max_usage' => 'integer'
    ];

    /**
     * Get the user that owns this discount assignment
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(config('discounts.user_model', 'App\Models\User'));
    }

    /**
     * Get the discount for this assignment
     */
    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    /**
     * Get all audit records for this user discount
     */
    public function audits(): HasMany
    {
        return $this->hasMany(DiscountAudit::class);
    }

    /**
     * Check if this user discount is currently valid
     */
    public function isValid(): bool
    {
        if (!$this->is_active) {
            return false;
        }

        $now = Carbon::now();

        if ($this->expires_at && $now->gt($this->expires_at)) {
            return false;
        }

        if ($this->usage_count >= $this->max_usage) {
            return false;
        }

        return $this->discount->isValid();
    }

    /**
     * Check if user has reached usage limit
     */
    public function hasReachedUsageLimit(): bool
    {
        return $this->usage_count >= $this->max_usage;
    }

    /**
     * Increment usage count atomically
     */
    public function incrementUsage(): bool
    {
        return $this->increment('usage_count') > 0;
    }

    /**
     * Check if this user discount is expired
     */
    public function isExpired(): bool
    {
        if (!$this->expires_at) {
            return false;
        }

        return Carbon::now()->gt($this->expires_at);
    }
}
