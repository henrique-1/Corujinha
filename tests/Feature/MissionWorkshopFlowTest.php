<?php

use App\Models\Classroom;
use App\Models\ClassroomGroup;
use App\Models\MissionCard;
use App\Models\MissionProposal;
use App\Models\MissionSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function createProfessor(): User
{
    return User::factory()->create([
        'role' => 'professor',
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
}

test('professor can create, edit, and delete a mission proposal with themes', function () {
    $professor = createProfessor();

    $response = $this->actingAs($professor)->post(route('professor.missoes.store'), [
        'title' => 'Missões de Leitura · 7º Ano',
        'description' => 'Criem um envelope investigativo em dupla.',
        'themes' => [
            [
                'icon' => '🕵️',
                'title' => 'Detetives do recreio',
                'description' => 'Criem um mistério da escola com registros embaralhados.',
            ],
            [
                'icon' => '🔐',
                'title' => 'A senha da biblioteca',
                'description' => 'Desenhem um mapa e escrevam um bilhete com instruções.',
            ],
        ],
    ]);

    $response->assertRedirect(route('professor.missoes.index'));

    $proposal = MissionProposal::where('user_id', $professor->id)->firstOrFail();
    expect($proposal->title)->toBe('Missões de Leitura · 7º Ano')
        ->and($proposal->themes()->count())->toBe(2);

    $firstTheme = $proposal->themes()->first();

    $updateResponse = $this->actingAs($professor)->put(route('professor.missoes.update', $proposal), [
        'title' => 'Missões de Leitura · Atualizada',
        'description' => 'Nova instrução.',
        'themes' => [
            [
                'uuid' => $firstTheme->uuid,
                'icon' => '🕵️',
                'title' => 'Detetives do recreio (revisado)',
                'description' => 'Descrição atualizada.',
            ],
        ],
    ]);

    $updateResponse->assertRedirect(route('professor.missoes.index'));
    expect($proposal->fresh()->title)->toBe('Missões de Leitura · Atualizada')
        ->and($proposal->themes()->count())->toBe(1);

    $this->actingAs($professor)->delete(route('professor.missoes.destroy', $proposal))
        ->assertRedirect(route('professor.missoes.index'));
    expect(MissionProposal::find($proposal->id))->toBeNull();
});

test('professor can create and edit a mission classroom with N groups and unique join codes', function () {
    $professor = createProfessor();
    $proposal = MissionProposal::create([
        'user_id' => $professor->id,
        'title' => 'Proposta Pistas no Envelope',
        'description' => 'Instruções',
    ]);
    $proposal->themes()->create([
        'title' => 'Plantão da escola',
        'description' => 'Escrevam um aviso e três manchetes.',
        'position' => 0,
    ]);

    $response = $this->actingAs($professor)->post(route('professor.salas.store'), [
        'name' => 'Turma 7º Ano B',
        'activity_type' => Classroom::ACTIVITY_MISSION,
        'mission_proposal_id' => $proposal->uuid,
        'groups_count' => 3,
        'group_names' => ['Equipe Alpha', 'Equipe Beta', 'Equipe Gama'],
        'code' => Classroom::generateUniqueCode(),
    ]);

    $classroom = Classroom::where('user_id', $professor->id)->firstOrFail();
    $response->assertRedirect(route('professor.salas.show', $classroom));

    expect($classroom->isMissionMode())->toBeTrue()
        ->and($classroom->groups()->count())->toBe(3);

    $codes = $classroom->groups()->pluck('join_code')->all();
    expect(count(array_unique($codes)))->toBe(3);
    expect($codes[0])->toStartWith('GRP-');

    $this->actingAs($professor)->get(route('professor.salas.show', $classroom))
        ->assertOk()
        ->assertSee('Equipe Alpha')
        ->assertSee($codes[0]);

    $firstGroup = $classroom->groups()->first();
    $this->actingAs($professor)->put(route('professor.salas.update', $classroom), [
        'name' => 'Turma 7º Ano B · Editada',
        'mission_proposal_id' => $proposal->uuid,
        'groups' => [
            ['uuid' => $firstGroup->uuid, 'name' => 'Equipe Alpha Renomeada'],
        ],
        'new_groups_count' => 1,
    ])->assertRedirect(route('professor.salas.show', $classroom));

    expect($classroom->groups()->count())->toBe(2)
        ->and($firstGroup->fresh()->name)->toBe('Equipe Alpha Renomeada');
});

test('students can join a group, lock theme, create cards with optional image, publish MIS code, and edit after publishing', function () {
    Storage::fake('local');

    $professor = createProfessor();
    $proposal = MissionProposal::create([
        'user_id' => $professor->id,
        'title' => 'Oficina Teste',
        'description' => 'Instruções',
    ]);
    $themeA = $proposal->themes()->create([
        'title' => 'Detetives do recreio',
        'description' => 'Mistério escolar.',
        'position' => 0,
    ]);
    $themeB = $proposal->themes()->create([
        'title' => 'Júri das pistas',
        'description' => 'Cena curta.',
        'position' => 1,
    ]);

    $classroom = Classroom::create([
        'user_id' => $professor->id,
        'activity_type' => Classroom::ACTIVITY_MISSION,
        'mission_proposal_id' => $proposal->id,
        'name' => 'Sala Missão',
        'code' => Classroom::generateUniqueCode(),
        'is_active' => true,
    ]);
    $group = $classroom->groups()->create([
        'name' => 'Grupo 1',
        'join_code' => ClassroomGroup::generateUniqueJoinCode(),
        'status' => ClassroomGroup::STATUS_WAITING,
    ]);

    // Aluno 1 entra no grupo usando o código GRP-XXXXXX
    $this->post(route('estudante.iniciar'), [
        'code' => $group->join_code,
        'student_name' => 'Maria Clara',
    ])->assertRedirect(route('estudante.grupo.workspace', $group->join_code));

    expect($group->members()->count())->toBe(1);

    // Seleciona o tema A (fica travado)
    $this->post(route('estudante.grupo.tema', $group->join_code), [
        'mission_theme_uuid' => $themeA->uuid,
    ])->assertRedirect(route('estudante.grupo.workspace', $group->join_code));

    expect($group->fresh()->mission_theme_id)->toBe($themeA->id)
        ->and($group->fresh()->hasLockedTheme())->toBeTrue();

    // Tentar trocar para tema B diretamente é bloqueado
    $this->post(route('estudante.grupo.tema', $group->join_code), [
        'mission_theme_uuid' => $themeB->uuid,
    ])->assertSessionHas('error');
    expect($group->fresh()->mission_theme_id)->toBe($themeA->id);

    // Grupo cria Cartão de Desafio, 2 Cartões de Pista (1 com imagem) e 1 Carta de Solução e publica
    $image = UploadedFile::fake()->image('mapa.png');

    $this->post(route('estudante.grupo.publicar', $group->join_code), [
        'challenge_title' => 'O Mistério do Mural',
        'challenge' => [
            'title' => 'O Caso',
            'content' => 'Descubram quem tirou o cartaz do mural.',
        ],
        'clues' => [
            [
                'title' => 'Pista 1',
                'content' => '9h40 - Lara viu o cartaz.',
                'image' => $image,
            ],
            [
                'title' => 'Pista 2',
                'content' => '9h55 - Caio colou no ginásio.',
            ],
        ],
        'solutions' => [
            [
                'title' => 'Solução Oficial',
                'content' => 'O cartaz foi levado para o ginásio às 9h55.',
            ],
        ],
    ])->assertRedirect(route('estudante.grupo.workspace', $group->join_code));

    $group->refresh();
    expect($group->isPublished())->toBeTrue()
        ->and($group->play_code)->toStartWith('MIS-')
        ->and($group->challenge_title)->toBe('O Mistério do Mural')
        ->and($group->cards()->count())->toBe(4);

    $clueWithImage = $group->clueCards()->first();
    expect($clueWithImage->hasImage())->toBeTrue();
    Storage::disk('local')->assertExists($clueWithImage->image_path);

    // Grupo pode editar cartões após publicar mantendo o mesmo play_code
    $originalPlayCode = $group->play_code;
    $challengeCard = $group->challengeCards()->first();
    $solutionCard = $group->solutionCards()->first();

    $this->post(route('estudante.grupo.publicar', $group->join_code), [
        'challenge_title' => 'O Mistério do Mural (Revisado)',
        'challenge' => [
            'uuid' => $challengeCard->uuid,
            'title' => 'O Caso Revisado',
            'content' => 'Descubram o horário exato.',
        ],
        'clues' => [
            [
                'uuid' => $clueWithImage->uuid,
                'title' => 'Pista 1',
                'content' => '9h40 - Lara tirou foto do cartaz.',
            ],
        ],
        'solutions' => [
            [
                'uuid' => $solutionCard->uuid,
                'title' => 'Solução Oficial',
                'content' => 'Caio mudou o cartaz às 9h55.',
            ],
        ],
    ])->assertRedirect(route('estudante.grupo.workspace', $group->join_code));

    expect($group->fresh()->play_code)->toBe($originalPlayCode)
        ->and($group->fresh()->challenge_title)->toBe('O Mistério do Mural (Revisado)');
});

test('two students with distinct names can join a published mission via MIS code, submit answer, and unlock solutions', function () {
    $professor = createProfessor();
    $proposal = MissionProposal::create([
        'user_id' => $professor->id,
        'title' => 'Oficina',
    ]);
    $theme = $proposal->themes()->create([
        'title' => 'Plantão',
        'description' => 'Manchete',
        'position' => 0,
    ]);
    $classroom = Classroom::create([
        'user_id' => $professor->id,
        'activity_type' => Classroom::ACTIVITY_MISSION,
        'mission_proposal_id' => $proposal->id,
        'name' => 'Sala 8º A',
        'code' => Classroom::generateUniqueCode(),
        'is_active' => true,
    ]);
    $group = $classroom->groups()->create([
        'name' => 'Grupo Criador',
        'join_code' => ClassroomGroup::generateUniqueJoinCode(),
        'mission_theme_id' => $theme->id,
        'challenge_title' => 'Manchete Falsa',
        'status' => ClassroomGroup::STATUS_PUBLISHED,
        'play_code' => ClassroomGroup::generateUniquePlayCode(),
        'published_at' => now(),
    ]);
    $group->cards()->create([
        'type' => MissionCard::TYPE_CHALLENGE,
        'title' => 'Desafio',
        'content' => 'Identifiquem o exagero.',
        'position' => 0,
    ]);
    $clue = $group->cards()->create([
        'type' => MissionCard::TYPE_CLUE,
        'title' => 'Aviso da Horta',
        'content' => 'Apenas o 7º B plantou 12 mudas.',
        'position' => 0,
    ]);
    $group->cards()->create([
        'type' => MissionCard::TYPE_SOLUTION,
        'title' => 'Solução Comentada',
        'content' => 'Não foi a escola inteira, apenas o 7º B.',
        'position' => 0,
    ]);

    // Primeiro aluno da dupla entra com MIS-XXXXXX
    $this->post(route('estudante.iniciar'), [
        'code' => $group->play_code,
        'student_name' => 'Lucas Silva',
    ])->assertRedirect(route('estudante.jogar.play', $group->play_code));

    // Antes de enviar, vê desafio e pistas, mas NÃO vê a solução
    $this->get(route('estudante.jogar.play', $group->play_code))
        ->assertOk()
        ->assertSee('Identifiquem o exagero.')
        ->assertSee('Apenas o 7º B plantou 12 mudas.')
        ->assertDontSee('Não foi a escola inteira, apenas o 7º B.');

    // Segundo aluno da dupla entra com o mesmo MIS-XXXXXX e nome distinto
    $this->post(route('estudante.iniciar'), [
        'code' => $group->play_code,
        'student_name' => 'Ana Beatriz',
    ])->assertRedirect(route('estudante.jogar.play', $group->play_code));

    $submission = MissionSubmission::where('classroom_group_id', $group->id)->firstOrFail();
    expect($submission->members()->count())->toBe(2);

    // Envia a resposta
    $this->post(route('estudante.jogar.submit', $group->play_code), [
        'answer_text' => 'O exagero está em dizer escola inteira, pois a pista mostra apenas o 7º B.',
        'used_clues' => [$clue->uuid],
    ])->assertRedirect(route('estudante.jogar.result', $group->play_code));

    // Agora a Carta de Solução está desbloqueada
    $this->get(route('estudante.jogar.result', $group->play_code))
        ->assertOk()
        ->assertSee('Não foi a escola inteira, apenas o 7º B.');
});

test('professor can reset a group so students can pick another theme from scratch', function () {
    $professor = createProfessor();
    $proposal = MissionProposal::create([
        'user_id' => $professor->id,
        'title' => 'Oficina',
    ]);
    $theme = $proposal->themes()->create([
        'title' => 'Tema 1',
        'description' => 'Descrição',
        'position' => 0,
    ]);
    $classroom = Classroom::create([
        'user_id' => $professor->id,
        'activity_type' => Classroom::ACTIVITY_MISSION,
        'mission_proposal_id' => $proposal->id,
        'name' => 'Sala',
        'code' => Classroom::generateUniqueCode(),
        'is_active' => true,
    ]);
    $group = $classroom->groups()->create([
        'name' => 'Grupo 1',
        'join_code' => ClassroomGroup::generateUniqueJoinCode(),
        'mission_theme_id' => $theme->id,
        'challenge_title' => 'Título',
        'status' => ClassroomGroup::STATUS_PUBLISHED,
        'play_code' => ClassroomGroup::generateUniquePlayCode(),
        'published_at' => now(),
    ]);
    $group->cards()->create([
        'type' => MissionCard::TYPE_CHALLENGE,
        'content' => 'Conteúdo',
        'position' => 0,
    ]);

    $this->actingAs($professor)
        ->post(route('professor.salas.grupos.reset', [$classroom, $group]))
        ->assertRedirect();

    $group->refresh();
    expect($group->mission_theme_id)->toBeNull()
        ->and($group->play_code)->toBeNull()
        ->and($group->status)->toBe(ClassroomGroup::STATUS_WAITING)
        ->and($group->cards()->count())->toBe(0);
});

test('challenge card supports rich text, columns, tables, and clue cards support choices and ordering', function () {
    $professor = createProfessor();
    $proposal = MissionProposal::create([
        'user_id' => $professor->id,
        'title' => 'Oficina Completa',
    ]);
    $theme = $proposal->themes()->create([
        'title' => 'Detetives',
        'description' => 'Investigação completa.',
        'position' => 0,
    ]);
    $classroom = Classroom::create([
        'user_id' => $professor->id,
        'activity_type' => Classroom::ACTIVITY_MISSION,
        'mission_proposal_id' => $proposal->id,
        'name' => 'Sala 7º C',
        'code' => Classroom::generateUniqueCode(),
        'is_active' => true,
    ]);
    $group = $classroom->groups()->create([
        'name' => 'Grupo 1',
        'join_code' => ClassroomGroup::generateUniqueJoinCode(),
        'mission_theme_id' => $theme->id,
        'status' => ClassroomGroup::STATUS_DRAFTING,
    ]);

    $this->post(route('estudante.iniciar'), [
        'code' => $group->join_code,
        'student_name' => 'Mariana',
    ])->assertRedirect(route('estudante.grupo.workspace', $group->join_code));

    $this->post(route('estudante.grupo.publicar', $group->join_code), [
        'challenge_title' => 'Plantão da Escola',
        'challenge' => [
            'title' => 'Situação',
            'content' => '<h1>Título</h1><p style="text-align: center"><strong>Confira</strong> as fontes.</p>',
            'columns' => [
                ['title' => 'Aviso da horta', 'body' => '7º B plantou 12 mudas.'],
                ['title' => 'Legenda da foto', 'body' => 'Estudantes colocam mudas na terra.'],
            ],
            'tables' => [
                [
                    'caption' => 'Mapa da biblioteca',
                    'rows' => [
                        ['', 'A', 'B'],
                        ['1', 'Janela', 'Mesa'],
                    ],
                ],
            ],
        ],
        'clues' => [
            [
                'card_mode' => MissionCard::MODE_CHOICE,
                'title' => 'Escolha a manchete',
                'content' => 'Qual manchete é fiel?',
                'allow_multiple' => false,
                'options' => ['Escola inteira plantou', '7º B plantou 12 mudas'],
            ],
            [
                'card_mode' => MissionCard::MODE_ORDERING,
                'title' => 'Monte a linha do tempo',
                'content' => 'Ordene os fatos.',
                'items' => ['9h40 - Foto', '9h55 - Ginásio'],
            ],
        ],
        'solutions' => [
            [
                'title' => 'Solução',
                'content' => 'O 7º B plantou 12 mudas.',
            ],
        ],
    ])->assertRedirect(route('estudante.grupo.workspace', $group->join_code));

    $group->refresh();
    $challenge = $group->challengeCards()->first();
    $choiceClue = $group->clueCards()->where('card_mode', MissionCard::MODE_CHOICE)->first();
    $orderingClue = $group->clueCards()->where('card_mode', MissionCard::MODE_ORDERING)->first();

    expect($challenge->content)->toContain('<h1>Título</h1>')
        ->and($challenge->extra_data['columns'])->toHaveCount(2)
        ->and($challenge->extra_data['tables'][0]['caption'])->toBe('Mapa da biblioteca')
        ->and($choiceClue->extra_data['options'])->toHaveCount(2)
        ->and($orderingClue->extra_data['items'])->toBe(['9h40 - Foto', '9h55 - Ginásio']);

    // Jogador entra e responde às pistas interativas
    $this->post(route('estudante.iniciar'), [
        'code' => $group->play_code,
        'student_name' => 'Rafael',
    ])->assertRedirect(route('estudante.jogar.play', $group->play_code));

    $this->get(route('estudante.jogar.play', $group->play_code))
        ->assertOk()
        ->assertSee('Aviso da horta')
        ->assertSee('Mapa da biblioteca')
        ->assertSee('7º B plantou 12 mudas')
        ->assertSee('Use as setas para ordenar as pistas');

    $this->post(route('estudante.jogar.submit', $group->play_code), [
        'answer_text' => 'A manchete correta é a segunda e os eventos ocorreram às 9h40 e 9h55.',
        'clue_responses' => [
            $choiceClue->uuid => ['7º B plantou 12 mudas'],
            $orderingClue->uuid => ['9h40 - Foto', '9h55 - Ginásio'],
        ],
    ])->assertRedirect(route('estudante.jogar.result', $group->play_code));

    $submission = MissionSubmission::where('classroom_group_id', $group->id)->firstOrFail();
    expect($submission->clue_responses[$choiceClue->uuid])->toBe(['7º B plantou 12 mudas'])
        ->and($submission->clue_responses[$orderingClue->uuid])->toBe(['9h40 - Foto', '9h55 - Ginásio']);
});
