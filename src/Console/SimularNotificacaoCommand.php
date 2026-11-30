<?php

namespace iEducar\Packages\BuritiAppsApi\Console;

use App\Models\Notification;
use App\Models\NotificationType;
use App\User;
use Illuminate\Console\Command;
use Throwable;

class SimularNotificacaoCommand extends Command
{
    protected $signature = 'apps-api:simular-notificacao
                            {--texto= : Texto da notificação}
                            {--todos-admins : Envia para todos os admins (padrão: só o primeiro)}';

    protected $description = 'Simula notificação na caixa do usuário admin (painel web / rodapé)';

    public function handle(): int
    {
        if (! class_exists(Notification::class) || ! class_exists(User::class)) {
            $this->error('Modelos Notification/User indisponíveis');

            return self::FAILURE;
        }

        $texto = trim((string) ($this->option('texto') ?: ''));
        if ($texto === '') {
            $texto = '[SGE-ECO] Simulação: fluxos do app (carrinho almox, inserts e módulos) disponíveis no Ecossistema 3.0.';
        }

        $admins = User::query()
            ->with('type')
            ->orderBy('cod_usuario')
            ->get()
            ->filter(static fn (User $u): bool => method_exists($u, 'isAdmin') && $u->isAdmin())
            ->values();

        if ($admins->isEmpty()) {
            $this->warn('Nenhum usuário admin encontrado');

            return self::SUCCESS;
        }

        $alvos = $this->option('todos-admins') ? $admins : $admins->take(1);
        $criadas = 0;

        foreach ($alvos as $admin) {
            try {
                $jaExiste = Notification::query()
                    ->where('user_id', $admin->getKey())
                    ->where('text', $texto)
                    ->whereNull('read_at')
                    ->exists();
                if ($jaExiste) {
                    $this->line('Já existe não lida para #'.$admin->getKey().' ('.$admin->login.')');
                    continue;
                }

                Notification::query()->create([
                    'text' => $texto,
                    'link' => '/apps-api/governanca',
                    'read_at' => null,
                    'user_id' => (int) $admin->getKey(),
                    'type_id' => NotificationType::OTHER,
                ]);
                $criadas++;
                $this->info('Notificação criada para admin #'.$admin->getKey().' ('.$admin->login.')');
            } catch (Throwable $e) {
                $this->error('Falha admin #'.$admin->getKey().': '.$e->getMessage());
            }
        }

        $this->line("Total criadas: {$criadas}");

        return self::SUCCESS;
    }
}
