<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extra views of each employee's face that the kiosk learns after very sure
 * recognitions (see FaceMatcher::LEARN_*): a JSON list of descriptors.
 * Cleared whenever the face is registered again or removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->longText('face_samples')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('face_samples');
        });
    }
};
