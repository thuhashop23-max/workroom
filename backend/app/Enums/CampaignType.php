<?php

namespace App\Enums;

enum CampaignType: string
{
    case COURSE_PROMOTION = 'course_promotion';
    case ADMISSION_CONFIRMATION = 'admission_confirmation';
    case WEBINAR_INVITATION = 'webinar_invitation';
    case EVENT_REGISTRATION = 'event_registration';
    case CLASS_REMINDER = 'class_reminder';
    case FEEDBACK_COLLECTION = 'feedback_collection';
    case ENROLLMENT_INTEREST = 'enrollment_interest';
    case CUSTOM = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::COURSE_PROMOTION => 'Course Promotion',
            self::ADMISSION_CONFIRMATION => 'Admission Confirmation',
            self::WEBINAR_INVITATION => 'Webinar Invitation',
            self::EVENT_REGISTRATION => 'Event Registration',
            self::CLASS_REMINDER => 'Class Reminder',
            self::FEEDBACK_COLLECTION => 'Feedback Collection',
            self::ENROLLMENT_INTEREST => 'Enrollment Interest Verification',
            self::CUSTOM => 'Custom Campaign',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
