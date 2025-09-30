<?php

namespace LaravelDiscounts\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use LaravelDiscounts\Models\Discount;
use LaravelDiscounts\Models\UserDiscount;

class DiscountAssigned
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Discount $discount,
        public UserDiscount $userDiscount,
        public int $userId,
        public array $metadata = []
    ) {}
}
