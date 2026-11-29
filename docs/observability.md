# Observability

The production image includes the OpenTelemetry PHP extension, the grpc extension and the OpenTelemetry libraries
(`open-telemetry/sdk`, the OTLP exporter, `opentelemetry-auto-laravel` and `transport-grpc`). The libraries are listed
under `suggest` in `composer.json` rather than required, so a plain `composer install` does not pull them in; the
production Dockerfile installs them at pinned versions. Protobuf and gRPC transports both work. Add these to `.env`
and run a collector alongside the stack:

```dotenv
OTEL_PHP_AUTOLOAD_ENABLED=true
OTEL_SERVICE_NAME=musicparty
OTEL_EXPORTER_OTLP_ENDPOINT=http://collector:4317
```

OpenTelemetry stays optional at runtime. The image's `10-otel` entrypoint hook turns `OTEL_PHP_AUTOLOAD_ENABLED` off
when `open-telemetry/sdk` is not installed, and also when `OTEL_EXPORTER_OTLP_PROTOCOL=grpc` is set but the grpc
extension or `transport-grpc` is missing. Without a gRPC transport, set `OTEL_EXPORTER_OTLP_PROTOCOL=http/protobuf` and
point `OTEL_EXPORTER_OTLP_ENDPOINT` at the collector's HTTP port (4318). To use OpenTelemetry outside the image, run
`composer require` for the suggested packages.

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
