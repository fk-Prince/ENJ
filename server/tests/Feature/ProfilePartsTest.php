<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\User;
use App\Service\FileService;
use App\Service\NotificationService;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ProfilePartsTest extends TestCase
{
    public function test_settings_are_saved_as_json_and_checked(): void
    {
        $ana = User::factory()->student()->create();

        $this->actingAs($ana)->getJson('/api/auth/me')->assertJsonPath('data.settings.privacy.messages', true)->assertJsonPath('data.settings.display.auto_slide', true);
        $this->putJson('/api/settings', ['privacy' => ['messages' => false], 'social' => ['facebook' => 'ana.reyes']])->assertOk();
        $this->putJson('/api/settings', ['display' => ['auto_slide' => false]])->assertOk()
            ->assertJsonPath('data.settings.privacy.messages', false)->assertJsonPath('data.settings.privacy.listed', true)->assertJsonPath('data.settings.display.auto_slide', false);
        $this->assertEquals(['privacy' => ['messages' => false], 'social' => ['facebook' => 'ana.reyes'], 'display' => ['auto_slide' => false]], $ana->refresh()->settings);

        $this->putJson('/api/settings', ['social' => ['facebook' => 'https://bad.example/x']])->assertJsonValidationErrors('social.facebook');
        $this->putJson('/api/settings', ['privacy' => ['is_admin' => true]])->assertJsonValidationErrors('privacy');
        $this->getJson("/api/profiles/{$ana->uuid}")->assertJsonPath('data.social', ['facebook' => 'ana.reyes']);
        // Nobody else gets them, not even an admin.
        $this->actingAs(User::factory()->admin()->create())->getJson("/api/users/{$ana->uuid}")->assertOk()->assertJsonMissingPath('data.settings');
    }

    public function test_friend_settings_are_respected(): void
    {
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $this->course(User::factory()->teacher()->create(), [$ana, $ben]);

        $this->actingAs($ana)->putJson('/api/settings', ['privacy' => ['friend_requests' => false, 'listed' => false]])->assertOk();
        $this->actingAs($ben)->getJson('/api/classmates')->assertJsonCount(0, 'data');
        $this->postJson('/api/friend-requests', ['user_uuid' => $ana->uuid])->assertStatus(422);
        $this->actingAs($ana)->putJson('/api/settings', ['privacy' => ['friend_requests' => true, 'listed' => true]])->assertOk();
        $this->actingAs($ben)->getJson('/api/classmates')->assertJsonCount(1, 'data');
        $this->postJson('/api/friend-requests', ['user_uuid' => $ana->uuid])->assertCreated();
    }

    public function test_messages_are_private_and_each_side_has_their_own_copy(): void
    {
        $teacher = User::factory()->teacher()->create();
        $admin = User::factory()->admin()->create();
        [$ana, $ben, $stranger] = User::factory()->student()->count(3)->create();
        $this->course($teacher, [$ana, $ben]);
        $message = fn (User $to) => ['recipient_uuid' => $to->uuid, 'subject' => 'Hello', 'body' => 'See you at the lab.'];

        $uuid = $this->actingAs($ana)->postJson('/api/messages', $message($ben))->assertCreated()->assertJsonPath('data.is_mine', true)->json('data.uuid');
        $this->postJson('/api/messages', $message($stranger))->assertJsonValidationErrors('recipient_uuid');
        $this->postJson('/api/messages', $message($ana))->assertJsonValidationErrors('recipient_uuid');
        $this->postJson('/api/messages', [])->assertJsonPath('errors.recipient_uuid.0', 'Choose who gets it.');
        $names = collect($this->getJson('/api/messages/contacts')->assertOk()->json('data'))->pluck('uuid');
        $this->assertEqualsCanonicalizing([$ben->uuid, $teacher->uuid, $admin->uuid], $names->all());

        foreach ([$admin, $teacher, $stranger] as $other) {
            $this->actingAs($other)->getJson("/api/messages/{$uuid}")->assertNotFound();
            $this->postJson('/api/messages/read', ['uuids' => [$uuid], 'read' => true])->assertNoContent();
            $this->deleteJson('/api/messages', ['uuids' => [$uuid]])->assertNoContent();
        }
        $this->assertNull(Message::first()->read_at);

        $this->actingAs($ben)->getJson('/api/notifications')->assertJsonPath('unread_messages', 1);
        $this->getJson('/api/messages?box=inbox')->assertJsonCount(1, 'data')->assertJsonPath('data.0.person.uuid', $ana->uuid);
        $this->getJson('/api/messages?box=inbox&search=nobody')->assertJsonCount(0, 'data');
        $this->getJson("/api/messages/{$uuid}")->assertOk()->assertJsonPath('data.body', 'See you at the lab.');
        $this->getJson('/api/notifications')->assertJsonPath('unread_messages', 0);
        $this->postJson('/api/messages/read', ['uuids' => [$uuid], 'read' => false])->assertNoContent();
        $this->getJson('/api/notifications')->assertJsonPath('unread_messages', 1);
        $this->deleteJson('/api/messages', ['uuids' => [$uuid]])->assertNoContent();
        $this->getJson("/api/messages/{$uuid}")->assertNotFound();

        $this->actingAs($ana)->getJson('/api/messages?box=sent')->assertJsonCount(1, 'data');
        $this->deleteJson('/api/messages', ['uuids' => [$uuid]])->assertNoContent();
        $this->assertSame(0, Message::count());

        $this->actingAs($ben)->putJson('/api/settings', ['privacy' => ['messages' => false]])->assertOk();
        $this->actingAs($ana)->postJson('/api/messages', $message($ben))->assertJsonValidationErrors('recipient_uuid');
        $this->assertNotContains($ben->uuid, collect($this->getJson('/api/messages/contacts')->json('data'))->pluck('uuid'));
        $this->actingAs($teacher)->postJson('/api/messages', $message($ben))->assertCreated();
    }

    public function test_a_message_can_have_pictures_and_recordings(): void
    {
        [$ana, $ben, $carlo] = User::factory()->student()->count(3)->create();
        $this->course(User::factory()->teacher()->create(), [$ana, $ben, $carlo]);
        $message = ['recipient_uuid' => $ben->uuid, 'subject' => 'Hello'];
        $picture = fn () => UploadedFile::fake()->createWithContent('Lab.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $voice = UploadedFile::fake()->createWithContent('Voice message.weba', "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm");

        $this->actingAs($ana)->postJson('/api/messages', $message)->assertJsonPath('errors.body.0', 'Write a message, or add a picture or recording.');
        $this->postJson('/api/messages', [...$message, 'files' => [UploadedFile::fake()->createWithContent('page.txt', 'Hi')]])->assertJsonValidationErrors('files.0');
        $this->postJson('/api/messages', [...$message, 'files' => [UploadedFile::fake()->createWithContent('page.png', '<html><script>1</script></html>')]])->assertJsonValidationErrors('files.0');
        $this->postJson('/api/messages', [...$message, 'files' => array_map($picture, range(1, 6))])->assertJsonPath('errors.files.0', 'Add up to 5 files.');

        $sent = $this->postJson('/api/messages', [...$message, 'files' => [$picture(), $voice]])->assertCreated()->assertJsonPath('data.body', '')->json('data');
        $this->assertSame(['image', 'audio'], array_column($sent['files'], 'kind'));

        $this->actingAs($ben)->get($sent['files'][0]['url'])->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($sent['files'][1]['url'], ['Range' => 'bytes=0-3'])->assertStatus(206)->assertHeader('Content-Type', 'audio/webm');
        $this->actingAs($carlo)->get($sent['files'][0]['url'])->assertNotFound();

        // The files stay as long as one of the two keeps the message.
        $this->travel(2)->days();
        $this->actingAs($ana)->deleteJson('/api/messages', ['uuids' => [$sent['uuid']]])->assertNoContent();
        $this->artisan('files:prune');
        $this->actingAs($ben)->get($sent['files'][0]['url'])->assertOk();
        $this->deleteJson('/api/messages', ['uuids' => [$sent['uuid']]])->assertNoContent();
        $this->artisan('files:prune');
        $this->assertDatabaseCount('files', 0);
        $this->assertSame([], $this->disk('local')->allFiles('files'));
    }

    public function test_parents_and_the_teachers_of_their_children_can_write_each_other(): void
    {
        [$teacher, $otherTeacher] = User::factory()->teacher()->count(2)->create();
        $parent = User::factory()->createOne();
        $ana = User::factory()->student()->create();
        $ana->guardians()->attach($parent, ['relationship' => 'father']);
        $this->course($teacher, [$ana]);
        $message = fn (User $to) => ['recipient_uuid' => $to->uuid, 'subject' => 'Hello', 'body' => 'Hi'];

        $this->actingAs($parent)->postJson('/api/messages', $message($teacher))->assertCreated();
        $this->postJson('/api/messages', $message($ana))->assertCreated();
        $this->postJson('/api/messages', $message($otherTeacher))->assertStatus(422);
        $this->actingAs($teacher)->postJson('/api/messages', $message($parent))->assertCreated();
        $this->actingAs($otherTeacher)->postJson('/api/messages', $message($parent))->assertStatus(422);
    }

    public function test_photos_stay_private_until_shared(): void
    {
        $teacher = User::factory()->teacher()->create();
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $this->course($teacher, [$ana, $ben]);

        $photo = $this->actingAs($ana)->post('/api/photos', ['photos' => [UploadedFile::fake()->createWithContent('a.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='))]], ['Accept' => 'application/json'])->assertCreated()->json('data.0');
        $this->post('/api/photos', ['photos' => [UploadedFile::fake()->create('a.pdf', 5)]], ['Accept' => 'application/json'])->assertStatus(422);
        $this->putJson("/api/photos/{$photo['uuid']}", ['caption' => 'My plate'])->assertOk()->assertJsonPath('data.caption', 'My plate');
        $this->get("/api/photos/{$photo['uuid']}/image")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($teacher)->getJson("/api/profiles/{$ana->uuid}/photos")->assertJsonCount(1, 'data');

        $this->actingAs($ben)->getJson("/api/profiles/{$ana->uuid}/photos")->assertForbidden();
        $this->getJson("/api/photos/{$photo['uuid']}/image")->assertForbidden();
        $this->deleteJson("/api/photos/{$photo['uuid']}")->assertNotFound();
        $this->putJson("/api/photos/{$photo['uuid']}", ['caption' => 'x'])->assertNotFound();
        $this->actingAs($ana)->putJson('/api/settings', ['privacy' => ['show_photos' => true]])->assertOk();
        $this->actingAs($ben)->getJson("/api/photos/{$photo['uuid']}/image")->assertOk();
        $this->actingAs(User::factory()->student()->create())->getJson("/api/photos/{$photo['uuid']}/image")->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())->deleteJson("/api/photos/{$photo['uuid']}")->assertNoContent();
        $this->assertSame([], $this->disk('local')->allFiles('gallery'));
    }

    public function test_portfolio_shows_own_files_only(): void
    {
        $teacher = User::factory()->teacher()->create();
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $this->course($teacher, [$ana, $ben]);
        $files = app(FileService::class);
        $mine = $files->storeInLocker([UploadedFile::fake()->createWithContent('plate.txt', 'Mine')], $ana)[0];
        $teachers = $files->store(UploadedFile::fake()->createWithContent('exam.txt', 'Secret'), $teacher);
        $files->addToLocker($teachers, $ana);

        $this->actingAs($ana)->postJson('/api/portfolio', [])->assertJsonPath('errors.file.0', 'Choose a file.');
        $this->postJson('/api/portfolio', ['file_uuid' => $teachers->uuid])->assertJsonValidationErrors('file_uuid');
        $uuid = $this->postJson('/api/portfolio', ['file_uuid' => $mine->uuid, 'note' => 'Plate 6'])->assertCreated()->assertJsonPath('data.file.name', 'plate.txt')->json('data.uuid');
        $this->postJson('/api/portfolio', ['file_uuid' => $mine->uuid])->assertJsonValidationErrors('file_uuid');
        $this->post('/api/portfolio', ['file' => UploadedFile::fake()->createWithContent('new.txt', 'New')], ['Accept' => 'application/json'])->assertCreated();
        $this->putJson("/api/portfolio/{$uuid}", ['note' => 'Best plate'])->assertOk()->assertJsonPath('data.note', 'Best plate');

        $this->actingAs($ben)->getJson("/api/profiles/{$ana->uuid}/portfolio")->assertForbidden();
        $this->getJson("/api/files/{$mine->uuid}/download")->assertForbidden();
        $this->putJson("/api/portfolio/{$uuid}", ['note' => 'x'])->assertNotFound();
        $this->actingAs($ana)->putJson('/api/settings', ['privacy' => ['show_portfolio' => true]])->assertOk();
        $this->actingAs($ben)->getJson("/api/profiles/{$ana->uuid}/portfolio")->assertJsonCount(2, 'data');
        $this->getJson("/api/files/{$mine->uuid}/download")->assertOk();

        // The portfolio keeps the file, also when it leaves the locker.
        $this->actingAs($ana)->deleteJson("/api/locker/{$mine->uuid}")->assertNoContent();
        $this->travel(2)->days();
        $files->prune();
        $this->assertDatabaseHas('files', ['uuid' => $mine->uuid]);
        $this->deleteJson("/api/portfolio/{$uuid}")->assertNoContent();
        $this->assertSame(1, $files->prune());
    }

    public function test_notifications_can_be_read_and_removed_one_by_one(): void
    {
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        foreach (['One', 'Two'] as $text) {
            app(NotificationService::class)->send([$ana->id, $ben->id], $text);
        }

        $uuids = collect($this->actingAs($ana)->getJson('/api/notifications')->assertJsonPath('unread', 2)->json('data'))->pluck('uuid');
        $this->postJson('/api/notifications/read', ['uuids' => [$uuids[0]]])->assertNoContent();
        $this->getJson('/api/notifications')->assertJsonPath('unread', 1);
        $this->actingAs($ben)->deleteJson('/api/notifications', ['uuids' => [$uuids[0]]])->assertNoContent();
        $this->actingAs($ana)->deleteJson('/api/notifications', ['uuids' => []])->assertStatus(422);
        $this->deleteJson('/api/notifications', ['uuids' => [$uuids[0]]])->assertNoContent();
        $this->getJson('/api/notifications')->assertJsonCount(1, 'data')->assertJsonPath('data.0.text', 'One');
        $this->deleteJson('/api/notifications')->assertNoContent();
        $this->getJson('/api/notifications')->assertJsonCount(0, 'data');
        $this->actingAs($ben)->getJson('/api/notifications')->assertJsonCount(2, 'data');
    }
}
