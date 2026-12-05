<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Culto;
use App\Models\CultoExcecao;
use App\Services\AgendaSemana;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CultoController extends Controller
{
    private const SEMANAS_PARA_EXCECAO = 16;

    public function index()
    {
        return Inertia::render('Admin/Cultos/Index', [
            'cultos' => Culto::all(),
        ]);
    }

    public function create()
    {
        return Inertia::render('Admin/Cultos/Form', ['culto' => null]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nome' => 'required|string|max:100',
            'dia_semana' => 'required|string',
            'horario' => 'required|string|max:20',
            'hora_inicio' => 'required|date_format:H:i',
            'hora_fim' => 'required|date_format:H:i|after:hora_inicio',
            'descricao' => 'nullable|string',
            'ativo' => 'boolean',
        ]);

        Culto::create($data);

        return redirect()->route('admin.cultos.index')->with('success', 'Culto criado!');
    }

    public function edit(Culto $culto)
    {
        return Inertia::render('Admin/Cultos/Form', [
            'culto' => $culto,
            'excecoes' => $culto->excecoes()
                ->whereDate('data', '>=', Carbon::today()->subWeek()->toDateString())
                ->orderBy('data')
                ->get()
                ->map(fn (CultoExcecao $e) => [
                    'id' => $e->id,
                    'data' => $e->data->format('Y-m-d'),
                    'nova_data' => $e->nova_data?->format('Y-m-d'),
                    'novo_horario' => $e->novo_horario,
                    'cancelado' => $e->cancelado,
                    'observacao' => $e->observacao,
                ]),
            'proximas_datas' => $this->proximasDatas($culto),
        ]);
    }

    /** Marca um dia em que o culto não acontece, ou muda de dia e horário. */
    public function salvarExcecao(Request $request, Culto $culto)
    {
        $dados = $request->validate([
            'data' => 'required|date_format:Y-m-d',
            'cancelado' => 'required|boolean',
            'nova_data' => 'nullable|date_format:Y-m-d',
            'novo_horario' => 'nullable|date_format:H:i',
            'observacao' => 'nullable|string|max:255',
        ], [], ['data' => 'dia', 'nova_data' => 'nova data', 'novo_horario' => 'novo horário', 'observacao' => 'observação']);

        $data = Carbon::createFromFormat('Y-m-d', $dados['data'])->startOfDay();
        if ($data->dayOfWeek !== AgendaSemana::diaDoCulto($culto)) {
            return back()->withErrors(['data' => 'Esse dia não é um dia deste culto.']);
        }

        $cancelado = (bool) $dados['cancelado'];
        $novaData = $cancelado ? null : ($dados['nova_data'] ?? null);
        $novoHorario = $cancelado ? null : ($dados['novo_horario'] ?? null);

        if ($novaData === $dados['data']) {
            $novaData = null;
        }
        if (! $cancelado && ! $novaData && ! $novoHorario) {
            return back()->withErrors(['nova_data' => 'Informe a nova data ou o novo horário.']);
        }

        $excecao = $culto->excecoes()->whereDate('data', $dados['data'])->first()
            ?? new CultoExcecao(['culto_id' => $culto->id, 'data' => $dados['data']]);

        $excecao->fill([
            'cancelado' => $cancelado,
            'nova_data' => $novaData,
            'novo_horario' => $novoHorario,
            'observacao' => $dados['observacao'] ?? null,
        ])->save();

        return back()->with('success', 'Exceção salva!');
    }

    public function removerExcecao(Culto $culto, CultoExcecao $excecao)
    {
        abort_unless($excecao->culto_id === $culto->id, 404);
        $excecao->delete();

        return back()->with('success', 'Exceção removida!');
    }

    /** Próximos dias do culto pela recorrência, para escolher qual deles é a exceção. */
    private function proximasDatas(Culto $culto): array
    {
        $dia = AgendaSemana::diaDoCulto($culto);
        if ($dia === null) {
            return [];
        }

        $hoje = Carbon::today();
        $primeira = $hoje->copy()->addDays(($dia - $hoje->dayOfWeek + 7) % 7);

        return collect(range(0, self::SEMANAS_PARA_EXCECAO - 1))
            ->map(fn ($semana) => $primeira->copy()->addWeeks($semana)->format('Y-m-d'))
            ->all();
    }

    public function update(Request $request, Culto $culto)
    {
        $data = $request->validate([
            'nome' => 'required|string|max:100',
            'dia_semana' => 'required|string',
            'horario' => 'required|string|max:20',
            'hora_inicio' => 'required|date_format:H:i',
            'hora_fim' => 'required|date_format:H:i|after:hora_inicio',
            'descricao' => 'nullable|string',
            'ativo' => 'boolean',
        ]);

        $culto->update($data);

        return redirect()->route('admin.cultos.index')->with('success', 'Culto atualizado!');
    }

    public function destroy(Culto $culto)
    {
        $culto->delete();

        return redirect()->route('admin.cultos.index')->with('success', 'Culto removido!');
    }
}
