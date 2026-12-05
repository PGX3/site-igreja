<?php

namespace Tests\Feature;

use App\Models\Escala;
use App\Models\Grupo;
use App\Models\GrupoFuncao;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlanejadorListaTest extends TestCase
{
    use RefreshDatabase;

    private const LISTA = "1º domingo (06/12)\nMenores- Nati e Ju\nMaiores- Josi";

    private User $pastor;

    private User $nati;

    private User $ju;

    private User $josi;

    private Grupo $grupo;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['services.deepseek.api_key' => 'chave-de-teste']);

        $this->pastor = $this->usuario('Pastor', 'pastor');
        $this->nati = $this->usuario('Natália Souza', 'membro');
        $this->ju = $this->usuario('Juliana Lima', 'membro');
        $this->josi = $this->usuario('Josiane Reis', 'membro');

        $this->grupo = Grupo::create(['nome' => 'Infantil', 'created_by' => $this->pastor->id]);
        foreach (['Menores', 'Menores 2', 'Maiores'] as $nome) {
            GrupoFuncao::create(['grupo_id' => $this->grupo->id, 'nome' => $nome]);
        }
        $this->grupo->membros()->attach([$this->nati->id, $this->ju->id, $this->josi->id]);
        Grupo::create(['nome' => 'Louvor', 'created_by' => $this->pastor->id]);
    }

    private function usuario(string $nome, string $role): User
    {
        return User::create([
            'name' => $nome,
            'email' => uniqid().'@teste.com',
            'password' => 'segredo123',
            'role_id' => Role::where('name', $role)->value('id'),
        ]);
    }

    private function iaResponde(array $json): void
    {
        Http::fake(['api.deepseek.com/*' => Http::response([
            'choices' => [['message' => ['content' => json_encode($json)]]],
        ])]);
    }

    private function ler(?User $quem = null, array $extra = [])
    {
        return $this->actingAs($quem ?? $this->pastor)->postJson('/admin/planejador/lista', $extra + [
            'grupo_id' => $this->grupo->id,
            'mes' => '2026-12',
            'texto' => self::LISTA,
            'rows' => [
                ['data' => '2026-12-06', 'vinculo' => 'Culto de Domingo'],
                ['data' => '2026-12-13', 'vinculo' => 'Culto de Domingo'],
            ],
        ]);
    }

    public function test_lista_vira_celulas_da_grade_sem_salvar(): void
    {
        $this->iaResponde(['itens' => [
            ['linha' => 0, 'data' => '2026-12-06', 'funcao' => 'Menores', 'user_id' => $this->nati->id],
            ['linha' => 0, 'data' => '2026-12-06', 'funcao' => 'Menores 2', 'user_id' => $this->ju->id],
            ['linha' => 0, 'data' => '2026-12-06', 'funcao' => 'maiores', 'user_id' => $this->josi->id],
        ]]);

        $this->ler()->assertOk()->assertExactJson([
            'itens' => [
                ['linha' => 0, 'data' => '2026-12-06', 'funcao' => 'Menores', 'user_id' => $this->nati->id],
                ['linha' => 0, 'data' => '2026-12-06', 'funcao' => 'Menores 2', 'user_id' => $this->ju->id],
                ['linha' => 0, 'data' => '2026-12-06', 'funcao' => 'Maiores', 'user_id' => $this->josi->id],
            ],
            'avisos' => [],
        ]);

        $this->assertSame(0, Escala::count());

        Http::assertSent(function ($request) {
            $enviado = json_decode($request['messages'][1]['content'], true);

            return $enviado['grupo'] === 'Infantil'
                && $enviado['outros_grupos'] === ['Louvor']
                && $enviado['colunas'] === ['Maiores', 'Menores', 'Menores 2']
                && str_contains($enviado['lista'], 'Nati e Ju')
                && $enviado['calendario'][5] === ['data' => '2026-12-06', 'dia' => 'domingo'];
        });
    }

    public function test_descarta_o_que_a_ia_inventa(): void
    {
        $estranho = $this->usuario('Fora do Grupo', 'membro');

        $this->iaResponde(['itens' => [
            ['linha' => 0, 'data' => '2026-12-06', 'funcao' => 'Menores', 'user_id' => $estranho->id],
            ['linha' => 0, 'data' => '2026-12-06', 'funcao' => 'Bateria', 'user_id' => $this->nati->id],
            ['linha' => 0, 'data' => '2027-01-03', 'funcao' => 'Menores', 'user_id' => $this->nati->id],
            ['linha' => 0, 'data' => '2026-12-06', 'funcao' => 'Maiores', 'user_id' => $this->josi->id],
        ]]);

        $this->ler()->assertOk()->assertJsonPath('itens', [
            ['linha' => 0, 'data' => '2026-12-06', 'funcao' => 'Maiores', 'user_id' => $this->josi->id],
        ]);
    }

    public function test_corrige_a_linha_pela_data_e_marca_data_fora_da_grade(): void
    {
        $this->iaResponde(['itens' => [
            // linha errada para a data: vale a linha daquela data
            ['linha' => 0, 'data' => '2026-12-13', 'funcao' => 'Maiores', 'user_id' => $this->josi->id],
            // data sem linha na grade: a tela cria a linha
            ['linha' => 1, 'data' => '2026-12-20', 'funcao' => 'Maiores', 'user_id' => $this->nati->id],
        ]]);

        $this->ler()->assertOk()->assertJsonPath('itens', [
            ['linha' => 1, 'data' => '2026-12-13', 'funcao' => 'Maiores', 'user_id' => $this->josi->id],
            ['linha' => null, 'data' => '2026-12-20', 'funcao' => 'Maiores', 'user_id' => $this->nati->id],
        ]);
    }

    public function test_avisa_segunda_pessoa_sem_coluna_e_nome_nao_encontrado(): void
    {
        $this->iaResponde([
            'itens' => [
                ['linha' => 0, 'data' => '2026-12-06', 'funcao' => 'Maiores', 'user_id' => $this->josi->id],
                ['linha' => 0, 'data' => '2026-12-06', 'funcao' => 'Maiores', 'user_id' => $this->ju->id],
            ],
            'nao_encontrados' => [['data' => '2026-12-20', 'funcao' => 'Menores', 'nome' => 'Rô']],
            'sem_coluna' => [['data' => '2026-12-13', 'funcao' => 'Maiores', 'nome' => 'Carol']],
        ]);

        $res = $this->ler()->assertOk();

        $this->assertCount(1, $res->json('itens'));
        $this->assertSame([
            '06/12 Maiores: Juliana Lima ficou de fora, a função só tem uma coluna.',
            '20/12 Menores: não achei "Rô" entre os membros do grupo.',
            '13/12 Maiores: Carol ficou de fora, falta uma coluna para a segunda pessoa.',
        ], $res->json('avisos'));
    }

    public function test_sem_chave_da_ia_avisa_em_vez_de_chamar(): void
    {
        config(['services.deepseek.api_key' => null]);

        $this->ler()->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_ia_fora_do_ar_devolve_erro(): void
    {
        Http::fake(['api.deepseek.com/*' => Http::response('erro', 500)]);

        $this->ler()->assertStatus(502);
    }

    public function test_quem_nao_lidera_o_grupo_nao_usa(): void
    {
        $this->ler($this->nati)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_grupo_agregador_recusa_a_lista(): void
    {
        Grupo::create(['nome' => 'Berçário', 'grupo_pai_id' => $this->grupo->id, 'created_by' => $this->pastor->id]);

        $this->ler()->assertStatus(422);
        Http::assertNothingSent();
    }
}
