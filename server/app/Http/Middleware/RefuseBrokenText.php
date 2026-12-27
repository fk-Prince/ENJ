<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/** The database can't keep text with broken letters. A browser never sends that, so it is refused before anything reads it. */
class RefuseBrokenText
{
    public function handle(Request $request, Closure $next): Response
    {
        $values = $request->all();
        array_walk_recursive($values, function (mixed $value) {
            $text = $value instanceof UploadedFile ? $value->getClientOriginalName() : $value;
            abort_if(is_string($text) && (! mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")), 422, "Some of this text can't be saved. Type it again.");
        });

        return $next($request);
    }
}
