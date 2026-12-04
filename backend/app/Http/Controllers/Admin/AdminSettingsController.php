<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class AdminSettingsController extends Controller
{
    public function index(SettingsService $settings): JsonResponse
    {
        $values = $settings->all();

        return response()->json(collect(SettingsService::DEFINITIONS)->map(fn ($def, $key) => [
            'key' => $key, 'label' => $def['label'], 'hint' => $def['hint'], 'min' => $def['min'], 'max' => $def['max'],
            'default' => $def['default'], 'value' => $values[$key],
        ])->values());
    }

    /** Corps : { "settings": { "referral.referrer_bonus": 1500, ... } } : tout ou rien. */
    public function update(Request $request, SettingsService $settings): JsonResponse
    {
        $data = $request->validate(['settings' => ['required', 'array', 'min:1'], 'settings.*' => ['required', 'integer']]);

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($settings, $request, $data) {
                foreach ($data['settings'] as $key => $value) {
                    $settings->set($request->user(), (string) $key, (int) $value);
                }
            });
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->index($settings);
    }
}
