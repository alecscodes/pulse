<?php

namespace App\Http\Controllers;

use App\Services\LogService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    use AuthorizesRequests;

    /**
     * Write an entry to the log that administrators see.
     */
    protected function log(string $level, string $category, string $message, ?array $context = null): void
    {
        app(LogService::class)->{$level}($category, $message, $context);
    }
}
