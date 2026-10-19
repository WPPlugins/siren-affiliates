<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\EventForwarding\Core\Services\WirePayloadReader;
use Siren\LMS\Core\Events\StudentCompletedCourse;
use Siren\LMS\Core\Models\Course;
use Siren\LMS\Core\Models\Student;

/**
 * Wire format of {@see StudentCompletedCourse}, sent to `student-completed-course`.
 *
 *     {
 *       "student": { "id": 55 },
 *       "course": { "id": 700 },
 *       "educators": [ { "id": 3, "collaboratorId": 12 } ]
 *     }
 *
 * The student and educator ids are the platform's user ids, and the course
 * id is the platform's post id. Educators are described in
 * {@see WithLmsFields}. A repeat is recognised by the sender's event id only,
 * as for a lesson.
 */
class StudentCompletedCourseCodec implements EventCodec
{
    use WithLmsFields;

    public function __construct(protected CollaboratorDatastore $collaborators)
    {
    }

    public static function getSlug(): string
    {
        return ForwardedEventSlug::STUDENT_COMPLETED_COURSE;
    }

    public static function getEventClass(): string
    {
        return StudentCompletedCourse::class;
    }

    public function encode(Event $event): array
    {
        $event = $this->expect($event);

        return [
            'student' => $this->encodeRecord($event->getStudent()->getId()),
            'course' => $this->encodeRecord($event->getCourse()->getId()),
            'educators' => $this->encodeEducators($event->getEducators()),
        ];
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['student', 'course', 'educators']);

        $student = new Student($this->decodeRecordId($reader, 'student'), ForwardedBinding::userType($propertyId));
        $course = new Course($this->decodeRecordId($reader, 'course'));

        return new StudentCompletedCourse($student, $course, $this->decodeEducators($reader, 'educators', $propertyId));
    }

    public function getDedupeKey(Event $event): ?string
    {
        return null;
    }

    /**
     * @throws \InvalidArgumentException When given another kind of event.
     */
    protected function expect(Event $event): StudentCompletedCourse
    {
        if (!$event instanceof StudentCompletedCourse) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . StudentCompletedCourse::class . ' only.'));
        }

        return $event;
    }
}
