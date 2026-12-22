<?php

use App\Support\FacilityAccess;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds the facility-area permissions the dashboard checks (finance, accounting,
 * HR, commercial, schedule…) to the EXISTING permissions / permission_translations
 * tables. Roles are not created here: each company creates and names its own
 * roles and picks their permissions from the facility "roles & permissions" page.
 */
return new class extends Migration
{
    public function up(): void
    {
        FacilityAccess::ensureCatalog();
    }

    public function down(): void
    {
        // Reference data roles may already use; leave it in place.
    }
};
