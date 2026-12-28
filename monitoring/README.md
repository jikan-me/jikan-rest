# Jikan operations

Configure METRICS_API_KEY, METRICS_STORE (shared Redis for replicas) and
REQUEST_LOG_JSON=true. Scrape one instance per shared store every 15 seconds
using a bearer credential file and /metrics?format=prometheus over TLS.
Run the scheduler for five-minute catalogue samples and search:doctor
periodically for Typesense gap samples. Import grafana.json and select
Prometheus. Add alerts.yml to rule_files, tune expressions and durations
and configure a receiver in Alertmanager. Run promtool check rules alerts.yml
before deploying changes.

X-Trace-ID correlates requests with JSON logs. Valid W3C version 00 parents
supply the trace and parent span IDs. Server-Timing reports milliseconds.
Trace values never become metric labels. Counters are best effort under
contention. Request errors include client errors. Circuit state reflects
the configured cache and upstream failures use its rolling time window.
