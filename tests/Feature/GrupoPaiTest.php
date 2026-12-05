<?php

namespace Tests\Feature;

use App\Models\Culto;
use App\Models\Escala;
use App\Models\Grupo;
use App\Models\GrupoFuncao;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class GrupoPaiTest extends TestCase
{
    use RefreshDatabase;

    private User $pastor;

    private User $leandro;

    private Grupo $louvor;

    private Grupo $sabado;

    private Grupo $midias;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pastor = $this->usuario('Pastor', 'pastor');
        $this->leandro = $this->usuario('Leandro', 'lider');

        $this->louvor = Grupo::create(['nome' => 'Louvor', 'lider_id' => $this->leandro->id, 'created_by' => $this->pastor->id]);
        $this->sabado = Grupo::create(['nome' => 'Louvor Sábado', 'grupo_pai_id' => $this->louvor->id, 'created_by' => $this->pastor->id]);
        $this->midias = Grupo::create(['nome' => 'Mídias', 'created_by' => $this->pastor->id]);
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

    private function salvar(Grupo $grupo, array $dados)
    {
        return $this->actingAs($this->pastor)->put("/admin/grupos/{$grupo->id}", ['nome' => $grupo->nome] + $dados);
    }

    public function test_lider_do_grupo_pai_gerencia_os_subgrupos(): void
    {
        $this->assertTrue($this->leandro->canManageGrupo($this->louvor->id));
        $this->assertTrue($this->leandro->canManageGrupo($this->sabado->id));
        $this->assertFalse($this->leandro->canManageGrupo($this->midias->id));

        // Na prática: adiciona função e salva o planejador do subgrupo sem ser líder dele
        $this->actingAs($this->leandro)
            ->post("/admin/grupos/{$this->sabado->id}/funcoes", ['nome' => 'Vocal'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, GrupoFuncao::where('grupo_id', $this->sabado->id)->count());

        $this->actingAs($this->leandro)
            ->post('/admin/planejador', ['grupo_id' => $this->sabado->id, 'rows' => []])
            ->assertSessionHas('success');
        $this->actingAs($this->leandro)
            ->post('/admin/planejador', ['grupo_id' => $this->midias->id, 'rows' => []])
            ->assertForbidden();
    }

    public function test_lider_do_subgrupo_nao_gerencia_o_pai(): void
    {
        $kelly = $this->usuario('Kelly', 'lider');
        $this->sabado->update(['lider_id' => $kelly->id]);

        $this->assertTrue($kelly->canManageGrupo($this->sabado->id));
        $this->assertFalse($kelly->canManageGrupo($this->louvor->id));
    }

    public function test_so_um_nivel_de_subgrupo(): void
    {
        // Subgrupo não pode ser pai
        $this->salvar($this->midias, ['grupo_pai_id' => $this->sabado->id])->assertSessionHasErrors('grupo_pai_id');
        // Grupo com subgrupos não vira subgrupo
        $this->salvar($this->louvor, ['grupo_pai_id' => $this->midias->id])->assertSessionHasErrors('grupo_pai_id');
        // Nem pai de si mesmo
        $this->salvar($this->midias, ['grupo_pai_id' => $this->midias->id])->assertSessionHasErrors('grupo_pai_id');

        $this->salvar($this->midias, ['grupo_pai_id' => $this->louvor->id])->assertSessionHasNoErrors();
        $this->assertSame($this->louvor->id, $this->midias->fresh()->grupo_pai_id);

        // E dá para voltar a ser independente
        $this->salvar($this->midias, ['grupo_pai_id' => null])->assertSessionHasNoErrors();
        $this->assertNull($this->midias->fresh()->grupo_pai_id);
    }

    public function test_lista_mostra_o_subgrupo_abaixo_do_pai_com_o_lider_herdado(): void
    {
        Grupo::create(['nome' => 'Acolhimento', 'created_by' => $this->pastor->id]);

        $this->actingAs($this->pastor)->get('/admin/grupos')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('grupos.0.nome', 'Acolhimento')
                ->where('grupos.1.nome', 'Louvor')
                ->where('grupos.1.grupo_pai', null)
                ->where('grupos.2.nome', 'Louvor Sábado')
                ->where('grupos.2.grupo_pai', 'Louvor')
                ->where('grupos.2.lider.name', 'Leandro')
                ->where('grupos.2.lider_herdado', true)
                ->where('grupos.3.nome', 'Mídias'));
    }

    public function test_lider_do_pai_ve_os_subgrupos_na_lista_mesmo_sem_ser_membro(): void
    {
        $this->actingAs($this->leandro)->get('/admin/grupos')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('grupos', 2)
                ->where('grupos.0.nome', 'Louvor')
                ->where('grupos.1.nome', 'Louvor Sábado'));
    }

    public function test_grupo_pai_nao_tem_escala_propria(): void
    {
        $dados = [
            'titulo' => 'Culto', 'data' => '2026-11-21', 'hora_inicio' => '19:00', 'hora_fim' => '21:00',
            'grupo_id' => $this->louvor->id,
        ];

        // Não é oferecido na Nova Escala nem aceito ao salvar (painel, planejador e app)
        $this->actingAs($this->pastor)->get('/admin/escalas/create')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('grupos', fn ($grupos) => collect($grupos)->pluck('nome')->sort()->values()->all() === ['Louvor Sábado', 'Mídias']));

        $this->actingAs($this->pastor)->post('/admin/escalas', $dados)->assertSessionHasErrors('grupo_id');
        $this->actingAs($this->pastor)->post('/admin/planejador', ['grupo_id' => $this->louvor->id, 'rows' => []])->assertStatus(422);
        $this->actingAs($this->pastor)->postJson('/admin/planejador/sugerir', [
            'grupo_id' => $this->louvor->id, 'mes' => '2026-11', 'rows' => [['data' => '2026-11-21', 'cells' => []]],
        ])->assertStatus(422);
        $this->actingAs($this->pastor, 'sanctum')->postJson('/api/v1/escalas', $dados)
            ->assertStatus(422)->assertJsonValidationErrors('grupo_id');

        $this->assertSame(0, Escala::count());

        // No subgrupo funciona normalmente
        $this->actingAs($this->pastor)->post('/admin/escalas', ['grupo_id' => $this->sabado->id] + $dados)
            ->assertSessionHasNoErrors();
        $this->assertSame(1, Escala::count());
    }

    public function test_planejador_do_pai_soma_os_subgrupos_em_modo_leitura(): void
    {
        $quarta = Grupo::create(['nome' => 'Louvor Quarta', 'grupo_pai_id' => $this->louvor->id, 'escala_eventos' => false, 'created_by' => $this->pastor->id]);
        $this->sabado->update(['escala_eventos' => false]);
        GrupoFuncao::create(['grupo_id' => $this->sabado->id, 'nome' => 'Vocal']);
        GrupoFuncao::create(['grupo_id' => $quarta->id, 'nome' => 'Vocal']);
        GrupoFuncao::create(['grupo_id' => $quarta->id, 'nome' => 'Bateria']);

        $kelly = $this->usuario('Kelly', 'membro');
        $joao = $this->usuario('João', 'membro');
        $this->sabado->membros()->attach([$kelly->id]);
        $quarta->membros()->attach([$kelly->id, $joao->id]); // Kelly toca nas duas

        $cultoSabado = Culto::create(['nome' => 'Culto Jovem', 'dia_semana' => 'Sábado', 'horario' => '19:30', 'ativo' => true]);
        $cultoQuarta = Culto::create(['nome' => 'Culto de Oração', 'dia_semana' => 'Quarta', 'horario' => '20:00', 'ativo' => true]);
        $this->sabado->cultosSemEscala()->attach($cultoQuarta->id);
        $quarta->cultosSemEscala()->attach($cultoSabado->id);

        $escala = Escala::create([
            'titulo' => 'Culto Jovem', 'data' => '2026-11-07', 'hora_inicio' => '19:30', 'hora_fim' => '21:00',
            'grupo_id' => $this->sabado->id, 'culto_id' => $cultoSabado->id, 'status' => 'pendente', 'created_by' => $this->pastor->id,
        ]);
        $escala->escalaMembros()->create(['user_id' => $kelly->id, 'funcao' => 'Vocal']);

        $this->actingAs($this->leandro)
            ->get('/admin/planejador?grupo_id='.$this->louvor->id.'&mes=2026-11')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('agregado', true)
                ->where('editavel', false)
                ->where('funcoes', ['Bateria', 'Vocal'])   // união das funções dos subgrupos, sem repetir
                ->where('membros', [['id' => $joao->id, 'nome' => 'João'], ['id' => $kelly->id, 'nome' => 'Kelly']])
                // Novembro de 2026: 4 sábados (7, 14, 21, 28) e 4 quartas (4, 11, 18, 25)
                ->has('rows', 8)
                ->where('rows.0.data', '2026-11-04')->where('rows.0.grupo', 'Louvor Quarta')
                ->where('rows.1.data', '2026-11-07')->where('rows.1.grupo', 'Louvor Sábado')
                ->where('rows.1.cells.Vocal', $kelly->id)
                // Escala de um subgrupo não conta como "outro grupo" na visão somada
                ->where('ocupados', []));

        // No subgrupo, a grade é só dele e o líder do pai pode editar
        $this->actingAs($this->leandro)
            ->get('/admin/planejador?grupo_id='.$this->sabado->id.'&mes=2026-11')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('agregado', false)
                ->where('editavel', true)
                ->where('funcoes', ['Vocal'])
                ->has('rows', 4)
                ->where('rows.0.grupo', null));
    }

    public function test_lista_soma_membros_e_escalas_dos_subgrupos_no_pai(): void
    {
        $kelly = $this->usuario('Kelly', 'membro');
        $quarta = Grupo::create(['nome' => 'Louvor Quarta', 'grupo_pai_id' => $this->louvor->id, 'created_by' => $this->pastor->id]);
        $this->louvor->membros()->attach($this->leandro->id);
        $this->sabado->membros()->attach([$kelly->id, $this->leandro->id]);
        $quarta->membros()->attach($kelly->id);
        Escala::create([
            'titulo' => 'Culto', 'data' => '2026-11-07', 'hora_inicio' => '19:30', 'hora_fim' => '21:00',
            'grupo_id' => $this->sabado->id, 'status' => 'pendente', 'created_by' => $this->pastor->id,
        ]);

        $this->actingAs($this->pastor)->get('/admin/grupos')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('grupos.0.nome', 'Louvor')
                ->where('grupos.0.total_subgrupos', 2)
                ->where('grupos.0.total_membros', 2)   // Leandro e Kelly, cada um contado uma vez
                ->where('grupos.0.total_escalas', 1)
                ->where('grupos.2.nome', 'Louvor Sábado')
                ->where('grupos.2.total_subgrupos', 0)
                ->where('grupos.2.total_membros', 2));
    }

    public function test_excluir_o_pai_solta_os_subgrupos(): void
    {
        $this->actingAs($this->pastor)->delete("/admin/grupos/{$this->louvor->id}")->assertRedirect();

        $this->assertNull($this->sabado->fresh()->grupo_pai_id);
    }
}
