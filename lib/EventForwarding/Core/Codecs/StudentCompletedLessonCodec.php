<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\EventForwarding\Core\Services\WirePayloadReader;
use Siren\LMS\Core\Events\StudentCompletedLesson;
use Siren\LMS\Core\Models\Course;
use Siren\LMS\Core\Models\Lesson;
use Siren\LMS\Core\Models\Student;

/**
 * Wire format of {@see StudentCompletedLesson}, sent to `student-completed-lesson`.
 *
 *     {
 *       "student": { "id": 55 },
 *       "lesson": { "id": 701 },
 *       "course": { "id": 700 },
 *       "educators": [ { "id": 3, "collaboratorId": 12 } ]
 *     }
 *
 * The student and educator ids are the platform's user ids, and the lesson
 * and course ids are the platform's post ids. course is null for a lesson
 * outside a course. Educators are described in {@see WithLmsFields}. A
 * student can rightly complete a lesson again after their progress is
 * reset, so a repeat is recognised by the sender's event id only.
 */
class StudentCompletedLessonCodec implements EventCodec
{
    use WithLmsFields;

    public function __construct(protected CollaboratorDatastore $collaborators)
    {
    }

    public static function getSlug(): string
    {
        return ForwardedEventSlug::STUDENT_COMPLETED_LESSON;
    }

    public static function getEventClass(): string
    {
        return StudentCompletedLesson::class;
    }

    public function encode(Event $event): array
    {
        $event = $this->expect($event);

        $course = $event->getCourse();

        return [
            'student' => $this->encodeRecord($event->getStudent()->getId()),
            'lesson' => $this->encodeRecord($event->getLesson()->getId()),
            'course' => $course === null ? null : $this->encodeRecord($course->getId()),
            'educators' => $this->encodeEducators($event->getEducators()),
        ];
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['student', 'lesson', 'course', 'educators']);

        $student = new Student($this->decodeRecordId($reader, 'student'), ForwardedBinding::userType($propertyId));
        $lesson = new Lesson($this->decodeRecordId($reader, 'lesson'));
        $course = $reader->has('course') ? new Course($this->decodeRecordId($reader, 'course')) : null;

        return new StudentCompletedLesson($student, $lesson, $this->decodeEducators($reader, 'educators', $propertyId), $course);
    }

    public function getDedupeKey(Event $event): ?string
    {
        return null;
    }

    /**
     * @throws \InvalidArgumentException When given another kind of event.
     */
    protected function expect(Event $event): StudentCompletedLesson
    {
        if (!$event instanceof StudentCompletedLesson) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . StudentCompletedLesson::class . ' only.'));
        }

        return $event;
    }
}
