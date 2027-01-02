<?php

namespace App\Logging;

use App\Models\Log;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;

class DatabaseHandler extends AbstractProcessingHandler
{
    /**
     * Create a new handler instance.
     */
    public function __construct(
        private ?Request $request = null,
        int|string|Level $level = Level::Debug,
        bool $bubble = true
    ) {
        parent::__construct($level, $bubble);
    }

    /**
     * Write the log record to the database.
     */
    protected function write(LogRecord $record): void
    {
        $userAgent = $this->request?->userAgent();

        Log::create([
            'level' => strtolower($record->level->getName()),
            'category' => Str::limit($this->extractCategory($record), 97),
            'message' => $record->message,
            'context' => $this->formatContext($record),
            'user_id' => Auth::id(),
            'ip_address' => $this->request?->ip(),
            'user_agent' => $userAgent === null ? null : Str::limit(mb_scrub($userAgent), 250),
        ]);
    }

    /**
     * Get the category of the record, the log channel when it has none.
     */
    protected function extractCategory(LogRecord $record): string
    {
        return $record->context['category']
            ?? $record->extra['category']
            ?? $record->channel;
    }

    /**
     * Get the context to store, without the category that has its own column.
     */
    protected function formatContext(LogRecord $record): ?array
    {
        $context = $record->context;
        unset($context['category']);

        return empty($context) ? null : $context;
    }
}
