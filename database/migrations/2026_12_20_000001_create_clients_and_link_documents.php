<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tables that keep a client_name snapshot and now also link to the client registry. */
    private const NAME_SOURCES = ['quotes', 'contracts', 'work_orders', 'delivery_notes', 'installation_orders', 'sample_orders'];

    private const LINKED = ['quotes', 'contracts', 'work_orders', 'delivery_notes', 'installation_orders', 'sample_orders', 'invoices'];

    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('facility_id')->index();
            $table->string('name');
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('tax_number', 40)->nullable();
            $table->string('commercial_register_number', 40)->nullable();
            $table->text('notes')->nullable();
            // When this client is also a platform account (signed a contract as a user/tenant).
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->timestamps();

            $table->unique(['facility_id', 'name']);
        });

        foreach (self::LINKED as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->unsignedBigInteger('client_id')->nullable()->after('facility_id')->index();
            });
        }

        $this->backfill();
    }

    /** Build the registry from the client names already stored on documents, then link them. */
    private function backfill(): void
    {
        $clients = [];

        foreach (self::NAME_SOURCES as $table) {
            $cols = ['facility_id', 'client_name'];
            foreach (['client_phone', 'client_email'] as $extra) {
                if (Schema::hasColumn($table, $extra)) {
                    $cols[] = $extra;
                }
            }

            DB::table($table)->select($cols)
                ->whereNotNull('client_name')->where('client_name', '!=', '')
                ->orderBy('id')
                ->chunk(500, function ($rows) use (&$clients) {
                    foreach ($rows as $r) {
                        $name = trim((string) $r->client_name);
                        if ($name === '') {
                            continue;
                        }
                        $key = $r->facility_id . '|' . mb_strtolower($name);
                        $clients[$key] ??= ['facility_id' => $r->facility_id, 'name' => $name, 'phone' => null, 'email' => null];
                        if (empty($clients[$key]['phone']) && !empty($r->client_phone)) {
                            $clients[$key]['phone'] = $r->client_phone;
                        }
                        if (empty($clients[$key]['email']) && !empty($r->client_email ?? null)) {
                            $clients[$key]['email'] = $r->client_email;
                        }
                    }
                });
        }

        $now = now();
        foreach ($clients as $c) {
            $id = DB::table('clients')->insertGetId($c + ['created_at' => $now, 'updated_at' => $now]);

            foreach (self::NAME_SOURCES as $table) {
                DB::table($table)
                    ->where('facility_id', $c['facility_id'])
                    ->where('client_name', $c['name'])
                    ->update(['client_id' => $id]);
            }
        }

        // Contracts signed with a platform user or tenant (no free client_name):
        // register that party as a client linked to their account.
        DB::table('contracts')
            ->where(function ($q) { $q->whereNull('client_name')->orWhere('client_name', ''); })
            ->where(function ($q) { $q->whereNotNull('user_id')->orWhereNotNull('tenant_id'); })
            ->orderBy('id')
            ->chunk(500, function ($contracts) use ($now) {
                foreach ($contracts as $contract) {
                    $partyName = null;
                    $userId = null;
                    if ($contract->user_id) {
                        $partyName = DB::table('users')->where('id', $contract->user_id)->value('name');
                        $userId = $contract->user_id;
                    } elseif ($contract->tenant_id) {
                        $partyName = DB::table('tenant_translations')->where('tenant_id', $contract->tenant_id)->where('locale', 'ar')->value('name')
                            ?: DB::table('tenant_translations')->where('tenant_id', $contract->tenant_id)->value('name');
                    }
                    $partyName = trim((string) $partyName);
                    if ($partyName === '') {
                        continue;
                    }
                    $clientId = $userId
                        ? DB::table('clients')->where('facility_id', $contract->facility_id)->where('user_id', $userId)->value('id')
                        : null;
                    $clientId ??= DB::table('clients')->where('facility_id', $contract->facility_id)->where('name', $partyName)->value('id');
                    $clientId ??= DB::table('clients')->insertGetId([
                        'facility_id' => $contract->facility_id, 'name' => $partyName,
                        'user_id' => $userId, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                    DB::table('contracts')->where('id', $contract->id)->update(['client_id' => $clientId]);
                }
            });

        // Invoices carry buyer_name + contract_id, not client_name: link via the
        // contract's client first, else by exact buyer-name match (no new rows —
        // buyers on invoices are often platform users, not registered clients).
        DB::table('invoices as i')
            ->join('contracts as c', 'c.id', '=', 'i.contract_id')
            ->whereNotNull('c.client_id')
            ->update(['i.client_id' => DB::raw('c.client_id')]);

        DB::table('invoices as i')
            ->join('clients as cl', function ($join) {
                $join->on('cl.facility_id', '=', 'i.facility_id')->on('cl.name', '=', 'i.buyer_name');
            })
            ->whereNull('i.client_id')
            ->update(['i.client_id' => DB::raw('cl.id')]);
    }

    public function down(): void
    {
        foreach (self::LINKED as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn('client_id');
            });
        }

        Schema::dropIfExists('clients');
    }
};
