# Observability

The image includes the OpenTelemetry PHP extension, and the project requires the OpenTelemetry libraries. Protobuf and
gRPC transports both work. Add these to `.env` and run a collector alongside the stack:

```dotenv
OTEL_PHP_AUTOLOAD_ENABLED=true
OTEL_SERVICE_NAME=musicparty
OTEL_EXPORTER_OTLP_ENDPOINT=http://collector:4317
```

The image sets `OTEL_PHP_EXCLUDED_URLS` to skip busy URLs that add nothing to monitoring (`pulse`, `horizon/.*`,
`api/v1/ping`, `_ignition/.*`, `_debugbar/.*`).

Add a collector service to your compose file:

```yaml
  collector:
    image: otel/opentelemetry-collector-contrib
    restart: unless-stopped
    volumes:
      - ./collector.yml:/etc/otelcol-contrib/config.yaml
```

A minimal `collector.yml` that prints everything it receives. Swap the `debug` exporter for your backend:

```yaml
receivers:
  otlp:
    protocols:
      grpc:
        endpoint: 0.0.0.0:4317
      http:
        endpoint: 0.0.0.0:4318

processors:
  batch:

exporters:
  debug:

service:
  pipelines:
    traces:
      receivers: [otlp]
      processors: [batch]
      exporters: [debug]
    metrics:
      receivers: [otlp]
      processors: [batch]
      exporters: [debug]
    logs:
      receivers: [otlp]
      processors: [batch]
      exporters: [debug]
```

Admins can also open Pulse at `/pulse` and Horizon at `/horizon`.
