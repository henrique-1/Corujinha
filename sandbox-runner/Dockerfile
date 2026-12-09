FROM debian:bookworm-slim

ENV DEBIAN_FRONTEND=noninteractive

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

WORKDIR /opt/sandbox-runner
COPY server.py portugol_transpiler.py automata_engine.py ./

USER sandbox

EXPOSE 4100

CMD ["python3", "/opt/sandbox-runner/server.py"]
