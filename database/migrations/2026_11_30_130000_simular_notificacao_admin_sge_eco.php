<?php

use App\Models\Notification;
use App\Models\NotificationType;
use App\User;
use Illuminate\Database\Migrations\Migration;
use Throwable;

/**
 * One-shot: notificação simulada para admin(s) em produção (caixa do painel).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! class_exists(Notification::class) || ! class_exists(User::class)) {
            return;
        }

        $texto = '[SGE-ECO] Simulação: fluxos do app (carrinho almox, inserts e módulos) disponíveis no Ecossistema 3.0.';

        try {
            $admins = User::query()
                ->with('type')
                ->orderBy('cod_usuario')
                ->get()
                ->filter(static fn (User $u): bool => method_exists($u, 'isAdmin') && $u->isAdmin());
        } catch (Throwable) {
            return;
        }

        foreach ($admins as $admin) {
            try {
                $exists = Notification::query()
                    ->where('user_id', $admin->getKey())
                    ->where('text', $texto)
                    ->exists();
                if ($exists) {
                    continue;
                }
                Notification::query()->create([
                    'text' => $texto,
                    'link' => '/apps-api/governanca',
                    'read_at' => null,
                    'user_id' => (int) $admin->getKey(),
                    'type_id' => NotificationType::OTHER,
                ]);
            } catch (Throwable) {
                // ambiente sem tabela / permissão — não derruba migrate
            }
        }
    }

    public function down(): void
    {
        if (! class_exists(Notification::class)) {
            return;
        }
        $texto = '[SGE-ECO] Simulação: fluxos do app (carrinho almox, inserts e módulos) disponíveis no Ecossistema 3.0.';
        try {
            Notification::query()->where('text', $texto)->delete();
        } catch (Throwable) {
        }
    }
};
