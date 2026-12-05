<?php

namespace Tests\Feature;

use App\Models\Culto;
use App\Models\Escala;
use App\Models\Grupo;
use App\Models\GrupoFuncao;
use App\Models\Musica;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class EscalaPedidoIaTest extends TestCase
{
    use RefreshDatabase;

    private User $pastor;

    private User $kelly;

    private User $joao;

    private User $deFora;

    private Grupo $louvor;

    private Grupo $midias;

    private Culto $domingo;

    private Musica $oceanos;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Event::fake(); // sem e-mail/push de convite nos testes
        Carbon::setTestNow('2026-11-16 10:00:00'); // segunda-feira
        config(['services.deepseek.api_key' => 'chave-teste']);

        $this->pastor = $this->usuario('Pastor', 'pastor');
        $this->kelly = $this->usuario('Kelly Souza', 'membro');
        $this->joao = $this->usuario('João Lima', 'membro');
        $this->deFora = $this->usuario('Pessoa de Fora', 'membro');

        $this->louvor = Grupo::create(['nome' => 'Louvor', 'tem_musicas' => true, 'created_by' => $this->pastor->id]);
        GrupoFuncao::create(['grupo_id' => $this->louvor->id, 'nome' => 'Vocal']);
        GrupoFuncao::create(['grupo_id' => $this->louvor->id, 'nome' => 'Bateria']);
        $this->louvor->membros()->attach([$this->kelly->id, $this->joao->id]);

        $this->midias = Grupo::create(['nome' => 'Mídias Secretas', 'created_by' => $this->pastor->id]);
        $this->midias->membros()->attach($this->deFora->id);

        $this->domingo = Culto::create([
            'nome' => 'Culto de Domingo', 'dia_semana' => 'Domingo', 'horario' => '19:00',
            'hora_inicio' => '19:00:00', 'hora_fim' => '21:00:00', 'ativo' => true,
        ]);

        $this->oceanos = Musica::create(['nome' => 'Oceanos', 'artista' => 'Ana Nóbrega', 'tom' => 'Ré', 'letra' => '']);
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
        Http::fake(['api.deepseek.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode($json)]]]])]);
    }

    private function interpretar(string $texto = 'Domingo à noite, Kelly no vocal e João na batera', ?User $quem = null, array $extra = [])
    {
        return $this->actingAs($quem ?? $this->pastor)
            ->postJson('/admin/escalas/interpretar', ['texto' => $texto] + $extra);
    }

    public function test_preenche_a_escala_e_confere_o_que_a_ia_devolveu(): void
    {
        $this->iaResponde([
            'grupo_id' => $this->louvor->id,
            'data' => '2026-11-22',
            'culto_id' => $this->domingo->id,
            'evento_id' => null,
            'hora_inicio' => null,
            'hora_fim' => null,
            'titulo' => null,
            'descricao' => 'Chegar 18h para passar o som',
            'membros' => [
                ['user_id' => $this->kelly->id, 'funcao' => 'Vocal'],
                ['user_id' => $this->joao->id, 'funcao' => 'Bateria'],
                ['user_id' => $this->joao->id, 'funcao' => 'Vocal'],
                ['user_id' => $this->deFora->id, 'funcao' => 'Vocal'],   // não é do Louvor
                ['user_id' => 99999, 'funcao' => 'Vocal'],               // id inventado
            ],
            'musicas' => [
                ['musica_id' => $this->oceanos->id, 'nome' => 'qualquer coisa', 'tom' => 'E'],
                ['musica_id' => 99999, 'nome' => 'Hosana', 'artista' => 'Nívea Soares', 'tom' => null],
                ['musica_id' => $this->oceanos->id, 'tom' => 'C'],       // repetida
                ['musica_id' => null, 'nome' => '  '],                   // sem nome
            ],
            'nao_entendido' => ['Não achei "Pedrinho" no grupo.'],
        ]);

        $this->interpretar()->assertOk()->assertExactJson([
            'grupo_id' => $this->louvor->id,
            'data' => '2026-11-22',
            'culto_id' => $this->domingo->id,
            'evento_id' => null,
            'hora_inicio' => '19:00',   // do culto
            'hora_fim' => '21:00',
            'titulo' => 'Culto de Domingo - Louvor',
            'descricao' => 'Chegar 18h para passar o som',
            'membros' => [
                ['user_id' => $this->kelly->id, 'funcao' => 'Vocal'],
                ['user_id' => $this->joao->id, 'funcao' => 'Bateria, Vocal'],
            ],
            'musicas' => [
                ['musica_id' => $this->oceanos->id, 'nome' => 'Oceanos', 'artista' => 'Ana Nóbrega', 'tom' => 'Mi', 'tom_padrao' => 'Ré'],
                ['musica_id' => null, 'nome' => 'Hosana', 'artista' => 'Nívea Soares', 'tom' => null, 'tom_padrao' => null],
            ],
            'avisos' => ['Não achei "Pedrinho" no grupo.'],
        ]);

        // A IA recebe o calendário com o dia da semana e nada foi salvo
        Http::assertSent(fn ($req) => str_contains($req->body(), '2026-11-22 domingo') && str_contains($req->body(), 'Kelly Souza'));
        $this->assertSame(0, Escala::count());
    }

    public function test_lider_so_envia_e_recebe_os_grupos_que_lidera(): void
    {
        $lider = $this->usuario('Líder do Louvor', 'lider');
        $this->louvor->update(['lider_id' => $lider->id]);
        $this->iaResponde(['grupo_id' => $this->midias->id, 'membros' => [['user_id' => $this->deFora->id, 'funcao' => null]]]);

        $this->interpretar(quem: $lider)->assertOk()
            ->assertJsonPath('grupo_id', $this->louvor->id)   // o único que ele lidera
            ->assertJsonPath('membros', []);

        Http::assertSent(fn ($req) => ! str_contains($req->body(), 'Secretas') && ! str_contains($req->body(), 'Pessoa de Fora'));
    }

    public function test_resposta_torta_da_ia_nao_quebra(): void
    {
        $this->iaResponde(['data' => '22/11', 'hora_inicio' => 'noite', 'membros' => 'Kelly', 'musicas' => null, 'nao_entendido' => [null, 5]]);

        $this->interpretar(extra: ['grupo_id' => $this->louvor->id])->assertOk()
            ->assertJsonPath('grupo_id', $this->louvor->id)
            ->assertJsonPath('data', null)
            ->assertJsonPath('hora_inicio', null)
            ->assertJsonPath('membros', [])
            ->assertJsonPath('musicas', [])
            ->assertJsonPath('avisos', []);
    }

    public function test_sem_chave_ou_com_ia_fora_do_ar_avisa_sem_quebrar(): void
    {
        Http::fake(['api.deepseek.com/*' => Http::response('erro', 500)]);
        $this->interpretar()->assertStatus(502)->assertJsonStructure(['message']);

        config(['services.deepseek.api_key' => null]);
        $this->interpretar()->assertStatus(503)->assertJsonStructure(['message']);
    }

    public function test_membro_comum_nao_acessa(): void
    {
        $this->interpretar(quem: $this->kelly)->assertForbidden();
        Http::assertNothingSent();
    }

    private function criar(Grupo $grupo, array $setlist)
    {
        return $this->actingAs($this->pastor)->post('/admin/escalas', [
            'titulo' => 'Culto de Domingo - Louvor',
            'data' => '2026-11-22',
            'hora_inicio' => '19:00',
            'hora_fim' => '21:00',
            'grupo_id' => $grupo->id,
            'culto_id' => $this->domingo->id,
            'membros' => [['user_id' => $this->kelly->id, 'funcao' => 'Vocal']],
            'setlist' => $setlist,
        ])->assertSessionHasNoErrors();
    }

    public function test_criar_escala_ja_com_setlist_cadastra_a_musica_que_falta(): void
    {
        $this->criar($this->louvor, [
            ['musica_id' => $this->oceanos->id, 'nome' => 'Oceanos', 'tom' => 'E'],
            ['musica_id' => null, 'nome' => 'Hosana', 'artista' => 'Nívea Soares', 'tom' => null],
            ['musica_id' => null, 'nome' => 'OCEANOS', 'artista' => 'ana nobrega', 'tom' => 'C'],  // é a mesma Oceanos
        ]);

        $escala = Escala::with('setlist.musica')->sole();
        $this->assertSame(
            [['Oceanos', 'Mi', 1], ['Hosana', null, 2]],
            $escala->setlist->map(fn ($i) => [$i->musica->nome, $i->tom, $i->ordem])->all(),
        );

        $hosana = Musica::where('nome', 'Hosana')->sole();
        $this->assertSame('Nívea Soares', $hosana->artista);
        $this->assertSame('', $hosana->letra);
        $this->assertSame(2, Musica::count());
    }

    public function test_nova_escala_lista_as_anteriores_para_copiar(): void
    {
        $this->criar($this->louvor, [['musica_id' => $this->oceanos->id, 'tom' => 'E']]);
        $passada = Escala::sole();
        $passada->update(['data' => '2026-11-15']);
        $passada->escalaMembros()->create(['user_id' => $this->deFora->id, 'funcao' => 'Vocal']); // não é mais do grupo

        // Escala futura não entra: copiar é de semana que passou
        $this->criar($this->louvor, []);

        $this->actingAs($this->pastor)->get('/admin/escalas/create')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('anteriores', 1)
                ->where('anteriores.0.data', '2026-11-15')
                ->where('anteriores.0.grupo', 'Louvor')
                ->where('anteriores.0.culto_id', $this->domingo->id)
                ->where('anteriores.0.hora_inicio', '19:00')
                ->where('anteriores.0.membros', [['user_id' => $this->kelly->id, 'nome' => 'Kelly Souza', 'funcao' => 'Vocal']])
                ->where('anteriores.0.musicas', [[
                    'musica_id' => $this->oceanos->id, 'nome' => 'Oceanos', 'artista' => 'Ana Nóbrega', 'tom' => 'Mi', 'tom_padrao' => 'Ré',
                ]]));
    }

    public function test_grupo_sem_musicas_ignora_o_setlist(): void
    {
        $this->midias->membros()->attach($this->kelly->id);

        $this->criar($this->midias, [['musica_id' => null, 'nome' => 'Hosana']]);

        $this->assertCount(0, Escala::sole()->setlist);
        $this->assertSame(1, Musica::count());
    }
}
