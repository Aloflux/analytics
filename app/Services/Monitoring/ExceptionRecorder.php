<?php

namespace App\Services\Monitoring;

use App\Models\SystemException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Stores this application's own reported exceptions so super admins can
 * see crashes on the System page. Called from the exception handler, so it
 * must never throw: if the database itself is the problem, it gives up
 * quietly and the normal log channel still has the exception.
 */
class ExceptionRecorder
{
    private static bool $recording = false;

    public function record(Throwable $e): void
    {
        if (self::$recording || ! config('analytics.system_exceptions', true)) {
            return;
        }

        self::$recording = true;

        try {
            $file = $this->relativePath($e->getFile());
            $fingerprint = sha1(implode('|', [get_class($e), $file, $e->getLine()]));
            $now = Carbon::now();
            $request = app()->runningInConsole() ? null : request();

            DB::transaction(function () use ($e, $file, $fingerprint, $now, $request) {
                $group = SystemException::createOrFirst(['fingerprint' => $fingerprint], [
                    'class' => mb_substr(get_class($e), 0, 255),
                    'message' => mb_substr($e->getMessage() ?: '(no message)', 0, 1000),
                    'file' => $file,
                    'line' => $e->getLine(),
                    'first_seen_at' => $now,
                    'last_seen_at' => $now,
                ]);

                SystemException::whereKey($group->id)->update([
                    'message' => mb_substr($e->getMessage() ?: '(no message)', 0, 1000),
                    'trace' => mb_substr($e->getTraceAsString(), 0, 16000),
                    'last_url' => $request ? mb_substr($request->fullUrl(), 0, 2048) : 'console: '.mb_substr(implode(' ', $_SERVER['argv'] ?? []), 0, 2000),
                    'last_method' => $request?->method() ?? 'CLI',
                    'last_user_id' => $request?->user()?->id,
                    'last_seen_at' => $now,
                    'status' => 'unresolved',
                    'occurrences' => DB::raw('occurrences + 1'),
                ]);
            });
        } catch (Throwable) {
            // Never let monitoring break error handling.
        } finally {
            self::$recording = false;
        }
    }

    private function relativePath(string $path): string
    {
        return ltrim(str_replace(base_path(), '', $path), DIRECTORY_SEPARATOR);
    }
}
