<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class ValidateBatchIds
{
    public function handle(Request $request, Closure $next): Response
    {
        // Check syntax before the source heartbeat touches MongoDB.
        if ($request->routeIs('v4.search.*') && $request->query->has('ids')) {
            $request->attributes->set('jikan.batch_ids', self::parse($request->query->all()['ids']));
        }

        return $next($request);
    }

    /** @return list<int> */
    public static function parse(mixed $raw): array
    {
        if (!is_string($raw) || trim($raw) === '') {
            throw ValidationException::withMessages(['ids' => 'Provide at least one positive MAL id.']);
        }
        $parts = array_map('trim', explode(',', $raw));

        $ids = [];
        foreach ($parts as $part) {
            if (!ctype_digit($part) || (int) $part < 1 || (string) (int) $part !== ltrim($part, '0')) {
                throw ValidationException::withMessages(['ids' => 'The ids parameter must be a comma-separated list of positive integers.']);
            }
            $ids[] = (int) $part;
        }

        $ids = array_values(array_unique($ids));
        if (count($ids) > 50) {
            throw ValidationException::withMessages(['ids' => 'The ids parameter may contain at most 50 ids.']);
        }

        return $ids;
    }
}
