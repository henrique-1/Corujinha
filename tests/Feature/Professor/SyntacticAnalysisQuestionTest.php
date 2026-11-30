<?php

use App\Models\Question;
use App\Models\User;
use App\Support\SyntacticAnalysisTaxonomy;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('professor can create and update a Portuguese syntactic analysis question with multiple sentences and nested annotations', function () {
    $professor = User::factory()->create(['role' => 'professor', 'status' => 'active']);

    $payload = [
        'mode' => 'guided',
        'allowed_categories' => ['objetos_complementos_adjuntos', 'verbos_transitividade', 'termos_essenciais'],
        'sentences' => [
            [
                'id' => 's1',
                'text' => 'A professora explicou o conteúdo.',
                'annotations' => [
                    [
                        'id' => 'a1',
                        'start_token' => 0,
                        'end_token' => 1,
                        'category' => 'termos_essenciais',
                        'label' => 'sujeito',
                        'feedback' => 'Sujeito simples.',
                    ],
                    [
                        'id' => 'a2',
                        'start_token' => 0,
                        'end_token' => 0,
                        'category' => 'objetos_complementos_adjuntos',
                        'label' => 'adjunto_adnominal',
                    ],
                    [
                        'id' => 'a3',
                        'start_token' => 2,
                        'end_token' => 2,
                        'category' => 'verbos_transitividade',
                        'label' => 'vtd',
                    ],
                    [
                        'id' => 'a4',
                        'start_token' => 3,
                        'end_token' => 4,
                        'category' => 'objetos_complementos_adjuntos',
                        'label' => 'objeto_direto',
                    ],
                ],
            ],
            [
                'id' => 's2',
                'text' => 'As atividades foram corrigidas pela professora.',
                'annotations' => [
                    [
                        'id' => 'b1',
                        'start_token' => 0,
                        'end_token' => 5,
                        'category' => 'vozes_verbais',
                        'label' => 'voz_passiva_analitica',
                    ],
                ],
            ],
        ],
    ];

    $response = $this->actingAs($professor)->post(route('professor.perguntas.store'), [
        'area' => 'Língua Portuguesa',
        'portuguese_subtype' => 'syntactic_analysis',
        'answer_type' => 'syntactic_analysis',
        'prompt' => 'Analise sintaticamente as frases abaixo.',
        'syntactic_config' => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);

    $response->assertRedirect(route('professor.perguntas.index'));

    $question = Question::latest('id')->first();
    expect($question)->not->toBeNull();
    expect($question->isSyntacticAnalysis())->toBeTrue();
    expect($question->syntactic_config['mode'])->toBe('guided');
    expect($question->syntactic_config['sentences'])->toHaveCount(2);
    expect($question->syntactic_config['sentences'][0]['annotations'])->toHaveCount(4);
    expect($question->syntactic_config['sentences'][0]['annotations'][0]['text'])->toBe('A professora');

    // Edit page loads and update switches to free mode with subordinate clause
    $this->actingAs($professor)->get(route('professor.perguntas.edit', $question))
        ->assertOk()
        ->assertSee('Análise Sintática');

    $updatedPayload = [
        'mode' => 'free',
        'allowed_categories' => ['oracoes_subordinadas'],
        'sentences' => [
            [
                'id' => 's1',
                'text' => 'Espero que você participe da atividade.',
                'annotations' => [
                    [
                        'id' => 'c1',
                        'start_token' => 1,
                        'end_token' => 5,
                        'category' => 'oracoes_subordinadas',
                        'label' => 'sub_subst_objetiva_direta',
                    ],
                ],
            ],
        ],
    ];

    $updateResponse = $this->actingAs($professor)->put(route('professor.perguntas.update', $question), [
        'area' => 'Língua Portuguesa',
        'portuguese_subtype' => 'syntactic_analysis',
        'answer_type' => 'syntactic_analysis',
        'prompt' => 'Classifique a oração subordinada.',
        'syntactic_config' => json_encode($updatedPayload, JSON_UNESCAPED_UNICODE),
    ]);

    $updateResponse->assertRedirect(route('professor.perguntas.index'));

    $question->refresh();
    expect($question->syntactic_config['mode'])->toBe('free');
    expect($question->syntactic_config['sentences'])->toHaveCount(1);
    expect($question->syntactic_config['sentences'][0]['annotations'][0]['label'])->toBe('sub_subst_objetiva_direta');
});

test('professor cannot save syntactic analysis question without sentences or valid labels', function () {
    $professor = User::factory()->create(['role' => 'professor', 'status' => 'active']);

    $response = $this->actingAs($professor)->post(route('professor.perguntas.store'), [
        'area' => 'Língua Portuguesa',
        'portuguese_subtype' => 'syntactic_analysis',
        'answer_type' => 'syntactic_analysis',
        'prompt' => 'Analise as frases.',
        'syntactic_config' => json_encode(['mode' => 'guided', 'sentences' => []]),
    ]);

    $response->assertSessionHasErrors('syntactic_config');

    $invalidLabelResponse = $this->actingAs($professor)->post(route('professor.perguntas.store'), [
        'area' => 'Língua Portuguesa',
        'portuguese_subtype' => 'syntactic_analysis',
        'answer_type' => 'syntactic_analysis',
        'prompt' => 'Analise as frases.',
        'syntactic_config' => json_encode([
            'mode' => 'guided',
            'sentences' => [
                [
                    'id' => 's1',
                    'text' => 'A criança dormiu.',
                    'annotations' => [
                        ['start_token' => 2, 'end_token' => 2, 'label' => 'inexistente'],
                    ],
                ],
            ],
        ]),
    ]);

    $invalidLabelResponse->assertSessionHasErrors('syntactic_config');
});

test('tokenizer keeps accented Portuguese words intact in both NFC and NFD forms', function () {
    $nfc = SyntacticAnalysisTaxonomy::tokenize('Os alunos obedeceram às regras, porém não concluíram a ação.');
    expect($nfc)->toBe(['Os', 'alunos', 'obedeceram', 'às', 'regras', ',', 'porém', 'não', 'concluíram', 'a', 'ação', '.']);

    // NFD decomposed accents (e.g., macOS / PDF copy-paste)
    $nfdSentence = "conte\u{0075}\u{0301}do a\u{0300}s ac\u{0327}a\u{0303}o";
    $nfd = SyntacticAnalysisTaxonomy::tokenize($nfdSentence);
    expect($nfd)->toHaveCount(3);
});
