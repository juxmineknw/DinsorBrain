<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $userId = $request->user()->id;

        // Base types that we allow
        $allowedTypes = ['doc_updated', 'mentioned', 'member_added', 'permission_changed', 'test', 'star', 'subscribe', 'doc_commented', 'comment_like', 'comment_reply'];

        $notifications = Notification::where('user_id', $userId)
            ->whereIn('type', $allowedTypes)
            ->where(function ($query) use ($userId) {
                // Rule 1: Always show 'mentioned', 'member_added', 'permission_changed', 'test', 'subscribe', 'comment_reply'
                $query->whereIn('type', ['mentioned', 'member_added', 'permission_changed', 'test', 'subscribe', 'comment_reply'])
                    // Rule 2: For comments, stars, updates, only show if user is the creator of the target item
                    // Or if they explicitly clicked "subscribe" on it
                    // Since the payload varies, we check ownership through subqueries 
                    // based on document_id or collection_id stored in the data column
                    ->orWhere(function ($q) use ($userId) {
                    $q->whereIn('type', ['doc_commented', 'comment_like', 'star', 'doc_updated'])
                        ->where(function ($subQ) use ($userId) {
                            // Check if user owns the document mentioned in the payload
                            $subQ->whereExists(function ($exQ) use ($userId) {
                                $exQ->select(\DB::raw(1))
                                    ->from('documents')
                                    ->whereColumn('documents.id', \DB::raw("JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.document_id'))"))
                                    ->where('documents.created_by', $userId);
                            })
                                // Check if user owns the collection mentioned in the payload
                                ->orWhereExists(function ($exQ) use ($userId) {
                                $exQ->select(\DB::raw(1))
                                    ->from('collections')
                                    ->whereColumn('collections.id', \DB::raw("JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.collection_id'))"))
                                    ->where('collections.created_by', $userId);
                            })
                                // Check for favorite controller generic 'item_id'
                                ->orWhereExists(function ($exQ) use ($userId) {
                                $exQ->select(\DB::raw(1))
                                    ->from('documents')
                                    ->whereColumn('documents.id', \DB::raw("JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.item_id'))"))
                                    ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.item_type')) = 'document'")
                                    ->where('documents.created_by', $userId);
                            })
                                ->orWhereExists(function ($exQ) use ($userId) {
                                $exQ->select(\DB::raw(1))
                                    ->from('collections')
                                    ->whereColumn('collections.id', \DB::raw("JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.item_id'))"))
                                    ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.item_type')) = 'collection'")
                                    ->where('collections.created_by', $userId);
                            })
                                // Also allow if the user is explicitly subscribed to the document/collection
                                ->orWhereExists(function ($exQ) use ($userId) {
                                $exQ->select(\DB::raw(1))
                                    ->from('subscriptions')
                                    ->where('subscriptions.user_id', $userId)
                                    ->where(function ($sq) {
                                        $sq->where(function ($dq) {
                                            $dq->where('subscribable_type', \App\Models\Document::class)
                                                ->whereColumn('subscribable_id', \DB::raw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.document_id')), IF(JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.item_type')) = 'document', JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.item_id')), NULL))"));
                                        })->orWhere(function ($cq) {
                                            $cq->where('subscribable_type', \App\Models\Collection::class)
                                                ->whereColumn('subscribable_id', \DB::raw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.collection_id')), IF(JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.item_type')) = 'collection', JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.item_id')), NULL))"));
                                        });
                                    });
                            });
                        });
                });
            })
            ->recent(50)
            ->get();

        return response()->json($notifications);
    }

    public function unreadCount(Request $request)
    {
        $userId = $request->user()->id;

        $allowedTypes = ['doc_updated', 'mentioned', 'member_added', 'permission_changed', 'test', 'star', 'subscribe', 'doc_commented', 'comment_like', 'comment_reply'];

        $count = Notification::where('user_id', $userId)
            ->whereIn('type', $allowedTypes)
            ->where(function ($query) use ($userId) {
                // Rule 1: Always count 'mentioned', 'member_added', 'permission_changed', 'test', 'subscribe', 'comment_reply'
                $query->whereIn('type', ['mentioned', 'member_added', 'permission_changed', 'test', 'subscribe', 'comment_reply'])
                    // Rule 2: For other types, check ownership or subscription
                    ->orWhere(function ($q) use ($userId) {
                    $q->whereIn('type', ['doc_commented', 'comment_like', 'star', 'doc_updated'])
                        ->where(function ($subQ) use ($userId) {
                            $subQ->whereExists(function ($exQ) use ($userId) {
                                $exQ->select(\DB::raw(1))
                                    ->from('documents')
                                    ->whereColumn('documents.id', \DB::raw("JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.document_id'))"))
                                    ->where('documents.created_by', $userId);
                            })
                                ->orWhereExists(function ($exQ) use ($userId) {
                                    $exQ->select(\DB::raw(1))
                                        ->from('collections')
                                        ->whereColumn('collections.id', \DB::raw("JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.collection_id'))"))
                                        ->where('collections.created_by', $userId);
                                })
                                ->orWhereExists(function ($exQ) use ($userId) {
                                    $exQ->select(\DB::raw(1))
                                        ->from('documents')
                                        ->whereColumn('documents.id', \DB::raw("JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.item_id'))"))
                                        ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.item_type')) = 'document'")
                                        ->where('documents.created_by', $userId);
                                })
                                ->orWhereExists(function ($exQ) use ($userId) {
                                    $exQ->select(\DB::raw(1))
                                        ->from('collections')
                                        ->whereColumn('collections.id', \DB::raw("JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.item_id'))"))
                                        ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.item_type')) = 'collection'")
                                        ->where('collections.created_by', $userId);
                                })
                                ->orWhereExists(function ($exQ) use ($userId) {
                                    $exQ->select(\DB::raw(1))
                                        ->from('subscriptions')
                                        ->where('subscriptions.user_id', $userId)
                                        ->where(function ($sq) {
                                            $sq->where(function ($dq) {
                                                $dq->where('subscribable_type', \App\Models\Document::class)
                                                    ->whereColumn('subscribable_id', \DB::raw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.document_id')), IF(JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.item_type')) = 'document', JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.item_id')), NULL))"));
                                            })->orWhere(function ($cq) {
                                                $cq->where('subscribable_type', \App\Models\Collection::class)
                                                    ->whereColumn('subscribable_id', \DB::raw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.collection_id')), IF(JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.item_type')) = 'collection', JSON_UNQUOTE(JSON_EXTRACT(notifications.data, '$.item_id')), NULL))"));
                                            });
                                        });
                                });
                        });
                });
            })
            ->unread()
            ->count();

        return response()->json(['count' => $count]);
    }

    // Mark as read
    public function markAsRead(Request $request, $id)
    {
        $notification = Notification::where('user_id', $request->user()->id)
            ->findOrFail($id);

        $notification->update(['is_read' => true]);

        return response()->json(['message' => 'Marked as read']);
    }

    // Mark all as read
    public function markAllAsRead(Request $request)
    {
        Notification::where('user_id', $request->user()->id)
            ->unread()
            ->update(['is_read' => true]);

        return response()->json(['message' => 'All marked as read']);
    }

    // Delete notification
    public function destroy(Request $request, $id)
    {
        $notification = Notification::where('user_id', $request->user()->id)
            ->findOrFail($id);

        $notification->delete();

        return response()->json(['message' => 'Deleted']);
    }

    // Send a test push notification to the current user
    public function sendTestPush(Request $request)
    {
        $user = $request->user();

        // Create notification (this will also trigger push via Notification::notify)
        Notification::notify(
            $user->id,
            'test',
            '🎉 ทดสอบ Push Notification!',
            'ถ้าคุณเห็นแจ้งเตือนนี้ แสดงว่าระบบทำงานได้ถูกต้อง',
            '/dashboard',
            [
                'triggered_by_user_id' => $user->id,
                'user_name' => $user->name,
                'user_avatar' => $user->avatar
            ]
        );

        return response()->json([
            'message' => 'Test notification sent!',
            'subscriptions' => $user->pushSubscriptions()->count()
        ]);
    }
}
