<?php

namespace App\Infrastructure\Telemetry;

use Psr\Log\LoggerInterface;

/**
 * Thin HTTP client for Prometheus /api/v1/query endpoint.
 *
 * Note: promphp/prometheus_client_php is used for WRITING metrics
 * (counters, gauges, histograms via CollectorRegistry).
 * It does not provide a query API — that's the Prometheus server's job.
 * So we use a plain HTTP client here to READ metrics back
 * for ProviderDegradationDetector.
 */
final class PrometheusQueryClient
{
    public function __construct(
        private readonly string          $prometheusBaseUrl,
        private readonly LoggerInterface $logger,
        private readonly int             $timeoutSeconds = 3,
    ) {}

    /**
     * Executes an instant PromQL query and returns the scalar result.
     * Returns null if query returns no data or on error.
     *
     * Example:
     *   $client->instantQuery("rate(sequence_emails_total[5m])")
     *   → 0.42
     */
    public function instantQuery(string $promql): ?float
    {
        $url = rtrim($this->prometheusBaseUrl, '/')
            . '/api/v1/query?'
            . http_build_query(['query' => $promql]);

        $context = stream_context_create([
            'http' => [
                'method'  => 'GET',
                'timeout' => $this->timeoutSeconds,
                'header'  => 'Accept: application/json',
            ],
        ]);

        $raw = @file_get_contents($url, false, $context);

        if ($raw === false) {
            $this->logger->warning('prometheus_query_client.request_failed', [
                'promql' => $promql,
                'url'    => $url,
            ]);
            return null;
        }

        return $this->parseScalar($raw, $promql);
    }

    /**
     * Prometheus instant query response shape:
     * {
     *   "status": "success",
     *   "data": {
     *     "resultType": "vector",
     *     "result": [
     *       { "metric": {...}, "value": [timestamp, "0.42"] }
     *     ]
     *   }
     * }
     *
     * We take the first result's value[1] as float.
     * Returns null if result is empty (metric has no data yet).
     */
    private function parseScalar(string $raw, string $promql): ?float
    {
        $decoded = json_decode($raw, true);

        if (($decoded['status'] ?? '') !== 'success') {
            $this->logger->warning('prometheus_query_client.bad_status', [
                'promql'   => $promql,
                'response' => $raw,
            ]);
            return null;
        }

        $result = $decoded['data']['result'] ?? [];

        if (empty($result)) {
            // Metric exists but no data points in the window — treat as 0
            return 0.0;
        }

        $value = $result[0]['value'][1] ?? null;

        if ($value === null) {
            return null;
        }

        return (float) $value;
    }
}
