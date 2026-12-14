<?php

namespace App\Security;

use Illuminate\Support\Facades\Cache;

final class AccountAttemptLimits
{
    private function key(string $email, string $action): string
    {
        return 'core-account-attempts:'.$action.':'.hash('sha256', strtolower(trim($email)));
    }

    public function admit(string $email, string $action): int
    {
        if (! in_array($action, ['login', 'reset'], true)) {
            throw new \RuntimeException('ACCOUNT_LIMIT_ACTION_INVALID');
        }
        if (app()->environment('production') && ! in_array(config('cache.stores.'.config('cache.default').'.driver'), ['database', 'redis', 'file'], true)) {
            throw new \RuntimeException('ACCOUNT_LIMIT_STORAGE_UNAVAILABLE');
        }
        $key = $this->key($email, $action);

        return Cache::lock($key.':lock', 10)->block(2, function () use ($key): int {
            $state = Cache::get($key, ['attempts' => 0, 'tier' => 0, 'until' => 0]);
            $time = now()->getTimestamp();
            if (! is_array($state) || array_keys($state) !== ['attempts', 'tier', 'until'] || ! is_int($state['attempts']) || ! is_int($state['tier']) || ! is_int($state['until']) || $state['attempts'] < 0 || $state['attempts'] > 4 || $state['tier'] < 0 || $state['tier'] > 5 || $state['until'] < 0) {
                throw new \RuntimeException('ACCOUNT_LIMIT_STATE_INVALID');
            }
            if ($state['until'] > $time) {
                return $state['until'] - $time;
            }
            if ($state['tier'] > 0) {
                $state['tier'] = min(5, $state['tier'] + 1);
                $state['until'] = $time + match ($state['tier']) {
                    2 => 600,3 => 1200,4 => 2400,default => 3600
                };
            } else {
                $state['attempts']++;
                if ($state['attempts'] >= 4) {
                    $state['tier'] = 1;
                    $state['until'] = $time + 60;
                }
            }
            Cache::put($key, $state, now()->addDay());

            return 0;
        });
    }

    public function clear(string $email, string $action): void
    {
        $key = $this->key($email, $action);
        Cache::lock($key.':lock', 10)->block(2, fn () => Cache::forget($key));
    }
}
