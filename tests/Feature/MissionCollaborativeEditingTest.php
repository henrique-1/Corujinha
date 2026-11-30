<?php

use App\Events\MissionCardSynced;
use App\Models\Classroom;
use App\Models\ClassroomGroup;
use App\Models\MissionCard;
use App\Models\MissionProposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

function setupCollaborativeGroup(): array
{
    $professor = User::factory()->create([
        'role' => 'professor',
        'status' => 'active',
        'email_verified_at' => now(),
    ]);

    $proposal = MissionProposal::create([
        'user_id' => $professor->id,
        'title' => 'Oficina Colaborativa',
    ]);

    $theme = $proposal->themes()->create([
        'title' => 'Detetives',
        'description' => 'Investigação em grupo',
        'position' => 0,
    ]);

    $classroom = Classroom::create([
        'user_id' => $professor->id,
        'activity_type' => Classroom::ACTIVITY_MISSION,
        'mission_proposal_id' => $proposal->id,
        'name' => 'Sala Colaborativa',
        'code' => Classroom::generateUniqueCode(),
        'is_active' => true,
    ]);

    $group = $classroom->groups()->create([
        'name' => 'Grupo 1',
        'join_code' => ClassroomGroup::generateUniqueJoinCode(),
        'status' => ClassroomGroup::STATUS_WAITING,
    ]);

    return [$professor, $classroom, $group, $theme];
}

test('selecting a theme creates starter cards with UUIDs and broadcasts MissionCardSynced', function () {
    Event::fake([MissionCardSynced::class]);

    [, , $group, $theme] = setupCollaborativeGroup();

    $this->post(route('estudante.iniciar'), [
        'code' => $group->join_code,
        'student_name' => 'Alice',
    ])->assertRedirect(route('estudante.grupo.workspace', $group->join_code));

    $this->post(route('estudante.grupo.tema', $group->join_code), [
        'mission_theme_uuid' => $theme->uuid,
    ])->assertRedirect(route('estudante.grupo.workspace', $group->join_code));

    expect($group->cards()->count())->toBe(3)
        ->and($group->challengeCards()->count())->toBe(1)
        ->and($group->clueCards()->count())->toBe(1)
        ->and($group->solutionCards()->count())->toBe(1);

    Event::assertDispatched(MissionCardSynced::class, fn ($event) => $event->action === 'theme_selected');
});

test('students in the same group can update title, add cards, edit different cards simultaneously without overwriting, and delete cards', function () {
    Event::fake([MissionCardSynced::class]);

    [, , $group, $theme] = setupCollaborativeGroup();

    // Aluno A entra e seleciona tema
    $this->post(route('estudante.iniciar'), [
        'code' => $group->join_code,
        'student_name' => 'Alice',
    ]);
    $this->post(route('estudante.grupo.tema', $group->join_code), [
        'mission_theme_uuid' => $theme->uuid,
    ]);

    $challengeCard = $group->challengeCards()->firstOrFail();
    $clueCard = $group->clueCards()->firstOrFail();

    // Aluno A atualiza título do desafio
    $this->withHeaders(['X-Mission-Client-Id' => 'tab-alice'])
        ->patchJson(route('estudante.grupo.titulo', $group->join_code), [
            'challenge_title' => 'O Enigma da Sala 4',
        ])
        ->assertOk()
        ->assertJson(['ok' => true, 'challenge_title' => 'O Enigma da Sala 4']);

    Event::assertDispatched(MissionCardSynced::class, fn ($e) => $e->action === 'title_updated' && $e->clientId === 'tab-alice');

    // Aluno A adiciona uma segunda pista
    $addRes = $this->withHeaders(['X-Mission-Client-Id' => 'tab-alice'])
        ->postJson(route('estudante.grupo.cartoes.store', $group->join_code), [
            'type' => 'clue',
        ])
        ->assertCreated();

    $secondClueUuid = $addRes->json('card.uuid');
    expect($secondClueUuid)->not->toBeNull();

    // Aluno A edita o Cartão de Desafio enquanto Aluno B edita a Pista 1 (sem sobrescrever um ao outro)
    $this->withHeaders(['X-Mission-Client-Id' => 'tab-alice'])
        ->patchJson(route('estudante.grupo.cartoes.update', [$group->join_code, $challengeCard->uuid]), [
            'title' => 'O Caso',
            'content' => '<p>Texto colaborativo do desafio.</p>',
            'columns' => [
                ['title' => 'Fonte 1', 'body' => 'Bilhete na porta'],
            ],
        ])
        ->assertOk();

    $this->withHeaders(['X-Mission-Client-Id' => 'tab-bob'])
        ->patchJson(route('estudante.grupo.cartoes.update', [$group->join_code, $clueCard->uuid]), [
            'title' => 'Pista Cronológica',
            'card_mode' => MissionCard::MODE_ORDERING,
            'content' => 'Ordene os eventos.',
            'items' => ['9h00 - Início', '9h30 - Fim'],
        ])
        ->assertOk();

    expect($challengeCard->fresh()->content)->toContain('Texto colaborativo do desafio.')
        ->and($challengeCard->fresh()->extra_data['columns'][0]['title'])->toBe('Fonte 1')
        ->and($clueCard->fresh()->card_mode)->toBe(MissionCard::MODE_ORDERING)
        ->and($clueCard->fresh()->extra_data['items'])->toBe(['9h00 - Início', '9h30 - Fim']);

    // Remover a segunda pista funciona, mas remover a última pista restante é bloqueado
    $this->deleteJson(route('estudante.grupo.cartoes.destroy', [$group->join_code, $secondClueUuid]))
        ->assertOk();

    $this->deleteJson(route('estudante.grupo.cartoes.destroy', [$group->join_code, $clueCard->uuid]))
        ->assertUnprocessable();
});

test('student from another group cannot modify cards of a different group', function () {
    [, $classroom, $group1, $theme] = setupCollaborativeGroup();
    $group2 = $classroom->groups()->create([
        'name' => 'Grupo 2',
        'join_code' => ClassroomGroup::generateUniqueJoinCode(),
        'status' => ClassroomGroup::STATUS_WAITING,
    ]);

    $group1->update(['mission_theme_id' => $theme->id, 'status' => ClassroomGroup::STATUS_DRAFTING]);
    $cardFromGroup1 = $group1->cards()->create([
        'type' => MissionCard::TYPE_CLUE,
        'title' => 'Pista Privada',
        'content' => 'Original',
        'position' => 0,
    ]);

    // Entra no Grupo 2
    $this->post(route('estudante.iniciar'), [
        'code' => $group2->join_code,
        'student_name' => 'Intruso',
    ]);

    // Tenta editar cartão do Grupo 1 usando sessão do Grupo 2
    $this->patchJson(route('estudante.grupo.cartoes.update', [$group1->join_code, $cardFromGroup1->uuid]), [
        'content' => 'Alterado indevidamente',
    ])->assertForbidden();

    expect($cardFromGroup1->fresh()->content)->toBe('Original');
});

test('group members can preview the mission before publishing and edits reflect immediately in preview', function () {
    [, , $group, $theme] = setupCollaborativeGroup();

    $this->post(route('estudante.iniciar'), [
        'code' => $group->join_code,
        'student_name' => 'Clara',
    ])->assertRedirect(route('estudante.grupo.workspace', $group->join_code));

    $this->post(route('estudante.grupo.tema', $group->join_code), [
        'mission_theme_uuid' => $theme->uuid,
    ])->assertRedirect(route('estudante.grupo.workspace', $group->join_code));

    $challengeCard = $group->challengeCards()->firstOrFail();

    // Antes de publicar, pré-visualização já está acessível
    $this->get(route('estudante.grupo.preview', $group->join_code))
        ->assertOk()
        ->assertSee('Modo Pré-visualização')
        ->assertSee('NÃO PUBLICADA');

    // Edita título e desafio
    $this->patchJson(route('estudante.grupo.titulo', $group->join_code), [
        'challenge_title' => 'Título Prévia Atualizado',
    ])->assertOk();

    $this->patchJson(route('estudante.grupo.cartoes.update', [$group->join_code, $challengeCard->uuid]), [
        'title' => 'Situação Atualizada',
        'content' => '<p>Texto novo na prévia.</p>',
    ])->assertOk();

    // Pré-visualização reflete imediatamente as alterações
    $this->get(route('estudante.grupo.preview', $group->join_code))
        ->assertOk()
        ->assertSee('Título Prévia Atualizado')
        ->assertSee('Texto novo na prévia.');
});
