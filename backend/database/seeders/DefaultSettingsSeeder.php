<?php

namespace Database\Seeders;

use App\Enums\CampaignType;
use App\Models\IntegrationSetting;
use App\Models\SystemSetting;
use App\Models\VoiceTemplate;
use Illuminate\Database\Seeder;

class DefaultSettingsSeeder extends Seeder
{
    public function run(): void
    {
        IntegrationSetting::epbx();

        $defaults = [
            ['key' => 'organization_name', 'group' => 'general', 'value' => config('nexcall.organization_name', 'NovoNex'), 'type' => 'string', 'description' => 'Organization name used in voice scripts'],
            ['key' => 'support_number', 'group' => 'general', 'value' => config('nexcall.support_number', '01700000000'), 'type' => 'string', 'description' => 'Official student support phone number'],
            ['key' => 'timezone', 'group' => 'general', 'value' => 'Asia/Dhaka', 'type' => 'string', 'description' => 'Display timezone'],
            ['key' => 'default_calling_window_start', 'group' => 'calling', 'value' => '09:00', 'type' => 'string', 'description' => 'Default daily calling window start (HH:MM Asia/Dhaka)'],
            ['key' => 'default_calling_window_end', 'group' => 'calling', 'value' => '21:00', 'type' => 'string', 'description' => 'Default daily calling window end (HH:MM Asia/Dhaka)'],
            ['key' => 'data_retention_days', 'group' => 'privacy', 'value' => '365', 'type' => 'integer', 'description' => 'Days to retain call attempt and webhook logs'],
            ['key' => 'require_consent_for_campaigns', 'group' => 'privacy', 'value' => '1', 'type' => 'boolean', 'description' => 'Enforce verified marketing consent before placing promotional calls'],
        ];

        foreach ($defaults as $item) {
            SystemSetting::firstOrCreate(
                ['key' => $item['key']],
                $item
            );
        }

        $templates = [
            [
                'name' => 'Bangla Course Promotion (Standard IVR)',
                'language' => 'bn',
                'campaign_type' => CampaignType::COURSE_PROMOTION->value,
                'script_body' => 'আসসালামু আলাইকুম {{student_name}}। আমি {{organization_name}} থেকে একটি স্বয়ংক্রিয় কল করছি। আমাদের আসন্ন {{course_name}} কোর্স সম্পর্কে বিস্তারিত জানতে আগ্রহী হলে ১ চাপুন। আগ্রহী না হলে ২ চাপুন। ধন্যবাদ।',
                'confirm_message' => 'ধন্যবাদ। আপনার আগ্রহ আমরা গ্রহণ করেছি। আমাদের প্রতিনিধি পরবর্তীতে আপনার সঙ্গে যোগাযোগ করবেন।',
                'cancel_message' => 'ধন্যবাদ। এই অফারের জন্য আপনাকে আর যোগাযোগ করা হবে না।',
                'detected_variables' => ['student_name', 'organization_name', 'course_name'],
                'is_active' => true,
            ],
            [
                'name' => 'English Course Promotion (Standard IVR)',
                'language' => 'en',
                'campaign_type' => CampaignType::COURSE_PROMOTION->value,
                'script_body' => 'Hello {{student_name}}. This is an automated voice call from {{organization_name}}. If you are interested in learning more about our upcoming {{course_name}} program, please press 1. If you are not interested, please press 2. Thank you.',
                'confirm_message' => 'Thank you. We have recorded your interest and an academic advisor will contact you shortly.',
                'cancel_message' => 'Thank you. You will not be contacted further for this campaign.',
                'detected_variables' => ['student_name', 'organization_name', 'course_name'],
                'is_active' => true,
            ],
            [
                'name' => 'Bangla Webinar Confirmation',
                'language' => 'bn',
                'campaign_type' => CampaignType::WEBINAR_INVITATION->value,
                'script_body' => 'আসসালামু আলাইকুম {{student_name}}। {{organization_name}} থেকে বলছি। {{event_date}} তারিখে আমাদের {{course_name}} ফ্রি ওয়েবিনারে অংশগ্রহণ নিশ্চিত করতে ১ চাপুন। অংশগ্রহণ করতে না পারলে ২ চাপুন।',
                'confirm_message' => 'ধন্যবাদ। ওয়েবিনারের জন্য আপনার আগ্রহ নিশ্চিত করা হয়েছে।',
                'cancel_message' => 'ধন্যবাদ। আপনার উত্তরটি সংরক্ষণ করা হয়েছে।',
                'detected_variables' => ['student_name', 'organization_name', 'event_date', 'course_name'],
                'is_active' => true,
            ],
            [
                'name' => 'English Class Reminder (One-Way Broadcast)',
                'language' => 'en',
                'campaign_type' => CampaignType::CLASS_REMINDER->value,
                'script_body' => 'Hello {{student_name}}, this is an automated reminder from {{organization_name}} for {{university}} {{batch}} students. Your {{course_name}} session starts on {{event_date}}. For assistance, call {{support_number}}.',
                'confirm_message' => null,
                'cancel_message' => null,
                'detected_variables' => ['student_name', 'organization_name', 'university', 'batch', 'course_name', 'event_date', 'support_number'],
                'is_active' => true,
            ],
        ];

        foreach ($templates as $tpl) {
            VoiceTemplate::firstOrCreate(
                ['name' => $tpl['name']],
                $tpl
            );
        }
    }
}
