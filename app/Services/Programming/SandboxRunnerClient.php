<?php

namespace App\Services\Programming;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class SandboxRunnerClient
{
    public const SUPPORTED_LANGUAGES = [
        'portugol',
        'c',
        'cpp',
        'java',
        'python',
        'nodejs',
        'rust',
    ];

    /**
     * Executa um código-fonte em lote para uma lista de entradas stdin dentro da VM/sandbox isolada.
     *
     * @param  array<int, string>  $inputs
     * @return array{
     *     ok: bool,
     *     compilation_error: ?string,
     *     results: array<int, array{
     *         stdout: string,
     *         stderr: string,
     *         exit_code: int,
     *         timed_out: bool,
     *         execution_time_ms: int
     *     }>
     * }
     */
    public function executeBatch(
        string $language,
        string $sourceCode,
        array $inputs,
        int $timeoutMs = 8000,
        int $memoryLimitMb = 128
    ): array {
        $payload = [
            'language' => $language,
            'source_code' => $sourceCode,
            'inputs' => array_values(array_map(static fn ($input): string => (string) $input, $inputs)),
            'timeout_ms' => $timeoutMs,
            'memory_limit_mb' => $memoryLimitMb,
        ];

        return $this->post('/v1/execute', $payload);
    }

    /**
     * Avalia expressões regulares e autômatos (AFD, AFN, AP, MT) no motor isolado.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function evaluateAutomata(array $payload): array
    {
        return $this->post('/v1/automata/evaluate', $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function post(string $path, array $payload): array
    {
        $baseUrl = rtrim((string) config('services.sandbox_runner.url', 'http://127.0.0.1:4100'), '/');
        $secret = (string) config('services.sandbox_runner.secret', '');
        $timeout = max(5, (int) config('services.sandbox_runner.timeout_seconds', 45));

        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        if ($secret !== '') {
            $headers['X-Sandbox-Signature'] = hash_hmac('sha256', $body, $secret);
        }

        $response = Http::withHeaders($headers)
            ->timeout($timeout)
            ->withBody($body, 'application/json')
            ->post($baseUrl.$path);

        if (! $response->successful()) {
            throw new RuntimeException(sprintf(
                'Sandbox runner retornou erro HTTP %d: %s',
                $response->status(),
                mb_substr($response->body(), 0, 500)
            ));
        }

        $decoded = $response->json();
        if (! is_array($decoded)) {
            throw new RuntimeException('Resposta inválida do serviço de execução isolada.');
        }

        return $decoded;
    }
}
