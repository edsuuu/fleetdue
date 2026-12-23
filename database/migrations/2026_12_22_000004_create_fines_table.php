<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('rental_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('notice_number')->unique();
            $table->dateTime('infraction_at');
            $table->string('description');
            $table->unsignedInteger('amount_cents');
            $table->unsignedInteger('admin_fee_cents')->default(0);
            $table->date('due_on');
            $table->enum('status', ['pending', 'charged', 'paid'])->default('pending');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fines');
    }
};
