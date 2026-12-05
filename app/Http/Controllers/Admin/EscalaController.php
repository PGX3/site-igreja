<?php

namespace App\Http\Controllers\Admin;

use App\Events\MembroAdicionadoEscala;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\Culto;
use App\Models\Escala;
use App\Models\EscalaMembro;
use App\Models\Evento;
use App\Models\Grupo;
use App\Models\Musica;
use App\Models\User;
use App\Services\CallMeBot;
use App\Services\InterpretadorEscala;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;

class EscalaController extends Controller
{
    /** Quantas escalas passadas aparecem para copiar na tela de nova escala. */
    private const ESCALAS_ANTERIORES = 30;

    public function index()
    {
        $user = auth()->user();

        // Líder também vê as escalas de outros grupos (somente leitura).
        $escalas = Escala::with(['grupo', 'createdBy', 'culto', 'evento', 'escalaMembros.user'])
            ->withCount('escalaMembros')
            ->withCount(['escalaMembros as confirmados_count' => fn ($q) => $q->where('status', 'confirmado')])
            ->latest('data')
            ->get()
            ->map(fn ($e) => [
                'id' => $e->id,
                'titulo' => $e->titulo,
                'data' => $e->data?->format('Y-m-d'),
                'hora_inicio' => $e->hora_inicio,
                'hora_fim' => $e->hora_fim,
                'status' => $e->status,
                'grupo' => $e->grupo?->only('id', 'nome'),
                'created_by' => $e->createdBy?->only('id', 'name'),
                'total_membros' => $e->escala_membros_count,
                'confirmados' => $e->confirmados_count,
                'vinculo' => $this->vinculoLabel($e),
                'editavel' => $user->canManageGrupo($e->grupo_id),
                'membros' => $e->escalaMembros->map(fn ($em) => [
                    'nome' => $em->user?->name,
                    'funcao' => $em->funcao,
                    'status' => $em->status,
                ])->values(),
            ]);

        return Inertia::render('Admin/Escalas/Index', compact('escalas'));
    }

    public function create()
    {
        $user = auth()->user();
        $grupos = $user->isPastor()
            ? Grupo::with(['membros' => fn ($q) => $q->select('users.id', 'users.name'), 'funcoes:id,grupo_id,nome'])->get(['id', 'nome', 'tem_musicas'])
            : Grupo::with(['membros' => fn ($q) => $q->select('users.id', 'users.name'), 'funcoes:id,grupo_id,nome'])->whereIn('id', $user->grupoIdsLiderados())->get(['id', 'nome', 'tem_musicas']);

        // Grupo com subgrupos não tem escala própria: só os subgrupos são escalados
        $grupos = $grupos->reject(fn ($g) => Grupo::where('grupo_pai_id', $g->id)->exists())->values();

        return Inertia::render('Admin/Escalas/Form', [
            'grupos' => $grupos,
            'cultos' => $this->cultosOpcoes(),
            'eventos' => $this->eventosOpcoes(),
            'anteriores' => $this->escalasAnteriores($grupos),
        ]);
    }

    /**
     * Últimas escalas já realizadas dos grupos do usuário, para "copiar de uma escala anterior"
     * na tela de nova escala. Só entra quem ainda é do grupo e música que ainda existe.
     */
    private function escalasAnteriores($grupos): array
    {
        $membrosPorGrupo = $grupos->mapWithKeys(fn ($g) => [$g->id => $g->membros->pluck('name', 'id')]);

        return Escala::with(['grupo:id,nome', 'escalaMembros', 'setlist.musica:id,nome,artista,tom'])
            ->whereIn('grupo_id', $grupos->pluck('id'))
            ->whereDate('data', '<=', Carbon::today())
            ->orderByDesc('data')
            ->orderByDesc('id')
            ->limit(self::ESCALAS_ANTERIORES)
            ->get()
            ->map(fn (Escala $e) => [
                'id' => $e->id,
                'titulo' => $e->titulo,
                'descricao' => $e->descricao,
                'data' => $e->data->format('Y-m-d'),
                'data_label' => $e->data->translatedFormat('D d/m'),
                'grupo_id' => $e->grupo_id,
                'grupo' => $e->grupo?->nome,
                'culto_id' => $e->culto_id,
                'hora_inicio' => $e->hora_inicio ? substr($e->hora_inicio, 0, 5) : '',
                'hora_fim' => $e->hora_fim ? substr($e->hora_fim, 0, 5) : '',
                'membros' => $e->escalaMembros
                    ->filter(fn ($em) => isset($membrosPorGrupo[$e->grupo_id][$em->user_id]))
                    ->map(fn ($em) => [
                        'user_id' => $em->user_id,
                        'nome' => $membrosPorGrupo[$e->grupo_id][$em->user_id],
                        'funcao' => $em->funcao,
                    ])->values(),
                'musicas' => $e->setlist
                    ->filter(fn ($s) => $s->musica)
                    ->map(fn ($s) => [
                        'musica_id' => $s->musica->id,
                        'nome' => $s->musica->nome,
                        'artista' => $s->musica->artista,
                        'tom' => $s->tom,
                        'tom_padrao' => $s->musica->tom,
                    ])->values(),
            ])
            ->all();
    }

    /**
     * Lê um pedido em texto livre e devolve os campos da escala preenchidos (não salva nada).
     * Quem confere e cria é a pessoa, no próprio formulário.
     */
    public function interpretar(Request $request, InterpretadorEscala $interprete): JsonResponse
    {
        $dados = $request->validate([
            'texto' => 'required|string|min:5|max:2000',
            'grupo_id' => 'nullable|integer',
        ], [], ['texto' => 'pedido']);

        if (! $interprete->disponivel()) {
            return response()->json(['message' => 'A IA ainda não está configurada neste site.'], 503);
        }

        $user = $request->user();
        $grupos = Grupo::with(['membros:id,name', 'funcoes:id,grupo_id,nome'])
            ->when(! $user->isPastor(), fn ($q) => $q->whereIn('id', $user->grupoIdsLiderados()))
            ->whereDoesntHave('subgrupos')
            ->get(['id', 'nome', 'tem_musicas']);

        $resultado = $interprete->interpretar($dados['texto'], $grupos, isset($dados['grupo_id']) ? (int) $dados['grupo_id'] : null);

        return $resultado === null
            ? response()->json(['message' => 'A IA não respondeu agora. Tente de novo ou preencha à mão.'], 502)
            : response()->json($resultado);
    }

    public function store(Request $request)
    {
        $user = auth()->user();

        $data = $request->validate([
            'titulo' => 'required|string|max:150',
            'descricao' => 'nullable|string',
            'data' => 'required|date',
            'hora_inicio' => 'required',
            'hora_fim' => 'required',
            'grupo_id' => 'required|exists:grupos,id',
            'culto_id' => 'nullable|exists:cultos,id',
            'evento_id' => 'nullable|exists:eventos,id',
            'membros' => 'nullable|array',
            'membros.*.user_id' => 'exists:users,id',
            'membros.*.funcao' => 'nullable|string|max:100',
            // Setlist já na criação (vem da caixa "Descreva a escala"): música existente ou só o nome
            'setlist' => 'nullable|array|max:40',
            'setlist.*.musica_id' => 'nullable|integer|exists:musicas,id',
            'setlist.*.nome' => 'nullable|string|max:200',
            'setlist.*.artista' => 'nullable|string|max:150',
            'setlist.*.tom' => 'nullable|string|max:10',
        ], [], [
            'titulo' => 'título',
            'data' => 'data',
            'hora_inicio' => 'horário de início',
            'hora_fim' => 'horário de fim',
            'grupo_id' => 'grupo',
            'culto_id' => 'culto',
            'evento_id' => 'evento',
        ]);

        if (! empty($data['culto_id']) && ! empty($data['evento_id'])) {
            return back()->withErrors(['culto_id' => 'Selecione apenas um vínculo: culto OU evento.'])->withInput();
        }

        if (! $user->canManageGrupo((int) $data['grupo_id'])) {
            abort(403);
        }

        if (Grupo::where('grupo_pai_id', $data['grupo_id'])->exists()) {
            return back()->withErrors(['grupo_id' => 'Este grupo reúne subgrupos e não tem escala própria. Escolha um dos subgrupos.'])->withInput();
        }

        $escala = Escala::create(array_merge($data, [
            'created_by' => $user->id,
            'status' => 'pendente',
        ]));

        $membrosRequest = $request->membros ?? [];

        foreach ($membrosRequest as $membro) {
            EscalaMembro::create([
                'escala_id' => $escala->id,
                'user_id' => $membro['user_id'],
                'funcao' => $membro['funcao'] ?? null,
            ]);
        }

        $escala->load('grupo');
        if ($escala->grupo->tem_musicas) {
            $this->criarSetlist($escala, $request->setlist ?? []);
        }

        // Enviar notificações (e-mail + push) via evento
        foreach ($membrosRequest as $membro) {
            $notificado = User::find($membro['user_id']);
            if ($notificado) {
                event(new MembroAdicionadoEscala($notificado, $escala, $membro['funcao'] ?? null));
            }
        }

        return redirect()->route('admin.escalas.show', $escala)
            ->with('success', 'Escala criada!');
    }

    public function duplicar(Escala $escala)
    {
        $user = auth()->user();
        if (! $user->canManageGrupo($escala->grupo_id)) {
            abort(403);
        }

        $escala->load(['escalaMembros', 'setlist', 'notas', 'assets']);

        $nova = Escala::create([
            'titulo' => $escala->titulo.' (cópia)',
            'descricao' => $escala->descricao,
            'data' => $escala->data?->copy()->addWeek(),
            'hora_inicio' => $escala->hora_inicio,
            'hora_fim' => $escala->hora_fim,
            'grupo_id' => $escala->grupo_id,
            'culto_id' => $escala->culto_id,
            'evento_id' => $escala->evento_id,
            'status' => 'pendente',
            'created_by' => $user->id,
        ]);

        foreach ($escala->escalaMembros as $m) {
            $nova->escalaMembros()->create([
                'user_id' => $m->user_id,
                'funcao' => $m->funcao,
            ]);
        }

        foreach ($escala->setlist as $s) {
            $nova->setlist()->create([
                'musica_id' => $s->musica_id,
                'tom' => $s->tom,
                'ordem' => $s->ordem,
                'observacao' => $s->observacao,
            ]);
        }

        foreach ($escala->notas as $n) {
            $nova->notas()->create([
                'titulo' => $n->titulo,
                'corpo' => $n->corpo,
                'created_by' => $user->id,
            ]);
        }

        $nova->assets()->attach($escala->assets->pluck('id'));

        return redirect()->route('admin.escalas.edit', $nova)
            ->with('success', 'Escala duplicada! Ajuste a data e confirme.');
    }

    public function enviarWhatsapp(Escala $escala, CallMeBot $bot)
    {
        $user = auth()->user();
        if (! $user->canManageGrupo($escala->grupo_id)) {
            abort(403);
        }

        $escala->load(['grupo', 'escalaMembros.user', 'setlist.musica']);
        $grupo = $escala->grupo;

        if (! $grupo?->whatsapp_apikey) {
            return back()->with('error', 'Configure a API Key do WhatsApp nas configurações do grupo.');
        }

        $ok = $bot->enviar($grupo->whatsapp_phone, $grupo->whatsapp_apikey, $this->mensagemWhatsapp($escala));

        return $ok
            ? back()->with('success', 'Escala enviada no WhatsApp do grupo!')
            : back()->with('error', 'Não foi possível enviar. Verifique a API Key/número do grupo.');
    }

    private function mensagemWhatsapp(Escala $escala): string
    {
        $data = $escala->data?->translatedFormat('d/m/Y (l)') ?? '';
        $inicio = substr((string) $escala->hora_inicio, 0, 5);
        $fim = substr((string) $escala->hora_fim, 0, 5);

        $l = [];
        $l[] = "*{$escala->titulo}*";
        $l[] = "📅 {$data}";
        $l[] = "⏰ {$inicio} - {$fim}";
        if ($escala->grupo) {
            $l[] = "👥 {$escala->grupo->nome}";
        }

        if ($escala->escalaMembros->count()) {
            $l[] = '';
            $l[] = '*Equipe:*';
            foreach ($escala->escalaMembros as $m) {
                $nome = $m->user?->name ?? '—';
                $l[] = $m->funcao ? "• {$nome}: {$m->funcao}" : "• {$nome}";
            }
        }

        $setlist = $escala->setlist->filter(fn ($s) => $s->musica);
        if ($setlist->count()) {
            $l[] = '';
            $l[] = '*Setlist:*';
            $i = 1;
            foreach ($setlist as $s) {
                $tom = $s->tom ?: $s->musica->tom;
                $l[] = "{$i}. {$s->musica->nome}".($tom ? " ({$tom})" : '');
                $i++;
            }
        }

        return implode("\n", $l);
    }

    public function enviarConvites(Escala $escala, CallMeBot $bot)
    {
        $user = auth()->user();
        if (! $user->canManageGrupo($escala->grupo_id)) {
            abort(403);
        }

        $escala->load(['grupo', 'escalaMembros.user']);

        $enviados = 0;
        foreach ($escala->escalaMembros as $em) {
            $u = $em->user;
            if (! $u?->callmebot_apikey) {
                continue;
            }
            $ok = $bot->enviar($u->telefone, $u->callmebot_apikey, $this->conviteMensagem($escala, $em));
            if ($ok) {
                $enviados++;
            }
        }

        return $enviados
            ? back()->with('success', "Convite enviado automaticamente para {$enviados} pessoa(s).")
            : back()->with('error', 'Ninguém tem API Key do CallMeBot configurada. Use o botão do WhatsApp em cada pessoa.');
    }

    private function conviteUrl(EscalaMembro $em): string
    {
        return URL::signedRoute('convite.show', ['escalaMembro' => $em->id]);
    }

    private function conviteMensagem(Escala $escala, EscalaMembro $em): string
    {
        $data = $escala->data?->translatedFormat('d/m/Y (l)') ?? '';
        $inicio = substr((string) $escala->hora_inicio, 0, 5);
        $fim = substr((string) $escala->hora_fim, 0, 5);
        $nome = $em->user?->name ?? '';

        $l = [];
        $l[] = "Olá, {$nome}! Você foi escalado(a):";
        $l[] = "*{$escala->titulo}*";
        $l[] = "📅 {$data}";
        $l[] = "⏰ {$inicio} - {$fim}";
        if ($escala->grupo) {
            $l[] = "👥 {$escala->grupo->nome}";
        }
        if ($em->funcao) {
            $l[] = "🎯 Função: {$em->funcao}";
        }
        $l[] = '';
        $l[] = 'Confirme sua presença:';
        $l[] = $this->conviteUrl($em);

        return implode("\n", $l);
    }

    public function show(Escala $escala)
    {
        // Líder pode visualizar qualquer escala; a edição é controlada por can_manage.
        $user = auth()->user();

        $escala->load([
            'grupo',
            'createdBy',
            'culto',
            'evento',
            'escalaMembros.user',
            'assets.createdBy',
            'notas.createdBy',
            'setlist.musica',
        ]);

        $temMusicas = (bool) $escala->grupo?->tem_musicas;

        return Inertia::render('Admin/Escalas/Show', [
            'can_manage' => $user->canManageGrupo($escala->grupo_id),
            'musicas' => $temMusicas
                ? Musica::orderBy('nome')->orderBy('artista')->get(['id', 'nome', 'artista', 'tom'])
                : [],
            'biblioteca_assets' => Asset::latest()->get()->map(fn ($a) => [
                'id' => $a->id,
                'tipo' => $a->tipo,
                'titulo' => $a->titulo,
                'arquivo_path' => $a->arquivo_path,
                'arquivo_nome' => $a->arquivo_nome,
            ]),
            'escala' => [
                'id' => $escala->id,
                'titulo' => $escala->titulo,
                'descricao' => $escala->descricao,
                'data' => $escala->data?->format('Y-m-d'),
                'hora_inicio' => $escala->hora_inicio,
                'hora_fim' => $escala->hora_fim,
                'status' => $escala->status,
                'grupo' => $escala->grupo ? [
                    'id' => $escala->grupo->id,
                    'nome' => $escala->grupo->nome,
                    'tem_musicas' => (bool) $escala->grupo->tem_musicas,
                    'tem_whatsapp' => (bool) $escala->grupo->whatsapp_apikey,
                ] : null,
                'created_by' => $escala->createdBy?->only('id', 'name'),
                'assets' => $escala->assets->map(fn ($a) => [
                    'id' => $a->id,
                    'tipo' => $a->tipo,
                    'titulo' => $a->titulo,
                    'arquivo_path' => $a->arquivo_path,
                    'arquivo_nome' => $a->arquivo_nome,
                    'created_by' => $a->createdBy?->only('id', 'name'),
                ]),
                'notas' => $escala->notas->map(fn ($n) => [
                    'id' => $n->id,
                    'titulo' => $n->titulo,
                    'corpo' => $n->corpo,
                    'created_by' => $n->createdBy?->only('id', 'name'),
                    'created_at' => $n->created_at->format('d/m/Y'),
                ]),
                'setlist' => $escala->setlist->map(fn ($s) => [
                    'id' => $s->id,
                    'ordem' => $s->ordem,
                    'tom' => $s->tom,
                    'observacao' => $s->observacao,
                    'musica' => $s->musica ? [
                        'id' => $s->musica->id,
                        'nome' => $s->musica->nome,
                        'tom' => $s->musica->tom,
                        'letra' => $s->musica->letra,
                        'link' => $s->musica->link,
                    ] : null,
                ]),
                'culto' => $escala->culto ? [
                    'id' => $escala->culto->id,
                    'nome' => $escala->culto->nome,
                    'dia_semana' => $escala->culto->dia_semana,
                    'horario' => $escala->culto->horario,
                ] : null,
                'evento' => $escala->evento ? [
                    'id' => $escala->evento->id,
                    'nome' => $escala->evento->nome,
                    'data_evento' => $escala->evento->data_evento?->format('Y-m-d'),
                    'horario' => $escala->evento->horario,
                    'local' => $escala->evento->local,
                ] : null,
                'membros' => $escala->escalaMembros->map(fn ($em) => [
                    'id' => $em->id,
                    'user' => $em->user?->only('id', 'name', 'email'),
                    'funcao' => $em->funcao,
                    'status' => $em->status,
                    'observacao' => $em->observacao,
                    'confirmado_em' => $em->confirmado_em?->format('d/m/Y H:i'),
                    'telefone' => $em->user?->telefone,
                    'tem_apikey' => (bool) $em->user?->callmebot_apikey,
                    'convite_url' => $this->conviteUrl($em),
                ]),
            ],
        ]);
    }

    public function edit(Escala $escala)
    {
        $user = auth()->user();
        if (! $user->canManageGrupo($escala->grupo_id)) {
            abort(403);
        }

        $grupos = $user->isPastor()
            ? Grupo::with(['membros' => fn ($q) => $q->select('users.id', 'users.name'), 'funcoes:id,grupo_id,nome'])->get(['id', 'nome'])
            : Grupo::with(['membros' => fn ($q) => $q->select('users.id', 'users.name'), 'funcoes:id,grupo_id,nome'])->whereIn('id', $user->grupoIdsLiderados())->get(['id', 'nome']);

        $escala->load('escalaMembros');

        return Inertia::render('Admin/Escalas/Form', [
            'grupos' => $grupos,
            'cultos' => $this->cultosOpcoes(),
            'eventos' => $this->eventosOpcoes(),
            'escala' => [
                'id' => $escala->id,
                'titulo' => $escala->titulo,
                'descricao' => $escala->descricao,
                'data' => $escala->data?->format('Y-m-d'),
                'hora_inicio' => $escala->hora_inicio ? substr($escala->hora_inicio, 0, 5) : '',
                'hora_fim' => $escala->hora_fim ? substr($escala->hora_fim, 0, 5) : '',
                'status' => $escala->status,
                'grupo_id' => $escala->grupo_id,
                'culto_id' => $escala->culto_id,
                'evento_id' => $escala->evento_id,
                'membros' => $escala->escalaMembros->map(fn ($em) => [
                    'user_id' => $em->user_id,
                    'funcao' => $em->funcao,
                ]),
            ],
        ]);
    }

    public function update(Request $request, Escala $escala)
    {
        $user = auth()->user();
        if (! $user->canManageGrupo($escala->grupo_id)) {
            abort(403);
        }

        $data = $request->validate([
            'titulo' => 'required|string|max:150',
            'descricao' => 'nullable|string',
            'data' => 'required|date',
            'hora_inicio' => 'required',
            'hora_fim' => 'required',
            'grupo_id' => 'required|exists:grupos,id',
            'culto_id' => 'nullable|exists:cultos,id',
            'evento_id' => 'nullable|exists:eventos,id',
            'status' => 'required|in:pendente,confirmada,em_andamento,concluida,cancelada',
            'membros' => 'nullable|array',
            'membros.*.user_id' => 'exists:users,id',
            'membros.*.funcao' => 'nullable|string|max:100',
        ], [], [
            'titulo' => 'título',
            'data' => 'data',
            'hora_inicio' => 'horário de início',
            'hora_fim' => 'horário de fim',
            'grupo_id' => 'grupo',
            'culto_id' => 'culto',
            'evento_id' => 'evento',
            'status' => 'status',
        ]);

        if (! empty($data['culto_id']) && ! empty($data['evento_id'])) {
            return back()->withErrors(['culto_id' => 'Selecione apenas um vínculo: culto OU evento.'])->withInput();
        }

        if (! $user->canManageGrupo((int) $data['grupo_id'])) {
            abort(403);
        }

        $escala->update(array_merge($data, ['updated_by' => $user->id]));

        // IDs existentes antes do sync (para detectar novos)
        $existingIds = $escala->escalaMembros()->pluck('user_id')->map(fn ($id) => (int) $id)->toArray();

        // Sync membros preservando status dos já confirmados
        $newIds = collect($request->membros ?? [])->pluck('user_id')->map(fn ($id) => (int) $id)->toArray();
        $escala->escalaMembros()->whereNotIn('user_id', $newIds)->delete();

        foreach ($request->membros ?? [] as $membro) {
            EscalaMembro::updateOrCreate(
                ['escala_id' => $escala->id, 'user_id' => $membro['user_id']],
                ['funcao' => $membro['funcao'] ?? null]
            );
        }

        // Notificar apenas os membros recem-adicionados via evento
        $addedIds = array_diff($newIds, $existingIds);
        if (count($addedIds)) {
            $escala->load('grupo');
            $membrosMap = collect($request->membros ?? [])->keyBy('user_id');
            foreach ($addedIds as $userId) {
                $notificado = User::find($userId);
                if ($notificado) {
                    event(new MembroAdicionadoEscala($notificado, $escala, $membrosMap[$userId]['funcao'] ?? null));
                }
            }
        }

        return redirect()->route('admin.escalas.show', $escala)
            ->with('success', 'Escala atualizada!');
    }

    public function destroy(Escala $escala)
    {
        $user = auth()->user();
        if (! $user->canManageGrupo($escala->grupo_id)) {
            abort(403);
        }

        $escala->delete();

        return redirect()->route('admin.escalas.index')
            ->with('success', 'Escala excluída!');
    }

    /** Música sem id é procurada pelo nome e artista. Se não existir, é cadastrada só com o nome. */
    private function criarSetlist(Escala $escala, array $itens): void
    {
        $todas = null;
        $ordem = 0;
        $usadas = [];

        foreach ($itens as $item) {
            $musica = ! empty($item['musica_id']) ? Musica::find($item['musica_id']) : null;
            $nome = trim((string) ($item['nome'] ?? ''));

            if (! $musica && $nome !== '') {
                $artista = trim((string) ($item['artista'] ?? '')) ?: null;
                $todas ??= Musica::all();
                $mesmoNome = $todas->filter(fn (Musica $m) => Musica::chave($m->nome) === Musica::chave($nome));

                $musica = $mesmoNome->first(fn (Musica $m) => Musica::chave($m->artista) === Musica::chave($artista))
                    ?? ($artista ? null : $mesmoNome->first());

                if (! $musica) {
                    $musica = Musica::create(['nome' => $nome, 'artista' => $artista, 'letra' => '', 'created_by' => auth()->id()]);
                    $todas->push($musica);
                }
            }

            if (! $musica || isset($usadas[$musica->id])) {
                continue;
            }
            $usadas[$musica->id] = true;

            $escala->setlist()->create([
                'musica_id' => $musica->id,
                'tom' => Musica::normalizarTom($item['tom'] ?? null),
                'ordem' => ++$ordem,
            ]);
        }
    }

    private function cultosOpcoes()
    {
        return Culto::where('ativo', true)
            ->orderBy('nome')
            ->get(['id', 'nome', 'dia_semana', 'horario'])
            ->map(fn ($c) => [
                'id' => $c->id,
                'nome' => $c->nome,
                'label' => $c->nome.' · '.$c->dia_semana.' '.$c->horario,
            ]);
    }

    private function eventosOpcoes()
    {
        return Evento::where('ativo', true)
            ->whereDate('data_evento', '>=', Carbon::today())
            ->orderBy('data_evento')
            ->get(['id', 'nome', 'data_evento', 'horario'])
            ->map(fn ($e) => [
                'id' => $e->id,
                'nome' => $e->nome,
                'label' => $e->nome.' · '.$e->data_evento->format('d/m/Y')
                    .($e->horario ? ' '.$e->horario : ''),
            ]);
    }

    private function vinculoLabel(Escala $e): ?array
    {
        if ($e->culto) {
            return ['tipo' => 'culto', 'nome' => $e->culto->nome];
        }
        if ($e->evento) {
            return ['tipo' => 'evento', 'nome' => $e->evento->nome];
        }

        return null;
    }
}
