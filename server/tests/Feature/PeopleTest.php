<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class PeopleTest extends TestCase
{
    public function test_friends(): void
    {
        $teacher = User::factory()->teacher()->create();
        [$ana, $ben, $cy, $stranger] = User::factory()->student()->count(4)->create();
        $this->course($teacher, [$ana, $ben, $cy]);
        $this->course($teacher, [$ben, $stranger], 'Not shared');

        $this->actingAs($ana)->getJson('/api/classmates')->assertJsonCount(2, 'data')->assertJsonMissingPath('data.0.email');
        $this->postJson('/api/friend-requests', ['user_uuid' => $stranger->uuid])->assertStatus(422);
        $this->postJson('/api/friend-requests', ['user_uuid' => $ana->uuid])->assertStatus(422);
        $request = $this->postJson('/api/friend-requests', ['user_uuid' => $ben->uuid])->assertCreated()->json('data.uuid');
        $this->postJson('/api/friend-requests', ['user_uuid' => $ben->uuid])->assertStatus(409);

        // Neither the sender nor someone else can accept it, and Ben can't start a second one.
        $this->postJson("/api/friend-requests/{$request}/accept")->assertNotFound();
        $this->actingAs($cy)->postJson("/api/friend-requests/{$request}/accept")->assertNotFound();
        $this->deleteJson("/api/friendships/{$request}")->assertNotFound();
        $this->actingAs($ben)->postJson('/api/friend-requests', ['user_uuid' => $ana->uuid])->assertStatus(409);

        $this->getJson('/api/friend-requests')->assertJsonCount(1, 'data')->assertJsonPath('data.0.person.uuid', $ana->uuid);
        $this->postJson("/api/friend-requests/{$request}/accept")->assertNoContent();
        $this->getJson('/api/friend-requests')->assertJsonCount(0, 'data');

        $friend = $this->actingAs($ana)->getJson('/api/friends')->assertJsonCount(1, 'data')->assertJsonPath('data.0.person.uuid', $ben->uuid)->json('data.0.person');
        $this->assertSame(['Welding'], array_column($friend['courses'], 'title'));
        $this->deleteJson("/api/friendships/{$request}")->assertNoContent();
        $this->getJson('/api/friends')->assertJsonCount(0, 'data');
    }

    public function test_teachers_and_parents(): void
    {
        [$teacher, $other] = User::factory()->teacher()->count(2)->create();
        $ana = User::factory()->student()->create();
        $mother = User::factory()->create();
        $ana->guardians()->attach($mother->id, ['relationship' => 'mother']);
        $this->course($teacher, [$ana]);
        $this->course($teacher, [], 'Not mine');
        $this->course($other, [], 'Also not mine');

        $this->actingAs($ana)->getJson('/api/teachers')->assertJsonCount(1, 'data')->assertJsonPath('data.0.detail', 'Teacher')->assertJsonCount(1, 'data.0.courses');
        $this->getJson('/api/parents')->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $mother->uuid)->assertJsonPath('data.0.detail', 'Mother');
        $this->actingAs($teacher)->getJson('/api/friends')->assertForbidden();
    }
}
