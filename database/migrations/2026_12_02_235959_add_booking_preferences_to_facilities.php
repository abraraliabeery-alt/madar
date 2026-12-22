<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->string('notification_email')->nullable();
            $table->unsignedInteger('booking_advance_days')->nullable();
            $table->unsignedInteger('max_booking_duration')->nullable();
            $table->boolean('auto_approve_bookings')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->dropColumn(['notification_email', 'booking_advance_days', 'max_booking_duration', 'auto_approve_bookings']);
        });
    }
};
