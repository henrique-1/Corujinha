"""
Corujinha Isolated Sandbox Runner
Servico HTTP independente do PHP para compilacao e execucao isolada de codigo
(Portugol, C, C++, Java, Python, Node.js, Rust) e avaliacao de LFA.
"""

import ctypes
import hashlib
import hmac
import json
import os
import resource
import shutil
import subprocess
import tempfile
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from typing import Any, Dict, List, Optional, Tuple

from automata_engine import evaluate_automata_request

HOST = os.environ.get("SANDBOX_HOST", "0.0.0.0")
PORT = int(os.environ.get("SANDBOX_PORT", "4100"))
SECRET = os.environ.get("SANDBOX_RUNNER_SECRET", "")
MAX_STDOUT_BYTES = 64 * 1024
MAX_STDERR_BYTES = 16 * 1024
MAX_REQUEST_BYTES = 1024 * 1024  # 1 MB


def _harden_server_process() -> None:
    """Impede leitura de /proc/1/environ ou ptrace contra o processo servidor."""
    try:
        libc = ctypes.CDLL("libc.so.6")
        libc.prctl(4, 0, 0, 0, 0)  # PR_SET_DUMPABLE = 0
    except Exception:
        pass


def _make_preexec_limits(cpu_seconds: int, memory_mb: int, allow_multi_thread: bool = False):
    """Aplica limites de kernel POSIX antes do exec do processo do aluno."""
    mem_bytes = max(64, memory_mb) * 1024 * 1024
    nproc_limit = 64 if allow_multi_thread else 32

    def _apply() -> None:
        resource.setrlimit(resource.RLIMIT_CPU, (cpu_seconds, cpu_seconds + 1))
        resource.setrlimit(resource.RLIMIT_FSIZE, (4 * 1024 * 1024, 4 * 1024 * 1024))
        try:
            resource.setrlimit(resource.RLIMIT_NPROC, (nproc_limit, nproc_limit))
        except Exception:
            pass
        if not allow_multi_thread:
            # Java/Node/Rust runtime threads precisam de espaco virtual maior;
            # para C/C++/Python aplicamos RLIMIT_AS estrito.
            resource.setrlimit(resource.RLIMIT_AS, (mem_bytes, mem_bytes))

    return _apply


def _compile_source(
    language: str, source_code: str, workdir: str
) -> Tuple[Optional[List[str]], Optional[str], bool]:
    """
    Prepara/compila o codigo no diretorio temporario isolado.
    Retorna (comando_execucao, erro_compilacao, allow_multi_thread).
    """
    if language == "python":
        src = os.path.join(workdir, "main.py")
        with open(src, "w", encoding="utf-8") as f:
            f.write(source_code)
        return (["python3", "-I", src], None, False)

    if language == "portugol":
        src = os.path.join(workdir, "main.por")
        with open(src, "w", encoding="utf-8") as f:
            f.write(source_code)
        return (
            [
                "java",
                "-Xmx192m",
                "-Dfile.encoding=UTF-8",
                f"-Djava.io.tmpdir={workdir}",
                "-cp",
                "/opt/portugol/*:/opt/portugol/lib/*",
                "br.univali.portugol.Console",
                "-no-wait",
                src,
            ],
            None,
            True,
        )

    if language == "nodejs":
        src = os.path.join(workdir, "main.js")
        with open(src, "w", encoding="utf-8") as f:
            f.write(source_code)
        return (["node", "--max-old-space-size=128", src], None, True)

    if language == "c":
        src = os.path.join(workdir, "main.c")
        exe = os.path.join(workdir, "main")
        with open(src, "w", encoding="utf-8") as f:
            f.write(source_code)
        proc = subprocess.run(
            ["gcc", "-O2", "-std=c17", src, "-lm", "-o", exe],
            cwd=workdir,
            env={"PATH": "/usr/bin:/bin"},
            capture_output=True,
            text=True,
            timeout=10,
        )
        if proc.returncode != 0:
            return (None, proc.stderr[:MAX_STDERR_BYTES], False)
        return ([exe], None, False)

    if language == "cpp":
        src = os.path.join(workdir, "main.cpp")
        exe = os.path.join(workdir, "main")
        with open(src, "w", encoding="utf-8") as f:
            f.write(source_code)
        proc = subprocess.run(
            ["g++", "-O2", "-std=c++17", src, "-lm", "-o", exe],
            cwd=workdir,
            env={"PATH": "/usr/bin:/bin"},
            capture_output=True,
            text=True,
            timeout=10,
        )
        if proc.returncode != 0:
            return (None, proc.stderr[:MAX_STDERR_BYTES], False)
        return ([exe], None, False)

    if language == "java":
        src = os.path.join(workdir, "Main.java")
        with open(src, "w", encoding="utf-8") as f:
            f.write(source_code)
        proc = subprocess.run(
            ["javac", "-encoding", "UTF-8", src],
            cwd=workdir,
            env={"PATH": "/usr/bin:/bin"},
            capture_output=True,
            text=True,
            timeout=15,
        )
        if proc.returncode != 0:
            return (None, proc.stderr[:MAX_STDERR_BYTES], True)
        return (["java", "-Xmx128m", "-cp", workdir, "Main"], None, True)

    if language == "rust":
        src = os.path.join(workdir, "main.rs")
        exe = os.path.join(workdir, "main")
        with open(src, "w", encoding="utf-8") as f:
            f.write(source_code)
        proc = subprocess.run(
            ["rustc", "-O", src, "-o", exe],
            cwd=workdir,
            env={"PATH": "/usr/bin:/bin"},
            capture_output=True,
            text=True,
            timeout=15,
        )
        if proc.returncode != 0:
            return (None, proc.stderr[:MAX_STDERR_BYTES], True)
        return ([exe], None, True)

    return (None, f"Linguagem nao suportada: {language}", False)


def execute_batch(payload: Dict[str, Any]) -> Dict[str, Any]:
    language = str(payload.get("language", "python")).lower()
    source_code = str(payload.get("source_code", ""))
    inputs: List[str] = [str(x) for x in payload.get("inputs", [""])]
    timeout_ms = max(500, min(10000, int(payload.get("timeout_ms", 3000))))
    memory_mb = max(64, min(512, int(payload.get("memory_limit_mb", 128))))

    workdir = tempfile.mkdtemp(prefix="corujinha_run_")
    try:
        cmd, comp_err, allow_mt = _compile_source(language, source_code, workdir)
        if comp_err is not None or cmd is None:
            return {
                "ok": False,
                "compilation_error": comp_err or "Falha desconhecida de compilacao.",
                "results": [],
            }

        results = []
        timeout_sec = timeout_ms / 1000.0
        cpu_sec = max(1, int(timeout_sec) + 1)

        for stdin_data in inputs:
            t0 = time.monotonic()
            timed_out = False
            stdout = ""
            stderr = ""
            exit_code = -1

            try:
                proc = subprocess.run(
                    cmd,
                    input=stdin_data,
                    cwd=workdir,
                    env={},  # Ambiente completamente vazio: isola variaveis da VPS
                    capture_output=True,
                    text=True,
                    timeout=timeout_sec,
                    preexec_fn=_make_preexec_limits(cpu_sec, memory_mb, allow_mt),
                )
                stdout = (proc.stdout or "")[:MAX_STDOUT_BYTES]
                stderr = (proc.stderr or "")[:MAX_STDERR_BYTES]
                exit_code = proc.returncode
            except subprocess.TimeoutExpired as exc:
                timed_out = True
                stdout = (exc.stdout.decode("utf-8", errors="replace") if isinstance(exc.stdout, bytes) else (exc.stdout or ""))[:MAX_STDOUT_BYTES]
                stderr = "Tempo limite de execucao excedido."
                exit_code = 124
            except Exception as exc:
                stderr = str(exc)[:MAX_STDERR_BYTES]

            elapsed_ms = int((time.monotonic() - t0) * 1000)
            results.append({
                "stdout": stdout,
                "stderr": stderr,
                "exit_code": exit_code,
                "timed_out": timed_out,
                "execution_time_ms": elapsed_ms,
            })

        return {
            "ok": True,
            "compilation_error": None,
            "results": results,
        }
    finally:
        shutil.rmtree(workdir, ignore_errors=True)


class SandboxHandler(BaseHTTPRequestHandler):
    def log_message(self, format: str, *args: Any) -> None:
        return

    def _send_json(self, status: int, data: Dict[str, Any]) -> None:
        raw = json.dumps(data, ensure_ascii=False).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(raw)))
        self.end_headers()
        self.wfile.write(raw)

    def _verify_signature(self, body: bytes) -> bool:
        if not SECRET:
            return True
        sig = self.headers.get("X-Sandbox-Signature", "")
        expected = hmac.new(SECRET.encode("utf-8"), body, hashlib.sha256).hexdigest()
        return hmac.compare_digest(sig, expected)

    def do_GET(self) -> None:
        if self.path == "/health":
            self._send_json(200, {"status": "ok"})
            return
        self._send_json(404, {"error": "Not found"})

    def do_POST(self) -> None:
        try:
            length = int(self.headers.get("Content-Length", "0"))
        except ValueError:
            self._send_json(400, {"error": "Invalid Content-Length"})
            return

        if length < 0 or length > MAX_REQUEST_BYTES:
            self._send_json(413, {"error": "Payload too large"})
            return

        body = self.rfile.read(length)

        if not self._verify_signature(body):
            self._send_json(401, {"error": "Invalid signature"})
            return

        try:
            payload = json.loads(body.decode("utf-8"))
        except Exception:
            self._send_json(400, {"error": "Invalid JSON"})
            return

        if self.path == "/v1/execute":
            self._send_json(200, execute_batch(payload))
            return

        if self.path == "/v1/automata/evaluate":
            self._send_json(200, evaluate_automata_request(payload))
            return

        self._send_json(404, {"error": "Not found"})


if __name__ == "__main__":
    _harden_server_process()
    server = ThreadingHTTPServer((HOST, PORT), SandboxHandler)
    print(f"Corujinha Sandbox Runner listening on http://{HOST}:{PORT}")
    server.serve_forever()
