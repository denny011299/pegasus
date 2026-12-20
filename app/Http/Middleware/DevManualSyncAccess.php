<?php

namespace App\Http\Middleware;

use App\Support\DevManualSyncGate;
use Closure;
use Illuminate\Http\Request;

class DevManualSyncAccess
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(DevManualSyncGate::available(), 404);

        $needsUnlock = ! $request->routeIs(['devManualSync', 'devManualSyncArmada', 'devManualSyncProduct', 'devManualSyncUnlock']);
        if ($needsUnlock && ! DevManualSyncGate::unlocked()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['status' => -1, 'message' => 'Halaman masih terkunci.'], 403);
            }

            return redirect()->route('devManualSync');
        }

        return $next($request);
    }
}
