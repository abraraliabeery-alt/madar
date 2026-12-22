<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A sold client of the company. Documents (quotes, contracts, work orders,
 * deliveries, installations, samples, invoices) link here via client_id and
 * keep a client_name snapshot for historical rendering.
 */
class Client extends Model
{
    use Concerns\Auditable;

    protected $fillable = [
        'facility_id', 'name', 'phone', 'email', 'address', 'contact_person',
        'tax_number', 'commercial_register_number', 'notes', 'user_id',
    ];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }

    /** The platform account this client signs in with, when they have one. */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function quotes()
    {
        return $this->hasMany(Quote::class);
    }

    public function contracts()
    {
        return $this->hasMany(Contract::class);
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function workOrders()
    {
        return $this->hasMany(WorkOrder::class);
    }

    public function deliveryNotes()
    {
        return $this->hasMany(DeliveryNote::class);
    }

    public function installationOrders()
    {
        return $this->hasMany(InstallationOrder::class);
    }

    public function sampleOrders()
    {
        return $this->hasMany(SampleOrder::class);
    }

    /**
     * Resolve a posted client reference to a Client of this facility: by id when
     * the form sent a registry pick, else by name — registering it on first use
     * so programmatic writes (lead conversion, sample prefill) stay consistent.
     * A platform account id keeps the match on identity, not spelling.
     */
    public static function resolve(Facility $facility, ?int $clientId, ?string $name = null, ?int $userId = null): ?self
    {
        if ($clientId) {
            return static::where('facility_id', $facility->id)->find($clientId);
        }

        if ($userId) {
            $existing = static::where('facility_id', $facility->id)->where('user_id', $userId)->first();
            if ($existing) {
                return $existing;
            }
        }

        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        $client = static::firstOrCreate(
            ['facility_id' => $facility->id, 'name' => $name],
            ['name' => $name]
        );

        if ($userId && !$client->user_id) {
            $client->user_id = $userId;
            $client->saveQuietly();
        }

        return $client;
    }

    /**
     * Contract signing turns the counterparty into a company client — whether a
     * platform user, a tenant entity, or an outside name. Links the contract.
     */
    public static function syncFromContract(Contract $contract): ?self
    {
        $facility = $contract->facility;
        if (! $facility) {
            return null;
        }

        $userId = $contract->user_id;
        $name = $contract->client_name
            ?: ($contract->tenant?->getTranslatedName() ?: ($contract->user?->name ?? ''));

        return static::resolve($facility, $contract->client_id, $name, $userId);
    }

    /** Contracting projects (products) this client has contracts or quotes on — for project cascading selects. */
    public function projectIds(): array
    {
        $contracted = Contract::where('facility_id', $this->facility_id)
            ->where('client_id', $this->id)->whereNotNull('product_id')->pluck('product_id');
        $quoted = Quote::where('facility_id', $this->facility_id)
            ->where('client_id', $this->id)->whereNotNull('product_id')->pluck('product_id');

        return $contracted->merge($quoted)->unique()->values()->all();
    }
    public function translations()
    {
        return $this->hasMany(ClientTranslation::class);
    }
}
