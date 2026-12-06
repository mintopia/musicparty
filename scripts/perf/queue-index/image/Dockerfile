FROM musicparty:perf
USER root
RUN install-php-extensions excimer
COPY PerfProbe.php PerfMiddleware.php /app/app/Perf/
RUN sed -i 's/^return \[/return [\n    App\\Perf\\PerfProbe::class,/' /app/bootstrap/providers.php
