<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

// Read metrics from the same Redis that SequenceMetricsCollector writes.
// This process is isolated from php-fpm - it runs even if the workers are down.
$redisHost = $_ENV['REDIS_HOST'] ?? 'redis';
$redisPort = (int) ($_ENV['REDIS_PORT'] ?? 6379);

try {
    $redis = new Redis();
    $redis->connect($redisHost, $redisPort, timeout: 1.0);

    $registry = \Prometheus\CollectorRegistry::getDefault(
        new \Prometheus\Storage\Redis([
            'host' => $redisHost,
            'port' => $redisPort,
        ])
    );

    $renderer = new \Prometheus\RenderTextFormat();
    $output   = $renderer->render($registry->getMetricFamilySamples());

    header('Content-Type: ' . \Prometheus\RenderTextFormat::MIME_TYPE);
    http_response_code(200);
    echo $output;

} catch (\Throwable $e) {
    // Redis is unavailable - return 503 so Prometheus marks scrape as failed,
    // rather than writing empty metrics as zero values.
    http_response_code(503);
    header('Content-Type: text/plain');
    echo '# ERROR: ' . $e->getMessage() . "\n";
}
