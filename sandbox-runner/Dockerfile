FROM eclipse-temurin:8-jdk AS portugol-builder

RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    ca-certificates \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /src
RUN git clone --depth 1 --branch v2.7.5 https://github.com/UNIVALI-LITE/Portugol-Studio.git . \
    && chmod +x gradlew \
    && ./gradlew :portugol-console:jar --no-daemon

FROM debian:bookworm-slim

ENV DEBIAN_FRONTEND=noninteractive \
    PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1

RUN apt-get update && apt-get install -y --no-install-recommends \
    python3 \
    gcc \
    g++ \
    openjdk-17-jdk-headless \
    nodejs \
    rustc \
    ca-certificates \
    && rm -rf /var/lib/apt/lists/*

RUN useradd --create-home --shell /bin/bash --uid 10001 sandbox

WORKDIR /opt/portugol
COPY --from=portugol-builder --chown=sandbox:sandbox /src/console/build/libs/ ./
RUN chmod 0755 /opt/portugol /opt/portugol/lib \
    && chmod 0644 /opt/portugol/*.jar /opt/portugol/lib/*.jar

WORKDIR /opt/sandbox-runner
COPY --chown=sandbox:sandbox server.py automata_engine.py ./
RUN chmod 0755 /opt/sandbox-runner && chmod 0644 /opt/sandbox-runner/*.py

USER sandbox

EXPOSE 4100

CMD ["python3", "/opt/sandbox-runner/server.py"]
