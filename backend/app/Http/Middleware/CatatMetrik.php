<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Prometheus\CollectorRegistry;
use Prometheus\Storage\InMemory;

class CatatMetrik
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        // Catat jumlah request berdasarkan method dan status HTTP
        $registry = app(CollectorRegistry::class);
        $counter = $registry->getOrRegisterCounter(
            'app',
            'http_requests_total',
            'Jumlah permintaan HTTP',
            ['method', 'status']
        );
        $counter->inc([$request->method(), (string) $response->getStatusCode()]);

        return $response;
    }
}