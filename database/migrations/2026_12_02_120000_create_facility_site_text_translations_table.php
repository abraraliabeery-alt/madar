<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Editable headings of the company's public site, per language — the
 * translations table for the site texts of a facility (base table: facilities).
 * Empty columns fall back to the built-in wording.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facility_site_text_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('facility_id')->constrained('facilities')->cascadeOnDelete();
            $table->string('locale', 10)->index();
            $table->string('hero_title')->nullable();
            $table->text('hero_subtitle')->nullable();
            $table->string('works_title')->nullable();
            $table->text('works_subtitle')->nullable();
            $table->string('services_title')->nullable();
            $table->string('process_title')->nullable();
            $table->string('cta_title')->nullable();
            $table->text('cta_subtitle')->nullable();
            $table->string('contact_title')->nullable();
            $table->text('contact_subtitle')->nullable();
            $table->timestamps();
            $table->unique(['facility_id', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facility_site_text_translations');
    }
};
