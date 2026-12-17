<?php

namespace App\Services\Auth;

use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Session;
use Throwable;

/**
 * Keeps data of the StuMV API in the user's session, shared by StuMV 1 and 2.
 */
trait CachesStumvData
{
    /**
     * Returns the cached data while it is fresh and refreshes it afterwards, so changed
     * memberships arrive without a new login. If StuMV fails, the last known data of this
     * session stays in use (empty if there is none) and StuMV is only asked again after a
     * short pause, so an outage neither revokes permissions nor slows down every page.
     *
     * @param  Closure(): Collection  $fetch
     */
    private function rememberStumvData(string $sessionKey, Closure $fetch): Collection
    {
        $cached = Session::get($sessionKey);

        if ($cached !== null && now()->getTimestamp() < $cached['refresh_at']) {
            return collect($cached['data']);
        }

        try {
            return $this->putStumvData($sessionKey, $fetch());
        } catch (Throwable $e) {
            report($e);

            return $this->putStumvData($sessionKey, collect($cached['data'] ?? []), minutes: 1);
        }
    }

    private function putStumvData(string $sessionKey, Collection $data, int $minutes = 15): Collection
    {
        Session::put($sessionKey, [
            'data' => $data->all(),
            'refresh_at' => now()->addMinutes($minutes)->getTimestamp(),
        ]);

        return $data;
    }
}
