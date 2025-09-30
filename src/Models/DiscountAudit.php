<?php

namespace LaravelDiscounts\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiscountAudit extends Model
{
    protected $fillable = [
        'user_id',
        'discount_id',
        'user_discount_id',
        'action',
        'original_amount',
        'discount_amount',
        'final_amount',
        'metadata',
        'order_id',
        'applied_at'
    ];

    protected $casts = [
        'original_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'final_amount' => 'decimal:2',
        'metadata' => 'array',
        'applied_at' => 'datetime'
    ];

    /**
     * Get the user for this audit record
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(config('discounts.user_model', 'App\Models\User'));
    }

    /**
     * Get the discount for this audit record
     */
    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    /**
     * Get the user discount for this audit record
     */
    public function userDiscount(): BelongsTo
    {
        return $this->belongsTo(UserDiscount::class);
    }

    /**
     * Create audit record for discount assignment
     */
    public static function createAssignmentRecord(int $userId, int $discountId, int $userDiscountId, array $metadata = []): self
    {
        return self::create([
            'user_id' => $userId,
            'discount_id' => $discountId,
            'user_discount_id' => $userDiscountId,
            'action' => 'assigned',
            'metadata' => $metadata
        ]);
    }

    /**
     * Create audit record for discount revocation
     */
    public static function createRevocationRecord(int $userId, int $discountId, int $userDiscountId, array $metadata = []): self
    {
        return self::create([
            'user_id' => $userId,
            'discount_id' => $discountId,
            'user_discount_id' => $userDiscountId,
            'action' => 'revoked',
            'metadata' => $metadata
        ]);
    }

    /**
     * Create audit record for discount application
     */
    public static function createApplicationRecord(
        int $userId,
        int $discountId,
        int $userDiscountId,
        float $originalAmount,
        float $discountAmount,
        float $finalAmount,
        string $orderId = null,
        array $metadata = []
    ): self {
        return self::create([
            'user_id' => $userId,
            'discount_id' => $discountId,
            'user_discount_id' => $userDiscountId,
            'action' => 'applied',
            'original_amount' => $originalAmount,
            'discount_amount' => $discountAmount,
            'final_amount' => $finalAmount,
            'order_id' => $orderId,
            'applied_at' => now(),
            'metadata' => $metadata
        ]);
    }
}
