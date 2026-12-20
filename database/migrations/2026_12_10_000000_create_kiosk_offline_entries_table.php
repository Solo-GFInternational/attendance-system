<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sign-ins etc. made on a tablet while it was offline, as received when
 * it reconnected. Kept so admins can see what was recorded late and fix
 * anything that could not be recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kiosk_offline_entries', function (Blueprint $table) {
            $table->id();

            // Made on the tablet; stops one entry being recorded twice.
            $table->string('uuid', 64)->unique();

            // Plain columns, no foreign keys: this is a log, and SQL Server
            // refuses two "set null on delete" paths that both lead to sites.
            $table->unsignedBigInteger('site_id')->nullable()->index();

            // Who the tablet thought it was, and who the server confirmed.
            $table->unsignedBigInteger('claimed_employee_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable()->index();

            $table->string('action', 20); // sign_in, going_out, returning, sign_out
            $table->string('reason')->nullable();

            $table->dateTime('occurred_at'); // on the tablet
            $table->dateTime('received_at'); // by the server

            $table->string('result', 20); // recorded, rejected
            $table->string('message')->nullable();

            $table->timestamps();

            $table->index(['result', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kiosk_offline_entries');
    }
};
