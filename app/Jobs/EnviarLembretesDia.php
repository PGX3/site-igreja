<?php

namespace App\Jobs;

use App\Models\Culto;
use App\Models\Evento;
use App\Models\User;
use App\Notifications\LembreteCulto;
use App\Notifications\LembreteEvento;
use App\Services\CultoOcorrencias;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

class EnviarLembretesDia implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        $hoje = Carbon::today();
        $amanha = $hoje->copy()->addDay();

        // Culto de hoje: sem os dias cancelados e com os remarcados para hoje
        $excecoes = CultoOcorrencias::excecoes($hoje, $hoje);
        $cultos = Culto::where('ativo', true)->get()
            ->filter(fn (Culto $c) => CultoOcorrencias::entre($c, $hoje, $hoje, $excecoes)->contains('cancelado', false))
            ->values();

        if ($cultos->isNotEmpty()) {
            $membrosComDevice = User::whereHas('deviceTokens')->get();
            foreach ($cultos as $culto) {
                Notification::send($membrosComDevice, new LembreteCulto($culto));
            }
        }

        $eventos = Evento::where('ativo', true)
            ->whereDate('data_evento', $amanha)
            ->get();

        if ($eventos->isNotEmpty()) {
            $membrosComDevice = User::whereHas('deviceTokens')->get();
            foreach ($eventos as $evento) {
                Notification::send($membrosComDevice, new LembreteEvento($evento));
            }
        }
    }
}
