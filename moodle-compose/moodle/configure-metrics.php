<?php
define('CLI_SCRIPT', true);
require('/var/www/moodle/config.php');

// Disable token authentication.
set_config('prometheus_token', '', 'monitoringexporter_prometheus');

// Register and enable all metrics.
$manager = \core\di::get(\tool_monitoring\local\metrics_manager::class);
$manager->sync();

$DB->set_field(\tool_monitoring\local\metric_record::TABLE, 'enabled', 1);

$manager->sync();

echo "Prometheus metrics enabled\n";
# curl https://[moodle]/r.php/monitoringexporter_prometheus/metrics