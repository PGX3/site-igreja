<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Culto;
use App\Models\Grupo;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class GrupoController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        $query = Grupo::with(['lider', 'membros', 'pai:id,nome,lider_id', 'pai.lider', 'subgrupos.membros:id'])
            ->with(['subgrupos' => fn ($q) => $q->withCount('escalas')])
            ->withCount('escalas')->latest();

        if (! $user->isPastor()) {
            // Vê os grupos de que participa e os que gerencia (inclui subgrupos dos que lidera)
            $query->where(fn ($q) => $q
                ->whereHas('membros', fn ($m) => $m->where('users.id', $user->id))
                ->orWhereIn('id', $user->grupoIdsLiderados()));
        }

        // Cada subgrupo logo abaixo do seu grupo pai
        $grupos = $query->get()
            ->sortBy(fn ($g) => [mb_strtolower($g->pai?->nome ?? $g->nome), $g->grupo_pai_id ? 1 : 0, mb_strtolower($g->nome)])
            ->values()
            ->map(fn ($g) => [
                'id' => $g->id,
                'nome' => $g->nome,
                'grupo_pai' => $g->pai?->nome,
                'descricao' => $g->descricao,
                // Subgrupo sem líder próprio: quem responde é o líder do grupo pai
                'lider' => ($g->lider ?? $g->pai?->lider)?->only('id', 'name'),
                'lider_herdado' => ! $g->lider && (bool) $g->pai?->lider,
                // Grupo pai soma os subgrupos (cada pessoa conta uma vez)
                'total_membros' => $g->membros->concat($g->subgrupos->flatMap->membros)->unique('id')->count(),
                'total_escalas' => $g->escalas_count + $g->subgrupos->sum('escalas_count'),
                'total_subgrupos' => $g->subgrupos->count(),
            ]);

        return Inertia::render('Admin/Grupos/Index', [
            'grupos' => $grupos,
            'can_create' => $user->isPastor(),
        ]);
    }

    public function create()
    {
        return Inertia::render('Admin/Grupos/Form', [
            'usuarios' => $this->usuariosDisponiveis(),
            'cultos' => $this->cultosAtivos(),
            'grupos_pai' => $this->gruposPaiPossiveis(null),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);

        $grupo = Grupo::create([
            'nome' => $data['nome'],
            'descricao' => $data['descricao'] ?? null,
            'tem_musicas' => $data['tem_musicas'] ?? false,
            'escala_eventos' => $data['escala_eventos'] ?? true,
            'whatsapp_apikey' => $data['whatsapp_apikey'] ?? null,
            'whatsapp_phone' => $data['whatsapp_phone'] ?? null,
            'lider_id' => $data['lider_id'] ?? null,
            'grupo_pai_id' => $data['grupo_pai_id'] ?? null,
            'created_by' => auth()->id(),
        ]);

        $this->sincronizarMembros($grupo, $data['membros_ids'] ?? []);
        $this->sincronizarCultos($grupo, $data['cultos_ids'] ?? null);
        $this->aplicarRoleLider($grupo, null);

        return redirect()->route('admin.grupos.index')
            ->with('success', 'Grupo criado com sucesso!');
    }

    public function edit(Grupo $grupo)
    {
        $grupo->load(['lider', 'membros:id', 'funcoes:id,grupo_id,nome', 'funcoes.membros:id', 'cultosSemEscala:id']);
        $cultos = $this->cultosAtivos();
        $semEscala = $grupo->cultosSemEscala->pluck('id');

        return Inertia::render('Admin/Grupos/Form', [
            'grupo' => [
                'id' => $grupo->id,
                'nome' => $grupo->nome,
                'descricao' => $grupo->descricao,
                'tem_musicas' => $grupo->tem_musicas,
                'escala_eventos' => $grupo->escala_eventos,
                'cultos_ids' => $cultos->pluck('id')->diff($semEscala)->values()->all(),
                'whatsapp_apikey' => $grupo->whatsapp_apikey,
                'whatsapp_phone' => $grupo->whatsapp_phone,
                'lider' => $grupo->lider?->only('id', 'name'),
                'grupo_pai_id' => $grupo->grupo_pai_id,
                'membros_ids' => $grupo->membros->pluck('id')->all(),
                'funcoes' => $grupo->funcoes->map(fn ($f) => [
                    'id' => $f->id,
                    'nome' => $f->nome,
                    'membros_ids' => $f->membros->pluck('id')->all(),
                ])->values(),
            ],
            'usuarios' => $this->usuariosDisponiveis(),
            'cultos' => $cultos,
            'grupos_pai' => $this->gruposPaiPossiveis($grupo),
            'tem_subgrupos' => $grupo->subgrupos()->exists(),
        ]);
    }

    public function update(Request $request, Grupo $grupo)
    {
        $data = $this->validateData($request, $grupo);

        $oldLiderId = $grupo->lider_id;
        $grupo->update([
            'nome' => $data['nome'],
            'descricao' => $data['descricao'] ?? null,
            'tem_musicas' => $data['tem_musicas'] ?? false,
            'escala_eventos' => $data['escala_eventos'] ?? true,
            'whatsapp_apikey' => $data['whatsapp_apikey'] ?? null,
            'whatsapp_phone' => $data['whatsapp_phone'] ?? null,
            'lider_id' => $data['lider_id'] ?? null,
            'grupo_pai_id' => $data['grupo_pai_id'] ?? null,
        ]);

        $this->sincronizarMembros($grupo, $data['membros_ids'] ?? []);
        $this->sincronizarCultos($grupo, $data['cultos_ids'] ?? null);
        $this->aplicarRoleLider($grupo, $oldLiderId);

        return redirect()->route('admin.grupos.index')
            ->with('success', 'Grupo atualizado!');
    }

    public function destroy(Grupo $grupo)
    {
        $grupo->delete();

        return redirect()->route('admin.grupos.index')
            ->with('success', 'Grupo excluído!');
    }

    private function validateData(Request $request, ?Grupo $grupo = null): array
    {
        return $request->validate([
            // Um nível só: o pai não pode ser subgrupo, e quem tem subgrupos não vira subgrupo
            'grupo_pai_id' => [
                'nullable', 'integer',
                Rule::in($this->gruposPaiPossiveis($grupo)->pluck('id')->all()),
            ],
            'nome' => 'required|string|max:100',
            'descricao' => 'nullable|string',
            'tem_musicas' => 'boolean',
            'escala_eventos' => 'boolean',
            'cultos_ids' => 'nullable|array',
            'cultos_ids.*' => 'integer|exists:cultos,id',
            'whatsapp_apikey' => 'nullable|string|max:100',
            'whatsapp_phone' => 'nullable|string|max:30',
            'lider_id' => 'nullable|exists:users,id',
            'membros_ids' => 'nullable|array',
            'membros_ids.*' => 'integer|exists:users,id',
        ], [
            'grupo_pai_id.in' => 'Escolha um grupo que não seja subgrupo de outro. Um grupo com subgrupos também não pode virar subgrupo.',
        ]);
    }

    /** Grupos que podem ser pai deste: os que não são subgrupo, fora ele mesmo. Vazio se ele já tem subgrupos. */
    private function gruposPaiPossiveis(?Grupo $grupo)
    {
        if ($grupo?->subgrupos()->exists()) {
            return collect();
        }

        return Grupo::whereNull('grupo_pai_id')
            ->when($grupo, fn ($q) => $q->where('id', '!=', $grupo->id))
            ->orderBy('nome')
            ->get(['id', 'nome'])
            ->map(fn ($g) => ['id' => $g->id, 'nome' => $g->nome]);
    }

    private function sincronizarMembros(Grupo $grupo, array $membrosIds): void
    {
        $ids = collect($membrosIds)->map(fn ($id) => (int) $id);

        if ($grupo->lider_id) {
            $ids = $ids->push($grupo->lider_id);
        }

        $grupo->membros()->sync($ids->unique()->values()->all());

        // Quem saiu do grupo deixa de constar nas funções dele
        DB::table('grupo_funcao_user')
            ->whereIn('grupo_funcao_id', $grupo->funcoes()->pluck('id'))
            ->whereNotIn('user_id', $ids->unique()->values()->all() ?: [0])
            ->delete();
    }

    /**
     * Recebe os cultos marcados (com escala) e guarda os desmarcados como exceção.
     * Só olha os cultos ativos: um culto desativado mantém o que já estava.
     * Sem cultos_ids na requisição (ex.: cliente antigo), não mexe em nada.
     */
    private function sincronizarCultos(Grupo $grupo, ?array $cultosIds): void
    {
        if ($cultosIds === null) {
            return;
        }

        $ativos = Culto::where('ativo', true)->pluck('id');
        $marcados = collect($cultosIds)->map(fn ($id) => (int) $id);
        $inativosSemEscala = $grupo->cultosSemEscala()->where('ativo', false)->pluck('cultos.id');

        $grupo->cultosSemEscala()->sync(
            $ativos->diff($marcados)->merge($inativosSemEscala)->unique()->values()->all()
        );
    }

    private function cultosAtivos()
    {
        $ordem = ['Domingo' => 0, 'Segunda' => 1, 'Terça' => 2, 'Quarta' => 3, 'Quinta' => 4, 'Sexta' => 5, 'Sábado' => 6];

        return Culto::where('ativo', true)->get(['id', 'nome', 'dia_semana', 'horario'])
            ->sortBy(fn ($c) => [$ordem[$c->dia_semana] ?? 7, $c->horario])
            ->values()
            ->map(fn ($c) => ['id' => $c->id, 'nome' => $c->nome, 'dia_semana' => $c->dia_semana, 'horario' => $c->horario]);
    }

    private function aplicarRoleLider(Grupo $grupo, ?int $oldLiderId): void
    {
        $liderRoleId = Role::where('name', 'lider')->value('id');
        $membroRoleId = Role::where('name', 'membro')->value('id');

        if ($oldLiderId && $oldLiderId !== $grupo->lider_id) {
            $oldLider = User::find($oldLiderId);
            if ($oldLider && ! $oldLider->isPastor()) {
                $oldLider->update(['role_id' => $membroRoleId]);
            }
        }

        if ($grupo->lider_id) {
            $novoLider = User::find($grupo->lider_id);
            if ($novoLider && ! $novoLider->isPastor()) {
                $novoLider->update(['role_id' => $liderRoleId]);
            }
        }
    }

    private function usuariosDisponiveis()
    {
        return User::where('is_superadmin', false)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }
}
