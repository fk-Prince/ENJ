<?php

namespace Tests\Feature;

use App\Models\CourseView;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** The "Activity" panel and the numbers of the class on the course page. */
class CourseViewTest extends TestCase
{
    public function test_the_latest_activity_is_anonymous(): void
    {
        $teacher = User::factory()->teacher()->create();
        [$ana, $ben, $outsider] = User::factory()->student()->count(3)->create();
        $course = $this->course($teacher, [$ana, $ben]);
        $section = $this->activity($course, ['type' => 'text', 'title' => 'Read', 'instructions' => 'Read', 'max_score' => null]);
        $draft = $this->activity($course, ['type' => 'text', 'title' => 'Draft', 'instructions' => 'Read', 'max_score' => null, 'given_at' => null]);
        $url = "/api/courses/{$course->uuid}/views";

        $this->actingAs($outsider)->postJson($url)->assertForbidden();
        $this->actingAs($ana)->postJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.activity', null);
        $this->travel(1)->minutes();
        $this->postJson($url, ['activity_uuid' => $draft->uuid])->assertForbidden();
        $this->postJson($url, ['activity_uuid' => $section->uuid])->assertJsonCount(2, 'data')->assertJsonPath('data.0.activity.title', 'Read');

        $this->travel(1)->minutes();
        $this->actingAs($teacher)->postJson($url, ['activity_uuid' => $draft->uuid])->assertJsonCount(3, 'data')->assertJsonPath('data.0.activity.title', 'Draft')->assertDontSee([$ana->first_name, $ana->uuid]);
        $this->travel(1)->minutes();
        $views = $this->actingAs($ben)->postJson($url)->assertJsonCount(3, 'data')->json('data');
        $this->assertSame(['activity', 'viewed_at'], array_keys($views[1]));

        // Opening it again changes the time, it doesn't add a line.
        $this->travel(1)->minutes();
        $this->actingAs($ana)->postJson($url)->assertJsonPath('data.0.activity', null)->assertJsonCount(3, 'data');
        $this->assertSame(4, CourseView::count());
        $elsewhere = $this->activity($this->course($teacher, [$ana]), ['title' => 'Quiz', 'due_at' => now()]);
        $this->postJson($url, ['activity_uuid' => $elsewhere->uuid])->assertNotFound();
    }

    public function test_teachers_see_how_the_class_does(): void
    {
        $teacher = User::factory()->teacher()->create();
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $course = $this->course($teacher, [$ana, $ben]);
        $url = "/api/courses/{$course->uuid}";
        $this->actingAs($teacher)->getJson($url)->assertJsonPath('data.class.progress', null);

        $reading = $this->activity($course, ['type' => 'text', 'title' => 'Read', 'instructions' => 'Read', 'max_score' => null, 'position' => 1]);
        $quiz = $this->activity($course, ['title' => 'Quiz', 'due_at' => now()->addDay(), 'max_score' => 50, 'position' => 2]);
        $this->activity($course, ['title' => 'Draft', 'due_at' => now()->addDay(), 'given_at' => null, 'position' => 3]);
        $this->actingAs($ana)->postJson("/api/activities/{$reading->uuid}/finish")->assertNoContent();
        foreach ([[$ana, 50], [$ben, 40]] as [$student, $score]) {
            $work = $this->actingAs($student)->postJson("/api/activities/{$quiz->uuid}/submissions", ['file' => UploadedFile::fake()->createWithContent('a.txt', 'a')])->json('data.uuid');
            $this->actingAs($teacher)->patchJson("/api/submissions/{$work}", ['score' => $score])->assertOk();
        }

        $this->getJson($url)->assertJsonPath('data.class.progress', 75)->assertJsonPath('data.activities.1.submissions_count', 2)->assertJsonPath('data.activities.1.graded_count', 2)->assertJsonPath('data.activities.1.score_avg', 45);
        $student = $this->actingAs($ana)->getJson($url)->json('data');
        $this->assertArrayNotHasKey('progress', $student['class']);
        $this->assertArrayNotHasKey('score_avg', $student['activities'][1]);
        $this->assertCount(2, $student['activities']);

        // Someone who left doesn't count anymore.
        $course->students()->detach($ben->id);
        $this->actingAs($teacher)->getJson($url)->assertJsonPath('data.class.progress', 100)->assertJsonPath('data.activities.1.submissions_count', 1)->assertJsonPath('data.activities.1.score_avg', 50);
    }
}
