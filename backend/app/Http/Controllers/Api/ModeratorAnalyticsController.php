<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CommentReply;
use App\Models\Conversation;
use App\Models\FollowUpTask;
use App\Models\Message;
use App\Models\MetaWebhookEvent;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ModeratorAnalyticsController extends Controller
{
    /**
     * Get moderator performance metrics (exact NexFlow logic, without order coupling).
     */
    public function moderatorPerformance(Request $request): JsonResponse
    {
        if ($request->filled('start_date') && $request->filled('end_date')) {
            $startDate = Carbon::parse($request->start_date)->startOfDay();
            $endDate = Carbon::parse($request->end_date)->endOfDay();
        } elseif ($request->filled('start_date')) {
            $startDate = Carbon::parse($request->start_date)->startOfDay();
            $endDate = Carbon::parse($request->start_date)->endOfDay();
        } elseif ($request->filled('date')) {
            $startDate = Carbon::parse($request->date)->startOfDay();
            $endDate = Carbon::parse($request->date)->endOfDay();
        } else {
            $startDate = today()->startOfDay();
            $endDate = today()->endOfDay();
        }

        if ($startDate->gt($endDate)) {
            $temp = $startDate;
            $startDate = $endDate->copy()->startOfDay();
            $endDate = $temp->copy()->endOfDay();
        }

        // 1. Read vs Unread customer messages in date range
        $customerMessagesInRange = Message::where('sender_type', 'customer')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->get(['id', 'conversation_id', 'delivery_status', 'created_at']);

        $totalCustomerMessages = $customerMessagesInRange->count();
        $conversationIds = $customerMessagesInRange->pluck('conversation_id')->unique();
        $conversationsMap = Conversation::whereIn('id', $conversationIds)->get()->keyBy('id');

        $readCount = 0;
        $unreadCount = 0;

        foreach ($customerMessagesInRange as $cMsg) {
            $conv = $conversationsMap->get($cMsg->conversation_id);
            if ($cMsg->delivery_status === 'read' || ($conv && $conv->unread_count === 0)) {
                $readCount++;
            } else {
                $unreadCount++;
            }
        }

        $readRate = $totalCustomerMessages > 0 ? round(($readCount / $totalCustomerMessages) * 100, 1) : 100;
        $activeUnreadConversationsCount = Conversation::whereIn('id', $conversationIds)
            ->where('unread_count', '>', 0)
            ->count();

        // 2. Average response times in date range
        $allMessagesForTiming = Message::whereIn('conversation_id', $conversationIds)
            ->orderBy('conversation_id')
            ->orderBy('created_at', 'asc')
            ->get(['id', 'conversation_id', 'sender_type', 'sender_user_id', 'created_at']);

        $allResponseTimes = [];
        $moderatorResponseTimes = [];
        $messagesByConv = $allMessagesForTiming->groupBy('conversation_id');

        foreach ($messagesByConv as $convMsgs) {
            $pendingCustomerTime = null;

            foreach ($convMsgs as $m) {
                $mCreated = Carbon::parse($m->created_at);
                if ($m->sender_type === 'customer') {
                    if ($pendingCustomerTime === null) {
                        $pendingCustomerTime = $mCreated;
                    }
                } elseif (in_array($m->sender_type, ['moderator', 'ai', 'system'], true)) {
                    if ($pendingCustomerTime !== null) {
                        $inRange = ($pendingCustomerTime >= $startDate && $pendingCustomerTime <= $endDate)
                            || ($mCreated >= $startDate && $mCreated <= $endDate);

                        if ($inRange) {
                            $diffSec = abs($mCreated->diffInSeconds($pendingCustomerTime));
                            if ($diffSec >= 0 && $diffSec <= 604800) {
                                $allResponseTimes[] = $diffSec;
                                if ($m->sender_user_id) {
                                    $moderatorResponseTimes[$m->sender_user_id][] = $diffSec;
                                }
                            }
                        }
                        $pendingCustomerTime = null;
                    }
                }
            }
        }

        $avgTeamResponseSec = count($allResponseTimes) > 0 ? (int) round(array_sum($allResponseTimes) / count($allResponseTimes)) : null;

        $formatSecondsToHuman = function (?int $seconds): string {
            if ($seconds === null) {
                return 'No replies yet';
            }
            if ($seconds < 60) {
                return "{$seconds}s";
            }
            $mins = (int) floor($seconds / 60);
            $remSecs = $seconds % 60;
            if ($mins < 60) {
                return $remSecs > 0 ? "{$mins}m {$remSecs}s" : "{$mins}m";
            }
            $hours = (int) floor($mins / 60);
            $remMins = $mins % 60;
            return $remMins > 0 ? "{$hours}h {$remMins}m" : "{$hours}h";
        };

        // 3. Moderator metrics across all active staff users
        $moderators = User::with('roles')
            ->where('is_active', true)
            ->withCount(['assignedConversations', 'assignedFollowUps'])
            ->get()
            ->map(function ($mod) use ($startDate, $endDate, $moderatorResponseTimes, $formatSecondsToHuman) {
                $messagesSentInRange = Message::where('sender_user_id', $mod->id)
                    ->whereBetween('created_at', [$startDate, $endDate])
                    ->count();

                $customersHandledInRange = Message::where('sender_user_id', $mod->id)
                    ->whereBetween('created_at', [$startDate, $endDate])
                    ->distinct('conversation_id')
                    ->count('conversation_id');

                $commentsRepliedInRange = CommentReply::where('user_id', $mod->id)
                    ->whereBetween('created_at', [$startDate, $endDate])
                    ->count();

                $totalCustomersHandled = Message::where('sender_user_id', $mod->id)
                    ->distinct('conversation_id')
                    ->count('conversation_id');

                $allTimeMessagesSent = Message::where('sender_user_id', $mod->id)->count();

                $followupsCompleted = FollowUpTask::where('assigned_to', $mod->id)
                    ->whereIn('status', ['enrolled', 'closed', 'completed'])
                    ->count();

                $followupsPending = FollowUpTask::where('assigned_to', $mod->id)
                    ->whereNotIn('status', ['enrolled', 'closed', 'completed', 'not_interested'])
                    ->count();

                $modTimes = $moderatorResponseTimes[$mod->id] ?? [];
                $modAvgSec = count($modTimes) > 0 ? (int) round(array_sum($modTimes) / count($modTimes)) : null;

                return [
                    'id' => $mod->id,
                    'name' => $mod->name,
                    'email' => $mod->email,
                    'role' => $mod->primaryRole()?->name ?? 'staff',
                    'avatar_url' => $mod->avatar_url,
                    'start_date' => $startDate->toDateString(),
                    'end_date' => $endDate->toDateString(),
                    'customers_handled' => $customersHandledInRange,
                    'customers_handled_today' => $customersHandledInRange,
                    'messages_sent' => $allTimeMessagesSent,
                    'messages_sent_range' => $messagesSentInRange,
                    'messages_sent_today' => $messagesSentInRange,
                    'comments_replied_range' => $commentsRepliedInRange,
                    'comments_replied_today' => $commentsRepliedInRange,
                    'total_interactions_range' => $messagesSentInRange + $commentsRepliedInRange,
                    'total_customers_handled' => $totalCustomersHandled,
                    'assigned_conversations' => $mod->assigned_conversations_count,
                    'assigned_leads' => $mod->assigned_follow_ups_count,
                    'converted_leads' => $followupsCompleted,
                    'converted_leads_range' => 0,
                    'followups_completed' => $followupsCompleted,
                    'followups_pending' => $followupsPending,
                    'avg_first_response_min' => $modAvgSec !== null ? round($modAvgSec / 60, 1) : null,
                    'avg_response_time_seconds' => $modAvgSec,
                    'avg_response_time_formatted' => $formatSecondsToHuman($modAvgSec),
                    'total_replies_timed' => count($modTimes),
                    'conversion_rate' => $mod->assigned_follow_ups_count > 0
                        ? round(($followupsCompleted / $mod->assigned_follow_ups_count) * 100, 1)
                        : 0,
                ];
            });

        $summary = [
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'is_single_day' => $startDate->toDateString() === $endDate->toDateString(),
            'total_customers_handled' => $moderators->sum('customers_handled'),
            'total_messages_sent' => $moderators->sum('messages_sent_range'),
            'total_comments_replied' => $moderators->sum('comments_replied_range'),
            'active_moderators_count' => $moderators->where('customers_handled', '>', 0)->count(),
            'total_customer_messages' => $totalCustomerMessages,
            'read_messages_count' => $readCount,
            'unread_messages_count' => $unreadCount,
            'read_rate_percentage' => $readRate,
            'unread_conversations_count' => $activeUnreadConversationsCount,
            'active_conversations_count' => count($conversationIds),
            'avg_response_time_seconds' => $avgTeamResponseSec,
            'avg_response_time_formatted' => $formatSecondsToHuman($avgTeamResponseSec),
            'total_replies_timed' => count($allResponseTimes),
        ];

        return response()->json([
            'status' => 'success',
            'summary' => $summary,
            'data' => $moderators,
        ]);
    }

    /**
     * List incoming Meta webhook events ledger.
     */
    public function webhookEvents(Request $request): JsonResponse
    {
        $events = MetaWebhookEvent::orderByDesc('created_at')->paginate(25);

        return response()->json([
            'status' => 'success',
            'data' => $events,
        ]);
    }
}
