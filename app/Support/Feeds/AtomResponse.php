<?php

declare(strict_types=1);

namespace App\Support\Feeds;

use Illuminate\Http\Response;

/**
 * An Atom feed as every feed endpoint sends it.
 */
final class AtomResponse
{
    /**
     * @param  view-string  $view
     * @param  array<string, mixed>  $data
     */
    public static function make(string $view, array $data): Response
    {
        return response(view($view, $data)->render(), 200, ['Content-Type' => 'application/atom+xml; charset=utf-8']);
    }
}
