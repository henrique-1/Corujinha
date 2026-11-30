<?php

namespace App\Support;

/**
 * Taxonomia oficial de categorias e funções sintáticas para questões de Língua Portuguesa.
 */
final class SyntacticAnalysisTaxonomy
{
    /**
     * Retorna as categorias pedagógicas com suas respectivas classificações.
     *
     * @return array<string, array{
     *     key: string,
     *     label: string,
     *     short_label: string,
     *     description: string,
     *     items: array<int, array{key: string, label: string, short_label: string, group?: string}>
     * }>
     */
    public static function categories(): array
    {
        return [
            'objetos_complementos_adjuntos' => [
                'key' => 'objetos_complementos_adjuntos',
                'label' => 'Objetos, complementos e adjuntos',
                'short_label' => 'Objetos / Complementos / Adjuntos',
                'description' => 'Classificação de termos ligados ao verbo ou ao nome.',
                'items' => [
                    ['key' => 'objeto_direto', 'label' => 'Objeto Direto (OD)', 'short_label' => 'OD'],
                    ['key' => 'objeto_indireto', 'label' => 'Objeto Indireto (OI)', 'short_label' => 'OI'],
                    ['key' => 'complemento_nominal', 'label' => 'Complemento Nominal (CN)', 'short_label' => 'CN'],
                    ['key' => 'agente_passiva', 'label' => 'Agente da Passiva', 'short_label' => 'Ag. da Passiva'],
                    ['key' => 'adjunto_adnominal', 'label' => 'Adjunto Adnominal', 'short_label' => 'Adj. Adnominal'],
                    ['key' => 'adjunto_adverbial', 'label' => 'Adjunto Adverbial', 'short_label' => 'Adj. Adverbial'],
                    ['key' => 'aposto', 'label' => 'Aposto', 'short_label' => 'Aposto'],
                    ['key' => 'vocativo', 'label' => 'Vocativo', 'short_label' => 'Vocativo'],
                ],
            ],
            'adjunto_predicativo' => [
                'key' => 'adjunto_predicativo',
                'label' => 'Adjunto adnominal, adjunto adverbial e predicativo',
                'short_label' => 'Adjuntos e Predicativos',
                'description' => 'Distinção entre adjuntos e predicativos na oração.',
                'items' => [
                    ['key' => 'adjunto_adnominal', 'label' => 'Adjunto Adnominal', 'short_label' => 'Adj. Adnominal'],
                    ['key' => 'adjunto_adverbial', 'label' => 'Adjunto Adverbial', 'short_label' => 'Adj. Adverbial'],
                    ['key' => 'predicativo_sujeito', 'label' => 'Predicativo do Sujeito', 'short_label' => 'Pred. do Sujeito'],
                    ['key' => 'predicativo_objeto', 'label' => 'Predicativo do Objeto', 'short_label' => 'Pred. do Objeto'],
                ],
            ],
            'verbos_transitividade' => [
                'key' => 'verbos_transitividade',
                'label' => 'Verbos e suas transitividades',
                'short_label' => 'Transitividade Verbal',
                'description' => 'Classificação da predicação e transitividade verbal.',
                'items' => [
                    ['key' => 'vi', 'label' => 'Verbo Intransitivo (VI)', 'short_label' => 'VI'],
                    ['key' => 'vtd', 'label' => 'Verbo Transitivo Direto (VTD)', 'short_label' => 'VTD'],
                    ['key' => 'vti', 'label' => 'Verbo Transitivo Indireto (VTI)', 'short_label' => 'VTI'],
                    ['key' => 'vtdi', 'label' => 'Verbo Transitivo Direto e Indireto (VTDI)', 'short_label' => 'VTDI'],
                    ['key' => 'vl', 'label' => 'Verbo de Ligação (VL)', 'short_label' => 'VL'],
                    ['key' => 'verbo_impessoal', 'label' => 'Verbo Impessoal', 'short_label' => 'Impessoal'],
                ],
            ],
            'vozes_verbais' => [
                'key' => 'vozes_verbais',
                'label' => 'Vozes verbais',
                'short_label' => 'Vozes Verbais',
                'description' => 'Relação entre o sujeito e a ação expressa pelo verbo.',
                'items' => [
                    ['key' => 'voz_ativa', 'label' => 'Voz Ativa', 'short_label' => 'Ativa'],
                    ['key' => 'voz_passiva_analitica', 'label' => 'Voz Passiva Analítica', 'short_label' => 'Passiva Analítica'],
                    ['key' => 'voz_passiva_sintetica', 'label' => 'Voz Passiva Sintética', 'short_label' => 'Passiva Sintética'],
                    ['key' => 'voz_reflexiva', 'label' => 'Voz Reflexiva', 'short_label' => 'Reflexiva'],
                    ['key' => 'voz_reciproca', 'label' => 'Voz Recíproca', 'short_label' => 'Recíproca'],
                ],
            ],
            'oracoes_coordenadas' => [
                'key' => 'oracoes_coordenadas',
                'label' => 'Orações coordenadas',
                'short_label' => 'Orações Coordenadas',
                'description' => 'Classificação das orações independentes no período composto.',
                'items' => [
                    ['key' => 'coord_assindetica', 'label' => 'Oração Coordenada Assindética', 'short_label' => 'Assindética'],
                    ['key' => 'coord_aditiva', 'label' => 'Oração Coordenada Aditiva', 'short_label' => 'Aditiva'],
                    ['key' => 'coord_adversativa', 'label' => 'Oração Coordenada Adversativa', 'short_label' => 'Adversativa'],
                    ['key' => 'coord_alternativa', 'label' => 'Oração Coordenada Alternativa', 'short_label' => 'Alternativa'],
                    ['key' => 'coord_conclusiva', 'label' => 'Oração Coordenada Conclusiva', 'short_label' => 'Conclusiva'],
                    ['key' => 'coord_explicativa', 'label' => 'Oração Coordenada Explicativa', 'short_label' => 'Explicativa'],
                ],
            ],
            'oracoes_subordinadas' => [
                'key' => 'oracoes_subordinadas',
                'label' => 'Orações subordinadas',
                'short_label' => 'Orações Subordinadas',
                'description' => 'Classificação geral ou específica de orações subordinadas.',
                'items' => [
                    ['key' => 'oracao_principal', 'label' => 'Oração Principal', 'short_label' => 'Oração Principal'],
                    ['key' => 'sub_substantiva', 'label' => 'Oração Subordinada Substantiva (Geral)', 'short_label' => 'Sub. Substantiva', 'group' => 'Substantivas'],
                    ['key' => 'sub_subst_subjetiva', 'label' => 'Subordinada Substantiva Subjetiva', 'short_label' => 'Subst. Subjetiva', 'group' => 'Substantivas'],
                    ['key' => 'sub_subst_objetiva_direta', 'label' => 'Subordinada Substantiva Objetiva Direta', 'short_label' => 'Subst. Obj. Direta', 'group' => 'Substantivas'],
                    ['key' => 'sub_subst_objetiva_indireta', 'label' => 'Subordinada Substantiva Objetiva Indireta', 'short_label' => 'Subst. Obj. Indireta', 'group' => 'Substantivas'],
                    ['key' => 'sub_subst_completiva_nominal', 'label' => 'Subordinada Substantiva Completiva Nominal', 'short_label' => 'Subst. Comp. Nominal', 'group' => 'Substantivas'],
                    ['key' => 'sub_subst_predicativa', 'label' => 'Subordinada Substantiva Predicativa', 'short_label' => 'Subst. Predicativa', 'group' => 'Substantivas'],
                    ['key' => 'sub_subst_apositiva', 'label' => 'Subordinada Substantiva Apositiva', 'short_label' => 'Subst. Apositiva', 'group' => 'Substantivas'],

                    ['key' => 'sub_adjetiva', 'label' => 'Oração Subordinada Adjetiva (Geral)', 'short_label' => 'Sub. Adjetiva', 'group' => 'Adjetivas'],
                    ['key' => 'sub_adj_restritiva', 'label' => 'Subordinada Adjetiva Restritiva', 'short_label' => 'Adj. Restritiva', 'group' => 'Adjetivas'],
                    ['key' => 'sub_adj_explicativa', 'label' => 'Subordinada Adjetiva Explicativa', 'short_label' => 'Adj. Explicativa', 'group' => 'Adjetivas'],

                    ['key' => 'sub_adverbial', 'label' => 'Oração Subordinada Adverbial (Geral)', 'short_label' => 'Sub. Adverbial', 'group' => 'Adverbiais'],
                    ['key' => 'sub_adv_causal', 'label' => 'Subordinada Adverbial Causal', 'short_label' => 'Adv. Causal', 'group' => 'Adverbiais'],
                    ['key' => 'sub_adv_comparativa', 'label' => 'Subordinada Adverbial Comparativa', 'short_label' => 'Adv. Comparativa', 'group' => 'Adverbiais'],
                    ['key' => 'sub_adv_concessiva', 'label' => 'Subordinada Adverbial Concessiva', 'short_label' => 'Adv. Concessiva', 'group' => 'Adverbiais'],
                    ['key' => 'sub_adv_condicional', 'label' => 'Subordinada Adverbial Condicional', 'short_label' => 'Adv. Condicional', 'group' => 'Adverbiais'],
                    ['key' => 'sub_adv_conformativa', 'label' => 'Subordinada Adverbial Conformativa', 'short_label' => 'Adv. Conformativa', 'group' => 'Adverbiais'],
                    ['key' => 'sub_adv_consecutiva', 'label' => 'Subordinada Adverbial Consecutiva', 'short_label' => 'Adv. Consecutiva', 'group' => 'Adverbiais'],
                    ['key' => 'sub_adv_final', 'label' => 'Subordinada Adverbial Final', 'short_label' => 'Adv. Final', 'group' => 'Adverbiais'],
                    ['key' => 'sub_adv_proporcional', 'label' => 'Subordinada Adverbial Proporcional', 'short_label' => 'Adv. Proporcional', 'group' => 'Adverbiais'],
                    ['key' => 'sub_adv_temporal', 'label' => 'Subordinada Adverbial Temporal', 'short_label' => 'Adv. Temporal', 'group' => 'Adverbiais'],
                ],
            ],
            'termos_essenciais' => [
                'key' => 'termos_essenciais',
                'label' => 'Termos essenciais da oração',
                'short_label' => 'Sujeito e Predicado',
                'description' => 'Identificação e classificação de sujeito, núcleo e predicado.',
                'items' => [
                    ['key' => 'sujeito', 'label' => 'Sujeito (Geral)', 'short_label' => 'Sujeito', 'group' => 'Sujeito'],
                    ['key' => 'sujeito_simples', 'label' => 'Sujeito Simples', 'short_label' => 'Suj. Simples', 'group' => 'Sujeito'],
                    ['key' => 'sujeito_composto', 'label' => 'Sujeito Composto', 'short_label' => 'Suj. Composto', 'group' => 'Sujeito'],
                    ['key' => 'sujeito_oculto', 'label' => 'Sujeito Oculto / Desinencial', 'short_label' => 'Suj. Oculto', 'group' => 'Sujeito'],
                    ['key' => 'sujeito_indeterminado', 'label' => 'Sujeito Indeterminado', 'short_label' => 'Suj. Indeterminado', 'group' => 'Sujeito'],
                    ['key' => 'oracao_sem_sujeito', 'label' => 'Oração sem Sujeito (Inexistente)', 'short_label' => 'Sem Sujeito', 'group' => 'Sujeito'],
                    ['key' => 'nucleo_sujeito', 'label' => 'Núcleo do Sujeito', 'short_label' => 'Núcleo do Sujeito', 'group' => 'Sujeito'],
                    ['key' => 'predicado', 'label' => 'Predicado (Geral)', 'short_label' => 'Predicado', 'group' => 'Predicado'],
                    ['key' => 'predicado_verbal', 'label' => 'Predicado Verbal', 'short_label' => 'Pred. Verbal', 'group' => 'Predicado'],
                    ['key' => 'predicado_nominal', 'label' => 'Predicado Nominal', 'short_label' => 'Pred. Nominal', 'group' => 'Predicado'],
                    ['key' => 'predicado_verbo_nominal', 'label' => 'Predicado Verbo-Nominal', 'short_label' => 'Pred. Verbo-Nominal', 'group' => 'Predicado'],
                    ['key' => 'nucleo_predicado', 'label' => 'Núcleo do Predicado', 'short_label' => 'Núcleo do Predicado', 'group' => 'Predicado'],
                ],
            ],
        ];
    }

    /**
     * Mapa plano [key => ['label' => ..., 'short_label' => ...]] de todas as classificações válidas.
     *
     * @return array<string, array{label: string, short_label: string}>
     */
    public static function allLabels(): array
    {
        $map = [];
        foreach (self::categories() as $category) {
            foreach ($category['items'] as $item) {
                $map[$item['key']] = [
                    'label' => $item['label'],
                    'short_label' => $item['short_label'],
                ];
            }
        }

        return $map;
    }

    public static function isValidCategory(string $categoryKey): bool
    {
        return array_key_exists($categoryKey, self::categories());
    }

    public static function isValidLabel(string $labelKey): bool
    {
        return array_key_exists($labelKey, self::allLabels());
    }

    public static function labelName(?string $labelKey): string
    {
        if ($labelKey === null || $labelKey === '') {
            return '—';
        }

        return self::allLabels()[$labelKey]['label'] ?? $labelKey;
    }

    public static function shortLabelName(?string $labelKey): string
    {
        if ($labelKey === null || $labelKey === '') {
            return '—';
        }

        return self::allLabels()[$labelKey]['short_label'] ?? $labelKey;
    }

    /**
     * Payload pronto para serialização em componentes JS.
     *
     * @return array<string, mixed>
     */
    public static function toFrontendPayload(): array
    {
        return [
            'categories' => array_values(self::categories()),
            'labels' => self::allLabels(),
        ];
    }

    /**
     * Tokeniza uma frase de forma determinística, separando palavras e pontuações finais/internas.
     *
     * @return array<int, string>
     */
    public static function tokenize(string $sentence): array
    {
        $normalized = class_exists(\Normalizer::class)
            ? (\Normalizer::normalize($sentence, \Normalizer::FORM_C) ?: $sentence)
            : $sentence;
        $trimmed = trim($normalized);
        if ($trimmed === '') {
            return [];
        }

        preg_match_all('/[\p{L}\p{M}\p{N}_-]+(?:[\'’][\p{L}\p{M}\p{N}_-]+)*|[^\s]/u', $trimmed, $matches);

        return array_values($matches[0] ?? []);
    }
}
