<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\Events\QueryExecuted;
use Symfony\Component\HttpFoundation\Response;

class MeasureArtelynxPerformance
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!config('artelynx_operations.enabled') || $request->routeIs('platform.operations.*')) {
            return $next($request);
        }
        $start = hrtime(true);
        $metrics = (object) ['active'=>true, 'count'=>0, 'ms'=>0.0, 'groups'=>[]];
        // The listener captures only counters and keyed fingerprints, never bindings.
        DB::listen(static function (QueryExecuted $query) use ($metrics): void {
            if (!$metrics->active) return;
            $metrics->count++;
            $metrics->ms += $query->time;
            $hash = substr(hash_hmac('sha256', $query->sql, (string) config('app.key')), 0, 16);
            if (!isset($metrics->groups[$hash]) && count($metrics->groups) >= 100) return;
            $metrics->groups[$hash] ??= ['count'=>0,'ms'=>0.0];
            $metrics->groups[$hash]['count']++;
            $metrics->groups[$hash]['ms'] += $query->time;
        });
        $response = null;
        try {
            return $response = $next($request);
        } finally {
            $metrics->active = false;
            $duration = (hrtime(true)-$start)/1000000;
            $status = $response?->getStatusCode();
            if ($status === null || $status >= 400 || $duration >= config('artelynx_operations.slow_ms',500)
                || random_int(1,100) <= max(0,min(100,config('artelynx_operations.sample_percent',10)))) {
                uasort($metrics->groups, fn($a,$b)=>$b['ms'] <=> $a['ms']);
                try {
                    Log::channel('artelynx_performance')->info('Artelynx request', [
                        'route'=>$request->route()?->getName() ?? 'unnamed',
                        'status'=>$status, 'duration_ms'=>round($duration,1),
                        'sql_queries'=>$metrics->count,'sql_time_ms'=>round($metrics->ms,1),
                        'php_memory_peak_mb'=>round(memory_get_peak_usage(true)/1048576,1),
                        'query_groups'=>array_slice($metrics->groups,0,8,true),
                    ]);
                } catch (\Throwable) {
                    // A diagnostics disk failure must not break normal requests.
                }
            }
        }
    }
}
