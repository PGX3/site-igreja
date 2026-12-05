<?php

namespace App\Services;

use App\Models\Culto;
use App\Models\Evento;
use App\Models\Musica;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Transforma um pedido em texto livre ("domingo à noite: João na bateria, Ana no vocal,
 * Oceanos em Ré e Hosana") nos campos de uma escala nova. A IA só escolhe entre o que
 * já existe (grupos, pessoas, cultos, músicas). Tudo que ela devolve é conferido aqui.
 */
class InterpretadorEscala
{
    private const DIAS_DO_CALENDARIO = 42;

    public function __construct(private DeepSeek $ia) {}

    public function disponivel(): bool
    {
        return $this->ia->configurado();
    }

    /**
     * @param  Collection  $grupos  grupos que o usuário gerencia, com membros e funções
     * @param  int|null  $grupoSelecionado  grupo já escolhido no formulário, se houver
     * @return array|null null quando a IA não respondeu
     */
    public function interpretar(string $texto, Collection $grupos, ?int $grupoSelecionado = null): ?array
    {
        $hoje = Carbon::today();
        $cultos = Culto::where('ativo', true)->orderBy('nome')->get();
        $eventos = Evento::where('ativo', true)->whereDate('data_evento', '>=', $hoje)->orderBy('data_evento')->get();
        $musicas = $grupos->contains(fn ($g) => $g->tem_musicas)
            ? Musica::withCount('setlistItens')->orderBy('nome')->get()
            : collect();

        $resposta = $this->ia->json($this->instrucoes(), json_encode([
            'hoje' => $hoje->toDateString(),
            'calendario' => $this->calendario($hoje),
            'grupo_selecionado' => $grupoSelecionado,
            'grupos' => $grupos->map(fn ($g) => [
                'id' => $g->id,
                'nome' => $g->nome,
                'funcoes' => $g->funcoes->pluck('nome')->all(),
                'membros' => $g->membros->map(fn ($m) => ['id' => $m->id, 'nome' => $m->name])->all(),
            ])->values(),
            'cultos' => $cultos->map(fn ($c) => ['id' => $c->id, 'nome' => $c->nome, 'dia' => $c->dia_semana, 'horario' => $c->horario])->values(),
            'eventos' => $eventos->map(fn ($e) => ['id' => $e->id, 'nome' => $e->nome, 'data' => $e->data_evento->toDateString()])->values(),
            'musicas' => $musicas->map(fn ($m) => array_filter([
                'id' => $m->id, 'nome' => $m->nome, 'artista' => $m->artista, 'vezes_tocada' => $m->setlist_itens_count,
            ]))->values(),
            'pedido' => mb_substr($texto, 0, 2000),
        ], JSON_UNESCAPED_UNICODE));

        return $resposta === null ? null : $this->conferir($resposta, $grupos, $grupoSelecionado, $cultos, $eventos, $musicas);
    }

    private function instrucoes(): string
    {
        return <<<'TXT'
        Você monta escalas de voluntários de uma igreja a partir do pedido do líder, em texto livre.
        Use SOMENTE os ids das listas recebidas. Nunca invente id.

        Regras:
        - grupo_id: o grupo do pedido. Se o pedido não disser, use grupo_selecionado. Se ainda não der para saber, null.
        - data: escolha no "calendario" (cada item é "AAAA-MM-DD dia-da-semana"). "Domingo" sem mais detalhe é o próximo domingo a partir de hoje. Sem data no pedido, null.
        - culto_id ou evento_id: no máximo um, quando o pedido citar um culto ou evento da lista, ou quando a data e o horário baterem claramente com um culto. Senão null.
        - hora_inicio e hora_fim: "HH:MM", só se o pedido disser. Senão null.
        - titulo: só se o pedido der um título. Senão null.
        - descricao: observações do pedido que não cabem nos outros campos. Senão null.
        - membros: pessoas citadas, cada uma com o id de um membro DO GRUPO escolhido. Considere apelidos e primeiros nomes. Em "funcao", use o nome exato de uma função do grupo quando corresponder (ex.: "na batera" => "Bateria"). Sem função dita, null.
        - musicas: na ordem do pedido. Se a música existir na lista, mande "musica_id". Com mais de uma música de mesmo nome e sem artista no pedido, prefira a de maior "vezes_tocada". Se não existir na lista, mande "musica_id": null com "nome" e, se dito, "artista".
          "tom": só se o pedido disser, em cifra (C, D#, Am, F#m). Senão null.
        - nao_entendido: frases curtas, em português, sobre o que você não conseguiu encaixar (pessoa que não é do grupo, data ambígua). Lista vazia se entendeu tudo.

        Responda somente em JSON, neste formato:
        {"grupo_id": 1, "data": "2026-01-04", "culto_id": 2, "evento_id": null, "hora_inicio": null, "hora_fim": null,
         "titulo": null, "descricao": null,
         "membros": [{"user_id": 10, "funcao": "Bateria"}],
         "musicas": [{"musica_id": 5, "nome": "Oceanos", "artista": null, "tom": "D"}],
         "nao_entendido": []}
        TXT;
    }

    /** A IA erra conta de data: ela recebe os próximos dias já com o dia da semana. */
    private function calendario(Carbon $hoje): array
    {
        return collect(range(0, self::DIAS_DO_CALENDARIO - 1))
            ->map(fn ($i) => $hoje->copy()->addDays($i))
            ->map(fn (Carbon $d) => $d->toDateString().' '.$d->translatedFormat('l'))
            ->all();
    }

    private function conferir(array $r, Collection $grupos, ?int $grupoSelecionado, Collection $cultos, Collection $eventos, Collection $musicas): array
    {
        $grupo = $grupos->firstWhere('id', (int) ($r['grupo_id'] ?? 0))
            ?? $grupos->firstWhere('id', $grupoSelecionado)
            ?? ($grupos->count() === 1 ? $grupos->first() : null);

        $culto = $cultos->firstWhere('id', (int) ($r['culto_id'] ?? 0));
        $evento = $culto ? null : $eventos->firstWhere('id', (int) ($r['evento_id'] ?? 0));

        $data = $this->data($r['data'] ?? null) ?? $evento?->data_evento?->toDateString();

        $inicio = $this->hora($r['hora_inicio'] ?? null) ?? $this->hora($culto?->hora_inicio) ?? $this->hora($culto?->horario);
        $fim = $this->hora($r['hora_fim'] ?? null) ?? $this->hora($culto?->hora_fim);

        $titulo = trim((string) ($r['titulo'] ?? ''))
            ?: collect([$culto?->nome ?? $evento?->nome, $grupo?->nome])->filter()->implode(' - ');

        return [
            'grupo_id' => $grupo?->id,
            'data' => $data,
            'culto_id' => $culto?->id,
            'evento_id' => $evento?->id,
            'hora_inicio' => $inicio,
            'hora_fim' => $fim,
            'titulo' => mb_substr($titulo, 0, 150),
            'descricao' => trim((string) ($r['descricao'] ?? '')) ?: null,
            'membros' => $grupo ? $this->membros($r['membros'] ?? [], $grupo) : [],
            'musicas' => $grupo?->tem_musicas ? $this->musicas($r['musicas'] ?? [], $musicas) : [],
            'avisos' => collect($r['nao_entendido'] ?? [])
                ->filter(fn ($a) => is_string($a) && trim($a) !== '')
                ->map(fn ($a) => mb_substr(trim($a), 0, 200))
                ->take(6)->values()->all(),
        ];
    }

    /** Só gente do grupo. Quem aparece duas vezes fica com as funções juntas. */
    private function membros(mixed $lista, $grupo): array
    {
        $doGrupo = $grupo->membros->pluck('id')->flip();
        $porPessoa = [];

        foreach (is_array($lista) ? $lista : [] as $m) {
            $id = (int) ($m['user_id'] ?? 0);
            if (! isset($doGrupo[$id])) {
                continue;
            }
            $porPessoa[$id] ??= [];
            if (is_string($m['funcao'] ?? null) && trim($m['funcao']) !== '') {
                $porPessoa[$id][] = trim($m['funcao']);
            }
        }

        return collect($porPessoa)
            ->map(fn ($funcoes, $id) => [
                'user_id' => $id,
                'funcao' => mb_substr(implode(', ', array_unique($funcoes)), 0, 100) ?: null,
            ])->values()->all();
    }

    /** Música da lista vai pelo id. O que não existe volta só com o nome, para ser cadastrada ao salvar. */
    private function musicas(mixed $lista, Collection $musicas): array
    {
        $itens = [];

        foreach (is_array($lista) ? $lista : [] as $m) {
            $existente = $musicas->firstWhere('id', (int) ($m['musica_id'] ?? 0));
            $nome = trim((string) ($existente?->nome ?? $m['nome'] ?? ''));

            if ($nome === '') {
                continue;
            }

            $artista = $existente ? $existente->artista : (trim((string) ($m['artista'] ?? '')) ?: null);
            $chave = $existente ? 'id:'.$existente->id : Musica::chave($nome).'|'.Musica::chave($artista);

            $itens[$chave] ??= [
                'musica_id' => $existente?->id,
                'nome' => mb_substr($nome, 0, 200),
                'artista' => $artista,
                'tom' => mb_substr((string) Musica::normalizarTom(is_string($m['tom'] ?? null) ? $m['tom'] : null), 0, 10) ?: null,
                'tom_padrao' => $existente?->tom,
            ];
        }

        return array_values($itens);
    }

    private function data(mixed $valor): ?string
    {
        if (! is_string($valor) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return null;
        }

        [$a, $m, $d] = array_map('intval', explode('-', $valor));

        return checkdate($m, $d, $a) ? $valor : null;
    }

    /** Aceita "19:00", "19:00:00" e "19h30". */
    private function hora(mixed $valor): ?string
    {
        if (! is_string($valor) || ! preg_match('/^(\d{1,2})[:h](\d{2})/i', trim($valor), $p)) {
            return null;
        }

        return (int) $p[1] <= 23 && (int) $p[2] <= 59 ? sprintf('%02d:%02d', $p[1], $p[2]) : null;
    }
}
