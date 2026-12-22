<?php

namespace Tests\Feature;

use App\Models\PaymentCertificate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectsFinancialReportTest extends TestCase
{
    use RefreshDatabase;

    // التقرير المالي يعرض المشروع ويحتسب المحتجزات القائمة = محتجز - محرر
    public function test_financial_report_renders_with_retention_math(): void
    {
        $user = $this->makeFacilityUser();
        $facility = $user->facilities()->first();
        $project = $this->makeActiveProduct();
        // makeActiveProduct creates its own facility — re-point the project to ours
        $project->forceFill(['facility_id' => $facility->id, 'owner_user_id' => $user->id, 'parent_id' => null])->save();

        PaymentCertificate::create([
            'facility_id' => $facility->id,
            'product_id' => $project->id,
            'party' => 'client',
            'kind' => 'progress',
            'number' => 1,
            'cumulative_percent' => 40,
            'gross_to_date' => 400000,
            'gross_this' => 400000,
            'retention_amount' => 40000,
            'net_amount' => 360000,
            'status' => 'approved',
        ]);
        PaymentCertificate::create([
            'facility_id' => $facility->id,
            'product_id' => $project->id,
            'party' => 'client',
            'kind' => 'retention_release',
            'number' => 2,
            'cumulative_percent' => 40,
            'gross_to_date' => 0,
            'gross_this' => 0,
            'retention_amount' => 0,
            'net_amount' => 15000,
            'status' => 'approved',
        ]);

        $response = $this->actingAs($user)->get(route('facility.projects.financial'));

        $response->assertOk();
        // outstanding retention = 40000 - 15000 = 25000
        $response->assertSee('25,000.00');
        // certified 400,000 appears
        $response->assertSee('400,000.00');
    }
}
