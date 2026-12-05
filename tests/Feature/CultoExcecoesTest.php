<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Jobs\EnviarLembretesDia;
use App\Models\Culto;
use App\Models\CultoExcecao;
use App\Models\Escala;
use App\Models\Grupo;
use App\Models\GrupoFuncao;
use App\Models\Role;
use App\Models\User;
use App\Notifications\LembreteCulto;
use App\Services\CultoOcorrencias;
use App\Services\CultoProximaDataResolver;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CultoExcecoesTest extends TestCase
{
    use RefreshDatabase;

    // Sábados de dezembro de 2026: 05, 12, 19 e 26
    private User $pastor;

    private Culto $sabado;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-01 10:00:00');

        $this->pastor = $this->usuario('Pastor', 'pastor');
        $this->sabado = Culto::create([
            'nome' => 'Culto de Sábado', 'dia_semana' => 'Sábado',
            'horario' => '19:30', 'hora_inicio' => '19:30', 'hora_fim' => '21:00', 'ativo' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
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

    private function semCulto(string $data): CultoExcecao
    {
        return CultoExcecao::create(['culto_id' => $this->sabado->id, 'data' => $data, 'cancelado' => true]);
    }

    private function inertia(string $url)
    {
        return $this->actingAs($this->pastor)->get($url, [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request()),
        ])->assertOk();
    }

    private function datasDoMes(): array
    {
        return CultoOcorrencias::entre($this->sabado, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'))
            ->reject(fn ($o) => $o['cancelado'])
            ->map(fn ($o) => $o['data']->format('Y-m-d'))
            ->values()
            ->all();
    }

    public function test_sem_excecao_o_culto_acontece_toda_semana(): void
    {
        $this->assertSame(['2026-12-05', '2026-12-12', '2026-12-19', '2026-12-26'], $this->datasDoMes());
    }

    public function test_dia_sem_culto_sai_das_ocorrencias(): void
    {
        $this->semCulto('2026-12-12');

        $this->assertSame(['2026-12-05', '2026-12-19', '2026-12-26'], $this->datasDoMes());
    }

    public function test_culto_remarcado_vai_para_a_data_e_o_horario_novos(): void
    {
        CultoExcecao::create([
            'culto_id' => $this->sabado->id, 'data' => '2026-12-26',
            'nova_data' => '2026-12-25', 'novo_horario' => '18:00',
        ]);

        $ultima = CultoOcorrencias::entre($this->sabado, Carbon::parse('2026-12-20'), Carbon::parse('2026-12-31'))->sole();

        $this->assertSame('2026-12-25', $ultima['data']->format('Y-m-d'));
        $this->assertSame('18:00', $ultima['horario']);
        $this->assertTrue($ultima['remarcado']);
        $this->assertSame('O culto de 26/12 será em sexta-feira, 25/12, às 18h.', $ultima['aviso']);
    }

    public function test_proxima_data_pula_o_dia_sem_culto(): void
    {
        $this->semCulto('2026-12-05');

        $this->assertSame('2026-12-12', app(CultoProximaDataResolver::class)->resolve($this->sabado)->format('Y-m-d'));
        $this->assertSame('Não haverá culto em 05/12.', CultoOcorrencias::avisoDaProxima($this->sabado));
    }

    public function test_planejador_nao_cria_linha_no_dia_sem_culto(): void
    {
        $grupo = Grupo::create(['nome' => 'Mídias', 'created_by' => $this->pastor->id]);
        GrupoFuncao::create(['grupo_id' => $grupo->id, 'nome' => 'Som']);
        $this->semCulto('2026-12-12');

        $datas = collect($this->inertia("/admin/planejador?grupo_id={$grupo->id}&mes=2026-12")->json('props.rows'))->pluck('data')->all();

        $this->assertSame(['2026-12-05', '2026-12-19', '2026-12-26'], $datas);
    }

    public function test_planejador_avisa_escala_que_ficou_no_dia_sem_culto(): void
    {
        $grupo = Grupo::create(['nome' => 'Mídias', 'created_by' => $this->pastor->id]);
        GrupoFuncao::create(['grupo_id' => $grupo->id, 'nome' => 'Som']);
        Escala::create([
            'titulo' => 'Culto de Sábado', 'data' => '2026-12-12', 'hora_inicio' => '19:30', 'hora_fim' => '21:00',
            'grupo_id' => $grupo->id, 'culto_id' => $this->sabado->id, 'status' => 'pendente', 'created_by' => $this->pastor->id,
        ]);
        $this->semCulto('2026-12-12');

        $linha = collect($this->inertia("/admin/planejador?grupo_id={$grupo->id}&mes=2026-12")->json('props.rows'))->firstWhere('data', '2026-12-12');

        $this->assertSame('Sem culto neste dia', $linha['aviso']);
    }

    public function test_calendario_marca_o_dia_sem_culto(): void
    {
        $this->semCulto('2026-12-12');

        $cultos = collect($this->inertia('/admin/calendario?mes=2026-12')->json('props.eventos'))->where('tipo', 'culto')->keyBy('date');

        $this->assertTrue($cultos['2026-12-12']['cancelado']);
        $this->assertFalse($cultos['2026-12-19']['cancelado']);
    }

    public function test_lembrete_nao_sai_no_dia_sem_culto(): void
    {
        Notification::fake();
        $membro = $this->usuario('Ana', 'membro');
        $membro->deviceTokens()->create(['token' => 'abc', 'platform' => 'android']);

        Carbon::setTestNow('2026-12-12 08:00:00');
        $this->semCulto('2026-12-12');
        (new EnviarLembretesDia)->handle();
        Notification::assertNothingSent();

        Carbon::setTestNow('2026-12-19 08:00:00');
        (new EnviarLembretesDia)->handle();
        Notification::assertSentTo($membro, LembreteCulto::class);
    }

    public function test_pastor_marca_e_remove_excecao_pela_tela_do_culto(): void
    {
        $this->actingAs($this->pastor)
            ->post("/admin/cultos/{$this->sabado->id}/excecoes", ['data' => '2026-12-12', 'cancelado' => true, 'observacao' => 'Retiro da igreja'])
            ->assertSessionHasNoErrors();

        $excecao = CultoExcecao::sole();
        $this->assertTrue($excecao->cancelado);
        $this->assertSame('2026-12-12', $excecao->data->format('Y-m-d'));

        $props = $this->inertia("/admin/cultos/{$this->sabado->id}/edit")->json('props');
        $this->assertSame('Retiro da igreja', $props['excecoes'][0]['observacao']);
        $this->assertSame('2026-12-05', $props['proximas_datas'][0]);

        // Marcar o mesmo dia de novo troca a exceção, não duplica
        $this->actingAs($this->pastor)
            ->post("/admin/cultos/{$this->sabado->id}/excecoes", ['data' => '2026-12-12', 'cancelado' => false, 'novo_horario' => '18:00'])
            ->assertSessionHasNoErrors();
        $this->assertFalse(CultoExcecao::sole()->cancelado);

        $this->actingAs($this->pastor)->delete("/admin/cultos/{$this->sabado->id}/excecoes/{$excecao->id}");
        $this->assertSame(0, CultoExcecao::count());
    }

    public function test_recusa_dia_que_nao_e_do_culto_e_mudanca_vazia(): void
    {
        $this->actingAs($this->pastor)
            ->post("/admin/cultos/{$this->sabado->id}/excecoes", ['data' => '2026-12-13', 'cancelado' => true])
            ->assertSessionHasErrors('data');

        $this->actingAs($this->pastor)
            ->post("/admin/cultos/{$this->sabado->id}/excecoes", ['data' => '2026-12-12', 'cancelado' => false])
            ->assertSessionHasErrors('nova_data');

        $this->assertSame(0, CultoExcecao::count());
    }

    public function test_lider_nao_marca_excecao(): void
    {
        $this->actingAs($this->usuario('Líder', 'lider'))
            ->post("/admin/cultos/{$this->sabado->id}/excecoes", ['data' => '2026-12-12', 'cancelado' => true])
            ->assertForbidden();
    }
}
