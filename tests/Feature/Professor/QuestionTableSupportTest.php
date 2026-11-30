<?php

use App\Models\Question;
use App\Models\User;
use App\Services\RichTextSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('rich text sanitizer preserves safe table markup and strips unsafe attributes', function () {
    $dirtyHtml = '<table onclick="alert(1)"><thead><tr><th colspan="2" onmouseover="xss()">Cabeçalho</th></tr></thead><tbody><tr><td>Dado 1<script>evil()</script></td><td rowspan="2">Dado 2</td></tr></tbody></table>';

    $clean = RichTextSanitizer::sanitize($dirtyHtml);

    expect($clean)
        ->toContain('<table>')
        ->toContain('<thead>')
        ->toContain('<th colspan="2">Cabeçalho</th>')
        ->toContain('<td>Dado 1</td>')
        ->toContain('<td rowspan="2">Dado 2</td>')
        ->not->toContain('onclick')
        ->not->toContain('onmouseover')
        ->not->toContain('<script>')
        ->not->toContain('evil()');
});

test('professor can create and edit a question with a table in support_text', function () {
    $professor = User::factory()->create(['role' => 'professor', 'status' => 'active']);

    $tableHtml = '<table><tbody><tr><th>Termo</th><th>Função</th></tr><tr><td>o conteúdo</td><td>Objeto Direto</td></tr></tbody></table>';

    $response = $this->actingAs($professor)->post(route('professor.perguntas.store'), [
        'area' => 'Língua Portuguesa',
        'portuguese_subtype' => 'simple_choice',
        'prompt' => 'Analise a tabela acima.',
        'support_text' => $tableHtml,
        'correct_option' => 'A',
        'options' => [
            ['letter' => 'A', 'text' => 'Opção A', 'feedback' => ''],
            ['letter' => 'B', 'text' => 'Opção B', 'feedback' => ''],
            ['letter' => 'C', 'text' => 'Opção C', 'feedback' => ''],
            ['letter' => 'D', 'text' => 'Opção D', 'feedback' => ''],
            ['letter' => 'E', 'text' => 'Opção E', 'feedback' => ''],
        ],
    ]);

    $response->assertRedirect(route('professor.perguntas.index'));

    $question = Question::latest('id')->first();
    expect($question->support_text)->toContain('<table>')->toContain('<th>Termo</th>');

    $this->actingAs($professor)
        ->get(route('professor.perguntas.edit', $question))
        ->assertOk()
        ->assertSee('data-rte-table-action="insert-table"', false);
});
