<?php

namespace iEducar\Packages\BuritiAppsApi\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AppsDeviceController
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'device_name' => 'required|string|min:3|max:120',
            'platform' => 'nullable|string|max:32',
            'push_token' => 'required|string|min:3|max:512',
        ]);

        $user = $request->user();
        $perfil = null;
        try {
            $abilities = method_exists($user->currentAccessToken(), 'abilities')
                ? ($user->currentAccessToken()->abilities ?? [])
                : [];
            $perfil = is_array($abilities) && $abilities !== [] ? (string) $abilities[0] : null;
        } catch (Throwable) {
            $perfil = null;
        }

        if (! Schema::hasTable('apps_api_devices')) {
            return response()->json([
                'ok' => true,
                'persisted' => false,
                'aviso' => 'tabela apps_api_devices ausente — rode as migrations do pacote',
                'device' => $data + ['user_id' => $user->id, 'perfil' => $perfil],
            ], 202);
        }

        DB::table('apps_api_devices')->updateOrInsert(
            [
                'user_id' => (int) $user->id,
                'device_name' => $data['device_name'],
            ],
            [
                'platform' => $data['platform'] ?? 'android',
                'push_token' => $data['push_token'],
                'perfil' => $perfil,
                'last_seen_at' => now(),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        return response()->json([
            'ok' => true,
            'persisted' => true,
            'message' => 'Device registrado para push',
        ]);
    }
}
