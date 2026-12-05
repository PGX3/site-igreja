<?php

namespace App\Services;

use App\Models\Culto;
use App\Models\CultoExcecao;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Datas em que um culto fixo acontece de verdade: a recorrência semanal com as
 * exceções aplicadas (dia sem culto, culto remarcado para outro dia ou horário).
 */
class CultoOcorrencias
{
    /** Uma remarcação pode trazer para dentro do período um culto de fora dele. */
    private const FOLGA_DIAS = 31;

    private const SEMANAS_A_FRENTE = 26;

    /**
     * Ocorrências do culto que caem entre as duas datas, já com a data e o horário
     * efetivos. As canceladas vêm marcadas, na data original.
     *
     * @param  Collection<int, CultoExcecao>|null  $excecoes  exceções já carregadas (de qualquer culto)
     * @return Collection<int, array{data: Carbon, original: Carbon, horario: ?string, cancelado: bool, remarcado: bool, aviso: ?string}>
     */
    public static function entre(Culto $culto, Carbon $inicio, Carbon $fim, ?Collection $excecoes = null): Collection
    {
        $dia = AgendaSemana::diaDoCulto($culto);
        if ($dia === null) {
            return collect();
        }

        $inicio = $inicio->copy()->startOfDay();
        $fim = $fim->copy()->startOfDay();
        $de = $inicio->copy()->subDays(self::FOLGA_DIAS);
        $ate = $fim->copy()->addDays(self::FOLGA_DIAS);

        $porData = ($excecoes ?? self::excecoes($de, $ate))
            ->where('culto_id', $culto->id)
            ->keyBy(fn (CultoExcecao $e) => $e->data->toDateString());

        $ocorrencias = collect();
        $original = $de->copy()->addDays(($dia - $de->dayOfWeek + 7) % 7);

        for (; $original->lte($ate); $original->addWeek()) {
            $ocorrencia = self::ocorrencia($culto, $original->copy(), $porData->get($original->toDateString()));

            if ($ocorrencia['data']->between($inicio, $fim)) {
                $ocorrencias->push($ocorrencia);
            }
        }

        return $ocorrencias->sortBy(fn ($o) => $o['data']->timestamp)->values();
    }

    /** Próxima vez que o culto acontece, a partir da data (inclusive). Pula os dias sem culto. */
    public static function proxima(Culto $culto, ?Carbon $aPartir = null): ?array
    {
        $aPartir = ($aPartir ?? Carbon::today())->copy()->startOfDay();

        return self::entre($culto, $aPartir, $aPartir->copy()->addWeeks(self::SEMANAS_A_FRENTE))
            ->first(fn ($o) => ! $o['cancelado']);
    }

    /**
     * Aviso sobre a próxima ocorrência prevista, quando ela tem exceção ("Não haverá
     * culto em 25/12"). Sem exceção, devolve null.
     */
    public static function avisoDaProxima(Culto $culto, ?Carbon $aPartir = null): ?string
    {
        $aPartir = ($aPartir ?? Carbon::today())->copy()->startOfDay();

        return self::entre($culto, $aPartir, $aPartir->copy()->addDays(6))
            ->first(fn ($o) => $o['aviso'] !== null)['aviso'] ?? null;
    }

    /** Exceções de todos os cultos que podem afetar o período. */
    public static function excecoes(Carbon $inicio, Carbon $fim): Collection
    {
        $de = $inicio->copy()->subDays(self::FOLGA_DIAS)->toDateString();
        $ate = $fim->copy()->addDays(self::FOLGA_DIAS)->toDateString();

        return CultoExcecao::whereDate('data', '>=', $de)->whereDate('data', '<=', $ate)->get();
    }

    private static function ocorrencia(Culto $culto, Carbon $original, ?CultoExcecao $excecao): array
    {
        $horario = $culto->hora_inicio ?: $culto->horario;
        $data = $original->copy();
        $cancelado = (bool) $excecao?->cancelado;
        $aviso = null;

        if ($excecao && $cancelado) {
            $aviso = 'Não haverá culto em '.$original->format('d/m').'.';
        } elseif ($excecao) {
            $data = $excecao->nova_data?->copy()->startOfDay() ?? $data;
            $horario = $excecao->novo_horario ?: $horario;

            if (! $data->isSameDay($original)) {
                $aviso = 'O culto de '.$original->format('d/m').' será em '.$data->translatedFormat('l, d/m')
                    .($excecao->novo_horario ? ', às '.AgendaSemana::formatarHora($horario) : '').'.';
            } elseif ($excecao->novo_horario) {
                $aviso = 'Em '.$original->format('d/m').' o culto será às '.AgendaSemana::formatarHora($horario).'.';
            }
        }

        return [
            'data' => $data,
            'original' => $original,
            'horario' => $horario,
            'cancelado' => $cancelado,
            'remarcado' => ! $cancelado && ! $data->isSameDay($original),
            'aviso' => $excecao?->observacao ?: $aviso,
        ];
    }
}
