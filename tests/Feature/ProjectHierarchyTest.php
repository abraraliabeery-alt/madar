<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\ChartOfAccount;
use App\Models\Facility;
use App\Models\NodeLevel;
use App\Models\Product;
use App\Models\ReUnit;
use App\Models\User;
use App\Services\ProjectHierarchyMigrator;
use App\Services\RealEstateCatalog;
use App\Services\RealEstateService;
use App\Support\NodeLevels;
use App\Support\ProductAttributes;
use App\Support\ProjectTree;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Company-defined levels of the project tree: isolation per company, the single definition of "project",
 * nodes in allowed places only, fields per level (lists included), units under any depth and old data brought in.
 */
class ProjectHierarchyTest extends TestCase
{
    use RefreshDatabase;

    private int $cityId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cityId = DB::table('cities')->insertGetId(['name' => 'الرياض', 'slug' => 'riyadh-' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function owner(): array
    {
        $user = $this->makeFacilityUser();
        $facility = $user->facilities()->firstOrFail();
        $facility->update(['owner_user_id' => $user->id]);

        return [$user, $facility];
    }

    private function level(Facility $facility, string $key): NodeLevel
    {
        NodeLevels::ensureFor($facility->id);

        return NodeLevel::forFacility($facility->id)->where('key', $key)->firstOrFail();
    }

    private function product(Facility $facility, array $attrs = [], string $title = 'عنصر'): Product
    {
        $p = new Product();
        $p->forceFill(array_merge(['facility_id' => $facility->id, 'city_id' => $this->cityId, 'is_active' => true], $attrs))->save();
        $p->translations()->create(['locale' => 'ar', 'title' => $title]);

        return $p;
    }

    private function names(string $ar, ?string $en = null): array
    {
        return array_values(array_filter([['locale' => 'ar', 'name' => $ar], $en ? ['locale' => 'en', 'name' => $en] : null]));
    }

    public function test_levels_crud_templates_and_isolation(): void
    {
        [$owner, $facility] = $this->owner();
        [$other, $otherFacility] = $this->owner();

        // First visit gives the company its default levels, as data it can change
        $this->actingAs($owner)->get(route('facility.node-levels.index'))->assertOk()->assertSee('عمارة')->assertSee('شقة');
        $building = $this->level($facility, 'building');
        $apartment = $this->level($facility, 'apartment');
        $this->assertTrue($this->level($facility, 'project')->is_project_root);
        $this->assertTrue($apartment->is_sellable);

        // A new level between building and apartment, named in two languages with the translations component
        $this->actingAs($owner)->post(route('facility.node-levels.store'), [
            'translations' => [['locale' => 'ar', 'name' => 'طابق', 'plural_name' => 'طوابق'], ['locale' => 'en', 'name' => 'Floor', 'plural_name' => 'Floors']],
            'parents' => [$building->id], 'children' => [$apartment->id], 'has_area' => 1, 'is_active' => 1, 'sort' => 25,
        ])->assertRedirect(route('facility.node-levels.index'));
        $floor = NodeLevel::forFacility($facility->id)->whereHas('translations', fn ($q) => $q->where('name', 'طابق'))->firstOrFail();
        $this->assertTrue($building->fresh()->allows($floor));
        $this->assertTrue($floor->allows($apartment));
        $this->assertSame('Floor', $floor->getTranslatedName('en'));
        $this->assertTrue($floor->has_area);

        $this->actingAs($owner)->put(route('facility.node-levels.update', $floor), [
            'translations' => [['locale' => 'ar', 'name' => 'دور', 'plural_name' => 'أدوار']], 'parents' => [$building->id], 'children' => [$apartment->id], 'is_active' => 1,
        ])->assertRedirect(route('facility.node-levels.index'));
        $this->assertSame('دور', $floor->fresh()->getTranslatedName('ar'));

        // Another company: never sees, edits, deletes or links this company's levels
        $this->actingAs($other)->get(route('facility.node-levels.index'))->assertOk()->assertDontSee('دور');
        $this->actingAs($other)->get(route('facility.node-levels.edit', $floor))->assertNotFound();
        $this->actingAs($other)->put(route('facility.node-levels.update', $floor), ['translations' => $this->names('مسروق')])->assertNotFound();
        $this->actingAs($other)->delete(route('facility.node-levels.destroy', $floor))->assertNotFound();
        $this->actingAs($other)->post(route('facility.node-levels.store'), ['translations' => $this->names('خاص'), 'children' => [$floor->id]])
            ->assertSessionHasErrors('children.0');
        $this->assertSame('دور', $floor->fresh()->getTranslatedName('ar'));

        // A level in use cannot be deleted; the last project level cannot be removed
        $this->product($facility, ['level_id' => $floor->id]);
        $this->actingAs($owner)->delete(route('facility.node-levels.destroy', $floor))->assertSessionHasErrors();
        $this->assertDatabaseHas('node_levels', ['id' => $floor->id]);
        $project = $this->level($facility, 'project');
        $this->actingAs($owner)->delete(route('facility.node-levels.destroy', $project))->assertSessionHasErrors();

        // Applying another template adds the missing levels only, keeping edited names
        $before = NodeLevel::forFacility($facility->id)->count();
        $this->actingAs($owner)->post(route('facility.node-levels.template'), ['template' => 'contractor'])->assertRedirect();
        $this->assertGreaterThan($before, NodeLevel::forFacility($facility->id)->count());
        $this->assertSame('دور', $floor->fresh()->getTranslatedName('ar'));
        $this->assertSame(0, NodeLevel::forFacility($otherFacility->id)->whereIn('key', ['phase', 'item'])->count());
    }

    public function test_scope_projects_keeps_the_old_meaning_and_follows_levels(): void
    {
        [, $facility] = $this->owner();
        $land = $this->level($facility, 'land');
        $projectLevel = $this->level($facility, 'project');
        $building = $this->level($facility, 'building');

        $legacyRoot = $this->product($facility);                                   // before levels: a root is a project
        $legacyChild = $this->product($facility, ['parent_id' => $legacyRoot->id]); // and a child is not
        $landNode = $this->product($facility, ['level_id' => $land->id]);           // a root that is not a project level
        $project = $this->product($facility, ['parent_id' => $landNode->id, 'level_id' => $projectLevel->id]); // a project under its land
        $buildingNode = $this->product($facility, ['parent_id' => $project->id, 'level_id' => $building->id]);

        $ids = Product::where('facility_id', $facility->id)->projects()->pluck('id')->sort()->values()->all();
        $this->assertSame([$legacyRoot->id, $project->id], $ids);
        $this->assertTrue($legacyRoot->isProject());
        $this->assertFalse($legacyChild->isProject());
        $this->assertFalse($landNode->isProject());
        $this->assertTrue($project->isProject());
        $this->assertSame($project->id, $buildingNode->projectRoot()->id);

        // Plain query builders (validation rules) use the same definition
        $raw = DB::table('products')->where('facility_id', $facility->id)->where(fn ($q) => Product::constrainToProjects($q))->pluck('id')->sort()->values()->all();
        $this->assertSame($ids, $raw);
        $this->assertSame($project->id, \App\Support\FacilityProjects::parseRef($facility, 'p:' . $project->id)['product_id']);
        $this->assertNull(\App\Support\FacilityProjects::parseRef($facility, 'p:' . $buildingNode->id)['product_id']);

        // The data migration gives legacy roots the project level without changing what counts as a project
        app(ProjectHierarchyMigrator::class)->run($facility->id);
        $this->assertSame($projectLevel->id, (int) $legacyRoot->fresh()->level_id);
        $this->assertSame($ids, Product::where('facility_id', $facility->id)->projects()->pluck('id')->sort()->values()->all());
    }

    public function test_nodes_go_only_where_the_company_allows_with_rollups_and_bulk(): void
    {
        [$owner, $facility] = $this->owner();
        [$other] = $this->owner();
        $project = $this->product($facility, [], 'برج النخيل');
        $building = $this->level($facility, 'building');
        $apartment = $this->level($facility, 'apartment');
        $room = $this->level($facility, 'room');

        $this->actingAs($owner)->get(route('facility.project-tree.show', $project))->assertOk()->assertSee('عمارة');
        $this->actingAs($owner)->get(route('facility.project-tree.create', [$project, 'parent_id' => $project->id, 'level_id' => $building->id]))->assertOk();

        $this->actingAs($owner)->post(route('facility.project-tree.store', $project), [
            'parent_id' => $project->id, 'level_id' => $building->id, 'translations' => [['locale' => 'ar', 'title' => 'عمارة A'], ['locale' => 'en', 'title' => 'Block A']],
        ])->assertRedirect();
        $block = Product::where('parent_id', $project->id)->where('level_id', $building->id)->firstOrFail();
        $this->assertSame('Block A', $block->getTranslatedTitle('en'));

        // A room may not sit directly under the project
        $this->actingAs($owner)->post(route('facility.project-tree.store', $project), [
            'parent_id' => $project->id, 'level_id' => $room->id, 'translations' => [['locale' => 'ar', 'title' => 'غرفة']],
        ])->assertSessionHasErrors('level_id');
        $this->assertSame(0, Product::where('level_id', $room->id)->count());

        // Area field on the apartment level; values roll up, finest grain first
        $area = Attribute::create(['facility_id' => $facility->id, 'entity_type' => 'product', 'level_id' => $apartment->id, 'type' => 'number', 'key' => 'area', 'is_active' => true, 'required' => false]);
        $area->translations()->create(['locale' => 'ar', 'name' => 'المساحة']);
        foreach ([['101', 120], ['102', 80.5]] as [$no, $m2]) {
            $this->actingAs($owner)->post(route('facility.project-tree.store', $project), [
                'parent_id' => $block->id, 'level_id' => $apartment->id, 'translations' => [['locale' => 'ar', 'title' => $no]],
                'attributes' => [['attribute_id' => $area->id, 'value' => (string) $m2]],
            ])->assertRedirect();
        }
        $apt = Product::where('parent_id', $block->id)->firstOrFail();
        $this->actingAs($owner)->post(route('facility.project-tree.store', $project), [
            'parent_id' => $apt->id, 'level_id' => $room->id, 'translations' => [['locale' => 'ar', 'title' => 'غرفة نوم']],
        ])->assertRedirect();

        $tree = ProjectTree::build($project->fresh());
        $this->assertSame(2, $tree['totals'][$project->id]['sellable']);
        $this->assertSame(2, $tree['totals'][$project->id]['available']);
        $this->assertEqualsWithDelta(200.5, $tree['totals'][$project->id]['area'], 0.001);
        $this->assertEqualsWithDelta(200.5, $tree['totals'][$block->id]['area'], 0.001);
        $this->assertSame(4, $tree['totals'][$project->id]['descendants']);

        // Bulk: two apartments under the block, named from the parent
        $this->actingAs($owner)->post(route('facility.project-tree.bulk', $project), [
            'parent_ids' => [$block->id], 'level_id' => $apartment->id, 'count' => 2, 'start' => 7, 'pad' => 2, 'pattern' => '{parent}-{n}',
        ])->assertRedirect();
        $this->assertTrue(Product::where('parent_id', $block->id)->whereHas('translations', fn ($q) => $q->where('title', 'عمارة A-08'))->exists());
        // ... and never a level the parent does not allow
        $this->actingAs($owner)->post(route('facility.project-tree.bulk', $project), [
            'parent_ids' => [$project->id], 'level_id' => $room->id, 'count' => 1,
        ])->assertSessionHasErrors('level_id');

        // Another company sees nothing and cannot attach to these nodes
        $this->actingAs($other)->get(route('facility.project-tree.show', $project))->assertNotFound();
        $this->actingAs($other)->post(route('facility.project-tree.store', $project), [
            'parent_id' => $block->id, 'level_id' => $apartment->id, 'translations' => [['locale' => 'ar', 'title' => 'x']],
        ])->assertNotFound();
        // A node of another project is not a valid parent inside this one
        $otherProject = $this->product($facility, [], 'مشروع آخر');
        $this->actingAs($owner)->post(route('facility.project-tree.store', $otherProject), [
            'parent_id' => $block->id, 'level_id' => $apartment->id, 'translations' => [['locale' => 'ar', 'title' => 'x']],
        ])->assertNotFound();

        // The product form can place a product in the tree too, under the same rules
        $this->actingAs($owner)->get(route('facility.products.create', ['parent_id' => $block->id, 'level_id' => $apartment->id]))->assertOk();
    }

    public function test_fields_per_level_with_lists_are_kept_typed(): void
    {
        [$owner, $facility] = $this->owner();
        [$other] = $this->owner();
        $apartment = $this->level($facility, 'apartment');
        $building = $this->level($facility, 'building');

        $this->actingAs($owner)->post(route('facility.attributes.store'), [
            'translations' => [['locale' => 'ar', 'name' => 'الإطلالة']], 'entity_type' => 'product', 'type' => 'select',
            'level_id' => $apartment->id, 'options' => "بحر\nحديقة",
        ])->assertRedirect();
        $view = Attribute::where('facility_id', $facility->id)->where('level_id', $apartment->id)->firstOrFail();
        $this->assertSame('select', $view->type);

        // The form API returns the level's fields with their options, and the filter screen lists them
        $json = $this->actingAs($owner)->getJson(route('facility.attributes.by-category', ['level_id' => $apartment->id]))->assertOk()->json('data');
        // Each option comes with its id (values are stored by option id) and its label in the reader's language
        $this->assertSame(['بحر', 'حديقة'], collect(collect($json)->firstWhere('id', $view->id)['options'])->pluck('label')->all());
        $this->assertNull(collect($this->actingAs($owner)->getJson(route('facility.attributes.by-category', ['level_id' => $building->id]))->json('data'))->firstWhere('id', $view->id));
        $this->actingAs($owner)->get(route('facility.attributes.index', ['level_id' => $apartment->id]))->assertOk()->assertSee('الإطلالة');
        // Another company cannot read fields through this company's level
        $this->actingAs($other)->getJson(route('facility.attributes.by-category', ['level_id' => $apartment->id]))->assertStatus(422);
        // nor give its own field a level of this company
        $this->actingAs($other)->post(route('facility.attributes.store'), [
            'translations' => [['locale' => 'ar', 'name' => 'x']], 'entity_type' => 'product', 'type' => 'text', 'level_id' => $apartment->id,
        ])->assertSessionHasErrors('level_id');

        // Values: the option is stored by id, read back as its label (pivot and helpers)
        $project = $this->product($facility);
        $b = $this->product($facility, ['parent_id' => $project->id, 'level_id' => $building->id]);
        $this->actingAs($owner)->post(route('facility.project-tree.store', $project), [
            'parent_id' => $b->id, 'level_id' => $apartment->id, 'translations' => [['locale' => 'ar', 'title' => '1']],
            'attributes' => [['attribute_id' => $view->id, 'value' => 'حديقة']],
        ])->assertRedirect();
        $apt = Product::where('parent_id', $b->id)->firstOrFail();
        $row = AttributeValue::where('entity_type', 'product')->where('entity_id', $apt->id)->where('attribute_id', $view->id)->firstOrFail();
        $this->assertSame($view->options->firstWhere('label', 'حديقة')->id, (int) $row->option_id);
        $this->assertSame('حديقة', ProductAttributes::values($apt)[$view->id]);
        $this->assertSame('حديقة', $apt->attributes()->first()->pivot->value);
        $this->assertSame(1, Product::query()->tap(fn ($q) => ProductAttributes::whereValue($q, $view->id, '=', 'حديقة'))->count());

        // Old code writing through the relation still stores typed values
        $num = Attribute::create(['facility_id' => $facility->id, 'entity_type' => 'product', 'type' => 'number', 'key' => 'rooms_n', 'is_active' => true, 'required' => false]);
        $apt->attributes()->attach($num->id, ['value' => '4']);
        $this->assertEquals(4, (float) AttributeValue::where('entity_id', $apt->id)->where('attribute_id', $num->id)->value('value_number'));
        $this->assertSame('4', $apt->fresh()->getAttributeValueByKey('rooms_n'));
        $this->assertSame(['value_text' => 'abc', 'value_number' => null, 'value_date' => null, 'value_bool' => null, 'option_id' => null], ProductAttributes::typedColumns('number', 'abc'));
        $this->assertSame('2026-01-31', ProductAttributes::typedColumns('date', '31/01/2026')['value_date']);
        $this->assertTrue(ProductAttributes::typedColumns('boolean', 'نعم')['value_bool']);
    }

    public function test_unit_sold_under_a_deep_node_and_costs_cover_every_depth(): void
    {
        [$owner, $facility] = $this->owner();
        $this->actingAs($owner);
        if (!ChartOfAccount::where('facility_id', $facility->id)->where('account_code', '1100')->exists()) {
            ChartOfAccount::createDefaultAccounts($facility->id, $owner->id);
        }
        $svc = app(RealEstateService::class);
        $p = $svc->createProject($facility->id, ['code' => 'DEEP-1', 'name' => 'مشروع عميق', 'estimated_total_cost' => 300000, 'city_id' => $this->cityId]);
        $root = $p->product;
        $building = $this->level($facility, 'building');
        $apartment = $this->level($facility, 'apartment');
        // The company adds its own level between building and apartment
        $floor = NodeLevel::create(['facility_id' => $facility->id, 'sort' => 25, 'is_active' => true]);
        $floor->translations()->create(['locale' => 'ar', 'name' => 'دور']);
        $building->children()->syncWithoutDetaching([$floor->id]);
        $floor->children()->syncWithoutDetaching([$apartment->id]);

        $tower = NodeLevels::ensureChildNode($root, $building, 'برج 1');
        $level3 = NodeLevels::ensureChildNode($tower, $floor, 'الدور 3');
        $this->assertArrayHasKey($level3->id, ProjectTree::placementsForUnits($root));

        $svc->addUnits($p, [['unit_number' => '301', 'area' => 100, 'price' => 500000], ['unit_number' => '302', 'area' => 200, 'price' => 900000]], $level3->id);
        $svc->addUnits($p, [['unit_number' => 'G1', 'area' => 100, 'price' => 400000]]); // directly under the project

        $u301 = ReUnit::where('product_id', $root->id)->whereHas('unitProduct.translations', fn ($q) => $q->where('title', '301'))->firstOrFail();
        $this->assertSame($level3->id, (int) $u301->unitProduct->parent_id);
        $this->assertSame($apartment->id, (int) $u301->unitProduct->level_id);
        $this->assertSame('برج 1', $u301->building);
        $this->assertSame('الدور 3', $u301->floor);
        $this->assertSame('برج 1 / الدور 3', $u301->path);

        // Costs spread over every unit of the project, whatever its depth
        $svc->allocate($p);
        $this->assertEqualsWithDelta(75000, (float) $u301->fresh()->allocated_cost, 0.01);
        $this->assertEqualsWithDelta(300000, (float) ReUnit::where('product_id', $root->id)->sum('allocated_cost'), 0.01);

        $sale = $svc->createSale($p, ['unit_id' => $u301->unit_product_id, 'buyer_name' => 'مشتر', 'sale_date' => '2026-03-01', 'down_payment' => 50000, 'installments_count' => 1]);
        $this->assertSame((int) $root->id, (int) $sale->product_id);
        $tree = ProjectTree::build($root->fresh());
        $this->assertSame(3, $tree['totals'][$root->id]['sellable']);
        $this->assertSame(2, $tree['totals'][$tower->id]['sellable']);

        // A unit can only go to a place of this project
        $elsewhere = $this->product($facility, [], 'مشروع آخر');
        $this->expectException(\DomainException::class);
        $svc->addUnits($p, [['unit_number' => 'X', 'area' => 1, 'price' => 1]], $elsewhere->id);
    }

    public function test_old_building_text_becomes_a_node_and_units_move_under_it(): void
    {
        [$owner, $facility] = $this->owner();
        $this->actingAs($owner);
        if (!ChartOfAccount::where('facility_id', $facility->id)->where('account_code', '1100')->exists()) {
            ChartOfAccount::createDefaultAccounts($facility->id, $owner->id);
        }
        $svc = app(RealEstateService::class);
        $p = $svc->createProject($facility->id, ['code' => 'OLD-1', 'name' => 'مشروع قديم', 'city_id' => $this->cityId]);
        $root = $p->product;

        // Data as it was: units directly under the project, their building kept as a text field, no levels
        $unitCategory = RealEstateCatalog::category(RealEstateCatalog::UNIT);
        $buildingField = Attribute::create(['category_id' => $unitCategory->id, 'facility_id' => null, 'entity_type' => 'product', 'key' => 'building', 'type' => 'text', 'is_active' => true, 'required' => false]);
        $units = [];
        foreach ([['B1', '1'], ['B1', '2'], ['B2', '1'], [null, '9']] as [$b, $no]) {
            $u = $this->product($facility, ['parent_id' => $root->id, 'category_id' => $unitCategory->id], ($b ? $b . '-' : '') . $no);
            $b && ProductAttributes::set($u, [$buildingField->id => $b]);
            ReUnit::create(['facility_id' => $facility->id, 'product_id' => $root->id, 'unit_product_id' => $u->id]);
            $units[] = $u;
        }
        Product::whereIn('id', collect($units)->pluck('id'))->update(['level_id' => null]);

        $out = app(ProjectHierarchyMigrator::class)->run($facility->id);
        $this->assertSame(2, $out['groups']);
        $this->assertSame(3, $out['moved']);

        $b1 = Product::where('parent_id', $root->id)->whereHas('translations', fn ($q) => $q->where('title', 'B1'))->firstOrFail();
        $this->assertSame(2, Product::where('parent_id', $b1->id)->count());
        $this->assertSame($root->id, (int) $units[3]->fresh()->parent_id); // no building: stays under the project
        $this->assertTrue((bool) NodeLevel::find($units[0]->fresh()->level_id)?->is_sellable);
        $this->assertSame(0, AttributeValue::where('attribute_id', $buildingField->id)->count());
        $this->assertSame('B1', ReUnit::where('unit_product_id', $units[0]->id)->first()->building);
        $this->assertSame((int) $root->id, (int) ReUnit::where('unit_product_id', $units[0]->id)->value('product_id'));

        // Running it again changes nothing
        $again = app(ProjectHierarchyMigrator::class)->run($facility->id);
        $this->assertSame(0, $again['groups'] + $again['moved']);
    }
}
