<?php

namespace Tests\Feature;

use App\Models\Personel;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    private function pdf(string $name = 'Permit.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%test");
    }

    public function test_a_school_is_added_with_documents(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $school = $this->post('/api/schools', [...$this->schoolData(), 'capacity' => '', 'documents' => [
            ['title' => 'Business permit', 'file' => $this->pdf()],
            ['title' => 'Front of the building', 'file' => UploadedFile::fake()->createWithContent('front.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='))],
        ]], ['Accept' => 'application/json'])->assertCreated()->assertJsonCount(2, 'data.documents')
            ->assertJsonPath('data.documents.0.title', 'Business permit')->assertJsonPath('data.documents.0.name', 'Permit.pdf')->assertJsonMissingPath('data.documents.0.value')->json('data');

        // The database has a title and the path as value.
        [$permit, $front] = School::firstWhere('code', 'NEAR')->documents;
        $this->assertSame("documents/{$permit['id']}.pdf", $permit['value']);
        $this->disk('local')->assertExists([$permit['value'], $front['value']]);
        $this->get("/api/schools/{$school['uuid']}/documents/{$permit['id']}")->assertOk()->assertDownload('Permit.pdf');
        $this->getJson("/api/schools/{$school['uuid']}/documents/unknown")->assertNotFound();

        // Another title, one more and one less. The rest stays.
        $this->post("/api/schools/{$school['uuid']}", ['_method' => 'PUT', 'documents' => [['id' => $permit['id'], 'title' => 'Permit 2027'], ['title' => 'Lease', 'file' => $this->pdf('Lease.pdf')]], 'removed_documents' => [$front['id']]], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonCount(2, 'data.documents')->assertJsonPath('data.documents.0.title', 'Permit 2027')->assertJsonPath('data.documents.1.title', 'Lease');
        $this->disk('local')->assertMissing($front['value']);
        $this->putJson("/api/schools/{$school['uuid']}", ['name' => 'Next School'])->assertJsonCount(2, 'data.documents');

        $this->putJson("/api/schools/{$school['uuid']}", ['removed_documents' => School::firstWhere('code', 'NEAR')->documents ? array_column(School::firstWhere('code', 'NEAR')->documents, 'id') : []])->assertOk();
        $this->assertSame([], $this->disk('local')->allFiles('documents'));
    }

    public function test_wrong_documents_are_refused_and_nothing_stays_behind(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $send = fn (array $documents, array $more = []) => $this->post('/api/schools', [...$this->schoolData(), 'documents' => $documents, ...$more], ['Accept' => 'application/json']);

        $send([['title' => '', 'file' => $this->pdf()], ['title' => 'No file']])->assertJsonPath('errors', ['documents.0.title' => ['Enter a title.'], 'documents.1.file' => ['Choose a file.']]);
        $send([['title' => 'Program', 'file' => $this->pdf('virus.exe')]])->assertJsonValidationErrors('documents.0.file');
        $send([['title' => 'Program', 'file' => UploadedFile::fake()->createWithContent('Permit.pdf', 'MZ program')]])->assertJsonValidationErrors('documents.0.file');
        $send(array_fill(0, 21, ['title' => 'Permit', 'file' => $this->pdf()]))->assertJsonValidationErrors('documents');
        $this->assertDatabaseMissing('schools', ['code' => 'NEAR']);
        $this->assertSame([], $this->disk('local')->allFiles('documents'));
    }

    public function test_personnel_has_documents_and_only_their_admins_get_them(): void
    {
        $admin = User::factory()->admin('school_admin')->create();
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        $person = ['role' => 'teacher', 'first_name' => 'Tina', 'last_name' => 'Lopez', 'email' => 'tina@enj.example', 'login_id' => 'tina', 'phone' => '0977 117 1913'];
        $uuid = $this->actingAs($admin)->post('/api/users', [...$person, 'documents' => [['title' => 'Contract', 'file' => $this->pdf('Contract.pdf')]]], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.documents.0.title', 'Contract')->json('data.uuid');
        $tina = User::firstWhere('uuid', $uuid);
        $link = "/api/users/{$uuid}/documents/{$tina->personel->documents[0]['id']}";
        $this->get($link)->assertOk()->assertDownload('Contract.pdf');

        foreach ([User::factory()->admin('school_admin')->inSchool($far), User::factory()->admin('school_registrar'), User::factory()->teacher()] as $other) {
            $this->actingAs($other->create())->getJson($link)->assertForbidden();
        }
        $this->actingAs($tina)->getJson($link)->assertForbidden();
        $this->getJson('/api/auth/me')->assertOk()->assertJsonMissingPath('data.documents');

        $student = ['role' => 'student', 'first_name' => 'Sam', 'last_name' => 'Lopez', 'email' => 'sam@enj.example', 'level' => 'tech_voc'];
        $this->actingAs($admin)->post('/api/users', [...$student, 'documents' => [['title' => 'Card', 'file' => $this->pdf()]]], ['Accept' => 'application/json'])->assertJsonValidationErrors('documents');

        $this->putJson("/api/users/{$uuid}", ['removed_documents' => [$tina->personel->documents[0]['id']]])->assertOk()->assertJsonCount(0, 'data.documents');
        $this->assertSame([], Personel::find($tina->id)->documents);
    }

    public function test_documents_go_to_cloudflare_once_it_is_set_up(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $add = fn (string $code) => $this->post('/api/schools', [...$this->schoolData($code), 'documents' => [['title' => 'Permit', 'file' => $this->pdf()]]], ['Accept' => 'application/json'])->assertCreated()->json('data');
        $before = $add('BEFORE');
        Storage::fake('r2');
        Storage::fake('r2_portal');
        config(['filesystems.disks.r2.bucket' => 'enj', 'filesystems.disks.r2_portal.bucket' => 'enj-portal']);
        $after = $add('AFTER');
        $this->disk('r2_portal')->assertExists("documents/{$after['documents'][0]['id']}.pdf");
        $this->disk('local')->assertMissing("documents/{$after['documents'][0]['id']}.pdf");

        $moved = "documents/{$before['documents'][0]['id']}.pdf";
        $this->disk('r2')->put($moved, $this->disk('local')->get($moved));
        $this->disk('local')->delete($moved);
        $this->artisan('images:to-cloudflare')->assertSuccessful();
        $this->disk('r2_portal')->assertExists($moved);
        $this->get("/api/schools/{$before['uuid']}/documents/{$before['documents'][0]['id']}")->assertOk()->assertDownload('Permit.pdf');
    }
}
