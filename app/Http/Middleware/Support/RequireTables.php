<?php

namespace App\Http\Middleware\Support;

use App\Support\SchemaGuard;
use Closure;
use Illuminate\Http\Request;

/**
 * For new feature pages only: when the database has not run the feature's migrations yet, show a
 * calm notice instead of an error page. Usage: RequireTables::class . ':table_a,table_b'
 */
class RequireTables
{
    public function handle(Request $request, Closure $next, string ...$tables)
    {
        foreach ($tables as $table) {
            if (!SchemaGuard::has($table)) {
                $message = __('هذه الميزة جديدة وتحتاج تحديث قاعدة البيانات (php artisan migrate) قبل استخدامها.');
                if ($request->expectsJson()) {
                    return response()->json(['message' => $message], 503);
                }
                if (!$request->isMethod('GET')) {
                    return back()->with('error', $message);
                }

                return response()->view('support.feature-not-ready', ['message' => $message], 503);
            }
        }

        return $next($request);
    }
}
