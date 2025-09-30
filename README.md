# Laravel Discounts Package

A comprehensive Laravel package for user-level discounts with deterministic stacking and automated testing.

## Features

- **User-level discount assignments** with usage tracking
- **Deterministic stacking** with configurable order and caps
- **Concurrency-safe** discount application
- **Comprehensive audit logging** for all discount operations
- **Event-driven architecture** with Laravel events
- **Full test coverage** with unit and feature tests
- **Configurable behavior** for stacking, rounding, and limits

## Installation

### Via Composer

```bash
composer require laravel/discounts
```

### Manual Installation

1. Copy the package to your `packages` directory
2. Add to your `composer.json`:

```json
{
    "autoload": {
        "psr-4": {
            "LaravelDiscounts\\": "packages/laravel-discounts/src/"
        }
    }
}
```

3. Run `composer dump-autoload`

## Setup

### 1. Publish Configuration

```bash
php artisan vendor:publish --provider="LaravelDiscounts\DiscountServiceProvider" --tag="discounts-config"
```

### 2. Publish Migrations

```bash
php artisan vendor:publish --provider="LaravelDiscounts\DiscountServiceProvider" --tag="discounts-migrations"
```

### 3. Run Migrations

```bash
php artisan migrate
```

### 4. Configure User Model

Update your `config/discounts.php`:

```php
'user_model' => 'App\Models\User', // Your user model class
```

## Usage

### Basic Operations

```php
use LaravelDiscounts\Services\DiscountService;

$discountService = app(DiscountService::class);

// Assign a discount to a user
$userDiscount = $discountService->assign($userId, $discountId);

// Revoke a discount from a user
$discountService->revoke($userId, $discountId);

// Get eligible discounts for a user
$eligibleDiscounts = $discountService->eligibleFor($userId, $orderAmount);

// Apply discounts to an order
$result = $discountService->apply($userId, $orderAmount, $orderId);
```

### Creating Discounts

```php
use LaravelDiscounts\Models\Discount;

$discount = Discount::create([
    'code' => 'WELCOME10',
    'name' => 'Welcome Discount',
    'description' => '10% off for new users',
    'type' => 'percentage', // or 'fixed'
    'value' => 10.0,
    'min_order_amount' => 50.0,
    'max_discount_amount' => 20.0,
    'max_usage_per_user' => 1,
    'is_active' => true,
    'priority' => 1
]);
```

### Applying Discounts

```php
$result = $discountService->apply($userId, 100.0, 'ORDER-12345');

// Result structure:
[
    'original_amount' => 100.0,
    'discount_amount' => 10.0,
    'final_amount' => 90.0,
    'applied_discounts' => [
        [
            'discount_id' => 1,
            'discount_code' => 'WELCOME10',
            'discount_name' => 'Welcome Discount',
            'discount_amount' => 10.0,
            'discount_type' => 'percentage',
            'discount_value' => 10.0
        ]
    ]
]
```

## Configuration

### Stacking Configuration

```php
// config/discounts.php
'stacking' => [
    'order' => 'priority', // priority, value, percentage_first, fixed_first
    'max_percentage_cap' => 50.0, // Maximum percentage discount
    'rounding' => 'nearest', // up, down, nearest, none
    'rounding_precision' => 2
],
```

### Concurrency Configuration

```php
'concurrency' => [
    'lock_timeout' => 30, // seconds
    'retry_attempts' => 3
],
```

### Cache Configuration

```php
'cache' => [
    'enabled' => true,
    'ttl' => 60, // minutes
    'prefix' => 'discounts'
],
```

## Events

The package fires the following events:

- `DiscountAssigned` - When a discount is assigned to a user
- `DiscountRevoked` - When a discount is revoked from a user
- `DiscountApplied` - When a discount is applied to an order

```php
use LaravelDiscounts\Events\DiscountApplied;

Event::listen(DiscountApplied::class, function ($event) {
    // Handle discount application
    Log::info('Discount applied', [
        'user_id' => $event->userId,
        'discount_code' => $event->discount->code,
        'amount' => $event->discountAmount
    ]);
});
```

## Audit Logging

All discount operations are automatically logged to the `discount_audits` table:

- **assigned** - Discount assigned to user
- **revoked** - Discount revoked from user
- **applied** - Discount applied to order
- **expired** - Discount expired
- **usage_cap_reached** - User reached usage limit

## Testing

### Run Tests

```bash
# Run all tests
./vendor/bin/phpunit

# Run unit tests only
./vendor/bin/phpunit tests/Unit

# Run feature tests only
./vendor/bin/phpunit tests/Feature
```

### Test Coverage

The package includes comprehensive tests covering:

- Discount assignment and revocation
- Eligibility checking
- Discount application with various scenarios
- Concurrency safety
- Stacking behavior
- Usage cap enforcement
- Event firing
- Audit logging

## Business Rules

### Discount Validity

- Discount must be active (`is_active = true`)
- Discount must not be expired (`expires_at` check)
- Discount must not have reached global usage limit
- User must not have reached per-user usage limit

### Stacking Rules

- Discounts are applied in configurable order (priority, value, type)
- Maximum percentage cap can be set to prevent excessive discounting
- Fixed and percentage discounts can be mixed
- Each discount is applied to the remaining order amount

### Concurrency Safety

- Usage counts are incremented atomically
- Concurrent applications are handled safely
- Failed applications due to concurrency don't corrupt data

## API Reference

### DiscountService Methods

- `assign(int $userId, int $discountId, array $metadata = [])` - Assign discount to user
- `revoke(int $userId, int $discountId, array $metadata = [])` - Revoke discount from user
- `eligibleFor(int $userId, float $orderAmount = 0)` - Get eligible discounts
- `apply(int $userId, float $orderAmount, string $orderId = null, array $metadata = [])` - Apply discounts

### Model Relationships

- `Discount` has many `UserDiscount`
- `Discount` has many `DiscountAudit`
- `UserDiscount` belongs to `User` and `Discount`
- `DiscountAudit` belongs to `User`, `Discount`, and `UserDiscount`

## License

MIT License. See LICENSE file for details.

## Contributing

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Add tests for new functionality
5. Ensure all tests pass
6. Submit a pull request

## Support

For issues and questions, please open an issue on the GitHub repository.
