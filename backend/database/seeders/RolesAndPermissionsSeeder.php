<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            // Dashboard & Analytics
            ['name' => 'dashboard.view', 'group' => 'dashboard', 'display_name' => 'View Dashboard'],
            ['name' => 'analytics.view', 'group' => 'analytics', 'display_name' => 'View Analytics & Reports'],
            ['name' => 'reports.export', 'group' => 'analytics', 'display_name' => 'Export Reports & Data'],

            // Students & Groups
            ['name' => 'students.view', 'group' => 'students', 'display_name' => 'View Students'],
            ['name' => 'students.manage', 'group' => 'students', 'display_name' => 'Create, Edit, Archive & Merge Students'],
            ['name' => 'students.import', 'group' => 'students', 'display_name' => 'Import Students (CSV/XLSX)'],
            ['name' => 'groups.view', 'group' => 'students', 'display_name' => 'View Student Groups'],
            ['name' => 'groups.manage', 'group' => 'students', 'display_name' => 'Manage Student Groups'],
            ['name' => 'suppression.view', 'group' => 'students', 'display_name' => 'View Suppression List'],
            ['name' => 'suppression.manage', 'group' => 'students', 'display_name' => 'Manage Suppression List'],

            // Voice Marketing
            ['name' => 'templates.view', 'group' => 'campaigns', 'display_name' => 'View Voice Templates'],
            ['name' => 'templates.manage', 'group' => 'campaigns', 'display_name' => 'Manage Voice Templates'],
            ['name' => 'campaigns.view', 'group' => 'campaigns', 'display_name' => 'View Campaigns'],
            ['name' => 'campaigns.manage', 'group' => 'campaigns', 'display_name' => 'Create, Edit & Duplicate Campaigns'],
            ['name' => 'campaigns.control', 'group' => 'campaigns', 'display_name' => 'Launch, Pause, Resume & Stop Campaigns'],
            ['name' => 'campaigns.test_call', 'group' => 'campaigns', 'display_name' => 'Initiate Authorized Test Calls'],
            ['name' => 'calls.view', 'group' => 'campaigns', 'display_name' => 'View Call History'],
            ['name' => 'calls.reconcile', 'group' => 'campaigns', 'display_name' => 'Reconcile CDR & Call Outcomes'],

            // Follow-up CRM
            ['name' => 'followups.view', 'group' => 'followups', 'display_name' => 'View Follow-up Leads & Tasks'],
            ['name' => 'followups.manage', 'group' => 'followups', 'display_name' => 'Update Follow-up Status & Notes'],
            ['name' => 'followups.assign', 'group' => 'followups', 'display_name' => 'Assign Follow-up Leads to Agents'],

            // Administration
            ['name' => 'integrations.manage', 'group' => 'admin', 'display_name' => 'Configure ePBX Integration & Webhooks'],
            ['name' => 'wallet.view', 'group' => 'admin', 'display_name' => 'View Wallet & Call Usage'],
            ['name' => 'wallet.manage', 'group' => 'admin', 'display_name' => 'Manage Wallet Rates & Limits'],
            ['name' => 'users.manage', 'group' => 'admin', 'display_name' => 'Manage Team Members & Roles'],
            ['name' => 'activity_logs.view', 'group' => 'admin', 'display_name' => 'View System Activity Logs'],
            ['name' => 'settings.manage', 'group' => 'admin', 'display_name' => 'Manage System Settings'],

            // Omnichannel Inbox & Moderator Performance
            ['name' => 'inbox.view', 'group' => 'inbox', 'display_name' => 'View Unified Inbox & Conversations'],
            ['name' => 'inbox.reply', 'group' => 'inbox', 'display_name' => 'Send Replies & Manage Conversations'],
            ['name' => 'channels.manage', 'group' => 'inbox', 'display_name' => 'Connect & Manage Social Channels'],
            ['name' => 'comments.manage', 'group' => 'inbox', 'display_name' => 'View & Reply to Social Comments'],
            ['name' => 'saved_messages.manage', 'group' => 'inbox', 'display_name' => 'Manage Quick Replies & Saved Messages'],
            ['name' => 'moderators.view', 'group' => 'inbox', 'display_name' => 'View Moderator Performance & Reply Stats'],
        ];

        $permissionIds = [];
        foreach ($permissions as $perm) {
            $model = Permission::updateOrCreate(
                ['name' => $perm['name']],
                $perm
            );
            $permissionIds[$perm['name']] = $model->id;
        }

        $roleDefinitions = [
            UserRole::SUPER_ADMIN->value => [
                'display_name' => 'Super Admin',
                'description' => 'Full system access including administrator accounts, API credentials, campaigns, analytics, and settings.',
                'permissions' => array_keys($permissionIds),
            ],
            UserRole::CAMPAIGN_MANAGER->value => [
                'display_name' => 'Campaign Manager',
                'description' => 'Create and manage campaigns, students, groups, voice templates, test calls, reports, and follow-up assignments.',
                'permissions' => [
                    'dashboard.view',
                    'analytics.view',
                    'reports.export',
                    'students.view',
                    'students.manage',
                    'students.import',
                    'groups.view',
                    'groups.manage',
                    'suppression.view',
                    'suppression.manage',
                    'templates.view',
                    'templates.manage',
                    'campaigns.view',
                    'campaigns.manage',
                    'campaigns.control',
                    'campaigns.test_call',
                    'calls.view',
                    'calls.reconcile',
                    'followups.view',
                    'followups.manage',
                    'followups.assign',
                    'wallet.view',
                    'inbox.view',
                    'inbox.reply',
                    'channels.manage',
                    'comments.manage',
                    'saved_messages.manage',
                    'moderators.view',
                ],
            ],
            UserRole::FOLLOW_UP_AGENT->value => [
                'display_name' => 'Follow-up Agent',
                'description' => 'Access assigned interested students, update follow-up statuses, add notes, and schedule next follow-up dates.',
                'permissions' => [
                    'dashboard.view',
                    'students.view',
                    'calls.view',
                    'followups.view',
                    'followups.manage',
                    'inbox.view',
                    'inbox.reply',
                    'comments.manage',
                    'saved_messages.manage',
                ],
            ],
            UserRole::VIEWER->value => [
                'display_name' => 'Viewer',
                'description' => 'Read-only access to permitted reports and dashboards with masked student phone numbers.',
                'permissions' => [
                    'dashboard.view',
                    'analytics.view',
                    'campaigns.view',
                    'calls.view',
                    'students.view',
                    'groups.view',
                    'inbox.view',
                    'moderators.view',
                ],
            ],
        ];

        foreach ($roleDefinitions as $name => $def) {
            $role = Role::updateOrCreate(
                ['name' => $name],
                [
                    'display_name' => $def['display_name'],
                    'description' => $def['description'],
                ]
            );

            $ids = collect($def['permissions'])
                ->map(fn (string $permName) => $permissionIds[$permName] ?? null)
                ->filter()
                ->all();

            $role->permissions()->sync($ids);
        }
    }
}
