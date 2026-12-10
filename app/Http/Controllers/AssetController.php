<?php

namespace App\Http\Controllers;

use App\Models\avatarSpaces;
use App\Models\items;
use App\Models\spaceModels;
use Illuminate\Http\Request;

class AssetController extends Controller
{
    /**
     * Serve item or UI assets under /content/assets/{path}, falling back to
     * crisp procedural SVG icons generated from the items catalog metadata.
     */
    public function contentAsset(Request $request, string $path = '')
    {
        $cleanPath = ltrim($path, '/');
        $publicCandidate = public_path($cleanPath);
        if ($cleanPath !== '' && is_file($publicCandidate)) {
            return response()->file($publicCandidate);
        }

        $storageCandidate = storage_path('app/content/' . $cleanPath);
        if ($cleanPath !== '' && is_file($storageCandidate)) {
            return response()->file($storageCandidate);
        }

        $item = items::where('model_icon', $cleanPath)
            ->orWhere('model_icon', 'LIKE', '%' . basename($cleanPath))
            ->first();

        $label = $item ? $item->model_desc : pathinfo($cleanPath, PATHINFO_FILENAME);
        $cid = $item ? strtolower((string) $item->model_cid) : '';
        $tags = $item ? strtolower((string) $item->model_tags) : '';

        [$bg, $fg, $glyph] = $this->classifyItemVisual($cid, $tags, $label);
        $short = mb_substr(preg_replace('/[^A-Za-z0-9 ]/', '', (string) $label), 0, 12);

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96" width="96" height="96">'
            . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
            . '<stop offset="0%" stop-color="' . $bg . '"/>'
            . '<stop offset="100%" stop-color="' . $fg . '"/>'
            . '</linearGradient></defs>'
            . '<rect x="4" y="4" width="88" height="88" rx="18" fill="url(#g)" stroke="#ffffff33" stroke-width="2"/>'
            . $glyph
            . '<text x="48" y="84" text-anchor="middle" font-family="system-ui,sans-serif" font-size="9" font-weight="700" fill="#fff">'
            . htmlspecialchars($short ?: 'Item', ENT_QUOTES, 'UTF-8')
            . '</text></svg>';

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * Serve avatar portrait thumbnails/snapshots under /avatars/{file}.
     */
    public function avatarAsset(Request $request, string $file = '')
    {
        $clean = basename($file);
        $storageCandidate = storage_path('app/avatars/' . $clean);
        if ($clean !== '' && is_file($storageCandidate)) {
            return response()->file($storageCandidate);
        }

        $isFemale = str_contains($clean, 'epM1RMX9DC') || str_contains(strtolower($clean), 'female');
        $accent = $isFemale ? '#ec4899' : '#38bdf8';
        $hair = $isFemale ? '#92400e' : '#1e293b';
        $shirt = $isFemale ? '#db2777' : '#0284c7';

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 180 220" width="180" height="220">'
            . '<defs><linearGradient id="bg" x1="0" y1="0" x2="0" y2="1">'
            . '<stop offset="0%" stop-color="#1e3a5f"/><stop offset="100%" stop-color="#0f172a"/></linearGradient></defs>'
            . '<rect width="180" height="220" rx="14" fill="url(#bg)"/>'
            . '<circle cx="90" cy="70" r="46" fill="' . $accent . '" opacity="0.18"/>'
            . '<path d="M46 198 C46 148 134 148 134 198 Z" fill="' . $shirt . '"/>'
            . '<circle cx="90" cy="82" r="32" fill="#f3c6a5"/>'
            . '<path d="M58 76 C58 46 122 46 122 76 C112 60 68 60 58 76 Z" fill="' . $hair . '"/>'
            . '<circle cx="78" cy="82" r="4" fill="#1e293b"/><circle cx="102" cy="82" r="4" fill="#1e293b"/>'
            . '<path d="M79 96 Q90 105 101 96" stroke="#7c2d12" stroke-width="3" fill="none" stroke-linecap="round"/>'
            . '</svg>';

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Serve space thumbnail previews under /media/images/space/{file}.
     */
    public function spaceAsset(Request $request, string $file = '')
    {
        $clean = basename($file);
        $spaceId = 0;
        if (preg_match('/space_(\d+)/', $clean, $m)) {
            $spaceId = (int) $m[1];
        }

        $space = $spaceId ? avatarSpaces::find($spaceId) : null;
        $model = $space ? spaceModels::where('model_id', $space->modelId)->first() : null;
        $title = $space ? $space->name : ($model ? $model->model_details : 'Virtual Space');
        $isMars = str_contains(strtolower($title), 'mars') || str_contains(strtolower($title), 'crater') || str_contains(strtolower($title), 'outpost');

        $skyTop = $isMars ? '#451a14' : '#0f4c75';
        $skyBot = $isMars ? '#9a3412' : '#1b262c';
        $floorA = $isMars ? '#c2410c' : '#3282b8';
        $floorB = $isMars ? '#7c2d12' : '#0f4c75';
        $shortTitle = mb_substr((string) $title, 0, 20);

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 192" width="256" height="192">'
            . '<defs><linearGradient id="sky" x1="0" y1="0" x2="0" y2="1">'
            . '<stop offset="0%" stop-color="' . $skyTop . '"/><stop offset="100%" stop-color="' . $skyBot . '"/></linearGradient></defs>'
            . '<rect width="256" height="192" fill="url(#sky)"/>'
            . '<circle cx="206" cy="40" r="18" fill="' . ($isMars ? '#fdba74' : '#fde047') . '" opacity="0.85"/>'
            . '<polygon points="128,88 228,136 128,180 28,136" fill="' . $floorA . '" stroke="#ffffff55" stroke-width="2"/>'
            . '<polygon points="128,88 228,136 228,144 128,188 28,144 28,136" fill="' . $floorB . '" opacity="0.45"/>'
            . '<rect x="108" y="96" width="40" height="26" rx="4" fill="#ffffffcc"/>'
            . '<rect x="12" y="14" width="232" height="26" rx="6" fill="#00000077"/>'
            . '<text x="22" y="31" font-family="system-ui,sans-serif" font-size="12" font-weight="700" fill="#fff">'
            . htmlspecialchars($shortTitle, ENT_QUOTES, 'UTF-8')
            . '</text></svg>';

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    private function classifyItemVisual(string $cid, string $tags, string $label): array
    {
        $text = $cid . ' ' . $tags . ' ' . strtolower($label);
        if (str_contains($text, 'chair') || str_contains($text, 'stool') || str_contains($text, 'sofa') || str_contains($text, 'bed')) {
            return ['#b45309', '#78350f', '<rect x="28" y="24" width="40" height="24" rx="5" fill="#fde68a"/><rect x="30" y="48" width="8" height="18" fill="#fef3c7"/><rect x="58" y="48" width="8" height="18" fill="#fef3c7"/>'];
        }
        if (str_contains($text, 'plant') || str_contains($text, 'tree') || str_contains($text, 'flower')) {
            return ['#15803d', '#14532d', '<circle cx="48" cy="34" r="16" fill="#86efac"/><rect x="38" y="48" width="20" height="18" rx="3" fill="#b45309"/>'];
        }
        if (str_contains($text, 'lamp') || str_contains($text, 'light') || str_contains($text, 'neon')) {
            return ['#ca8a04', '#713f12', '<polygon points="34,44 62,44 54,22 42,22" fill="#fef08a"/><rect x="45" y="44" width="6" height="22" fill="#e5e7eb"/>'];
        }
        if (str_contains($text, 'speech') || str_contains($text, 'bubble')) {
            return ['#0284c7', '#1e3a8a', '<rect x="24" y="24" width="48" height="30" rx="12" fill="#fff"/><polygon points="34,54 44,54 32,64" fill="#fff"/>'];
        }
        if (str_contains($text, 'mars') || str_contains($text, 'rover') || str_contains($text, 'space') || str_contains($text, 'dome')) {
            return ['#c2410c', '#7c2d12', '<circle cx="48" cy="40" r="18" fill="#fdba74"/><rect x="28" y="54" width="40" height="8" rx="4" fill="#fed7aa"/>'];
        }
        if (str_contains($text, 'wear') || str_contains($text, 'shirt') || str_contains($text, 'pant') || str_contains($text, 'shoe') || str_contains($text, 'hat') || str_contains($text, 'hair')) {
            return ['#7e22ce', '#4c1d95', '<path d="M30 28 L40 22 L56 22 L66 28 L60 40 L56 38 L56 62 L40 62 L40 38 L36 40 Z" fill="#e9d5ff"/>'];
        }
        return ['#0e7490', '#164e63', '<polygon points="48,20 70,32 48,44 26,32" fill="#a5f3fc"/><polygon points="26,32 48,44 48,66 26,54" fill="#67e8f9"/><polygon points="70,32 48,44 48,66 70,54" fill="#22d3ee"/>'];
    }
}
