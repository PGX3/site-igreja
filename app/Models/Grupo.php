<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Grupo extends Model
{
    protected $fillable = ['nome', 'descricao', 'tem_musicas', 'escala_eventos', 'whatsapp_apikey', 'whatsapp_phone', 'lider_id', 'grupo_pai_id', 'created_by'];

    protected $casts = [
        'lider_id' => 'integer',
        'grupo_pai_id' => 'integer',
        'created_by' => 'integer',
        'tem_musicas' => 'boolean',
        'escala_eventos' => 'boolean',
    ];

    public function lider()
    {
        return $this->belongsTo(User::class, 'lider_id');
    }

    /**
     * Subgrupos: um grupo pode pertencer a outro (um nível só). O subgrupo é um grupo
     * completo, com membros, funções, cultos e escalas próprios. O vínculo com o pai
     * serve para organizar as listas e para o líder do pai gerenciar os subgrupos.
     */
    public function pai()
    {
        return $this->belongsTo(Grupo::class, 'grupo_pai_id');
    }

    public function subgrupos()
    {
        return $this->hasMany(Grupo::class, 'grupo_pai_id')->orderBy('nome');
    }

    public function membros()
    {
        return $this->belongsToMany(User::class);
    }

    public function escalas()
    {
        return $this->hasMany(Escala::class);
    }

    public function funcoes()
    {
        return $this->hasMany(GrupoFuncao::class)->orderBy('nome');
    }

    /** Cultos que não aparecem no planejador deste grupo. */
    public function cultosSemEscala()
    {
        return $this->belongsToMany(Culto::class, 'grupo_cultos_sem_escala')->withTimestamps();
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function avisos()
    {
        return $this->hasMany(GrupoAviso::class);
    }
}
