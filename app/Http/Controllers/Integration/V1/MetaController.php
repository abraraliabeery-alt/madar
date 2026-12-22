<?php

namespace App\Http\Controllers\Integration\V1;

use Illuminate\Http\Request;

class MetaController extends Controller
{
    /** GET /me — which company and scopes this key has. */
    public function me(Request $request)
    {
        $key = $this->key($request);

        return response()->json(['data' => [
            'object' => 'api_key',
            'prefix' => $key->prefix,
            'name' => $key->name,
            'facility' => ['id' => $key->facility_id, 'name' => $key->facility?->name],
            'scopes' => array_values((array) $key->scopes),
            'rate_limit_per_minute' => $key->rate_limit_per_minute,
            'expires_at' => $key->expires_at?->toIso8601String(),
        ]], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function openapi()
    {
        return response(file_get_contents(base_path('docs/integration-api.yaml')), 200, [
            'Content-Type' => 'application/yaml; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
