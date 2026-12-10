<?php

namespace App\Http\Controllers;

use App\Models\Avatars;
use App\Models\avatarItems;
use App\Models\avatarSpaces;
use App\Models\avatar_xp;
use App\Models\catalogCategories;
use App\Models\items;
use App\Models\onlineUsers;
use App\Models\pets;
use App\Models\s2wCat;
use App\Models\s2wPrize;
use App\Models\spaceModels;
use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class GameController extends Controller
{
    private function resolveSpace($id): ?avatarSpaces
    {
        if (is_numeric($id)) {
            return avatarSpaces::find((int) $id);
        }
        return avatarSpaces::where('alias', $id)->first();
    }

    private function inferTheme(avatarSpaces $space, ?spaceModels $model): string
    {
        $cfg = (string) $space->config;
        if (preg_match('/theme=(mars|classic|night|garden|cyber)/i', $cfg, $m)) {
            return strtolower($m[1]);
        }
        $text = strtolower(($space->name ?? '') . ' ' . ($space->desc ?? '') . ' ' . ($model->model_details ?? ''));
        if (str_contains($text, 'mars') || str_contains($text, 'outpost') || str_contains($text, 'crater')) {
            return 'mars';
        }
        if (str_contains($text, 'garden') || str_contains($text, 'park') || str_contains($text, 'forest')) {
            return 'garden';
        }
        if (str_contains($text, 'club') || str_contains($text, 'night') || str_contains($text, 'vip')) {
            return 'night';
        }
        return 'classic';
    }

    private function grantXp(string $avatarId, int $xpGain, int $typeId = 8): void
    {
        $row = avatar_xp::where('avatar_id', $avatarId)->where('xpleveltype', $typeId)->first();
        if (!$row) {
            $row = avatar_xp::create([
                'avatar_id' => $avatarId,
                'level' => 1,
                'xp' => 0,
                'xpleveltype' => $typeId,
            ]);
        }
        $row->xp = (int) $row->xp + $xpGain;
        $row->level = max((int) $row->level, (int) floor(sqrt($row->xp / 100)) + 1);
        $row->save();
    }

    private function newItemGuid(): string
    {
        return substr(bin2hex(random_bytes(12)), 0, 20);
    }

    public function spaceState(Request $request, $id)
    {
        $space = $this->resolveSpace($id);
        if (!$space) {
            return response()->json(['error' => 'Space not found'], 404);
        }

        $model = spaceModels::where('model_id', $space->modelId)->first();

        // Mark stale online users offline (> 3 minutes without heartbeat/move)
        onlineUsers::where('online', true)
            ->where('updated_at', '<', now()->subMinutes(3))
            ->update(['online' => false]);

        $placed = avatarItems::join('items', 'items.model_id', '=', 'avatar_items.model_id')
            ->where('avatar_items.space_id', $space->id)
            ->select([
                'avatar_items.item_id',
                'avatar_items.user_id',
                'avatar_items.avatar_id',
                'avatar_items.model_id',
                'avatar_items.space_x',
                'avatar_items.space_y',
                'avatar_items.space_z',
                'avatar_items.space_angle',
                'avatar_items.state',
                'avatar_items.use',
                'avatar_items.item_config',
                'items.model_desc',
                'items.model_details',
                'items.model_cid',
                'items.model_tags',
                'items.model_icon',
                'avatar_items.interactable',
            ])
            ->get()
            ->map(function ($item) {
                $item->icon_url = rtrim(CONTENT_CONTENT, '/') . '/assets/' . ltrim((string) $item->model_icon, '/');
                return $item;
            });

        $players = onlineUsers::where('space_id', $space->id)
            ->where('online', true)
            ->get()
            ->map(function ($entry) {
                $av = Avatars::where('avatar_id', $entry->avatar_id)->first();
                if (!$av) {
                    return null;
                }
                $pet = pets::where('ownerId', $av->avatar_id)->where('active', 1)->first();
                return [
                    'avatar_id' => $av->avatar_id,
                    'fullName' => ucfirst($av->firstName) . ' ' . ucfirst($av->lastName),
                    'gender' => $av->gender === 'F' ? 'female' : 'male',
                    'configXML' => Utils::decompressStr($av->config),
                    'x' => $entry->x ?? 7,
                    'y' => $entry->y ?? 7,
                    'z' => $entry->z ?? 0,
                    'pet' => $pet ? ['name' => $pet->name, 'type' => str_contains((string) $pet->configString, 'cat') ? 'cat' : 'dog'] : null,
                ];
            })
            ->filter()
            ->values();

        $user = Auth::user();
        $isOwner = $user && ((int) $space->user_id === (int) $user->id || Utils::isAdmin($user));

        return response()->json([
            'space' => [
                'id' => $space->id,
                'name' => $space->name,
                'desc' => $space->desc,
                'modelId' => $space->modelId,
                'user_id' => $space->user_id,
                'isOwner' => $isOwner,
                'theme' => $this->inferTheme($space, $model),
                'gridCols' => 16,
                'gridRows' => 16,
            ],
            'model' => $model,
            'placedItems' => $placed,
            'onlinePlayers' => $players,
        ]);
    }

    public function enterSpace(Request $request, $id)
    {
        $space = $this->resolveSpace($id);
        $user = Auth::user();
        if (!$space || !$user || !$user->defaultAvatar) {
            return response()->json(['error' => 'Invalid space or avatar'], 404);
        }

        $x = (float) $request->input('x', 7);
        $y = (float) $request->input('y', 7);
        $z = (float) $request->input('z', 0);

        onlineUsers::updateOrCreate(
            ['avatar_id' => $user->defaultAvatar],
            [
                'space_id' => $space->id,
                'x' => $x,
                'y' => $y,
                'z' => $z,
                'local' => 0,
                'online' => 1,
            ]
        );

        return response()->json(['success' => true, 'space_id' => $space->id, 'x' => $x, 'y' => $y]);
    }

    public function moveAvatar(Request $request, $id)
    {
        $space = $this->resolveSpace($id);
        $user = Auth::user();
        if (!$space || !$user || !$user->defaultAvatar) {
            return response()->json(['error' => 'Invalid space or avatar'], 404);
        }

        $x = max(0, min(15, (float) $request->input('x', 7)));
        $y = max(0, min(15, (float) $request->input('y', 7)));
        $z = (float) $request->input('z', 0);

        onlineUsers::updateOrCreate(
            ['avatar_id' => $user->defaultAvatar],
            [
                'space_id' => $space->id,
                'x' => $x,
                'y' => $y,
                'z' => $z,
                'local' => 0,
                'online' => 1,
            ]
        );

        return response()->json(['success' => true, 'x' => $x, 'y' => $y, 'z' => $z]);
    }

    public function leaveSpace(Request $request, $id)
    {
        $user = Auth::user();
        if ($user && $user->defaultAvatar) {
            onlineUsers::where('avatar_id', $user->defaultAvatar)->update(['online' => 0]);
        }
        return response()->json(['success' => true]);
    }

    public function setSpaceTheme(Request $request, $id)
    {
        $space = $this->resolveSpace($id);
        $user = Auth::user();
        if (!$space || !$user) {
            return response()->json(['error' => 'Not found'], 404);
        }
        if ((int) $space->user_id !== (int) $user->id && !Utils::isAdmin($user)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $theme = strtolower((string) $request->input('theme', 'classic'));
        if (!in_array($theme, ['classic', 'mars', 'garden', 'night', 'cyber'], true)) {
            return response()->json(['error' => 'Invalid theme'], 400);
        }

        $space->config = 'theme=' . $theme;
        $space->save();

        return response()->json(['success' => true, 'theme' => $theme]);
    }

    public function placeItem(Request $request, $id)
    {
        $space = $this->resolveSpace($id);
        $user = Auth::user();
        if (!$space || !$user) {
            return response()->json(['error' => 'Space not found'], 404);
        }
        if ((int) $space->user_id !== (int) $user->id && !Utils::isAdmin($user)) {
            return response()->json(['error' => 'Only the space owner can decorate here'], 403);
        }

        $itemId = $request->input('item_id');
        $item = avatarItems::where('item_id', $itemId)
            ->where('user_id', $user->id)
            ->first();
        if (!$item) {
            return response()->json(['error' => 'Item not found in your inventory'], 404);
        }

        $x = max(0, min(15, (float) $request->input('x', 5)));
        $y = max(0, min(15, (float) $request->input('y', 5)));
        $angle = (float) $request->input('angle', 0);

        DB::table('avatar_items')->where('item_id', $itemId)->update([
            'space_id' => $space->id,
            'space_x' => $x,
            'space_y' => $y,
            'space_z' => 0,
            'space_angle' => $angle,
            'state' => 'idle',
        ]);

        if ($user->defaultAvatar) {
            $this->grantXp($user->defaultAvatar, 15, 8);
        }

        $model = items::where('model_id', $item->model_id)->first();
        return response()->json([
            'success' => true,
            'item' => [
                'item_id' => $item->item_id,
                'model_id' => $item->model_id,
                'space_x' => $x,
                'space_y' => $y,
                'space_z' => 0,
                'space_angle' => $angle,
                'state' => 'idle',
                'model_desc' => $model->model_desc ?? 'Item',
                'model_cid' => $model->model_cid ?? '',
                'model_tags' => $model->model_tags ?? '',
                'icon_url' => rtrim(CONTENT_CONTENT, '/') . '/assets/' . ltrim((string) ($model->model_icon ?? ''), '/'),
            ],
        ]);
    }

    public function moveItem(Request $request, $id)
    {
        $space = $this->resolveSpace($id);
        $user = Auth::user();
        if (!$space || !$user) {
            return response()->json(['error' => 'Space not found'], 404);
        }
        if ((int) $space->user_id !== (int) $user->id && !Utils::isAdmin($user)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $itemId = $request->input('item_id');
        $x = max(0, min(15, (float) $request->input('x', 5)));
        $y = max(0, min(15, (float) $request->input('y', 5)));
        $angle = (float) $request->input('angle', 0);

        $updated = DB::table('avatar_items')
            ->where('item_id', $itemId)
            ->where('space_id', $space->id)
            ->update([
                'space_x' => $x,
                'space_y' => $y,
                'space_angle' => $angle,
            ]);

        return response()->json(['success' => $updated >= 0, 'x' => $x, 'y' => $y, 'angle' => $angle]);
    }

    public function pickupItem(Request $request, $id)
    {
        $space = $this->resolveSpace($id);
        $user = Auth::user();
        if (!$space || !$user) {
            return response()->json(['error' => 'Space not found'], 404);
        }
        if ((int) $space->user_id !== (int) $user->id && !Utils::isAdmin($user)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $itemId = $request->input('item_id');
        DB::table('avatar_items')
            ->where('item_id', $itemId)
            ->where('space_id', $space->id)
            ->update([
                'space_id' => null,
                'space_x' => null,
                'space_y' => null,
                'space_z' => null,
                'space_angle' => null,
            ]);

        return response()->json(['success' => true, 'item_id' => $itemId]);
    }

    public function interactItem(Request $request, $id)
    {
        $space = $this->resolveSpace($id);
        $user = Auth::user();
        if (!$space || !$user) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $itemId = $request->input('item_id');
        $row = DB::table('avatar_items')->where('item_id', $itemId)->where('space_id', $space->id)->first();
        if (!$row) {
            return response()->json(['error' => 'Item not found in space'], 404);
        }

        $nextState = ($row->state === 'active') ? 'idle' : 'active';
        DB::table('avatar_items')->where('item_id', $itemId)->update(['state' => $nextState]);

        if ($user->defaultAvatar) {
            $this->grantXp($user->defaultAvatar, 10, 8);
        }

        return response()->json(['success' => true, 'item_id' => $itemId, 'state' => $nextState]);
    }

    public function catalog(Request $request)
    {
        $type = $request->query('type', 'items');
        $q = trim((string) $request->query('q', ''));
        $cat = trim((string) $request->query('category', ''));
        $page = max(1, (int) $request->query('page', 1));
        $limit = min(48, max(12, (int) $request->query('limit', 24)));

        if ($type === 'spaces') {
            $query = spaceModels::query();
            if ($q !== '') {
                $query->where(function ($sub) use ($q) {
                    $sub->where('model_details', 'LIKE', "%{$q}%")
                        ->orWhere('model_desc', 'LIKE', "%{$q}%")
                        ->orWhere('model_tags', 'LIKE', "%{$q}%");
                });
            }
            $total = $query->count();
            $rows = $query->orderBy('model_id', 'desc')
                ->offset(($page - 1) * $limit)
                ->limit($limit)
                ->get()
                ->map(function ($m) {
                    $m->thumb_url = rtrim(MEDIA_URI, '/') . '/images/space/model_' . $m->model_id . '.svg';
                    return $m;
                });

            return response()->json([
                'type' => 'spaces',
                'total' => $total,
                'page' => $page,
                'items' => $rows,
            ]);
        }

        $query = items::query();
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('model_desc', 'LIKE', "%{$q}%")
                    ->orWhere('model_details', 'LIKE', "%{$q}%")
                    ->orWhere('model_tags', 'LIKE', "%{$q}%");
            });
        }
        if ($cat !== '') {
            $query->where(function ($sub) use ($cat) {
                $sub->where('model_tags', 'LIKE', "%{$cat}%")
                    ->orWhere('model_cid', 'LIKE', "%{$cat}%");
            });
        }

        $total = $query->count();
        $rows = $query->orderBy('model_id', 'asc')
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get()
            ->map(function ($item) {
                $item->icon_url = rtrim(CONTENT_CONTENT, '/') . '/assets/' . ltrim((string) $item->model_icon, '/');
                return $item;
            });

        $categories = catalogCategories::where('type', 'item')->where('active', 1)->limit(24)->get(['id', 'name']);

        return response()->json([
            'type' => 'items',
            'total' => $total,
            'page' => $page,
            'categories' => $categories,
            'items' => $rows,
        ]);
    }

    public function buyItem(Request $request)
    {
        $user = Users::find(Auth::id());
        if (!$user || !$user->defaultAvatar) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $modelId = (int) $request->input('model_id');
        $currency = $request->input('currency', 'gold');
        $model = items::where('model_id', $modelId)->first();
        if (!$model) {
            return response()->json(['error' => 'Item not found'], 404);
        }

        $priceGold = (int) ($model->model_price_gold ?? 100);
        $priceTokens = (int) ($model->model_price_tokens ?? 0);

        return DB::transaction(function () use ($user, $model, $currency, $priceGold, $priceTokens) {
            if ($currency === 'tokens' && $priceTokens > 0) {
                if ($user->tokenBalance < $priceTokens) {
                    return response()->json(['error' => 'Not enough Tokens'], 400);
                }
                $user->tokenBalance -= $priceTokens;
            } else {
                $cost = max(10, $priceGold);
                if ($user->goldBalance < $cost) {
                    return response()->json(['error' => 'Not enough Gold'], 400);
                }
                $user->goldBalance -= $cost;
            }
            $user->save();

            $itemId = $this->newItemGuid();
            avatarItems::create([
                'item_id' => $itemId,
                'user_id' => $user->id,
                'avatar_id' => $user->defaultAvatar,
                'model_id' => $model->model_id,
                'item_count' => 1,
                'item_config' => '',
            ]);

            DB::table('avatar_items')->where('item_id', $itemId)->update([
                'baseItemId' => $model->baseItemId ?: $itemId,
            ]);

            $this->grantXp($user->defaultAvatar, 25, 8);

            return response()->json([
                'success' => true,
                'item_id' => $itemId,
                'goldBalance' => $user->goldBalance,
                'tokensBalance' => $user->tokenBalance,
            ]);
        });
    }

    public function buySpace(Request $request)
    {
        $user = Users::find(Auth::id());
        if (!$user || !$user->defaultAvatar) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $modelId = (int) $request->input('model_id');
        $name = trim((string) $request->input('name', ''));
        $theme = strtolower((string) $request->input('theme', 'classic'));
        $model = spaceModels::where('model_id', $modelId)->first();
        if (!$model) {
            return response()->json(['error' => 'Space model not found'], 404);
        }

        $cost = max(0, (int) ($model->model_price ?? 0));
        if ($user->goldBalance < $cost) {
            return response()->json(['error' => 'Not enough Gold'], 400);
        }

        return DB::transaction(function () use ($user, $model, $name, $theme, $cost) {
            $user->goldBalance -= $cost;
            $user->save();

            $spaceName = $name !== '' ? $name : ($model->model_details ?: 'My New Space');
            $space = avatarSpaces::create([
                'avatar_id' => $user->defaultAvatar,
                'user_id' => $user->id,
                'modelId' => $model->model_id,
                'name' => $spaceName,
                'desc' => $model->model_desc ?: 'Custom space',
                'accessControl' => 'O',
                'config' => 'theme=' . (in_array($theme, ['classic', 'mars', 'garden', 'night', 'cyber'], true) ? $theme : 'classic'),
                'showInPlacePanel' => 1,
                'maxVisitors' => 20,
                'active' => 1,
                'indexed' => 1,
            ]);

            $this->grantXp($user->defaultAvatar, 100, 8);

            return response()->json([
                'success' => true,
                'space' => $space,
                'goldBalance' => $user->goldBalance,
                'tokensBalance' => $user->tokenBalance,
            ]);
        });
    }

    public function sellInventory(Request $request)
    {
        $user = Users::find(Auth::id());
        if (!$user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $itemsPayload = $request->input('items', []);
        if (!is_array($itemsPayload) || empty($itemsPayload)) {
            return response()->json(['error' => 'No items selected'], 400);
        }

        return DB::transaction(function () use ($user, $itemsPayload) {
            $totalRefund = 0;
            foreach ($itemsPayload as $entry) {
                $qty = max(1, (int) ($entry['quantitySold'] ?? 1));
                $baseItemId = $entry['baseItemId'] ?? null;
                $itemId = $entry['item_id'] ?? null;

                $query = avatarItems::where('user_id', $user->id)->whereNull('space_id');
                if ($baseItemId) {
                    $query->where('baseItemId', $baseItemId);
                } elseif ($itemId) {
                    $query->where('item_id', $itemId);
                } else {
                    continue;
                }

                $owned = $query->limit($qty)->get();
                foreach ($owned as $row) {
                    $model = items::where('model_id', $row->model_id)->first();
                    $totalRefund += (int) floor(((int) ($model->model_price_gold ?? 50)) / 2);
                    DB::table('avatar_wearing')->where('item_id', $row->item_id)->delete();
                    $row->delete();
                }
            }

            $user->goldBalance += $totalRefund;
            $user->save();

            return response()->json([
                'success' => true,
                'refund' => $totalRefund,
                'goldBalance' => $user->goldBalance,
            ]);
        });
    }

    public function spinWheel(Request $request)
    {
        $user = Users::find(Auth::id());
        if (!$user || !$user->defaultAvatar) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $categories = s2wCat::where('active', 1)->get();
        if ($categories->isEmpty()) {
            $categories = s2wCat::all();
        }
        $prizes = [];
        foreach ($categories as $cat) {
            $p = s2wPrize::where('categoryId', $cat->id)->first();
            $prizes[] = [
                'category' => $cat,
                'prize' => $p,
                'weight' => max(1, (int) $cat->weighting),
            ];
        }

        if (empty($prizes)) {
            $goldWon = 1000;
            $user->goldBalance += $goldWon;
            $user->save();
            return response()->json([
                'success' => true,
                'label' => '1,000 Gold',
                'goldWon' => $goldWon,
                'tokensWon' => 0,
                'goldBalance' => $user->goldBalance,
                'tokensBalance' => $user->tokenBalance,
            ]);
        }

        $totalWeight = array_sum(array_column($prizes, 'weight'));
        $roll = random_int(1, max(1, $totalWeight));
        $chosen = $prizes[0];
        $acc = 0;
        foreach ($prizes as $entry) {
            $acc += $entry['weight'];
            if ($roll <= $acc) {
                $chosen = $entry;
                break;
            }
        }

        $label = $chosen['category']->name ?? 'Bonus Gold';
        $goldWon = 0;
        $tokensWon = 0;
        if ($chosen['prize']) {
            $goldWon = (int) ($chosen['prize']->goldAmount ?? 0);
            $tokensWon = (int) ($chosen['prize']->tokensAmount ?? 0);
        }
        if ($goldWon === 0 && $tokensWon === 0) {
            if (str_contains(strtolower($label), 'token')) {
                $tokensWon = 500;
            } else {
                $goldWon = 1000;
            }
        }

        $user->goldBalance += $goldWon;
        $user->tokenBalance += $tokensWon;
        $user->save();

        $this->grantXp($user->defaultAvatar, 50, 8);

        return response()->json([
            'success' => true,
            'label' => $label,
            'goldWon' => $goldWon,
            'tokensWon' => $tokensWon,
            'goldBalance' => $user->goldBalance,
            'tokensBalance' => $user->tokenBalance,
        ]);
    }

    public function petStatus(Request $request)
    {
        $user = Auth::user();
        if (!$user || !$user->defaultAvatar) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $pet = pets::where('ownerId', $user->defaultAvatar)->first();
        return response()->json([
            'hasPet' => (bool) $pet,
            'pet' => $pet,
        ]);
    }

    public function adoptOrCarePet(Request $request)
    {
        $user = Users::find(Auth::id());
        if (!$user || !$user->defaultAvatar) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $action = $request->input('action', 'care');
        $pet = pets::where('ownerId', $user->defaultAvatar)->first();

        if (!$pet) {
            $name = trim((string) $request->input('name', 'Rover-9'));
            $species = $request->input('species', 'dog');
            $stringId = $this->newItemGuid();
            $pet = pets::create([
                'stringId' => $stringId,
                'name' => $name ?: 'Rover-9',
                'motto' => 'Loyal companion',
                'configString' => Utils::compressStr('<pet type="' . ($species === 'cat' ? 'pets/characters/cats/cat01' : 'pets/characters/dogs/dog01') . '"/>'),
                'memoryString' => 'mood=100;hunger=100',
                'active' => 1,
                'ownerId' => $user->defaultAvatar,
                'snapshotUrl' => '/avatars/pet_snap.png',
                'headUrl' => '/avatars/pet_head.png',
                'thumbUrl' => '/avatars/pet_thumb.png',
                'snapshotPostfix' => 'pet',
                'headPostfix' => 'pet',
                'thumbPostfix' => 'pet',
            ]);
            Avatars::where('avatar_id', $user->defaultAvatar)->update(['takePet' => 1]);
            $this->grantXp($user->defaultAvatar, 40, 8);
            return response()->json(['success' => true, 'pet' => $pet, 'message' => "Adopted {$pet->name}!"]);
        }

        if ($action === 'toggle') {
            $pet->active = $pet->active ? 0 : 1;
        } else {
            $pet->memoryString = 'mood=100;hunger=100;lastCare=' . time();
            $this->grantXp($user->defaultAvatar, 25, 8);
        }
        $pet->save();
        Avatars::where('avatar_id', $user->defaultAvatar)->update(['takePet' => $pet->active ? 1 : 0]);

        return response()->json([
            'success' => true,
            'pet' => $pet,
            'message' => $action === 'toggle' ? ($pet->active ? 'Pet is now following you!' : 'Pet resting at home.') : "{$pet->name} is happy and fed (+25 XP)!",
        ]);
    }

    public function waterPlant(Request $request)
    {
        $user = Users::find(Auth::id());
        if (!$user || !$user->defaultAvatar) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $reward = 150;
        $user->goldBalance += $reward;
        $user->save();
        $this->grantXp($user->defaultAvatar, 35, 6);
        $this->grantXp($user->defaultAvatar, 20, 8);

        return response()->json([
            'success' => true,
            'goldWon' => $reward,
            'goldBalance' => $user->goldBalance,
            'message' => "Plants watered & harvested! +{$reward} Gold, +35 Farmer XP.",
        ]);
    }

    public function updateAppearance(Request $request)
    {
        $user = Auth::user();
        if (!$user || !$user->defaultAvatar) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $avatar = Avatars::where('avatar_id', $user->defaultAvatar)->first();
        if (!$avatar) {
            return response()->json(['error' => 'Avatar not found'], 404);
        }

        $skin = (string) $request->input('skinColor', '#f3c6a5');
        $hair = (string) $request->input('hairColor', '#1e293b');
        $top = (string) $request->input('topColor', '#0284c7');
        $bottom = (string) $request->input('bottomColor', '#1e293b');
        $gender = $request->input('gender', $avatar->gender === 'F' ? 'female' : 'male');

        $xml = Utils::decompressStr($avatar->config) ?: '<avatar gender="male"><options pr="Y"/></avatar>';
        $setOption = function (string $doc, string $id, string $val): string {
            if (preg_match('/<option\s+id="' . preg_quote($id, '/') . '"\s+sel="[^"]*"\s*\/>/', $doc)) {
                return preg_replace(
                    '/(<option\s+id="' . preg_quote($id, '/') . '"\s+sel=")[^"]*(")/',
                    '$1' . htmlspecialchars($val, ENT_XML1) . '$2',
                    $doc
                );
            }
            return str_replace('</options>', '<option id="' . $id . '" sel="' . htmlspecialchars($val, ENT_XML1) . '"/></options>', $doc);
        };

        $xml = $setOption($xml, 'TopColorOptions', $top);
        $xml = $setOption($xml, 'BottomColorOptions', $bottom);
        $xml = $setOption($xml, 'HairColorOptions', $hair);
        $xml = $setOption($xml, 'SkinColorOptions', $skin);

        $avatar->gender = ($gender === 'female' || $gender === 'F') ? 'F' : 'M';
        $avatar->config = Utils::compressStr($xml);
        $avatar->save();

        return response()->json([
            'success' => true,
            'configXML' => $xml,
            'gender' => $avatar->gender === 'F' ? 'female' : 'male',
        ]);
    }
}
