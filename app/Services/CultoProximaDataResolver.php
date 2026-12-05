<?php

namespace App\Services;

use App\Models\Culto;
use Carbon\Carbon;

class CultoProximaDataResolver
{
    private const DIAS_PT = [
        'Domingo' => 0, 'Segunda' => 1, 'Terça' => 2,
        'Quarta' => 3, 'Quinta' => 4, 'Sexta' => 5, 'Sábado' => 6,
    ];

    /** Próxima data em que o culto acontece, depois de hoje, pulando os dias sem culto. */
    public function resolve(Culto $culto, ?Carbon $hoje = null): Carbon
    {
        $hoje = $hoje ?? Carbon::today();

        $proxima = CultoOcorrencias::proxima($culto, $hoje->copy()->addDay());
        if ($proxima) {
            return $proxima['data']->copy();
        }

        // Culto sem dia reconhecível (ou cancelado por meses): mantém a conta simples.
        $diaAlvo = self::DIAS_PT[$culto->dia_semana] ?? 0;
        $diff = ($diaAlvo - (int) $hoje->format('w') + 7) % 7;

        return $hoje->copy()->addDays($diff ?: 7);
    }
}
