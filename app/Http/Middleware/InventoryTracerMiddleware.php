<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class InventoryTracerMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $traceId = $request->header('X-Trace-ID', 'TRACE-UNKNOWN');

        try {
            $response = $next($request);

            $content = $response->getContent();
            $responseData = json_decode($content, true) ?? $content;

            $logPayload = [
                'timestamp'           => now()->format('Y-m-d H:i:s.v'),
                'trace_id'            => $traceId,
                'service'             => 'INVENTORY-SERVICE (' . gethostname() . ')',
                'endpoint'            => $request->method() . ' /' . $request->path(),
                'parameters_received' => $request->except(['password', 'token']),
                'output_returned'     => is_array($responseData) ? $responseData : ['raw_output' => substr((string)$responseData, 0, 200)],
                'status'              => 'Stock reserved and checked successfully'
            ];

            Log::channel('single')->info('TRACE_JSON::' . json_encode($logPayload, JSON_UNESCAPED_UNICODE));

            return $response->header('X-Trace-ID', $traceId);

        } catch (\Throwable $e) {
            Log::error('Inventory Tracer Error: ' . $e->getMessage());
            throw $e;
        }
    }
}