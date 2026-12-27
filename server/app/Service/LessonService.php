<?php

namespace App\Service;

use App\Contracts\ImageStorage;
use App\Models\Activity;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\User;
use App\Repository\LessonRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class LessonService
{
    public function __construct(private LessonRepository $lessonRepository, private ActivityService $activityService, private NotificationService $notificationService, private ImageStorage $imageStorage) {}

    /** Without a position, the lesson goes to the end of the course. */
    public function createLesson(Course $course, array $data, ?UploadedFile $cover): Lesson
    {
        $lesson = $this->lessonRepository->create([
            'position' => (int) $course->lessons()->max('position') + 1,
            ...$this->prepare($data, $cover),
            'course_id' => $course->id,
        ]);
        $this->notificationService->send(User::whereHas('classes', fn ($classes) => $classes->where('classes.course_id', $course->id)->open())->pluck('id'), "New module in {$course->title}");

        return $lesson;
    }

    public function updateLesson(Lesson $lesson, array $data, ?UploadedFile $cover): Lesson
    {
        $oldCover = $lesson->cover_path;
        $this->lessonRepository->update($lesson, $this->prepare($data, $cover));

        if ($cover) {
            $this->imageStorage->delete($oldCover);
        }

        return $lesson;
    }

    /** Also deletes what is in the module, with the grades. */
    public function deleteLesson(Lesson $lesson): void
    {
        DB::transaction(function () use ($lesson) {
            $lesson->activities()->with('file')->get()->each(fn (Activity $activity) => $this->activityService->deleteActivity($activity));
            $this->lessonRepository->delete($lesson);
        });
        $this->imageStorage->delete($lesson->cover_path);
    }

    private function prepare(array $data, ?UploadedFile $cover): array
    {
        if ($cover) {
            $data['cover_path'] = $this->imageStorage->save('covers', $cover->get(), $cover->extension());
        }

        return Arr::except($data, 'cover');
    }
}
