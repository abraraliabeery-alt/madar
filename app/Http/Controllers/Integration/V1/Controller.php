<?php

namespace App\Http\Controllers\Integration\V1;

use App\Models\Integration\ApiKey;
use App\Support\Integration\ApiError;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

/**
 * Shared plumbing for integration endpoints. Every query is pinned to the key's company
 * through scoped(); nothing here ever reads a facility id from the request.
 */
abstract class Controller extends \App\Http\Controllers\Controller
{
    protected function key(Request $request): ApiKey
    {
        return $request->attributes->get('api_key');
    }

    protected function facilityId(Request $request): int
    {
        return (int) $this->key($request)->facility_id;
    }

    /** Start a query on the model, limited to the key's company. */
    protected function scoped(Request $request, string $modelClass, string $column = 'facility_id'): Builder
    {
        return $modelClass::query()->where((new $modelClass)->getTable() . '.' . $column, $this->facilityId($request));
    }

    protected function validateInput(Request $request, array $rules): array
    {
        return Validator::make($request->all(), $rules)->validate();
    }

    /**
     * Cursor-paginated list ordered by (updated_at, id) so `updated_since` + cursor
     * gives a stable incremental sync. ?limit=1..200 (default 50).
     */
    protected function listResponse(Request $request, Builder $query, string $resource, callable $filters = null)
    {
        $this->validateInput($request, [
            'limit' => 'nullable|integer|min:1|max:200',
            'updated_since' => 'nullable|date',
            'cursor' => 'nullable|string|max:1000',
        ]);

        $table = $query->getModel()->getTable();
        if ($request->filled('updated_since')) {
            $query->where($table . '.updated_at', '>=', Carbon::parse($request->input('updated_since'))->utc()->format('Y-m-d H:i:s'));
        }
        if ($filters) {
            $filters($query);
        }

        $page = $query->select($table . '.*')
            ->orderBy($table . '.updated_at')->orderBy($table . '.id')
            ->cursorPaginate((int) $request->input('limit', 50))
            ->withQueryString();

        return response()->json([
            'data' => $resource::collection(collect($page->items()))->resolve($request),
            'meta' => [
                'per_page' => $page->perPage(),
                'next_cursor' => $page->nextCursor()?->encode(),
                'prev_cursor' => $page->previousCursor()?->encode(),
                'has_more' => $page->hasMorePages(),
            ],
            'links' => ['next' => $page->nextPageUrl(), 'prev' => $page->previousPageUrl()],
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    protected function one($model, string $resource, int $status = 200)
    {
        return response()->json(['data' => (new $resource($model))->resolve()], $status, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    protected function notFound()
    {
        return ApiError::make(404, 'not_found', 'Resource not found.');
    }
}
