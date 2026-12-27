<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ActivityComment;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** On a section with a highest score, a student and whoever may grade them write to each other. */
class CommentTest extends TestCase
{
    private function url(Activity $activity, ?User $student = null): string
    {
        return "/api/activities/{$activity->uuid}/comments".($student ? "?student={$student->uuid}" : '');
    }

    public function test_only_the_student_and_who_grades_them_take_part(): void
    {
        [$teacher, $other] = User::factory()->teacher()->count(2)->create();
        [$ana, $ben, $outsider] = User::factory()->student()->count(3)->create();
        $parent = User::factory()->createOne();
        $ana->guardians()->attach($parent, ['relationship' => 'mother']);
        $course = $this->course($teacher, [$ana, $ben]);
        $this->classOf($course, $other);
        $quiz = $this->activity($course, ['title' => 'Quiz 4', 'max_score' => 10]);
        $url = $this->url($quiz);

        // Before handing in anything.
        $comment = $this->actingAs($ana)->postJson($url, ['body' => ' Is number 2 right? '])->assertCreated()
            ->assertJsonPath('data.body', 'Is number 2 right?')->assertJsonPath('data.author.uuid', $ana->uuid)
            ->assertJsonPath('data.is_mine', true)->assertJsonPath('data.can_change', true)->assertJsonPath('data.is_edited', false)->assertJsonPath('data.files', [])->json('data.uuid');
        $this->assertSame([1, 0], [$teacher->notifications()->count(), $other->notifications()->count()]);
        $this->assertSame('New comment on Quiz 4', $teacher->notifications()->sole()->text);

        $this->actingAs($teacher)->getJson($url)->assertJsonValidationErrors('student');
        $this->getJson($this->url($quiz, $ana))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.is_mine', false)->assertJsonPath('data.0.can_change', false);
        $answer = $this->postJson($url, ['body' => 'Look at it again.', 'student_uuid' => $ana->uuid])->assertCreated()->json('data.uuid');
        $this->assertSame([1, 1, 0], [$teacher->notifications()->count(), $ana->notifications()->count(), $ben->notifications()->count()]);

        // Admins of the school can help.
        foreach ([User::factory()->admin()->create(), User::factory()->admin('school_admin')->create()] as $admin) {
            $this->actingAs($admin)->getJson($this->url($quiz, $ana))->assertOk();
            $this->postJson($url, ['body' => 'Hello', 'student_uuid' => $ana->uuid])->assertCreated();
        }
        $elsewhere = School::create(['name' => 'Another School', 'code' => 'TWO']);
        $strangers = [$other, $parent, $outsider, User::factory()->admin('school_registrar')->create(), User::factory()->admin('school_admin')->inSchool($elsewhere)->create()->refresh()];
        foreach ($strangers as $person) {
            $this->actingAs($person)->getJson($this->url($quiz, $ana))->assertForbidden();
            $this->postJson($url, ['body' => 'Hello', 'student_uuid' => $ana->uuid])->assertForbidden();
            $this->putJson("/api/comments/{$comment}", ['body' => 'Hello'])->assertForbidden();
            $this->deleteJson("/api/comments/{$comment}")->assertForbidden();
        }
        // A classmate gets their own conversation, whatever they ask for.
        $this->actingAs($ben)->getJson($this->url($quiz, $ana))->assertOk()->assertJsonCount(0, 'data');
        // Oldest first.
        $this->actingAs($ana)->getJson($url)->assertJsonCount(4, 'data')->assertJsonPath('data.0.uuid', $comment)->assertJsonPath('data.1.uuid', $answer);
        $this->assertSame(4, ActivityComment::where('student_id', $ana->id)->count());
    }

    public function test_only_the_author_changes_or_removes_a_comment(): void
    {
        $teacher = User::factory()->teacher()->create();
        $ana = User::factory()->student()->create();
        $quiz = $this->activity($this->course($teacher, [$ana]), ['title' => 'Quiz']);
        $uuid = $this->actingAs($ana)->postJson($this->url($quiz), ['body' => 'Helo'])->json('data.uuid');

        foreach ([$teacher, User::factory()->admin()->create()] as $person) {
            $this->actingAs($person)->putJson("/api/comments/{$uuid}", ['body' => 'X'])->assertForbidden();
            $this->deleteJson("/api/comments/{$uuid}")->assertForbidden();
        }
        $this->travel(5)->minutes();
        $this->actingAs($ana)->putJson("/api/comments/{$uuid}", ['body' => ' '])->assertJsonPath('errors.body.0', 'Write something, or add a file.');
        $this->putJson("/api/comments/{$uuid}", ['body' => 'Hello'])->assertOk()->assertJsonPath('data.body', 'Hello')->assertJsonPath('data.is_edited', true);
        $this->getJson($this->url($quiz))->assertJsonPath('data.0.is_edited', true)->assertJsonPath('data.0.can_change', true);
        $this->deleteJson("/api/comments/{$uuid}")->assertNoContent();
        $this->getJson($this->url($quiz))->assertJsonCount(0, 'data');
    }

    public function test_only_given_sections_with_a_highest_score_have_comments(): void
    {
        [$teacher, $two] = User::factory()->teacher()->count(2)->create();
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $course = $this->course($teacher, [$ana]);
        $this->classOf($course, $two, [$ben]);
        $text = $this->activity($course, ['title' => 'Read', 'type' => 'text', 'max_score' => null]);
        $quiz = $this->activity($course, ['title' => 'Quiz']);
        $planned = $this->activity($course, ['title' => 'Later', 'given_at' => null]);

        $this->actingAs($ana)->getJson($this->url($text))->assertStatus(422);
        $this->postJson($this->url($text), ['body' => 'Hello'])->assertStatus(422);
        $this->getJson($this->url($planned))->assertForbidden();
        $this->postJson($this->url($planned), ['body' => 'Hello'])->assertForbidden();
        $this->actingAs($teacher)->getJson($this->url($planned, $ana))->assertForbidden();
        // The class of Ben doesn't have the quiz yet.
        $this->actingAs($ben)->postJson($this->url($quiz), ['body' => 'Hello'])->assertForbidden();
        $this->actingAs($two)->postJson($this->url($quiz), ['body' => 'Hello', 'student_uuid' => $ben->uuid])->assertForbidden();
        $this->assertSame(0, ActivityComment::count());
    }

    public function test_only_the_people_of_the_conversation_open_its_files(): void
    {
        [$teacher, $other] = User::factory()->teacher()->count(2)->create();
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $course = $this->course($teacher, [$ana, $ben]);
        $this->classOf($course, $other);
        $url = $this->url($this->activity($course, ['title' => 'Quiz']));
        $picture = UploadedFile::fake()->createWithContent('Lab.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $voice = UploadedFile::fake()->createWithContent('Voice message.weba', "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm");
        $text = fn (string $name = 'Notes.txt', string $inside = 'hello') => UploadedFile::fake()->createWithContent($name, $inside);

        $this->actingAs($ana)->postJson($url)->assertJsonPath('errors.body.0', 'Write something, or add a file.');
        $this->postJson($url, ['files' => [$text('page.html')]])->assertJsonValidationErrors('files.0');
        $this->postJson($url, ['files' => [$text('page.pdf', '<html><script>1</script></html>')]])->assertJsonValidationErrors('files.0');
        $this->postJson($url, ['files' => array_map(fn () => $text(), range(1, 6))])->assertJsonPath('errors.files.0', 'Add up to 5 files.');
        $comment = $this->postJson($url, ['files' => [$text(), $picture, $voice]])->assertCreated()->assertJsonPath('data.body', null)->json('data');
        $files = $comment['files'];
        $this->assertSame([['file', 'image', 'audio'], 5], [array_column($files, 'kind'), $files[0]['size_bytes']]);

        $this->actingAs($teacher)->get($files[0]['url'])->assertOk()->assertDownload('Notes.txt')->assertHeader('Content-Type', 'application/octet-stream');
        $this->get($files[1]['url'])->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($files[2]['url'], ['Range' => 'bytes=0-3'])->assertStatus(206)->assertHeader('Content-Type', 'audio/webm');
        foreach ([$ben, $other, User::factory()->admin('school_registrar')->create()] as $person) {
            $this->actingAs($person)->getJson($files[0]['url'])->assertForbidden();
            $this->getJson("/api/files/{$files[0]['uuid']}/download")->assertForbidden();
        }
        // Not through a comment of someone else either.
        $own = $this->actingAs($ben)->postJson($url, ['body' => 'Hello'])->json('data.uuid');
        $this->getJson("/api/comments/{$own}/files/{$files[0]['uuid']}")->assertNotFound();

        // With files, the text may be empty. The files stay until the comment goes.
        $this->actingAs($ana)->putJson("/api/comments/{$comment['uuid']}", ['body' => null])->assertOk()->assertJsonCount(3, 'data.files');
        $this->travel(2)->days();
        $this->artisan('files:prune');
        $this->get($files[0]['url'])->assertOk();
        $this->deleteJson("/api/comments/{$comment['uuid']}")->assertNoContent();
        $this->artisan('files:prune');
        $this->assertDatabaseCount('files', 0);
        $this->assertSame([], $this->disk('local')->allFiles('files'));
    }

    public function test_each_term_has_its_own_conversation(): void
    {
        [$teacher, $before] = User::factory()->teacher()->count(2)->create();
        $ana = User::factory()->student()->create();
        $course = $this->course($before);
        $term = $this->term('2025-2026', '2025-06-01');
        $old = $this->classOf($course, $before, [$ana], $term);
        $quiz = $this->activity($course, ['title' => 'Quiz']);
        $old->activities()->attach($quiz->id, ['given_at' => now()]);
        $url = $this->url($quiz);
        $uuid = $this->actingAs($ana)->postJson($url, ['body' => 'First'])->assertCreated()->json('data.uuid');

        // Closed: students only read, whoever grades them can still answer.
        $term->update(['is_open' => false]);
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.can_change', false);
        $this->postJson($url, ['body' => 'Hello'])->assertStatus(422);
        $this->putJson("/api/comments/{$uuid}", ['body' => 'Hello'])->assertStatus(422);
        $this->deleteJson("/api/comments/{$uuid}")->assertStatus(422);
        $this->actingAs($before)->postJson($url, ['body' => 'Done', 'student_uuid' => $ana->uuid])->assertCreated();

        // Taking the course again starts an empty one. The older one is there to read, also while its term is open.
        $term->update(['is_open' => true]);
        $new = $this->classOf($course, $teacher, [$ana]);
        $new->activities()->attach($quiz->id, ['given_at' => now()]);
        $this->actingAs($ana)->getJson($url)->assertJsonCount(0, 'data');
        $this->getJson("{$url}?class={$old->uuid}")->assertJsonCount(2, 'data');
        $this->postJson($url, ['body' => 'Hello', 'class' => $old->uuid])->assertStatus(422);
        $this->postJson($url, ['body' => 'Second'])->assertCreated();
        $this->assertSame([1, 1], [$before->notifications()->count(), $teacher->notifications()->count()]);

        $this->actingAs($teacher)->getJson($this->url($quiz, $ana))->assertJsonCount(1, 'data')->assertJsonPath('data.0.body', 'Second');
        $this->getJson($this->url($quiz, $ana)."&class={$old->uuid}")->assertForbidden();
        $this->actingAs($before)->getJson($this->url($quiz, $ana))->assertForbidden();
        $this->getJson($this->url($quiz, $ana)."&class={$old->uuid}")->assertJsonCount(2, 'data');
    }
}
