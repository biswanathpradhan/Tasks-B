<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('discount_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('discount_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_discount_id')->nullable()->constrained()->onDelete('set null');
            $table->enum('action', ['assigned', 'revoked', 'applied', 'expired', 'usage_cap_reached']);
            $table->decimal('original_amount', 10, 2)->nullable();
            $table->decimal('discount_amount', 10, 2)->nullable();
            $table->decimal('final_amount', 10, 2)->nullable();
            $table->json('metadata')->nullable();
            $table->string('order_id')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
            
            $table->index(['user_id', 'action']);
            $table->index(['discount_id', 'action']);
            $table->index('applied_at');
            $table->index('order_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('discount_audits');
    }
};
