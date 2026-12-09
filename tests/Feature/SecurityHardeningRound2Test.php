<?php

use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\EmailChangeRequest;
use App\Models\Question;
use App\Models\StudentAttempt;
use App\Models\User;
use App\Services\RichTextSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('sanitizes slash-delimited XSS payloads in RichTextSanitizer', function () {
    $dirty = '<img/src=x/onerror=alert(1)>';
    $cleaned = RichTextSanitizer::sanitize($dirty);

    expect(RichTextSanitizer::containsHtmlTags($dirty))->toBeTrue()
        ->and((string) $cleaned)->not->toContain('onerror')
        ->and((string) $cleaned)->not->toContain('alert(1)');
});

it('blocks student access to expected answer image during active attempt and allows after submission', function () {
    Storage::fake('local');
    $path = UploadedFile::fake()->image('gabarito.png')->store('question_images', 'local');

    $professor = User::factory()->create(['role' => 'professor', 'status' => 'active']);
    $question = Question::create([
        'user_id' => $professor->id,
        'area' => 'Matemática',
        'answer_type' => 'direct_input',
        'prompt' => 'Calcule 2 + 2',
        'expected_answer' => '4',
        'expected_answer_image_path' => $path,
    ]);

    $assessment = Assessment::create(['user_id' => $professor->id, 'title' => 'Prova Teste']);
    $assessment->questions()->attach($question->id, ['order' => 1, 'points' => 1]);

    $classroom = Classroom::create([
        'user_id' => $professor->id,
        'assessment_id' => $assessment->id,
        'name' => 'Sala Segurança',
        'code' => 'SEC101',
        'is_active' => true,
        'game_mode' => 'corujao',
        'require_device_authorization' => false,
    ]);

    $attempt = StudentAttempt::create([
        'classroom_id' => $classroom->id,
        'student_name' => 'Aluno',
        'access_code' => 'SEC001',
        'status' => 'in_progress',
        'started_at' => now(),
        'is_device_authorized' => true,
    ]);

    $this->withSession(['current_attempt_id' => $attempt->id])
        ->get(route('midia.questao.resolucao_esperada', ['question' => $question->uuid]))
        ->assertNotFound();

    $attempt->update(['status' => 'submitted', 'completed_at' => now()]);

    $this->withSession(['current_attempt_id' => $attempt->id])
        ->get(route('midia.questao.resolucao_esperada', ['question' => $question->uuid]))
        ->assertOk();
});

it('blocks testProgramming for unauthorized devices and submitted attempts', function () {
    $professor = User::factory()->create(['role' => 'professor', 'status' => 'active']);
    $question = Question::create([
        'user_id' => $professor->id,
        'area' => 'Programação e Computação',
        'answer_type' => 'code_programming',
        'prompt' => 'Soma',
        'programming_config' => [
            'language' => 'python',
            'teacher_code' => 'print(1)',
            'allow_test_run' => true,
        ],
    ]);

    $assessment = Assessment::create(['user_id' => $professor->id, 'title' => 'Prova Prog']);
    $assessment->questions()->attach($question->id, ['order' => 1, 'points' => 1]);

    $classroom = Classroom::create([
        'user_id' => $professor->id,
        'assessment_id' => $assessment->id,
        'name' => 'Sala Prog',
        'code' => 'PRG999',
        'is_active' => true,
        'game_mode' => 'corujao',
        'require_device_authorization' => true,
    ]);

    $attempt = StudentAttempt::create([
        'classroom_id' => $classroom->id,
        'student_name' => 'Aluno',
        'access_code' => 'PRG001',
        'status' => 'in_progress',
        'started_at' => now(),
        'is_device_authorized' => false,
    ]);

    $this->withSession(['current_attempt_id' => $attempt->id])
        ->postJson(route('estudante.testar_programacao', ['code' => $classroom->code]), [
            'question_id' => $question->uuid,
            'answer' => 'print(1)',
        ])
        ->assertForbidden();

    $attempt->update(['is_device_authorized' => true, 'status' => 'submitted']);

    $this->withSession(['current_attempt_id' => $attempt->id])
        ->postJson(route('estudante.testar_programacao', ['code' => $classroom->code]), [
            'question_id' => $question->uuid,
            'answer' => 'print(1)',
        ])
        ->assertStatus(422);
});

it('enforces ownership on email change tokens and blocks inactive users on profile routes', function () {
    $owner = User::factory()->create(['role' => 'professor', 'status' => 'active']);
    $other = User::factory()->create(['role' => 'professor', 'status' => 'active']);
    $inactive = User::factory()->create(['role' => 'professor', 'status' => 'inactive']);

    $req = EmailChangeRequest::create([
        'user_id' => $owner->id,
        'current_email' => $owner->email,
        'step1_token' => Str::random(64),
        'step1_expires_at' => now()->addHour(),
    ]);

    $this->actingAs($other)
        ->get(route('profile.email.change.form', ['token' => $req->step1_token]))
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('error');

    $this->actingAs($inactive)
        ->get(route('profile.edit'))
        ->assertRedirect(route('login'));
});

it('expires professor invitation tokens older than 72 hours', function () {
    $token = Str::random(64);
    User::factory()->create([
        'role' => 'professor',
        'status' => 'pending',
        'invitation_token' => $token,
        'invitation_sent_at' => now()->subHours(73),
    ]);

    $this->get(route('invitation.accept', ['token' => $token]))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');
});

it('sets CSP header and validates report email recipients', function () {
    $professor = User::factory()->create(['role' => 'professor', 'status' => 'active']);
    $assessment = Assessment::create(['user_id' => $professor->id, 'title' => 'Avaliação']);

    $this->actingAs($professor)
        ->get(route('profile.edit'))
        ->assertHeader('Content-Security-Policy');

    $this->actingAs($professor)
        ->post(route('professor.avaliacoes.relatorio.email', ['avaliacao' => $assessment->uuid]), [
            'email' => 'not-an-email',
        ])
        ->assertSessionHasErrors('email');
});
