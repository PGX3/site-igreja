<?php

namespace Tests\Feature;

use App\Models\Pregacao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PregacaoNaoEncontradaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_pregacao_apagada_redireciona_com_301_para_a_lista(): void
    {
        $this->get('/pregacoes/9999')
            ->assertStatus(301)
            ->assertRedirect('/pregacoes');
    }

    public function test_rascunho_redireciona_temporariamente_para_a_lista(): void
    {
        $rascunho = Pregacao::create([
            'titulo' => 'Rascunho', 'data_pregacao' => now()->toDateString(), 'ativo' => true,
        ]);

        $this->get('/pregacoes/'.$rascunho->id)
            ->assertStatus(302)
            ->assertRedirect('/pregacoes');
    }

    public function test_pregacao_publicada_continua_abrindo(): void
    {
        $publicada = Pregacao::create([
            'titulo' => 'Publicada', 'data_pregacao' => now()->toDateString(), 'ativo' => true,
            'youtube_url' => 'https://www.youtube.com/watch?v=abc123',
        ]);

        $this->get('/pregacoes/'.$publicada->id)->assertOk();
    }

    public function test_pagina_inexistente_mostra_404_do_site(): void
    {
        $this->get('/pagina-que-nao-existe')
            ->assertNotFound()
            ->assertSee('NaoEncontrado', false)
            ->assertSee('noindex', false);
    }

    public function test_api_continua_respondendo_json_no_404(): void
    {
        $this->getJson('/api/v1/rota-que-nao-existe')
            ->assertNotFound()
            ->assertJson(['message' => 'Recurso não encontrado.']);
    }
}
