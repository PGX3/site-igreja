<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Lê uma escala do mês escrita em texto livre (a mensagem que o líder manda no
 * WhatsApp: "1º domingo (06/12) Menores- Nati e Ju, Maiores- Josi") e devolve em
 * quais células da grade do planejador cada pessoa entra. A IA só escolhe entre as
 * datas, funções e pessoas que recebeu. Tudo que ela devolve é conferido aqui.
 */
class InterpretadorLista
{
    private const LIMITE_TEXTO = 6000;

    public function __construct(private DeepSeek $ia) {}

    public function disponivel(): bool
    {
        return $this->ia->configurado();
    }

    /**
     * @param  array<int, array{data: string, vinculo: ?string}>  $linhas  linhas da grade, pelo índice
     * @param  string[]  $funcoes  colunas da grade (cada uma recebe uma pessoa por data)
     * @param  array<int, string>  $membros  user_id => nome
     * @param  string  $grupo  nome do grupo da grade (a lista pode trazer outros grupos juntos)
     * @param  string[]  $outrosGrupos  nomes dos outros grupos, para a IA saber o que ignorar
     * @return array{itens: array, avisos: string[]}|null null quando a IA não respondeu
     */
    public function interpretar(string $texto, string $mes, array $linhas, array $funcoes, array $membros, string $grupo = '', array $outrosGrupos = []): ?array
    {
        $inicio = Carbon::createFromFormat('Y-m-d', $mes.'-01')->startOfMonth();

        $resposta = $this->ia->json($this->instrucoes(), json_encode([
            'grupo' => $grupo,
            'outros_grupos' => array_values($outrosGrupos),
            'mes' => $mes,
            'calendario' => $this->calendario($inicio),
            'linhas' => collect($linhas)->map(fn ($l, $i) => [
                'linha' => $i,
                'data' => $l['data'],
                'ocasiao' => $l['vinculo'] ?? null,
            ])->values(),
            'colunas' => array_values($funcoes),
            'membros' => collect($membros)->map(fn ($nome, $id) => ['id' => $id, 'nome' => $nome])->values(),
            'lista' => mb_substr($texto, 0, self::LIMITE_TEXTO),
        ], JSON_UNESCAPED_UNICODE));

        return is_array($resposta['itens'] ?? null)
            ? $this->conferir($resposta, $inicio, $linhas, $funcoes, $membros)
            : null;
    }

    private function instrucoes(): string
    {
        return <<<'TXT'
        Você ajuda a montar escalas de voluntários de uma igreja. O líder colou a escala
        do mês em texto livre e você precisa dizer em qual célula da grade cada pessoa entra.

        A grade é de UM grupo (campo "grupo"). Ela tem linhas (datas, cada uma com uma
        ocasião) e colunas (funções). Cada célula recebe UMA pessoa.

        Regras:
        - A mesma mensagem pode trazer a escala de vários grupos ou turmas ("Menores- Nati e
          Ju", "Maiores- Josi"). Quando os rótulos do texto são nomes de grupos ou turmas, use
          somente os trechos do grupo desta grade e ignore por completo os trechos dos
          "outros_grupos": eles não entram em "itens", nem em "nao_encontrados", nem em
          "sem_coluna". Se o texto não separa por grupo, a lista inteira é deste grupo.
        - Quando o texto não diz a função de cada pessoa, a ordem decide: a primeira pessoa
          citada vai para a coluna principal (Professor, Titular, Líder, Responsável) e as
          seguintes para as colunas de apoio (Auxiliar, Ajudante, Apoio), uma por coluna.
          Uma pessoa sozinha vai para a coluna principal.
        - Use somente membros da lista "membros", pelo id. Considere apelidos, diminutivos e
          primeiros nomes ("Nati" pode ser Natália, "Rô" pode ser Rosângela, "Gui" pode ser
          Guilherme). Se um nome servir para mais de um membro, ou para nenhum, não chute:
          coloque em "nao_encontrados".
        - Use somente colunas da lista "colunas", com o nome exato. Ligue o nome escrito na
          lista à coluna mais parecida ("Menores" casa com "Menores", "Menores 1", "Sala dos
          menores").
        - Quando a lista traz duas ou mais pessoas na mesma função e data, distribua uma por
          coluna entre as colunas parecidas ("Menores 1" e "Menores 2", "Menores" e "Auxiliar
          menores"). Se não houver coluna para todas, coloque as que sobraram em "sem_coluna".
        - Para a data, use o campo "calendario". Datas escritas como 06/12 são dia/mês. Sem
          data explícita, "1º domingo" é o primeiro domingo do mês informado.
        - Se a data tem uma linha na grade, informe o número em "linha". Com mais de uma linha
          na mesma data, escolha pela ocasião, e na dúvida use a primeira. Se a data não tem
          linha, mande "linha": null e a data.
        - Ignore saudações e qualquer coisa que não seja escala.

        Responda somente em JSON, no formato:
        {
          "itens": [{"linha": 0, "data": "2026-12-06", "funcao": "Menores", "user_id": 12}],
          "nao_encontrados": [{"data": "2026-12-20", "funcao": "Menores", "nome": "Rô"}],
          "sem_coluna": [{"data": "2026-12-06", "funcao": "Menores", "nome": "Ju"}]
        }
        TXT;
    }

    /** Dias do mês com o nome do dia da semana, para a IA não precisar fazer conta. */
    private function calendario(Carbon $inicio): array
    {
        $dias = [];
        for ($d = $inicio->copy(); $d->month === $inicio->month; $d->addDay()) {
            $dias[] = ['data' => $d->toDateString(), 'dia' => $d->translatedFormat('l')];
        }

        return $dias;
    }

    private function conferir(array $resposta, Carbon $inicio, array $linhas, array $funcoes, array $membros): array
    {
        $itens = [];
        $avisos = [];
        $ocupadas = []; // "linha ou data|funcao" => true

        foreach ($resposta['itens'] as $item) {
            $data = $this->data($item['data'] ?? null, $inicio);
            $funcao = $this->funcao($item['funcao'] ?? null, $funcoes);
            $userId = (int) ($item['user_id'] ?? 0);

            // Só entra o que existe: a IA não inventa gente, função nem data fora do mês.
            if (! $data || ! $funcao || ! isset($membros[$userId])) {
                continue;
            }

            $linha = $this->linha($item['linha'] ?? null, $data, $linhas);
            $chave = ($linha ?? $data).'|'.$funcao;

            if (isset($ocupadas[$chave])) {
                $avisos[] = $this->rotulo($data, $funcao).": {$membros[$userId]} ficou de fora, a função só tem uma coluna.";

                continue;
            }

            $ocupadas[$chave] = true;
            $itens[] = ['linha' => $linha, 'data' => $data, 'funcao' => $funcao, 'user_id' => $userId];
        }

        foreach ($this->sobras($resposta['nao_encontrados'] ?? null) as $s) {
            $avisos[] = $this->rotuloSobra($s, $inicio).": não achei \"{$s['nome']}\" entre os membros do grupo.";
        }

        foreach ($this->sobras($resposta['sem_coluna'] ?? null) as $s) {
            $avisos[] = $this->rotuloSobra($s, $inicio).": {$s['nome']} ficou de fora, falta uma coluna para a segunda pessoa.";
        }

        return ['itens' => $itens, 'avisos' => array_values(array_unique($avisos))];
    }

    private function data(mixed $valor, Carbon $inicio): ?string
    {
        if (! is_string($valor) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return null;
        }

        return str_starts_with($valor, $inicio->format('Y-m')) && checkdate(
            (int) substr($valor, 5, 2), (int) substr($valor, 8, 2), (int) substr($valor, 0, 4)
        ) ? $valor : null;
    }

    /** Aceita o nome da coluna com diferença de maiúsculas e acentos, e devolve o nome oficial. */
    private function funcao(mixed $valor, array $funcoes): ?string
    {
        if (! is_string($valor)) {
            return null;
        }

        foreach ($funcoes as $f) {
            if ($this->normalizar($f) === $this->normalizar($valor)) {
                return $f;
            }
        }

        return null;
    }

    /** A linha que a IA apontou só vale se for daquela data. Senão, a primeira linha da data. */
    private function linha(mixed $valor, string $data, array $linhas): ?int
    {
        if (is_int($valor) && ($linhas[$valor]['data'] ?? null) === $data) {
            return $valor;
        }

        foreach ($linhas as $i => $l) {
            if ($l['data'] === $data) {
                return $i;
            }
        }

        return null;
    }

    private function sobras(mixed $lista): array
    {
        return array_values(array_filter(
            is_array($lista) ? $lista : [],
            fn ($s) => is_array($s) && is_string($s['nome'] ?? null) && trim($s['nome']) !== '',
        ));
    }

    private function rotuloSobra(array $sobra, Carbon $inicio): string
    {
        $data = $this->data($sobra['data'] ?? null, $inicio);
        $funcao = is_string($sobra['funcao'] ?? null) ? $sobra['funcao'] : null;

        return $this->rotulo($data, $funcao);
    }

    private function rotulo(?string $data, ?string $funcao): string
    {
        return trim(implode(' ', array_filter([
            $data ? Carbon::parse($data)->format('d/m') : null,
            $funcao,
        ]))) ?: 'Lista';
    }

    private function normalizar(string $texto): string
    {
        return trim(Str::lower(Str::ascii($texto)));
    }
}
