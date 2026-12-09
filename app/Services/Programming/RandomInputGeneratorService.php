<?php

namespace App\Services\Programming;

class RandomInputGeneratorService
{
    /**
     * Gera entradas aleatórias para casos de teste de programação com base no schema configurado pelo professor.
     *
     * @param  array<int, array<string, mixed>>  $schemas
     * @return array<int, string>
     */
    public function generateProgrammingInputs(array $schemas, int $count = 3): array
    {
        if ($schemas === [] || $count <= 0) {
            return [];
        }

        $inputs = [];
        for ($i = 0; $i < $count; $i++) {
            $lines = [];
            foreach ($schemas as $param) {
                if (! is_array($param)) {
                    continue;
                }
                $lines[] = $this->generateValue($param);
            }
            $inputs[] = implode("\n", $lines);
        }

        return $inputs;
    }

    /**
     * Gera cadeias aleatórias a partir de um alfabeto para testes de Linguagens Formais e Autômatos.
     *
     * @param  array<int, string>  $alphabet
     * @return array<int, string>
     */
    public function generateAutomataStrings(
        array $alphabet,
        int $count = 10,
        int $minLength = 0,
        int $maxLength = 8
    ): array {
        $symbols = array_values(array_filter(array_map('strval', $alphabet), static fn (string $s): bool => $s !== ''));
        if ($symbols === [] || $count <= 0) {
            return [];
        }

        $minLen = max(0, $minLength);
        $maxLen = max($minLen, min(32, $maxLength));

        $generated = [];
        if ($minLen === 0) {
            $generated[''] = true;
        }

        $attempts = 0;
        $maxAttempts = $count * 6;
        while (count($generated) < $count && $attempts < $maxAttempts) {
            $attempts++;
            $length = random_int($minLen, $maxLen);
            $str = '';
            for ($j = 0; $j < $length; $j++) {
                $str .= $symbols[random_int(0, count($symbols) - 1)];
            }
            $generated[$str] = true;
        }

        return array_keys($generated);
    }

    /**
     * @param  array<string, mixed>  $param
     */
    private function generateValue(array $param): string
    {
        $type = (string) ($param['type'] ?? 'int');

        return match ($type) {
            'int' => (string) random_int(
                (int) ($param['min'] ?? 0),
                max((int) ($param['min'] ?? 0), (int) ($param['max'] ?? 100))
            ),
            'float' => $this->generateFloat(
                (float) ($param['min'] ?? 0.0),
                (float) ($param['max'] ?? 100.0),
                (int) ($param['precision'] ?? 2)
            ),
            'string' => $this->generateString(
                (int) ($param['min_length'] ?? 3),
                (int) ($param['max_length'] ?? 10),
                (string) ($param['charset'] ?? 'alpha')
            ),
            'int_list' => $this->generateIntList(
                (int) ($param['count_min'] ?? 2),
                (int) ($param['count_max'] ?? 6),
                (int) ($param['min'] ?? 0),
                (int) ($param['max'] ?? 50),
                (bool) ($param['include_count_prefix'] ?? true)
            ),
            'string_list' => $this->generateStringList(
                (int) ($param['count_min'] ?? 2),
                (int) ($param['count_max'] ?? 5),
                (int) ($param['min_length'] ?? 3),
                (int) ($param['max_length'] ?? 8),
                (string) ($param['charset'] ?? 'alpha'),
                (bool) ($param['include_count_prefix'] ?? true)
            ),
            default => (string) random_int(0, 100),
        };
    }

    private function generateFloat(float $min, float $max, int $precision): string
    {
        $actualMax = max($min, $max);
        $decimals = max(1, min(6, $precision));
        $scale = 10 ** $decimals;
        $value = random_int((int) round($min * $scale), (int) round($actualMax * $scale)) / $scale;

        return number_format($value, $decimals, '.', '');
    }

    private function generateString(int $minLength, int $maxLength, string $charset): string
    {
        $min = max(1, $minLength);
        $max = max($min, min(64, $maxLength));
        $length = random_int($min, $max);

        $pool = match ($charset) {
            'numeric' => '0123456789',
            'alnum' => 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789',
            'lower' => 'abcdefghijklmnopqrstuvwxyz',
            'upper' => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ',
            default => 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ',
        };

        $poolLen = strlen($pool);
        $result = '';
        for ($i = 0; $i < $length; $i++) {
            $result .= $pool[random_int(0, $poolLen - 1)];
        }

        return $result;
    }

    private function generateIntList(int $countMin, int $countMax, int $min, int $max, bool $includePrefix): string
    {
        $cMin = max(1, $countMin);
        $cMax = max($cMin, min(30, $countMax));
        $count = random_int($cMin, $cMax);
        $actualMax = max($min, $max);

        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $items[] = (string) random_int($min, $actualMax);
        }

        $line = implode(' ', $items);

        return $includePrefix ? $count."\n".$line : $line;
    }

    private function generateStringList(
        int $countMin,
        int $countMax,
        int $minLength,
        int $maxLength,
        string $charset,
        bool $includePrefix
    ): string {
        $cMin = max(1, $countMin);
        $cMax = max($cMin, min(20, $countMax));
        $count = random_int($cMin, $cMax);

        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $items[] = $this->generateString($minLength, $maxLength, $charset);
        }

        $lines = implode("\n", $items);

        return $includePrefix ? $count."\n".$lines : $lines;
    }
}
