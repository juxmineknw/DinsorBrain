<?php

namespace App\Http\Controllers;

use App\Models\Collection;
use App\Models\Document;
use App\Models\Favorite;
use App\Models\Subscription;
use App\Models\Pin;
use App\Models\User;
use App\Models\Notification;
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class FavoriteController extends Controller
{
    protected $permissionService;

    public function __construct(PermissionService $permissionService)
    {
        $this->permissionService = $permissionService;
    }

    /**
     * Helper to find model by type and ID
     */
    private function findModel($type, $id)
    {
        // Handle both singular and plural forms
        $type = rtrim($type, 's');
        $isCollection = in_array($type, ['collection']);

        if ($isCollection) {
            return Collection::find($id);
        }
        return Document::find($id);
    }

    /**
     * Note: Parameter order ($id, $type) must match api.php route definition and defaults.
     */
    public function toggleStar(Request $request, $id, $type = null)
    {
        try {
            $type = $type ?? $request->input('type', 'document');
            Log::info("Toggle Star Request: type={$type}, id={$id}, user=" . auth()->id());

            $userId = auth()->id();
            $model = $this->findModel($type, $id);

            if (!$model) {
                return response()->json(['message' => 'Not found'], 404);
            }

            $favorite = $model->favorites()->where('user_id', $userId)->first();
            $isStarred = false;

            if ($favorite) {
                $favorite->delete();
            } else {
                $model->favorites()->create(['user_id' => $userId]);
                $isStarred = true;

                // Notify owner if not self
                $this->notifyOwner($model, $type, $id, 'star', 'New Star!', 'starred');
            }

            return response()->json(['is_starred' => $isStarred]);
        } catch (\Exception $e) {
            Log::error("Toggle Star Error: " . $e->getMessage());
            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    public function toggleSubscribe(Request $request, $id, $type = null)
    {
        try {
            $type = $type ?? $request->input('type', 'document');
            Log::info("Toggle Subscribe Request: type={$type}, id={$id}, user=" . auth()->id());

            $userId = auth()->id();
            $model = $this->findModel($type, $id);

            if (!$model) {
                return response()->json(['message' => 'Not found'], 404);
            }

            $subscription = $model->subscriptions()->where('user_id', $userId)->first();
            $isSubscribed = false;

            if ($subscription) {
                $subscription->delete();
            } else {
                $model->subscriptions()->create(['user_id' => $userId]);
                $isSubscribed = true;

                // Notify owner if not self
                $this->notifyOwner($model, $type, $id, 'subscribe', 'New Subscriber!', 'subscribed to');
            }

            return response()->json(['is_subscribed' => $isSubscribed]);
        } catch (\Exception $e) {
            Log::error("Toggle Subscribe Error: " . $e->getMessage());
            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    public function togglePin(Request $request, $id, $type = null)
    {
        $type = $type ?? $request->input('type', 'document');
        $userId = auth()->id();
        $model = $this->findModel($type, $id);

        if (!$model) {
            return response()->json(['message' => 'Not found'], 404);
        }

        $pin = $model->pins()->where('user_id', $userId)->first();
        $isPinned = false;

        if ($pin) {
            $pin->delete();
        } else {
            $model->pins()->create(['user_id' => $userId]);
            $isPinned = true;
        }

        return response()->json(['is_pinned' => $isPinned]);
    }

    public function index()
    {
        $user = auth()->user();
        $userId = $user->id;

        $collections = Collection::whereHas('favorites', function ($q) use ($userId) {
            $q->where('user_id', $userId);
        })->with(['createdBy:id,name,avatar', 'updatedBy:id,name'])->get()
            ->filter(function ($c) use ($user) {
                return $this->permissionService->can($user, 'view', $c);
            })
            ->map(function ($c) {
                $c->type = 'collection';
                $c->is_starred = true;
                return $c;
            });

        $documents = Document::whereHas('favorites', function ($q) use ($userId) {
            $q->where('user_id', $userId);
        })->with(['collection:id,name', 'createdBy:id,name,avatar', 'updatedBy:id,name'])->get()
            ->filter(function ($d) use ($user) {
                // Hide unpublished docs unless user is owner
                if (!$d->is_published && $d->created_by !== $user->id) {
                    return false;
                }
                return $this->permissionService->can($user, 'view', $d);
            })
            ->map(function ($d) {
                $d->type = 'document';
                $d->is_starred = true;
                if (!$d->title)
                    $d->title = 'Untitled';
                return $d;
            });

        $merged = $collections->merge($documents)->sortByDesc('updated_at')->values();

        return response()->json($merged);
    }

    public function subscriptions()
    {
        $user = auth()->user();
        $userId = $user->id;

        $collections = Collection::whereHas('subscriptions', function ($q) use ($userId) {
            $q->where('user_id', $userId);
        })->with(['createdBy:id,name,avatar', 'updatedBy:id,name'])->get()
            ->filter(function ($c) use ($user) {
                return $this->permissionService->can($user, 'view', $c);
            })
            ->map(function ($c) {
                $c->type = 'collection';
                $c->is_subscribed = true;
                return $c;
            });

        $documents = Document::whereHas('subscriptions', function ($q) use ($userId) {
            $q->where('user_id', $userId);
        })->with(['collection:id,name', 'createdBy:id,name,avatar', 'updatedBy:id,name'])->get()
            ->filter(function ($d) use ($user) {
                // Hide unpublished docs unless user is owner
                if (!$d->is_published && $d->created_by !== $user->id) {
                    return false;
                }
                return $this->permissionService->can($user, 'view', $d);
            })
            ->map(function ($d) {
                $d->type = 'document';
                $d->is_subscribed = true;
                if (!$d->title)
                    $d->title = 'Untitled';
                return $d;
            });

        $merged = $collections->merge($documents)->sortByDesc('updated_at')->values();

        return response()->json($merged);
    }

    public function getPinned()
    {
        $user = auth()->user();
        $userId = $user->id;

        $collections = Collection::whereHas('pins', function ($q) use ($userId) {
            $q->where('user_id', $userId);
        })->with(['createdBy:id,name,avatar'])->get()
            ->filter(function ($c) use ($user) {
                return $this->permissionService->can($user, 'view', $c);
            })
            ->map(function ($c) {
                $c->type = 'collection';
                $c->is_pinned = true;
                return $c;
            });

        $documents = Document::whereHas('pins', function ($q) use ($userId) {
            $q->where('user_id', $userId);
        })->with(['collection:id,name', 'createdBy:id,name,avatar'])->get()
            ->filter(function ($d) use ($user) {
                // Hide unpublished docs unless user is owner
                if (!$d->is_published && $d->created_by !== $user->id) {
                    return false;
                }
                return $this->permissionService->can($user, 'view', $d);
            })
            ->map(function ($d) {
                $d->type = 'document';
                $d->is_pinned = true;
                if (!$d->title)
                    $d->title = 'Untitled';
                return $d;
            });

        $merged = $collections->merge($documents)->sortBy('name')->values();

        return response()->json($merged);
    }

    private function notifyOwner($model, $type, $id, $action, $title, $messageAction)
    {
        try {
            $userId = auth()->id();
            $ownerId = $model->created_by;

            if ($ownerId && intval($ownerId) !== intval($userId)) {
                $isCollection = $model instanceof Collection;
                $itemName = $isCollection ? $model->name : $model->title;

                Notification::notify(
                    $ownerId,
                    $action,
                    $title,
                    auth()->user()->name . ' ' . $messageAction . ' your ' . ($isCollection ? 'collection' : 'document') . ' "' . $itemName . '"',
                    ($isCollection ? '/collection/' : '/doc/') . $id,
                    [
                        'triggered_by_user_id' => $userId,
                        'user_name' => auth()->user()->name,
                        'user_avatar' => auth()->user()->avatar,
                        'item_id' => $id,
                        'item_type' => $type
                    ]
                );
            }
        } catch (\Exception $e) {
            Log::error("Notification Error ({$action}): " . $e->getMessage());
        }
    }
}
