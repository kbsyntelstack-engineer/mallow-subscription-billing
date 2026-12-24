<?php

namespace App\Jobs;

use Closure;
use RuntimeException;
use Throwable;

/**
 * For jobs that handle a chunk of independent records: one bad record must not
 * stop the others, but must still fail the job so that it is retried and seen.
 */
trait ProcessesIds
{
    /**
     * @param  list<int>  $ids
     * @param  Closure(int): mixed  $process
     */
    private function processEach(array $ids, Closure $process): void
    {
        $failed = [];

        foreach ($ids as $id) {
            try {
                $process($id);
            } catch (Throwable $e) {
                report($e);
                $failed[] = $id;
            }
        }

        if ($failed !== []) {
            throw new RuntimeException(sprintf('%s failed for: %s', class_basename(static::class), implode(', ', $failed)));
        }
    }
}
