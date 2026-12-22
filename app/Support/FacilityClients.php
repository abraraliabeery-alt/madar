<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Facility;
use Illuminate\Support\Collection;

/**
 * The company's client registry (clients table). Documents pick the client by
 * id; client_name on documents is only a snapshot kept for history rendering.
 */
class FacilityClients
{
    /** @return Collection<int, Client> */
    public static function options(Facility $facility): Collection
    {
        return Client::where('facility_id', $facility->id)->orderBy('name')->get();
    }
}
