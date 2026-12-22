<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * font_family was an enum of six Latin fonts; the site now also offers Arabic
 * fonts (Tajawal, Cairo, Almarai, IBM Plex Sans Arabic, Readex Pro, El Messiri).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE facilities MODIFY font_family VARCHAR(40) NOT NULL DEFAULT 'figtree'");
    }

    public function down(): void
    {
        DB::statement("UPDATE facilities SET font_family = 'figtree' WHERE font_family NOT IN ('figtree','inter','poppins','roboto','open-sans','lato')");
        DB::statement("ALTER TABLE facilities MODIFY font_family ENUM('figtree','inter','poppins','roboto','open-sans','lato') NOT NULL DEFAULT 'figtree'");
    }
};
