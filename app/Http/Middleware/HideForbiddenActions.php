<?php

namespace App\Http\Middleware;

use App\Support\FacilityAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Team members only see what their role lets them do: on every dashboard page, a form
 * posting to a route the role may not use is removed, a link to a create/edit form it may
 * not open is removed, and any other link it may not open loses its link (its text stays).
 * The routes themselves stay guarded by FacilityGate; this only keeps the pages honest.
 */
class HideForbiddenActions
{
    /** Open to the people a task is assigned to, whatever their role (see FacilityGate). */
    private const KEEP = ['facility.tasks.show', 'facility.tasks.status'];

    private array $seen = [];

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $user = $request->user();
        if (!$user || FacilityAccess::isOwnerLevel($user) || !$this->isHtml($response)) {
            return $response;
        }
        $html = $response->getContent();
        if (!is_string($html) || $html === '') {
            return $response;
        }

        // Forms the role can't submit: a bare action button (delete, confirm...) is removed; a form that
        // shows data (settings, a record's fields) stays readable but locked, without its buttons
        $html = preg_replace_callback('#<form\b([^>]*)>(?:(?!<form[\s>]).)*?</form>#is', function ($m) use ($user) {
            if (!preg_match('#\baction\s*=\s*"([^"]*)"#i', $m[1], $a)) {
                return $m[0];
            }
            $method = 'GET';
            if (preg_match('#\bmethod\s*=\s*"([^"]*)"#i', $m[1], $mm)) {
                $method = strtoupper($mm[1]);
            }
            if ($method === 'POST' && preg_match('#name\s*=\s*"_method"[^>]*value\s*=\s*"([^"]+)"|value\s*=\s*"([^"]+)"[^>]*name\s*=\s*"_method"#i', $m[0], $sp)) {
                $method = strtoupper($sp[1] ?: $sp[2]);
            }

            $name = $this->allowed($user, html_entity_decode($a[1]), $method, true);
            if (!is_string($name)) {
                return $m[0];
            }
            // only forms that edit an existing record or a setting show data worth keeping
            $editsRecord = in_array($method, ['PUT', 'PATCH'], true) || preg_match('/(update|settings)/', $name);
            $inner = substr($m[0], strlen('<form' . $m[1] . '>'), -strlen('</form>'));
            $showsData = preg_match('#<(select|textarea)\b|<input\b(?![^>]*type\s*=\s*"(hidden|submit|button)")#i', $inner);
            if (!$showsData || !$editsRecord) {
                return '';
            }
            $inner = preg_replace('#<button\b[^>]*>.*?</button>|<input\b[^>]*type\s*=\s*"submit"[^>]*>#is', '', $inner) ?? $inner;

            return '<div data-locked-form><fieldset disabled style="display:contents">' . $inner . '</fieldset></div>';
        }, $html) ?? $html;

        // Links: a create/edit button disappears; any other forbidden link keeps its text only
        $html = preg_replace_callback('#<a\b([^>]*)>((?:(?!<a[\s>]).)*?)</a>#is', function ($m) use ($user) {
            if (!preg_match('~\bhref\s*=\s*"([^"#][^"]*)"~i', $m[1], $h)) {
                return $m[0];
            }
            $name = $this->allowed($user, html_entity_decode($h[1]), 'GET', true);
            if ($name === null || $name === true) {
                return $m[0];
            }

            return preg_match('/\.(create|edit)$/', $name) ? '' : '<span>' . $m[2] . '</span>';
        }, $html) ?? $html;

        $response->setContent($html);

        return $response;
    }

    /**
     * true = allowed, false = forbidden, null = not a dashboard route (left alone).
     * With $wantName, a forbidden route returns its name instead of false.
     */
    private function allowed($user, string $url, string $method, bool $wantName = false): bool|string|null
    {
        $host = parse_url($url, PHP_URL_HOST);
        if ($host && $host !== request()->getHost()) {
            return null;
        }
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $key = $method . ' ' . $path;
        if (!array_key_exists($key, $this->seen)) {
            $name = null;
            try {
                $route = app('router')->getRoutes()->match(Request::create($path, $method));
                $name = $route->getName();
            } catch (\Throwable) {
                $name = null;
            }
            if (!$name || !str_starts_with($name, 'facility.') || in_array($name, self::KEEP, true)) {
                $this->seen[$key] = null;
            } else {
                $this->seen[$key] = FacilityAccess::allows($user, $name, $method) ? true : $name;
            }
        }
        $r = $this->seen[$key];
        if (is_string($r)) {
            return $wantName ? $r : false;
        }

        return $r;
    }

    private function isHtml(Response $response): bool
    {
        return $response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            && !$response instanceof \Symfony\Component\HttpFoundation\StreamedResponse
            && !$response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse;
    }
}
