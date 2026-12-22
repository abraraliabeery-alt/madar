<?php

namespace Tests\Feature;

use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Contract;
use App\Support\CustomFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CustomFieldsTest extends TestCase
{
    use RefreshDatabase;

    private function contractFor($facilityUser): Contract
    {
        $facility = $facilityUser->facilities()->first();
        $client = $this->makeUser('client');
        $cityId = \Illuminate\Support\Facades\DB::table('cities')->insertGetId(['name' => 'c' . uniqid(), 'slug' => 'c' . uniqid(), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $product = new \App\Models\Product();
        $product->forceFill(['facility_id' => $facility->id, 'owner_user_id' => $facilityUser->id, 'city_id' => $cityId, 'is_active' => true, 'is_verified' => true])->save();
        $contract = new Contract();
        $contract->forceFill([
            'product_id' => $product->id, 'contract_type' => 'rent', 'owner_id' => $facilityUser->id, 'user_id' => $client->id,
            'facility_id' => $facility->id, 'status' => 'active', 'total_amount' => 1000,
        ]);
        $contract->save();

        return $contract;
    }

    private function field($facilityUser, string $name, string $type, array $extra = [], string $entity = 'contract'): Attribute
    {
        $a = Attribute::create(array_merge([
            'facility_id' => $facilityUser->facilities()->first()->id, 'entity_type' => $entity,
            'type' => $type, 'required' => false, 'is_active' => true,
        ], $extra));
        $a->translations()->create(['locale' => app()->getLocale(), 'name' => $name]);

        return $a;
    }

    private function request(array $cf): Request
    {
        return Request::create('/x', 'POST', ['cf' => $cf]);
    }

    public function test_each_type_is_stored_in_its_own_typed_column(): void
    {
        $user = $this->makeFacilityUser();
        $contract = $this->contractFor($user);
        $text = $this->field($user, 'ملاحظة', 'text');
        $num = $this->field($user, 'عدد الملاحق', 'number');
        $date = $this->field($user, 'تاريخ الاستلام', 'date');
        $bool = $this->field($user, 'مضمون', 'boolean');
        $sel = $this->field($user, 'الفئة', 'select');
        $opt = $sel->options()->create(['label' => 'ذهبي', 'sort' => 0]);

        CustomFields::save($contract, [$text->id => 'نص', $num->id => '12.5', $date->id => '2026-12-31', $bool->id => '0', $sel->id => (string) $opt->id]);

        $v = CustomFields::values($contract);
        $this->assertSame('نص', $v[$text->id]->value_text);
        $this->assertEquals(12.5, $v[$num->id]->value_number);
        $this->assertSame('2026-12-31', $v[$date->id]->value_date->toDateString());
        $this->assertFalse($v[$bool->id]->value_bool);
        $this->assertSame($opt->id, $v[$sel->id]->option_id);
        $this->assertSame('ذهبي', $v[$sel->id]->display());
        $this->assertNull($v[$num->id]->value_text);

        // overwrite keeps one row per field; empty clears it
        CustomFields::save($contract, [$num->id => '3', $text->id => '']);
        $this->assertSame(4, AttributeValue::count());
        $this->assertEquals(3, CustomFields::values($contract)[$num->id]->value_number);
        $this->assertArrayNotHasKey($text->id, CustomFields::values($contract)->all());
    }

    public function test_validation_enforces_required_range_date_and_option_membership(): void
    {
        $user = $this->makeFacilityUser();
        $facilityId = $user->facilities()->first()->id;
        $req = $this->field($user, 'إلزامي', 'text', ['required' => true]);
        $num = $this->field($user, 'نسبة', 'number', ['min_value' => 0, 'max_value' => 100]);
        $date = $this->field($user, 'تاريخ', 'date');
        $sel = $this->field($user, 'اختيار', 'select');
        $sel->options()->create(['label' => 'أ']);
        $stranger = $this->field($user, 'غريب', 'select');
        $foreignOption = $stranger->options()->create(['label' => 'ب']);

        $bad = fn (array $cf) => $this->errorsOf(fn () => CustomFields::validate($this->request($cf), 'contract', $facilityId));

        $this->assertArrayHasKey('cf.' . $req->id, $bad([]));
        $this->assertArrayHasKey('cf.' . $num->id, $bad([$req->id => 'x', $num->id => '101']));
        $this->assertArrayHasKey('cf.' . $num->id, $bad([$req->id => 'x', $num->id => '-1']));
        $this->assertArrayHasKey('cf.' . $num->id, $bad([$req->id => 'x', $num->id => 'abc']));
        $this->assertArrayHasKey('cf.' . $date->id, $bad([$req->id => 'x', $date->id => 'not-a-date']));
        $this->assertArrayHasKey('cf.' . $sel->id, $bad([$req->id => 'x', $sel->id => (string) $foreignOption->id]));
        $this->assertSame([], $bad([$req->id => 'x', $num->id => '50', $date->id => '2026-01-01', $sel->id => (string) $sel->options()->first()->id]));
    }

    private function errorsOf(callable $fn): array
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            return $e->errors();
        }

        return [];
    }

    public function test_other_facilitys_fields_are_never_offered_or_written(): void
    {
        $mine = $this->makeFacilityUser();
        $other = $this->makeFacilityUser();
        $contract = $this->contractFor($mine);
        $own = $this->field($mine, 'خاص بي', 'text');
        $foreign = $this->field($other, 'خاص بالغير', 'text');

        $this->assertSame([$own->id], CustomFields::fields('contract', $mine->facilities()->first()->id)->pluck('id')->all());

        CustomFields::save($contract, [$own->id => 'ok', $foreign->id => 'injected']);
        $this->assertSame(1, AttributeValue::count());
        $this->assertSame(0, AttributeValue::where('attribute_id', $foreign->id)->count());
    }

    public function test_deleting_the_record_removes_its_values(): void
    {
        $user = $this->makeFacilityUser();
        $contract = $this->contractFor($user);
        $f = $this->field($user, 'ملاحظة', 'text');
        CustomFields::save($contract, [$f->id => 'x']);
        $this->assertSame(1, AttributeValue::count());

        $contract->delete();
        $this->assertSame(0, AttributeValue::count());
    }

    public function test_management_page_creates_select_with_options_and_guards_data(): void
    {
        $user = $this->makeFacilityUser();
        $facilityId = $user->facilities()->first()->id;

        $this->actingAs($user)->post(route('facility.attributes.store'), ['name' => 'فئة', 'entity_type' => 'contract', 'type' => 'select'])
            ->assertSessionHasErrors('options');

        $this->actingAs($user)->post(route('facility.attributes.store'), [
            'name' => 'فئة', 'entity_type' => 'contract', 'type' => 'select', 'options' => "ذهبي\nفضي\nذهبي\n",
        ])->assertRedirect(route('facility.attributes.index'));
        $a = Attribute::where('facility_id', $facilityId)->where('entity_type', 'contract')->firstOrFail();
        $this->assertSame(['ذهبي', 'فضي'], $a->options->pluck('label')->all());

        // lists are offered for property / project fields too (values are kept typed, by option)
        $this->actingAs($user)->post(route('facility.attributes.store'), ['name' => 'س', 'entity_type' => 'product', 'type' => 'select', 'options' => 'x'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['x'], Attribute::where('facility_id', $facilityId)->where('entity_type', 'product')->firstOrFail()->options->pluck('label')->all());
        // unknown record type is refused
        $this->actingAs($user)->post(route('facility.attributes.store'), ['name' => 'س', 'entity_type' => 'invoice_nope', 'type' => 'text'])
            ->assertSessionHasErrors('entity_type');

        // record data, then: type is locked, deletion refused, removing an unused option keeps the used one
        $contract = $this->contractFor($user);
        $used = $a->options->firstWhere('label', 'ذهبي');
        CustomFields::save($contract, [$a->id => (string) $used->id]);
        $this->actingAs($user)->put(route('facility.attributes.update', $a), ['name' => 'فئة', 'type' => 'text'])->assertSessionHasErrors('type');
        $this->actingAs($user)->delete(route('facility.attributes.destroy', $a))->assertSessionHasErrors();
        $this->actingAs($user)->put(route('facility.attributes.update', $a), ['name' => 'فئة', 'type' => 'select', 'options' => "ذهبي\nبرونزي"])->assertSessionHasNoErrors();
        $this->assertSame(['ذهبي', 'برونزي'], $a->fresh()->options->pluck('label')->all());
        $this->assertSame($used->id, CustomFields::values($contract)[$a->id]->option_id);
    }

    public function test_duplicate_options_keep_translations_aligned_and_used_choices_intact(): void
    {
        $user = $this->makeFacilityUser();
        $contract = $this->contractFor($user);
        $data = ['name' => 'فئة', 'entity_type' => 'contract', 'type' => 'select', 'option_translations' => [
            ['locale' => 'ar', 'options' => "ذهبي\n ذهبي \nفضي"],
            ['locale' => 'en', 'options' => "Gold\nGold\nSilver"],
        ]];
        $this->actingAs($user)->post(route('facility.attributes.store'), $data)->assertSessionHasNoErrors();
        $field = Attribute::where('facility_id', $contract->facility_id)->where('entity_type', 'contract')->sole();
        $labels = fn () => $field->fresh()->options->map(fn ($o) => $o->labelIn('en', false))->all();
        $this->assertSame(['Gold', 'Silver'], $labels());
        $silver = $field->options->last()->id;
        CustomFields::save($contract, [$field->id => (string) $silver]);
        $url = route('facility.attributes.update', $field);
        $this->put($url, $data)->assertSessionHasNoErrors();
        $this->assertSame(['Gold', 'Silver'], $labels());
        $data['option_translations'][1]['options'] = "Gold\nOther\nSilver";
        $this->put($url, $data)->assertSessionHasErrors('options');
        $this->put($url, ['name' => 'فئة', 'type' => 'select', 'options' => 'ذهبي'])->assertSessionHasErrors('options');
        $this->assertSame(['Gold', 'Silver'], $labels());
        $this->assertSame($silver, CustomFields::values($contract)[$field->id]->option_id);
    }

    public function test_contract_update_validates_and_saves_custom_fields_through_the_real_controller(): void
    {
        $user = $this->makeFacilityUser();
        $contract = $this->contractFor($user);
        $n = $this->field($user, 'نسبة', 'number', ['min_value' => 0, 'max_value' => 100, 'required' => true]);
        $base = ['owner_id' => $user->id, 'product_id' => $contract->product_id, 'user_id' => $contract->user_id, 'contract_type' => 'rent', 'start_date' => '2026-01-01', 'total_amount' => 1000];

        $this->actingAs($user)->put(route('facility.contracts.update', $contract), $base + ['cf' => [$n->id => '500']])
            ->assertSessionHasErrors('cf.' . $n->id);
        $this->assertSame(0, AttributeValue::count());

        $this->actingAs($user)->put(route('facility.contracts.update', $contract), $base + ['cf' => [$n->id => '42']])
            ->assertSessionHasNoErrors();
        $this->assertEquals(42, CustomFields::values($contract)[$n->id]->value_number);
    }

    public function test_contract_list_filters_by_each_field_type_and_shows_list_columns(): void
    {
        $user = $this->makeFacilityUser();
        $note = $this->field($user, 'مرجع داخلي', 'text');
        $pct = $this->field($user, 'نسبة الإنجاز', 'number', ['show_in_card' => true]);
        $due = $this->field($user, 'تاريخ التسليم', 'date');
        $ok = $this->field($user, 'معتمد', 'boolean');
        $tier = $this->field($user, 'الفئة', 'select');
        $gold = $tier->options()->create(['label' => 'ذهبي']);
        $silver = $tier->options()->create(['label' => 'فضي']);

        $a = $this->contractFor($user);
        $b = $this->contractFor($user);
        $c = $this->contractFor($user);
        CustomFields::save($a, [$note->id => 'REF-ALPHA', $pct->id => '10', $due->id => '2026-01-10', $ok->id => '1', $tier->id => (string) $gold->id]);
        CustomFields::save($b, [$note->id => 'REF-BETA', $pct->id => '55', $due->id => '2026-06-10', $ok->id => '0', $tier->id => (string) $silver->id]);
        CustomFields::save($c, [$note->id => '100%_x', $pct->id => '90']);

        $ids = fn (array $cff) => $this->actingAs($user)->get(route('facility.contracts.index', ['cff' => $cff]))
            ->assertOk()->viewData('contracts')->pluck('id')->sort()->values()->all();

        $this->assertSame([$a->id], $ids([$note->id => 'ALPHA']));
        $this->assertSame([$c->id], $ids([$note->id => '100%']));            // LIKE wildcards are escaped
        $this->assertSame([$b->id, $c->id], $ids([$pct->id => ['min' => '50']]));
        $this->assertSame([$b->id], $ids([$pct->id => ['min' => '50', 'max' => '60']]));
        $this->assertSame([$a->id], $ids([$due->id => ['from' => '2026-01-01', 'to' => '2026-02-01']]));
        $this->assertSame([$a->id], $ids([$ok->id => '1']));
        $this->assertSame([$b->id], $ids([$ok->id => '0']));
        $this->assertSame([$b->id], $ids([$tier->id => (string) $silver->id]));
        $this->assertSame([$a->id], $ids([$tier->id => (string) $gold->id, $ok->id => '1']));   // filters combine (AND)
        $this->assertSame([], $ids([$tier->id => (string) $gold->id, $ok->id => '0']));

        // blank / malformed filters are ignored, not an error
        $this->assertSame([$a->id, $b->id, $c->id], $ids([$pct->id => ['min' => 'abc'], $due->id => ['from' => 'zzz'], $note->id => '', 999999 => 'x']));
        $this->actingAs($user)->get(route('facility.contracts.index', ['cff' => 'garbage']))->assertOk();

        // a column flagged "show in list" is rendered with each contract's value
        $this->actingAs($user)->get(route('facility.contracts.index'))->assertOk()->assertSee('نسبة الإنجاز')->assertSeeInOrder(['10', '55', '90'], false);
    }

    public function test_list_filters_never_match_another_facilitys_data(): void
    {
        $mine = $this->makeFacilityUser();
        $other = $this->makeFacilityUser();
        $myField = $this->field($mine, 'مرجع', 'text');
        $theirField = $this->field($other, 'مرجع', 'text');
        $mineContract = $this->contractFor($mine);
        $theirContract = $this->contractFor($other);
        CustomFields::save($mineContract, [$myField->id => 'SHARED']);
        CustomFields::save($theirContract, [$theirField->id => 'SHARED']);

        $ids = $this->actingAs($mine)->get(route('facility.contracts.index', ['cff' => [$myField->id => 'SHARED', $theirField->id => 'SHARED']]))
            ->assertOk()->viewData('contracts')->pluck('id')->all();
        $this->assertSame([$mineContract->id], $ids);
    }

    public function test_purchase_orders_are_flexible_create_filter_list_and_edit_later(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\CheckPermission::class);
        $user = $this->makeFacilityUser();
        $other = $this->makeFacilityUser();
        $site = $this->field($user, 'رقم الطلب الداخلي', 'text', ['required' => true], 'purchase_order');
        $prio = $this->field($user, 'الأولوية', 'select', ['show_in_card' => true], 'purchase_order');
        $high = $prio->options()->create(['label' => 'عاجل']);
        $low = $prio->options()->create(['label' => 'عادي']);
        $this->field($other, 'حقل غيري', 'text', [], 'purchase_order');

        $order = ['title' => 'أسمنت', 'items' => [['description' => 'أسمنت', 'quantity' => 10, 'unit_price' => 20]]];

        // required field enforced on create; nothing is created
        $this->actingAs($user)->post(route('facility.procurement.store'), $order + ['cf' => [$prio->id => (string) $high->id]])
            ->assertSessionHasErrors('cf.' . $site->id);
        $this->assertSame(0, \App\Models\PurchaseOrder::count());

        $this->actingAs($user)->post(route('facility.procurement.store'), $order + ['cf' => [$site->id => 'REQ-1', $prio->id => (string) $high->id]]);
        $this->actingAs($user)->post(route('facility.procurement.store'), ['title' => 'حديد'] + $order + ['cf' => [$site->id => 'REQ-2', $prio->id => (string) $low->id]]);
        $po1 = \App\Models\PurchaseOrder::orderBy('id')->first();
        $po2 = \App\Models\PurchaseOrder::orderByDesc('id')->first();
        $this->assertSame('REQ-1', CustomFields::values($po1)[$site->id]->value_text);

        $ids = fn (array $cff) => $this->actingAs($user)->get(route('facility.procurement.index', ['cff' => $cff]))
            ->assertOk()->viewData('orders')->pluck('id')->all();
        $this->assertSame([$po2->id], $ids([$prio->id => (string) $low->id]));
        $this->assertSame([$po1->id], $ids([$site->id => 'REQ-1']));
        $this->actingAs($user)->get(route('facility.procurement.index'))->assertOk()->assertSee('الأولوية')->assertSee('عاجل');

        // edit later from the order page, any status; validated; other facilities blocked
        $this->actingAs($user)->get(route('facility.procurement.show', $po1))->assertOk()->assertSee('رقم الطلب الداخلي');
        $this->actingAs($user)->put(route('facility.procurement.fields', $po1), ['cf' => [$site->id => '']])->assertSessionHasErrors('cf.' . $site->id);
        $this->actingAs($user)->put(route('facility.procurement.fields', $po1), ['cf' => [$site->id => 'REQ-1B', $prio->id => (string) $low->id]])->assertSessionHasNoErrors();
        $this->assertSame('REQ-1B', CustomFields::values($po1)[$site->id]->value_text);
        $this->actingAs($other)->put(route('facility.procurement.fields', $po1), ['cf' => [$site->id => 'HACK']])->assertNotFound();
        $this->assertSame('REQ-1B', CustomFields::values($po1)[$site->id]->value_text);
        $this->assertEquals(230, $po1->fresh()->total);   // amounts untouched by fields
    }

    public function test_employees_are_flexible_form_list_filter_and_show(): void
    {
        $user = $this->makeFacilityUser();
        $other = $this->makeFacilityUser();
        $blood = $this->field($user, 'فصيلة الدم', 'select', ['show_in_card' => true], 'employee');
        $ap = $blood->options()->create(['label' => 'A+']);
        $on = $blood->options()->create(['label' => 'O-']);
        $cert = $this->field($user, 'رقم شهادة السلامة', 'text', ['required' => true], 'employee');
        $this->field($other, 'حقل منشأة أخرى', 'text', [], 'employee');

        $base = ['id_type' => 'iqama', 'contract_type' => 'limited', 'basic_salary' => 3000, 'status' => 'active'];
        $emp = fn (string $name, array $cf) => $base + ['translations' => [['locale' => 'ar', 'name' => $name]], 'cf' => $cf];

        $this->actingAs($user)->post(route('facility.hr.employees.store'), $emp('عامل ١', [$blood->id => (string) $ap->id]))
            ->assertSessionHasErrors('cf.' . $cert->id);
        $this->assertSame(0, \App\Models\Employee::count());

        $this->actingAs($user)->post(route('facility.hr.employees.store'), $emp('عامل ١', [$cert->id => 'S-1', $blood->id => (string) $ap->id]))->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('facility.hr.employees.store'), $emp('عامل ٢', [$cert->id => 'S-2', $blood->id => (string) $on->id]))->assertSessionHasNoErrors();
        $e1 = \App\Models\Employee::orderBy('id')->first();
        $e2 = \App\Models\Employee::orderByDesc('id')->first();
        $this->assertSame('S-1', CustomFields::values($e1)[$cert->id]->value_text);

        $ids = fn (array $cff) => $this->actingAs($user)->get(route('facility.hr.employees.index', ['cff' => $cff]))
            ->assertOk()->viewData('employees')->pluck('id')->all();
        $this->assertSame([$e2->id], $ids([$blood->id => (string) $on->id]));
        $this->assertSame([$e1->id], $ids([$cert->id => 'S-1']));
        $this->actingAs($user)->get(route('facility.hr.employees.index'))->assertOk()->assertSee('فصيلة الدم')->assertSee('O-');

        $this->actingAs($user)->get(route('facility.hr.employees.edit', $e1))->assertOk()->assertSee('رقم شهادة السلامة')->assertSee('S-1');
        $this->actingAs($user)->get(route('facility.hr.employees.show', $e1))->assertOk()->assertSee('S-1')->assertSee('A+');
        $this->assertSame([], $this->actingAs($other)->get(route('facility.hr.employees.index', ['cff' => [$cert->id => 'S-1']]))
            ->assertOk()->viewData('employees')->pluck('id')->all());
    }

    public function test_client_certificates_carry_fields_created_atomically_with_the_certificate(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\CheckPermission::class);
        $project = $this->makeActiveProduct();
        $user = \App\Models\User::find($project->owner_user_id);
        $ref = $this->field($user, 'رقم اعتماد الاستشاري', 'text', ['required' => true, 'show_in_card' => true], 'client_certificate');
        $item = \App\Models\BoqItem::create(['facility_id' => $project->facility_id, 'product_id' => $project->id, 'code' => '1', 'unit' => 'm2', 'quantity' => 100, 'unit_rate' => 50, 'sort' => 1]);
        $url = route('facility.projects.certificates.store', $project);
        $payload = ['retention_rate' => 10, 'qty' => [$item->id => 20]];

        $this->actingAs($user)->post($url, $payload)->assertSessionHasErrors('cf.' . $ref->id);
        $this->assertSame(0, \App\Models\PaymentCertificate::count());

        // nothing certified (zero quantity): no certificate, no orphan field values
        $this->actingAs($user)->post($url, ['retention_rate' => 10, 'qty' => [$item->id => 0], 'cf' => [$ref->id => 'X']])->assertSessionHasErrors();
        $this->assertSame(0, \App\Models\PaymentCertificate::count());
        $this->assertSame(0, AttributeValue::count());

        $this->actingAs($user)->post($url, $payload + ['cf' => [$ref->id => 'CONS-77']])->assertSessionHasNoErrors();
        $cert = \App\Models\PaymentCertificate::sole();
        $this->assertEquals(1000, $cert->gross_this);   // 20 × 50: amounts unaffected by custom fields
        $this->assertSame('CONS-77', CustomFields::values($cert)[$ref->id]->value_text);

        $this->actingAs($user)->get(route('facility.projects.commercial', [$project, 'tab' => 'certificates']))
            ->assertOk()->assertSee('رقم اعتماد الاستشاري')->assertSee('CONS-77');

        $cert->delete();
        $this->assertSame(0, AttributeValue::count());
    }

    public function test_leads_and_quotes_are_flexible(): void
    {
        $user = $this->makeFacilityUser();
        $other = $this->makeFacilityUser();
        $src = $this->field($user, 'قناة الحملة', 'text', ['required' => true, 'show_in_card' => true], 'lead');
        $qref = $this->field($user, 'رقم المنافسة', 'number', ['show_in_card' => true], 'quote');
        $this->field($other, 'حقل غيري', 'text', [], 'lead');

        // lead: required enforced, saved with the lead, filtered, shown on the card, editable
        $this->actingAs($user)->post(route('facility.leads.store'), ['name' => 'عميل أ', 'stage' => 'new'])->assertSessionHasErrors('cf.' . $src->id);
        $this->assertSame(0, \App\Models\Lead::count());
        $this->actingAs($user)->post(route('facility.leads.store'), ['name' => 'عميل أ', 'stage' => 'new', 'cf' => [$src->id => 'سناب']])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('facility.leads.store'), ['name' => 'عميل ب', 'stage' => 'new', 'cf' => [$src->id => 'معرض']])->assertSessionHasNoErrors();
        $a = \App\Models\Lead::orderBy('id')->first();
        $this->assertSame('سناب', CustomFields::values($a)[$src->id]->value_text);
        $found = $this->actingAs($user)->get(route('facility.leads.index', ['cff' => [$src->id => 'معرض']]))->assertOk()->viewData('leads');
        $this->assertSame(['عميل ب'], $found->pluck('name')->all());
        $this->actingAs($user)->get(route('facility.leads.index'))->assertOk()->assertSee('قناة الحملة: سناب');
        $this->actingAs($user)->put(route('facility.leads.update', $a), ['name' => 'عميل أ', 'stage' => 'new', 'cf' => [$src->id => 'واتساب']])->assertSessionHasNoErrors();
        $this->assertSame('واتساب', CustomFields::values($a)[$src->id]->value_text);
        $this->actingAs($user)->get(route('facility.leads.show', $a))->assertOk()->assertSee('واتساب');
        $this->actingAs($user)->get(route('facility.leads.edit', $a))->assertOk()->assertSee('name="cf[' . $src->id . ']"', false);

        // quote
        $q = ['title' => 'عرض ١', 'status' => 'draft', 'items' => [['name' => 'بند', 'quantity' => 2, 'unit_price' => 100]]];
        $this->actingAs($user)->post(route('facility.quotes.store'), $q + ['cf' => [$qref->id => 'abc']])->assertSessionHasErrors('cf.' . $qref->id);
        $this->assertSame(0, \App\Models\Quote::count());
        $this->actingAs($user)->post(route('facility.quotes.store'), $q + ['cf' => [$qref->id => '4521']])->assertSessionHasNoErrors();
        $quote = \App\Models\Quote::sole();
        $this->assertEquals(4521, CustomFields::values($quote)[$qref->id]->value_number);
        $this->assertSame([$quote->id], $this->actingAs($user)->get(route('facility.quotes.index', ['cff' => [$qref->id => ['min' => 4000]]]))
            ->assertOk()->viewData('quotes')->pluck('id')->all());
        $this->assertSame([], $this->actingAs($user)->get(route('facility.quotes.index', ['cff' => [$qref->id => ['min' => 5000]]]))->viewData('quotes')->pluck('id')->all());
        $this->actingAs($user)->get(route('facility.quotes.index'))->assertOk()->assertSee('رقم المنافسة')->assertSee('4521');
        $this->actingAs($user)->get(route('facility.quotes.show', $quote))->assertOk()->assertSee('4521');
        $this->actingAs($user)->put(route('facility.quotes.update', $quote), $q + ['cf' => [$qref->id => '77']])->assertSessionHasNoErrors();
        $this->assertEquals(77, CustomFields::values($quote)[$qref->id]->value_number);
        $this->assertCount(1, $quote->fresh()->items);
        $this->actingAs($other)->get(route('facility.quotes.edit', $quote))->assertNotFound();
    }

    public function test_invoice_fields_stay_editable_after_issue_and_never_touch_the_ledger(): void
    {
        $user = $this->makeFacilityUser();
        $contract = $this->contractFor($user);
        $po = $this->field($user, 'رقم أمر الشراء لدى العميل', 'text', ['required' => true, 'show_in_card' => true], 'invoice');
        $payload = ['contract_id' => $contract->id, 'invoice_type' => 'rent', 'amount' => 1000, 'due_date' => now()->addMonth()->toDateString(), 'tax_rate' => 0.15];

        $this->actingAs($user)->post(route('facility.invoices.store'), $payload)->assertSessionHasErrors('cf.' . $po->id);
        $this->assertSame(0, \App\Models\Invoice::count());

        $this->actingAs($user)->post(route('facility.invoices.store'), $payload + ['cf' => [$po->id => 'PO-5521']])->assertSessionHasNoErrors();
        $invoice = \App\Models\Invoice::sole();
        $this->assertSame('PO-5521', CustomFields::values($invoice)[$po->id]->value_text);

        // issue it (posts to the ledger), then edit the field on the issued invoice
        $this->actingAs($user)->post(route('facility.invoices.issue', $invoice));
        $invoice = $invoice->fresh();
        $this->assertNotSame('draft', $invoice->status);
        $entries = \App\Models\AccountingEntry::where('facility_id', $invoice->facility_id)->count();
        $net = $invoice->net_amount;

        $this->actingAs($user)->put(route('facility.invoices.update', $invoice), $payload + ['cf' => [$po->id => 'PO-9999']])->assertSessionHasNoErrors();
        $this->assertSame('PO-9999', CustomFields::values($invoice)[$po->id]->value_text);
        $this->assertSame($entries, \App\Models\AccountingEntry::where('facility_id', $invoice->facility_id)->count());
        $this->assertEquals($net, $invoice->fresh()->net_amount);

        $this->actingAs($user)->get(route('facility.invoices.index'))->assertOk()->assertSee('رقم أمر الشراء لدى العميل')->assertSee('PO-9999');
        $this->actingAs($user)->get(route('facility.invoices.show', $invoice))->assertOk()->assertSee('PO-9999');
        $this->assertSame([$invoice->id], $this->actingAs($user)->get(route('facility.invoices.index', ['cff' => [$po->id => '9999']]))
            ->viewData('invoices')->pluck('id')->all());
    }

    public function test_subcontractors_carry_fields(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\CheckPermission::class);
        $project = $this->makeActiveProduct();
        $user = \App\Models\User::find($project->owner_user_id);
        $f = $this->field($user, 'رقم السجل التجاري', 'text', ['required' => true], 'subcontract');
        $url = route('facility.projects.subcontracts.store', $project);
        $p = ['subcontractor_name' => 'مقاول س', 'scope' => 'كهرباء', 'value' => 50000, 'retention_rate' => 10];

        $this->actingAs($user)->post($url, $p)->assertSessionHasErrors('cf.' . $f->id);
        $this->assertSame(0, \App\Models\Subcontract::count());
        $this->actingAs($user)->post($url, $p + ['cf' => [$f->id => 'CR-123']])->assertSessionHasNoErrors();
        $sub = \App\Models\Subcontract::sole();
        $this->assertSame('CR-123', CustomFields::values($sub)[$f->id]->value_text);
        $this->actingAs($user)->get(route('facility.projects.commercial', [$project, 'tab' => 'subcontracts']))
            ->assertOk()->assertSee('رقم السجل التجاري')->assertSee('CR-123');
    }

    public function test_contract_pages_render_the_fields_and_saved_values(): void
    {
        $user = $this->makeFacilityUser();
        $contract = $this->contractFor($user);
        $f = $this->field($user, 'رقم المرجع الداخلي', 'text');
        $n = $this->field($user, 'عدد الملاحق', 'number', ['min_value' => 0]);
        CustomFields::save($contract, [$f->id => 'REF-9981', $n->id => '4']);

        $this->actingAs($user)->get(route('facility.contracts.edit', $contract))
            ->assertOk()->assertSee('رقم المرجع الداخلي')->assertSee('name="cf[' . $f->id . ']"', false)->assertSee('REF-9981');
        $this->actingAs($user)->get(route('facility.contracts.show', $contract))
            ->assertOk()->assertSee('REF-9981');
        $this->actingAs($user)->get(route('facility.contracts.create'))->assertOk()->assertSee('عدد الملاحق');

        $other = $this->makeFacilityUser();
        $this->actingAs($other)->get(route('facility.contracts.create'))->assertOk()->assertDontSee('عدد الملاحق');
    }

    public function test_equipment_assets_unit_sales_and_workspace_records_are_flexible(): void
    {
        $user = $this->makeFacilityUser();
        $facility = $user->facilities()->first();
        foreach (['equipment', 'fixed_asset', 're_sale', 'workspace_rfi', 'workspace_correspondence', 'workspace_document'] as $entity) {
            $this->assertArrayHasKey($entity, CustomFields::entities());
        }

        // Equipment through the real controller: a required field is enforced, then saved and shown
        $field = $this->field($user, 'رقم الاستمارة', 'text', ['required' => true], 'equipment');
        $base = ['name' => 'حفار', 'code' => 'EX-1', 'category' => \App\Models\Equipment::CATEGORIES[0], 'ownership' => 'owned', 'hourly_rate' => 150];
        $this->actingAs($user)->post(route('facility.equipment.store'), $base)->assertSessionHasErrors('cf.' . $field->id);
        $this->actingAs($user)->post(route('facility.equipment.store'), $base + ['cf' => [$field->id => 'IST-778']])->assertSessionHas('success');
        $equipment = \App\Models\Equipment::where('facility_id', $facility->id)->where('code', 'EX-1')->firstOrFail();
        $this->assertSame('IST-778', CustomFields::values($equipment)->get($field->id)->value_text);
        $this->actingAs($user)->get(route('facility.equipment.index'))->assertOk()->assertSee('رقم الاستمارة')->assertSee('IST-778');

        // A workspace record carries the fields of the company that wrote it
        $rfiField = $this->field($user, 'رقم المخطط', 'text', [], 'workspace_rfi');
        $rfi = \App\Models\WorkspaceRfi::create(['product_id' => 1, 'seq' => 1, 'number' => 'RFI-1-001', 'from_facility_id' => $facility->id, 'to_facility_id' => 999999, 'subject' => 's', 'question' => 'q']);
        $this->assertSame((int) $facility->id, $rfi->facility_id);
        CustomFields::save($rfi, [$rfiField->id => 'DWG-A-101']);
        $this->assertSame('DWG-A-101', CustomFields::values($rfi)->get($rfiField->id)->value_text);
        $rfi->delete();
        $this->assertSame(0, AttributeValue::where('entity_type', 'workspace_rfi')->count());
    }
}
